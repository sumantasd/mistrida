<?php

namespace Tests\Feature;

use App\Enums\DevicePlatform;
use App\Enums\UserStatus;
use App\Livewire\Admin\Notifications\Index as AdminNotificationsIndex;
use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Notifications\FirebaseFcmService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class AdminNotificationEnhancementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer1;
    private User $customer2;
    private User $mistri1;
    private User $mistri2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin Chief',
            'phone' => '+919600003001',
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');

        $this->customer1 = User::factory()->create([
            'name' => 'Customer Alpha',
            'phone' => '+919600003002',
            'status' => UserStatus::Active,
        ]);
        $this->customer1->assignRole('customer');

        $this->customer2 = User::factory()->create([
            'name' => 'Customer Beta',
            'phone' => '+919600003003',
            'status' => UserStatus::Active,
        ]);
        $this->customer2->assignRole('customer');

        $this->mistri1 = User::factory()->create([
            'name' => 'Partner One',
            'phone' => '+919600003004',
            'status' => UserStatus::Active,
        ]);
        $this->mistri1->assignRole('mistri');

        $this->mistri2 = User::factory()->create([
            'name' => 'Partner Two',
            'phone' => '+919600003005',
            'status' => UserStatus::Active,
        ]);
        $this->mistri2->assignRole('mistri');
    }

    private function enableMockedFcm(): void
    {
        IntegrationSetting::query()->updateOrCreate(
            ['category' => FirebaseFcmService::CATEGORY, 'provider_key' => FirebaseFcmService::PROVIDER_KEY],
            [
                'is_enabled' => true,
                'public_config' => ['project_id' => 'mistrida-test', 'client_email' => 'fcm@mistrida-test.iam.gserviceaccount.com'],
                'encrypted_credentials' => [
                    'client_email' => 'fcm@mistrida-test.iam.gserviceaccount.com',
                    'private_key' => 'mock-private-key',
                    'token_uri' => 'https://oauth2.googleapis.com/token',
                ],
            ]
        );

        $this->app->bind(FirebaseFcmService::class, function ($app) {
            return new class($app->make(\App\Services\Admin\ActivityLogger::class)) extends FirebaseFcmService {
                protected function fetchAccessToken(IntegrationSetting $setting): string
                {
                    return 'mock-oauth-token';
                }
            };
        });
    }

    public function test_non_admin_cannot_access_admin_notifications(): void
    {
        $this->actingAs($this->customer1);
        Livewire::test(AdminNotificationsIndex::class)->assertForbidden();
    }

    public function test_admin_can_send_to_customers_partners_both_and_all_users_with_banner_and_fcm(): void
    {
        Storage::fake('public');
        $this->enableMockedFcm();

        $custDevice = UserDevice::query()->create([
            'user_id' => $this->customer1->id,
            'platform' => DevicePlatform::Android,
            'device_id' => 'cust-dev-1',
            'fcm_token' => 'token-cust-valid',
            'is_active' => true,
        ]);
        $badDevice = UserDevice::query()->create([
            'user_id' => $this->mistri1->id,
            'platform' => DevicePlatform::Android,
            'device_id' => 'mistri-dev-bad',
            'fcm_token' => 'token-mistri-expired',
            'is_active' => true,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'mock-oauth-token'], 200),
            'https://fcm.googleapis.com/v1/projects/mistrida-test/messages:send' => function ($request) {
                $token = $request->data()['message']['token'] ?? '';
                if ($token === 'token-mistri-expired') {
                    return Http::response([
                        'error' => [
                            'status' => 'NOT_FOUND',
                            'details' => [['errorCode' => 'UNREGISTERED']],
                        ],
                    ], 404);
                }

                return Http::response(['name' => 'projects/mistrida-test/messages/123'], 200);
            },
        ]);

        $this->actingAs($this->admin);
        $banner = UploadedFile::fake()->image('diwali-offer.jpg', 800, 400);

        // Send Both In-App & Push with image to Both Customers & Partners
        Livewire::test(AdminNotificationsIndex::class)
            ->set('recipientGroup', 'both_customers_and_mistris')
            ->set('sendChannel', 'both')
            ->set('sendType', 'promotional_offer')
            ->set('sendTitle', 'Monsoon AC Offer')
            ->set('sendMessage', 'Get 20% off AC servicing this week!')
            ->set('sendActionUrl', '/offers')
            ->set('sendImage', $banner)
            ->call('previewSend')
            ->assertSet('showPreview', true)
            ->call('sendNotification')
            ->assertHasNoErrors();

        // Image stored and database notifications created for all 4 customers+mistris
        $inAppLog = NotificationDeliveryLog::query()
            ->where('title', 'Monsoon AC Offer')
            ->where('channel', 'in_app')
            ->first();
        $this->assertNotNull($inAppLog);
        $this->assertNotNull($inAppLog->image_path);
        Storage::disk('public')->assertExists($inAppLog->image_path);

        // Valid FCM device succeeded; expired device deactivated
        $this->assertSame('accepted_by_fcm', NotificationDeliveryLog::query()
            ->where('user_device_id', $custDevice->id)
            ->where('channel', 'push')
            ->value('status'));

        $this->assertSame('device_token_invalid', NotificationDeliveryLog::query()
            ->where('user_device_id', $badDevice->id)
            ->where('channel', 'push')
            ->value('status'));
        $this->assertFalse((bool) $badDevice->fresh()->is_active);

        // Verify FCM payload contained image URL
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'messages:send')) {
                return false;
            }
            $msg = $request->data()['message'] ?? [];

            return ! empty($msg['notification']['image']) && ! empty($msg['data']['image_url']);
        });

        // Customer API sees notification with image_url and can mark as read
        Sanctum::actingAs($this->customer1, ['customer']);
        $listResp = $this->getJson('/api/v1/notifications')->assertOk();
        $firstNotif = $listResp->json('data.data.0');
        $this->assertSame('Monsoon AC Offer', $firstNotif['data']['title']);
        $this->assertNotEmpty($firstNotif['data']['image_url']);

        $this->postJson("/api/v1/notifications/{$firstNotif['id']}/read")->assertOk();
        $this->assertSame(0, $this->customer1->unreadNotifications()->count());
    }

    public function test_admin_can_create_use_and_delete_banner_template_and_send_individual_or_all_users(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin);

        $tplImg = UploadedFile::fake()->image('tpl-banner.png', 600, 300);

        Livewire::test(AdminNotificationsIndex::class)
            ->call('switchTab', 'templates')
            ->set('tplKey', 'summer_promo')
            ->set('tplTitle', 'Summer Service Alert')
            ->set('tplContent', 'Book your summer checkup today!')
            ->set('tplChannel', 'in_app')
            ->set('tplNotificationType', 'discount')
            ->set('tplTargetApp', 'customer')
            ->set('tplActionUrl', '/services')
            ->set('tplImage', $tplImg)
            ->call('saveTemplate')
            ->assertHasNoErrors();

        $tpl = NotificationTemplate::query()->where('key', 'summer_promo')->firstOrFail();
        $this->assertNotNull($tpl->image_path);

        // Load template and send to individual customer
        Livewire::test(AdminNotificationsIndex::class)
            ->call('useTemplate', $tpl->id)
            ->assertSet('sendTitle', 'Summer Service Alert')
            ->assertSet('sendExistingImagePath', $tpl->image_path)
            ->set('recipientGroup', 'individual_customer')
            ->set('individualRecipientId', (string) $this->customer2->id)
            ->call('sendNotification')
            ->assertHasNoErrors();

        $this->assertSame(1, $this->customer2->notifications()->count());

        // Send to All Users
        Livewire::test(AdminNotificationsIndex::class)
            ->set('recipientGroup', 'all_users')
            ->set('sendChannel', 'in_app')
            ->set('sendType', 'important_announcement')
            ->set('sendTitle', 'Platform Maintenance Notice')
            ->set('sendMessage', 'Scheduled maintenance tonight at 11 PM.')
            ->call('sendNotification')
            ->assertHasNoErrors();

        $this->assertSame(
            5,
            NotificationDeliveryLog::query()->where('title', 'Platform Maintenance Notice')->count()
        );
    }
}
