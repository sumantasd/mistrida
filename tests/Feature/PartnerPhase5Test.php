<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\Payouts as AdminPayouts;
use App\Livewire\Partner\Earnings;
use App\Livewire\Partner\Payouts as PartnerPayouts;
use App\Models\Booking;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\MistriBankAccount;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Finance\FinanceService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerPhase5Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function makePartner(
        string $name,
        string $phone,
        PartnerApplicationStatus $appStatus = PartnerApplicationStatus::Approved,
        MistriVerificationStatus $verStatus = MistriVerificationStatus::Verified,
        bool $withVerifiedBank = true
    ): array {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-P5-'.$user->id,
            'gender' => 'male',
            'verification_status' => $verStatus,
            'application_status' => $appStatus,
            'is_available' => true,
        ]);

        $bank = MistriBankAccount::create([
            'mistri_profile_id' => $profile->id,
            'account_holder_name' => $name,
            'bank_name' => 'State Bank of India',
            'account_number_encrypted' => '123456789012',
            'account_number_masked' => '********9012',
            'ifsc_code' => 'SBIN0001234',
            'account_type' => 'savings',
            'is_verified' => $withVerifiedBank,
        ]);

        return [$user, $profile, $bank];
    }

    private function makeCompletedBookingWithPayment(User $customer, User $mistri, float $amount = 1000.0): array
    {
        $cat = ServiceCategory::firstOrCreate(
            ['slug' => 'ac-p5'],
            ['name' => 'AC Service', 'is_active' => true, 'sort_order' => 1]
        );
        $sub = ServiceCategory::firstOrCreate(
            ['slug' => 'ac-repair-p5'],
            ['parent_id' => $cat->id, 'name' => 'AC Repair', 'is_active' => true, 'sort_order' => 1]
        );
        $service = Service::firstOrCreate(
            ['slug' => 'ac-gas-p5'],
            ['category_id' => $cat->id, 'subcategory_id' => $sub->id, 'name' => 'AC Gas Refill', 'pricing_type' => 'fixed', 'base_price' => $amount, 'is_active' => true]
        );
        $city = City::firstOrCreate(
            ['slug' => 'kolkata-p5'],
            ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]
        );
        $area = ServiceArea::firstOrCreate(
            ['pincode' => '700091', 'city_id' => $city->id],
            ['name' => 'Salt Lake', 'is_active' => true]
        );

        $rule = CommissionRule::firstOrCreate(
            ['category_id' => $cat->id, 'is_active' => true],
            [
                'commission_type' => 'percentage',
                'commission_value' => 15,
                'effective_from' => now()->subDay(),
                'created_by' => $mistri->id,
            ]
        );

        $booking = Booking::create([
            'booking_number' => 'BK-P5-'.uniqid(),
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'service_area_id' => $area->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'address_snapshot' => ['address_line' => 'Salt Lake'],
            'problem_description' => 'Low cooling',
            'service_name_snapshot' => 'AC Gas Refill',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => $amount,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => $amount,
            'request_expires_at' => now()->addHour(),
            'completed_at' => now(),
        ]);

        $payment = Payment::create([
            'payment_number' => 'PAY-P5-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Pending,
            'amount' => $amount,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        return [$booking, $payment, $rule];
    }

    public function test_commission_calculation_duplicate_prevention_and_historical_preservation(): void
    {
        [$partner] = $this->makePartner('Ramesh P5', '+919876500501');
        $customer = User::factory()->create(['name' => 'Amit', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$booking, $payment, $rule] = $this->makeCompletedBookingWithPayment($customer, $partner, 1000.0);

        // Before payment confirmation, no earning exists
        $this->assertEquals(0, MistriEarning::where('booking_id', $booking->id)->count());

        $finance = app(FinanceService::class);
        $finance->confirmCashOnService($payment, $partner, null, 'Collected cash');

        // Direct Cash on Service collection does NOT create legacy payout MistriEarning
        $this->assertEquals(0, MistriEarning::where('booking_id', $booking->id)->count());

        // Commission is settled via PartnerWalletService::settleBookingCommission
        $ledger = app(\App\Services\Finance\PartnerWalletService::class)->settleBookingCommission($booking, $partner);
        $this->assertEquals(1000.0, (float) $ledger->booking_amount);
        $this->assertEquals(150.0, (float) $ledger->commission_amount);

        // Duplicate payment confirmation must be rejected
        try {
            $finance->confirmCashOnService($payment->fresh(), $partner, null, 'Duplicate');
            $this->fail('Expected ValidationException for duplicate payment confirmation.');
        } catch (ValidationException $e) {
            $this->assertTrue(true);
        }

        // Changing CommissionRule later must NOT alter existing historical ledger
        $rule->update(['commission_value' => 25]);
        $this->assertEquals(150.0, (float) $ledger->fresh()->commission_amount);
        $this->assertEquals(15.0, (float) $ledger->fresh()->commission_rate);
    }

    public function test_partner_earnings_dashboard_filters_and_data_isolation(): void
    {
        [$partnerA] = $this->makePartner('Partner A', '+919876500502');
        [$partnerB] = $this->makePartner('Partner B', '+919876500503');
        $customer = User::factory()->create(['name' => 'Suman', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$bkA, $payA] = $this->makeCompletedBookingWithPayment($customer, $partnerA, 1000.0);
        [$bkB, $payB] = $this->makeCompletedBookingWithPayment($customer, $partnerB, 2000.0);

        $finance = app(FinanceService::class);
        $finance->confirmCashOnService($payA, $partnerA);
        $finance->confirmCashOnService($payB, $partnerB);

        $this->actingAs($partnerA);
        Livewire::test(Earnings::class)
            ->assertSee($bkA->booking_number)
            ->assertDontSee($bkB->booking_number)
            ->assertSee('1,000.00')
            ->assertSee('Wallet Balance')
            ->assertSee('Outstanding Commission')
            ->assertDontSee('Request Payout')
            ->call('setPeriod', 'last_month')
            ->assertDontSee($bkA->booking_number);
    }

    public function test_payout_request_bank_verification_masking_and_concurrent_balance_guard(): void
    {
        [$partner, $profile, $bank] = $this->makePartner('Bank Partner', '+919876500504', withVerifiedBank: false);
        $customer = User::factory()->create(['name' => 'Neha', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$booking, $payment, $rule] = $this->makeCompletedBookingWithPayment($customer, $partner, 1000.0);
        app(FinanceService::class)->confirmCashOnService($payment, $partner);

        // Raw encrypted account number must not leak in array/JSON serialization
        $this->assertArrayNotHasKey('account_number_encrypted', $bank->toArray());

        $this->actingAs($partner);

        // Direct CashOnService collection cannot be withdrawn via payout
        Livewire::test(PartnerPayouts::class)
            ->set('payoutMethod', 'bank_transfer')
            ->set('amount', '500')
            ->call('requestPayout')
            ->assertSee('Payout requests are disabled for direct Cash/UPI customer collections.')
            ->assertDontSee('123456789012');

        // Legacy OnlineGateway completed earning still supports bank verification, masking, and concurrent balance guard
        $onlinePayment = Payment::create([
            'payment_number' => 'PAY-ONL-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 1000.0,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'paid_at' => now(),
        ]);

        MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $onlinePayment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 1000.0,
            'commission_type_snapshot' => $rule->commission_type,
            'commission_rate_snapshot' => $rule->commission_value,
            'commission_amount' => 150.0,
            'net_amount' => 850.0,
            'status' => 'available',
            'calculated_at' => now(),
        ]);

        // Unverified bank account blocked for bank_transfer
        Livewire::test(PartnerPayouts::class)
            ->set('payoutMethod', 'bank_transfer')
            ->set('amount', '500')
            ->call('requestPayout')
            ->assertSee('A verified bank account is required for bank transfer payouts.')
            ->assertDontSee('123456789012');

        // Verify bank and submit valid payout
        $bank->update(['is_verified' => true]);

        Livewire::test(PartnerPayouts::class)
            ->set('payoutMethod', 'bank_transfer')
            ->set('amount', '600')
            ->call('requestPayout')
            ->assertSee('Payout request submitted for admin review.')
            ->assertSee('********9012')
            ->assertDontSee('123456789012');

        // Second request exceeding remaining 250.00 available balance is blocked
        Livewire::test(PartnerPayouts::class)
            ->set('payoutMethod', 'bank_transfer')
            ->set('amount', '300')
            ->call('requestPayout')
            ->assertSee('exceeds available balance');
    }

    public function test_admin_payout_authorization_reject_release_and_processed_lifecycle(): void
    {
        [$partner] = $this->makePartner('Paid Partner', '+919876500505');
        $customer = User::factory()->create(['name' => 'Rohan', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$booking, , $rule] = $this->makeCompletedBookingWithPayment($customer, $partner, 1000.0);
        $onlinePayment = Payment::create([
            'payment_number' => 'PAY-ONL-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 1000.0,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'paid_at' => now(),
        ]);
        MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $onlinePayment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 1000.0,
            'commission_type_snapshot' => $rule->commission_type,
            'commission_rate_snapshot' => $rule->commission_value,
            'commission_amount' => 150.0,
            'net_amount' => 850.0,
            'status' => 'available',
            'calculated_at' => now(),
        ]);

        $finance = app(FinanceService::class);
        $payout1 = $finance->requestPayout($partner, 400, 'bank_transfer', '********9012', $partner);

        // Partner (no payouts.manage) cannot call admin payout actions
        $this->actingAs($partner);
        Livewire::test(AdminPayouts::class)
            ->call('approve', $payout1->id)
            ->assertForbidden();

        // Admin rejects payout1 -> reserved funds released back to 850.00
        $admin = User::factory()->create(['name' => 'Finance Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $this->actingAs($admin);
        Livewire::test(AdminPayouts::class)
            ->set("reasons.{$payout1->id}", 'Retry with updated reference')
            ->call('reject', $payout1->id)
            ->assertSee('rejected');

        $this->assertEquals(850.0, $finance->getMistriBalanceSummary($partner->id)['available_balance']);

        // Partner requests payout2 -> Admin approves & processes with UTR reference
        $payout2 = $finance->requestPayout($partner, 500, 'bank_transfer', '********9012', $partner);

        Livewire::test(AdminPayouts::class)
            ->call('approve', $payout2->id)
            ->set("references.{$payout2->id}", 'UTR-99887766')
            ->call('process', $payout2->id)
            ->assertSee('marked as processed');

        $payout2->refresh();
        $this->assertEquals('processed', $payout2->status);
        $this->assertEquals('UTR-99887766', $payout2->manual_reference);
        $this->assertNotNull($payout2->processed_at);

        $summary = $finance->getMistriBalanceSummary($partner->id);
        $this->assertEquals(500.0, $summary['paid_out']);
        $this->assertEquals(350.0, $summary['available_balance']);
    }
}
