<?php

namespace Tests\Feature;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Livewire\Admin\Settings\Index as AdminSettingsIndex;
use App\Models\CustomerProfile;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
use App\Services\Otp\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FlexibleAuthArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $mistri;
    private SystemSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');
        Permission::findOrCreate('auth.settings.manage', 'web');
        $superAdminRole->givePermissionTo('auth.settings.manage');

        $this->admin = User::factory()->create([
            'name' => 'Admin',
            'phone' => '+919700000001',
            'password' => bcrypt('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create([
            'name' => 'Customer',
            'phone' => '+919700000002',
            'password' => bcrypt('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->customer->id]);

        $this->mistri = User::factory()->create([
            'name' => 'Mistri',
            'phone' => '+919700000003',
            'password' => bcrypt('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->mistri->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'provider_code' => 'MST-FLEX01',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);

        $this->settings = app(SystemSettingsService::class);
    }

    public function test_default_auth_config_is_production_safe_and_otp_is_disabled(): void
    {
        $this->getJson('/api/v1/auth/config')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.password_login_enabled', true)
            ->assertJsonPath('data.otp_enabled', false)
            ->assertJsonPath('data.otp_providers.whatsapp', false)
            ->assertJsonPath('data.otp_providers.firebase', false)
            ->assertJsonPath('data.otp_providers.msg91', false)
            ->assertJsonPath('data.default_otp_provider', null);

        // OTP endpoints safely reject when OTP Master Switch is OFF
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919700000002',
            'channel' => 'whatsapp',
            'purpose' => 'login',
        ])->assertForbidden();

        $this->postJson('/api/v1/auth/firebase/verify', [
            'id_token' => str_repeat('a', 40),
            'role' => 'customer',
        ])->assertForbidden();

        // Password registration works when OTP is disabled (requires valid recovery email)
        $reg = $this->postJson('/api/v1/auth/register/customer/password', [
            'name' => 'New Flutter Customer',
            'phone' => '9700000099',
            'email' => 'newcust@mistrida.test',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
        ])->assertCreated()->assertJsonPath('success', true);
        $this->assertNotEmpty($reg->json('data.token'));
    }

    public function test_admin_settings_toggles_password_login_and_otp_master_switch_override(): void
    {
        // 1. Enable whatsapp_otp_enabled but keep otp_enabled OFF -> Master Switch overrides!
        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => true,
            'otp_enabled' => false,
            'whatsapp_otp_enabled' => true,
            'default_otp_provider' => 'whatsapp',
        ], $this->admin);

        $this->getJson('/api/v1/auth/config')
            ->assertOk()
            ->assertJsonPath('data.otp_enabled', false)
            ->assertJsonPath('data.otp_providers.whatsapp', false)
            ->assertJsonPath('data.default_otp_provider', null);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919700000002',
            'channel' => 'whatsapp',
            'purpose' => 'login',
        ])->assertForbidden();

        // 2. Configure WhatsApp in Integrations, then turn Password Login OFF (with OTP ON) -> password login blocked
        $this->settings->saveAuthProviderConfig('whatsapp_otp', [
            'phone_number_id' => '1234567890',
            'template_name' => 'mistrida_otp',
            'access_token' => 'wa_secret_token_9999',
        ], $this->admin);

        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => false,
            'otp_enabled' => true,
            'whatsapp_otp_enabled' => true,
            'default_otp_provider' => 'whatsapp',
        ], $this->admin);

        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919700000002',
            'password' => 'Secret@123',
        ])->assertForbidden();

        // 3. Admin Livewire Settings UI saves provider config & encrypts secrets
        $this->actingAs($this->admin);
        Livewire::test(AdminSettingsIndex::class)
            ->set('authProviderForms.whatsapp_otp.phone_number_id', '1234567890')
            ->set('authProviderForms.whatsapp_otp.template_name', 'mistrida_otp')
            ->set('authProviderForms.whatsapp_otp.access_token', 'wa_secret_token_9999')
            ->call('saveAuthProvider', 'whatsapp_otp')
            ->assertSet('errorMessage', null);

        $waSetting = IntegrationSetting::query()->where('category', 'auth')->where('provider_key', 'whatsapp_otp')->firstOrFail();
        $this->assertSame('wa_secret_token_9999', $waSetting->encrypted_credentials['access_token']);

        // Never expose secret in /auth/config
        $configJson = $this->getJson('/api/v1/auth/config')->assertOk()->getContent();
        $this->assertStringNotContainsString('wa_secret_token_9999', $configJson);
    }

    public function test_whatsapp_and_msg91_otp_providers_dispatch_and_verify_with_mocked_http(): void
    {
        $this->settings->saveAuthProviderConfig('whatsapp_otp', [
            'phone_number_id' => '9988776655',
            'template_name' => 'mistri_auth_otp',
            'template_language' => 'en_US',
            'access_token' => 'wa_test_token',
        ], $this->admin);

        $this->settings->saveAuthProviderConfig('msg91_otp', [
            'template_id' => 'msg91_tpl_1',
            'sender_id' => 'MSTRDA',
            'auth_key' => 'msg91_secret_key',
        ], $this->admin);

        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => true,
            'otp_enabled' => true,
            'whatsapp_otp_enabled' => true,
            'msg91_otp_enabled' => true,
            'development_mode' => false,
            'otp_length' => 6,
            'expiry_seconds' => 300,
            'resend_cooldown_seconds' => 60,
            'max_attempts' => 5,
            'rate_limit_per_hour' => 5,
        ], $this->admin);

        $capturedWhatsappOtp = null;
        $capturedMsg91Otp = null;

        Http::fake([
            'https://graph.facebook.com/v21.0/9988776655/messages' => function ($request) use (&$capturedWhatsappOtp) {
                $capturedWhatsappOtp = data_get($request->data(), 'template.components.0.parameters.0.text');
                return Http::response(['messages' => [['id' => 'wamid.123']]], 200);
            },
            'https://control.msg91.com/api/v5/otp' => function ($request) use (&$capturedMsg91Otp) {
                $capturedMsg91Otp = $request->data()['otp'] ?? null;
                return Http::response(['type' => 'success', 'request_id' => 'req_msg91_1'], 200);
            },
        ]);

        $otpService = app(OtpService::class);

        // WhatsApp OTP send & verify
        $otpService->send('+919700000002', OtpChannel::WhatsApp, OtpPurpose::Login);
        $this->assertNotNull($capturedWhatsappOtp);
        $this->postJson('/api/v1/auth/login/customer', [
            'phone' => '+919700000002',
            'channel' => 'whatsapp',
            'otp' => $capturedWhatsappOtp,
        ])->assertOk()->assertJsonPath('success', true);

        // MSG91 SMS OTP send & verify
        $otpService->send('+919700000003', OtpChannel::Sms, OtpPurpose::Login);
        $this->assertNotNull($capturedMsg91Otp);
        $this->postJson('/api/v1/auth/login/mistri', [
            'phone' => '+919700000003',
            'channel' => 'sms',
            'otp' => $capturedMsg91Otp,
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_firebase_phone_auth_verifies_rs256_jwt_and_enforces_role_isolation(): void
    {
        $this->settings->saveAuthProviderConfig('firebase_otp', [
            'project_id' => 'mistrida-prod-test',
        ], $this->admin);

        $this->settings->updateAuthOtpSettings([
            'password_login_enabled' => true,
            'otp_enabled' => true,
            'firebase_otp_enabled' => true,
            'default_otp_provider' => 'firebase',
        ], $this->admin);

        // Generate an ephemeral RSA keypair + X.509 cert for testing RS256 verification (portable on Windows)
        $cnfPath = tempnam(sys_get_temp_dir(), 'ossl_');
        file_put_contents($cnfPath, "[req]\ndistinguished_name=dn\n[dn]\n[v3_ca]\n");
        $osslArgs = ['config' => $cnfPath, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $privateKey = openssl_pkey_new($osslArgs);
        $csr = openssl_csr_new(['commonName' => 'mistrida-test'], $privateKey, $osslArgs);
        $x509 = openssl_csr_sign($csr, null, $privateKey, 1, $osslArgs);
        openssl_x509_export($x509, $certPem);
        @unlink($cnfPath);

        Cache::forget('auth:firebase_jwks_certs');
        Http::fake([
            'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com' => Http::response([
                'test-kid-1' => $certPem,
            ], 200),
        ]);

        $signJwt = function (array $claims) use ($privateKey): string {
            $b64 = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
            $header = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-kid-1'], JSON_THROW_ON_ERROR));
            $payload = $b64(json_encode($claims, JSON_THROW_ON_ERROR));
            openssl_sign("{$header}.{$payload}", $sig, $privateKey, OPENSSL_ALGO_SHA256);

            return "{$header}.{$payload}.".$b64($sig);
        };

        $validToken = $signJwt([
            'aud' => 'mistrida-prod-test',
            'iss' => 'https://securetoken.google.com/mistrida-prod-test',
            'sub' => 'firebase-uid-cust-1',
            'iat' => time() - 10,
            'exp' => time() + 300,
            'phone_number' => '+919700000002',
        ]);

        // 1. Valid customer Firebase token succeeds
        $this->postJson('/api/v1/auth/firebase/verify', [
            'id_token' => $validToken,
            'role' => 'customer',
        ])->assertOk()->assertJsonPath('success', true);

        // 2. Customer phone token cannot log into Mistri role
        $this->postJson('/api/v1/auth/firebase/verify', [
            'id_token' => $validToken,
            'role' => 'mistri',
        ])->assertForbidden();

        // 3. Expired token rejected
        $expiredToken = $signJwt([
            'aud' => 'mistrida-prod-test',
            'iss' => 'https://securetoken.google.com/mistrida-prod-test',
            'sub' => 'firebase-uid-cust-1',
            'iat' => time() - 600,
            'exp' => time() - 10,
            'phone_number' => '+919700000002',
        ]);
        $this->postJson('/api/v1/auth/firebase/verify', [
            'id_token' => $expiredToken,
            'role' => 'customer',
        ])->assertStatus(401);

        // 4. Admin account rejected even with valid Firebase phone claim
        $adminToken = $signJwt([
            'aud' => 'mistrida-prod-test',
            'iss' => 'https://securetoken.google.com/mistrida-prod-test',
            'sub' => 'firebase-uid-admin-1',
            'iat' => time() - 10,
            'exp' => time() + 300,
            'phone_number' => '+919700000001',
        ]);
        $this->postJson('/api/v1/auth/firebase/verify', [
            'id_token' => $adminToken,
            'role' => 'customer',
        ])->assertForbidden();
    }

    public function test_auth_otp_and_integrations_tabs_maintain_single_source_of_truth(): void
    {
        $this->actingAs($this->admin);

        // 1. Auth & OTP tab has toggles and read-only status, no credential forms
        Livewire::test(AdminSettingsIndex::class, ['activeTab' => 'auth_otp'])
            ->assertSee('Provider Configuration Status')
            ->assertSee('Configure Credentials in Integrations')
            ->assertDontSee('wire:submit="saveAuthProvider');

        // 2. Integrations tab has organized sections and keeps Firebase Phone Auth separate from Firebase FCM
        Livewire::test(AdminSettingsIndex::class, ['activeTab' => 'integrations'])
            ->assertSee('Authentication Providers')
            ->assertSee('Payment Gateways')
            ->assertSee('Notifications & Communication')
            ->assertSee('Maps & Location')
            ->assertSee('Firebase Phone Authentication')
            ->assertSee('Firebase (FCM / Push)')
            ->set('authProviderForms.whatsapp_otp.phone_number_id', '11223344')
            ->set('authProviderForms.whatsapp_otp.template_name', 'otp_tpl')
            ->set('authProviderForms.whatsapp_otp.access_token', 'wa_secret_consolidated')
            ->call('saveAuthProvider', 'whatsapp_otp')
            ->assertSet('errorMessage', null);

        // Blank secret update preserves existing encrypted token and creates no duplicate row
        Livewire::test(AdminSettingsIndex::class, ['activeTab' => 'integrations'])
            ->set('authProviderForms.whatsapp_otp.environment', 'production')
            ->set('authProviderForms.whatsapp_otp.access_token', '')
            ->call('saveAuthProvider', 'whatsapp_otp')
            ->assertSet('errorMessage', null);

        $rows = IntegrationSetting::query()
            ->where('category', 'auth')
            ->where('provider_key', 'whatsapp_otp')
            ->get();
        $this->assertCount(1, $rows);
        $this->assertSame('wa_secret_consolidated', $rows->first()->encrypted_credentials['access_token']);

        // Saving credentials does NOT auto-enable WhatsApp OTP
        $this->getJson('/api/v1/auth/config')
            ->assertOk()
            ->assertJsonPath('data.otp_enabled', false)
            ->assertJsonPath('data.otp_providers.whatsapp', false);
    }
}
