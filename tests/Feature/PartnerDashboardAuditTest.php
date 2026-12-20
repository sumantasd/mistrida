<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Bookings as PartnerBookings;
use App\Livewire\Partner\Dashboard as PartnerDashboard;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriAvailability;
use App\Models\MistriBankAccount;
use App\Models\MistriDocument;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\PartnerChangeRequest;
use App\Models\PartnerSubscription;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\PartnerApplicationNotification;
use App\Services\Admin\PartnerChangeRequestService;
use App\Services\Finance\FinanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PartnerDashboardAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;
    private User $otherPartner;
    private MistriProfile $profile;
    private Service $service;
    private ServiceCategory $category;
    private ServiceArea $area;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');
        Permission::findOrCreate('mistris.verify', 'web');
        Permission::findOrCreate('mistris.manage', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '9800000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');
        $this->admin->givePermissionTo(['mistris.verify', 'mistris.manage']);

        $this->customer = User::factory()->create(['name' => 'Customer One', 'phone' => '9800000002']);
        $this->customer->assignRole('customer');

        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $this->category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $this->service = Service::query()->create([
            'category_id' => $this->category->id,
            'name' => 'Switches & Sockets Service',
            'slug' => 'switches-sockets',
            'base_price' => 298,
            'is_active' => true,
        ]);

        $this->partner = User::factory()->create(['name' => 'Jayanta Das', 'phone' => '9800000003', 'status' => UserStatus::Active]);
        $this->partner->assignRole('mistri');
        $this->profile = MistriProfile::query()->create([
            'user_id' => $this->partner->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-JAY1',
            'gender' => 'male',
            'experience_years' => 5,
            'headline' => 'Master Electrician',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->otherPartner = User::factory()->create(['name' => 'Other Partner', 'phone' => '9800000004', 'status' => UserStatus::Active]);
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

    private function makeBooking(User $mistri, BookingStatus $status, string $scheduledDate, float $amount = 298.00): Booking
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
            'scheduled_date' => $scheduledDate,
            'scheduled_time' => '10:00 AM',
            'request_expires_at' => now()->addHour(),
            'address_snapshot' => 'Ranaghat, Nadia, WB',
            'problem_description' => 'Test switch repair',
            'customer_name' => $this->customer->name,
            'customer_phone' => $this->customer->phone,
            'service_address' => 'Ranaghat',
        ]);
    }

    public function test_dashboard_statistics_timezone_isolation_and_recent_activity_filters(): void
    {
        $todayIst = CarbonImmutable::today('Asia/Kolkata')->toDateString();
        $tomorrowIst = CarbonImmutable::today('Asia/Kolkata')->addDay()->toDateString();
        $yesterdayIst = CarbonImmutable::today('Asia/Kolkata')->subDay()->toDateString();

        // Today + Active (counts in Today's Bookings AND Upcoming)
        $bAcceptedToday = $this->makeBooking($this->partner, BookingStatus::Accepted, $todayIst);
        // Today + Pending (counts in Today's Bookings AND New Requests, NOT Upcoming)
        $bPendingToday = $this->makeBooking($this->partner, BookingStatus::Pending, $todayIst);
        // Tomorrow + Confirmed (counts in Upcoming, NOT Today)
        $bConfirmedTomorrow = $this->makeBooking($this->partner, BookingStatus::Confirmed, $tomorrowIst);
        // Today + OnTheWay (counts in Today AND Upcoming)
        $bOnTheWayToday = $this->makeBooking($this->partner, BookingStatus::OnTheWay, $todayIst);
        // Today + InProgress (counts in Today AND InProgress tab, NOT Upcoming)
        $bInProgressToday = $this->makeBooking($this->partner, BookingStatus::InProgress, $todayIst);
        // Today + AwaitingCustomerVerification (counts in Today AND InProgress tab, NOT Completed)
        $bAwaitingOtp = $this->makeBooking($this->partner, BookingStatus::AwaitingCustomerVerification, $todayIst);
        // Yesterday + Completed (counts in Completed Jobs, NOT Today)
        $bCompletedYesterday = $this->makeBooking($this->partner, BookingStatus::Completed, $yesterdayIst);
        // Today + Cancelled & Rejected & Expired (counts in Cancelled/Rejected, NOT Today)
        $bCancelled = $this->makeBooking($this->partner, BookingStatus::Cancelled, $todayIst);
        $bRejected = $this->makeBooking($this->partner, BookingStatus::Rejected, $todayIst);
        $bExpired = $this->makeBooking($this->partner, BookingStatus::Expired, $todayIst);

        // Other partner's bookings must never leak into authenticated partner's counts
        $otherBooking = $this->makeBooking($this->otherPartner, BookingStatus::Completed, $todayIst, 999.00);

        $this->actingAs($this->partner);

        Livewire::test(PartnerDashboard::class)
            ->assertViewHas('todayCount', 5) // Accepted, Pending, OnTheWay, InProgress, AwaitingOtp
            ->assertViewHas('upcomingCount', 3) // Accepted, Confirmed, OnTheWay
            ->assertViewHas('pendingCount', 1) // Pending
            ->assertViewHas('completedCount', 1) // Completed only
            ->assertViewHas('rejectedCancelledCount', 3) // Cancelled + Rejected + Expired
            ->assertDontSee($otherBooking->booking_number)
            ->call('setBookingTab', 'upcoming')
            ->assertSee($bAcceptedToday->booking_number)
            ->assertSee($bConfirmedTomorrow->booking_number)
            ->assertSee($bOnTheWayToday->booking_number)
            ->assertDontSee($bPendingToday->booking_number)
            ->assertDontSee($bInProgressToday->booking_number)
            ->call('setBookingTab', 'in_progress')
            ->assertSee($bInProgressToday->booking_number)
            ->assertSee($bAwaitingOtp->booking_number)
            ->assertDontSee($bCompletedYesterday->booking_number)
            ->call('setBookingTab', 'completed')
            ->assertSee($bCompletedYesterday->booking_number)
            ->assertDontSee($bAwaitingOtp->booking_number)
            ->call('setBookingTab', 'cancelled')
            ->assertSee($bCancelled->booking_number)
            ->assertSee($bRejected->booking_number)
            ->assertSee($bExpired->booking_number);

        // View Details deep-link isolation: partner can open own booking, not other partner's
        $this->get(route('partner.bookings', ['booking' => $bCompletedYesterday->id]))->assertOk();
        Livewire::withQueryParams(['booking' => $otherBooking->id])
            ->test(PartnerBookings::class)
            ->assertSet('selectedBookingId', null);
    }

    public function test_earnings_precision_and_cash_vs_online_payout_rules(): void
    {
        $todayIst = CarbonImmutable::today('Asia/Kolkata')->toDateString();

        // 1. Completed Cash/UPI booking: ₹298.00 gross, ₹29.80 commission, ₹268.20 net
        $cashBooking = $this->makeBooking($this->partner, BookingStatus::Completed, $todayIst, 298.00);
        $cashPayment = Payment::query()->create([
            'payment_number' => 'PAY-CASH-1',
            'payment_purpose' => 'booking',
            'booking_id' => $cashBooking->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 298.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $cashBooking->id,
            'payment_id' => $cashPayment->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 298.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 29.80,
            'net_amount' => 268.20,
            'status' => 'settled',
            'calculated_at' => now(),
        ]);

        // 2. Incomplete booking earning must be ignored by getMistriBalanceSummary
        $incompleteBooking = $this->makeBooking($this->partner, BookingStatus::Confirmed, $todayIst, 500.00);
        $incompletePay = Payment::query()->create([
            'payment_number' => 'PAY-INC-2',
            'payment_purpose' => 'booking',
            'booking_id' => $incompleteBooking->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 500.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $incompleteBooking->id,
            'payment_id' => $incompletePay->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 500.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 50.00,
            'net_amount' => 450.00,
            'status' => 'settled',
            'calculated_at' => now(),
        ]);

        // 3. Verify ₹268.20 displays consistently on both Total Earnings card and Earnings Overview, and Cash/UPI available_balance = 0.00
        $balance = app(FinanceService::class)->getMistriBalanceSummary($this->partner->id);
        $this->assertSame(298.00, $balance['total_gross']);
        $this->assertSame(29.80, $balance['total_commission']);
        $this->assertSame(268.20, $balance['total_net_earned']);
        $this->assertSame(0.00, $balance['available_balance']);

        $this->actingAs($this->partner);
        Livewire::test(PartnerDashboard::class)
            ->assertSee('₹268.20')
            ->assertDontSee('₹500.00');

        // 4. Online-gateway completed earning + payouts (requested vs processed)
        $onlineBooking = $this->makeBooking($this->partner, BookingStatus::Completed, $todayIst, 1000.00);
        $onlinePay = Payment::query()->create([
            'payment_number' => 'PAY-ONL-3',
            'payment_purpose' => 'booking',
            'booking_id' => $onlineBooking->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 1000.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);
        MistriEarning::query()->create([
            'booking_id' => $onlineBooking->id,
            'payment_id' => $onlinePay->id,
            'mistri_id' => $this->partner->id,
            'gross_amount' => 1000.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10.00,
            'commission_amount' => 100.00,
            'net_amount' => 900.00,
            'status' => 'settled',
            'calculated_at' => now(),
        ]);
        MistriPayout::query()->create([
            'payout_number' => 'PO-1',
            'mistri_id' => $this->partner->id,
            'amount' => 200.00,
            'payout_method' => 'bank_transfer',
            'account_identifier' => 'XXXX1234',
            'status' => 'requested',
        ]);
        MistriPayout::query()->create([
            'payout_number' => 'PO-2',
            'mistri_id' => $this->partner->id,
            'amount' => 300.00,
            'payout_method' => 'bank_transfer',
            'account_identifier' => 'XXXX1234',
            'status' => 'processed',
        ]);

        $updatedBalance = app(FinanceService::class)->getMistriBalanceSummary($this->partner->id);
        $this->assertSame(1298.00, $updatedBalance['total_gross']);
        $this->assertSame(129.80, $updatedBalance['total_commission']);
        $this->assertSame(1168.20, $updatedBalance['total_net_earned']);
        $this->assertSame(200.00, $updatedBalance['pending_payouts']);
        $this->assertSame(300.00, $updatedBalance['paid_out']);
        $this->assertSame(400.00, $updatedBalance['available_balance']); // 900 - 200 - 300
    }

    public function test_notifications_include_item_name_and_prevent_duplicates(): void
    {
        $skill = Skill::query()->create([
            'service_category_id' => $this->category->id,
            'name' => 'Ceiling Fan Repair',
            'slug' => 'ceiling-fan-repair',
            'is_active' => true,
        ]);

        $req = PartnerChangeRequest::query()->create([
            'mistri_profile_id' => $this->profile->id,
            'request_type' => 'skill',
            'target_id' => $skill->id,
            'requested_payload' => ['skill_name' => $skill->name, 'proficiency_level' => 'expert'],
            'status' => 'pending',
        ]);

        $service = app(PartnerChangeRequestService::class);
        $service->approveRequest($this->admin, $req->id);

        $notes = $this->partner->notifications()->get();
        $this->assertCount(1, $notes);
        $this->assertStringContainsString('Ceiling Fan Repair', $notes->first()->data['message']);
    }

    public function test_profile_completion_and_availability_toggle(): void
    {
        $this->actingAs($this->partner);

        // Incomplete profile must not be 100%
        Livewire::test(PartnerDashboard::class)
            ->assertViewHas('profileCompletion', fn (int $pct) => $pct < 100)
            ->call('toggleAvailability')
            ->assertSet('flashMessage', 'Your availability is paused.');

        $this->assertFalse((bool) $this->profile->fresh()->is_available);

        // Complete all 8 sections -> 100%
        $this->profile->categories()->attach($this->category->id, ['is_active' => true]);
        $this->profile->serviceAreas()->attach($this->area->id);
        MistriServicePrice::query()->create([
            'mistri_profile_id' => $this->profile->id,
            'service_id' => $this->service->id,
            'price' => 298,
            'is_active' => true,
            'status' => MistriServicePrice::STATUS_APPROVED,
        ]);
        MistriAvailability::query()->create([
            'mistri_profile_id' => $this->profile->id,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);
        MistriDocument::query()->create([
            'mistri_profile_id' => $this->profile->id,
            'document_type' => 'aadhaar',
            'original_name' => 'aadhaar.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'file_path' => 'kyc/test.jpg',
        ]);
        MistriBankAccount::query()->create([
            'mistri_profile_id' => $this->profile->id,
            'account_holder_name' => 'Jayanta Das',
            'bank_name' => 'SBI',
            'account_number_encrypted' => encrypt('1234567890'),
            'account_number_masked' => 'XXXXXX7890',
            'ifsc_code' => 'SBIN0000123',
        ]);

        Livewire::test(PartnerDashboard::class)
            ->assertViewHas('profileCompletion', 100);
    }

    public function test_mistri_da_pro_subscription_card_free_active_expired_and_pending_states(): void
    {
        $this->actingAs($this->partner);

        // 1. Free Partner state
        Livewire::test(PartnerDashboard::class)
            ->assertSee('MISTRI DA PRO')
            ->assertSee('Free Plan')
            ->assertSee('Grow Your Business with Mistri Da Pro')
            ->assertSee('Standard Partner (Free)')
            ->assertSee('Explore Pro Plans')
            ->assertSeeHtml(route('partner.subscription'));

        $proPlan = SubscriptionPlan::query()->create([
            'name' => 'Pro Premium',
            'slug' => 'pro-premium',
            'user_type' => 'partner',
            'billing_interval' => 'custom',
            'price' => 599,
            'duration_days' => 60,
            'featured_badge' => true,
            'premium_badge' => true,
            'search_priority' => true,
            'profile_visibility_boost' => true,
            'is_active' => true,
        ]);

        // 2. Pending / Failed / Cancelled must NEVER show as ACTIVE MEMBER
        $pending = PartnerSubscription::query()->create([
            'subscription_number' => 'PSUB-PEND-1',
            'partner_id' => $this->partner->id,
            'plan_id' => $proPlan->id,
            'status' => 'pending',
            'price_snapshot' => 599,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 60,
            'featured_badge_snapshot' => true,
            'premium_badge_snapshot' => true,
            'activation_source' => 'online_payment',
        ]);

        Livewire::test(PartnerDashboard::class)
            ->assertSee('Grow Your Business with Mistri Da Pro')
            ->assertDontSee('ACTIVE MEMBER');

        $pending->update(['status' => 'failed']);
        Livewire::test(PartnerDashboard::class)->assertDontSee('ACTIVE MEMBER');

        $pending->update(['status' => 'cancelled']);
        Livewire::test(PartnerDashboard::class)->assertDontSee('ACTIVE MEMBER');

        // 3. Expired Pro subscription state
        PartnerSubscription::query()->create([
            'subscription_number' => 'PSUB-EXP-1',
            'partner_id' => $this->partner->id,
            'plan_id' => $proPlan->id,
            'status' => 'expired',
            'price_snapshot' => 599,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 60,
            'activation_source' => 'online_payment',
            'starts_at' => now()->subDays(65),
            'ends_at' => now()->subDays(5),
        ]);

        Livewire::test(PartnerDashboard::class)
            ->assertSee('Pro Membership Expired')
            ->assertSee('Pro Premium')
            ->assertSee('Renew Pro Plan')
            ->assertDontSee('ACTIVE MEMBER');

        // 4. Active Pro subscription state
        PartnerSubscription::query()->create([
            'subscription_number' => 'PSUB-ACT-1',
            'partner_id' => $this->partner->id,
            'plan_id' => $proPlan->id,
            'status' => 'active',
            'price_snapshot' => 599,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 60,
            'featured_badge_snapshot' => true,
            'premium_badge_snapshot' => true,
            'profile_visibility_boost_snapshot' => true,
            'search_priority_snapshot' => true,
            'activation_source' => 'online_payment',
            'starts_at' => now()->subDays(15),
            'ends_at' => now()->addDays(45),
        ]);

        Livewire::test(PartnerDashboard::class)
            ->assertSee('MISTRI DA PRO')
            ->assertSee('ACTIVE MEMBER')
            ->assertSee('Pro Premium')
            ->assertSee('Remaining: 45 Days')
            ->assertSee('Manage / Renew Plan');
    }
}
