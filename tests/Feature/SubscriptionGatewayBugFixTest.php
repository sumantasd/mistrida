<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Livewire\Customer\Subscriptions as CustomerSubscriptionsComponent;
use App\Livewire\Partner\Subscription as PartnerSubscriptionComponent;
use App\Models\CustomerSubscription;
use App\Models\IntegrationSetting;
use App\Models\PartnerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionGatewayBugFixTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;
    private SubscriptionPlan $customerPlan;
    private SubscriptionPlan $partnerPlan;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '9000000001']);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer', 'phone' => '9000000002']);
        $this->customer->assignRole('customer');

        $this->partner = User::factory()->create(['name' => 'Partner', 'phone' => '9000000003']);
        $this->partner->assignRole('mistri');

        $this->customerPlan = SubscriptionPlan::query()->create([
            'name' => 'Customer Plus 30',
            'slug' => 'customer-plus-30',
            'user_type' => 'customer',
            'billing_interval' => 'custom',
            'price' => 199,
            'duration_days' => 30,
            'booking_priority' => true,
            'is_active' => true,
        ]);

        $this->partnerPlan = SubscriptionPlan::query()->create([
            'name' => 'Partner Pro 30',
            'slug' => 'partner-pro-30',
            'user_type' => 'partner',
            'billing_interval' => 'custom',
            'price' => 499,
            'duration_days' => 30,
            'featured_badge' => true,
            'search_priority' => true,
            'is_active' => true,
        ]);
    }

    public function test_gateway_config_service_detects_usable_missing_incomplete_and_disabled_gateways(): void
    {
        $config = app(GatewayConfigService::class);

        // 1. No active gateway
        $this->assertFalse($config->hasUsableActiveGateway());

        // 2. Incomplete gateway configuration (enabled but missing credentials)
        $incomplete = IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'display_name' => 'Razorpay',
                'is_enabled' => true,
                'public_config' => ['environment' => 'sandbox'],
                'credentials_encrypted' => ['key_id' => '', 'key_secret' => ''],
            ]
        );
        $this->assertFalse($config->hasUsableActiveGateway());

        $incomplete->update(['is_enabled' => false]);

        // 3. Valid gateway configured and enabled
        $config->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_123',
            'key_secret' => 'rzp_secret_123',
        ], $this->admin);
        $config->activateProvider('razorpay', $this->admin);
        $this->assertTrue($config->hasUsableActiveGateway());

        // 4. Disabled gateway
        $config->deactivateProvider('razorpay', $this->admin);
        $this->assertFalse($config->hasUsableActiveGateway());
    }

    public function test_customer_subscription_page_and_server_side_toggle_guards(): void
    {
        $config = app(GatewayConfigService::class);
        $this->actingAs($this->customer);

        // Toggle OFF -> loads 200, onlineEnabled = false
        $this->get('/subscriptions')->assertOk();
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->assertViewHas('onlineEnabled', false)
            ->assertSee('Customer Plus 30')
            ->call('subscribe', $this->customerPlan->id)
            ->assertSee('Online subscription payments are currently disabled by Admin.');

        // Toggle ON, no gateway -> loads 200, onlineEnabled = false
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);
        $this->get('/subscriptions')->assertOk();
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->assertViewHas('onlineEnabled', false);

        // Toggle ON + valid gateway -> loads 200, onlineEnabled = true
        $config->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_123',
            'key_secret' => 'rzp_secret_123',
        ], $this->admin);
        $config->activateProvider('razorpay', $this->admin);

        $this->get('/subscriptions')->assertOk();
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->assertViewHas('onlineEnabled', true);

        // Server-side API block when toggle turned back OFF
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', false, $this->admin);
        Sanctum::actingAs($this->customer, ['customer']);
        $this->postJson('/api/v1/customer/subscriptions/purchase', [
            'plan_id' => $this->customerPlan->id,
        ])->assertStatus(422);
    }

    public function test_partner_subscription_page_and_server_side_toggle_and_activation_safety(): void
    {
        $config = app(GatewayConfigService::class);
        $this->actingAs($this->partner);

        // Toggle OFF -> loads 200, onlineEnabled = false
        $this->get('/partner/subscription')->assertOk();
        Livewire::test(PartnerSubscriptionComponent::class)
            ->assertViewHas('onlineEnabled', false)
            ->assertSee('Partner Pro 30')
            ->call('subscribe', $this->partnerPlan->id)
            ->assertSee('Online subscription payments are currently disabled by Admin.');

        // Toggle ON, no gateway -> loads 200, onlineEnabled = false
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);
        $this->get('/partner/subscription')->assertOk();
        Livewire::test(PartnerSubscriptionComponent::class)
            ->assertViewHas('onlineEnabled', false);

        // Toggle ON + valid gateway -> loads 200, onlineEnabled = true
        $config->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_123',
            'key_secret' => 'rzp_secret_123',
        ], $this->admin);
        $config->activateProvider('razorpay', $this->admin);

        $this->get('/partner/subscription')->assertOk();
        Livewire::test(PartnerSubscriptionComponent::class)
            ->assertViewHas('onlineEnabled', true);

        // Server-side API block when toggle OFF
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', false, $this->admin);
        Sanctum::actingAs($this->partner, ['mistri']);
        $this->postJson('/api/v1/mistri/subscriptions/purchase', [
            'plan_id' => $this->partnerPlan->id,
        ])->assertStatus(422);

        // Toggle ON -> initiate payment creates pending subscription & initiated payment (NOT active until verified)
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_partner_1',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_rzp_partner_1' => Http::response([
                'id' => 'order_rzp_partner_1',
                'status' => 'paid',
                'amount' => 49900,
                'amount_paid' => 49900,
            ], 200),
            'https://api.razorpay.com/v1/orders/order_rzp_partner_1/payments' => Http::response([
                'items' => [[
                    'id' => 'pay_rzp_partner_1',
                    'status' => 'captured',
                    'amount' => 49900,
                ]],
            ], 200),
        ]);

        $res = app(SubscriptionService::class)->initiatePartnerPurchase($this->partner, $this->partnerPlan);
        $sub = $res['subscription'];
        $payment = $res['payment'];

        $this->assertSame('pending', $sub->status);
        $this->assertSame(PaymentStatus::Initiated, $payment->status);

        app(OnlinePaymentService::class)->syncPaymentStatus($payment, $this->partner);
        app(OnlinePaymentService::class)->syncPaymentStatus($payment->fresh(), $this->partner);

        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(1, PartnerSubscription::query()->where('partner_id', $this->partner->id)->where('status', 'active')->count());
        $this->assertSame(1, Payment::query()->where('partner_subscription_id', $sub->id)->where('status', PaymentStatus::Paid->value)->count());
    }
}
