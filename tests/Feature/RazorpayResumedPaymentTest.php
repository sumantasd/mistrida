<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\IntegrationSetting;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RazorpayResumedPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $mistri;
    private Booking $booking;

    private const TEST_KEY_ID = 'rzp_test_MistridaLocalKey01';
    private const TEST_KEY_SECRET = 'rzp_test_secret_never_expose_998877';

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->customer = User::factory()->create([
            'name' => 'Razorpay Test Customer',
            'phone' => '9876501111',
            'email' => 'rzp-cust@mistrida.test',
        ]);
        $this->customer->assignRole('customer');

        $this->mistri = User::factory()->create([
            'name' => 'Razorpay Test Mistri',
            'phone' => '9876502222',
            'email' => 'rzp-mistri@mistrida.test',
        ]);
        $this->mistri->assignRole('mistri');

        $category = ServiceCategory::query()->create([
            'name' => 'Electrical',
            'slug' => 'electrical-rzp-resume',
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Switchboard Repair',
            'slug' => 'switchboard-repair-rzp-resume',
            'base_price' => 299,
            'inspection_fee' => 99,
            'estimated_duration_minutes' => 60,
            'is_active' => true,
        ]);

        $this->booking = Booking::query()->create([
            'booking_number' => 'BK-RZP-RES-001',
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $service->id,
            'service_name_snapshot' => 'Switchboard Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 299,
            'inspection_fee_snapshot' => 99,
            'estimated_total_snapshot' => 398,
            'status' => BookingStatus::Confirmed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00 AM',
            'request_expires_at' => now()->addMinutes(30),
            'address_snapshot' => '45 Park Street, Kolkata',
            'problem_description' => 'Sparking switchboard',
        ]);

        IntegrationSetting::query()->updateOrCreate(
            ['category' => 'payment', 'provider_key' => 'razorpay'],
            [
                'is_enabled' => true,
                'public_config' => ['environment' => 'sandbox'],
                'encrypted_credentials' => [
                    'key_id' => self::TEST_KEY_ID,
                    'key_secret' => self::TEST_KEY_SECRET,
                ],
            ]
        );

        SystemSetting::query()->updateOrCreate(
            ['group' => 'finance', 'key' => 'customer_booking_online_payment_enabled'],
            ['value' => '1', 'type' => 'boolean']
        );
    }

    public function test_fresh_and_resumed_razorpay_payments_return_consistent_checkout_payload_with_key_id_and_reuse_record(): void
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpFresh001',
                'status' => 'created',
                'amount' => 39800,
                'currency' => 'INR',
            ], 200),
        ]);

        $token = $this->customer->createToken('android-customer', ['customer'])->plainTextToken;

        // 1. Fresh payment initiation
        $freshResponse = $this->withToken($token)
            ->postJson("/api/v1/customer/bookings/{$this->booking->id}/payment/online");

        $freshResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.checkout.provider', 'razorpay')
            ->assertJsonPath('data.checkout.key_id', self::TEST_KEY_ID)
            ->assertJsonPath('data.checkout.order_id', 'order_RzpFresh001')
            ->assertJsonPath('data.checkout.amount_paise', 39800)
            ->assertJsonPath('data.checkout.currency', 'INR');

        $freshCheckout = $freshResponse->json('data.checkout');
        $this->assertArrayHasKey('receipt', $freshCheckout);
        $this->assertStringNotContainsString(self::TEST_KEY_SECRET, $freshResponse->getContent());

        $paymentId = $freshResponse->json('data.payment.id');
        $this->assertSame(1, Payment::query()->where('booking_id', $this->booking->id)->count());

        // 2. Resumed payment initiation after checkout cancellation (must NOT call Razorpay /orders again)
        $resumedResponse = $this->withToken($token)
            ->postJson("/api/v1/customer/bookings/{$this->booking->id}/payment/online");

        $resumedResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.payment.id', $paymentId)
            ->assertJsonPath('data.checkout.provider', 'razorpay')
            ->assertJsonPath('data.checkout.key_id', self::TEST_KEY_ID)
            ->assertJsonPath('data.checkout.order_id', 'order_RzpFresh001')
            ->assertJsonPath('data.checkout.amount_paise', 39800)
            ->assertJsonPath('data.checkout.currency', 'INR')
            ->assertJsonPath('data.checkout.receipt', $freshCheckout['receipt']);

        $this->assertSame($freshCheckout, $resumedResponse->json('data.checkout'));
        $this->assertSame(1, Payment::query()->where('booking_id', $this->booking->id)->count());
        $this->assertStringNotContainsString(self::TEST_KEY_SECRET, $resumedResponse->getContent());

        Http::assertSentCount(1);
    }

    public function test_missing_razorpay_key_id_fails_safely_without_exposing_secret_or_incomplete_payload(): void
    {
        Payment::query()->create([
            'payment_number' => 'PAY-RZP-MISSING-KEY',
            'booking_id' => $this->booking->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->mistri->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Initiated,
            'amount' => 398,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'gateway_key' => 'razorpay',
            'gateway_environment' => 'sandbox',
            'gateway_order_id' => 'order_ExistingMissingKey001',
        ]);

        IntegrationSetting::query()
            ->where('category', 'payment')
            ->where('provider_key', 'razorpay')
            ->update([
                'encrypted_credentials' => null,
            ]);

        // Set empty key_id via model so encrypted cast stores valid array without key_id
        $setting = IntegrationSetting::query()
            ->where('category', 'payment')
            ->where('provider_key', 'razorpay')
            ->firstOrFail();
        $setting->encrypted_credentials = [
            'key_id' => '',
            'key_secret' => self::TEST_KEY_SECRET,
        ];
        $setting->save();

        $token = $this->customer->createToken('android-customer', ['customer'])->plainTextToken;

        $response = $this->withToken($token)
            ->postJson("/api/v1/customer/bookings/{$this->booking->id}/payment/online");

        $response->assertStatus(422);
        $this->assertStringNotContainsString(self::TEST_KEY_SECRET, $response->getContent());
        $this->assertNull($response->json('data.checkout'));
    }

    public function test_resumed_razorpay_payment_verifies_server_side_signature_and_marks_paid(): void
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpVerify001',
                'status' => 'created',
                'amount' => 39800,
                'currency' => 'INR',
            ], 200),
            'api.razorpay.com/v1/orders/order_RzpVerify001' => Http::response([
                'id' => 'order_RzpVerify001',
                'status' => 'paid',
                'amount' => 39800,
                'currency' => 'INR',
            ], 200),
            'api.razorpay.com/v1/orders/order_RzpVerify001/payments' => Http::response([
                'items' => [
                    [
                        'id' => 'pay_RzpCaptured001',
                        'order_id' => 'order_RzpVerify001',
                        'status' => 'captured',
                    ],
                ],
            ], 200),
        ]);

        $token = $this->customer->createToken('android-customer', ['customer'])->plainTextToken;

        // Fresh initiation -> resume -> verify callback
        $this->withToken($token)
            ->postJson("/api/v1/customer/bookings/{$this->booking->id}/payment/online")
            ->assertStatus(201);

        $resumed = $this->withToken($token)
            ->postJson("/api/v1/customer/bookings/{$this->booking->id}/payment/online")
            ->assertStatus(201);

        $paymentId = $resumed->json('data.payment.id');
        $orderId = $resumed->json('data.checkout.order_id');
        $razorpayPaymentId = 'pay_RzpCaptured001';
        $signature = hash_hmac('sha256', "{$orderId}|{$razorpayPaymentId}", self::TEST_KEY_SECRET);

        $verifyResponse = $this->withToken($token)
            ->postJson("/api/v1/customer/payments/{$paymentId}/verify", [
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $razorpayPaymentId,
                'razorpay_signature' => $signature,
            ]);

        $verifyResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', PaymentStatus::Paid->value);

        $this->assertSame(PaymentStatus::Paid, Payment::query()->findOrFail($paymentId)->status);
    }
}
