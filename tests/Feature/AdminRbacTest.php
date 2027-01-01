<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Admin\RbacManagementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_guest_and_unauthorized_users_cannot_access_roles_management(): void
    {
        $this->get('/admin/roles')->assertRedirect('/md-control-center/login');

        $customer = User::create([
            'name' => 'Customer',
            'phone' => '+919811110001',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');
        $this->actingAs($customer, 'web')->get('/admin/roles')->assertForbidden();

        $admin = $this->createAdminUser('admin', 'plain.admin.rbac@example.test');
        $this->actingAs($admin, 'web')->get('/admin/roles')->assertForbidden();

        $staff = $this->createAdminUser('staff', 'plain.staff.rbac@example.test');
        Livewire::actingAs($staff)
            ->test(RolesIndex::class)
            ->assertForbidden();
    }

    public function test_super_admin_can_view_roles_and_grouped_permissions(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.rbac@example.test');

        $this->actingAs($superAdmin, 'web')
            ->get('/admin/roles')
            ->assertOk()
            ->assertSee('Roles &amp; Permissions', false)
            ->assertSee('super_admin')
            ->assertSee('Access &amp; Security', false)
            ->assertSee('Customers &amp; Mistris', false);
    }

    public function test_custom_role_create_edit_delete_and_assigned_user_guard(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.custom@example.test');

        Livewire::actingAs($superAdmin)
            ->test(RolesIndex::class)
            ->call('openCreate')
            ->set('name', '  Support_Lead ')
            ->set('selectedPermissions', ['support.manage', 'reports.view'])
            ->call('saveRole')
            ->assertHasNoErrors();

        $customRole = Role::query()->where('name', 'support_lead')->firstOrFail();
        $this->assertTrue($customRole->hasPermissionTo('support.manage'));
        $this->assertTrue($customRole->hasPermissionTo('reports.view'));

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'role.created',
            'subject_id' => $customRole->id,
        ]);

        // Edit custom role name and permissions
        Livewire::actingAs($superAdmin)
            ->test(RolesIndex::class)
            ->call('openEdit', $customRole->id)
            ->set('name', 'support_supervisor')
            ->set('selectedPermissions', ['support.manage'])
            ->call('saveRole')
            ->assertHasNoErrors();

        $customRole->refresh();
        $this->assertSame('support_supervisor', $customRole->name);
        $this->assertFalse($customRole->hasPermissionTo('reports.view'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'role.updated', 'subject_id' => $customRole->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'role.permissions_updated', 'subject_id' => $customRole->id]);

        // Assign user to custom role -> deletion must be blocked
        $staff = $this->createAdminUser('staff', 'assigned.staff@example.test');
        $staff->assignRole($customRole);

        $service = app(RbacManagementService::class);
        try {
            $service->deleteCustomRole($superAdmin, $customRole->id);
            $this->fail('Expected ValidationException when deleting role with assigned users.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }

        // Unassign user -> deletion succeeds
        $staff->removeRole($customRole);

        Livewire::actingAs($superAdmin)
            ->test(RolesIndex::class)
            ->call('confirmDelete', $customRole->id)
            ->call('executeDelete')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('roles', ['id' => $customRole->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'role.deleted']);
    }

    public function test_system_roles_and_customer_mistri_roles_are_protected(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.sys@example.test');
        $service = app(RbacManagementService::class);

        foreach (['super_admin', 'customer', 'mistri'] as $lockedName) {
            $lockedRole = Role::findByName($lockedName, 'web');

            try {
                $service->updateRole($superAdmin, $lockedRole->id, null, ['reports.view']);
                $this->fail("Expected AuthorizationException when editing locked role {$lockedName}.");
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }

            try {
                $service->deleteCustomRole($superAdmin, $lockedRole->id);
                $this->fail("Expected AuthorizationException when deleting system role {$lockedName}.");
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }

        // Seeded admin/staff cannot be deleted or renamed
        $staffRole = Role::findByName('staff', 'web');
        try {
            $service->updateRole($superAdmin, $staffRole->id, 'renamed_staff', ['bookings.view']);
            $this->fail('Expected AuthorizationException when renaming seeded staff role.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Reserved names rejected on create
        try {
            $service->createCustomRole($superAdmin, 'super_admin', []);
            $this->fail('Expected ValidationException for reserved role name.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
        }
    }

    public function test_critical_permission_escalation_tampered_permissions_and_self_lockout_are_blocked(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.sec@example.test');
        $delegatedAdmin = $this->createAdminUser('admin', 'delegated.rbac@example.test');
        $delegatedAdmin->givePermissionTo('roles.manage');

        $service = app(RbacManagementService::class);

        // Non-super_admin cannot grant critical permissions on create
        try {
            $service->createCustomRole($delegatedAdmin, 'rogue_role', ['users.manage']);
            $this->fail('Expected AuthorizationException when non-super_admin grants critical permission.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Tampered / nonexistent permission rejected
        try {
            $service->createCustomRole($superAdmin, 'bad_perm_role', ['nonexistent.permission']);
            $this->fail('Expected ValidationException for invalid permission.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('selectedPermissions', $e->errors());
        }

        // Self-lockout protection: user relying solely on admin role's roles.manage cannot remove it
        $adminRole = Role::findByName('admin', 'web');
        $service->updateRole($superAdmin, $adminRole->id, null, ['roles.manage', 'bookings.view']);

        $adminWithRolePerm = $this->createAdminUser('admin', 'selflock@example.test');

        try {
            $service->updateRole($adminWithRolePerm, $adminRole->id, null, ['bookings.view']);
            $this->fail('Expected ValidationException for self-lockout.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('selectedPermissions', $e->errors());
        }
    }

    public function test_updating_staff_role_permissions_refreshes_spatie_cache_immediately(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.cache@example.test');
        $staffUser = $this->createAdminUser('staff', 'staff.cache@example.test');
        $staffRole = Role::findByName('staff', 'web');

        $this->assertFalse($staffUser->can('customers.manage'));

        Livewire::actingAs($superAdmin)
            ->test(RolesIndex::class)
            ->call('openEdit', $staffRole->id)
            ->set('selectedPermissions', ['bookings.view', 'customers.manage'])
            ->call('saveRole')
            ->assertHasNoErrors();

        $this->assertTrue($staffUser->fresh()->can('customers.manage'));
        $this->assertFalse($staffUser->fresh()->can('support.manage'));

        $log = ActivityLog::query()->where('action', 'role.permissions_updated')->latest('id')->firstOrFail();
        $this->assertContains('customers.manage', $log->new_values['permissions'] ?? []);
    }

    private function createAdminUser(string $role, string $email): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }
}
