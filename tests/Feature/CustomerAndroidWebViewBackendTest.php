<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserStatus;
use App\Jobs\SendCustomerBookingFcmJob;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerAndroidWebViewBackendTest extends TestCase
{
    use RefreshDatabase;

    private User $customerA;
    private User $customerB;
    private User $mistri;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->customerA = User::factory()->create([
            'name' => 'Customer A',
            'phone' => '+919500010001',
            'email' => 'custa@mistrida.test',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->customerA->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->customerA->id]);

        $this->customerB = User::factory()->create([
            'name' => 'Customer B',
            'phone' => '+919500010002',
            'email' => 'custb@mistrida.test',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->customerB->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->customerB->id]);

        $this->mistri = User::factory()->create([
            'name' => 'Mistri A',
            'phone' => '+919500010003',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->mistri->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'provider_code' => 'MST-WV01',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);
    }

    public function test_webview_session_bridge_restores_session_blocks_replay_and_respects_revocation(): void
    {
        $custToken = $this->customerA->createToken('android-customer', ['customer'])->plainTextToken;
        $mistriToken = $this->mistri->createToken('android-mistri', ['mistri'])->plainTextToken;

        // 1. Unauthenticated and Mistri blocked
        $this->postJson('/api/v1/customer/webview/session-exchange')->assertUnauthorized();
        $this->withToken($mistriToken)->postJson('/api/v1/customer/webview/session-exchange')->assertForbidden();

        $this->app['auth']->forgetGuards();

        // 2. Customer exchanges token with open-redirect attempt -> sanitized to /customer/dashboard
        $exchange = $this->withToken($custToken)
            ->postJson('/api/v1/customer/webview/session-exchange', [
                'redirect_to' => 'https://evil.example.com/phish',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.redirect_to', '/customer/dashboard');

        $token = $exchange->json('data.exchange_token');
        $this->assertSame(64, strlen($token));

        // 3. Single-use restore logs Customer into web session
        $restore = $this->get('/customer/webview/restore?token='.$token);
        $restore->assertRedirect('/customer/dashboard');
        $this->assertAuthenticatedAs($this->customerA, 'web');

        // 4. Replay of same exchange token fails (401)
        $this->get('/customer/webview/restore?token='.$token)->assertStatus(401);

        // 5. Revoking Sanctum token invalidates unredeemed exchange token
        $exchange2 = $this->withToken($custToken)
            ->postJson('/api/v1/customer/webview/session-exchange', [
                'redirect_to' => '/customer/bookings/12',
            ])
            ->assertOk()
            ->assertJsonPath('data.redirect_to', '/customer/bookings/12');

        $token2 = $exchange2->json('data.exchange_token');
        $this->customerA->tokens()->delete();

        $this->get('/customer/webview/restore?token='.$token2)->assertStatus(401);

        // 6. Expired exchange token fails
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $this->flushSession();
        $exchange3 = $this->customerA->createToken('android-2', ['customer'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $res3 = $this->withToken($exchange3)->postJson('/api/v1/customer/webview/session-exchange')->assertOk();
        $token3 = $res3->json('data.exchange_token');
        Cache::forget('customer_webview_exchange:'.hash('sha256', $token3));

        $this->get('/customer/webview/restore?token='.$token3)->assertStatus(401);
    }

    public function test_webview_logout_synchronization_revokes_sanctum_and_invalidates_web_session(): void
    {
        $sanctumToken = $this->customerA->createToken('android-logout-sync', ['customer'])->plainTextToken;

        UserDevice::query()->create([
            'user_id' => $this->customerA->id,
            'platform' => 'android',
            'device_id' => 'cust-sync-dev-1',
            'fcm_token' => 'fcm_sync_token_1234567890',
            'is_active' => true,
        ]);

        // Exchange & restore WebView session
        $exchange = $this->withToken($sanctumToken)
            ->postJson('/api/v1/customer/webview/session-exchange', ['redirect_to' => '/customer/dashboard'])
            ->assertOk();

        $this->get('/customer/webview/restore?token='.$exchange->json('data.exchange_token'))
            ->assertRedirect('/customer/dashboard');
        $this->assertAuthenticatedAs($this->customerA, 'web');

        // 1. Native app calls /api/v1/customer/webview/logout
        $this->withToken($sanctumToken)
            ->postJson('/api/v1/customer/webview/logout', ['device_id' => 'cust-sync-dev-1'])
            ->assertOk()
            ->assertJsonPath('data.clear_webview_cookies', true);

        // Sanctum token is revoked & device token deactivated
        $this->assertSame(0, $this->customerA->tokens()->count());
        $this->assertFalse((bool) UserDevice::query()->where('device_id', 'cust-sync-dev-1')->value('is_active'));

        // Next WebView request is immediately invalidated and redirected to login
        $this->get('/customer/dashboard')->assertRedirect('/login');
        $this->assertGuest('web');

        // 2. Web /logout also revokes the linked Sanctum token
        $sanctumToken2 = $this->customerA->createToken('android-logout-sync-2', ['customer'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $exchange2 = $this->withToken($sanctumToken2)
            ->postJson('/api/v1/customer/webview/session-exchange', ['redirect_to' => '/customer/dashboard'])
            ->assertOk();

        $this->get('/customer/webview/restore?token='.$exchange2->json('data.exchange_token'))
            ->assertRedirect('/customer/dashboard');
        $this->assertSame(1, $this->customerA->tokens()->count());

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest('web');
        $this->assertSame(0, $this->customerA->tokens()->count());
    }

    public function test_branded_error_pages_render_for_web_and_api_returns_json(): void
    {
        $this->assertTrue(view()->exists('errors.404'));
        $this->assertTrue(view()->exists('errors.419'));
        $this->assertTrue(view()->exists('errors.500'));
        $this->assertTrue(view()->exists('errors.503'));

        foreach (['404', '419', '500', '503'] as $code) {
            $html = view("errors.{$code}")->render();
            $this->assertStringContainsString('Mistri Da', $html);
            $this->assertStringContainsString("Error {$code}", $html);
        }

        // API 404 returns JSON, never HTML
        $this->getJson('/api/v1/non-existent-endpoint-check')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_customer_fcm_device_registration_refresh_unregister_and_isolation(): void
    {
        $tokenA = $this->customerA->createToken('android-a', ['customer'])->plainTextToken;
        $tokenB = $this->customerB->createToken('android-b', ['customer'])->plainTextToken;
        $mistriToken = $this->mistri->createToken('android-m', ['mistri'])->plainTextToken;

        // Mistri cannot call customer device-tokens
        $this->withToken($mistriToken)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm_token_mistri_1234567890',
            'platform' => 'android',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();

        // Invalid token rejected
        $this->withToken($tokenA)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'short',
            'platform' => 'android',
        ])->assertStatus(422);

        // Register customer A device; raw fcm_token must not be exposed in JSON
        $reg = $this->withToken($tokenA)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm_customer_a_token_1234567890',
            'platform' => 'android',
            'device_id' => 'pixel-8-a',
            'device_name' => 'Pixel 8',
            'app_version' => '1.0.0',
        ])->assertCreated()->assertJsonPath('success', true);

        $this->assertStringNotContainsString('fcm_customer_a_token_1234567890', $reg->getContent());

        // Customer B cannot hijack Customer A's active token
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm_customer_a_token_1234567890',
            'platform' => 'android',
            'device_id' => 'pixel-8-b',
        ])->assertStatus(422);

        // Refresh token
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA)->postJson('/api/v1/customer/device-tokens/refresh', [
            'old_fcm_token' => 'fcm_customer_a_token_1234567890',
            'new_fcm_token' => 'fcm_customer_a_token_rotated_9876543210',
            'platform' => 'android',
            'device_id' => 'pixel-8-a',
        ])->assertOk()->assertJsonPath('success', true);

        $device = UserDevice::query()->where('user_id', $this->customerA->id)->firstOrFail();
        $this->assertSame('fcm_customer_a_token_rotated_9876543210', $device->fcm_token);
        $this->assertTrue($device->is_active);

        // Unregister on logout
        $this->withToken($tokenA)->deleteJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm_customer_a_token_rotated_9876543210',
        ])->assertOk()->assertJsonPath('data.unregistered_count', 1);

        $this->assertFalse($device->fresh()->is_active);
    }

    public function test_customer_booking_status_change_dispatches_fcm_job_when_configured(): void
    {
        Bus::fake([SendCustomerBookingFcmJob::class]);

        IntegrationSetting::query()->updateOrCreate(
            ['category' => 'push_notification', 'provider_key' => 'firebase_fcm'],
            [
                'is_enabled' => true,
                'public_config' => ['project_id' => 'mistrida-fcm-test'],
                'encrypted_credentials' => [
                    'project_id' => 'mistrida-fcm-test',
                    'client_email' => 'fcm@mistrida-fcm-test.iam.gserviceaccount.com',
                    'private_key' => "-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----",
                ],
            ]
        );

        UserDevice::query()->create([
            'user_id' => $this->customerA->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-1',
            'fcm_token' => 'fcm_active_customer_token_1234567890',
            'is_active' => true,
        ]);

        $cat = ServiceCategory::query()->create([
            'name' => 'Electrical',
            'slug' => 'electrical-wv',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'category_id' => $cat->id,
            'name' => 'Fan Repair',
            'slug' => 'fan-repair-wv',
            'base_price' => 199,
            'inspection_fee' => 99,
            'estimated_duration_minutes' => 60,
            'is_active' => true,
        ]);

        $booking = Booking::query()->create([
            'booking_number' => 'BK-WV-0001',
            'customer_id' => $this->customerA->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $service->id,
            'service_name_snapshot' => 'Fan Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 199,
            'inspection_fee_snapshot' => 99,
            'estimated_total_snapshot' => 298,
            'status' => BookingStatus::Accepted,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => now()->addMinutes(30)->format('h:i A'),
            'request_expires_at' => now()->addMinutes(30),
            'address_snapshot' => '123 Test Street',
            'problem_description' => 'Fan not spinning',
        ]);

        app(BookingService::class)->startJourney($this->mistri, $booking->id);

        Bus::assertDispatched(SendCustomerBookingFcmJob::class, function (SendCustomerBookingFcmJob $job) use ($booking) {
            return ($job->payloadData['booking_id'] ?? null) === (string) $booking->id
                && ($job->payloadData['type'] ?? null) === 'booking_status';
        });
    }
}
