<?php

namespace Tests\Feature;

use App\Enums\DevicePlatform;
use App\Enums\UserStatus;
use App\Jobs\DispatchScheduledNotificationJob;
use App\Livewire\Admin\Notifications\Index as AdminNotificationsIndex;
use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\ScheduledNotification;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Admin\ActivityLogger;
use App\Services\Notifications\FirebaseFcmService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class UniversalNotificationEngineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer1;
    private User $customer2;
    private User $partner1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '+919600005001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer1 = User::factory()->create(['name' => 'Cust 1', 'phone' => '+919600005002', 'status' => UserStatus::Active]);
        $this->customer1->assignRole('customer');

        $this->customer2 = User::factory()->create(['name' => 'Cust 2', 'phone' => '+919600005003', 'status' => UserStatus::Active]);
        $this->customer2->assignRole('customer');

        $this->partner1 = User::factory()->create(['name' => 'Partner 1', 'phone' => '+919600005004', 'status' => UserStatus::Active]);
        $this->partner1->assignRole('mistri');
    }

    private function enableMockedFcm(): void
    {
        IntegrationSetting::query()->updateOrCreate(
            ['category' => FirebaseFcmService::CATEGORY, 'provider_key' => FirebaseFcmService::PROVIDER_KEY],
            [
                'is_enabled' => true,
                'public_config' => ['project_id' => 'mistrida-b4611', 'client_email' => 'fcm@mistrida-b4611.iam.gserviceaccount.com'],
                'encrypted_credentials' => [
                    'client_email' => 'fcm@mistrida-b4611.iam.gserviceaccount.com',
                    'private_key' => 'mock-key',
                    'token_uri' => 'https://oauth2.googleapis.com/token',
                ],
            ]
        );

        $this->app->bind(FirebaseFcmService::class, function ($app) {
            return new class($app->make(ActivityLogger::class)) extends FirebaseFcmService {
                protected function fetchAccessToken(IntegrationSetting $setting): string
                {
                    return 'mock-oauth-token';
                }
            };
        });
    }

    public function test_anonymous_device_registration_refresh_and_linking_and_account_switching(): void
    {
        // 1. Anonymous customer device registration
        $resp = $this->postJson('/api/v1/auth/devices/anonymous', [
            'fcm_token' => 'anon-fcm-token-1234567890',
            'platform' => 'android',
            'app_type' => 'customer',
            'device_id' => 'pixel-8-abc',
            'device_name' => 'Pixel 8',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $deviceId = $resp->json('data.id');
        $device = UserDevice::query()->findOrFail($deviceId);
        $this->assertNull($device->user_id);
        $this->assertSame('customer', $device->app_type);

        // Duplicate registration updates rather than creating duplicate row
        $this->postJson('/api/v1/auth/devices/anonymous', [
            'fcm_token' => 'anon-fcm-token-1234567890',
            'platform' => 'android',
            'app_type' => 'customer',
            'device_id' => 'pixel-8-abc',
            'app_version' => '1.0.1',
        ])->assertOk();
        $this->assertSame(1, UserDevice::query()->count());

        // 2. Refresh anonymous token
        $this->postJson('/api/v1/auth/devices/anonymous/refresh', [
            'old_fcm_token' => 'anon-fcm-token-1234567890',
            'new_fcm_token' => 'anon-fcm-token-rotated-9999',
            'app_type' => 'customer',
            'device_id' => 'pixel-8-abc',
        ])->assertOk();

        // 3. Link anonymous device to authenticated Customer 1
        Sanctum::actingAs($this->customer1, ['customer']);
        $this->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'anon-fcm-token-rotated-9999',
            'platform' => 'android',
            'device_id' => 'pixel-8-abc',
        ])->assertOk();

        $this->assertSame($this->customer1->id, $device->fresh()->user_id);

        // 4. Customer 2 without allow_account_switch is rejected (422)
        Sanctum::actingAs($this->customer2, ['customer']);
        $this->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'anon-fcm-token-rotated-9999',
            'platform' => 'android',
            'device_id' => 'pixel-8-abc',
        ])->assertStatus(422);

        // 5. Customer 2 with allow_account_switch = true safely switches device ownership
        $this->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'anon-fcm-token-rotated-9999',
            'platform' => 'android',
            'device_id' => 'pixel-8-abc',
            'allow_account_switch' => true,
        ])->assertCreated();

        $this->assertSame(1, UserDevice::query()->where('is_active', true)->count());
        $this->assertSame($this->customer2->id, UserDevice::query()->where('is_active', true)->value('user_id'));

        // 6. Partner device registration keeps app_type = partner
        Sanctum::actingAs($this->partner1, ['mistri']);
        $this->postJson('/api/v1/mistri/device-tokens', [
            'fcm_token' => 'partner-fcm-token-1234567890',
            'platform' => 'android',
            'device_id' => 'partner-phone-1',
        ])->assertCreated();

        $this->assertSame('partner', UserDevice::query()->where('user_id', $this->partner1->id)->value('app_type'));
    }

    public function test_first_open_schedules_delayed_welcome_once_and_processes_without_duplicates(): void
    {
        Queue::fake();
        $this->enableMockedFcm();

        Http::fake([
            'https://fcm.googleapis.com/v1/projects/mistrida-b4611/messages:send' => Http::response(['name' => 'msg/1'], 200),
        ]);

        // First open schedules a 25-min delayed Welcome notification
        $first = $this->postJson('/api/v1/auth/devices/first-open', [
            'fcm_token' => 'first-open-token-1234567890',
            'platform' => 'android',
            'app_type' => 'customer',
            'device_id' => 'first-open-dev',
            'delay_minutes' => 25,
        ])->assertOk();

        $this->assertTrue($first->json('data.welcome_scheduled'));
        $deviceId = $first->json('data.device.id');
        Queue::assertPushed(DispatchScheduledNotificationJob::class, 1);

        // Second first-open call does NOT schedule a duplicate welcome
        $second = $this->postJson('/api/v1/auth/devices/first-open', [
            'fcm_token' => 'first-open-token-1234567890',
            'platform' => 'android',
            'app_type' => 'customer',
            'device_id' => 'first-open-dev',
        ])->assertOk();

        $this->assertFalse($second->json('data.welcome_scheduled'));
        $this->assertSame(1, ScheduledNotification::query()->count());

        // Move scheduled_for to past and run scheduler command
        $scheduled = ScheduledNotification::query()->firstOrFail();
        $scheduled->update(['scheduled_for' => now()->subMinute()]);

        $this->artisan('notifications:process-scheduled')->assertSuccessful();

        $this->assertSame('completed', $scheduled->fresh()->status);
        $this->assertNotNull(UserDevice::query()->findOrFail($deviceId)->welcome_sent_at);
        $this->assertSame(1, NotificationDeliveryLog::query()->where('user_device_id', $deviceId)->count());

        // Re-running scheduler does not dispatch again
        $this->artisan('notifications:process-scheduled')->assertSuccessful();
        $this->assertSame(1, NotificationDeliveryLog::query()->where('user_device_id', $deviceId)->count());
    }

    public function test_admin_can_send_to_anonymous_devices_schedule_cancel_and_retry_failed_push(): void
    {
        Queue::fake();
        $this->enableMockedFcm();

        $anonCust = UserDevice::query()->create([
            'user_id' => null,
            'app_type' => 'customer',
            'platform' => DevicePlatform::Android,
            'device_id' => 'anon-c1',
            'fcm_token' => 'anon-c1-token-1234567890',
            'is_active' => true,
        ]);
        $anonPartner = UserDevice::query()->create([
            'user_id' => null,
            'app_type' => 'partner',
            'platform' => DevicePlatform::Android,
            'device_id' => 'anon-p1',
            'fcm_token' => 'anon-p1-token-1234567890',
            'is_active' => true,
        ]);

        $shouldFail = true;
        Http::fake([
            'https://fcm.googleapis.com/v1/projects/mistrida-b4611/messages:send' => function () use (&$shouldFail) {
                if ($shouldFail) {
                    return Http::response(['error' => ['status' => 'UNAVAILABLE']], 503);
                }

                return Http::response(['name' => 'msg/retry-ok'], 200);
            },
        ]);

        $this->actingAs($this->admin);

        // 1. Send to anonymous_customers (fails initially due to 503)
        Livewire::test(AdminNotificationsIndex::class)
            ->set('recipientGroup', 'anonymous_customers')
            ->set('sendChannel', 'push')
            ->set('sendType', 'promotional_offer')
            ->set('sendTitle', 'Install Bonus')
            ->set('sendMessage', 'Flat ₹50 off your first service!')
            ->call('sendNotification')
            ->assertHasNoErrors();

        $failedLog = NotificationDeliveryLog::query()->where('user_device_id', $anonCust->id)->firstOrFail();
        $this->assertSame('failed', $failedLog->status);
        $this->assertSame(0, NotificationDeliveryLog::query()->where('user_device_id', $anonPartner->id)->count());

        // 2. Retry failed push log -> succeeds
        $shouldFail = false;
        Livewire::test(AdminNotificationsIndex::class)
            ->call('retryLog', $failedLog->id)
            ->assertHasNoErrors();
        $this->assertSame('accepted_by_fcm', $failedLog->fresh()->status);

        // 3. Schedule for later & cancel
        Livewire::test(AdminNotificationsIndex::class)
            ->set('recipientGroup', 'all_active_devices')
            ->set('sendChannel', 'push')
            ->set('sendType', 'important_announcement')
            ->set('sendTitle', 'Weekend Offer')
            ->set('sendMessage', 'Book this weekend!')
            ->set('scheduleMode', 'later')
            ->set('scheduledFor', now('Asia/Kolkata')->addHours(2)->format('Y-m-d\TH:i'))
            ->call('sendNotification')
            ->assertHasNoErrors();

        $sched = ScheduledNotification::query()->where('title', 'Weekend Offer')->firstOrFail();
        $this->assertSame('pending', $sched->status);

        Livewire::test(AdminNotificationsIndex::class)
            ->call('cancelScheduled', $sched->id)
            ->assertHasNoErrors();
        $this->assertSame('cancelled', $sched->fresh()->status);
    }
}
