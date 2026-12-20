<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\BookingReview;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Models\Booking;
use App\Models\BookingOtp;
use App\Models\City;
use App\Models\CustomerSubscription;
use App\Models\MistriProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\ReviewManagementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerDashboardMembershipAndRatingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $otherCustomer;
    private User $mistri;
    private Service $service;
    private ServiceArea $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '+919400000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Sumanta', 'phone' => '+919400000002', 'status' => UserStatus::Active]);
        $this->customer->assignRole('customer');

        $this->otherCustomer = User::factory()->create(['name' => 'Other Customer', 'phone' => '+919400000003', 'status' => UserStatus::Active]);
        $this->otherCustomer->assignRole('customer');

        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $this->service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Fan Repair',
            'slug' => 'fan-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ]);

        $this->mistri = User::factory()->create(['name' => 'Jayanta Das', 'phone' => '+919400000004', 'status' => UserStatus::Active]);
        $this->mistri->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-UI1',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    private function makeBooking(User $customer, BookingStatus $status): Booking
    {
        $b = Booking::query()->create([
            'booking_number' => 'BK-UI-'.strtoupper(uniqid()),
            'customer_id' => $customer->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $this->service->id,
            'service_area_id' => $this->area->id,
            'status' => $status,
            'service_name_snapshot' => $this->service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 299,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 299,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00 AM',
            'request_expires_at' => now()->addHour(),
            'address_snapshot' => ['line_1' => 'Ranaghat'],
            'problem_description' => 'Fan check',
        ]);

        if ($status === BookingStatus::Completed) {
            BookingOtp::query()->create([
                'booking_id' => $b->id,
                'customer_id' => $customer->id,
                'mistri_id' => $this->mistri->id,
                'purpose' => BookingOtp::PURPOSE_COMPLETE_JOB,
                'otp_hash' => bcrypt('123456'),
                'expires_at' => now()->addMinutes(15),
                'consumed_at' => now(),
            ]);
        }

        return $b;
    }

    public function test_membership_card_displays_free_active_expired_and_guards_pending_failed_cancelled(): void
    {
        $this->actingAs($this->customer);

        // 1. Free customer state (Banner at top, no duplicate Membership CTA in My Bookings header)
        Livewire::test(CustomerDashboard::class)
            ->assertSee('MISTRI DA CARE')
            ->assertSee('Upgrade Your Everyday Experience')
            ->assertSee('Standard Customer (Free)')
            ->assertSee('Free Plan')
            ->assertSee('Explore Membership Plans')
            ->assertDontSee('Priority Member')
            ->assertSeeHtml(route('customer.subscriptions'));

        $plan = SubscriptionPlan::query()->create([
            'name' => 'Care Premium',
            'slug' => 'care-premium',
            'user_type' => 'customer',
            'billing_interval' => 'custom',
            'price' => 299,
            'duration_days' => 30,
            'benefits' => ['Same-day Priority Dispatch', 'Zero Inspection Fee'],
            'booking_priority' => true,
            'is_active' => true,
        ]);

        // 2. Pending / Failed / Cancelled must NEVER appear as Active
        $pending = CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-UI-PEND',
            'customer_id' => $this->customer->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
            'price_snapshot' => 299,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 30,
            'booking_priority_snapshot' => true,
            'activation_source' => 'online_payment',
        ]);

        Livewire::test(CustomerDashboard::class)
            ->assertSee('Upgrade Your Everyday Experience')
            ->assertSee('Standard Customer (Free)')
            ->assertDontSee('Your Membership is Active!');

        $pending->update(['status' => 'failed']);
        Livewire::test(CustomerDashboard::class)->assertDontSee('Your Membership is Active!');

        $pending->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        Livewire::test(CustomerDashboard::class)->assertDontSee('Your Membership is Active!');

        // 3. Expired paid membership state
        $expired = CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-UI-EXP',
            'customer_id' => $this->customer->id,
            'plan_id' => $plan->id,
            'status' => 'expired',
            'price_snapshot' => 299,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 30,
            'booking_priority_snapshot' => true,
            'activation_source' => 'online_payment',
            'starts_at' => now()->subDays(35),
            'ends_at' => now()->subDays(5),
        ]);

        Livewire::test(CustomerDashboard::class)
            ->assertSee('Membership Expired')
            ->assertSee('Care Premium')
            ->assertSee('Renew Membership')
            ->assertDontSee('Your Membership is Active!');

        // 4. Active paid customer membership state
        CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-UI-ACT',
            'customer_id' => $this->customer->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'price_snapshot' => 299,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 30,
            'booking_priority_snapshot' => true,
            'activation_source' => 'online_payment',
            'starts_at' => now(),
            'ends_at' => now()->addDays(15),
        ]);

        Livewire::test(CustomerDashboard::class)
            ->assertSee('Your Membership is Active!')
            ->assertSee('Care Premium')
            ->assertSee('Active')
            ->assertSee('30 Days')
            ->assertSee('remaining')
            ->assertSee('Same-day Priority Dispatch')
            ->assertSee('Upgrade / Renew Membership');
    }

    public function test_booking_card_inline_star_ratings_across_all_states_and_moderation(): void
    {
        $completedUnrated = $this->makeBooking($this->customer, BookingStatus::Completed);
        $completedRated4 = $this->makeBooking($this->customer, BookingStatus::Completed);
        $completedRated5 = $this->makeBooking($this->customer, BookingStatus::Completed);
        $pendingBooking = $this->makeBooking($this->customer, BookingStatus::Pending);

        // Other customer's booking + review must never leak
        $otherBooking = $this->makeBooking($this->otherCustomer, BookingStatus::Completed);
        Review::query()->create([
            'booking_id' => $otherBooking->id,
            'customer_id' => $this->otherCustomer->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $this->service->id,
            'rating' => 2,
            'comment' => 'Other customer private review text.',
            'status' => 'approved',
        ]);

        Review::query()->create([
            'booking_id' => $completedRated4->id,
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $this->service->id,
            'rating' => 4,
            'comment' => 'Very good four star repair experience.',
            'status' => 'approved',
        ]);

        $this->actingAs($this->customer);

        // Unrated completed shows 5 empty stars + Not rated yet + Rate & Review link;
        // 4-star completed shows 4/5 + Published + comment preview
        Livewire::test(CustomerDashboard::class)
            ->assertSee('Not rated yet')
            ->assertSee('Rate & Review')
            ->assertSeeHtml(route('customer.bookings.show', $completedUnrated->id).'#review-section')
            ->assertSee('4/5')
            ->assertSee('Published')
            ->assertSee('Very good four star repair experience.')
            ->assertDontSee('Other customer private review text.');

        // Non-completed booking only (Confirmed) must NOT show Rate & Review CTA
        $this->customer->customerBookings()->delete();
        $this->makeBooking($this->customer, BookingStatus::Confirmed);
        Livewire::test(CustomerDashboard::class)
            ->assertDontSee('Rate & Review')
            ->assertDontSee('Not rated yet');

        // Submit 5-star review on a new completed booking -> Booking Card updates immediately
        $freshCompleted = $this->makeBooking($this->customer, BookingStatus::Completed);
        Livewire::test(BookingReview::class, ['booking' => $freshCompleted])
            ->set('rating', 5)
            ->set('comment', 'Five star awesome work from the Mistri!')
            ->call('submitReview')
            ->assertHasNoErrors();

        Livewire::test(CustomerDashboard::class)
            ->assertSee('5/5')
            ->assertSee('Published')
            ->assertSee('Five star awesome work from the Mistri!');

        // Admin hides review -> card shows Hidden instead of Published and hides public preview
        $rev = Review::query()->where('booking_id', $freshCompleted->id)->firstOrFail();
        app(ReviewManagementService::class)->moderateReview($rev, $this->admin, 'hide', 'Policy check');

        Livewire::test(CustomerDashboard::class)
            ->assertSee('Hidden')
            ->assertDontSee('Five star awesome work from the Mistri!');
    }

    public function test_mobile_sidebar_displays_mistri_da_care_with_dynamic_status_badges(): void
    {
        $this->actingAs($this->customer);

        // 1. Free Customer -> Mistri Da Care + FREE badge
        $this->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Mistri Da Care')
            ->assertSee('Membership &amp; Benefits', false)
            ->assertSee('FREE');

        $plan = SubscriptionPlan::query()->create([
            'name' => 'Care Monthly',
            'slug' => 'care-monthly-sidebar',
            'user_type' => 'customer',
            'billing_interval' => 'custom',
            'price' => 149,
            'duration_days' => 30,
            'booking_priority' => true,
            'is_active' => true,
        ]);

        // 2. Expired Member -> EXPIRED badge
        CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-SB-EXP',
            'customer_id' => $this->customer->id,
            'plan_id' => $plan->id,
            'status' => 'expired',
            'price_snapshot' => 149,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 30,
            'activation_source' => 'online_payment',
            'starts_at' => now()->subDays(35),
            'ends_at' => now()->subDays(5),
        ]);

        $this->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Mistri Da Care')
            ->assertSee('EXPIRED');

        // 3. Active Paid Member -> ACTIVE badge & active highlighting on /subscriptions
        CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-SB-ACT',
            'customer_id' => $this->customer->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'price_snapshot' => 149,
            'billing_interval_snapshot' => 'custom',
            'duration_days_snapshot' => 30,
            'booking_priority_snapshot' => true,
            'activation_source' => 'online_payment',
            'starts_at' => now(),
            'ends_at' => now()->addDays(20),
        ]);

        $this->get(route('customer.subscriptions'))
            ->assertOk()
            ->assertSee('Mistri Da Care')
            ->assertSee('ACTIVE');
    }
}
