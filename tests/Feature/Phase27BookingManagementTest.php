<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Bookings\Assignments;
use App\Livewire\Admin\Bookings\Index as BookingsIndex;
use App\Livewire\Admin\Bookings\Show as BookingsShow;
use App\Models\Booking;
use App\Models\BookingAttachment;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase27BookingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_customer_booking_creation_snapshots_eligibility_addons_and_ownership(): void
    {
        Storage::fake('local');

        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $otherCat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);

        $activeService = Service::create([
            'category_id' => $cat->id,
            'name' => 'Fan Installation',
            'slug' => 'fan-installation',
            'pricing_type' => 'fixed',
            'base_price' => 450.00,
            'inspection_fee' => 50.00,
            'is_active' => true,
        ]);
        $inactiveService = Service::create([
            'category_id' => $cat->id,
            'name' => 'Old Service',
            'slug' => 'old-service',
            'pricing_type' => 'fixed',
            'base_price' => 100.00,
            'is_active' => false,
        ]);

        $validAddon = ServiceAddon::create(['name' => 'Regulator', 'slug' => 'regulator', 'price' => 150.00, 'is_active' => true]);
        $otherAddon = ServiceAddon::create(['name' => 'Pipe Tape', 'slug' => 'pipe-tape', 'price' => 40.00, 'is_active' => true]);
        $activeService->addons()->attach($validAddon->id, ['is_active' => true]);

        $customer1 = $this->createCustomer('Cust 1', '+919800001001');
        $customer2 = $this->createCustomer('Cust 2', '+919800001002');

        $verifiedMistri = $this->createMistri('Verified Elec', '+919800002001', 'MST-B1', MistriVerificationStatus::Verified, [$cat->id]);
        $unverifiedMistri = $this->createMistri('Unverified Elec', '+919800002002', 'MST-B2', MistriVerificationStatus::Pending, [$cat->id]);
        $wrongCatMistri = $this->createMistri('Plumber Only', '+919800002003', 'MST-B3', MistriVerificationStatus::Verified, [$otherCat->id]);

        Sanctum::actingAs($customer1, ['customer']);

        $city = \App\Models\City::firstOrCreate(['slug' => 'kolkata-p27'], ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = \App\Models\ServiceArea::firstOrCreate(['pincode' => '700091', 'city_id' => $city->id], ['name' => 'Salt Lake', 'is_active' => true]);

        // Eligible Mistri discovery returns only verified + matching category
        $this->getJson("/api/v1/customer/services/{$activeService->id}/eligible-mistris?service_area_id={$area->id}")
            ->assertOk()
            ->assertSee('Verified Elec')
            ->assertDontSee('Unverified Elec')
            ->assertDontSee('Plumber Only');

        $futureDate = CarbonImmutable::now('Asia/Kolkata')->addDays(2)->toDateString();

        // Inactive service rejected
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $inactiveService->id,
            'mistri_id' => $verifiedMistri->id,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Sector 5, Kolkata',
            'problem_description' => 'Need installation',
        ])->assertUnprocessable();

        // Unverified Mistri rejected
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $activeService->id,
            'mistri_id' => $unverifiedMistri->id,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Sector 5, Kolkata',
            'problem_description' => 'Need installation',
        ])->assertUnprocessable();

        // Wrong category Mistri rejected
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $activeService->id,
            'mistri_id' => $wrongCatMistri->id,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Sector 5, Kolkata',
            'problem_description' => 'Need installation',
        ])->assertUnprocessable();

        // Invalid add-on rejected
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $activeService->id,
            'mistri_id' => $verifiedMistri->id,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Sector 5, Kolkata',
            'problem_description' => 'Need installation',
            'addon_ids' => [$otherAddon->id],
        ])->assertUnprocessable();

        // Valid creation with attachment & snapshot
        $photo = UploadedFile::fake()->image('fan.jpg', 300, 300);
        $createRes = $this->post('/api/v1/customer/bookings', [
            'service_id' => $activeService->id,
            'mistri_id' => $verifiedMistri->id,
            'service_area_id' => $area->id,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Sector 5, Kolkata',
            'problem_description' => 'Ceiling fan mounting',
            'addon_ids' => [$validAddon->id],
            'attachments' => [$photo],
        ])->assertCreated();

        $bookingId = (int) $createRes->json('data.id');
        $booking = Booking::query()->findOrFail($bookingId);

        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertSame('650.00', $booking->estimated_total_snapshot);

        // Changing service price later does NOT affect existing booking snapshot
        $activeService->update(['base_price' => 999.00]);
        $this->assertSame('450.00', $booking->fresh()->service_base_price_snapshot);

        // Attachment stored on private local disk and hidden in serialization
        $att = BookingAttachment::query()->where('booking_id', $booking->id)->firstOrFail();
        Storage::disk('local')->assertExists($att->file_path);
        $this->assertArrayNotHasKey('file_path', $att->toArray());

        // Customer 2 cannot view or cancel Customer 1's booking
        Sanctum::actingAs($customer2, ['customer']);
        $this->getJson("/api/v1/customer/bookings/{$booking->id}")->assertForbidden();
        $this->postJson("/api/v1/customer/bookings/{$booking->id}/cancel", ['reason' => 'Not mine'])->assertForbidden();
    }

    public function test_mistri_accept_customer_confirm_start_complete_and_ownership(): void
    {
        $cat = ServiceCategory::create(['name' => 'AC', 'slug' => 'ac', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'AC Service', 'slug' => 'ac-service', 'pricing_type' => 'fixed', 'base_price' => 500, 'is_active' => true]);
        $customer = $this->createCustomer('Cust Flow', '+919800003001');
        $mistri1 = $this->createMistri('Mistri 1', '+919800004001', 'MST-F1', MistriVerificationStatus::Verified, [$cat->id]);
        $mistri2 = $this->createMistri('Mistri 2', '+919800004002', 'MST-F2', MistriVerificationStatus::Verified, [$cat->id]);

        $booking = app(BookingService::class)->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri1->id,
            'service_area_id' => $mistri1->mistriProfile->serviceAreas()->value('service_areas.id'),
            'scheduled_date' => CarbonImmutable::now('Asia/Kolkata')->addDays(1)->toDateString(),
            'scheduled_time' => '11:00',
            'address_line' => 'Salt Lake',
            'problem_description' => 'AC cooling low',
        ]);

        // Mistri 2 cannot view or accept Mistri 1's booking
        Sanctum::actingAs($mistri2, ['mistri']);
        $this->getJson("/api/v1/mistri/bookings/{$booking->id}")->assertForbidden();
        $this->postJson("/api/v1/mistri/bookings/{$booking->id}/accept")->assertForbidden();

        // Mistri 1 cannot start before accepting/confirming
        Sanctum::actingAs($mistri1, ['mistri']);
        $this->postJson("/api/v1/mistri/bookings/{$booking->id}/start")->assertUnprocessable();

        // Mistri 1 accepts -> automatically 'confirmed' (no second customer confirmation needed)
        $this->postJson("/api/v1/mistri/bookings/{$booking->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        // Mistri starts -> in_progress, then completes -> completed
        $this->postJson("/api/v1/mistri/bookings/{$booking->id}/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->postJson("/api/v1/mistri/bookings/{$booking->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame(1, $mistri1->mistriProfile->fresh()->total_jobs_completed);
        $this->assertDatabaseHas('activity_logs', ['action' => 'booking.completed', 'subject_id' => $booking->id]);
    }

    public function test_expired_booking_cannot_be_accepted_and_scheduler_is_idempotent(): void
    {
        $cat = ServiceCategory::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Deep Clean', 'slug' => 'deep-clean', 'pricing_type' => 'fixed', 'base_price' => 800, 'is_active' => true]);
        $customer = $this->createCustomer('Cust Exp', '+919800005001');
        $mistri = $this->createMistri('Mistri Exp', '+919800006001', 'MST-EXP', MistriVerificationStatus::Verified, [$cat->id]);

        $booking = app(BookingService::class)->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $mistri->mistriProfile->serviceAreas()->value('service_areas.id'),
            'scheduled_date' => CarbonImmutable::now('Asia/Kolkata')->addDays(1)->toDateString(),
            'scheduled_time' => '13:00',
            'address_line' => 'Park Street',
            'problem_description' => 'Kitchen cleaning',
        ]);

        // Force past expiry
        $booking->forceFill(['request_expires_at' => now()->subMinutes(5)])->save();

        // Scheduler expires it once, idempotent on second run
        $this->artisan('bookings:expire-pending')->assertSuccessful();
        $this->assertSame(BookingStatus::Expired, $booking->fresh()->status);
        $this->artisan('bookings:expire-pending')->assertSuccessful();
        $this->assertSame(1, $booking->statusHistories()->where('to_status', 'expired')->count());

        // Mistri cannot accept expired booking
        Sanctum::actingAs($mistri, ['mistri']);
        $this->postJson("/api/v1/mistri/bookings/{$booking->id}/accept")->assertUnprocessable();
    }

    public function test_admin_permissions_consent_reassignment_and_livewire_views(): void
    {
        $cat = ServiceCategory::create(['name' => 'Carpentry', 'slug' => 'carpentry', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Door Fix', 'slug' => 'door-fix', 'pricing_type' => 'fixed', 'base_price' => 350, 'is_active' => true]);
        $customer = $this->createCustomer('Cust Admin', '+919800007001');
        $mistri1 = $this->createMistri('Mistri A', '+919800008001', 'MST-A1', MistriVerificationStatus::Verified, [$cat->id]);
        $mistri2 = $this->createMistri('Mistri B', '+919800008002', 'MST-B9', MistriVerificationStatus::Verified, [$cat->id]);

        $booking = app(BookingService::class)->createBooking($customer, [
            'service_id' => $service->id,
            'mistri_id' => $mistri1->id,
            'service_area_id' => $mistri1->mistriProfile->serviceAreas()->value('service_areas.id'),
            'scheduled_date' => CarbonImmutable::now('Asia/Kolkata')->addDays(2)->toDateString(),
            'scheduled_time' => '15:00',
            'address_line' => 'Ballygunge',
            'problem_description' => 'Door hinge broken',
        ]);

        // Mistri 1 rejects
        app(BookingService::class)->rejectBooking($mistri1, $booking->id, 'Busy at that hour');

        $admin = User::create([
            'name' => 'Ops Admin',
            'email' => 'ops.booking@example.test',
            'email_verified_at' => now(),
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $admin->assignRole('admin');

        // Customer cannot access admin booking routes
        $this->actingAs($customer, 'web')->get('/admin/bookings')->assertForbidden();

        // Admin views index, details, and assignments
        Livewire::actingAs($admin)
            ->test(BookingsIndex::class)
            ->assertSee($booking->booking_number);

        Livewire::actingAs($admin)
            ->test(Assignments::class)
            ->assertSee($booking->booking_number);

        // Reassignment WITHOUT consent fails validation
        Livewire::actingAs($admin)
            ->test(BookingsShow::class, ['bookingId' => $booking->id])
            ->call('openReassignModal')
            ->set('newMistriId', (string) $mistri2->id)
            ->set('customerConsentRecorded', false)
            ->call('reassignBooking')
            ->assertHasErrors(['customerConsentRecorded', 'consentMethod']);

        // Reassignment WITH recorded customer consent succeeds -> resets to pending for Mistri 2
        Livewire::actingAs($admin)
            ->test(BookingsShow::class, ['bookingId' => $booking->id])
            ->call('openReassignModal')
            ->set('newMistriId', (string) $mistri2->id)
            ->set('customerConsentRecorded', true)
            ->set('consentMethod', 'phone_call')
            ->set('consentNotes', 'Customer approved Mistri B')
            ->call('reassignBooking')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame($mistri2->id, $booking->mistri_id);
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertDatabaseHas('booking_reassignments', [
            'booking_id' => $booking->id,
            'to_mistri_id' => $mistri2->id,
            'customer_consent_recorded' => 1,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'booking.reassigned', 'subject_id' => $booking->id]);
    }

    private function createCustomer(string $name, string $phone): User
    {
        $user = User::create(['name' => $name, 'phone' => $phone, 'status' => UserStatus::Active]);
        $user->assignRole('customer');
        CustomerProfile::create(['user_id' => $user->id]);

        return $user;
    }

    /**
     * @param  list<int>  $categoryIds
     */
    private function createMistri(string $name, string $phone, string $code, MistriVerificationStatus $status, array $categoryIds): User
    {
        $user = User::create(['name' => $name, 'phone' => $phone, 'status' => UserStatus::Active]);
        $user->assignRole('mistri');
        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => $code,
            'verification_status' => $status,
        ]);
        foreach ($categoryIds as $cid) {
            $profile->categories()->attach($cid, ['is_active' => true]);
        }

        $city = \App\Models\City::firstOrCreate(['slug' => 'kolkata-p27'], ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = \App\Models\ServiceArea::firstOrCreate(['pincode' => '700091', 'city_id' => $city->id], ['name' => 'Salt Lake', 'is_active' => true]);
        $profile->serviceAreas()->syncWithoutDetaching([$area->id => ['is_primary' => true]]);

        for ($day = 0; $day <= 6; $day++) {
            \App\Models\MistriAvailability::firstOrCreate(
                ['mistri_profile_id' => $profile->id, 'day_of_week' => $day],
                ['start_time' => '09:00:00', 'end_time' => '21:00:00', 'is_active' => true]
            );
        }

        return $user;
    }
}
