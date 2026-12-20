<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Services\Categories as AdminCategories;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\OfficialServiceCatalogueSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OfficialCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_official_14_categories_and_55_subcategories_seed_idempotently_with_unique_slugs(): void
    {
        $seeder = new OfficialServiceCatalogueSeeder();
        $first = $seeder->syncCatalogue(false);

        $this->assertSame(14, $first['categories_created']);
        $this->assertSame(55, $first['subcategories_created']);
        $this->assertSame(14, ServiceCategory::query()->whereNull('parent_id')->count());
        $this->assertSame(55, ServiceCategory::query()->whereNotNull('parent_id')->count());
        $this->assertSame(55, Skill::query()->count());

        // Newly seeded categories are NOT auto-activated
        $this->assertSame(0, ServiceCategory::query()->whereNull('parent_id')->where('is_active', true)->count());

        // Verify unique slugs across all 69 records
        $slugs = ServiceCategory::query()->pluck('slug');
        $this->assertSame(69, $slugs->unique()->count());

        // Verify Patient Care & Pest Control domain rules in descriptions
        $patientCare = ServiceCategory::query()->where('slug', 'patient-care-attendant')->firstOrFail();
        $this->assertStringContainsString('not licensed doctors', strtolower((string) $patientCare->description));

        $pestControl = ServiceCategory::query()->where('slug', 'pest-control-service')->firstOrFail();
        $this->assertStringContainsString('safety-trained', strtolower((string) $pestControl->description));

        // Verify every main category icon_path exists in public/
        foreach (ServiceCategory::query()->whereNull('parent_id')->get() as $cat) {
            $this->assertNotNull($cat->icon_path);
            $this->assertFileExists(public_path($cat->icon_path));
        }

        // Idempotent second run creates 0 duplicates and preserves existing services & bookings
        $elec = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        $elec->update(['is_active' => true]);
        $sub = $elec->children()->firstOrFail();
        $sub->update(['is_active' => true]);

        $service = Service::create([
            'category_id' => $elec->id,
            'subcategory_id' => $sub->id,
            'name' => 'Modular Switch Replacement',
            'slug' => 'modular-switch-replacement',
            'pricing_type' => 'fixed',
            'base_price' => 249.00,
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['status' => UserStatus::Active]);
        $mistriUser = User::factory()->create(['status' => UserStatus::Active]);
        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'is_active' => true]);
        $booking = Booking::create([
            'booking_number' => 'MD-CAT-001',
            'customer_id' => $customer->id,
            'mistri_id' => $mistriUser->id,
            'service_id' => $service->id,
            'service_area_id' => $area->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00:00',
            'address_snapshot' => ['address_line_1' => 'Salt Lake Sector V'],
            'problem_description' => 'Switch replacement needed.',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 249.00,
            'estimated_total_snapshot' => 249.00,
            'request_expires_at' => now()->addMinutes(30),
            'status' => 'pending',
        ]);

        $second = $seeder->syncCatalogue(false);
        $this->assertSame(0, $second['categories_created']);
        $this->assertSame(0, $second['subcategories_created']);
        $this->assertSame(14, ServiceCategory::query()->whereNull('parent_id')->count());
        $this->assertSame(55, ServiceCategory::query()->whereNotNull('parent_id')->count());

        // Existing active flag, service price, and booking remain intact
        $this->assertTrue($elec->fresh()->is_active);
        $this->assertSame('249.00', $service->fresh()->base_price);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'booking_number' => 'MD-CAT-001']);
    }

    public function test_admin_can_crud_category_and_upload_image_up_to_5mb(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $file = UploadedFile::fake()->image('electrical-banner.webp', 400, 300);

        Livewire::actingAs($admin)
            ->test(AdminCategories::class)
            ->call('openCreate')
            ->set('name', 'Custom Smart Home')
            ->set('description', 'Smart locks and home automation.')
            ->set('sort_order', 20)
            ->set('is_active', true)
            ->set('image', $file)
            ->call('save')
            ->assertHasNoErrors();

        $cat = ServiceCategory::query()->where('slug', 'custom-smart-home')->firstOrFail();
        $this->assertNotNull($cat->icon_path);
        Storage::disk('public')->assertExists($cat->icon_path);

        // Edit and update sort_order + description
        Livewire::actingAs($admin)
            ->test(AdminCategories::class)
            ->call('openEdit', $cat->id)
            ->set('sort_order', 25)
            ->set('is_active', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($cat->fresh()->is_active);
        $this->assertSame(25, $cat->fresh()->sort_order);
    }

    public function test_strict_6_rule_homepage_category_visibility(): void
    {
        (new OfficialServiceCatalogueSeeder())->syncCatalogue(false);

        $elec = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        $plumb = ServiceCategory::query()->where('slug', 'plumbing-service')->firstOrFail();
        $ac = ServiceCategory::query()->where('slug', 'ac-service-repair')->firstOrFail();

        $kolkata = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $howrah = City::create(['name' => 'Howrah', 'state' => 'West Bengal', 'slug' => 'howrah', 'is_active' => true]);

        $kolkataArea = ServiceArea::create(['city_id' => $kolkata->id, 'name' => 'Salt Lake', 'is_active' => true]);
        $inactiveArea = ServiceArea::create(['city_id' => $howrah->id, 'name' => 'Shibpur', 'is_active' => false]);

        // Create active services for Electrical & Plumbing, inactive service for AC
        $elecService = Service::create([
            'category_id' => $elec->id,
            'name' => 'Ceiling Fan Installation',
            'slug' => 'ceiling-fan-installation',
            'pricing_type' => 'fixed',
            'base_price' => 299.00,
            'is_active' => true,
        ]);
        Service::create([
            'category_id' => $plumb->id,
            'name' => 'Tap Leakage Fix',
            'slug' => 'tap-leakage-fix',
            'pricing_type' => 'fixed',
            'base_price' => 199.00,
            'is_active' => true,
        ]);
        Service::create([
            'category_id' => $ac->id,
            'name' => 'AC Foam Wash',
            'slug' => 'ac-foam-wash',
            'pricing_type' => 'fixed',
            'base_price' => 599.00,
            'is_active' => false, // deactivated service!
        ]);

        // Activate categories in Admin
        $elec->update(['is_active' => true]);
        $plumb->update(['is_active' => true]);
        $ac->update(['is_active' => true]);

        // 1. Category without any Mistri is HIDDEN
        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')
            ->assertOk()
            ->assertDontSee('Electrical Service')
            ->assertDontSee('Plumbing Service')
            ->assertDontSee('AC Service &amp; Repair', false);

        // 2. Unverified Mistri with Electrical + active area does NOT make Electrical visible
        $unverifiedUser = User::factory()->create(['status' => UserStatus::Active]);
        $unverifiedMistri = MistriProfile::create([
            'user_id' => $unverifiedUser->id,
            'provider_code' => 'MD-UNV-01',
            'verification_status' => MistriVerificationStatus::Pending->value,
            'is_available' => true,
        ]);
        $unverifiedMistri->categories()->attach($elec->id, ['is_active' => true]);
        $unverifiedMistri->serviceAreas()->attach($kolkataArea->id, ['radius_km' => 10, 'is_primary' => true]);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')->assertOk()->assertDontSee('Electrical Service');

        // 3. Verified Mistri with Plumbing skill does NOT make Electrical visible (wrong skill)
        //    and with only inactive service area does NOT make Plumbing visible
        $verifiedUser = User::factory()->create(['status' => UserStatus::Active]);
        $verifiedMistri = MistriProfile::create([
            'user_id' => $verifiedUser->id,
            'provider_code' => 'MD-VER-01',
            'verification_status' => MistriVerificationStatus::Verified->value,
            'is_available' => true,
        ]);
        $verifiedMistri->categories()->attach($plumb->id, ['is_active' => true]);
        $verifiedMistri->serviceAreas()->attach($inactiveArea->id, ['radius_km' => 10, 'is_primary' => true]);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')
            ->assertOk()
            ->assertDontSee('Electrical Service')
            ->assertDontSee('Plumbing Service');

        // 4. Attach active Kolkata service area -> Plumbing becomes VISIBLE, Electrical & AC stay HIDDEN
        $verifiedMistri->serviceAreas()->attach($kolkataArea->id, ['radius_km' => 10, 'is_primary' => true]);
        // Also attach AC skill to test rule #6 (deactivated service keeps AC hidden!)
        $verifiedMistri->categories()->attach($ac->id, ['is_active' => true]);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')
            ->assertOk()
            ->assertSee('Plumbing Service')
            ->assertDontSee('Electrical Service')
            ->assertDontSee('AC Service &amp; Repair', false);

        // 5. Location-aware filtering: ?city=Howrah hides Plumbing (no active Mistri in Howrah), ?city=Kolkata shows Plumbing
        $this->get('/?city=Howrah')->assertOk()->assertDontSee('Plumbing Service');
        $this->get('/?city=Kolkata')->assertOk()->assertSee('Plumbing Service');

        // 6. Deactivating Plumbing category hides it immediately
        $plumb->update(['is_active' => false]);
        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')->assertOk()->assertDontSee('Plumbing Service');

        // 7. Re-enable Plumbing and also verify Electrical via Skill assignment + ordering (Electrical sort_order 1 before Plumbing sort_order 2)
        $plumb->update(['is_active' => true]);
        $elecSkill = Skill::query()->where('service_category_id', $elec->id)->firstOrFail();
        $verifiedMistri->skills()->attach($elecSkill->id, ['proficiency_level' => 'expert', 'experience_years' => 4, 'is_verified_claim' => true]);

        $html = $this->get('/')->assertOk()->getContent();
        $elecPos = strpos($html, 'Electrical Service');
        $plumbPos = strpos($html, 'Plumbing Service');
        $this->assertNotFalse($elecPos);
        $this->assertNotFalse($plumbPos);
        $this->assertLessThan($plumbPos, $elecPos);

        // 8. Deactivating the only Electrical service hides Electrical immediately
        $elecService->update(['is_active' => false]);
        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')
            ->assertOk()
            ->assertDontSee('Electrical Service')
            ->assertSee('Plumbing Service');
    }
}
