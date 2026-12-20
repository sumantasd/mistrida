<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Dashboard as PartnerDashboard;
use App\Livewire\Partner\Earnings as PartnerEarnings;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\City;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\PartnerWalletAccount;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Finance\FinanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PartnerEarningsReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $partner;
    private User $otherPartner;
    private Service $service;
    private ServiceArea $area;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->customer = User::factory()->create(['name' => 'Customer', 'phone' => '9700000001']);
        $this->customer->assignRole('customer');

        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $this->service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Switches & Sockets Service',
            'slug' => 'switches-sockets',
            'base_price' => 298,
            'is_active' => true,
        ]);

        $this->partner = User::factory()->create(['name' => 'Jayanta Das', 'phone' => '9700000002', 'status' => UserStatus::Active]);
        $this->partner->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->partner->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-JAY1',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->otherPartner = User::factory()->create(['name' => 'Other Partner', 'phone' => '9700000003', 'status' => UserStatus::Active]);
        $this->otherPartner->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->otherPartner->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-OTH2',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    private function createBooking(User $mistri, BookingStatus $status, float $amount, ?string $completedAt = null): Booking
    {
        return Booking::query()->create([
            'booking_number' => 'BK-'.strtoupper(uniqid()),
            'customer_id' => $this->customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $this->service->id,
            'service_area_id' => $this->area->id,
            'status' => $status,
            'service_name_snapshot' => $this->service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => $amount,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => $amount,
            'scheduled_date' => CarbonImmutable::today('Asia/Kolkata')->toDateString(),
            'scheduled_time' => '10:00 AM',
            'request_expires_at' => now()->addHour(),
            'address_snapshot' => 'Ranaghat, Nadia, WB',
            'problem_description' => 'Test service',
            'completed_at' => $completedAt ?? ($status === BookingStatus::Completed ? now() : null),
        ]);
    }

    public function test_mandatory_regression_298_plus_398_reconciles_across_dashboard_and_earnings_page(): void
    {
        // Booking A: Gross 298.00, Commission 29.80, Net 268.20 (Cash + Ledger + MistriEarning)
        $bookingA = $this->createBooking($this->partner, BookingStatus::Completed, 298.00);
        $payA = Payment::query()->create([
            'payment_number' => 'PAY-A-1',
            'payment_purpose' => 'booking',
            'booking_id' => $bookingA->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 298.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $bookingA->id,
            'payment_id' => $payA->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 298.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 29.80,
            'net_amount' => 268.20,
            'status' => 'available',
            'calculated_at' => now(),
        ]);
        BookingCommissionLedger::query()->create([
            'booking_id' => $bookingA->id,
            'partner_id' => $this->partner->id,
            'booking_amount' => 298.00,
            'commission_rate' => 10.00,
            'commission_amount' => 29.80,
            'wallet_deducted_amount' => 29.80,
            'outstanding_amount' => 0.00,
            'status' => BookingCommissionLedger::STATUS_DEDUCTED,
            'calculated_at' => now(),
            'settled_at' => now(),
        ]);

        // Booking B: Gross 398.00, Commission 39.80, Net 358.20
        // Reproduces exact production edge case: legacy MistriEarning was reversed before completion,
        // then booking was legitimately completed with an active BookingCommissionLedger!
        $bookingB = $this->createBooking($this->partner, BookingStatus::Completed, 398.00);
        $payB = Payment::query()->create([
            'payment_number' => 'PAY-B-2',
            'payment_purpose' => 'booking',
            'booking_id' => $bookingB->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 398.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $bookingB->id,
            'payment_id' => $payB->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 398.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 39.80,
            'net_amount' => 358.20,
            'status' => 'reversed',
            'calculated_at' => now(),
        ]);
        BookingCommissionLedger::query()->create([
            'booking_id' => $bookingB->id,
            'partner_id' => $this->partner->id,
            'booking_amount' => 398.00,
            'commission_rate' => 10.00,
            'commission_amount' => 39.80,
            'wallet_deducted_amount' => 39.80,
            'outstanding_amount' => 0.00,
            'status' => BookingCommissionLedger::STATUS_DEDUCTED,
            'calculated_at' => now(),
            'settled_at' => now(),
        ]);

        // Noise: incomplete, cancelled, other partner, and standalone reversed earning without active ledger
        $this->createBooking($this->partner, BookingStatus::Confirmed, 500.00);
        $this->createBooking($this->partner, BookingStatus::Cancelled, 400.00);
        $this->createBooking($this->otherPartner, BookingStatus::Completed, 999.00);

        $reversedOnly = $this->createBooking($this->partner, BookingStatus::Completed, 250.00);
        $payRev = Payment::query()->create([
            'payment_number' => 'PAY-REV-3',
            'payment_purpose' => 'booking',
            'booking_id' => $reversedOnly->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Refunded,
            'amount' => 250.00,
            'refunded_amount' => 250.00,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $reversedOnly->id,
            'payment_id' => $payRev->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 250.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 25.00,
            'net_amount' => 225.00,
            'status' => 'reversed',
            'calculated_at' => now(),
        ]);

        $summary = app(FinanceService::class)->getMistriBalanceSummary($this->partner->id);
        $this->assertSame(696.00, $summary['total_gross']);
        $this->assertSame(69.60, $summary['total_commission']);
        $this->assertSame(69.60, $summary['total_commission_deducted']);
        $this->assertSame(626.40, $summary['total_net_earned']);
        $this->assertSame(0.00, $summary['available_balance']); // Cash bookings never withdrawable

        $this->actingAs($this->partner);

        Livewire::test(PartnerDashboard::class)
            ->assertSeeHtml('&#8377;696.00')
            ->assertSeeHtml('&#8377;69.60')
            ->assertSee('626.40');

        Livewire::test(PartnerEarnings::class)
            ->assertViewHas('kpis', function (array $kpis): bool {
                return $kpis['total_service_value'] === 696.00
                    && $kpis['total_commission_generated'] === 69.60
                    && $kpis['total_commission_deducted'] === 69.60
                    && $kpis['net_partner_earnings'] === 626.40;
            })
            ->assertSee('696.00')
            ->assertSee('69.60');
    }

    public function test_mixed_cash_and_online_gateway_payout_and_date_filter_consistency(): void
    {
        PartnerWalletAccount::query()->create([
            'partner_id' => $this->partner->id,
            'balance' => 1130.40,
            'outstanding_balance' => 0.00,
        ]);

        // Cash completed booking (not withdrawable)
        $cashBk = $this->createBooking($this->partner, BookingStatus::Completed, 298.00, '2026-12-10 12:00:00');
        BookingCommissionLedger::query()->create([
            'booking_id' => $cashBk->id,
            'partner_id' => $this->partner->id,
            'booking_amount' => 298.00,
            'commission_rate' => 10.00,
            'commission_amount' => 29.80,
            'wallet_deducted_amount' => 29.80,
            'outstanding_amount' => 0.00,
            'status' => BookingCommissionLedger::STATUS_DEDUCTED,
            'calculated_at' => now(),
            'settled_at' => now(),
        ]);

        // OnlineGateway completed booking (withdrawable)
        $onlineBk = $this->createBooking($this->partner, BookingStatus::Completed, 1000.00, '2026-12-18 12:00:00');
        $onlinePay = Payment::query()->create([
            'payment_number' => 'PAY-ONL-100',
            'payment_purpose' => 'booking',
            'booking_id' => $onlineBk->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 1000.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $onlineBk->id,
            'payment_id' => $onlinePay->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 1000.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 100.00,
            'net_amount' => 900.00,
            'status' => 'available',
            'calculated_at' => now(),
        ]);
        BookingCommissionLedger::query()->create([
            'booking_id' => $onlineBk->id,
            'partner_id' => $this->partner->id,
            'booking_amount' => 1000.00,
            'commission_rate' => 10.00,
            'commission_amount' => 100.00,
            'wallet_deducted_amount' => 100.00,
            'outstanding_amount' => 0.00,
            'status' => BookingCommissionLedger::STATUS_DEDUCTED,
            'calculated_at' => now(),
            'settled_at' => now(),
        ]);

        MistriPayout::query()->create([
            'payout_number' => 'PO-REQ-1',
            'mistri_id' => $this->partner->id,
            'amount' => 250.00,
            'payout_method' => 'bank_transfer',
            'account_identifier' => 'XXXX1234',
            'status' => 'requested',
        ]);
        MistriPayout::query()->create([
            'payout_number' => 'PO-PROC-2',
            'mistri_id' => $this->partner->id,
            'amount' => 150.00,
            'payout_method' => 'bank_transfer',
            'account_identifier' => 'XXXX1234',
            'status' => 'processed',
        ]);

        $finance = app(FinanceService::class);
        $lifetime = $finance->getMistriBalanceSummary($this->partner->id);
        $this->assertSame(1298.00, $lifetime['total_gross']);
        $this->assertSame(129.80, $lifetime['total_commission']);
        $this->assertSame(1168.20, $lifetime['total_net_earned']);
        $this->assertSame(250.00, $lifetime['pending_payouts']);
        $this->assertSame(150.00, $lifetime['paid_out']);
        $this->assertSame(500.00, $lifetime['available_balance']); // 900 - 250 - 150

        // Date-scoped check
        $scoped = $finance->getMistriBalanceSummary($this->partner->id, '2026-12-15', '2026-12-20');
        $this->assertSame(1000.00, $scoped['total_gross']);
        $this->assertSame(100.00, $scoped['total_commission']);
        $this->assertSame(900.00, $scoped['total_net_earned']);
    }
}
