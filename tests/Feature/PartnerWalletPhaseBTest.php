<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\BookingOtp;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\CustomerProfile;
use App\Models\MistriAvailability;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\AvailableMistriService;
use App\Services\Booking\BookingOtpService;
use App\Services\Booking\BookingService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\PartnerWalletService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class PartnerWalletPhaseBTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_global_and_partner_specific_commission_rules_and_wallet_deduction_scenarios(): void
    {
        [$admin, $area, $service, $customer, $mistri] = $this->seedFixture();
        $finance = app(FinanceService::class);
        $walletService = app(PartnerWalletService::class);

        // 1. Global rule: 10% on 400 = 40.00; wallet 500 -> 460, outstanding 0
        $finance->saveCommissionRule([
            'commission_type' => 'percentage',
            'commission_value' => 10.00,
            'is_active' => true,
        ], $admin);

        $account = $walletService->getOrCreateWalletAccount($mistri->id);
        $account->update(['balance' => '500.00']);

        $b1 = $this->createAndCompleteBookingViaOtp($customer, $mistri, $service, $area, '2026-12-16', '13:00');
        $l1 = $b1->commissionLedger()->firstOrFail();

        $this->assertSame(BookingCommissionLedger::STATUS_DEDUCTED, $l1->status);
        $this->assertSame('40.00', $l1->commission_amount);
        $this->assertSame('40.00', $l1->wallet_deducted_amount);
        $this->assertSame('0.00', $l1->outstanding_amount);
        $this->assertSame('460.00', $account->fresh()->balance);
        $this->assertSame('0.00', $account->fresh()->outstanding_balance);

        // 2. Partner-specific rule overrides Global rule (15% on 400 = 60.00), wallet equal to commission (60 -> 0)
        $finance->saveCommissionRule([
            'partner_id' => $mistri->id,
            'commission_type' => 'percentage',
            'commission_value' => 15.00,
            'is_active' => true,
        ], $admin);

        $account->update(['balance' => '60.00']);
        $b2 = $this->createAndCompleteBookingViaOtp($customer, $mistri, $service, $area, '2026-12-16', '15:00');
        $l2 = $b2->commissionLedger()->firstOrFail();

        $this->assertSame(BookingCommissionLedger::STATUS_DEDUCTED, $l2->status);
        $this->assertSame('60.00', $l2->commission_amount);
        $this->assertSame('60.00', $l2->wallet_deducted_amount);
        $this->assertSame('0.00', $l2->outstanding_amount);
        $this->assertSame('0.00', $account->fresh()->balance);
        $this->assertSame('0.00', $account->fresh()->outstanding_balance);

        // 3. Wallet 0 & Outstanding 0 does NOT block new booking assignment or acceptance
        $this->assertFalse($walletService->hasOutstandingBalance($mistri->id));
        $this->assertTrue(app(AvailableMistriService::class)->eligibleQuery($service, null, $area->id)->where('user_id', $mistri->id)->exists());

        // 4. Wallet lower than commission: wallet 10, commission 60 -> deduct 10, balance 0, outstanding 50
        $account->update(['balance' => '10.00']);
        $b3 = $this->createAndCompleteBookingViaOtp($customer, $mistri, $service, $area, '2026-12-16', '17:00');
        $l3 = $b3->commissionLedger()->firstOrFail();

        $this->assertSame(BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED, $l3->status);
        $this->assertSame('60.00', $l3->commission_amount);
        $this->assertSame('10.00', $l3->wallet_deducted_amount);
        $this->assertSame('50.00', $l3->outstanding_amount);
        $this->assertSame('0.00', $account->fresh()->balance);
        $this->assertSame('50.00', $account->fresh()->outstanding_balance);

        // Direct CashOnService payment remains Pending (separate from commission) & no MistriEarning created
        $p3 = Payment::query()->where('booking_id', $b3->id)->firstOrFail();
        $this->assertSame(PaymentMethod::CashOnService, $p3->payment_method);
        $this->assertSame(PaymentStatus::Pending, $p3->status);
        $this->assertSame(0, MistriEarning::query()->where('booking_id', $b3->id)->count());

        // Historical rule change does NOT recalculate old ledgers
        $finance->saveCommissionRule([
            'partner_id' => $mistri->id,
            'commission_type' => 'percentage',
            'commission_value' => 25.00,
            'is_active' => true,
        ], $admin);
        $this->assertSame('60.00', $l3->fresh()->commission_amount);
    }

    public function test_missing_commission_rule_completes_booking_alerts_admin_and_retries_safely(): void
    {
        [$admin, $area, $service, $customer, $mistri] = $this->seedFixture();
        $walletService = app(PartnerWalletService::class);
        $account = $walletService->getOrCreateWalletAccount($mistri->id);
        $account->update(['balance' => '200.00']);

        // No CommissionRule configured -> booking completes, ledger is rule_missing with NULL rate/amount, Admin alerted
        $booking = $this->createAndCompleteBookingViaOtp($customer, $mistri, $service, $area, '2026-12-16', '13:00');
        $this->assertSame(BookingStatus::Completed, $booking->status);

        $ledger = $booking->commissionLedger()->firstOrFail();
        $this->assertSame(BookingCommissionLedger::STATUS_RULE_MISSING, $ledger->status);
        $this->assertNull($ledger->commission_rate);
        $this->assertNull($ledger->commission_amount);
        $this->assertSame('200.00', $account->fresh()->balance);

        $this->assertTrue(
            DB::table('notifications')
                ->where('notifiable_id', $admin->id)
                ->where('type', 'App\\Notifications\\MissingCommissionRuleNotification')
                ->exists()
        );
        $this->assertDatabaseHas('activity_logs', ['action' => 'commission.rule_missing', 'subject_id' => $booking->id]);

        // Admin configures rule and retries settlement -> settles once
        app(FinanceService::class)->saveCommissionRule([
            'commission_type' => 'fixed',
            'commission_value' => 50.00,
            'is_active' => true,
        ], $admin);

        $retried = $walletService->settleBookingCommission($booking, $admin);
        $this->assertSame(BookingCommissionLedger::STATUS_DEDUCTED, $retried->status);
        $this->assertSame('50.00', $retried->commission_amount);
        $this->assertSame('150.00', $account->fresh()->balance);

        // Second retry is idempotent (no duplicate deduction)
        $walletService->settleBookingCommission($booking, $admin);
        $this->assertSame('150.00', $account->fresh()->balance);
        $this->assertSame(1, PartnerWalletTransaction::query()->where('partner_id', $mistri->id)->count());
    }

    public function test_outstanding_blocks_new_assignments_and_acceptance_while_existing_confirmed_remains_completable_and_recharge_restores_eligibility(): void
    {
        [$admin, $area, $service, $customer, $mistri] = $this->seedFixture();
        $bookingService = app(BookingService::class);
        $walletService = app(PartnerWalletService::class);

        app(FinanceService::class)->saveCommissionRule([
            'commission_type' => 'fixed',
            'commission_value' => 100.00,
            'is_active' => true,
        ], $admin);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Kolkata'));

        // Create two bookings while outstanding = 0:
        // bConfirmed: accepted & confirmed BEFORE outstanding occurs
        // bPending: still pending acceptance when outstanding occurs
        $bConfirmed = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '13:00',
        ]);
        $bookingService->acceptBooking($mistri, $bConfirmed->id);

        $bPending = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '15:00',
        ]);

        // Set outstanding = 100.00
        $account = $walletService->getOrCreateWalletAccount($mistri->id);
        $account->update(['balance' => '0.00', 'outstanding_balance' => '100.00']);

        // 1. Excluded from AvailableMistriService discovery
        $this->assertFalse(app(AvailableMistriService::class)->eligibleQuery($service, null, $area->id)->where('user_id', $mistri->id)->exists());

        // 2. New booking assignment blocked via API & Service
        Sanctum::actingAs($customer, ['customer']);
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '17:00',
        ])->assertUnprocessable();

        // 3. New booking acceptance blocked via API & Service
        Sanctum::actingAs($mistri, ['mistri']);
        $this->postJson("/api/v1/mistri/bookings/{$bPending->id}/accept")->assertUnprocessable();

        // 4. Existing Confirmed booking remains active and completable via OTP
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 12:00:00', 'Asia/Kolkata'));
        $bookingService->startJourney($mistri, $bConfirmed->id);
        $bookingService->markArrived($mistri, $bConfirmed->id);
        $startOtp = app(BookingOtpService::class)->getCustomerOtp($customer, $bConfirmed, BookingOtp::PURPOSE_START_JOB);
        $bookingService->startJobWithOtp($mistri, $bConfirmed->id, $startOtp['code']);
        $bookingService->requestCompletionVerification($mistri, $bConfirmed->id);
        $completeOtp = app(BookingOtpService::class)->getCustomerOtp($customer, $bConfirmed, BookingOtp::PURPOSE_COMPLETE_JOB);
        $bookingService->completeJobWithOtp($mistri, $bConfirmed->id, $completeOtp['code']);

        $this->assertSame(BookingStatus::Completed, $bConfirmed->fresh()->status);
        // 100 initial + 100 new commission = 200 outstanding
        $this->assertSame('200.00', $account->fresh()->outstanding_balance);

        // 5. Verified recharge of 500 settles 200 outstanding first and credits 300 to wallet
        $recharge = PartnerWalletRecharge::create([
            'wallet_account_id' => $account->id,
            'partner_id' => $mistri->id,
            'amount' => '500.00',
            'gateway' => 'razorpay',
            'idempotency_key' => 'rch_phase_b_1',
            'status' => PartnerWalletRecharge::STATUS_PAID,
            'verified_at' => now(),
        ]);
        $walletService->applyVerifiedRecharge($recharge, $admin);
        // Duplicate apply is idempotent
        $walletService->applyVerifiedRecharge($recharge, $admin);

        $account->refresh();
        $this->assertSame('0.00', $account->outstanding_balance);
        $this->assertSame('300.00', $account->balance);

        // Eligibility restored -> pending booking (still within request expiry window) can now be accepted!
        $bPending->update(['request_expires_at' => now()->addHours(2)]);
        $accepted = $bookingService->acceptBooking($mistri, $bPending->id);
        $this->assertSame(BookingStatus::Confirmed, $accepted->status);
    }

    public function test_duplicate_otp_and_ledger_immutability_and_historical_data_preservation(): void
    {
        [$admin, $area, $service, $customer, $mistri] = $this->seedFixture();
        $walletService = app(PartnerWalletService::class);
        app(FinanceService::class)->saveCommissionRule([
            'commission_type' => 'fixed',
            'commission_value' => 40.00,
            'is_active' => true,
        ], $admin);

        $account = $walletService->getOrCreateWalletAccount($mistri->id);
        $account->update(['balance' => '100.00']);

        // Seed legacy MistriEarning & MistriPayout to confirm zero interference
        $legacyBooking = Booking::create([
            'booking_number' => 'BK-LEG-001',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => '2026-12-10',
            'scheduled_time' => '11:00:00',
            'address_snapshot' => ['line_1' => 'Legacy'],
            'problem_description' => '',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 400.00,
            'inspection_fee_snapshot' => 0.00,
            'addons_total_snapshot' => 0.00,
            'estimated_total_snapshot' => 400.00,
            'request_expires_at' => now()->subDays(5),
        ]);
        $legacyPayment = Payment::create([
            'payment_number' => 'PAY-LEG-001',
            'booking_id' => $legacyBooking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 400.00,
        ]);
        $legacyEarning = MistriEarning::create([
            'booking_id' => $legacyBooking->id,
            'payment_id' => $legacyPayment->id,
            'mistri_id' => $mistri->id,
            'gross_amount' => 400.00,
            'commission_type_snapshot' => 'fixed',
            'commission_rate_snapshot' => 40.00,
            'commission_amount' => 40.00,
            'net_amount' => 360.00,
            'status' => 'available',
            'calculated_at' => now()->subDays(5),
        ]);
        $legacyPayout = MistriPayout::create([
            'payout_number' => 'PO-LEG-001',
            'mistri_id' => $mistri->id,
            'amount' => 360.00,
            'status' => 'processed',
            'payout_method' => 'upi',
        ]);

        // Complete a new booking via OTP
        $b = $this->createAndCompleteBookingViaOtp($customer, $mistri, $service, $area, '2026-12-16', '13:00');
        $this->assertSame('60.00', $account->fresh()->balance);

        // Duplicate settlement call does NOT deduct twice
        $walletService->settleBookingCommission($b, $mistri);
        $this->assertSame('60.00', $account->fresh()->balance);
        $this->assertSame(1, PartnerWalletTransaction::query()->where('partner_id', $mistri->id)->count());

        // Duplicate OTP replay is rejected
        try {
            app(BookingService::class)->completeJobWithOtp($mistri, $b->id, '123456');
            $this->fail('Expected ValidationException on completed booking.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Wallet transaction is immutable
        $tx = PartnerWalletTransaction::query()->where('partner_id', $mistri->id)->firstOrFail();
        try {
            $tx->update(['amount' => '1.00']);
            $this->fail('Expected LogicException on transaction update.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Legacy records unchanged
        $this->assertSame('360.00', $legacyEarning->fresh()->net_amount);
        $this->assertSame('360.00', $legacyPayout->fresh()->amount);
    }

    private function createAndCompleteBookingViaOtp(User $customer, User $mistri, Service $service, ServiceArea $area, string $date, string $time): Booking
    {
        $bookingService = app(BookingService::class);
        $otpService = app(BookingOtpService::class);

        CarbonImmutable::setTestNow(CarbonImmutable::parse("{$date} 09:00:00", 'Asia/Kolkata'));
        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => $date,
            'scheduled_time' => $time,
        ]);
        $bookingService->acceptBooking($mistri, $booking->id);

        $hour = (int) substr($time, 0, 2);
        $startAt = sprintf('%s %02d:00:00', $date, max(9, $hour - 1));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($startAt, 'Asia/Kolkata'));

        $bookingService->startJourney($mistri, $booking->id);
        $bookingService->markArrived($mistri, $booking->id);
        $startOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_START_JOB);
        $bookingService->startJobWithOtp($mistri, $booking->id, $startOtp['code']);
        $bookingService->requestCompletionVerification($mistri, $booking->id);
        $completeOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_COMPLETE_JOB);

        return $bookingService->completeJobWithOtp($mistri, $booking->id, $completeOtp['code']);
    }

    private function seedFixture(): array
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 08:00:00', 'Asia/Kolkata'));
        $admin = User::create([
            'name' => 'Finance Admin',
            'email' => 'fin.admin@example.test',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $admin->assignRole('admin');

        $city = City::create([
            'name' => 'Ranaghat',
            'district' => 'Nadia',
            'state' => 'West Bengal',
            'slug' => 'ranaghat-pb',
            'is_active' => true,
        ]);
        $area = ServiceArea::create([
            'city_id' => $city->id,
            'name' => 'Ranaghat Town',
            'pincode' => '741201',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'radius_km' => 10,
            'is_active' => true,
        ]);

        $cat = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'elec-pb', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Wiring Repair',
            'slug' => 'wiring-repair-pb',
            'pricing_type' => 'fixed',
            'base_price' => 400.00,
            'estimated_duration_mins' => 60,
            'is_active' => true,
        ]);

        $customer = User::create([
            'name' => 'Customer PB',
            'phone' => '+919700009001',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $mistri = User::create([
            'name' => 'Mistri PB',
            'phone' => '+919800009001',
            'status' => UserStatus::Active,
        ]);
        $mistri->assignRole('mistri');
        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MD-PB-1',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);
        $profile->categories()->sync([$cat->id]);
        $profile->serviceAreas()->sync([$area->id]);

        for ($day = 0; $day <= 6; $day++) {
            MistriAvailability::create([
                'mistri_profile_id' => $profile->id,
                'day_of_week' => $day,
                'start_time' => '09:00:00',
                'end_time' => '21:00:00',
                'is_active' => true,
            ]);
        }

        return [$admin, $area, $service, $customer, $mistri];
    }
}
