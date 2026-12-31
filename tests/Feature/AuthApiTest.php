<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\AuthAuditLog;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        DB::table('system_settings')->insert([
            ['group' => 'auth_otp', 'key' => 'otp_enabled', 'value' => '1', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
            ['group' => 'auth_otp', 'key' => 'whatsapp_otp_enabled', 'value' => '1', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
            ['group' => 'auth_otp', 'key' => 'default_otp_provider', 'value' => 'whatsapp', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function bindFakeProvider(?string &$capturedOtp): void
    {
        $this->app->instance(
            OtpProviderInterface::class,
            new class($capturedOtp) implements OtpProviderInterface
            {
                public function __construct(private mixed &$capturedOtp) {}

                public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
                {
                    $this->capturedOtp = $otp;

                    return new OtpDeliveryResult(true, 'sent', 'fake-auth-ref');
                }
            }
        );
    }

    public function test_customer_registration_and_login_with_verified_otp(): void
    {
        Log::spy();
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '9876543210',
            'purpose' => 'register',
        ])->assertOk();

        $registerOtp = (string) $capturedOtp;

        $regResp = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Aarav Sharma',
            'phone' => '9876543210',
            'otp' => $registerOtp,
            'gender' => 'male',
            'roles' => ['super_admin'], // must be ignored
        ]);

        $regResp->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.phone', '+919876543210')
            ->assertJsonPath('data.user.roles', ['customer']);

        $this->assertStringNotContainsString($registerOtp, $regResp->getContent());

        $user = User::where('phone', '+919876543210')->firstOrFail();
        $this->assertTrue($user->hasRole('customer'));
        $this->assertFalse($user->hasRole('super_admin'));
        $this->assertDatabaseCount('customer_profiles', 1);

        // /api/v1/user compatibility
        $this->withToken($regResp->json('data.token'))
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        // Reusing registration OTP must fail
        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Aarav Duplicate',
            'phone' => '9876543210',
            'otp' => $registerOtp,
        ])->assertStatus(409);

        // Request login OTP and log in
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'login',
        ])->assertOk();

        $loginResp = $this->postJson('/api/v1/auth/login/customer', [
            'phone' => '+919876543210',
            'otp' => (string) $capturedOtp,
            'device_name' => 'pixel-8',
        ]);

        $loginResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $user->id);

        Log::shouldNotHaveReceived('info');
        $this->assertStringNotContainsString((string) $capturedOtp, AuthAuditLog::all()->toJson());
    }

    public function test_mistri_registration_starts_pending_and_blocks_client_privilege_escalation(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '9811112222',
            'purpose' => 'register',
        ])->assertOk();

        $regResp = $this->postJson('/api/v1/auth/register/mistri', [
            'name' => 'Ramesh Mistri',
            'phone' => '9811112222',
            'otp' => (string) $capturedOtp,
            'experience_years' => 7,
            'service_area_summary' => 'Salt Lake, Kolkata',
            'verification_status' => 'verified', // must be ignored
            'roles' => ['admin', 'super_admin'], // must be ignored
        ]);

        $regResp->assertStatus(201)
            ->assertJsonPath('data.user.roles', ['mistri'])
            ->assertJsonPath('data.mistri_profile.verification_status', 'pending');

        $user = User::where('phone', '+919811112222')->firstOrFail();
        $this->assertTrue($user->hasRole('mistri'));
        $this->assertFalse($user->hasRole('admin'));
        $this->assertSame(MistriVerificationStatus::Pending, $user->mistriProfile->verification_status);
        $this->assertFalse($user->mistriProfile->isVerified());

        // Mistri login succeeds for Mistri role
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919811112222',
            'purpose' => 'login',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login/mistri', [
            'phone' => '+919811112222',
            'otp' => (string) $capturedOtp,
        ])->assertOk()
            ->assertJsonPath('data.user.roles', ['mistri']);
    }

    public function test_role_isolation_wrong_purpose_and_otp_bypass_are_rejected(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        // Register a Customer
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919822223333',
            'purpose' => 'register',
        ])->assertOk();

        // Wrong purpose: using a 'register' OTP for login must fail
        $this->postJson('/api/v1/auth/login/customer', [
            'phone' => '+919822223333',
            'otp' => (string) $capturedOtp,
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Customer Only',
            'phone' => '+919822223333',
            'otp' => (string) $capturedOtp,
        ])->assertStatus(201);

        // Customer cannot log in via Mistri endpoint
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919822223333',
            'purpose' => 'login',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login/mistri', [
            'phone' => '+919822223333',
            'otp' => (string) $capturedOtp,
        ])->assertStatus(403);

        // Client cannot bypass OTP with verified=true
        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Bypass Attempt',
            'phone' => '+919833334444',
            'verified' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('otp');

        // Login for unknown account does not silently create user
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919844445555',
            'purpose' => 'login',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login/customer', [
            'phone' => '+919844445555',
            'otp' => (string) $capturedOtp,
        ])->assertStatus(401);

        $this->assertDatabaseMissing('users', ['phone' => '+919844445555']);
    }

    public function test_logout_revokes_only_current_token(): void
    {
        $user = User::create([
            'name' => 'Multi Device Customer',
            'phone' => '+919855556666',
        ]);
        $user->assignRole('customer');

        $tokenOne = $user->createToken('device-one', ['customer:*'])->plainTextToken;
        $tokenTwo = $user->createToken('device-two', ['customer:*'])->plainTextToken;

        $this->withToken($tokenOne)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenOne)
            ->getJson('/api/v1/user')
            ->assertUnauthorized();

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenTwo)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_auth_config_returns_public_settings_without_leaking_secrets(): void
    {
        IntegrationSetting::create([
            'category' => 'auth',
            'provider_key' => 'whatsapp_otp',
            'is_enabled' => true,
            'is_default' => true,
            'public_config' => ['template_name' => 'mistri_otp'],
            'encrypted_credentials' => ['api_key' => 'top-secret-fast2sms-key'],
        ]);

        $response = $this->getJson('/api/v1/auth/config');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.primary_method', 'whatsapp_otp')
            ->assertJsonPath('data.default_channel', 'whatsapp')
            ->assertJsonPath('data.otp.length', 6);

        $this->assertStringNotContainsString('top-secret-fast2sms-key', $response->getContent());
        $this->assertStringNotContainsString('encrypted_credentials', $response->getContent());
    }
}
