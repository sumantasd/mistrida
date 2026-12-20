<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Notifications\Index as AdminNotificationsIndex;
use App\Livewire\Partner\Notifications as PartnerNotifications;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\NotificationDeliveryLog;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Booking\BookingService;
use App\Services\Notifications\FirebaseFcmService;
use App\Services\Notifications\PartnerBookingNotificationService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerBookingFcmNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;
    private User $otherPartner;
    private Service $service;
    private ServiceArea $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '+919500000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer', 'phone' => '+919500000002', 'status' => UserStatus::Active]);
        $this->customer->assignRole('customer');

        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $this->service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Switch Repair',
            'slug' => 'switch-repair',
            'pricing_type' => 'fixed',
            'base_price' => 250,
            'is_active' => true,
        ]);

        $this->partner = $this->createVerifiedPartner('Partner One', '+919500000003', 'MST-FCM1', $city->id, $category->id);
        $this->otherPartner = $this->createVerifiedPartner('Partner Two', '+919500000004', 'MST-FCM2', $city->id, $category->id);
    }

    private function createVerifiedPartner(string $name, string $phone, string $code, int $cityId, int $categoryId): User
    {
        $u = User::factory()->create(['name' => $name, 'phone' => $phone, 'status' => UserStatus::Active]);
        $u->assignRole('mistri');
        $prof = MistriProfile::query()->create([
            'user_id' => $u->id,
            'city_id' => $cityId,
            'provider_code' => $code,
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);
        $prof->categories()->attach($categoryId, ['is_active' => true]);
        $prof->serviceAreas()->attach($this->area->id);
        MistriServicePrice::query()->create([
            'mistri_profile_id' => $prof->id,
            'service_id' => $this->service->id,
            'price' => 250,
            'is_active' => true,
            'status' => MistriServicePrice::STATUS_APPROVED,
        ]);

        return $u;
    }

    private function fakeServiceAccountJson(string $projectId = 'mistrida-test'): string
    {
        return (string) json_encode([
            'type' => 'service_account',
            'project_id' => $projectId,
            'private_key_id' => 'key-123',
            'private_key' => "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQCtest\n-----END PRIVATE KEY-----\n",
            'client_email' => "firebase-adminsdk@{$projectId}.iam.gserviceaccount.com",
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }

    public function test_booking_creation_and_reassignment_notify_assigned_partner_in_app_without_duplicates(): void
    {
        $booking = app(BookingService::class)->createBooking($this->customer, [
            'service_id' => $this->service->id,
            'mistri_id' => $this->partner->id,
            'service_area_id' => $this->area->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '11:00 AM',
            'address_snapshot' => ['line_1' => 'Ranaghat', 'city' => 'Ranaghat'],
            'problem_description' => 'Switch replacement',
        ]);

        // Assigned partner received In-App notification; unrelated partner did NOT
        $this->assertSame(1, $this->partner->notifications()->count());
        $this->assertSame(0, $this->otherPartner->notifications()->count());

        $note = $this->partner->notifications()->first();
        $this->assertSame('New Booking Request!', $note->data['title']);
        $this->assertStringContainsString('Switch Repair', $note->data['message']);
        $this->assertStringContainsString("booking={$booking->id}", (string) $note->data['action_url']);

        // Idempotency: calling notifyNewBooking twice for same event does not duplicate
        app(PartnerBookingNotificationService::class)->notifyNewBooking($booking, 'created');
        $this->assertSame(1, $this->partner->notifications()->count());

        // Partner notification UI marks read and opens booking
        Livewire::actingAs($this->partner)
            ->test(PartnerNotifications::class)
            ->assertSee('New Booking Request!')
            ->call('openNotification', $note->id)
            ->assertRedirect(route('partner.bookings', ['booking' => $booking->id]));
        $this->assertNotNull($note->fresh()->read_at);

        // Reassign to Partner Two -> Partner Two receives notification
        app(BookingService::class)->reassignBookingWithConsent($this->admin, $booking->id, $this->otherPartner->id, true, 'phone', 'Customer requested');
        $this->assertSame(1, $this->otherPartner->notifications()->count());
    }

    public function test_failed_booking_transaction_does_not_dispatch_notification(): void
    {
        try {
            DB::transaction(function (): void {
                app(BookingService::class)->createBooking($this->customer, [
                    'service_id' => $this->service->id,
                    'mistri_id' => $this->partner->id,
                    'service_area_id' => $this->area->id,
                    'scheduled_date' => now()->addDay()->toDateString(),
                    'scheduled_time' => '12:00 PM',
                    'address_snapshot' => ['line_1' => 'Ranaghat', 'city' => 'Ranaghat'],
                    'problem_description' => 'Will rollback',
                ]);
                throw new \RuntimeException('Simulated outer transaction failure');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Booking::query()->count());
        $this->assertSame(0, $this->partner->notifications()->count());
    }

    public function test_fcm_config_security_delivery_invalid_token_deactivation_and_device_apis(): void
    {
        // Partner device token registration, multi-device, rotation, foreign-token guard, logout removal
        Sanctum::actingAs($this->partner, ['mistri']);
        $this->postJson('/api/v1/mistri/device-tokens', [
            'fcm_token' => 'token_android_partner_one_123456',
            'platform' => 'android',
            'device_id' => 'dev-1',
            'device_name' => 'Pixel 8',
        ])->assertStatus(201);

        $this->postJson('/api/v1/mistri/device-tokens', [
            'fcm_token' => 'token_android_partner_one_second_654321',
            'platform' => 'android',
            'device_id' => 'dev-2',
        ])->assertStatus(201);

        // Partner Two cannot hijack Partner One's active token
        Sanctum::actingAs($this->otherPartner, ['mistri']);
        $this->postJson('/api/v1/mistri/device-tokens', [
            'fcm_token' => 'token_android_partner_one_123456',
            'platform' => 'android',
            'device_id' => 'dev-other',
        ])->assertStatus(422);

        // Token rotation for Partner One
        Sanctum::actingAs($this->partner, ['mistri']);
        $this->postJson('/api/v1/mistri/device-tokens/refresh', [
            'old_fcm_token' => 'token_android_partner_one_123456',
            'new_fcm_token' => 'token_android_partner_one_rotated_999999',
            'platform' => 'android',
        ])->assertOk();

        // Admin saves Firebase Service Account JSON securely (never leaked in UI)
        $json = $this->fakeServiceAccountJson('mistrida-test');
        $fcm = \Mockery::mock(FirebaseFcmService::class, [app(\App\Services\Admin\ActivityLogger::class)])->makePartial();
        $fcm->shouldAllowMockingProtectedMethods()
            ->shouldReceive('fetchAccessToken')
            ->andReturn('fake_oauth_token');
        $this->app->instance(FirebaseFcmService::class, $fcm);
        $fcm->saveConfiguration('mistrida-test', $json, $this->admin, isEnabled: true);

        $publicStatus = $fcm->getPublicStatus();
        $this->assertTrue($publicStatus['is_configured']);
        $this->assertTrue($publicStatus['is_enabled']);
        $this->assertArrayNotHasKey('private_key', $publicStatus);

        // Admin UI renders FCM tab without exposing BEGIN PRIVATE KEY
        Livewire::actingAs($this->admin)
            ->test(AdminNotificationsIndex::class)
            ->call('switchTab', 'fcm')
            ->assertSee('Firebase Cloud Messaging')
            ->assertDontSee('BEGIN PRIVATE KEY');

        // Mock FCM HTTP v1: dev-1 rotated token succeeds, dev-2 returns UNREGISTERED -> deactivated!
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake_oauth_token'], 200),
            'https://fcm.googleapis.com/v1/projects/mistrida-test/messages:send' => function ($request) {
                $token = $request->data()['message']['token'] ?? '';
                if ($token === 'token_android_partner_one_second_654321') {
                    return Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404);
                }

                return Http::response(['name' => 'projects/mistrida-test/messages/msg-1'], 200);
            },
        ]);

        $booking = app(BookingService::class)->createBooking($this->customer, [
            'service_id' => $this->service->id,
            'mistri_id' => $this->partner->id,
            'service_area_id' => $this->area->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '03:00 PM',
            'address_snapshot' => ['line_1' => 'Ranaghat', 'city' => 'Ranaghat'],
            'problem_description' => 'Push test',
        ]);

        $this->assertSame(1, NotificationDeliveryLog::query()->where('booking_id', $booking->id)->where('channel', 'push')->where('status', 'accepted_by_fcm')->count());
        $this->assertSame(1, NotificationDeliveryLog::query()->where('booking_id', $booking->id)->where('channel', 'push')->where('status', 'device_token_invalid')->count());

        $invalidDevice = UserDevice::query()->where('device_id', 'dev-2')->firstOrFail();
        $this->assertFalse((bool) $invalidDevice->is_active);

        // Logout deletion deactivates remaining token
        Sanctum::actingAs($this->partner, ['mistri']);
        $this->deleteJson('/api/v1/mistri/device-tokens', [
            'fcm_token' => 'token_android_partner_one_rotated_999999',
        ])->assertOk();
        $this->assertFalse((bool) UserDevice::query()->where('device_id', 'dev-1')->firstOrFail()->is_active);
    }
}
