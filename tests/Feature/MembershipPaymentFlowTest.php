<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Livewire\Customer\Subscriptions as CustomerSubscriptionsComponent;
use App\Livewire\Partner\Subscription as PartnerSubscriptionComponent;
use App\Livewire\Partner\Wallet as PartnerWalletComponent;
use App\Models\CustomerSubscription;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\PartnerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Finance\GatewayConfigService;
use Database\Seeders\MembershipPlansSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MembershipPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;
    private GatewayConfigService $gatewayConfig;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '9400000001']);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer', 'phone' => '9400000002']);
        $this->customer->assignRole('customer');

        $this->partner = User::factory()->create(['name' => 'Partner', 'phone' => '9400000003']);
        $this->partner->assignRole('mistri');

        MistriProfile::query()->create([
            'user_id' => $this->partner->id,
            'provider_code' => 'MST-PAY01',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);

        $this->seed(MembershipPlansSeeder::class);
        $this->gatewayConfig = app(GatewayConfigService::class);
    }

    private function enableRazorpayAndSubscriptions(): void
    {
        $this->gatewayConfig->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_sub123',
            'key_secret' => 'rzp_secret_sub123',
            'webhook_secret' => 'rzp_wh_sub123',
        ], $this->admin);
        $this->gatewayConfig->activateProvider('razorpay', $this->admin);
        $this->gatewayConfig->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);
    }

    public function test_customer_and_partner_choose_plan_dispatches_razorpay_checkout_and_verifies_server_side(): void
    {
        $this->enableRazorpayAndSubscriptions();

        $careMonthly = SubscriptionPlan::query()->where('slug', 'care-monthly')->firstOrFail();
        $proStarter = SubscriptionPlan::query()->where('slug', 'pro-starter')->firstOrFail();

        $careOrderId = 'order_care_flow_1';
        $carePayId = 'pay_care_flow_1';
        $careSig = hash_hmac('sha256', $careOrderId.'|'.$carePayId, 'rzp_secret_sub123');

        $proOrderId = 'order_pro_flow_1';
        $proPayId = 'pay_pro_flow_1';
        $proSig = hash_hmac('sha256', $proOrderId.'|'.$proPayId, 'rzp_secret_sub123');

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => $careOrderId, 'status' => 'created'], 200)
                ->push(['id' => $proOrderId, 'status' => 'created'], 200),
            "https://api.razorpay.com/v1/orders/{$careOrderId}" => Http::response([
                'id' => $careOrderId,
                'status' => 'paid',
                'amount' => 4900,
                'amount_paid' => 4900,
                'currency' => 'INR',
            ], 200),
            "https://api.razorpay.com/v1/orders/{$careOrderId}/payments" => Http::response([
                'items' => [['id' => $carePayId, 'status' => 'captured', 'amount' => 4900, 'currency' => 'INR']],
            ], 200),
            "https://api.razorpay.com/v1/orders/{$proOrderId}" => Http::response([
                'id' => $proOrderId,
                'status' => 'paid',
                'amount' => 9900,
                'amount_paid' => 9900,
                'currency' => 'INR',
            ], 200),
            "https://api.razorpay.com/v1/orders/{$proOrderId}/payments" => Http::response([
                'items' => [['id' => $proPayId, 'status' => 'captured', 'amount' => 9900, 'currency' => 'INR']],
            ], 200),
        ]);

        // 1. Customer Choose Plan -> dispatches open-razorpay-checkout -> verifies -> activates
        $this->actingAs($this->customer);
        $custLw = Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $careMonthly->id)
            ->assertSet('errorMessage', null)
            ->assertDispatched('open-razorpay-checkout', function (string $name, array $params) use ($careOrderId): bool {
                $p = $params['payload'] ?? [];
                return $p['key'] === 'rzp_test_sub123'
                    && $p['order_id'] === $careOrderId
                    && $p['amount'] === 4900
                    && $p['currency'] === 'INR';
            });

        $custSub = CustomerSubscription::query()
            ->where('customer_id', $this->customer->id)
            ->where('plan_id', $careMonthly->id)
            ->firstOrFail();

        $this->assertSame('pending', $custSub->status);

        // Verify twice (duplicate verification protection)
        $custLw->call('verifyRazorpayCallback', $custSub->id, [
            'razorpay_order_id' => $careOrderId,
            'razorpay_payment_id' => $carePayId,
            'razorpay_signature' => $careSig,
        ])->assertSet('errorMessage', null);

        $custLw->call('verifyRazorpayCallback', $custSub->id, [
            'razorpay_order_id' => $careOrderId,
            'razorpay_payment_id' => $carePayId,
            'razorpay_signature' => $careSig,
        ])->assertSet('errorMessage', null);

        $custSub->refresh();
        $this->assertSame('active', $custSub->status);
        $this->assertNotNull($custSub->starts_at);
        $this->assertSame(30, (int) $custSub->starts_at->diffInDays($custSub->ends_at));
        $this->assertSame(1, CustomerSubscription::query()->where('customer_id', $this->customer->id)->where('status', 'active')->count());
        $this->assertSame(1, Payment::query()->where('customer_subscription_id', $custSub->id)->where('status', PaymentStatus::Paid->value)->count());

        // 2. Partner Choose Plan -> dispatches open-razorpay-checkout -> verifies -> activates
        $this->actingAs($this->partner);
        $partLw = Livewire::test(PartnerSubscriptionComponent::class)
            ->call('subscribe', $proStarter->id)
            ->assertSet('errorMessage', null)
            ->assertDispatched('open-razorpay-checkout', function (string $name, array $params) use ($proOrderId): bool {
                $p = $params['payload'] ?? [];
                return $p['key'] === 'rzp_test_sub123'
                    && $p['order_id'] === $proOrderId
                    && $p['amount'] === 9900
                    && $p['currency'] === 'INR';
            });

        $partSub = PartnerSubscription::query()
            ->where('partner_id', $this->partner->id)
            ->where('plan_id', $proStarter->id)
            ->firstOrFail();

        $this->assertSame('pending', $partSub->status);

        $partLw->call('verifyRazorpayCallback', $partSub->id, [
            'razorpay_order_id' => $proOrderId,
            'razorpay_payment_id' => $proPayId,
            'razorpay_signature' => $proSig,
        ])->assertSet('errorMessage', null);

        $partSub->refresh();
        $this->assertSame('active', $partSub->status);
        $this->assertNotNull($partSub->starts_at);
        $this->assertSame(30, (int) $partSub->starts_at->diffInDays($partSub->ends_at));
    }

    public function test_role_isolation_inactive_plan_toggle_off_and_gateway_misconfiguration_guards(): void
    {
        $careMonthly = SubscriptionPlan::query()->where('slug', 'care-monthly')->firstOrFail();
        $proStarter = SubscriptionPlan::query()->where('slug', 'pro-starter')->firstOrFail();
        $inactivePlan = SubscriptionPlan::query()->create([
            'name' => 'Inactive Care',
            'slug' => 'inactive-care',
            'user_type' => 'customer',
            'billing_interval' => 'custom',
            'price' => 99,
            'duration_days' => 30,
            'is_active' => false,
        ]);

        // 1. Toggle OFF + no gateway
        $this->actingAs($this->customer);
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $careMonthly->id)
            ->assertSet('errorMessage', 'Online subscription payments are currently disabled by Admin.');

        // 2. Toggle ON, gateway disabled
        $this->gatewayConfig->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $careMonthly->id)
            ->assertSet('errorMessage', fn (?string $msg) => ! empty($msg));

        // 3. Gateway credentials incomplete
        IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'display_name' => 'Razorpay',
                'is_enabled' => true,
                'public_config' => ['environment' => 'sandbox'],
                'credentials_encrypted' => ['key_id' => 'only_key', 'key_secret' => ''],
            ]
        );
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $careMonthly->id)
            ->assertSet('errorMessage', fn (?string $msg) => ! empty($msg));

        // 4. Cross-role & inactive plan rejection even when gateway is enabled
        $this->enableRazorpayAndSubscriptions();

        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $proStarter->id)
            ->assertSet('errorMessage', 'Selected plan is not available.');

        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $inactivePlan->id)
            ->assertSet('errorMessage', 'Selected plan is not available.');

        $this->actingAs($this->partner);
        Livewire::test(PartnerSubscriptionComponent::class)
            ->call('subscribe', $careMonthly->id)
            ->assertSet('errorMessage', 'Selected plan is not available.');
    }

    public function test_initiation_failure_signature_mismatch_amount_currency_mismatch_pending_and_failed(): void
    {
        $this->enableRazorpayAndSubscriptions();
        $carePlus = SubscriptionPlan::query()->where('slug', 'care-plus')->firstOrFail();

        // 1. Gateway initiation HTTP 500 failure
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['error' => ['description' => 'Gateway down']], 500)
                ->push(['id' => 'order_mismatch_amt', 'status' => 'created'], 200)
                ->push(['id' => 'order_mismatch_cur', 'status' => 'created'], 200)
                ->push(['id' => 'order_still_pending', 'status' => 'created'], 200),
            'https://api.razorpay.com/v1/orders/order_mismatch_amt' => Http::response([
                'id' => 'order_mismatch_amt',
                'status' => 'paid',
                'amount' => 100, // wrong amount (expected 12900)
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_mismatch_cur' => Http::response([
                'id' => 'order_mismatch_cur',
                'status' => 'paid',
                'amount' => 12900,
                'currency' => 'USD', // wrong currency
            ], 200),
            'https://api.razorpay.com/v1/orders/order_still_pending' => Http::response([
                'id' => 'order_still_pending',
                'status' => 'created',
                'amount' => 12900,
                'currency' => 'INR',
            ], 200),
        ]);

        $this->actingAs($this->customer);
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $carePlus->id)
            ->assertSet('errorMessage', fn (?string $msg) => ! empty($msg));

        $this->assertSame(0, CustomerSubscription::query()->where('customer_id', $this->customer->id)->where('plan_id', $carePlus->id)->where('status', 'active')->count());

        // 2. Signature mismatch + Amount mismatch
        $lw = Livewire::test(CustomerSubscriptionsComponent::class)->call('subscribe', $carePlus->id);
        $subAmt = CustomerSubscription::query()->where('customer_id', $this->customer->id)->latest('id')->firstOrFail();

        $lw->call('verifyRazorpayCallback', $subAmt->id, [
            'razorpay_order_id' => 'order_mismatch_amt',
            'razorpay_payment_id' => 'pay_bad',
            'razorpay_signature' => 'invalid_signature',
        ])->assertSet('errorMessage', 'Payment signature verification failed.');

        $validSigAmt = hash_hmac('sha256', 'order_mismatch_amt|pay_amt', 'rzp_secret_sub123');
        $lw->call('verifyRazorpayCallback', $subAmt->id, [
            'razorpay_order_id' => 'order_mismatch_amt',
            'razorpay_payment_id' => 'pay_amt',
            'razorpay_signature' => $validSigAmt,
        ])->assertSet('errorMessage', 'Razorpay order amount mismatch.');

        $this->assertSame('pending', $subAmt->fresh()->status);

        // 3. Currency mismatch
        $lwCur = Livewire::test(CustomerSubscriptionsComponent::class)->call('subscribe', $carePlus->id);
        $subCur = CustomerSubscription::query()->where('customer_id', $this->customer->id)->latest('id')->firstOrFail();
        $validSigCur = hash_hmac('sha256', 'order_mismatch_cur|pay_cur', 'rzp_secret_sub123');

        $lwCur->call('verifyRazorpayCallback', $subCur->id, [
            'razorpay_order_id' => 'order_mismatch_cur',
            'razorpay_payment_id' => 'pay_cur',
            'razorpay_signature' => $validSigCur,
        ])->assertSet('errorMessage', 'Razorpay order currency mismatch.');

        $this->assertSame('pending', $subCur->fresh()->status);

        // 4. Gateway still pending -> stays pending, then client reports failure -> marked failed
        $lwPend = Livewire::test(CustomerSubscriptionsComponent::class)->call('subscribe', $carePlus->id);
        $subPend = CustomerSubscription::query()->where('customer_id', $this->customer->id)->latest('id')->firstOrFail();
        $validSigPend = hash_hmac('sha256', 'order_still_pending|pay_pend', 'rzp_secret_sub123');

        $lwPend->call('verifyRazorpayCallback', $subPend->id, [
            'razorpay_order_id' => 'order_still_pending',
            'razorpay_payment_id' => 'pay_pend',
            'razorpay_signature' => $validSigPend,
        ]);
        $this->assertSame('pending', $subPend->fresh()->status);

        $lwPend->call('markCheckoutFailed', $subPend->id, 'Bank declined transaction');
        $this->assertSame('failed', $subPend->fresh()->status);
        $this->assertSame(0, CustomerSubscription::query()->where('customer_id', $this->customer->id)->where('plan_id', $carePlus->id)->where('status', 'active')->count());
    }

    public function test_webhook_signature_and_duplicate_webhook_idempotency_and_wallet_regression(): void
    {
        $this->enableRazorpayAndSubscriptions();
        $careMonthly = SubscriptionPlan::query()->where('slug', 'care-monthly')->firstOrFail();

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_wh_sub_1',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->customer);
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $careMonthly->id);

        $sub = CustomerSubscription::query()->where('customer_id', $this->customer->id)->latest('id')->firstOrFail();

        $webhookBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_wh_sub_1',
                        'order_id' => 'order_wh_sub_1',
                        'status' => 'captured',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        // 1. Invalid webhook signature -> rejected
        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'bad_sig',
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_sub_1',
        ], $webhookBody)->assertStatus(401);

        $this->assertSame('pending', $sub->fresh()->status);

        // 2. Valid webhook -> activates subscription; duplicate webhook -> idempotent
        $validWhSig = hash_hmac('sha256', $webhookBody, 'rzp_wh_sub123');
        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $validWhSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_sub_1',
        ], $webhookBody)->assertOk();

        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $validWhSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_sub_1',
        ], $webhookBody)->assertOk();

        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(1, Payment::query()->where('customer_subscription_id', $sub->id)->where('status', PaymentStatus::Paid->value)->count());

        // 3. Wallet Recharge regression: turning subscription toggle OFF does not block Partner Wallet Recharge
        $this->gatewayConfig->setPaymentFeatureFlag('subscription_online_payment_enabled', false, $this->admin);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_wallet_reg_1',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->partner);
        Livewire::test(PartnerWalletComponent::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge')
            ->assertDispatched('open-razorpay-checkout');
    }
}
