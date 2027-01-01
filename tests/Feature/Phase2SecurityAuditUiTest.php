<?php

namespace Tests\Feature;

use App\Enums\AuthAuditStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\AuditLogs\Index as AuditLogsIndex;
use App\Models\ActivityLog;
use App\Models\AuthAuditLog;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class Phase2SecurityAuditUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9196666'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_unauthorized_users_are_rejected_from_audit_logs_web_and_api(): void
    {
        $adminWithoutPerm = $this->makeUser('admin', '00001');
        $staff = $this->makeUser('staff', '00002');
        $customer = $this->makeUser('customer', '00003');

        $this->get('/admin/audit-logs')->assertRedirect('/md-control-center/login');

        foreach ([$adminWithoutPerm, $staff, $customer] as $user) {
            $this->actingAs($user, 'web')->get('/admin/audit-logs')->assertForbidden();
            Sanctum::actingAs($user, ['admin']);
            $this->getJson('/api/v1/admin/audit-logs/activity')->assertForbidden();
            $this->getJson('/api/v1/admin/audit-logs/auth')->assertForbidden();
        }
    }

    public function test_super_admin_can_list_filter_paginate_and_inspect_activity_and_auth_logs_with_masking(): void
    {
        $superAdmin = $this->makeUser('super_admin', '00011');
        $actor = $this->makeUser('admin', '00012');

        for ($i = 1; $i <= 22; $i++) {
            ActivityLog::query()->create([
                'actor_id' => $actor->id,
                'action' => $i === 1 ? 'staff.updated' : 'booking.confirmed',
                'summary' => "Action summary #{$i}",
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'confirmed', 'api_secret' => 'raw_secret_val_999'],
                'ip_address' => '10.0.0.5',
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $authLog = AuthAuditLog::query()->create([
            'user_id' => $actor->id,
            'event' => 'admin_login_failed',
            'auth_method' => 'password',
            'identifier_masked' => 'a***@example.test',
            'status' => AuthAuditStatus::Failed,
            'ip_address' => '192.168.1.50',
            'meta' => ['reason' => 'bad_password', 'otp_token' => 'secret_otp_123'],
        ]);

        // Web route & Livewire UI
        $this->actingAs($superAdmin, 'web')
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertSee('Admin Activity Logs')
            ->assertSee('Authentication &amp; Security Logs', false);

        $component = Livewire::actingAs($superAdmin)
            ->test(AuditLogsIndex::class)
            ->assertSee('Action summary #1')
            ->set('activityAction', 'staff.updated')
            ->assertSee('Action summary #1')
            ->assertDontSee('Action summary #2')
            ->set('activityAction', '');

        $firstLog = ActivityLog::query()->where('action', 'staff.updated')->firstOrFail();
        $component->call('inspectActivity', $firstLog->id)
            ->assertSee('***REDACTED***')
            ->assertDontSee('raw_secret_val_999');

        // Switch to Auth & Security tab and filter
        $component->call('switchTab', 'auth')
            ->set('authStatus', 'failed')
            ->set('authIp', '192.168.1.50')
            ->assertSee('admin_login_failed')
            ->call('inspectAuth', $authLog->id)
            ->assertSee('***REDACTED***')
            ->assertDontSee('secret_otp_123');

        // API read-only endpoints + pagination + secret redaction
        Sanctum::actingAs($superAdmin, ['super_admin']);
        $apiActivity = $this->getJson('/api/v1/admin/audit-logs/activity')->assertOk();
        $this->assertSame(22, $apiActivity->json('data.total'));
        $this->assertStringNotContainsString('raw_secret_val_999', $apiActivity->getContent());

        $apiAuth = $this->getJson('/api/v1/admin/audit-logs/auth?status=failed')->assertOk();
        $this->assertSame(1, $apiAuth->json('data.total'));
        $this->assertStringNotContainsString('secret_otp_123', $apiAuth->getContent());

        // Read-only immutability on ActivityLog
        $this->expectException(LogicException::class);
        $firstLog->update(['summary' => 'tampered']);
    }
}
