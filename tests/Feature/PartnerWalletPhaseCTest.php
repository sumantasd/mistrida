<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Commissions as AdminCommissions;
use App\Livewire\Admin\Finance\Wallets as AdminWallets;
use App\Livewire\Partner\Wallet as PartnerWallet;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\NotificationDeliveryLog;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Finance\FinanceService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use App\Services\Finance\PartnerWalletService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerWalletPhaseCTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_partner_recharge_initiation_validation_pending_and_verified_razorpay_settlement_with_outstanding(): void
    {
        [$admin, $partner, $otherPartner] = $this->seedAdminAndPartners();
        $this->configureRazorpaySandbox($admin);

        // Pre-existing outstanding commission = 100.00
        $account = app(PartnerWalletService::class)->getOrCreateWalletAccount($partner->id);
        $account->update(['balance' => '0.00', 'outstanding_balance' => '100.00']);

        $this->actingAs($partner);

        // Invalid recharge amount (< 100 or > 50000) is rejected
        Livewire::test(PartnerWallet::class)
            ->set('rechargeAmount', '50')
            ->call('initiateRecharge')
            ->assertHasErrors(['rechargeAmount']);

        // Initiate 500.00 recharge -> pending recharge does NOT credit wallet yet
        Livewire::test(PartnerWallet::class)
            ->call('setQuickAmount', 500)
            ->call('initiateRecharge')
            ->assertHasNoErrors();

        $recharge = PartnerWalletRecharge::query()->where('partner_id', $partner->id)->firstOrFail();
        $this->assertSame('500.00', $recharge->amount);
        $this->assertSame(PartnerWalletRecharge::STATUS_PENDING, $recharge->status);
        $this->assertSame('0.00', $account->fresh()->balance);
        $this->assertSame('100.00', $account->fresh()->outstanding_balance);

        $payment = $recharge->payment()->firstOrFail();
        $this->assertSame('wallet_recharge', $payment->payment_purpose);
        $this->assertSame(PaymentStatus::Initiated, $payment->status);

        // Wrong Partner cannot verify/claim another Partner's recharge
        $onlineService = app(OnlinePaymentService::class);
        $validSig = hash_hmac('sha256', "{$payment->gateway_order_id}|pay_rzp_001", 'rzp_secret_wallet_test');
        try {
            $onlineService->verifyWalletRechargeCallback($recharge, $otherPartner, [
                'razorpay_order_id' => $payment->gateway_order_id,
                'razorpay_payment_id' => 'pay_rzp_001',
                'razorpay_signature' => $validSig,
            ]);
            $this->fail('Expected ValidationException when wrong Partner verifies recharge.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('recharge_id', $e->errors());
        }

        // Invalid signature is rejected without crediting wallet
        try {
            $onlineService->verifyWalletRechargeCallback($recharge, $partner, [
                'razorpay_order_id' => $payment->gateway_order_id,
                'razorpay_payment_id' => 'pay_rzp_001',
                'razorpay_signature' => 'bad_signature',
            ]);
            $this->fail('Expected ValidationException for invalid signature.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('signature', $e->errors());
        }
        $this->assertSame('0.00', $account->fresh()->balance);

        // Valid callback verifies recharge: settles 100 outstanding first, credits 400 to wallet
        $verified = $onlineService->verifyWalletRechargeCallback($recharge, $partner, [
            'razorpay_order_id' => $payment->gateway_order_id,
            'razorpay_payment_id' => 'pay_rzp_001',
            'razorpay_signature' => $validSig,
        ]);

        $this->assertSame(PartnerWalletRecharge::STATUS_PAID, $verified->status);
        $this->assertNotNull($verified->verified_at);
        $account->refresh();
        $this->assertSame('0.00', $account->outstanding_balance);
        $this->assertSame('400.00', $account->balance);

        // Notifications & immutable ledger rows recorded
        $this->assertDatabaseHas('notification_delivery_logs', [
            'recipient_id' => $partner->id,
            'idempotency_key' => "recharge.{$recharge->id}.paid",
        ]);
        $this->assertSame(2, PartnerWalletTransaction::query()->where('partner_id', $partner->id)->count());

        // Duplicate webhook + duplicate callback cannot credit twice
        $webhookPayload = [
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_001',
                        'order_id' => $payment->gateway_order_id,
                        'status' => 'captured',
                    ],
                ],
            ],
        ];
        $rawBody = json_encode($webhookPayload);
        $webhookSig = hash_hmac('sha256', $rawBody, 'whsec_wallet_test');
        $this->postJson('/api/v1/webhooks/razorpay', $webhookPayload, [
            'X-Razorpay-Signature' => $webhookSig,
            'X-Razorpay-Event-Id' => 'evt_wallet_dup_1',
        ])->assertOk();

        // Second webhook with same event_id -> duplicate ignored
        $this->postJson('/api/v1/webhooks/razorpay', $webhookPayload, [
            'X-Razorpay-Signature' => $webhookSig,
            'X-Razorpay-Event-Id' => 'evt_wallet_dup_1',
        ])->assertOk();

        $this->assertSame('400.00', $account->fresh()->balance);
        $this->assertSame(2, PartnerWalletTransaction::query()->where('partner_id', $partner->id)->count());
    }

    public function test_failed_recharge_amount_mismatch_and_gateway_switching(): void
    {
        [$admin, $partner] = $this->seedAdminAndPartners();
        $this->configureRazorpaySandbox($admin);
        $onlineService = app(OnlinePaymentService::class);
        $account = app(PartnerWalletService::class)->getOrCreateWalletAccount($partner->id);

        // Failed webhook does not credit wallet
        $init1 = $onlineService->initiateWalletRecharge($partner, 1000.00);
        $p1 = $init1['payment'];
        $failPayload = [
            'event' => 'payment.failed',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_fail',
                        'order_id' => $p1->gateway_order_id,
                        'status' => 'failed',
                    ],
                ],
            ],
        ];
        $rawFail = json_encode($failPayload);
        $this->postJson('/api/v1/webhooks/razorpay', $failPayload, [
            'X-Razorpay-Signature' => hash_hmac('sha256', $rawFail, 'whsec_wallet_test'),
            'X-Razorpay-Event-Id' => 'evt_fail_1',
        ])->assertOk();

        $this->assertSame(PartnerWalletRecharge::STATUS_FAILED, $init1['recharge']->fresh()->status);
        $this->assertSame('0.00', $account->fresh()->balance);

        // Amount mismatch flagged for Admin reconciliation without crediting
        $init2 = $onlineService->initiateWalletRecharge($partner, 1000.00);
        $p2 = $init2['payment'];
        $p2->update(['amount' => '999.00']);
        $sig2 = hash_hmac('sha256', "{$p2->gateway_order_id}|pay_rzp_mismatch", 'rzp_secret_wallet_test');
        try {
            $onlineService->verifyWalletRechargeCallback($init2['recharge'], $partner, [
                'razorpay_order_id' => $p2->gateway_order_id,
                'razorpay_payment_id' => 'pay_rzp_mismatch',
                'razorpay_signature' => $sig2,
            ]);
            $this->fail('Expected ValidationException on payment amount mismatch.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertTrue((bool) ($init2['recharge']->fresh()->metadata['reconciliation_required'] ?? false));
        $this->assertSame('0.00', $account->fresh()->balance);

        // Gateway switching to Cashfree works seamlessly
        $gatewayService = app(GatewayConfigService::class);
        $gatewayService->updateProviderConfig('cashfree', [
            'environment' => 'sandbox',
            'client_id' => 'cf_app_test',
            'client_secret' => 'cf_secret_test',
            'webhook_secret' => 'cf_wh_test',
        ], $admin);
        $gatewayService->activateProvider('cashfree', $admin);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'order_id' => 'cf_ord_wallet_1',
                'payment_session_id' => 'cf_sess_1',
                'order_status' => 'ACTIVE',
            ], 200),
        ]);

        $init3 = $onlineService->initiateWalletRecharge($partner, 2000.00);
        $this->assertSame('cashfree', $init3['recharge']->gateway);
    }

    public function test_admin_wallet_management_adjustments_commissions_and_missing_rule_retry(): void
    {
        [$admin, $partner] = $this->seedAdminAndPartners();
        $viewerAdmin = User::create([
            'name' => 'Viewer Staff',
            'email' => 'viewer.fin@example.test',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $viewerAdmin->assignRole('staff');
        $viewerAdmin->givePermissionTo('payments.view');

        $account = app(PartnerWalletService::class)->getOrCreateWalletAccount($partner->id);

        // Unauthorized staff (only payments.view, no payments.manage) cannot adjust wallet
        $this->actingAs($viewerAdmin, 'web');
        Livewire::test(AdminWallets::class)
            ->call('inspectPartner', $partner->id)
            ->set('adjustType', 'admin_credit')
            ->set('adjustAmount', '250')
            ->set('adjustReason', 'Unauthorized attempt')
            ->call('submitAdjustment')
            ->assertForbidden();

        // Authorized Admin views /admin/finance/wallets and applies adjustment with mandatory reason
        $this->actingAs($admin, 'web')
            ->get(route('admin.finance.wallets.index'))
            ->assertOk()
            ->assertSee('Partner Wallets');

        Livewire::test(AdminWallets::class)
            ->call('inspectPartner', $partner->id)
            ->set('adjustType', 'admin_credit')
            ->set('adjustAmount', '300')
            ->set('adjustReason', 'Promotional bonus credit')
            ->call('submitAdjustment')
            ->assertHasNoErrors();

        $this->assertSame('300.00', $account->fresh()->balance);
        $this->assertDatabaseHas('activity_logs', ['action' => 'wallet.admin_adjustment']);

        // Missing commission rule booking can be retried safely after Admin configures rule
        $cat = ServiceCategory::create(['name' => 'AC Service', 'slug' => 'ac-pc', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'AC Clean', 'slug' => 'ac-clean-pc', 'pricing_type' => 'fixed', 'base_price' => 500.00, 'is_active' => true]);
        $customer = User::create(['name' => 'Cust PC', 'phone' => '+919700008801', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $booking = Booking::create([
            'booking_number' => 'BK-PC-MISS',
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '13:00:00',
            'address_snapshot' => ['line_1' => 'Ranaghat'],
            'problem_description' => '',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 500.00,
            'inspection_fee_snapshot' => 0.00,
            'addons_total_snapshot' => 0.00,
            'estimated_total_snapshot' => 500.00,
            'request_expires_at' => now()->addHour(),
        ]);

        BookingCommissionLedger::create([
            'booking_id' => $booking->id,
            'partner_id' => $partner->id,
            'booking_amount' => '500.00',
            'status' => BookingCommissionLedger::STATUS_RULE_MISSING,
        ]);

        // Admin configures Partner-specific rule in Admin Commissions UI
        Livewire::test(AdminCommissions::class)
            ->set('partnerId', (string) $partner->id)
            ->set('commissionType', 'percentage')
            ->set('commissionValue', '10')
            ->call('saveRule')
            ->assertHasNoErrors();

        Livewire::test(AdminWallets::class)
            ->call('setTab', 'missing_rules')
            ->assertSee('BK-PC-MISS')
            ->call('retryMissingRuleSettlement', $booking->id)
            ->assertHasNoErrors();

        $ledger = $booking->commissionLedger()->firstOrFail();
        $this->assertSame(BookingCommissionLedger::STATUS_DEDUCTED, $ledger->status);
        $this->assertSame('50.00', $ledger->commission_amount);
        $this->assertSame('250.00', $account->fresh()->balance);

        // Updating rule later does NOT change historical ledger snapshot
        app(FinanceService::class)->saveCommissionRule([
            'partner_id' => $partner->id,
            'commission_type' => 'percentage',
            'commission_value' => 25.00,
            'is_active' => true,
        ], $admin);
        $this->assertSame('50.00', $ledger->fresh()->commission_amount);
    }

    private function configureRazorpaySandbox(User $admin): void
    {
        $gatewayService = app(GatewayConfigService::class);
        $gatewayService->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_wallet123',
            'key_secret' => 'rzp_secret_wallet_test',
            'webhook_secret' => 'whsec_wallet_test',
        ], $admin);
        $gatewayService->activateProvider('razorpay', $admin);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_'.uniqid(),
                'status' => 'created',
            ], 200),
        ]);
    }

    private function seedAdminAndPartners(): array
    {
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'super.wallet@example.test',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $admin->assignRole('super_admin');

        $partner = User::create([
            'name' => 'Partner Wallet One',
            'phone' => '+919822200001',
            'status' => UserStatus::Active,
        ]);
        $partner->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $partner->id,
            'provider_code' => 'MD-WC-1',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);

        $otherPartner = User::create([
            'name' => 'Partner Wallet Two',
            'phone' => '+919822200002',
            'status' => UserStatus::Active,
        ]);
        $otherPartner->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $otherPartner->id,
            'provider_code' => 'MD-WC-2',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);

        return [$admin, $partner, $otherPartner];
    }
}
