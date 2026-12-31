<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Gateway as AdminGatewayComponent;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Finance\GatewayConfigService;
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
}
