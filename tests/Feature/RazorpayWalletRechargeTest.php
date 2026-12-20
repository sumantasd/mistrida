<?php

namespace Tests\Feature;

use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Wallet as PartnerWallet;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Models\PaymentWebhookLog;
use App\Models\User;
use App\Services\Finance\GatewayConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RazorpayWalletRechargeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('mistri', 'web');
        $adminRole = Role::findOrCreate('super_admin', 'web');
        Permission::findOrCreate('payments.gateway.manage', 'web');
        $adminRole->givePermissionTo('payments.gateway.manage');

        $city = City::create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);

        $this->admin = User::factory()->create(['name' => 'Admin', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->partner = User::factory()->create(['name' => 'Jayanta', 'phone' => '+919800003001', 'status' => UserStatus::Active]);
        $this->partner->assignRole('mistri');

        MistriProfile::create([
            'user_id' => $this->partner->id,
            'provider_code' => 'MST-RZP001',
            'city_id' => $city->id,
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => 'verified',
            'is_verified' => true,
            'is_available' => true,
            'experience_years' => 3,
        ]);

        $gw = app(GatewayConfigService::class);
        $gw->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_sandbox123',
            'key_secret' => 'rzp_secret_sandbox123',
            'webhook_secret' => 'rzp_wh_sandbox123',
        ], $this->admin);
        $gw->activateProvider('razorpay', $this->admin);
    }

    public function test_razorpay_sandbox_order_creation_paise_conversion_and_checkout_dispatch(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpSandbox001',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->partner);

        Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge')
            ->assertDispatched('open-razorpay-checkout', function (string $name, array $params): bool {
                $p = $params['payload'] ?? [];

                return $p['key'] === 'rzp_test_sandbox123'
                    && $p['order_id'] === 'order_RzpSandbox001'
                    && $p['amount'] === 50000
                    && $p['currency'] === 'INR';
            })
            ->assertSee('Open Razorpay Checkout')
            ->assertSee('checkout.razorpay.com/v1/checkout.js', false);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.razorpay.com/v1/orders'
            && $request['amount'] === 50000
            && $request['currency'] === 'INR');

        // Wallet must NOT be credited before server-side verification
        $account = PartnerWalletAccount::where('partner_id', $this->partner->id)->firstOrFail();
        $this->assertSame('0.00', (string) $account->balance);
    }

    public function test_valid_signature_verifies_settles_outstanding_first_and_prevents_duplicate_callback(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpSandbox002',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        PartnerWalletAccount::create([
            'partner_id' => $this->partner->id,
            'balance' => '0.00',
            'outstanding_balance' => '300.00',
            'currency' => 'INR',
            'status' => 'active',
        ]);

        $this->actingAs($this->partner);
        $component = Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge');

        $recharge = PartnerWalletRecharge::firstOrFail();
        $paymentId = 'pay_RzpTest999';
        $signature = hash_hmac('sha256', 'order_RzpSandbox002|'.$paymentId, 'rzp_secret_sandbox123');

        // Invalid signature is rejected and does NOT credit wallet
        $component->call('verifyRazorpayCallback', $recharge->id, [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => 'order_RzpSandbox002',
            'razorpay_signature' => 'invalid_signature',
        ])->assertSee('Payment signature verification failed');

        $this->assertSame('0.00', (string) PartnerWalletAccount::where('partner_id', $this->partner->id)->value('balance'));

        // Valid signature verifies, settles 300.00 outstanding, and credits remaining 200.00
        $component->call('verifyRazorpayCallback', $recharge->id, [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => 'order_RzpSandbox002',
            'razorpay_signature' => $signature,
        ])->assertSee('verified and credited');

        $account = PartnerWalletAccount::where('partner_id', $this->partner->id)->firstOrFail();
        $this->assertSame('200.00', (string) $account->balance);
        $this->assertSame('0.00', (string) $account->outstanding_balance);

        // Duplicate callback cannot credit wallet twice
        $component->call('verifyRazorpayCallback', $recharge->id, [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => 'order_RzpSandbox002',
            'razorpay_signature' => $signature,
        ]);

        $this->assertSame('200.00', (string) $account->fresh()->balance);
        $this->assertSame(1, PartnerWalletTransaction::where('transaction_type', PartnerWalletTransaction::TYPE_WALLET_RECHARGE)->count());
    }

    public function test_cancellation_failed_payment_and_duplicate_webhook_protection(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpSandbox003',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->partner);
        $component = Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge');

        $recharge = PartnerWalletRecharge::firstOrFail();

        // Dismissing modal keeps recharge pending and does not credit wallet
        $component->call('handleRazorpayDismissed', $recharge->id)
            ->assertSee('Payment cancelled before completion');

        $this->assertSame(PartnerWalletRecharge::STATUS_PENDING, $recharge->fresh()->status);
        $this->assertSame('0.00', (string) PartnerWalletAccount::where('partner_id', $this->partner->id)->value('balance'));

        // Payment failure marks payment & recharge failed without crediting wallet
        $component->call('markRazorpayFailed', $recharge->id, 'Card declined')
            ->assertSee('Razorpay payment failed: Card declined');

        $this->assertSame(PartnerWalletRecharge::STATUS_FAILED, $recharge->fresh()->status);
        $this->assertSame(PaymentStatus::Failed, $recharge->payment->fresh()->status);
        $this->assertSame('0.00', (string) PartnerWalletAccount::where('partner_id', $this->partner->id)->value('balance'));
    }

    public function test_duplicate_razorpay_webhook_protection(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpSandbox004',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->partner);
        Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge');

        $whBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_WhTest004',
                        'order_id' => 'order_RzpSandbox004',
                        'status' => 'captured',
                    ],
                ],
            ],
        ]);
        $whSig = hash_hmac('sha256', $whBody, 'rzp_wh_sandbox123');

        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rzp_004',
        ], $whBody)->assertOk();

        $dup = $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rzp_004',
        ], $whBody)->assertOk();

        $this->assertSame('duplicate', $dup->json('status'));
        $this->assertSame(1, PaymentWebhookLog::where('event_id', 'evt_rzp_004')->count());
        $this->assertSame('500.00', (string) PartnerWalletAccount::where('partner_id', $this->partner->id)->value('balance'));
    }

    public function test_existing_paid_booking_payment_does_not_block_wallet_recharge_and_verify_status_is_idempotent(): void
    {
        // Simulate an unrelated booking payment already marked Paid in DB (the exact production bug trigger)
        \App\Models\Payment::create([
            'payment_number' => 'PAY-BOOK-EXIST-1',
            'payment_purpose' => 'booking',
            'booking_id' => null,
            'customer_subscription_id' => null,
            'partner_wallet_recharge_id' => null,
            'customer_id' => $this->partner->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => \App\Enums\PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 298.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'paid_at' => now(),
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpSync005',
                'amount' => 10000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_RzpSync005' => Http::response([
                'id' => 'order_RzpSync005',
                'amount' => 10000,
                'currency' => 'INR',
                'status' => 'paid',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_RzpSync005/payments' => Http::response([
                'items' => [
                    [
                        'id' => 'pay_RzpSync005',
                        'order_id' => 'order_RzpSync005',
                        'status' => 'captured',
                        'amount' => 10000,
                        'currency' => 'INR',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->partner);
        $component = Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '100')
            ->call('initiateRecharge');

        $recharge = PartnerWalletRecharge::firstOrFail();

        // Click Verify Status twice -> credits exactly once and renders SUCCESS
        $component->call('syncRechargeStatus', $recharge->id)
            ->assertSee('verified and credited')
            ->assertSee('SUCCESS');

        $component->call('syncRechargeStatus', $recharge->id);

        $account = PartnerWalletAccount::where('partner_id', $this->partner->id)->firstOrFail();
        $this->assertSame('100.00', (string) $account->balance);
        $this->assertSame('pay_RzpSync005', $recharge->fresh()->gateway_payment_id);
        $this->assertSame(1, PartnerWalletTransaction::where('transaction_type', PartnerWalletTransaction::TYPE_WALLET_RECHARGE)->count());
    }

    public function test_paid_payment_with_pending_recharge_still_settles_and_rejects_mismatches_and_foreign_partner(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpMismatch006',
                'amount' => 10000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_RzpMismatch006' => Http::response([
                'id' => 'order_RzpMismatch006',
                'amount' => 10000,
                'currency' => 'INR',
                'status' => 'paid',
            ], 200),
            'https://api.razorpay.com/v1/orders/order_RzpMismatch006/payments' => Http::response([
                'items' => [
                    [
                        'id' => 'pay_RzpMismatch006',
                        'order_id' => 'order_RzpMismatch006',
                        'status' => 'captured',
                        'amount' => 10000,
                        'currency' => 'INR',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->partner);
        $component = Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '100')
            ->call('initiateRecharge');

        $recharge = PartnerWalletRecharge::firstOrFail();

        // Wrong order ID rejected
        $component->call('verifyRazorpayCallback', $recharge->id, [
            'razorpay_payment_id' => 'pay_RzpMismatch006',
            'razorpay_order_id' => 'order_WRONG',
            'razorpay_signature' => hash_hmac('sha256', 'order_WRONG|pay_RzpMismatch006', 'rzp_secret_sandbox123'),
        ])->assertSee('Payment signature verification failed');

        // Another partner cannot verify this recharge
        $otherPartner = User::factory()->create(['name' => 'Other', 'phone' => '+919800003099', 'status' => UserStatus::Active]);
        $otherPartner->assignRole('mistri');
        $this->actingAs($otherPartner);
        Livewire::test(PartnerWallet::class)
            ->call('syncRechargeStatus', $recharge->id)
            ->assertNotFound();

        // Simulate Payment already marked Paid while Recharge is still pending -> Verify Status settles Recharge once
        $recharge->payment->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
        $this->actingAs($this->partner);
        Livewire::test(PartnerWallet::class)
            ->call('syncRechargeStatus', $recharge->id)
            ->assertSee('verified and credited');

        $this->assertSame(PartnerWalletRecharge::STATUS_PAID, $recharge->fresh()->status);
        $this->assertSame('100.00', (string) PartnerWalletAccount::where('partner_id', $this->partner->id)->value('balance'));
    }
}
