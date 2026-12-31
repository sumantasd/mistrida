<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthPhase3SecurityRemediationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $noEmailCustomer;
    private SystemSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->admin = User::factory()->create([
            'name' => 'Admin',
            'phone' => '+919600000001',
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create([
            'name' => 'Customer',
            'phone' => '+919600000002',
            'email' => 'cust@mistrida.test',
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->customer->id]);

        $this->noEmailCustomer = User::factory()->create([
            'name' => 'No Email Customer',
            'phone' => '+919600000003',
            'email' => null,
            'status' => UserStatus::Active,
        ]);
        $this->noEmailCustomer->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->noEmailCustomer->id]);

        $this->settings = app(SystemSettingsService::class);
    }

    /**
     * @return array{privateKey: \OpenSSLAsymmetricKey, certPem: string}
     */
    private function generateRsaCert(): array
    {
        $cnfPath = tempnam(sys_get_temp_dir(), 'ossl_p3_');
        file_put_contents($cnfPath, "[req]\ndistinguished_name=dn\n[dn]\n[v3_ca]\n");
        $osslArgs = ['config' => $cnfPath, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $privateKey = openssl_pkey_new($osslArgs);
        $csr = openssl_csr_new(['commonName' => 'mistrida-test'], $privateKey, $osslArgs);
        $x509 = openssl_csr_sign($csr, null, $privateKey, 1, $osslArgs);
        openssl_x509_export($x509, $certPem);
        @unlink($cnfPath);

        return ['privateKey' => $privateKey, 'certPem' => $certPem];
    }

    private function signJwt(string $kid, \OpenSSLAsymmetricKey $privateKey, array $claims): string
    {
        $b64 = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid], JSON_THROW_ON_ERROR));
        $payload = $b64(json_encode($claims, JSON_THROW_ON_ERROR));
        openssl_sign("{$header}.{$payload}", $sig, $privateKey, OPENSSL_ALGO_SHA256);

        return "{$header}.{$payload}.".$b64($sig);
    }

    public function test_firebase_certificate_rotation_and_refresh_cooldown_protection(): void
    {
        $this->settings->saveAuthProviderConfig('firebase_otp', ['project_id' => 'mistrida-rot'], $this->admin);
        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => true,
            'otp_enabled' => true,
            'firebase_otp_enabled' => true,
        ], $this->admin);

        $oldKey = $this->generateRsaCert();
        $newKey = $this->generateRsaCert();

        // Seed stale cache with old kid
        Cache::put('auth:firebase_jwks_certs', ['old-kid' => $oldKey['certPem']], now()->addMinutes(30));
        Cache::forget('auth:firebase_jwks_refresh_cooldown');

        Http::fake([
            'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com' => Http::sequence()
                ->push(['old-kid' => $oldKey['certPem'], 'rotated-kid' => $newKey['certPem']], 200)
                ->push([], 500),
        ]);

        $claims = [
            'aud' => 'mistrida-rot',
            'iss' => 'https://securetoken.google.com/mistrida-rot',
            'sub' => 'uid-1',
            'iat' => time() - 10,
            'exp' => time() + 300,
            'phone_number' => '+919600000002',
        ];

        // 1. Valid cached kid -> 0 HTTP requests
        $cachedToken = $this->signJwt('old-kid', $oldKey['privateKey'], $claims);
        $this->postJson('/api/v1/auth/firebase/verify', ['id_token' => $cachedToken, 'role' => 'customer'])->assertOk();
        Http::assertSentCount(0);

        // 2. Rotated kid missing from cache -> refreshes once and succeeds
        $rotatedToken = $this->signJwt('rotated-kid', $newKey['privateKey'], $claims);
        $this->postJson('/api/v1/auth/firebase/verify', ['id_token' => $rotatedToken, 'role' => 'customer'])->assertOk();
        Http::assertSentCount(1);

        // 3. Repeated unknown kids do NOT trigger repeated HTTP calls within cooldown
        $bogusToken = $this->signJwt('unknown-kid', $newKey['privateKey'], $claims);
        $this->postJson('/api/v1/auth/firebase/verify', ['id_token' => $bogusToken, 'role' => 'customer'])->assertStatus(401);
        $this->postJson('/api/v1/auth/firebase/verify', ['id_token' => $bogusToken, 'role' => 'customer'])->assertStatus(401);
        Http::assertSentCount(1);

        // 4. Google endpoint unavailable when cache empty -> rejects 401 safely
        Cache::forget('auth:firebase_jwks_certs');
        Cache::forget('auth:firebase_jwks_refresh_cooldown');
        $this->postJson('/api/v1/auth/firebase/verify', ['id_token' => $rotatedToken, 'role' => 'customer'])->assertStatus(401);
    }

    public function test_registration_enforces_individual_provider_toggles_and_configuration_readiness(): void
    {
        // OTP ON + MSG91 ON, but WhatsApp OFF -> WhatsApp registration rejected
        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => true,
            'otp_enabled' => true,
            'whatsapp_otp_enabled' => false,
            'msg91_otp_enabled' => true,
            'development_mode' => true,
        ], $this->admin);

        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Blocked WA Customer',
            'phone' => '9600000091',
            'channel' => 'whatsapp',
            'otp' => '123456',
        ])->assertForbidden();

        // WhatsApp ON + development_mode OFF, but unconfigured in Integrations -> rejected
        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => true,
            'otp_enabled' => true,
            'whatsapp_otp_enabled' => true,
            'development_mode' => false,
        ], $this->admin);

        $this->postJson('/api/v1/auth/register/mistri', [
            'name' => 'Unconfigured WA Mistri',
            'phone' => '9600000092',
            'channel' => 'whatsapp',
            'otp' => '123456',
        ])->assertForbidden();
    }

    public function test_admin_auth_settings_prevent_lockout_when_no_configured_method_is_enabled(): void
    {
        // 1. Password OFF + OTP ON + all providers OFF -> rejected
        try {
            $this->settings->updateAuthOtpSettings([
                'password_login_enabled' => false,
                'otp_enabled' => true,
                'whatsapp_otp_enabled' => false,
                'firebase_otp_enabled' => false,
                'msg91_otp_enabled' => false,
            ], $this->admin);
            $this->fail('Expected ValidationException when no OTP provider is enabled.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password_login_enabled', $e->errors());
        }

        // 2. Password OFF + OTP ON + WhatsApp ON, but NOT configured in Integrations -> rejected
        try {
            $this->settings->updateAuthOtpSettings([
                'password_login_enabled' => false,
                'otp_enabled' => true,
                'whatsapp_otp_enabled' => true,
            ], $this->admin);
            $this->fail('Expected ValidationException when enabled OTP provider is unconfigured.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password_login_enabled', $e->errors());
        }

        // 3. Configure WhatsApp in Integrations -> now Password OFF + OTP ON + WhatsApp ON succeeds
        $this->settings->saveAuthProviderConfig('whatsapp_otp', [
            'phone_number_id' => '12345',
            'template_name' => 'otp_tpl',
            'access_token' => 'wa_tok',
        ], $this->admin);

        $saved = $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => false,
            'otp_enabled' => true,
            'whatsapp_otp_enabled' => true,
        ], $this->admin);

        $this->assertFalse($saved['password_login_enabled']);
        $this->assertTrue($saved['otp_enabled']);
    }

    public function test_forgot_password_does_not_create_undeliverable_tokens_and_password_register_requires_email(): void
    {
        // Email-less user returns generic 200 but creates NO password_reset_tokens row
        $this->postJson('/api/v1/auth/forgot-password', [
            'phone' => '+919600000003',
            'role' => 'customer',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => '+919600000003',
        ]);

        // Password registration without email fails validation (422)
        $this->postJson('/api/v1/auth/register/customer/password', [
            'name' => 'No Email Reg',
            'phone' => '9600000095',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }
}
