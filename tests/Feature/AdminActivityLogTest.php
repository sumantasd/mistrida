<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\AuthAuditLog;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class AdminActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_activity_logs_table_has_expected_append_only_schema(): void
    {
        $this->assertTrue(Schema::hasTable('activity_logs'));
        $this->assertTrue(Schema::hasColumns('activity_logs', [
            'id',
            'actor_id',
            'action',
            'subject_type',
            'subject_id',
            'summary',
            'old_values',
            'new_values',
            'ip_address',
            'user_agent',
            'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('activity_logs', 'updated_at'));
    }

    public function test_activity_logger_records_action_actor_subject_and_safe_values(): void
    {
        $actor = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $actor->assignRole('super_admin');

        $target = User::create([
            'name' => 'Staff Member',
            'email' => 'staff@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $target->assignRole('staff');

        $logger = app(ActivityLogger::class);

        $log = $logger->log(
            action: 'staff.status_changed',
            summary: 'Suspended staff account',
            actor: $actor,
            subject: $target,
            oldValues: [
                'status' => 'active',
                'name' => 'Staff Member',
                'password' => 'secret-old-password',
                'remember_token' => 'rem-123',
                'otp' => '123456',
                'api_key' => 'key-abc',
                'APP_KEY' => 'base64:secret',
            ],
            newValues: [
                'status' => 'suspended',
                'roles' => ['staff'],
                'password_confirmation' => 'secret-new-password',
                'fcm_token' => 'fcm-secret-token',
                'secret_key' => 'top-secret',
                'arbitrary_payload' => 'should-be-dropped',
            ],
            ipAddress: '10.0.0.5',
            userAgent: 'MistriTestAgent/1.0',
        );

        $this->assertDatabaseHas('activity_logs', [
            'id' => $log->id,
            'actor_id' => $actor->id,
            'action' => 'staff.status_changed',
            'subject_type' => $target->getMorphClass(),
            'subject_id' => $target->id,
            'summary' => 'Suspended staff account',
            'ip_address' => '10.0.0.5',
            'user_agent' => 'MistriTestAgent/1.0',
        ]);

        $fresh = $log->fresh();
        $this->assertTrue($fresh->actor->is($actor));
        $this->assertTrue($fresh->subject->is($target));

        $this->assertSame([
            'status' => 'active',
            'name' => 'Staff Member',
        ], $fresh->old_values);

        $this->assertSame([
            'status' => 'suspended',
            'roles' => ['staff'],
        ], $fresh->new_values);
    }

    public function test_activity_logger_handles_missing_actor_and_nested_secrets_safely(): void
    {
        $logger = app(ActivityLogger::class);

        $log = $logger->log(
            action: 'system.cleanup',
            summary: 'System action without authenticated user',
            actor: null,
            oldValues: [
                'notes' => [
                    'reason' => 'scheduled',
                    'api_token' => 'must-not-be-stored',
                    'client_secret' => 'must-not-be-stored',
                ],
            ],
            newValues: [
                'otp' => '999888',
            ],
        );

        $fresh = $log->fresh();
        $this->assertNull($fresh->actor_id);
        $this->assertNull($fresh->actor);
        $this->assertSame(['notes' => ['reason' => 'scheduled']], $fresh->old_values);
        $this->assertNull($fresh->new_values);
    }

    public function test_activity_logs_are_immutable_and_block_updates_and_deletes(): void
    {
        $log = app(ActivityLogger::class)->log(
            action: 'test.immutable',
            summary: 'Immutable entry',
        );

        $this->expectException(LogicException::class);
        $log->update(['summary' => 'Tampered']);
    }

    public function test_activity_logs_block_deletes(): void
    {
        $log = app(ActivityLogger::class)->log(
            action: 'test.immutable_delete',
            summary: 'Immutable entry',
        );

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_admin_auth_audit_logs_remain_intact_without_duplicating_to_activity_logs(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin.audit@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $admin->assignRole('admin');

        $this->post('/md-control-center/login', [
            'email' => 'admin.audit@example.test',
            'password' => 'Str0ng!Pass#99',
        ])->assertRedirect('/md-control-center');

        $this->post('/admin/logout')->assertRedirect('/md-control-center/login');

        $this->assertSame(2, AuthAuditLog::query()->where('user_id', $admin->id)->count());
        $this->assertSame(0, ActivityLog::query()->count());
    }
}
