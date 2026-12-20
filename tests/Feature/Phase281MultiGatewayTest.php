<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Gateway;
use App\Models\Booking;
use App\Models\IntegrationSetting;
use App\Models\IntegrationSettingHistory;
use App\Models\Payment;
use App\Models\PaymentWebhookLog;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Finance\FinanceService;
use App\Services\Finance\GatewayConfigService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase281MultiGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9198888'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    protected function makeBooking(User $customer, User $mistri, Service $service, float $total = 1200.00): Booking
    {
        static $seq = 500;
        $seq++;

        return Booking::query()->create([
            'booking_number' => 'BK-281-'.$seq,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Confirmed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'address_snapshot' => ['line1' => 'Salt Lake', 'city' => 'Kolkata'],
            'problem_description' => 'Switchboard repair',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => $total,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'estimated_total_snapshot' => $total,
            'request_expires_at' => now()->addHour(),
        ]);
    }

    public function test_gateway_switching_single_active_provider_production_guard_and_rollback(): void
    {
        $superAdmin = $this->makeUser('super_admin', '10001');
        $admin = $this->makeUser('admin', '10002');

        // Admin (without payments.gateway.manage/activate) can view but cannot modify/activate.
        Sanctum::actingAs($admin, ['admin']);
        $this->getJson('/api/v1/admin/finance/gateways')->assertOk();
        $this->putJson('/api/v1/admin/finance/gateways/phonepe', ['environment' => 'sandbox'])->assertStatus(403);
        $this->postJson('/api/v1/admin/finance/gateways/phonepe/activate')->assertStatus(403);

        Sanctum::actingAs($superAdmin, ['super_admin']);

        // Cannot activate PhonePe without credentials.
        $this->postJson('/api/v1/admin/finance/gateways/phonepe/activate')->assertStatus(422);

        // Configure PhonePe in sandbox and test connection.
        $this->putJson('/api/v1/admin/finance/gateways/phonepe', [
            'environment' => 'sandbox',
            'merchant_id' => 'M123456',
            'client_id' => 'pp_client_123',
            'client_secret' => 'pp_secret_xyz_999',
            'client_version' => '1',
            'webhook_username' => 'wh_user',
            'webhook_password' => 'wh_pass_secret',
        ])->assertOk();

        Http::fake([
            'https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token' => Http::response([
                'access_token' => 'pp_token_abc',
                'token_type' => 'O-Bearer',
            ], 200),
        ]);

        $this->postJson('/api/v1/admin/finance/gateways/phonepe/test')->assertOk();
        $this->postJson('/api/v1/admin/finance/gateways/phonepe/activate')->assertOk();

        // Public config exposes only safe info, never secrets. Customer online booking payment is disabled by default.
        $pub = $this->getJson('/api/v1/payments/config')->assertOk();
        $this->assertSame('phonepe', $pub->json('data.active_online_gateway'));
        $this->assertFalse($pub->json('data.online_payment_enabled'));
        $this->assertFalse($pub->json('data.customer_booking_online_payment_enabled'));
        $this->assertTrue($pub->json('data.wallet_recharge_online_payment_enabled'));
        $this->assertTrue($pub->json('data.cash_on_service_enabled'));
        $this->assertStringNotContainsString('pp_secret_xyz_999', $pub->getContent());

        // Enabling Customer Online Booking Payment exposes online_payment_enabled = true.
        app(GatewayConfigService::class)->setPaymentFeatureFlag('customer_booking_online_payment_enabled', true, $superAdmin);
        $this->assertTrue($this->getJson('/api/v1/payments/config')->json('data.online_payment_enabled'));

        // Configure Cashfree & switch PhonePe -> Cashfree; PhonePe becomes inactive while keeping credentials.
        $this->putJson('/api/v1/admin/finance/gateways/cashfree', [
            'environment' => 'sandbox',
            'client_id' => 'cf_app_123',
            'client_secret' => 'cf_secret_789',
        ])->assertOk();

        $this->postJson('/api/v1/admin/finance/gateways/cashfree/activate')->assertOk();
        $this->assertSame(1, IntegrationSetting::query()->where('category', 'payment')->where('is_enabled', true)->count());
        $this->assertFalse((bool) IntegrationSetting::query()->where('provider_key', 'phonepe')->value('is_enabled'));
        $this->assertNotEmpty(IntegrationSetting::query()->where('provider_key', 'phonepe')->first()->encrypted_credentials['client_secret']);

        // Production guard: Razorpay test key in production fails, and production requires passed test.
        $this->putJson('/api/v1/admin/finance/gateways/razorpay', [
            'environment' => 'production',
            'key_id' => 'rzp_test_12345',
            'key_secret' => 'rzp_secret_12345',
            'webhook_secret' => 'rzp_wh_12345',
        ])->assertOk();
        $this->postJson('/api/v1/admin/finance/gateways/razorpay/activate')->assertStatus(422);

        // Configure Cashfree in sandbox -> Razorpay in sandbox -> switch Cashfree -> Razorpay.
        $this->putJson('/api/v1/admin/finance/gateways/razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_12345',
            'key_secret' => 'rzp_secret_12345',
            'webhook_secret' => 'rzp_wh_12345',
        ])->assertOk();
        $this->postJson('/api/v1/admin/finance/gateways/razorpay/activate')->assertOk();
        $this->assertSame('razorpay', $this->getJson('/api/v1/payments/config')->json('data.active_online_gateway'));

        // Rollback PhonePe to first history snapshot.
        $firstHist = IntegrationSettingHistory::query()->where('provider_key', 'phonepe')->oldest('id')->firstOrFail();
        $rb = $this->postJson("/api/v1/admin/finance/gateways/history/{$firstHist->id}/rollback")->assertOk();
        $this->assertStringNotContainsString('pp_secret_xyz_999', $rb->getContent());
    }

    public function test_online_payment_retains_original_provider_and_webhooks_verify_and_deduplicate(): void
    {
        $superAdmin = $this->makeUser('super_admin', '10011');
        $customer = $this->makeUser('customer', '10012');
        $mistri = $this->makeUser('mistri', '10013');
        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'MCB Change', 'slug' => 'mcb-change', 'pricing_type' => 'fixed', 'base_price' => 800, 'is_active' => true]);

        app(FinanceService::class)->saveCommissionRule(['commission_type' => 'percentage', 'commission_value' => 10, 'is_active' => true], $superAdmin);

        $gwService = app(GatewayConfigService::class);
        $gwService->updateProviderConfig('phonepe', [
            'environment' => 'sandbox',
            'merchant_id' => 'M111',
            'client_id' => 'pp_cid',
            'client_secret' => 'pp_csec',
            'client_version' => '1',
            'webhook_username' => 'pp_wh_u',
            'webhook_password' => 'pp_wh_p',
        ], $superAdmin);
        $gwService->activateProvider('phonepe', $superAdmin);
        app(GatewayConfigService::class)->setPaymentFeatureFlag('customer_booking_online_payment_enabled', true, $superAdmin);

        $gwService->updateProviderConfig('cashfree', [
            'environment' => 'sandbox',
            'client_id' => 'cf_cid',
            'client_secret' => 'cf_csec_key',
        ], $superAdmin);

        $booking1 = $this->makeBooking($customer, $mistri, $service, 800.00);
        $booking2 = $this->makeBooking($customer, $mistri, $service, 950.00);

        Http::fake([
            'https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token' => Http::response(['access_token' => 'tok_1'], 200),
            'https://api-preprod.phonepe.com/apis/pg-sandbox/checkout/v2/pay' => Http::response([
                'orderId' => 'OMO12345',
                'state' => 'PENDING',
                'redirectUrl' => 'https://mercury-uat.phonepe.com/pay/OMO12345',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'CF999',
                'order_id' => 'PAY-CF-1',
                'payment_session_id' => 'session_cf_999',
                'order_status' => 'ACTIVE',
            ], 200),
        ]);

        // Customer initiates booking1 on PhonePe; client-passed amount is ignored.
        Sanctum::actingAs($customer, ['customer']);
        $init1 = $this->postJson("/api/v1/customer/bookings/{$booking1->id}/payment/online", [
            'amount' => 1.00, // Attempted manipulation
        ])->assertStatus(201);

        $payment1Id = (int) $init1->json('data.payment.id');
        $payment1 = Payment::query()->findOrFail($payment1Id);
        $this->assertSame('phonepe', $payment1->gateway_key);
        $this->assertSame('800.00', (string) $payment1->amount);

        // Switch active gateway to Cashfree.
        $gwService->activateProvider('cashfree', $superAdmin);

        // Existing booking1 initiated payment still retains PhonePe!
        $resumed1 = $this->postJson("/api/v1/customer/bookings/{$booking1->id}/payment/online")->assertStatus(201);
        $this->assertSame('phonepe', $resumed1->json('data.payment.gateway_key'));

        // New booking2 uses Cashfree.
        $init2 = $this->postJson("/api/v1/customer/bookings/{$booking2->id}/payment/online")->assertStatus(201);
        $this->assertSame('cashfree', $init2->json('data.payment.gateway_key'));

        // Invalid PhonePe webhook signature is rejected (401).
        $ppBody = json_encode([
            'event' => 'checkout.order.completed',
            'eventId' => 'evt_pp_1',
            'payload' => [
                'merchantOrderId' => $payment1->payment_number,
                'orderId' => 'OMO12345',
                'state' => 'COMPLETED',
            ],
        ]);
        $this->postJson('/api/v1/webhooks/phonepe', json_decode($ppBody, true), [
            'Authorization' => 'SHA256 invalid_hash',
        ])->assertStatus(401);

        // Valid PhonePe SHA256 webhook succeeds and marks payment1 paid.
        $validAuth = hash('sha256', 'pp_wh_u:pp_wh_p');
        $this->call('POST', '/api/v1/webhooks/phonepe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'SHA256 '.$validAuth,
        ], $ppBody)->assertOk();

        $payment1->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment1->status);
        // Incomplete booking must not generate MistriEarning on online payment settlement
        $this->assertNull($payment1->earning);

        // Duplicate webhook delivery is idempotent.
        $dup = $this->call('POST', '/api/v1/webhooks/phonepe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'SHA256 '.$validAuth,
        ], $ppBody)->assertOk();
        $this->assertSame('duplicate', $dup->json('status'));
        $this->assertSame(1, PaymentWebhookLog::query()->where('event_id', 'evt_pp_1')->count());

        // Cashfree webhook signature verification (HMAC-SHA256 timestamp + rawBody).
        $payment2 = Payment::query()->findOrFail((int) $init2->json('data.payment.id'));
        $cfBody = json_encode([
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'event_time' => '2026-12-05T21:00:00+05:30',
            'data' => [
                'order' => ['order_id' => $payment2->gateway_order_id, 'order_status' => 'PAID'],
                'payment' => ['cf_payment_id' => '555001', 'payment_status' => 'SUCCESS'],
            ],
        ]);
        $ts = '1764948600';
        $cfSig = base64_encode(hash_hmac('sha256', $ts.$cfBody, 'cf_csec_key', true));
        $this->call('POST', '/api/v1/webhooks/cashfree', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => $cfSig,
        ], $cfBody)->assertOk();
        $this->assertSame(PaymentStatus::Paid, $payment2->fresh()->status);

        // Duplicate online payment initiation on paid booking1 is blocked.
        Sanctum::actingAs($customer, ['customer']);
        $this->postJson("/api/v1/customer/bookings/{$booking1->id}/payment/online")->assertStatus(422);

        // Cash on Service continues working independently once completed.
        $booking3 = $this->makeBooking($customer, $mistri, $service, 600.00);
        $this->postJson("/api/v1/customer/bookings/{$booking3->id}/payment/cash-instructions")->assertOk();
        $booking3->update(['status' => BookingStatus::Completed, 'completed_at' => now()]);
        $cosPayment = Payment::query()->where('booking_id', $booking3->id)->firstOrFail();
        $confirmedCos = app(FinanceService::class)->confirmCashOnService($cosPayment, $superAdmin);
        $this->assertSame(PaymentStatus::Paid, $confirmedCos->status);
        $this->assertSame(PaymentMethod::CashOnService, $confirmedCos->payment_method);
    }

    public function test_razorpay_callback_verification_and_livewire_gateway_ui_masks_secrets(): void
    {
        $superAdmin = $this->makeUser('super_admin', '10021');
        $customer = $this->makeUser('customer', '10022');
        $mistri = $this->makeUser('mistri', '10023');
        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Pipe Fix', 'slug' => 'pipe-fix', 'pricing_type' => 'fixed', 'base_price' => 500, 'is_active' => true]);
        $booking = $this->makeBooking($customer, $mistri, $service, 500.00);

        $this->actingAs($superAdmin, 'web');

        Livewire::test(Gateway::class)
            ->set('forms.razorpay.environment', 'sandbox')
            ->set('forms.razorpay.key_id', 'rzp_test_ui_9999')
            ->set('forms.razorpay.key_secret', 'rzp_secret_ui_hidden')
            ->set('forms.razorpay.webhook_secret', 'rzp_wh_ui_hidden')
            ->call('saveProvider', 'razorpay')
            ->call('activateProvider', 'razorpay')
            ->call('toggleCustomerBookingOnline')
            ->assertDontSee('rzp_secret_ui_hidden')
            ->assertDontSee('rzp_wh_ui_hidden');

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpTest123',
                'status' => 'created',
            ], 200),
        ]);

        Sanctum::actingAs($customer, ['customer']);
        $init = $this->postJson("/api/v1/customer/bookings/{$booking->id}/payment/online")->assertStatus(201);
        $paymentId = (int) $init->json('data.payment.id');

        // Invalid signature fails.
        $this->postJson("/api/v1/customer/payments/{$paymentId}/verify", [
            'razorpay_order_id' => 'order_RzpTest123',
            'razorpay_payment_id' => 'pay_RzpPay999',
            'razorpay_signature' => 'bad_sig',
        ])->assertStatus(422);

        // Valid HMAC-SHA256 signature succeeds.
        $validSig = hash_hmac('sha256', 'order_RzpTest123|pay_RzpPay999', 'rzp_secret_ui_hidden');
        $this->postJson("/api/v1/customer/payments/{$paymentId}/verify", [
            'razorpay_order_id' => 'order_RzpTest123',
            'razorpay_payment_id' => 'pay_RzpPay999',
            'razorpay_signature' => $validSig,
        ])->assertOk();

        $this->assertSame(PaymentStatus::Paid, Payment::query()->findOrFail($paymentId)->status);
    }
}
