<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Livewire\Partner\Bookings as PartnerBookings;
use App\Models\Booking;
use App\Models\BookingOtp;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\CustomerProfile;
use App\Models\MistriAvailability;
use App\Models\MistriEarning;
use App\Models\MistriProfile;
use App\Models\NotificationDeliveryLog;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\BookingOtpService;
use App\Services\Booking\BookingService;
use App\Services\Customer\CustomerAddressService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerBookingJourneyTest extends TestCase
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

    public function test_partner_upcoming_details_external_directions_and_full_booking_journey(): void
    {
        [$area, $service, $customer, $mistri, $otherMistri, $address] = $this->seedJourneyFixture();

        // Set clock to 10:00 IST; booking scheduled at 15:00 IST (> 2h away)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Kolkata'));

        $bookingService = app(BookingService::class);
        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'customer_address_id' => $address->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '15:00',
            'problem_description' => 'Main MCB tripping',
        ]);

        // Accept booking -> appears in Upcoming tab
        $bookingService->acceptBooking($mistri, $booking->id);

        $this->actingAs($mistri);

        $lw = Livewire::test(PartnerBookings::class)
            ->call('setTab', 'upcoming')
            ->assertSee($booking->booking_number)
            ->call('viewDetails', $booking->id)
            ->assertSee('24 Netaji Subhas Road')
            ->assertSee('Station Road')
            ->assertSee('Ranaghat Town')
            ->assertSee('23.1765000, 88.567000')
            ->assertSee('https://www.google.com/maps/dir/?api=1&destination='.rawurlencode('23.1765000,88.5670000').'&travelmode=driving');

        // Premature Start Journey (> 2h before 15:00) is rejected
        try {
            $bookingService->startJourney($mistri, $booking->id);
            $this->fail('Expected ValidationException for premature Start Journey.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Other Partner cannot view or update this booking
        $this->actingAs($otherMistri);
        Livewire::test(PartnerBookings::class)
            ->call('viewDetails', $booking->id)
            ->assertNotFound();

        try {
            $bookingService->startJourney($otherMistri, $booking->id);
            $this->fail('Expected AuthorizationException when another Partner starts journey.');
        } catch (AuthorizationException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Cannot jump to Arrived, Start Job, or Complete prematurely
        try {
            $bookingService->markArrived($mistri, $booking->id);
            $this->fail('Expected ValidationException before Start Journey.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        try {
            $bookingService->startJob($mistri, $booking->id);
            $this->fail('Expected ValidationException before Arrived.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Move clock to 13:30 IST (within 2h of 15:00) -> Start Journey succeeds
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 13:30:00', 'Asia/Kolkata'));
        $this->actingAs($mistri);

        Livewire::test(PartnerBookings::class)
            ->call('viewDetails', $booking->id)
            ->call('startJourney', $booking->id)
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::OnTheWay, $booking->status);
        $this->assertNotNull($booking->journey_started_at);

        // Duplicate Start Journey rejected
        try {
            $bookingService->startJourney($mistri, $booking->id);
            $this->fail('Expected ValidationException on duplicate Start Journey.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Customer sees "Mistri is on the way"
        $this->actingAs($customer)
            ->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Mistri is on the way');

        // Partner marks Arrived
        $this->actingAs($mistri);
        Livewire::test(PartnerBookings::class)
            ->call('markArrived', $booking->id)
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::Arrived, $booking->status);
        $this->assertNotNull($booking->arrived_at);

        // Duplicate Arrived rejected
        try {
            $bookingService->markArrived($mistri, $booking->id);
            $this->fail('Expected ValidationException on duplicate Arrived.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Customer sees "Mistri has arrived" and Start Job Verification Code
        $otpService = app(BookingOtpService::class);
        $startOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_START_JOB);
        $this->assertNotNull($startOtp);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $startOtp['code']);

        $this->actingAs($customer)
            ->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Mistri has arrived')
            ->assertSee('Your Booking is Confirmed')
            ->assertSee('Start Job Verification Code')
            ->assertSee($startOtp['code']);

        // Partner UI must NOT expose the Start Job OTP
        $this->actingAs($mistri);
        Livewire::test(PartnerBookings::class)
            ->call('viewDetails', $booking->id)
            ->assertDontSee($startOtp['code']);

        // Partner verifies Start Job OTP -> In Progress
        Livewire::test(PartnerBookings::class)
            ->set("startOtpInputs.{$booking->id}", $startOtp['code'])
            ->call('verifyStartJobOtp', $booking->id)
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::InProgress, $booking->status);
        $this->assertNotNull($booking->started_at);

        $this->assertDatabaseHas('notification_delivery_logs', [
            'recipient_id' => $customer->id,
            'idempotency_key' => "booking.{$booking->id}.in_progress",
        ]);

        // Customer sees "Work Started"
        $this->actingAs($customer)
            ->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Work Started');

        // Partner requests completion verification -> AwaitingCustomerVerification + new Completion OTP
        $this->actingAs($mistri);
        Livewire::test(PartnerBookings::class)
            ->call('requestCompletionVerification', $booking->id)
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::AwaitingCustomerVerification, $booking->status);
        $this->assertNotNull($booking->completion_requested_at);

        $completeOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_COMPLETE_JOB);
        $this->assertNotNull($completeOtp);
        $this->assertNotSame($startOtp['code'], $completeOtp['code']);

        $this->actingAs($customer)
            ->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Mistri has requested job completion verification.')
            ->assertSee('Completion Verification Code')
            ->assertSee($completeOtp['code']);

        // Partner UI must NOT expose Completion OTP
        $this->actingAs($mistri);
        Livewire::test(PartnerBookings::class)
            ->call('viewDetails', $booking->id)
            ->assertDontSee($completeOtp['code']);

        // Partner verifies Completion OTP -> Completed (Pay on Service stays Pending!)
        Livewire::test(PartnerBookings::class)
            ->set("completeOtpInputs.{$booking->id}", $completeOtp['code'])
            ->call('verifyCompleteJobOtp', $booking->id)
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertNotNull($booking->completed_at);

        // Duplicate Complete rejected & cannot restart completed booking
        try {
            $bookingService->completeJobWithOtp($mistri, $booking->id, $completeOtp['code']);
            $this->fail('Expected ValidationException on duplicate Complete.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        try {
            $bookingService->startJourney($mistri, $booking->id);
            $this->fail('Expected ValidationException when restarting completed booking.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Pay on Service is NOT marked paid automatically
        $payment = Payment::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(PaymentMethod::CashOnService, $payment->payment_method);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(0, MistriEarning::query()->where('booking_id', $booking->id)->count());

        // Customer sees "Work Completed"
        $this->actingAs($customer)
            ->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Work Completed');
    }

    public function test_auto_confirm_for_tomorrows_booking_and_no_customer_double_confirm_button(): void
    {
        [$area, $service, $customer, $mistri] = $this->seedJourneyFixture();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Kolkata'));

        $bookingService = app(BookingService::class);
        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => '2026-12-17', // tomorrow
            'scheduled_time' => '11:00',
            'address_line' => 'Station Road, Ranaghat',
            'problem_description' => '',
        ]);

        // Partner accepts today -> automatically Confirmed (not Accepted), scheduled_date unchanged, journey NOT started
        $accepted = $bookingService->acceptBooking($mistri, $booking->id);
        $this->assertSame(BookingStatus::Confirmed, $accepted->status);
        $this->assertSame('2026-12-17', $accepted->scheduled_date->toDateString());
        $this->assertNull($accepted->journey_started_at);
        $this->assertNull($accepted->started_at);

        // Exactly one confirmation notification recorded without plaintext OTP
        $notif = NotificationDeliveryLog::query()
            ->where('recipient_id', $customer->id)
            ->where('idempotency_key', "booking.{$booking->id}.confirmed")
            ->firstOrFail();
        $startOtp = app(BookingOtpService::class)->getCustomerOtp($customer, $accepted, BookingOtp::PURPOSE_START_JOB);
        $this->assertNotNull($startOtp);
        $this->assertStringNotContainsString($startOtp['code'], $notif->message);

        // Customer dashboard never renders a redundant "Confirm Booking" button
        Livewire::actingAs($customer)
            ->test(CustomerDashboard::class)
            ->assertSee('Booking Confirmed')
            ->assertDontSee('Confirm Booking');
    }

    public function test_start_and_completion_otp_security_isolation_expiry_attempts_and_replay(): void
    {
        [$area, $service, $customer, $mistri, $otherMistri, $address] = $this->seedJourneyFixture();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 13:00:00', 'Asia/Kolkata'));

        $bookingService = app(BookingService::class);
        $otpService = app(BookingOtpService::class);

        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'customer_address_id' => $address->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '17:00',
        ]);
        $bookingService->acceptBooking($mistri, $booking->id);

        // Partner & other customer cannot retrieve Start OTP
        try {
            $otpService->getCustomerOtp($mistri, $booking, BookingOtp::PURPOSE_START_JOB);
            $this->fail('Expected AuthorizationException when Partner retrieves OTP.');
        } catch (AuthorizationException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Start OTP not exposed in Partner API
        \Laravel\Sanctum\Sanctum::actingAs($mistri, ['mistri']);
        $apiResp = $this->getJson("/api/v1/mistri/bookings/{$booking->id}")->assertOk();
        $startOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_START_JOB);
        $this->assertStringNotContainsString($startOtp['code'], $apiResp->getContent());

        // Cannot start job before Arrived even with valid OTP
        try {
            $bookingService->startJobWithOtp($mistri, $booking->id, $startOtp['code']);
            $this->fail('Expected ValidationException before Arrived.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Advance to Arrived
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 16:00:00', 'Asia/Kolkata'));
        $bookingService->startJourney($mistri, $booking->id);
        $bookingService->markArrived($mistri, $booking->id);

        // Incorrect OTP fails and increments attempts; 5 failed attempts invalidates OTP
        $wrongOtp = $startOtp['code'] === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 5; $i++) {
            try {
                $bookingService->startJobWithOtp($mistri, $booking->id, $wrongOtp);
                $this->fail('Expected ValidationException for wrong OTP.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('otp', $e->errors());
            }
        }
        $this->assertNull($otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_START_JOB));

        // Customer refreshes OTP; expired OTP is rejected
        $refreshed = $bookingService->refreshCustomerOtp($customer, $booking->id, BookingOtp::PURPOSE_START_JOB);
        $refreshed->update(['expires_at' => now()->subMinute()]);
        try {
            $bookingService->startJobWithOtp($mistri, $booking->id, '123456');
            $this->fail('Expected ValidationException for expired OTP.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('otp', $e->errors());
        }

        // Refresh again and verify valid OTP -> InProgress & consumed
        $bookingService->refreshCustomerOtp($customer, $booking->id, BookingOtp::PURPOSE_START_JOB);
        $validStart = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_START_JOB);
        $bookingService->startJobWithOtp($mistri, $booking->id, $validStart['code']);
        $this->assertSame(BookingStatus::InProgress, $booking->fresh()->status);

        // Request Completion OTP; Start OTP cannot be used as Completion OTP
        $bookingService->requestCompletionVerification($mistri, $booking->id);
        try {
            $bookingService->completeJobWithOtp($mistri, $booking->id, $validStart['code']);
            $this->fail('Expected ValidationException when using Start OTP for Completion.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('otp', $e->errors());
        }

        // Valid Completion OTP completes booking
        $validComplete = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_COMPLETE_JOB);
        $bookingService->completeJobWithOtp($mistri, $booking->id, $validComplete['code']);
        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
    }

    public function test_collect_cash_eligibility_commission_rule_and_duplicate_protection(): void
    {
        [$area, $service, $customer, $mistri, $otherMistri, $address] = $this->seedJourneyFixture();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 14:00:00', 'Asia/Kolkata'));

        $bookingService = app(BookingService::class);
        $otpService = app(BookingOtpService::class);

        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'customer_address_id' => $address->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '17:00',
        ]);
        $bookingService->acceptBooking($mistri, $booking->id);

        // Non-completed booking cannot collect cash
        $this->actingAs($mistri);
        Livewire::test(PartnerBookings::class)
            ->call('collectPayOnService', $booking->id)
            ->assertSet('errorMessage', 'Cash can only be collected after the booking is completed.');

        // Complete booking via OTP
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 16:00:00', 'Asia/Kolkata'));
        $bookingService->startJourney($mistri, $booking->id);
        $bookingService->markArrived($mistri, $booking->id);
        $startOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_START_JOB);
        $bookingService->startJobWithOtp($mistri, $booking->id, $startOtp['code']);
        $bookingService->requestCompletionVerification($mistri, $booking->id);
        $completeOtp = $otpService->getCustomerOtp($customer, $booking, BookingOtp::PURPOSE_COMPLETE_JOB);
        $bookingService->completeJobWithOtp($mistri, $booking->id, $completeOtp['code']);

        // Missing commission rule -> Collect Cash button is HIDDEN and backend blocks collection
        Livewire::test(PartnerBookings::class)
            ->call('setTab', 'completed')
            ->call('viewDetails', $booking->id)
            ->assertDontSee('Collect Cash')
            ->assertSee('Admin must configure an active commission rule')
            ->call('collectPayOnService', $booking->id)
            ->assertSet('errorMessage', 'Cash collection unavailable: Admin must configure an active commission rule for this service or category.');

        // Configure active commission rule -> Collect Cash button appears and succeeds once
        CommissionRule::create([
            'category_id' => $service->category_id,
            'commission_type' => 'percentage',
            'commission_value' => 15.00,
            'is_active' => true,
            'effective_from' => now()->subDay(),
        ]);

        Livewire::test(PartnerBookings::class)
            ->call('setTab', 'completed')
            ->call('viewDetails', $booking->id)
            ->assertSee('Collect Cash')
            ->call('collectPayOnService', $booking->id)
            ->assertSet('errorMessage', null);

        $payment = Payment::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame(0, MistriEarning::query()->where('booking_id', $booking->id)->count());

        // Paid booking hides Collect Cash and prevents duplicate collection / commission
        Livewire::test(PartnerBookings::class)
            ->call('setTab', 'completed')
            ->call('viewDetails', $booking->id)
            ->assertDontSee('Collect Cash')
            ->call('collectPayOnService', $booking->id)
            ->assertSet('errorMessage', 'Payment for this booking has already been recorded.');
        $this->assertSame(0, MistriEarning::query()->where('booking_id', $booking->id)->count());

        // Unauthorized Partner cannot collect
        $this->actingAs($otherMistri);
        Livewire::test(PartnerBookings::class)
            ->call('collectPayOnService', $booking->id)
            ->assertForbidden();
    }

    public function test_missing_gps_coordinates_do_not_generate_navigation_link_and_cancelled_cannot_proceed(): void
    {
        [$area, $service, $customer, $mistri] = $this->seedJourneyFixture();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Kolkata'));

        $bookingService = app(BookingService::class);
        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '15:00',
            'address_line' => 'Unverified lane, Ranaghat',
            'problem_description' => '',
        ]);
        $bookingService->acceptBooking($mistri, $booking->id);

        $this->assertNull($booking->externalDirectionsUrl());

        $this->actingAs($mistri);
        Livewire::test(PartnerBookings::class)
            ->call('viewDetails', $booking->id)
            ->assertSee('Navigation unavailable: customer location has not been GPS verified.')
            ->assertDontSee('https://www.google.com/maps/dir/');

        // Cancel booking -> journey cannot start
        $bookingService->cancelBooking($customer, $booking->id, 'No longer needed');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 14:00:00', 'Asia/Kolkata'));

        try {
            $bookingService->startJourney($mistri, $booking->id);
            $this->fail('Expected ValidationException on cancelled booking.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    private function seedJourneyFixture(): array
    {
        $city = City::create([
            'name' => 'Ranaghat',
            'district' => 'Nadia',
            'state' => 'West Bengal',
            'slug' => 'ranaghat',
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

        $cat = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'is_active' => true,
        ]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'MCB Repair',
            'slug' => 'mcb-repair',
            'pricing_type' => 'fixed',
            'base_price' => 300.00,
            'estimated_duration_mins' => 60,
            'is_active' => true,
        ]);

        $customer = User::create([
            'name' => 'Ananya Sen',
            'phone' => '+919700001001',
            'email' => 'ananya@example.test',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $address = app(CustomerAddressService::class)->saveAddress($customer, [
            'address_type' => 'home',
            'recipient_name' => 'Ananya Sen',
            'phone' => '+919700001001',
            'house_flat_building' => '24 Netaji Subhas Road',
            'street_road' => 'Station Road',
            'area_locality' => 'Ranaghat Town',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'is_default' => true,
        ]);

        $mistri = $this->createApprovedMistri('Ramesh Mistri', '+919800001001', 'MD-J1', $cat->id, $area->id);
        $otherMistri = $this->createApprovedMistri('Suresh Mistri', '+919800001002', 'MD-J2', $cat->id, $area->id);

        return [$area, $service, $customer, $mistri, $otherMistri, $address];
    }

    private function createApprovedMistri(string $name, string $phone, string $code, int $catId, int $areaId): User
    {
        $user = User::create([
            'name' => $name,
            'phone' => $phone,
            'email' => strtolower($code).'@example.test',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => $code,
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);
        $profile->categories()->sync([$catId]);
        $profile->serviceAreas()->sync([$areaId]);

        for ($day = 0; $day <= 6; $day++) {
            MistriAvailability::create([
                'mistri_profile_id' => $profile->id,
                'day_of_week' => $day,
                'start_time' => '09:00:00',
                'end_time' => '21:00:00',
                'is_active' => true,
            ]);
        }

        return $user;
    }
}
