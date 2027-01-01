<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Livewire\Customer\Subscriptions as CustomerSubscriptionsComponent;
use App\Livewire\Partner\Wallet as PartnerWalletComponent;
use App\Models\CustomerSubscription;
use App\Models\MistriProfile;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\Gateways\CashfreeGateway;
use App\Services\Finance\Gateways\PhonePeGateway;
use App\Services\Finance\OnlinePaymentService;
use Database\Seeders\MembershipPlansSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P02PaymentAndSecurityRemediationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customerA;
    private User $customerB;
    private User $partnerA;
    private User $partnerB;
    private GatewayConfigService $gatewayConfig;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '9500000001']);
        $this->admin->assignRole('super_admin');

        $this->customerA = User::factory()->create(['name' => 'Customer A', 'phone' => '9500000002']);
        $this->customerA->assignRole('customer');

        $this->customerB = User::factory()->create(['name' => 'Customer B', 'phone' => '9500000003']);
        $this->customerB->assignRole('customer');

        $this->partnerA = User::factory()->create(['name' => 'Partner A', 'phone' => '9500000004']);
        $this->partnerA->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->partnerA->id,
            'provider_code' => 'MST-SECA',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);

        $this->partnerB = User::factory()->create(['name' => 'Partner B', 'phone' => '9500000005']);
        $this->partnerB->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->partnerB->id,
            'provider_code' => 'MST-SECB',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);

        $this->seed(MembershipPlansSeeder::class);
        $this->gatewayConfig = app(GatewayConfigService::class);
    }

    public function test_phonepe_rejects_amount_currency_and_invalid_transaction_or_order_ids(): void
    {
        $creds = [
            'client_id' => 'pp_client',
            'client_version' => '1',
            'client_secret' => 'pp_secret',
            'webhook_username' => 'pp_user',
            'webhook_password' => 'pp_pass',
        ];

        $payment = Payment::query()->create([
            'payment_number' => 'SUBPAY-PP-001',
            'payment_purpose' => 'subscription',
            'customer_id' => $this->customerA->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Initiated,
            'amount' => 199.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'gateway_key' => 'phonepe',
            'gateway_environment' => 'sandbox',
            'gateway_order_id' => 'SUBPAY-PP-001',
        ]);

        $gateway = app(PhonePeGateway::class);

        // 1. Order ID mismatch in callback
        $orderMismatch = $gateway->verifyCallback($payment, ['merchantOrderId' => 'WRONG-ORDER'], $creds, 'sandbox');
        $this->assertFalse($orderMismatch['verified']);
        $this->assertSame('order_mismatch', $orderMismatch['gateway_status']);

        // 2. Amount mismatch from PhonePe status API
        Http::fake([
            'https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token' => Http::response(['access_token' => 'tok_1'], 200),
            'https://api-preprod.phonepe.com/apis/pg-sandbox/checkout/v2/order/SUBPAY-PP-001/status*' => Http::sequence()
                ->push([
                    'merchantOrderId' => 'SUBPAY-PP-001',
                    'state' => 'COMPLETED',
                    'amount' => 100, // expected 19900
                    'currency' => 'INR',
                    'paymentDetails' => [['transactionId' => 'TXN_PP_1']],
                ], 200)
                ->push([
                    'merchantOrderId' => 'SUBPAY-PP-001',
                    'state' => 'COMPLETED',
                    'amount' => 19900,
                    'currency' => 'USD', // currency mismatch
                    'paymentDetails' => [['transactionId' => 'TXN_PP_2']],
                ], 200)
                ->push([
                    'merchantOrderId' => 'SUBPAY-PP-001',
                    'state' => 'COMPLETED',
                    'amount' => 19900,
                    'currency' => 'INR',
                    'paymentDetails' => [[]], // missing txn ID
                ], 200)
                ->push([
                    'merchantOrderId' => 'SUBPAY-PP-001',
                    'state' => 'COMPLETED',
                    'amount' => 19900,
                    'currency' => 'INR',
                    'paymentDetails' => [['transactionId' => 'TXN_PP_REAL']],
                ], 200),
        ]);

        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for PhonePe amount mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('amount mismatch', $e->getMessage());
        }

        // 3. Currency mismatch
        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for PhonePe currency mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('currency mismatch', $e->getMessage());
        }

        // 4. Missing transaction ID
        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for missing PhonePe transaction ID.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('transaction ID missing', $e->getMessage());
        }

        // 5. Transaction ID mismatch in callback
        $txnMismatch = $gateway->verifyCallback($payment, [
            'merchantOrderId' => 'SUBPAY-PP-001',
            'transactionId' => 'TXN_SPOOFED',
        ], $creds, 'sandbox');
        $this->assertFalse($txnMismatch['verified']);
        $this->assertSame('transaction_mismatch', $txnMismatch['gateway_status']);
    }

    public function test_cashfree_rejects_amount_currency_and_invalid_order_or_reference(): void
    {
        $creds = [
            'client_id' => 'cf_app_id',
            'client_secret' => 'cf_secret',
        ];

        $payment = Payment::query()->create([
            'payment_number' => 'SUBPAY-CF-001',
            'payment_purpose' => 'subscription',
            'customer_id' => $this->customerA->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Initiated,
            'amount' => 299.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'gateway_key' => 'cashfree',
            'gateway_environment' => 'sandbox',
            'gateway_order_id' => 'SUBPAY-CF-001',
        ]);

        $gateway = app(CashfreeGateway::class);

        // 1. Order ID mismatch in callback
        $orderMismatch = $gateway->verifyCallback($payment, ['order_id' => 'CF-WRONG'], $creds, 'sandbox');
        $this->assertFalse($orderMismatch['verified']);
        $this->assertSame('order_mismatch', $orderMismatch['gateway_status']);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/SUBPAY-CF-001' => Http::sequence()
                ->push([
                    'order_id' => 'SUBPAY-CF-001',
                    'order_status' => 'PAID',
                    'order_amount' => 10.00, // expected 299.00
                    'order_currency' => 'INR',
                    'cf_order_id' => '123456',
                ], 200)
                ->push([
                    'order_id' => 'SUBPAY-CF-001',
                    'order_status' => 'PAID',
                    'order_amount' => 299.00,
                    'order_currency' => 'EUR', // currency mismatch
                    'cf_order_id' => '123456',
                ], 200)
                ->push([
                    'order_id' => 'OTHER-ORDER',
                    'order_status' => 'PAID',
                    'order_amount' => 299.00,
                    'order_currency' => 'INR',
                    'cf_order_id' => '123456',
                ], 200)
                ->push([
                    'order_id' => 'SUBPAY-CF-001',
                    'order_status' => 'PAID',
                    'order_amount' => 299.00,
                    'order_currency' => 'INR',
                    'cf_order_id' => '', // missing reference
                ], 200),
        ]);

        // 2. Amount mismatch
        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for Cashfree amount mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('amount mismatch', $e->getMessage());
        }

        // 3. Currency mismatch
        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for Cashfree currency mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('currency mismatch', $e->getMessage());
        }

        // 4. Order ID mismatch from gateway API
        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for Cashfree order ID mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('order ID mismatch', $e->getMessage());
        }

        // 5. Missing cf_order_id reference
        try {
            $gateway->fetchPaymentStatus($payment, $creds, 'sandbox');
            $this->fail('Expected RuntimeException for missing Cashfree reference.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('reference missing', $e->getMessage());
        }
    }

    public function test_cross_account_payment_rejection_wallet_duplicate_credit_and_pending_failed_guards(): void
    {
        $this->gatewayConfig->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_sec',
            'key_secret' => 'rzp_secret_sec',
            'webhook_secret' => 'rzp_wh_sec',
        ], $this->admin);
        $this->gatewayConfig->activateProvider('razorpay', $this->admin);
        $this->gatewayConfig->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => 'order_cust_a', 'status' => 'created'], 200)
                ->push(['id' => 'order_wallet_a', 'amount' => 50000, 'currency' => 'INR', 'status' => 'created'], 200),
            'https://api.razorpay.com/v1/orders/order_wallet_a' => Http::response([
                'id' => 'order_wallet_a',
                'status' => 'paid',
                'amount' => 50000,
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_wallet_a/payments' => Http::response([
                'items' => [['id' => 'pay_wallet_a', 'status' => 'captured', 'amount' => 50000, 'currency' => 'INR']],
            ], 200),
        ]);

        // 1. Customer A initiates subscription; Customer B cannot verify or access it
        $careMonthly = SubscriptionPlan::query()->where('slug', 'care-monthly')->firstOrFail();
        $this->actingAs($this->customerA);
        Livewire::test(CustomerSubscriptionsComponent::class)->call('subscribe', $careMonthly->id);

        $subA = CustomerSubscription::query()
            ->where('customer_id', $this->customerA->id)
            ->where('plan_id', $careMonthly->id)
            ->firstOrFail();

        $paymentA = Payment::query()->where('customer_subscription_id', $subA->id)->firstOrFail();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(OnlinePaymentService::class)->verifyCustomerSubscriptionCallback($subA, $this->customerB, [
                'razorpay_order_id' => 'order_cust_a',
                'razorpay_payment_id' => 'pay_spoof',
                'razorpay_signature' => 'bad',
            ]);
        } finally {
            $this->assertSame('pending', $subA->fresh()->status);
            $this->assertSame(PaymentStatus::Initiated, $paymentA->fresh()->status);
        }
    }

    public function test_wallet_duplicate_credit_protection_and_cross_partner_rejection(): void
    {
        $this->gatewayConfig->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_wal',
            'key_secret' => 'rzp_secret_wal',
            'webhook_secret' => 'rzp_wh_wal',
        ], $this->admin);
        $this->gatewayConfig->activateProvider('razorpay', $this->admin);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_wal_dup_1',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->partnerA);
        Livewire::test(PartnerWalletComponent::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge');

        $recharge = PartnerWalletRecharge::query()->where('partner_id', $this->partnerA->id)->latest('id')->firstOrFail();
        $sig = hash_hmac('sha256', 'order_wal_dup_1|pay_wal_dup_1', 'rzp_secret_wal');

        // Partner B cannot verify Partner A's recharge
        try {
            app(OnlinePaymentService::class)->verifyWalletRechargeCallback($recharge, $this->partnerB, [
                'razorpay_order_id' => 'order_wal_dup_1',
                'razorpay_payment_id' => 'pay_wal_dup_1',
                'razorpay_signature' => $sig,
            ]);
            $this->fail('Expected ValidationException for cross-partner recharge access.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('recharge_id', $e->errors());
        }

        // Partner A verifies twice -> wallet credited exactly once (500.00)
        app(OnlinePaymentService::class)->verifyWalletRechargeCallback($recharge, $this->partnerA, [
            'razorpay_order_id' => 'order_wal_dup_1',
            'razorpay_payment_id' => 'pay_wal_dup_1',
            'razorpay_signature' => $sig,
        ]);
        app(OnlinePaymentService::class)->verifyWalletRechargeCallback($recharge->fresh(), $this->partnerA, [
            'razorpay_order_id' => 'order_wal_dup_1',
            'razorpay_payment_id' => 'pay_wal_dup_1',
            'razorpay_signature' => $sig,
        ]);

        $wallet = PartnerWalletAccount::query()->where('partner_id', $this->partnerA->id)->firstOrFail();
        $this->assertSame('500.00', (string) $wallet->balance);
    }

    public function test_security_headers_and_rbac_boundaries_on_web_and_api_responses(): void
    {
        $web = $this->get('/');
        $web->assertOk();
        $web->assertHeader('X-Content-Type-Options', 'nosniff');
        $web->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $web->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $web->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(self)');
        $web->assertHeaderMissing('Strict-Transport-Security');

        $api = $this->getJson('/api/v1/website/homepage');
        $api->assertOk();
        $api->assertHeader('X-Content-Type-Options', 'nosniff');
        $api->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        // RBAC isolation checks
        $this->get('/md-control-center')->assertRedirect('/md-control-center/login');
        $this->actingAs($this->customerA)->get('/partner/subscription')->assertForbidden();
        $this->actingAs($this->partnerA)->get('/subscriptions')->assertForbidden();
    }
}
