<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Earnings as AdminFinanceEarnings;
use App\Livewire\Partner\Earnings as PartnerEarnings;
use App\Livewire\Partner\Payouts as PartnerPayouts;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\MistriEarning;
use App\Models\MistriProfile;
use App\Models\PartnerWalletTransaction;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\OnlinePaymentService;
use App\Services\Finance\PartnerWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialLogicCorrectionTest extends TestCase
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
        Permission::findOrCreate('finance.view', 'web');
        Permission::findOrCreate('payments.manage', 'web');
        $adminRole->givePermissionTo(['finance.view', 'payments.manage']);

        $this->city = City::create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::create(['city_id' => $this->city->id, 'name' => 'Ranaghat', 'slug' => 'ranaghat', 'is_active' => true]);
        $this->category = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true, 'sort_order' => 1]);
        $this->service = Service::create([
            'category_id' => $this->category->id,
            'name' => 'Fan Repair',
            'slug' => 'fan-repair',
            'pricing_type' => 'fixed',
            'base_price' => 300,
            'inspection_fee' => 98,
            'is_active' => true,
        ]);

        CommissionRule::create([
            'name' => 'Default 10%',
            'commission_type' => 'percentage',
            'commission_value' => 10,
            'effective_from' => now()->subDay()->toDateString(),
            'is_active' => true,
            'priority' => 10,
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
            'experience_years' => 4,
        ]);

        return $partner;
    }

    private function makeBookingWithPayment(User $customer, User $partner, BookingStatus $status, float $amount = 398.0): array
    {
        $booking = Booking::create([
            'booking_number' => 'BK-FLC-'.uniqid(),
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'city_id' => $this->city->id,
            'service_area_id' => $this->area->id,
            'service_id' => $this->service->id,
            'status' => $status,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'address_snapshot' => ['address_line' => 'Station Road'],
            'problem_description' => 'Fan not spinning',
            'service_name_snapshot' => $this->service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => $amount,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => $amount,
            'request_expires_at' => now()->addHour(),
            'completed_at' => $status === BookingStatus::Completed ? now() : null,
        ]);

        $payment = Payment::create([
            'payment_number' => 'PAY-FLC-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Pending,
            'amount' => $amount,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        return [$booking, $payment];
    }

    public function test_incomplete_bookings_cannot_confirm_cash_or_generate_earnings(): void
    {
        $partner = $this->makePartner('Partner One', '+919800001001');
        $customer = User::factory()->create(['name' => 'Cust One', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin One', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $finance = app(FinanceService::class);

        foreach ([
            BookingStatus::Pending,
            BookingStatus::Accepted,
            BookingStatus::Confirmed,
            BookingStatus::OnTheWay,
            BookingStatus::Arrived,
            BookingStatus::InProgress,
        ] as $nonCompletedStatus) {
            [$booking, $payment] = $this->makeBookingWithPayment($customer, $partner, $nonCompletedStatus);

            try {
                $finance->confirmCashOnService($payment, $admin);
                $this->fail("Expected ValidationException for status {$nonCompletedStatus->value}");
            } catch (ValidationException $e) {
                $this->assertTrue(true);
            }

            $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
            $this->assertSame(0, MistriEarning::where('booking_id', $booking->id)->count());
            $this->assertSame(0, BookingCommissionLedger::where('booking_id', $booking->id)->count());
        }
    }

    public function test_online_gateway_settlement_does_not_create_earning_for_incomplete_booking(): void
    {
        $partner = $this->makePartner('Partner Two', '+919800001002');
        $customer = User::factory()->create(['name' => 'Cust Two', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$booking] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::Confirmed, 500.0);
        $onlinePayment = Payment::create([
            'payment_number' => 'PAY-ONL-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Initiated,
            'amount' => 500.0,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        $onlineService = app(OnlinePaymentService::class);
        $method = new \ReflectionMethod($onlineService, 'applyNormalizedGatewayStatus');
        $method->setAccessible(true);
        $method->invoke($onlineService, $onlinePayment, PaymentStatus::Paid, 'gw_pay_1', 'captured', null, 'webhook');

        $this->assertSame(PaymentStatus::Paid, $onlinePayment->fresh()->status);
        $this->assertSame(0, MistriEarning::where('booking_id', $booking->id)->count());
    }

    public function test_reverse_incomplete_booking_earnings_is_idempotent_and_preserves_history(): void
    {
        $partner = $this->makePartner('Partner Three', '+919800001003');
        $customer = User::factory()->create(['name' => 'Cust Three', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin Three', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        [$completedBooking, $completedPayment] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::Completed, 298.0);
        [$confirmedBooking, $confirmedPayment] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::Confirmed, 398.0);

        $rule = CommissionRule::first();

        MistriEarning::create([
            'booking_id' => $completedBooking->id,
            'payment_id' => $completedPayment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 298.0,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10,
            'commission_amount' => 29.8,
            'net_amount' => 268.2,
            'status' => 'available',
            'calculated_at' => now(),
        ]);

        $staleEarning = MistriEarning::create([
            'booking_id' => $confirmedBooking->id,
            'payment_id' => $confirmedPayment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 398.0,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10,
            'commission_amount' => 39.8,
            'net_amount' => 358.2,
            'status' => 'available',
            'calculated_at' => now(),
        ]);

        $finance = app(FinanceService::class);
        $this->assertSame(1, $finance->reverseIncompleteBookingEarnings($admin));
        $this->assertSame(0, $finance->reverseIncompleteBookingEarnings($admin)); // idempotent

        $this->assertSame('reversed', $staleEarning->fresh()->status);

        $summary = $finance->getMistriBalanceSummary($partner->id);
        $this->assertSame(298.0, $summary['total_gross']);
        $this->assertSame(29.8, $summary['total_commission']);
        $this->assertSame(268.2, $summary['total_net_earned']);
        $this->assertSame(0.0, $summary['available_balance']);
    }

    public function test_admin_manual_wallet_credit_and_completion_otp_commission_separation(): void
    {
        $partner = $this->makePartner('Partner Four', '+919800001004');
        $customer = User::factory()->create(['name' => 'Cust Four', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin Four', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $walletService = app(PartnerWalletService::class);
        $walletService->adminAdjustWallet($partner, PartnerWalletTransaction::TYPE_ADMIN_CREDIT, 1000.0, 'Fund Add', $admin);

        // Manual wallet credit must NOT create MistriEarning
        $this->assertSame(0, MistriEarning::where('mistri_id', $partner->id)->count());

        // Awaiting verification booking -> completeJobWithOtp settles commission once via wallet
        [$booking] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::AwaitingCustomerVerification, 400.0);
        $otp = app(\App\Services\Booking\BookingOtpService::class)->issueOtp($booking, \App\Models\BookingOtp::PURPOSE_COMPLETE_JOB, 10);
        $bookingService = app(BookingService::class);
        $bookingService->completeJobWithOtp($partner, $booking->id, \Illuminate\Support\Facades\Crypt::decryptString($otp->customer_code_encrypted));

        $wallet = $walletService->getOrCreateWalletAccount($partner->id);
        $this->assertSame('960.00', number_format((float) $wallet->balance, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->outstanding_balance, 2, '.', ''));

        $this->actingAs($partner);
        Livewire::test(PartnerEarnings::class)
            ->assertSee('960.00')     // Wallet Balance
            ->assertSee('400.00')     // Total Service Value (completed only)
            ->assertSee('40.00')      // Commission Generated & Deducted
            ->assertSee('1,000.00')   // Admin Wallet Adjustments
            ->assertSee('Completion OTP Verified')
            ->assertDontSee('Request Payout');
    }

    public function test_payout_requests_blocked_across_web_and_api_for_direct_collections(): void
    {
        $partner = $this->makePartner('Partner Five', '+919800001005');
        $customer = User::factory()->create(['name' => 'Cust Five', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$booking, $payment] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::Completed, 298.0);
        app(FinanceService::class)->confirmCashOnService($payment, $partner);

        // Livewire Partner\Payouts blocks request
        $this->actingAs($partner);
        Livewire::test(PartnerPayouts::class)
            ->set('payoutMethod', 'upi')
            ->set('accountIdentifier', 'partner@upi')
            ->set('amount', '200')
            ->call('requestPayout')
            ->assertSee('Payout requests are disabled for direct Cash/UPI customer collections.');

        // API POST /api/v1/mistri/payouts returns 422
        Sanctum::actingAs($partner, ['*']);
        $this->postJson('/api/v1/mistri/payouts', [
            'amount' => 200,
            'payout_method' => 'upi',
            'account_identifier' => 'partner@upi',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Payout requests are disabled for direct Cash/UPI customer collections.');
    }

    public function test_admin_finance_earnings_reports_cleanly_without_reversed_or_incomplete_records(): void
    {
        $partner = $this->makePartner('Partner Six', '+919800001006');
        $customer = User::factory()->create(['name' => 'Cust Six', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $admin = User::factory()->create(['name' => 'Admin Six', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        [$completedBooking, $completedPayment] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::Completed, 298.0);
        [$confirmedBooking, $confirmedPayment] = $this->makeBookingWithPayment($customer, $partner, BookingStatus::Confirmed, 398.0);

        $rule = CommissionRule::first();
        MistriEarning::create([
            'booking_id' => $completedBooking->id,
            'payment_id' => $completedPayment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 298.0,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10,
            'commission_amount' => 29.8,
            'net_amount' => 268.2,
            'status' => 'available',
            'calculated_at' => now(),
        ]);
        MistriEarning::create([
            'booking_id' => $confirmedBooking->id,
            'payment_id' => $confirmedPayment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 398.0,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10,
            'commission_amount' => 39.8,
            'net_amount' => 358.2,
            'status' => 'reversed',
            'calculated_at' => now(),
        ]);

        $this->actingAs($admin);
        Livewire::test(AdminFinanceEarnings::class)
            ->assertSee($completedBooking->booking_number)
            ->assertDontSee($confirmedBooking->booking_number)
            ->assertSee('Completed Service Value')
            ->assertSee('Customer Direct Collection')
            ->assertSee('Admin Wallet Adjustments');
    }
}
