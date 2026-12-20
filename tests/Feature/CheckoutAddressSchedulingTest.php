<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Website\BookMistri;
use App\Models\Booking;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\MistriAvailability;
use App\Models\MistriProfile;
use App\Models\MistriUnavailableDate;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\AvailableMistriService;
use App\Services\Booking\BookingService;
use App\Services\Customer\CustomerAddressService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutAddressSchedulingTest extends TestCase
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

    public function test_customer_address_crud_ownership_single_default_and_active_booking_delete_guard(): void
    {
        [$city, $ranaghat, $santipur] = $this->seedCitiesAndAreas();
        $customer = $this->makeCustomer('Customer One', '+919700000001');
        $otherCustomer = $this->makeCustomer('Customer Two', '+919700000002');
        $addressService = app(CustomerAddressService::class);

        $home = $addressService->saveAddress($customer, [
            'address_type' => 'home',
            'recipient_name' => 'Customer One',
            'phone' => '+919700000001',
            'house_flat_building' => '12A Netaji Road',
            'street_road' => 'Station Lane',
            'area_locality' => 'Ranaghat',
            'landmark' => 'Near Clock Tower',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'is_default' => true,
        ]);

        $this->assertTrue($home->is_default);
        $this->assertTrue($home->is_gps_verified);
        $this->assertSame('verified', $home->coverage_status);
        $this->assertSame($ranaghat->id, $home->service_area_id);

        $work = $addressService->saveAddress($customer, [
            'address_type' => 'work',
            'recipient_name' => 'Customer One Office',
            'phone' => '+919700000001',
            'house_flat_building' => 'Floor 2, Tech Plaza',
            'street_road' => 'NH 12',
            'area_locality' => 'Santipur',
            'latitude' => 23.2520,
            'longitude' => 88.4360,
            'is_default' => true,
        ]);

        $home->refresh();
        $this->assertFalse($home->is_default);
        $this->assertTrue($work->is_default);
        $this->assertSame($santipur->id, $work->service_area_id);

        // Edit own address
        $updatedHome = $addressService->saveAddress($customer, [
            'address_type' => 'other',
            'recipient_name' => 'Customer One Updated',
            'phone' => '+919700000001',
            'house_flat_building' => '15B Netaji Road',
            'street_road' => 'Station Lane',
            'area_locality' => 'Ranaghat',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
        ], $home->id);

        $this->assertSame('Other', $updatedHome->label);
        $this->assertSame('15B Netaji Road', $updatedHome->house_flat_building);

        // Other customer cannot edit, setDefault, or delete
        try {
            $addressService->saveAddress($otherCustomer, [
                'house_flat_building' => 'Hacked',
            ], $home->id);
            $this->fail('Expected ModelNotFoundException when another customer edits address.');
        } catch (ModelNotFoundException $e) {
            $this->assertSame(CustomerAddress::class, $e->getModel());
        }

        try {
            $addressService->deleteAddress($otherCustomer, $home->id);
            $this->fail('Expected ModelNotFoundException when another customer deletes address.');
        } catch (ModelNotFoundException $e) {
            $this->assertSame(CustomerAddress::class, $e->getModel());
        }

        // Out of coverage coordinates rejected on save
        try {
            $addressService->saveAddress($customer, [
                'address_type' => 'home',
                'house_flat_building' => 'Far Away',
                'latitude' => 28.6139,
                'longitude' => 77.2090,
            ]);
            $this->fail('Expected ValidationException for out-of-coverage GPS coordinates.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('latitude', $e->errors());
        }

        // Active booking delete guard
        [$service, $mistri] = $this->seedServiceAndMistri([$ranaghat->id], '09:00:00', '21:00:00');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Kolkata'));

        $booking = app(BookingService::class)->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'customer_address_id' => $home->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '13:00',
            'problem_description' => 'Check main wiring',
        ]);

        try {
            $addressService->deleteAddress($customer, $home->id);
            $this->fail('Expected ValidationException when deleting address linked to active booking.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('address', $e->errors());
        }

        // Once completed, address can be deleted and booking keeps immutable snapshot
        $booking->update(['status' => BookingStatus::Completed]);
        $addressService->deleteAddress($customer, $home->id);
        $this->assertDatabaseMissing('customer_addresses', ['id' => $home->id]);

        $booking->refresh();
        $this->assertNull($booking->customer_address_id);
        $this->assertSame('Customer One Updated', $booking->address_snapshot['receiver_name'] ?? null);
        $this->assertSame('15B Netaji Road', $booking->address_snapshot['house_flat_building'] ?? null);
    }

    public function test_checkout_address_switch_refreshes_partner_eligibility_and_blocks_out_of_area_booking(): void
    {
        [$city, $ranaghat, $santipur, $kolkataArea] = $this->seedCitiesAndAreas();
        $customer = $this->makeCustomer('Customer Geo', '+919700000003');
        [$service, $mistri, $profile] = $this->seedServiceAndMistri([$ranaghat->id], '09:00:00', '21:00:00');

        $addressService = app(CustomerAddressService::class);
        $ranaghatAddr = $addressService->saveAddress($customer, [
            'address_type' => 'home',
            'house_flat_building' => 'Plot 4, Ranaghat',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'is_default' => true,
        ]);
        $kolkataAddr = $addressService->saveAddress($customer, [
            'address_type' => 'work',
            'house_flat_building' => 'Salt Lake Sector V',
            'latitude' => 22.5726,
            'longitude' => 88.4310,
            'is_default' => false,
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Kolkata'));

        $this->actingAs($customer);

        Livewire::test(BookMistri::class, ['service' => $service, 'profile' => $profile])
            ->assertSet('selectedAddressId', $ranaghatAddr->id)
            ->assertSet('partnerEligibleForAddress', true)
            ->call('selectAddress', $kolkataAddr->id)
            ->assertSet('selectedAddressId', $kolkataAddr->id)
            ->assertSet('partnerEligibleForAddress', false)
            ->call('submitBooking')
            ->assertHasNoErrors();

        // Server-side BookingService must also reject manipulated service_area_id when customer_address_id is Kolkata
        try {
            app(BookingService::class)->createBooking($customer, [
                'service_id' => $service->id,
                'mistri_id' => $mistri->id,
                'customer_address_id' => $kolkataAddr->id,
                'service_area_id' => $ranaghat->id, // tampered client value
                'scheduled_date' => '2026-12-16',
                'scheduled_time' => '13:00',
                'problem_description' => 'Should be rejected because address is Kolkata',
            ]);
            $this->fail('Expected ValidationException when address area is not assigned to Mistri.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('service_area_id', $e->errors());
        }
    }

    public function test_smart_booking_schedule_enforces_3h_advance_2h_intervals_leave_and_duration_overlap(): void
    {
        [$city, $ranaghat] = $this->seedCitiesAndAreas();
        $customer = $this->makeCustomer('Customer Schedule', '+919700000004');
        [$service, $mistri, $profile] = $this->seedServiceAndMistri([$ranaghat->id], '09:00:00', '21:00:00', 150);

        $address = app(CustomerAddressService::class)->saveAddress($customer, [
            'address_type' => 'home',
            'house_flat_building' => '77 Main Road',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'is_default' => true,
        ]);

        // Set IST clock to 10:00 AM on 2026-12-16 (Wednesday)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Kolkata'));

        $availService = app(AvailableMistriService::class);
        $todaySlots = $availService->availableSlotsForDate($profile, '2026-12-16', $service);

        // 09:00 (past), 11:00 (< 3h from 10:00 = 13:00), 19:00 (19:00 + 150m = 21:30 > 21:00) must all be excluded
        $this->assertTrue($todaySlots['available']);
        $this->assertSame(['13:00', '15:00', '17:00'], $todaySlots['slots']);

        // Reject < 3h slot (11:00)
        $bookingService = app(BookingService::class);
        try {
            $bookingService->createBooking($customer, [
                'service_id' => $service->id,
                'mistri_id' => $mistri->id,
                'customer_address_id' => $address->id,
                'scheduled_date' => '2026-12-16',
                'scheduled_time' => '11:00',
                'problem_description' => 'Too soon',
            ]);
            $this->fail('Expected ValidationException for < 3h advance slot.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scheduled_time', $e->errors());
        }

        // Reject non-2h-interval time (14:00)
        try {
            $bookingService->createBooking($customer, [
                'service_id' => $service->id,
                'mistri_id' => $mistri->id,
                'customer_address_id' => $address->id,
                'scheduled_date' => '2026-12-16',
                'scheduled_time' => '14:00',
                'problem_description' => 'Invalid interval',
            ]);
            $this->fail('Expected ValidationException for non-2h-aligned slot.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scheduled_time', $e->errors());
        }

        // Valid 13:00 booking (occupies 13:00 - 15:30 because service duration = 150 mins)
        $booking = $bookingService->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'customer_address_id' => $address->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '13:00',
            'problem_description' => 'Valid 13:00 slot',
        ]);

        $this->assertSame(150, $booking->estimated_duration_mins);
        $this->assertNotNull($booking->customer_latitude);
        $this->assertNotNull($booking->distance_km_snapshot);

        // Both 13:00 and 15:00 overlap 13:00-15:30, only 17:00 remains
        $afterBookingSlots = $availService->availableSlotsForDate($profile, '2026-12-16', $service);
        $this->assertSame(['17:00'], $afterBookingSlots['slots']);

        // Cancelled booking frees up 13:00 and 15:00 again
        $booking->update(['status' => BookingStatus::Cancelled]);
        $afterCancelSlots = $availService->availableSlotsForDate($profile, '2026-12-16', $service);
        $this->assertSame(['13:00', '15:00', '17:00'], $afterCancelSlots['slots']);

        // Partner leave blocks all slots for 2026-12-17
        MistriUnavailableDate::create([
            'mistri_profile_id' => $profile->id,
            'start_date' => '2026-12-17',
            'end_date' => '2026-12-17',
            'reason' => 'Personal leave',
        ]);
        $leaveSlots = $availService->availableSlotsForDate($profile, '2026-12-17', $service);
        $this->assertFalse($leaveSlots['available']);
        $this->assertSame([], $leaveSlots['slots']);

        // Past date rejected
        $pastSlots = $availService->availableSlotsForDate($profile, '2026-12-15', $service);
        $this->assertFalse($pastSlots['available']);
    }

    public function test_booking_retains_immutable_address_snapshot_if_saved_address_is_later_edited(): void
    {
        [$city, $ranaghat] = $this->seedCitiesAndAreas();
        $customer = $this->makeCustomer('Snapshot Customer', '+919700000005');
        [$service, $mistri] = $this->seedServiceAndMistri([$ranaghat->id], '09:00:00', '21:00:00');

        $addressService = app(CustomerAddressService::class);
        $address = $addressService->saveAddress($customer, [
            'address_type' => 'home',
            'recipient_name' => 'Original Receiver',
            'phone' => '+919700000005',
            'house_flat_building' => 'Original House 10',
            'street_road' => 'Original Street',
            'area_locality' => 'Ranaghat',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'is_default' => true,
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Kolkata'));

        $booking = app(BookingService::class)->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'customer_address_id' => $address->id,
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '13:00',
            'problem_description' => 'Check fan regulator',
        ]);

        // Edit saved address afterwards
        $addressService->saveAddress($customer, [
            'address_type' => 'work',
            'recipient_name' => 'New Receiver',
            'phone' => '+919700000099',
            'house_flat_building' => 'New Building 99',
            'street_road' => 'New Street',
            'area_locality' => 'Ranaghat',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
        ], $address->id);

        $booking->refresh();
        $this->assertSame('Original Receiver', $booking->address_snapshot['receiver_name'] ?? null);
        $this->assertSame('Original House 10', $booking->address_snapshot['house_flat_building'] ?? null);
    }

    public function test_mobile_booking_summary_ordering_and_zomato_add_address_picker_flow(): void
    {
        Storage::fake('local');

        [$city, $ranaghat, $santipur] = $this->seedCitiesAndAreas();
        $customer = $this->makeCustomer('Mobile Buyer', '+919700000010');
        $otherCustomer = $this->makeCustomer('Other Buyer', '+919700000011');
        [$service, $mistri, $profile] = $this->seedServiceAndMistri([$ranaghat->id, $santipur->id], '09:00:00', '21:00:00');
        $service->update(['inspection_fee' => 99.00]);

        $this->actingAs($customer);

        // 1. Booking Summary uses order-1 lg:order-2 (top on mobile) and displays Mistri + Service + Pricing
        $lw = Livewire::test(BookMistri::class, ['service' => $service, 'profile' => $profile])
            ->assertSee('order-1 lg:order-2')
            ->assertSee('order-2 lg:order-1')
            ->assertSee('Booking Summary')
            ->assertSee($profile->provider_code)
            ->assertSee('Ramesh Electrician')
            ->assertSee($service->name)
            ->assertSee('Inspection Fee')
            ->assertSee('449.00');

        // 2. Open Zomato-style Add Address picker: Myself prefills name & phone
        $lw->call('openAddAddressModal')
            ->assertSet('showAddressModal', true)
            ->assertSet('addrContactMode', 'myself')
            ->assertSet('addrRecipientName', 'Mobile Buyer')
            ->assertSet('addrPhone', '+919700000010')
            ->assertSee('Select service location')
            ->assertSee('Move pin to your exact location')
            ->assertSee('Door / Building Image (optional)');

        // 3. Switch to Someone else -> clears receiver fields and validates phone
        $lw->set('addrContactMode', 'someone_else')
            ->assertSet('addrRecipientName', '')
            ->assertSet('addrPhone', '')
            ->set('addrRecipientName', 'Amit Roy')
            ->set('addrPhone', '9876543210');

        // 4. Search location suggestions and select Santipur
        $lw->set('locationSearchQuery', 'Santipur')
            ->call('selectLocationSuggestion', 0)
            ->assertSet('addrGpsInCoverage', true)
            ->assertSet('addrResolvedPlace', 'Santipur');

        // 5. Out-of-coverage map pin shows exact message
        $lw->call('updateMapCoordinates', '28.613900', '77.209000')
            ->assertSet('addrGpsInCoverage', false)
            ->assertSee('No service provider available in this location.');

        // 6. Move pin back to Ranaghat, set Home/Work/Other, Floor, and private Door/Building image
        $doorPhoto = UploadedFile::fake()->image('front-door.jpg', 400, 400);
        $lw->call('updateMapCoordinates', '23.176500', '88.567000')
            ->assertSet('addrGpsInCoverage', true)
            ->set('addrType', 'work')
            ->set('addrHouse', 'Flat 4B, Lotus Tower')
            ->set('addrFloor', '4th')
            ->set('addrStreet', 'Station Road')
            ->set('addrArea', 'Ranaghat')
            ->set('addrLandmark', 'Near Clock Tower')
            ->set('addrDoorImage', $doorPhoto)
            ->call('saveAddress')
            ->assertHasNoErrors()
            ->assertSet('showAddressModal', false);

        $saved = CustomerAddress::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('work', $saved->address_type);
        $this->assertSame('Work', $saved->label);
        $this->assertSame('4th', $saved->floor);
        $this->assertSame('Amit Roy', $saved->recipient_name);
        $this->assertSame($ranaghat->id, $saved->service_area_id);
        $this->assertNotNull($saved->door_image_path);
        Storage::disk('local')->assertExists($saved->door_image_path);
        $this->assertArrayNotHasKey('door_image_path', $saved->toArray());

        // Owner can view door image, other customer gets 403
        $this->get(route('customer.addresses.door-image', $saved->id))->assertOk();
        $this->actingAs($otherCustomer)
            ->get(route('customer.addresses.door-image', $saved->id))
            ->assertForbidden();
    }

    public function test_work_instructions_are_optional_and_mobile_checkout_bottom_spacing_is_compact(): void
    {
        [$city, $ranaghat] = $this->seedCitiesAndAreas();
        $customer = $this->makeCustomer('Optional Notes Buyer', '+919700000020');
        [$service, $mistri, $profile] = $this->seedServiceAndMistri([$ranaghat->id], '09:00:00', '21:00:00');

        $address = app(CustomerAddressService::class)->saveAddress($customer, [
            'address_type' => 'home',
            'house_flat_building' => '21 Park Lane',
            'street_road' => 'Park Street',
            'area_locality' => 'Ranaghat',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'is_default' => true,
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Kolkata'));
        $this->actingAs($customer);

        // 1. UI shows optional label and compact mobile bottom spacing (not pb-28)
        //    and other mandatory validations still fire when date/time cleared
        Livewire::test(BookMistri::class, ['service' => $service, 'profile' => $profile])
            ->assertSee('Work Instructions / Problem Details (Optional)')
            ->assertDontSee('pb-28 lg:pb-6')
            ->set('scheduled_date', '')
            ->set('scheduled_time', '')
            ->call('submitBooking')
            ->assertHasErrors(['scheduled_date', 'scheduled_time']);

        // 2. Empty work instructions -> booking succeeds without validation error
        Livewire::test(BookMistri::class, ['service' => $service, 'profile' => $profile])
            ->set('selectedAddressId', $address->id)
            ->set('scheduled_date', '2026-12-16')
            ->set('scheduled_time', '13:00')
            ->set('problem_description', '')
            ->call('submitBooking')
            ->assertHasNoErrors();

        $emptyBooking = Booking::query()->where('customer_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame('', $emptyBooking->problem_description);

        // 3. Provided work instructions -> booking succeeds and instructions are persisted
        Livewire::test(BookMistri::class, ['service' => $service, 'profile' => $profile])
            ->set('selectedAddressId', $address->id)
            ->set('scheduled_date', '2026-12-16')
            ->set('scheduled_time', '15:00')
            ->set('problem_description', 'Please bring a 6ft ladder and tester.')
            ->call('submitBooking')
            ->assertHasNoErrors();

        $withNotesBooking = Booking::query()->where('customer_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame('Please bring a 6ft ladder and tester.', $withNotesBooking->problem_description);
    }

    private function seedCitiesAndAreas(): array
    {
        $nadia = City::create([
            'name' => 'Ranaghat',
            'district' => 'Nadia',
            'state' => 'West Bengal',
            'slug' => 'ranaghat',
            'is_active' => true,
        ]);
        $kolkata = City::create([
            'name' => 'Kolkata',
            'district' => 'Kolkata',
            'state' => 'West Bengal',
            'slug' => 'kolkata',
            'is_active' => true,
        ]);

        $ranaghat = ServiceArea::create([
            'city_id' => $nadia->id,
            'name' => 'Ranaghat Town',
            'latitude' => 23.1765,
            'longitude' => 88.5670,
            'radius_km' => 10,
            'is_active' => true,
        ]);
        $santipur = ServiceArea::create([
            'city_id' => $nadia->id,
            'name' => 'Santipur',
            'latitude' => 23.2520,
            'longitude' => 88.4360,
            'radius_km' => 10,
            'is_active' => true,
        ]);
        $kolkataArea = ServiceArea::create([
            'city_id' => $kolkata->id,
            'name' => 'Salt Lake Sector V',
            'latitude' => 22.5726,
            'longitude' => 88.4310,
            'radius_km' => 10,
            'is_active' => true,
        ]);

        return [$nadia, $ranaghat, $santipur, $kolkataArea];
    }

    private function makeCustomer(string $name, string $phone): User
    {
        $user = User::create([
            'name' => $name,
            'phone' => $phone,
            'email' => strtolower(str_replace(' ', '.', $name)).'.'.substr($phone, -4).'@example.com',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('customer');
        CustomerProfile::create(['user_id' => $user->id]);

        return $user;
    }

    private function seedServiceAndMistri(array $areaIds, string $startTime, string $endTime, int $durationMins = 60): array
    {
        $cat = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service-'.uniqid(),
            'is_active' => true,
        ]);

        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'MCB & Wiring Check',
            'slug' => 'mcb-wiring-'.uniqid(),
            'pricing_type' => 'fixed',
            'base_price' => 350.00,
            'estimated_duration_mins' => $durationMins,
            'is_active' => true,
        ]);

        $mistri = User::create([
            'name' => 'Ramesh Electrician',
            'phone' => '+9198'.rand(10000000, 99999999),
            'email' => 'mistri.'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'status' => UserStatus::Active,
        ]);
        $mistri->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MD-'.rand(1000, 9999),
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
            'experience_years' => 6,
            'avg_rating' => 4.8,
            'total_reviews' => 12,
        ]);

        $profile->categories()->sync([$cat->id]);
        $profile->serviceAreas()->sync($areaIds);

        for ($day = 0; $day <= 6; $day++) {
            MistriAvailability::create([
                'mistri_profile_id' => $profile->id,
                'day_of_week' => $day,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'is_active' => true,
            ]);
        }

        return [$service, $mistri, $profile];
    }
}
