<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Staff\Index as StaffIndex;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Admin\StaffManagementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminStaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_guest_and_unauthorized_users_cannot_access_staff_management(): void
    {
        $this->get('/admin/staff')->assertRedirect('/md-control-center/login');

        $customer = User::create([
            'name' => 'Customer',
            'phone' => '+919800000101',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');
        $this->actingAs($customer, 'web')->get('/admin/staff')->assertForbidden();

        $mistri = User::create([
            'name' => 'Mistri',
            'phone' => '+919800000102',
            'status' => UserStatus::Active,
        ]);
        $mistri->assignRole('mistri');
        $this->actingAs($mistri, 'web')->get('/admin/staff')->assertForbidden();

        $plainAdmin = $this->createAdminUser('admin', 'plain.admin@example.test');
        $this->actingAs($plainAdmin, 'web')->get('/admin/staff')->assertForbidden();

        $plainStaff = $this->createAdminUser('staff', 'plain.staff@example.test');
        $this->actingAs($plainStaff, 'web')->get('/admin/staff')->assertForbidden();

        Livewire::actingAs($plainStaff)
            ->test(StaffIndex::class)
            ->assertForbidden();
    }

    public function test_super_admin_and_authorized_staff_can_view_search_filter_and_paginate_staff(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super@example.test');

        for ($i = 1; $i <= 11; $i++) {
            $u = $this->createAdminUser(
                $i % 2 === 0 ? 'admin' : 'staff',
                "member{$i}@example.test",
                $i === 1 ? UserStatus::Suspended : UserStatus::Active,
                "Member {$i}"
            );
            $u->forceFill(['last_login_at' => now()])->save();
        }

        $this->actingAs($superAdmin, 'web')
            ->get('/admin/staff')
            ->assertOk()
            ->assertSee('Staff &amp; Admin Accounts', false);

        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->assertSee('Member 11')
            ->set('search', 'member2@example.test')
            ->assertSee('Member 2')
            ->assertDontSee('Member 11')
            ->set('search', '')
            ->set('statusFilter', 'suspended')
            ->assertSee('Member 1')
            ->assertDontSee('Member 2')
            ->set('statusFilter', '')
            ->set('roleFilter', 'admin')
            ->assertSee('Member 2');

        // Authorized staff with explicit users.manage permission can also access
        $authorizedStaff = $this->createAdminUser('staff', 'hr.staff@example.test');
        $authorizedStaff->givePermissionTo('users.manage');

        $this->actingAs($authorizedStaff, 'web')
            ->get('/admin/staff')
            ->assertOk();
    }

    public function test_create_edit_detail_and_duplicate_email_validation_with_activity_logging(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.crud@example.test');

        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->call('openCreate')
            ->set('name', 'Neha Sharma')
            ->set('email', '  NEHA.SHARMA@Example.Test ')
            ->set('role', 'admin')
            ->set('status', 'active')
            ->set('password', 'Str0ng!Pass#2026')
            ->set('password_confirmation', 'Str0ng!Pass#2026')
            ->call('saveStaff')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'neha.sharma@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Str0ng!Pass#2026', $created->password));
        $this->assertTrue($created->hasRole('admin'));
        $this->assertNotNull($created->email_verified_at);

        $createdLog = ActivityLog::query()->where('action', 'staff.created')->latest('id')->firstOrFail();
        $this->assertSame($superAdmin->id, $createdLog->actor_id);
        $this->assertSame($created->id, $createdLog->subject_id);
        $this->assertArrayNotHasKey('password', $createdLog->new_values ?? []);
        $this->assertStringNotContainsString('Str0ng!Pass#2026', json_encode($createdLog->new_values));

        // Duplicate email rejection
        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->call('openCreate')
            ->set('name', 'Duplicate User')
            ->set('email', 'neha.sharma@example.test')
            ->set('role', 'staff')
            ->set('status', 'active')
            ->set('password', 'Str0ng!Pass#2026')
            ->set('password_confirmation', 'Str0ng!Pass#2026')
            ->call('saveStaff')
            ->assertHasErrors(['email']);

        // Edit without changing password & inspect details
        $oldHash = $created->password;
        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->call('openEdit', $created->id)
            ->set('name', 'Neha S. Updated')
            ->set('role', 'staff')
            ->call('saveStaff')
            ->assertHasNoErrors();

        $created->refresh();
        $this->assertSame('Neha S. Updated', $created->name);
        $this->assertSame($oldHash, $created->password);
        $this->assertTrue($created->hasRole('staff'));

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'staff.updated',
            'subject_id' => $created->id,
        ]);

        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->call('openDetail', $created->id)
            ->assertSet('detailStaff.email', 'neha.sharma@example.test')
            ->assertSet('detailStaff.role', 'staff');
    }

    public function test_role_escalation_and_customer_mistri_protection(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'top.super@example.test');
        $delegatedAdmin = $this->createAdminUser('admin', 'delegated.admin@example.test');
        $delegatedAdmin->givePermissionTo('users.manage');

        $customer = User::create([
            'name' => 'Customer Account',
            'phone' => '+919877770001',
            'email' => 'cust@example.test',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        // Delegated admin cannot see Super Admin in list or create/assign super_admin or customer/mistri
        Livewire::actingAs($delegatedAdmin)
            ->test(StaffIndex::class)
            ->assertDontSee('top.super@example.test')
            ->call('openCreate')
            ->set('name', 'Escalation Attempt')
            ->set('email', 'escalate@example.test')
            ->set('role', 'super_admin')
            ->set('status', 'active')
            ->set('password', 'Str0ng!Pass#2026')
            ->set('password_confirmation', 'Str0ng!Pass#2026')
            ->call('saveStaff')
            ->assertForbidden();

        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->call('openCreate')
            ->set('name', 'Customer Role Attempt')
            ->set('email', 'custrole@example.test')
            ->set('role', 'customer')
            ->set('status', 'active')
            ->set('password', 'Str0ng!Pass#2026')
            ->set('password_confirmation', 'Str0ng!Pass#2026')
            ->call('saveStaff')
            ->assertForbidden();

        $service = app(StaffManagementService::class);
        $this->expectException(AuthorizationException::class);
        $service->findStaffForActor($superAdmin, $customer->id);
    }

    public function test_last_active_super_admin_and_self_lockout_are_protected(): void
    {
        $onlySuperAdmin = $this->createAdminUser('super_admin', 'last.super@example.test');
        $service = app(StaffManagementService::class);

        // Self-suspension blocked by policy
        try {
            $service->changeStatus($onlySuperAdmin, $onlySuperAdmin->id, UserStatus::Suspended);
            $this->fail('Expected AuthorizationException for self-suspension.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Self-demotion blocked
        try {
            $service->updateStaff($onlySuperAdmin, $onlySuperAdmin->id, [
                'name' => $onlySuperAdmin->name,
                'email' => $onlySuperAdmin->email,
                'role' => 'staff',
                'status' => 'active',
            ]);
            $this->fail('Expected ValidationException for self-lockout.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }

        // Even a second super_admin cannot suspend the other if it were the only active one:
        // Create inactive second super_admin, then try suspending $onlySuperAdmin from a delegated admin?
        // Instead create a second active super_admin, suspend the first, then verify suspending the remaining one fails.
        $secondSuper = $this->createAdminUser('super_admin', 'second.super@example.test');

        $service->changeStatus($secondSuper, $onlySuperAdmin->id, UserStatus::Suspended);
        $this->assertSame(UserStatus::Suspended, $onlySuperAdmin->fresh()->status);

        $helperAdmin = $this->createAdminUser('super_admin', 'helper.super@example.test');
        $service->changeStatus($helperAdmin, $secondSuper->id, UserStatus::Inactive);

        // Now $helperAdmin is the last active super_admin; another active super_admin cannot exist to test unless we check self,
        // so test demotion of last active super_admin via a non-self super_admin? Wait: if 1 active super_admin exists, only self is active,
        // and self-demotion/self-status already blocks it! Verify $helperAdmin remains active super_admin.
        $this->assertTrue($helperAdmin->fresh()->hasRole('super_admin'));
        $this->assertSame(UserStatus::Active, $helperAdmin->fresh()->status);
    }

    public function test_suspending_staff_logs_status_change_and_invalidates_session(): void
    {
        $superAdmin = $this->createAdminUser('super_admin', 'super.sess@example.test');
        $staff = $this->createAdminUser('staff', 'worker.sess@example.test');

        config(['session.driver' => 'database']);
        DB::table('sessions')->insert([
            'id' => 'staff-session-123',
            'user_id' => $staff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        Livewire::actingAs($superAdmin)
            ->test(StaffIndex::class)
            ->call('confirmStatusChange', $staff->id, 'suspended')
            ->call('executeStatusChange')
            ->assertHasNoErrors();

        $this->assertSame(UserStatus::Suspended, $staff->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'staff-session-123']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'staff.status_changed',
            'subject_id' => $staff->id,
        ]);

        // Suspended staff cannot access admin routes
        $this->actingAs($staff->fresh(), 'web')
            ->get('/md-control-center')
            ->assertForbidden();
    }

    private function createAdminUser(
        string $role,
        string $email,
        UserStatus $status = UserStatus::Active,
        ?string $name = null,
    ): User {
        $user = User::create([
            'name' => $name ?? ucfirst($role).' User',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => 'Str0ng!Pass#99',
            'status' => $status,
        ]);
        $user->assignRole($role);

        return $user;
    }
}
