<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\BookingReview;
use App\Livewire\Partner\Reviews as PartnerReviews;
use App\Models\Booking;
use App\Models\BookingOtp;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ReviewManagementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerBookingReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $otherCustomer;
    private User $mistri;
    private MistriProfile $mistriProfile;
    private Service $service;
    private ServiceArea $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '+919600000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer A', 'phone' => '+919600000002', 'status' => UserStatus::Active]);
        $this->customer->assignRole('customer');

        $this->otherCustomer = User::factory()->create(['name' => 'Customer B', 'phone' => '+919600000003', 'status' => UserStatus::Active]);
        $this->otherCustomer->assignRole('customer');

        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $this->service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Ceiling Fan Repair',
            'slug' => 'ceiling-fan-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ]);

        $this->mistri = User::factory()->create(['name' => 'Jayanta Das', 'phone' => '+919600000004', 'status' => UserStatus::Active]);
        $this->mistri->assignRole('mistri');
        $this->mistriProfile = MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-REV1',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    private function createBooking(BookingStatus $status, ?User $customer = null, bool $withConsumedOtp = true): Booking
    {
        $booking = Booking::query()->create([
            'booking_number' => 'BK-REV-'.strtoupper(uniqid()),
            'customer_id' => ($customer ?? $this->customer)->id,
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
            'scheduled_time' => '11:00 AM',
            'request_expires_at' => now()->addHour(),
            'address_snapshot' => ['line_1' => 'Ranaghat'],
            'problem_description' => 'Fan not spinning',
        ]);

        if ($status === BookingStatus::Completed) {
            BookingOtp::query()->create([
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'mistri_id' => $booking->mistri_id,
                'purpose' => BookingOtp::PURPOSE_COMPLETE_JOB,
                'otp_hash' => bcrypt('123456'),
                'expires_at' => now()->addMinutes(15),
                'consumed_at' => $withConsumedOtp ? now() : null,
            ]);
        }

        return $booking;
    }

    public function test_incomplete_bookings_cannot_be_reviewed_and_do_not_render_form(): void
    {
        $this->actingAs($this->customer);

        foreach ([BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::InProgress] as $status) {
            $booking = $this->createBooking($status);

            $this->get(route('customer.bookings.show', $booking))
                ->assertOk()
                ->assertDontSee('How was your service experience?');

            Livewire::test(BookingReview::class, ['booking' => $booking])
                ->set('rating', 5)
                ->set('comment', 'Great work done on time and very clean!')
                ->call('submitReview')
                ->assertSet('errorMessage', 'Reviews can only be submitted for completed bookings.');
        }

        // Completed booking with UNCONSUMED completion OTP must also be blocked
        $unverifiedCompleted = $this->createBooking(BookingStatus::Completed, withConsumedOtp: false);
        Livewire::test(BookingReview::class, ['booking' => $unverifiedCompleted])
            ->set('rating', 5)
            ->set('comment', 'Great work done on time and very clean!')
            ->call('submitReview')
            ->assertSee('Customer Completion OTP verification must be completed before submitting a review.');
    }

    public function test_customer_cannot_review_another_customers_booking(): void
    {
        $booking = $this->createBooking(BookingStatus::Completed, $this->customer);

        $this->actingAs($this->otherCustomer)
            ->get(route('customer.bookings.show', $booking))
            ->assertForbidden();

        $this->expectException(ValidationException::class);
        app(ReviewManagementService::class)->submitCustomerReview($booking, $this->otherCustomer, [
            'rating' => 5,
            'comment' => 'Trying to review someone else booking.',
            'require_comment' => true,
        ]);
    }

    public function test_validation_submission_duplicate_protection_and_moderation_lifecycle(): void
    {
        $booking = $this->createBooking(BookingStatus::Completed, $this->customer);

        $this->actingAs($this->customer);

        $this->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('How was your service experience?')
            ->assertSee($this->mistri->name)
            ->assertSee($booking->booking_number);

        // Validation: invalid rating and short comment (< 10 chars)
        Livewire::test(BookingReview::class, ['booking' => $booking])
            ->set('rating', 0)
            ->set('comment', 'Too short')
            ->call('submitReview')
            ->assertHasErrors(['rating', 'comment']);

        // Valid submission with whitespace trimming -> immediately published (approved)
        Livewire::test(BookingReview::class, ['booking' => $booking])
            ->set('rating', 5)
            ->set('comment', '   Very polite technician and fixed the ceiling fan quickly!   ')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSee('Thank you for your feedback.')
            ->assertSee('Published')
            ->assertDontSee('Pending Approval')
            ->assertDontSee('Submit Review');

        $review = Review::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('approved', $review->status);
        $this->assertNotNull($review->moderated_at);
        $this->assertSame(5, $review->rating);
        $this->assertSame('Very polite technician and fixed the ceiling fan quickly!', $review->comment);

        // Duplicate submission protection
        try {
            app(ReviewManagementService::class)->submitCustomerReview($booking, $this->customer, [
                'rating' => 4,
                'comment' => 'Duplicate submission attempt here.',
                'require_comment' => true,
            ]);
            $this->fail('Expected ValidationException for duplicate review.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('booking_id', $e->errors());
        }
        $this->assertSame(1, Review::query()->where('booking_id', $booking->id)->count());

        // Customer & Mistri notifications created (no duplicate)
        $this->assertSame(1, $this->customer->notifications()->where('data->title', 'Review Published')->count());
        $this->assertSame(1, $this->mistri->notifications()->where('data->title', 'New Customer Review')->count());

        // Immediately visible on Partner Portal and counted in avg_rating & total_reviews without Admin approval
        $this->actingAs($this->mistri);
        $this->assertSame(5.0, (float) $this->mistriProfile->fresh()->avg_rating);
        $this->assertSame(1, (int) $this->mistriProfile->fresh()->total_reviews);

        Livewire::test(PartnerReviews::class)
            ->assertSee('Very polite technician and fixed the ceiling fan quickly!')
            ->assertSee($booking->booking_number)
            ->assertSee('5 / 5');

        // Second completed booking submitted -> auto-published -> avg_rating becomes (5+3)/2 = 4.00, total=2
        $reviewService = app(ReviewManagementService::class);
        $booking2 = $this->createBooking(BookingStatus::Completed, $this->customer);
        $review2 = $reviewService->submitCustomerReview($booking2, $this->customer, [
            'rating' => 3,
            'comment' => 'Average work, could be faster next time.',
            'require_comment' => true,
        ]);

        $this->assertSame(4.0, (float) $this->mistriProfile->fresh()->avg_rating);
        $this->assertSame(2, (int) $this->mistriProfile->fresh()->total_reviews);

        // Admin hides review2 -> excluded from public average -> avg returns to 5.0, total=1
        $reviewService->moderateReview($review2, $this->admin, 'hide', 'Inappropriate content');
        $this->assertSame('rejected', $review2->fresh()->status);
        $this->assertSame(5.0, (float) $this->mistriProfile->fresh()->avg_rating);
        $this->assertSame(1, (int) $this->mistriProfile->fresh()->total_reviews);
        Livewire::test(PartnerReviews::class)
            ->assertDontSee('Average work, could be faster next time.');

        // Admin unhides review2 -> restored to approved -> avg returns to 4.0, total=2
        $reviewService->moderateReview($review2->fresh(), $this->admin, 'unhide');
        $this->assertSame('approved', $review2->fresh()->status);
        $this->assertSame(4.0, (float) $this->mistriProfile->fresh()->avg_rating);
        $this->assertSame(2, (int) $this->mistriProfile->fresh()->total_reviews);
        Livewire::test(PartnerReviews::class)
            ->assertSee('Average work, could be faster next time.');
    }
}
