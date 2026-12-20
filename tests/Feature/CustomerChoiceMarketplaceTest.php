<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Livewire\Mistri\Dashboard as MistriDashboard;
use App\Livewire\Website\AvailableMistris;
use App\Livewire\Website\BookMistri;
use App\Models\Booking;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\OfficialServiceCatalogueSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerChoiceMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_entry_paths_eligibility_engine_and_public_mistri_profile(): void
    {
        (new OfficialServiceCatalogueSeeder())->syncCatalogue(false);

        $plumbing = ServiceCategory::query()->where('slug', 'plumbing-service')->firstOrFail();
        $plumbing->update(['is_active' => true]);
        $plumbing->children()->update(['is_active' => true]);

        $tapsSub = $plumbing->children()->where('name', 'Taps & Mixers')->firstOrFail();
        $drainSub = $plumbing->children()->where('name', 'Drainage & Blockage')->firstOrFail();

        $tapsSkill = Skill::query()->where('service_category_id', $plumbing->id)->where('name', 'Taps & Mixers')->firstOrFail();
        $drainSkill = Skill::query()->where('service_category_id', $plumbing->id)->where('name', 'Drainage & Blockage')->firstOrFail();

        $service = Service::create([
            'category_id' => $plumbing->id,
            'subcategory_id' => $tapsSub->id,
            'name' => 'Wall Mixer Replacement',
            'slug' => 'wall-mixer-replacement',
            'short_description' => 'Replace leaky wall mixer.',
            'pricing_type' => 'fixed',
            'base_price' => 449.00,
            'inspection_fee' => 99.00,
            'is_active' => true,
        ]);

        $kolkata = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $howrah = City::create(['name' => 'Howrah', 'state' => 'West Bengal', 'slug' => 'howrah', 'is_active' => true]);
        $kolkataArea = ServiceArea::create(['city_id' => $kolkata->id, 'name' => 'Salt Lake', 'is_active' => true]);
        $howrahArea = ServiceArea::create(['city_id' => $howrah->id, 'name' => 'Shibpur', 'is_active' => true]);

        // 1. Eligible verified Mistri in Kolkata with Taps & Mixers skill
        $eligible = $this->createMistri('Arjun Eligible', '+919111100001', 'arjun@test.local', 'MD-ELIG-01', MistriVerificationStatus::Verified, UserStatus::Active, true, $plumbing->id, $tapsSkill->id, $kolkataArea->id);
        // 2. Unverified Mistri
        $this->createMistri('Ravi Unverified', '+919111100002', 'ravi@test.local', 'MD-UNV-02', MistriVerificationStatus::Pending, UserStatus::Active, true, $plumbing->id, $tapsSkill->id, $kolkataArea->id);
        // 3. Suspended Mistri
        $this->createMistri('Suman Suspended', '+919111100003', 'suman@test.local', 'MD-SUS-03', MistriVerificationStatus::Verified, UserStatus::Suspended, true, $plumbing->id, $tapsSkill->id, $kolkataArea->id);
        // 4. Wrong-skill Plumbing Mistri (Drainage skill only, no Taps & Mixers skill)
        $this->createMistri('Bikash WrongSkill', '+919111100004', 'bikash@test.local', 'MD-SKL-04', MistriVerificationStatus::Verified, UserStatus::Active, true, $plumbing->id, $drainSkill->id, $kolkataArea->id);
        // 5. Out-of-area Mistri (Howrah only)
        $this->createMistri('Deepak OutOfArea', '+919111100005', 'deepak@test.local', 'MD-OUT-05', MistriVerificationStatus::Verified, UserStatus::Active, true, $plumbing->id, $tapsSkill->id, $howrahArea->id);
        // 6. Unavailable Mistri
        $this->createMistri('Kiran Unavailable', '+919111100006', 'kiran@test.local', 'MD-UNA-06', MistriVerificationStatus::Verified, UserStatus::Active, false, $plumbing->id, $tapsSkill->id, $kolkataArea->id);

        // Path A (Homepage) & Path B (Category Page -> Service -> /services/{slug}/mistris)
        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')
            ->assertOk()
            ->assertSee('/services/wall-mixer-replacement/mistris');

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/services/plumbing-service')
            ->assertOk()
            ->assertSee('Plumbing Service')
            ->assertSee('/services/wall-mixer-replacement/mistris');

        // Available Mistris page shows ONLY eligible Mistris in Kolkata when filtered by Kolkata
        Livewire::test(AvailableMistris::class, ['service' => $service])
            ->set('city', 'Kolkata')
            ->assertSee('Arjun Eligible')
            ->assertDontSee('Ravi Unverified')
            ->assertDontSee('Suman Suspended')
            ->assertDontSee('Bikash WrongSkill')
            ->assertDontSee('Deepak OutOfArea')
            ->assertSee('Kiran Unavailable')
            ->assertSee('Currently Paused');

        // Public API endpoint returns the same strict eligibility
        $this->getJson("/api/v1/services/{$service->id}/mistris?city=Kolkata")
            ->assertOk()
            ->assertSee('Arjun Eligible')
            ->assertDontSee('Bikash WrongSkill')
            ->assertDontSee('Deepak OutOfArea');

        // Public Mistri Profile hides private phone/email and shows skills + Book This Mistri CTA
        $this->get('/mistris/MD-ELIG-01?service=wall-mixer-replacement')
            ->assertOk()
            ->assertSee('Arjun Eligible')
            ->assertSee('Taps &amp; Mixers', false)
            ->assertSee('Book This Mistri')
            ->assertDontSee('+919111100001')
            ->assertDontSee('arjun@test.local');
    }

    public function test_customer_choice_booking_double_booking_guard_and_dashboards(): void
    {
        (new OfficialServiceCatalogueSeeder())->syncCatalogue(false);

        $elec = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        $elec->update(['is_active' => true]);
        $elec->children()->update(['is_active' => true]);
        $sub = $elec->children()->firstOrFail();
        $skill = Skill::query()->where('service_category_id', $elec->id)->where('name', $sub->name)->firstOrFail();

        $service = Service::create([
            'category_id' => $elec->id,
            'subcategory_id' => $sub->id,
            'name' => 'Switchboard Fitting',
            'slug' => 'switchboard-fitting',
            'pricing_type' => 'fixed',
            'base_price' => 499.00,
            'inspection_fee' => 99.00,
            'is_active' => true,
        ]);

        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'is_active' => true]);

        $mistri1 = $this->createMistri('Suresh Mistri', '+919222200001', 'suresh@test.local', 'MD-ELEC-01', MistriVerificationStatus::Verified, UserStatus::Active, true, $elec->id, $skill->id, $area->id);
        $mistri2 = $this->createMistri('Mahesh Mistri', '+919222200002', 'mahesh@test.local', 'MD-ELEC-02', MistriVerificationStatus::Verified, UserStatus::Active, true, $elec->id, $skill->id, $area->id);

        $customer1 = User::factory()->create(['name' => 'Ananya Customer', 'phone' => '+919333300001', 'status' => UserStatus::Active]);
        $customer1->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer1->id]);

        $customer2 = User::factory()->create(['name' => 'Other Customer', 'phone' => '+919333300002', 'status' => UserStatus::Active]);
        $customer2->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer2->id]);

        $profile1 = $mistri1->mistriProfile;
        $date = now('Asia/Kolkata')->addDays(2)->toDateString();

        // Customer 1 books Suresh Mistri via BookMistri Livewire
        Livewire::actingAs($customer1)
            ->test(BookMistri::class, ['service' => $service, 'profile' => $profile1])
            ->set('service_area_id', (string) $area->id)
            ->set('scheduled_date', $date)
            ->set('scheduled_time', '11:00')
            ->set('address_line', 'Block A, Salt Lake')
            ->set('problem_description', 'Need 8-module switchboard fitted')
            ->call('submitBooking')
            ->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame($customer1->id, $booking->customer_id);
        $this->assertSame($mistri1->id, $booking->mistri_id);
        $this->assertSame($service->id, $booking->service_id);
        $this->assertSame('598.00', $booking->estimated_total_snapshot);
        $this->assertSame(BookingStatus::Pending, $booking->status);

        // Unauthorized customer cannot view Customer 1's booking detail page
        $this->actingAs($customer2)->get("/customer/bookings/{$booking->id}")->assertForbidden();

        // Double booking same Mistri at the same date & time is blocked
        Livewire::actingAs($customer2)
            ->test(BookMistri::class, ['service' => $service, 'profile' => $profile1])
            ->set('service_area_id', (string) $area->id)
            ->set('scheduled_date', $date)
            ->set('scheduled_time', '11:00')
            ->set('address_line', 'Block B, Salt Lake')
            ->set('problem_description', 'Another switchboard')
            ->call('submitBooking')
            ->assertHasErrors(['scheduled_time']);

        // Mistri rejects booking with reason -> NOT silently reassigned to Mahesh Mistri
        Livewire::actingAs($mistri1)
            ->test(MistriDashboard::class)
            ->assertSee('Switchboard Fitting')
            ->call('openReject', $booking->id)
            ->set('rejectionReason', 'Prior urgent emergency repair')
            ->call('rejectBooking')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::Rejected, $booking->status);
        $this->assertSame($mistri1->id, $booking->mistri_id);

        // Customer Dashboard shows rejected reason and link to choose another Mistri
        Livewire::actingAs($customer1)
            ->test(CustomerDashboard::class)
            ->assertSee('Suresh Mistri')
            ->assertSee('Prior urgent emergency repair')
            ->assertSee('Choose Another Mistri');
    }

    private function createMistri(
        string $name,
        string $phone,
        string $email,
        string $code,
        MistriVerificationStatus $verification,
        UserStatus $status,
        bool $isAvailable,
        int $categoryId,
        int $skillId,
        int $areaId,
    ): User {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'status' => $status,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => $code,
            'verification_status' => $verification->value,
            'verified_at' => $verification === MistriVerificationStatus::Verified ? now() : null,
            'is_available' => $isAvailable,
            'experience_years' => 5,
            'avg_rating' => 4.8,
            'total_reviews' => 12,
        ]);

        $profile->categories()->attach($categoryId, ['is_active' => true]);
        $profile->skills()->attach($skillId, ['proficiency_level' => 'expert', 'experience_years' => 5, 'is_verified_claim' => true]);
        $profile->serviceAreas()->attach($areaId, ['radius_km' => 10, 'is_primary' => true]);

        return $user;
    }
}
