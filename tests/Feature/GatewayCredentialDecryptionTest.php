<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Gateway as AdminGatewayComponent;
use App\Models\IntegrationSetting;
use App\Models\IntegrationSettingHistory;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\Gateways\RazorpayGateway;
use App\Services\Notifications\FirebaseFcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GatewayCredentialDecryptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;
    private GatewayConfigService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        foreach (['payments.gateway.view', 'payments.gateway.manage', 'payments.gateway.test', 'payments.gateway.activate'] as $perm) {
            Permission::findOrCreate($perm, 'web');
            $superAdminRole->givePermissionTo($perm);
        }

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '9600000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer', 'phone' => '9600000002', 'status' => UserStatus::Active]);
        $this->customer->assignRole('customer');

        $this->partner = User::factory()->create(['name' => 'Partner', 'phone' => '9600000003', 'status' => UserStatus::Active]);
        $this->partner->assignRole('mistri');

        $this->service = app(GatewayConfigService::class);
    }

    public function test_valid_encrypted_credentials_decrypt_and_blank_or_unrelated_updates_preserve_them(): void
    {
        $this->service->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_valid1234',
            'key_secret' => 'rzp_secret_valid9876',
            'webhook_secret' => 'rzp_wh_valid5555',
            'callback_url' => 'https://mistrida.com/payments/callback',
        ], $this->admin);

        // 1. Valid credentials decrypt cleanly
        $resolved = $this->service->resolveProviderByKey('razorpay');
        $this->assertSame('rzp_test_valid1234', $resolved['credentials']['key_id']);
        $this->assertSame('rzp_secret_valid9876', $resolved['credentials']['key_secret']);

        // 2. Blank secret fields & unrelated setting update preserve existing credentials
        $this->actingAs($this->admin);
        Livewire::test(AdminGatewayComponent::class)
            ->set('forms.razorpay.callback_url', 'https://mistrida.com/payments/return')
            ->set('forms.razorpay.key_secret', '')
            ->call('saveProvider', 'razorpay')
            ->assertSet('errorMessage', null);

        $resolvedAfter = $this->service->resolveProviderByKey('razorpay');
        $this->assertSame('rzp_test_valid1234', $resolvedAfter['credentials']['key_id']);
        $this->assertSame('rzp_secret_valid9876', $resolvedAfter['credentials']['key_secret']);
        $this->assertSame('rzp_wh_valid5555', $resolvedAfter['credentials']['webhook_secret']);
    }

    public function test_invalid_encrypted_credentials_do_not_crash_gateway_page_and_can_be_replaced(): void
    {
        // Valid PhonePe credentials
        $this->service->updateProviderConfig('phonepe', [
            'environment' => 'sandbox',
            'merchant_id' => 'PGTESTPAYUAT86',
            'client_id' => 'pp_client_1',
            'client_secret' => 'pp_secret_1',
            'client_version' => '1',
        ], $this->admin);

        // Razorpay row with invalid/foreign-APP_KEY ciphertext
        $razorpay = IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'is_enabled' => false,
                'is_default' => false,
                'public_config' => ['environment' => 'sandbox', 'version' => 1],
                'encrypted_credentials' => ['key_id' => 'temp', 'key_secret' => 'temp'],
                'updated_by' => $this->admin->id,
            ]
        );

        $corruptPayload = base64_encode('{"iv":"AAAAAAAAAAAAAAAAAAAAAA==","value":"invalidciphertext","mac":"badmac"}');
        DB::table('integration_settings')
            ->where('id', $razorpay->id)
            ->update(['encrypted_credentials' => $corruptPayload]);

        // 1. Page loads HTTP 200 without DecryptException, shows warning, never leaks ciphertext, PhonePe remains intact
        $this->actingAs($this->admin);
        $this->get('/admin/finance/gateway')
            ->assertOk()
            ->assertSee('Reconfiguration Required')
            ->assertDontSee($corruptPayload);

        // 2. Testing or activating unreadable provider fails gracefully with ValidationException
        try {
            $this->service->activateProvider('razorpay', $this->admin);
            $this->fail('Expected ValidationException when activating unreadable credentials.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('provider_key', $e->errors());
        }

        // 3. Replacing unreadable credentials succeeds and keeps activation state unchanged (inactive)
        Livewire::test(AdminGatewayComponent::class)
            ->set('forms.razorpay.key_id', 'rzp_test_new1234')
            ->set('forms.razorpay.key_secret', 'rzp_secret_new5678')
            ->set('forms.razorpay.webhook_secret', 'rzp_wh_new9999')
            ->call('saveProvider', 'razorpay')
            ->assertSet('errorMessage', null)
            ->assertDontSee('Reconfiguration Required');

        $freshRazorpay = $razorpay->fresh();
        $this->assertFalse((bool) $freshRazorpay->is_enabled);
        $this->assertSame('rzp_test_new1234', $freshRazorpay->encrypted_credentials['key_id']);
        $this->assertSame('PGTESTPAYUAT86', $this->service->resolveProviderByKey('phonepe')['credentials']['merchant_id']);
    }

    public function test_masked_placeholder_is_rejected_and_non_admins_cannot_access_gateway_settings(): void
    {
        $this->service->updateProviderConfig('cashfree', [
            'environment' => 'sandbox',
            'client_id' => 'cf_real_id_1234',
            'client_secret' => 'cf_real_secret_5678',
        ], $this->admin);

        // Masked placeholder must never overwrite real secret
        $this->actingAs($this->admin);
        Livewire::test(AdminGatewayComponent::class)
            ->set('forms.cashfree.client_secret', '****5678')
            ->call('saveProvider', 'cashfree')
            ->assertSet('errorMessage', 'Masked placeholder values cannot be saved as credentials. Please enter the actual value.');

        $this->assertSame('cf_real_secret_5678', $this->service->resolveProviderByKey('cashfree')['credentials']['client_secret']);

        // Non-admin access blocked
        $this->actingAs($this->customer)->get('/admin/finance/gateway')->assertForbidden();
        $this->actingAs($this->partner)->get('/admin/finance/gateway')->assertForbidden();
    }

    public function test_unreadable_enabled_gateway_reports_not_usable_without_crashing(): void
    {
        $row = IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'is_enabled' => true,
                'is_default' => true,
                'public_config' => ['environment' => 'sandbox', 'version' => 1],
                'encrypted_credentials' => ['key_id' => 'a', 'key_secret' => 'b'],
                'updated_by' => $this->admin->id,
            ]
        );

        DB::table('integration_settings')
            ->where('id', $row->id)
            ->update(['encrypted_credentials' => 'not-valid-encrypted-json']);

        $this->assertFalse($this->service->hasUsableActiveGateway());
    }

    public function test_unreadable_enabled_gateway_does_not_crash_customer_or_partner_subscription_pages(): void
    {
        $row = IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'is_enabled' => true,
                'is_default' => true,
                'public_config' => ['environment' => 'sandbox', 'version' => 1],
                'encrypted_credentials' => ['key_id' => 'a', 'key_secret' => 'b'],
                'updated_by' => $this->admin->id,
            ]
        );

        $foreignCiphertext = base64_encode('{"iv":"AAAAAAAAAAAAAAAAAAAAAA==","value":"foreignkeyciphertext","mac":"badmac"}');
        DB::table('integration_settings')
            ->where('id', $row->id)
            ->update(['encrypted_credentials' => $foreignCiphertext]);

        $this->service->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);

        // Customer subscription page loads HTTP 200 without DecryptException
        $this->actingAs($this->customer)
            ->get(route('customer.subscriptions'))
            ->assertOk();

        // Partner subscription page loads HTTP 200 without DecryptException
        $this->actingAs($this->partner)
            ->get(route('partner.subscription'))
            ->assertOk();

        // Gateway enabled state and raw ciphertext are preserved (not silently deleted)
        $persisted = DB::table('integration_settings')->where('id', $row->id)->first();
        $this->assertSame(1, (int) $persisted->is_enabled);
        $this->assertSame($foreignCiphertext, $persisted->encrypted_credentials);
    }

    public function test_integration_setting_and_history_encrypted_array_casts_roundtrip(): void
    {
        $setting = IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'is_enabled' => false,
                'is_default' => false,
                'public_config' => ['environment' => 'sandbox', 'version' => 1],
                'encrypted_credentials' => ['key_id' => 'rzp_test_roundtrip', 'key_secret' => 'secret_roundtrip'],
                'updated_by' => $this->admin->id,
            ]
        );

        $rawDb = DB::table('integration_settings')->where('id', $setting->id)->value('encrypted_credentials');
        $this->assertIsString($rawDb);
        $this->assertStringNotContainsString('secret_roundtrip', $rawDb);
        $this->assertSame('secret_roundtrip', $setting->fresh()->encrypted_credentials['key_secret']);

        $history = IntegrationSettingHistory::query()->create([
            'integration_setting_id' => $setting->id,
            'provider_key' => 'razorpay',
            'version' => 1,
            'environment' => 'sandbox',
            'is_enabled' => false,
            'is_active' => false,
            'public_config' => ['environment' => 'sandbox'],
            'encrypted_credentials' => ['key_id' => 'rzp_test_hist', 'key_secret' => 'secret_hist'],
            'action' => 'updated',
            'updated_by' => $this->admin->id,
        ]);

        $rawHistDb = DB::table('integration_setting_histories')->where('id', $history->id)->value('encrypted_credentials');
        $this->assertIsString($rawHistDb);
        $this->assertStringNotContainsString('secret_hist', $rawHistDb);
        $this->assertSame('secret_hist', $history->fresh()->encrypted_credentials['key_secret']);
    }

    public function test_google_maps_credential_retrieval_unreadable_fallback_and_reconfiguration(): void
    {
        $settingsService = app(SystemSettingsService::class);

        $saved = $settingsService->updateIntegration('google_maps', [
            'is_enabled' => true,
            'environment' => 'production',
            'api_key' => 'AIzaSyTestGoogleMapsKey1234',
        ], $this->admin);

        $this->assertTrue($saved['is_configured']);
        $this->assertFalse($saved['credentials_unreadable']);

        $row = IntegrationSetting::query()->where('provider_key', 'google_maps')->firstOrFail();
        $foreignCiphertext = base64_encode('{"iv":"AAAAAAAAAAAAAAAAAAAAAA==","value":"foreignmaps","mac":"badmac"}');
        DB::table('integration_settings')->where('id', $row->id)->update(['encrypted_credentials' => $foreignCiphertext]);

        // Overview does not crash and marks credentials unreadable without exposing ciphertext
        $overview = $settingsService->getIntegrationsOverview()['integrations']['google_maps'];
        $this->assertFalse($overview['is_configured']);
        $this->assertTrue($overview['credentials_unreadable']);
        $this->assertSame([], $overview['masked_fields']);

        // Reconfiguring Google Maps replaces unreadable ciphertext cleanly
        $reconfigured = $settingsService->updateIntegration('google_maps', [
            'is_enabled' => true,
            'environment' => 'production',
            'api_key' => 'AIzaSyTestGoogleMapsNew5678',
        ], $this->admin);

        $this->assertTrue($reconfigured['is_configured']);
        $this->assertFalse($reconfigured['credentials_unreadable']);
        $this->assertSame('AIzaSyTestGoogleMapsNew5678', $row->fresh()->encrypted_credentials['api_key']);
    }

    public function test_razorpay_webhook_signature_verification_remains_intact(): void
    {
        $gateway = app(RazorpayGateway::class);
        $payload = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_123']]]]);
        $secret = 'whsec_test_12345';
        $validSignature = hash_hmac('sha256', (string) $payload, $secret);

        $this->assertTrue($gateway->verifyWebhookSignature((string) $payload, ['X-Razorpay-Signature' => $validSignature], ['webhook_secret' => $secret], 'sandbox'));
        $this->assertFalse($gateway->verifyWebhookSignature((string) $payload, ['X-Razorpay-Signature' => 'invalid_signature'], ['webhook_secret' => $secret], 'sandbox'));
    }

    public function test_firebase_fcm_unreadable_credentials_fallback_and_reconfiguration(): void
    {
        $fcm = app(FirebaseFcmService::class);
        $privateKey = "-----BEGIN PRIVATE KEY-----\nMIIBVQIBADANBgkqhkiG9w0BAQEFAASCAT8wggE7AgEAAkEAtestkeydata\n-----END PRIVATE KEY-----";
        $serviceAccountJson = json_encode([
            'type' => 'service_account',
            'project_id' => 'mistrida-fcm-prod',
            'private_key_id' => 'key_id_123',
            'private_key' => $privateKey,
            'client_email' => 'firebase-adminsdk@mistrida-fcm-prod.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR);

        $row = IntegrationSetting::query()->updateOrCreate(
            ['category' => FirebaseFcmService::CATEGORY, 'provider_key' => FirebaseFcmService::PROVIDER_KEY],
            [
                'is_enabled' => true,
                'public_config' => ['project_id' => 'mistrida-fcm-prod'],
                'encrypted_credentials' => ['client_email' => 'old@example.com', 'private_key' => 'old'],
                'updated_by' => $this->admin->id,
            ]
        );

        $foreignCiphertext = base64_encode('{"iv":"AAAAAAAAAAAAAAAAAAAAAA==","value":"foreignfcm","mac":"badmac"}');
        DB::table('integration_settings')->where('id', $row->id)->update(['encrypted_credentials' => $foreignCiphertext]);

        // Status/read methods do not crash and report unconfigured safely
        $this->assertFalse($fcm->isConfigured());
        $this->assertFalse($fcm->hasStoredCredentials());
        $status = $fcm->getPublicStatus();
        $this->assertFalse($status['is_configured']);
        $this->assertFalse($status['has_credentials']);

        // Reconfigure with valid Service Account JSON
        $updated = $fcm->saveConfiguration(
            projectId: 'mistrida-fcm-prod',
            serviceAccountJson: $serviceAccountJson,
            actor: $this->admin,
            confirmReplace: true,
            isEnabled: true
        );

        $this->assertTrue($fcm->isConfigured());
        $this->assertTrue($fcm->hasStoredCredentials());
        $this->assertSame('firebase-adminsdk@mistrida-fcm-prod.iam.gserviceaccount.com', $updated->fresh()->encrypted_credentials['client_email']);
        $this->assertSame($privateKey, $updated->fresh()->encrypted_credentials['private_key']);
        $this->assertNotSame($foreignCiphertext, DB::table('integration_settings')->where('id', $row->id)->value('encrypted_credentials'));

        // Audit log recorded without leaking private key or ciphertext
        $auditRow = \App\Models\ActivityLog::query()->where('action', 'fcm.configuration_updated')->latest('id')->first();
        $this->assertNotNull($auditRow);
        $serializedAudit = json_encode($auditRow->toArray());
        $this->assertStringNotContainsString('MIIBVQIBADANBgkqhkiG9w0BAQEFAASCAT8wggE7AgEAAkEAtestkeydata', (string) $serializedAudit);
        $this->assertStringNotContainsString($foreignCiphertext, (string) $serializedAudit);
    }
}
