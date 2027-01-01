<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Notifications\Index as NotificationsIndex;
use App\Models\ActivityLog;
use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Admin\NotificationManagementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2NotificationsTest extends TestCase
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
            'phone' => '+9193333'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_unauthorized_users_cannot_access_admin_notifications(): void
    {
        $staff = $this->makeUser('staff', '00001');
        $customer = $this->makeUser('customer', '00002');

        $this->get('/admin/notifications')->assertRedirect('/md-control-center/login');

        foreach ([$staff, $customer] as $user) {
            $this->actingAs($user, 'web')->get('/admin/notifications')->assertForbidden();
            Sanctum::actingAs($user, ['admin']);
            $this->getJson('/api/v1/admin/notifications')->assertForbidden();
            $this->postJson('/api/v1/admin/notifications/send', [])->assertForbidden();
        }
    }

    public function test_send_in_app_ownership_unread_count_mark_read_retry_templates_and_channel_restrictions(): void
    {
        $admin = $this->makeUser('admin', '00011');
        $customer1 = $this->makeUser('customer', '00012');
        $customer2 = $this->makeUser('customer', '00013');
        $mistri = $this->makeUser('mistri', '00014');

        $this->actingAs($admin, 'web')->get('/admin/notifications')->assertOk();

        // Template validation: unsupported variable fails, supported succeeds
        Sanctum::actingAs($admin, ['admin']);
        $this->postJson('/api/v1/admin/notifications/templates', [
            'key' => 'bad_tpl',
            'title' => 'Bad',
            'content' => 'Hello {{secret_password}}',
            'channel' => 'in_app',
        ])->assertStatus(422);

        $tplResp = $this->postJson('/api/v1/admin/notifications/templates', [
            'key' => 'welcome_in_app',
            'title' => 'Welcome to Mistri Da',
            'content' => 'Hello {{customer_name}}, welcome!',
            'channel' => 'in_app',
        ])->assertStatus(201);
        $templateId = (int) $tplResp->json('data.id');

        // Unconfigured external channel (whatsapp) is blocked
        $this->postJson('/api/v1/admin/notifications/send', [
            'recipient_ids' => [$customer1->id],
            'title' => 'WA Test',
            'message' => 'Hello',
            'channel' => 'whatsapp',
            'notification_type' => 'general',
        ])->assertStatus(422);

        // Recipient validation rejects non-customer/mistri or invalid IDs
        $this->postJson('/api/v1/admin/notifications/send', [
            'recipient_ids' => [$admin->id],
            'title' => 'Invalid target',
            'message' => 'Hello',
            'channel' => 'in_app',
            'notification_type' => 'general',
        ])->assertStatus(422);

        // Bulk send in_app to customer1 + mistri with idempotency key
        $sendResp = $this->postJson('/api/v1/admin/notifications/send', [
            'recipient_ids' => [$customer1->id, $mistri->id],
            'title' => 'Service Reminder',
            'message' => 'Your booking is scheduled tomorrow.',
            'channel' => 'in_app',
            'notification_type' => 'booking_update',
            'template_id' => $templateId,
            'idempotency_key' => 'batch-uniq-001',
        ])->assertStatus(201);

        $this->assertCount(2, $sendResp->json('data'));

        // Duplicate idempotency key is rejected
        $this->postJson('/api/v1/admin/notifications/send', [
            'recipient_ids' => [$customer1->id],
            'title' => 'Service Reminder',
            'message' => 'Your booking is scheduled tomorrow.',
            'channel' => 'in_app',
            'notification_type' => 'booking_update',
            'idempotency_key' => 'batch-uniq-001',
        ])->assertStatus(422);

        // Cannot delete template referenced by delivery logs
        $this->deleteJson("/api/v1/admin/notifications/templates/{$templateId}")->assertStatus(422);

        // Customer1 sees own notification, unread_count = 1; Customer2 cannot mark Customer1's notification read
        $notifId = $sendResp->json('data.0.notification_id');
        Sanctum::actingAs($customer1, ['customer']);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 1);

        Sanctum::actingAs($customer2, ['customer']);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->postJson("/api/v1/notifications/{$notifId}/read")->assertStatus(404);

        // Customer1 marks read -> unread_count becomes 0 & delivery log becomes read
        Sanctum::actingAs($customer1, ['customer']);
        $this->postJson("/api/v1/notifications/{$notifId}/read")->assertOk();
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);

        // Mistri marks all read
        Sanctum::actingAs($mistri, ['mistri']);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 1);
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.marked_count', 1);

        // Retry eligibility: delivered log cannot be retried; failed in_app log can be retried once
        Sanctum::actingAs($admin, ['admin']);
        $deliveredLogId = (int) $sendResp->json('data.0.id');
        $this->postJson("/api/v1/admin/notifications/{$deliveredLogId}/retry")->assertStatus(422);

        $failedLog = NotificationDeliveryLog::query()->create([
            'recipient_id' => $customer2->id,
            'recipient_type' => 'customer',
            'sender_id' => $admin->id,
            'channel' => 'in_app',
            'notification_type' => 'system_alert',
            'title' => 'Retry Test',
            'message' => 'Recovered alert',
            'status' => 'failed',
            'failed_at' => now(),
        ]);

        $this->postJson("/api/v1/admin/notifications/{$failedLog->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        // Retrying again after delivered is blocked
        $this->postJson("/api/v1/admin/notifications/{$failedLog->id}/retry")->assertStatus(422);

        // Livewire UI renders and saves settings
        Livewire::actingAs($admin)
            ->test(NotificationsIndex::class)
            ->call('switchTab', 'settings')
            ->set('bookingCreatedInApp', false)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertTrue(ActivityLog::query()->where('action', 'notification.sent')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'notification.retried')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'notification.settings_updated')->exists());
    }
}
