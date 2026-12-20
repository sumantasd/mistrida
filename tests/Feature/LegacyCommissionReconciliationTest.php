<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Wallets as AdminWallets;
use App\Livewire\Partner\Earnings as PartnerEarnings;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\BookingOtp;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\MistriEarning;
use App\Models\MistriProfile;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletTransaction;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\BookingOtpService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\PartnerWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LegacyCommissionReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private City $city;
    private ServiceArea $area;
    private ServiceCategory $category;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');
        $adminRole = Role::findOrCreate('super_admin', 'web');
        Permission::findOrCreate('payments.view', 'web');
        Permission::findOrCreate('payments.manage', 'web');
        $adminRole->givePermissionTo(['payments.view', 'payments.manage']);

        $this->city = City::create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::create(['city_id' => $this->city->id, 'name' => 'Ranaghat', 'slug' => 'ranaghat', 'is_active' => true]);
        $this->category = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true, 'sort_order' => 1]);
        $this->service = Service::create([
            'category_id' => $this->category->id,
            'name' => 'Switches & Sockets Service',
            'slug' => 'switches-sockets',
            'pricing_type' => 'fixed',
            'base_price' => 199,
            'inspection_fee' => 99,
            'is_active' => true,
        ]);
    }

    private function makePartner(string $name, string $phone): User
    {
        $partner = User::factory()->create(['name' => $name, 'phone' => $phone, 'status' => UserStatus::Active]);
        $partner->assignRole('mistri');

        MistriProfile::create([
            'user_id' => $partner->id,
            'provider_code' => 'MST-'.strtoupper(substr(md5($phone), 0, 6)),
            'city_id' => $this->city->id,
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => 'verified',
            'is_verified' => true,
            'is_available' => true,
            'experience_years' => 3,
        ]);

        return $partner;
    }

    private function makeBooking(User $customer, User $partner, BookingStatus $status, float $amount = 298.0): Booking
    {
        return Booking::create([
            'booking_number' => 'BK-LEG-'.uniqid(),
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'city_id' => $this->city->id,
            'service_area_id' => $this->area->id,
            'service_id' => $this->service->id,
            'status' => $status,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00',
            'address_snapshot' => ['address_line' => 'Park Street Road'],
            'problem_description' => 'Switch repair',
            'service_name_snapshot' => $this->service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 199,
            'inspection_fee_snapshot' => 99,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => $amount,
            'request_expires_at' => now()->addHour(),
            'completed_at' => $status === BookingStatus::Completed ? now()->subHour() : null,
        ]);
    }

    public function test_legacy_completed_booking_with_verified_snapshot_reconciles_deducts_and_is_idempotent(): void
    {
        $partner = $this->makePartner('Jayanta', '+919800002001');
        $customer = User::factory()->create(['name' => 'Sumanta', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $walletService = app(PartnerWalletService::class);
        $walletService->adminAdjustWallet($partner, PartnerWalletTransaction::TYPE_ADMIN_CREDIT, 1000.0, 'Fund Add', $admin);

        $rule = CommissionRule::create([
            'commission_type' => 'percentage',
            'commission_value' => 10,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $booking = $this->makeBooking($customer, $partner, BookingStatus::Completed, 298.0);
        $payment = Payment::create([
            'payment_number' => 'PAY-LEG-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 298.0,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'paid_at' => now()->subMinutes(50),
        ]);

        $earning = MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $payment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 298.0,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.0,
            'commission_amount' => 29.8,
            'net_amount' => 268.2,
            'status' => 'available',
            'calculated_at' => now()->subMinutes(50),
        ]);

        // Reconcile once
        $ledger1 = $walletService->reconcileLegacyBookingCommission($booking);
        $this->assertSame('29.80', (string) $ledger1->commission_amount);
        $this->assertSame('29.80', (string) $ledger1->wallet_deducted_amount);
        $this->assertSame('0.00', (string) $ledger1->outstanding_amount);
        $this->assertSame(BookingCommissionLedger::STATUS_DEDUCTED, $ledger1->status);

        // Duplicate reconciliation cannot deduct twice
        $ledger2 = $walletService->reconcileLegacyBookingCommission($booking);
        $this->assertSame($ledger1->id, $ledger2->id);

        $account = PartnerWalletAccount::where('partner_id', $partner->id)->firstOrFail();
        $this->assertSame('970.20', (string) $account->balance);
        $this->assertSame('0.00', (string) $account->outstanding_balance);
        $this->assertSame(1, PartnerWalletTransaction::where('idempotency_key', "legacy.commission.booking.{$booking->id}")->count());

        // Existing MistriEarning & direct collection Payment remain preserved; direct collection not a payout liability
        $this->assertNotNull($earning->fresh());
        $this->assertSame('298.00', (string) $payment->fresh()->amount);
        $this->assertSame(0.0, app(FinanceService::class)->getMistriBalanceSummary($partner->id)['available_balance']);
    }

    public function test_legacy_booking_without_rule_requires_admin_approval_and_partner_dashboard_shows_pending_review(): void
    {
        $partner = $this->makePartner('Partner NoRule', '+919800002002');
        $customer = User::factory()->create(['name' => 'Cust NoRule', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Finance Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $walletService = app(PartnerWalletService::class);
        $walletService->adminAdjustWallet($partner, PartnerWalletTransaction::TYPE_ADMIN_CREDIT, 100.0, 'Initial credit', $admin);

        $booking = $this->makeBooking($customer, $partner, BookingStatus::Completed, 500.0);

        // Without historical rule or snapshot, automatic reconciliation must be rejected
        try {
            $walletService->reconcileLegacyBookingCommission($booking);
            $this->fail('Expected ValidationException when no historical rule exists.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('commission_rule', $e->errors());
        }

        // Partner dashboard must show "Commission Pending Admin Review"
        $this->actingAs($partner);
        Livewire::test(PartnerEarnings::class)
            ->assertSee($booking->booking_number)
            ->assertSee('Commission Pending Admin Review');

        // Admin approves 12% commission via AdminWallets UI
        $this->actingAs($admin);
        Livewire::test(AdminWallets::class)
            ->call('setTab', 'legacy_reconciliation')
            ->assertSee($booking->booking_number)
            ->assertSee('Requires Admin Approval')
            ->set("legacyApprovedTypes.{$booking->id}", 'percentage')
            ->set("legacyApprovedRates.{$booking->id}", '12')
            ->set("legacyApprovalReasons.{$booking->id}", 'Approved 12% legacy rate')
            ->call('approveLegacyCommission', $booking->id)
            ->assertSee('Approved & reconciled legacy commission');

        $ledger = BookingCommissionLedger::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('60.00', (string) $ledger->commission_amount);
        $this->assertSame('60.00', (string) $ledger->wallet_deducted_amount);
        $this->assertSame($admin->id, $ledger->metadata['approved_by']);
        $this->assertSame('Approved 12% legacy rate', $ledger->metadata['approval_reason']);
        $this->assertTrue(ActivityLog::where('action', 'wallet.legacy_commission_reconciled')->exists());

        $account = PartnerWalletAccount::where('partner_id', $partner->id)->firstOrFail();
        $this->assertSame('40.00', (string) $account->balance);
    }

    public function test_insufficient_wallet_balance_creates_outstanding_commission(): void
    {
        $partner = $this->makePartner('Low Wallet', '+919800002003');
        $customer = User::factory()->create(['name' => 'Cust Low', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin Low', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $walletService = app(PartnerWalletService::class);
        $walletService->adminAdjustWallet($partner, PartnerWalletTransaction::TYPE_ADMIN_CREDIT, 20.0, 'Small credit', $admin);

        $booking = $this->makeBooking($customer, $partner, BookingStatus::Completed, 500.0);

        $ledger = $walletService->reconcileLegacyBookingCommission($booking, $admin, 10.0, 'percentage', 'Admin approved 10%');
        $this->assertSame('50.00', (string) $ledger->commission_amount);
        $this->assertSame('20.00', (string) $ledger->wallet_deducted_amount);
        $this->assertSame('30.00', (string) $ledger->outstanding_amount);
        $this->assertSame(BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED, $ledger->status);

        $account = PartnerWalletAccount::where('partner_id', $partner->id)->firstOrFail();
        $this->assertSame('0.00', (string) $account->balance);
        $this->assertSame('30.00', (string) $account->outstanding_balance);
    }

    public function test_incomplete_booking_and_unverified_otp_booking_cannot_be_reconciled(): void
    {
        $partner = $this->makePartner('Guard Partner', '+919800002004');
        $customer = User::factory()->create(['name' => 'Cust Guard', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin Guard', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $walletService = app(PartnerWalletService::class);

        $incomplete = $this->makeBooking($customer, $partner, BookingStatus::Confirmed, 300.0);
        try {
            $walletService->reconcileLegacyBookingCommission($incomplete, $admin, 10.0, 'percentage', 'Should fail');
            $this->fail('Expected ValidationException for incomplete booking.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Completed booking that has an unconsumed completion OTP record does not qualify
        $badOtpBooking = $this->makeBooking($customer, $partner, BookingStatus::Completed, 300.0);
        app(BookingOtpService::class)->issueOtp($badOtpBooking, BookingOtp::PURPOSE_COMPLETE_JOB, 10);

        try {
            $walletService->reconcileLegacyBookingCommission($badOtpBooking, $admin, 10.0, 'percentage', 'Should fail');
            $this->fail('Expected ValidationException for unverified OTP booking.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('otp', $e->errors());
        }
    }
}
