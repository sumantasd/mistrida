<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Dashboard;
use App\Livewire\Partner\Notifications;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriEarning;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function makePartner(
        string $name = 'Ramesh Partner',
        string $phone = '+919876500101',
        PartnerApplicationStatus $appStatus = PartnerApplicationStatus::Approved,
        MistriVerificationStatus $verStatus = MistriVerificationStatus::Verified,
        bool $isAvailable = true,
        ?string $rejectionReason = null
    ): array {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-P3-'.$user->id,
            'gender' => 'male',
            'verification_status' => $verStatus,
            'application_status' => $appStatus,
            'kyc_rejection_reason' => $rejectionReason,
            'is_available' => $isAvailable,
        ]);

        return [$user, $profile];
    }

    private function makeBookingFor(User $customer, User $mistri, BookingStatus $status, string $bookingNumber, ?string $scheduledDate = null): Booking
    {
        $cat = ServiceCategory::firstOrCreate(
            ['slug' => 'electrical-p3'],
            ['name' => 'Electrical Service', 'is_active' => true, 'sort_order' => 1]
        );
        $sub = ServiceCategory::firstOrCreate(
            ['slug' => 'switches-p3'],
            ['parent_id' => $cat->id, 'name' => 'Switches', 'is_active' => true, 'sort_order' => 1]
        );
        $service = Service::firstOrCreate(
            ['slug' => 'switch-repair-p3'],
            ['category_id' => $cat->id, 'subcategory_id' => $sub->id, 'name' => 'Switch Repair', 'pricing_type' => 'fixed', 'base_price' => 350, 'is_active' => true]
        );
        $city = City::firstOrCreate(
            ['slug' => 'kolkata-p3'],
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
            'scheduled_date' => $scheduledDate ?? now()->toDateString(),
            'scheduled_time' => '11:00',
            'address_snapshot' => ['address' => 'Salt Lake Sector V', 'city' => 'Kolkata'],
            'problem_description' => 'Switch not working',
            'service_name_snapshot' => 'Switch Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 350,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 350,
            'request_expires_at' => now()->addHour(),
        ]);
    }

    public function test_partner_dashboard_blocks_guests_and_customers(): void
    {
        $this->get(route('partner.dashboard'))->assertRedirect();
        $this->get(route('partner.notifications'))->assertRedirect();

        $customer = User::factory()->create(['status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('partner.dashboard'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->get(route('partner.notifications'))
            ->assertForbidden();
    }

    public function test_approved_partner_dashboard_renders_kpis_mobile_bottom_nav_and_no_customer_nav(): void
    {
        [$partner] = $this->makePartner();
        $customer = User::factory()->create(['name' => 'Amit Customer', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->makeBookingFor($customer, $partner, BookingStatus::Pending, 'BK-P3-1001');
        $this->makeBookingFor($customer, $partner, BookingStatus::Completed, 'BK-P3-1002');

        $response = $this->actingAs($partner)->get(route('partner.dashboard'));

        $response->assertOk()
            ->assertSee('Partner Portal')
            ->assertSee("Today's Bookings")
            ->assertSee('New Requests')
            ->assertSee('Completed Jobs')
            ->assertSee('Total Earnings')
            ->assertSee('BK-P3-1001')
            ->assertSee('BK-P3-1002')
            ->assertSee('Edit Profile')
            ->assertSee('Services')
            ->assertSee('Pricing')
            ->assertSee('Areas')
            ->assertDontSee('/my-bookings')
            ->assertDontSee('Saved Addresses')
            ->assertDontSee('Become a Mistri');
    }

    public function test_unapproved_partners_cannot_toggle_availability_and_see_status_banners(): void
    {
        [$pendingPartner, $pendingProfile] = $this->makePartner(
            name: 'Pending Partner',
            phone: '+919876500102',
            appStatus: PartnerApplicationStatus::PendingReview,
            verStatus: MistriVerificationStatus::Pending,
            isAvailable: false
        );

        $this->actingAs($pendingPartner);
        Livewire::test(Dashboard::class)
            ->assertSee('Account Under Review')
            ->call('toggleAvailability')
            ->assertSee('Only approved and active partners can enable availability for new bookings.');

        $this->assertFalse((bool) $pendingProfile->fresh()->is_available);

        [$rejectedPartner, $rejectedProfile] = $this->makePartner(
            name: 'Rejected Partner',
            phone: '+919876500103',
            appStatus: PartnerApplicationStatus::Rejected,
            verStatus: MistriVerificationStatus::Rejected,
            isAvailable: false,
            rejectionReason: 'Aadhaar photo was blurry.'
        );

        $this->actingAs($rejectedPartner);
        Livewire::test(Dashboard::class)
            ->assertSee('Application Rejected')
            ->assertSee('Aadhaar photo was blurry.')
            ->call('toggleAvailability');

        $this->assertFalse((bool) $rejectedProfile->fresh()->is_available);
    }

    public function test_partner_dashboard_isolates_bookings_and_earnings_and_filters_tabs(): void
    {
        [$partnerA] = $this->makePartner('Partner A', '+919876500104');
        [$partnerB] = $this->makePartner('Partner B', '+919876500105');

        $customer = User::factory()->create(['name' => 'Neha Customer', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $bookingA1 = $this->makeBookingFor($customer, $partnerA, BookingStatus::Accepted, 'BK-PA-001');
        $bookingA2 = $this->makeBookingFor($customer, $partnerA, BookingStatus::Completed, 'BK-PA-002');
        $this->makeBookingFor($customer, $partnerB, BookingStatus::Completed, 'BK-PB-999');

        $paymentA2 = Payment::create([
            'payment_number' => 'PAY-PA-002',
            'payment_purpose' => 'booking',
            'booking_id' => $bookingA2->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partnerA->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 1000,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        MistriEarning::create([
            'booking_id' => $bookingA2->id,
            'payment_id' => $paymentA2->id,
            'mistri_id' => $partnerA->id,
            'gross_amount' => 1000,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 15,
            'commission_amount' => 150,
            'net_amount' => 850,
            'status' => 'available',
            'calculated_at' => now(),
        ]);

        $this->actingAs($partnerA);

        Livewire::test(Dashboard::class)
            ->assertSee('BK-PA-001')
            ->assertSee('BK-PA-002')
            ->assertDontSee('BK-PB-999')
            ->assertSee('850.00')
            ->call('setBookingTab', 'completed')
            ->assertSee('BK-PA-002')
            ->assertDontSee('BK-PA-001')
            ->call('setBookingTab', 'upcoming')
            ->assertSee('BK-PA-001')
            ->assertDontSee('BK-PA-002');
    }

    public function test_partner_notifications_page_displays_and_marks_notifications_read(): void
    {
        [$partner] = $this->makePartner('Notified Partner', '+919876500106');

        $id1 = (string) Str::uuid();
        $id2 = (string) Str::uuid();

        DB::table('notifications')->insert([
            [
                'id' => $id1,
                'type' => 'App\\Notifications\\BookingAssigned',
                'notifiable_type' => User::class,
                'notifiable_id' => $partner->id,
                'data' => json_encode(['title' => 'New Booking Request', 'message' => 'Customer requested Switch Repair.']),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $id2,
                'type' => 'App\\Notifications\\PayoutProcessed',
                'notifiable_type' => User::class,
                'notifiable_id' => $partner->id,
                'data' => json_encode(['title' => 'Payout Credited', 'message' => 'Rs 500 settled to bank.']),
                'read_at' => null,
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
        ]);

        $this->actingAs($partner)
            ->get(route('partner.notifications'))
            ->assertOk()
            ->assertSee('New Booking Request')
            ->assertSee('Customer requested Switch Repair.');

        $this->actingAs($partner);
        Livewire::test(Notifications::class)
            ->assertSeeHtml('<strong class="text-[#FF6B00]">2</strong> unread')
            ->call('markAsRead', $id1)
            ->assertSeeHtml('<strong class="text-[#FF6B00]">1</strong> unread')
            ->call('markAllAsRead')
            ->assertSee('All caught up');

        $this->assertEquals(0, $partner->unreadNotifications()->count());
    }
}
