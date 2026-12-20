<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Bookings;
use App\Models\Booking;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerPhase4Test extends TestCase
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
    ): array {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-P4-'.$user->id,
            'gender' => 'male',
            'verification_status' => $verStatus,
            'application_status' => $appStatus,
            'is_available' => true,
        ]);

        return [$user, $profile];
    }

    private function makeBooking(
        User $customer,
        User $mistri,
        BookingStatus $status,
        string $bookingNumber,
        ?string $scheduledDate = null,
        ?string $scheduledTime = '10:00'
    ): Booking {
        $cat = ServiceCategory::firstOrCreate(
            ['slug' => 'plumbing-p4'],
            ['name' => 'Plumbing Service', 'is_active' => true, 'sort_order' => 1]
        );
        $sub = ServiceCategory::firstOrCreate(
            ['slug' => 'taps-p4'],
            ['parent_id' => $cat->id, 'name' => 'Taps', 'is_active' => true, 'sort_order' => 1]
        );
        $service = Service::firstOrCreate(
            ['slug' => 'tap-repair-p4'],
            ['category_id' => $cat->id, 'subcategory_id' => $sub->id, 'name' => 'Tap Repair', 'pricing_type' => 'fixed', 'base_price' => 449, 'is_active' => true]
        );
        $city = City::firstOrCreate(
            ['slug' => 'kolkata-p4'],
            ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]
        );
        $area = ServiceArea::firstOrCreate(
            ['pincode' => '700091', 'city_id' => $city->id],
            ['name' => 'Salt Lake', 'is_active' => true]
        );

        return Booking::create([
            'booking_number' => $bookingNumber,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'service_area_id' => $area->id,
            'status' => $status,
            'scheduled_date' => $scheduledDate ?? now()->addDay()->toDateString(),
            'scheduled_time' => $scheduledTime,
            'address_snapshot' => [
                'address_line' => 'BF-12 Salt Lake',
                'city' => 'Kolkata',
                'pincode' => '700091',
                'contact_phone' => '+919800001122',
            ],
            'problem_description' => 'Kitchen tap leaking continuously',
            'service_name_snapshot' => 'Tap Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 449,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 449,
            'request_expires_at' => now()->addHours(2),
        ]);
    }

    public function test_partner_bookings_isolation_filters_and_search(): void
    {
        [$partnerA] = $this->makePartner('Partner A', '+919876500401');
        [$partnerB] = $this->makePartner('Partner B', '+919876500402');

        $customer = User::factory()->create(['name' => 'Suman Roy', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->makeBooking($customer, $partnerA, BookingStatus::Pending, 'BK-P4-REQ', scheduledTime: '09:00');
        $this->makeBooking($customer, $partnerA, BookingStatus::Confirmed, 'BK-P4-ACC', scheduledTime: '11:00');
        $this->makeBooking($customer, $partnerA, BookingStatus::InProgress, 'BK-P4-PROG', scheduledTime: '13:00');
        $this->makeBooking($customer, $partnerA, BookingStatus::Completed, 'BK-P4-DONE', scheduledTime: '15:00');
        $this->makeBooking($customer, $partnerA, BookingStatus::Cancelled, 'BK-P4-CANC', scheduledTime: '17:00');
        $this->makeBooking($customer, $partnerA, BookingStatus::Rejected, 'BK-P4-REJ', scheduledTime: '19:00');
        $this->makeBooking($customer, $partnerB, BookingStatus::Pending, 'BK-P4-OTHER', scheduledTime: '10:00');

        $this->actingAs($partnerA);

        Livewire::test(Bookings::class)
            ->assertSee('BK-P4-REQ')
            ->assertDontSee('BK-P4-OTHER')
            ->call('setTab', 'accepted')
            ->assertSee('BK-P4-ACC')
            ->call('setTab', 'upcoming')
            ->assertSee('BK-P4-ACC')
            ->call('setTab', 'in_progress')
            ->assertSee('BK-P4-PROG')
            ->call('setTab', 'completed')
            ->assertSee('BK-P4-DONE')
            ->call('setTab', 'cancelled')
            ->assertSee('BK-P4-CANC')
            ->call('setTab', 'rejected')
            ->assertSee('BK-P4-REJ')
            ->call('setTab', 'all')
            ->set('search', 'BK-P4-DONE')
            ->assertSee('BK-P4-DONE')
            ->assertDontSee('BK-P4-REQ');
    }

    public function test_customer_selected_partner_protection_blocks_other_partners(): void
    {
        [$partnerA] = $this->makePartner('Selected Partner', '+919876500403');
        [$partnerB] = $this->makePartner('Other Partner', '+919876500404');

        $customer = User::factory()->create(['name' => 'Rina Sen', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $booking = $this->makeBooking($customer, $partnerA, BookingStatus::Pending, 'BK-P4-LOCK');

        $this->actingAs($partnerB);

        Livewire::test(Bookings::class)
            ->call('acceptBooking', $booking->id)
            ->assertSee('You cannot accept a booking assigned to another Mistri.');

        $this->assertEquals(BookingStatus::Pending, $booking->fresh()->status);
        $this->assertEquals($partnerA->id, $booking->fresh()->mistri_id);

        Livewire::test(Bookings::class)
            ->call('viewDetails', $booking->id)
            ->assertNotFound();
    }

    public function test_approved_partner_accept_duplicate_guard_and_unapproved_partner_rejection(): void
    {
        [$approvedPartner] = $this->makePartner('Approved Mistri', '+919876500405');
        [$pendingPartner] = $this->makePartner(
            'Unapproved Mistri',
            '+919876500406',
            PartnerApplicationStatus::PendingReview,
            MistriVerificationStatus::Pending
        );

        $customer = User::factory()->create(['name' => 'Karan Das', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $booking1 = $this->makeBooking($customer, $approvedPartner, BookingStatus::Pending, 'BK-P4-ACC1');
        $booking2 = $this->makeBooking($customer, $pendingPartner, BookingStatus::Pending, 'BK-P4-UNAPP');

        // Unapproved partner cannot accept
        $this->actingAs($pendingPartner);
        Livewire::test(Bookings::class)
            ->call('acceptBooking', $booking2->id)
            ->assertSee('Only approved and active partners can accept bookings.');
        $this->assertEquals(BookingStatus::Pending, $booking2->fresh()->status);

        // Approved partner accepts once, duplicate accept blocked
        $this->actingAs($approvedPartner);
        Livewire::test(Bookings::class)
            ->call('acceptBooking', $booking1->id)
            ->assertSee('Booking accepted and confirmed.')
            ->call('acceptBooking', $booking1->id)
            ->assertSee('Only pending bookings can be accepted.');

        $booking1->refresh();
        $this->assertEquals(BookingStatus::Confirmed, $booking1->status);
        $this->assertNotNull($booking1->accepted_at);
    }

    public function test_status_transition_validation_payment_safety_and_sync(): void
    {
        [$partner, $profile] = $this->makePartner('Worker Mistri', '+919876500407');
        $customer = User::factory()->create(['name' => 'Priya Pal', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $booking = $this->makeBooking($customer, $partner, BookingStatus::Confirmed, 'BK-P4-FLOW');
        CommissionRule::create([
            'category_id' => $booking->service->category_id,
            'commission_type' => 'percentage',
            'commission_value' => 15,
            'is_active' => true,
            'effective_from' => now()->subDay(),
            'created_by' => $partner->id,
        ]);
        $payment = Payment::create([
            'payment_number' => 'PAY-P4-001',
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Pending,
            'amount' => 449,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        $this->actingAs($partner);

        // Cannot complete before starting work
        Livewire::test(Bookings::class)
            ->call('completeBooking', $booking->id)
            ->assertSee('Only in-progress bookings can be marked completed.');

        // Start work -> InProgress
        Livewire::test(Bookings::class)
            ->call('setTab', 'accepted')
            ->call('startBooking', $booking->id)
            ->assertSee('Booking marked as In Progress.');

        $booking->refresh();
        $this->assertEquals(BookingStatus::InProgress, $booking->status);
        $this->assertNotNull($booking->started_at);

        // Complete work -> Completed, but CashOnService payment remains Pending
        Livewire::test(Bookings::class)
            ->call('setTab', 'in_progress')
            ->call('completeBooking', $booking->id)
            ->assertSee('Booking marked as Completed.');

        $booking->refresh();
        $this->assertEquals(BookingStatus::Completed, $booking->status);
        $this->assertNotNull($booking->completed_at);
        $this->assertEquals(1, $profile->fresh()->total_jobs_completed);
        $this->assertEquals(PaymentStatus::Pending, $payment->fresh()->status);

        // View Details shows BookingStatusHistory and instructions
        Livewire::test(Bookings::class)
            ->call('setTab', 'completed')
            ->call('viewDetails', $booking->id)
            ->assertSee('Kitchen tap leaking continuously')
            ->assertSee('Booking Status History')
            ->assertSee('Service started');

        // Separate Pay on Service collection marks Payment as Paid
        Livewire::test(Bookings::class)
            ->call('setTab', 'completed')
            ->call('collectPayOnService', $booking->id)
            ->assertSee('Pay on Service payment recorded as Paid.');

        $this->assertEquals(PaymentStatus::Paid, $payment->fresh()->status);
    }
}
