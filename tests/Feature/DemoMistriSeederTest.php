<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserStatus;
use App\Livewire\Website\AllCategories;
use App\Livewire\Website\CategoryDetails;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Database\Seeders\DemoMistriSeeder;
use Database\Seeders\OfficialServiceCatalogueSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DemoMistriSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_demo_mistri_seeder_refuses_to_run_in_production(): void
    {
        $originalEnv = app()->environment();
        app()->instance('env', 'production');

        try {
            $this->expectException(RuntimeException::class);
            (new DemoMistriSeeder())->run();
        } finally {
            app()->instance('env', $originalEnv);
        }
    }

    public function test_demo_mistri_seeder_is_idempotent_and_shows_all_14_categories_on_homepage(): void
    {
        (new DemoMistriSeeder())->run();
        (new DemoMistriSeeder())->run();

        $this->assertSame(14, ServiceCategory::query()->whereNull('parent_id')->where('is_active', true)->count());
        $this->assertSame(55, ServiceCategory::query()->whereNotNull('parent_id')->where('is_active', true)->count());
        $this->assertSame(28, MistriProfile::query()->where('provider_code', 'like', 'DEMO-%')->count());
        $this->assertSame(14, Service::query()->where('is_active', true)->count());

        $catalog = app(ServiceCatalogService::class);
        $eligible = $catalog->eligibleHomepageCategories();
        $this->assertCount(14, $eligible);

        $response = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')->assertOk()
            ->assertSee('cat-carousel-track')
            ->assertSee('cat-carousel-prev')
            ->assertSee('cat-carousel-next')
            ->assertSee('cat-carousel-dots')
            ->assertSee('More Services');

        // First 7 eligible categories appear in the Homepage carousel and link directly to /services/{slug} (no /services?category= detour)
        $definitions = OfficialServiceCatalogueSeeder::definition();
        foreach (array_slice($definitions, 0, 7) as $def) {
            $response->assertSee($def['name']);
            $response->assertSee('/services/'.$def['slug']);
            $response->assertDontSee('/services?category=');
        }
        // Remaining eligible categories appear in the mobile "Explore More Categories" section
        $response->assertSee('Explore More Categories');
        foreach (array_slice($definitions, 7, 4) as $def) {
            $response->assertSee($def['name']);
        }

        // All Service Categories page (/services) shows all 14 eligible categories, breadcrumb, and support banner
        $allCatsResponse = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/services')->assertOk()
            ->assertSee('All Service Categories')
            ->assertSee('Explore All Service')
            ->assertSee('Not sure what you need?')
            ->assertSee('Get Help Now');

        foreach ($definitions as $def) {
            $allCatsResponse->assertSee($def['name']);
        }

        // Dynamic search on /services matches both Main Category and Subcategory names
        Livewire::test(AllCategories::class)
            ->set('city', 'Kolkata')
            ->set('search', 'Cockroach')
            ->assertSee('Pest Control Service')
            ->assertDontSee('Electrical Service')
            ->set('search', 'Plumbing')
            ->assertSee('Plumbing Service');

        // Category link (/services/{slug}) opens its Category Page (not Available Mistris redirect)
        $this->get('/services/electrical-service')
            ->assertOk()
            ->assertSee('Electrical Service')
            ->assertSee('Subcategories');

        // City filtering: Kolkata has first 7 + More Services, unserved city has 0
        $this->get('/?city=Kolkata')->assertOk()->assertSee('Electrical Service')->assertSee('More Services');
        $this->get('/?city=Delhi')->assertOk()->assertDontSee('Electrical Service')->assertDontSee('More Services');

        // Deactivating both Demo Mistris for Electrical hides Electrical and pulls category #8 (Painting Service) into the 7th slot
        $elec = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        MistriProfile::query()
            ->whereHas('categories', fn ($q) => $q->where('service_categories.id', $elec->id))
            ->update(['is_available' => false]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Electrical Service')
            ->assertSee('Plumbing Service')
            ->assertSee('Painting Service');

        // Deactivating the ServiceArea hides all categories
        ServiceArea::query()->update(['is_active' => false]);
        $this->get('/')->assertOk()->assertDontSee('Plumbing Service')->assertDontSee('More Services');
    }

    public function test_demo_mistris_support_customer_booking_creation_eligibility_and_status_updates(): void
    {
        (new DemoMistriSeeder())->run();

        $customer = User::factory()->create(['status' => UserStatus::Active]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $elec = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        $elecService = Service::query()->where('category_id', $elec->id)->where('is_active', true)->firstOrFail();

        $eligibleMistri = User::query()->where('email', 'demo.mistri.01.1@test.mistrida.local')->firstOrFail();
        $wrongCatMistri = User::query()->where('email', 'demo.mistri.02.1@test.mistrida.local')->firstOrFail();

        Sanctum::actingAs($customer, ['customer']);
        $futureDate = now()->addDays(2)->toDateString();

        $areaId = \App\Models\ServiceArea::query()->where('is_active', true)->value('id');
        // Eligible Mistri discovery returns Electrical Demo Mistris and excludes Plumbing Demo Mistris
        $this->getJson("/api/v1/customer/services/{$elecService->id}/eligible-mistris?service_area_id={$areaId}")
            ->assertOk()
            ->assertSee($eligibleMistri->name)
            ->assertDontSee($wrongCatMistri->name);

        // Wrong category Demo Mistri must be rejected
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $elecService->id,
            'mistri_id' => $wrongCatMistri->id,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Salt Lake Sector V, Kolkata',
            'problem_description' => 'Switchboard repair',
        ])->assertUnprocessable();

        // Eligible Demo Mistri succeeds
        $createRes = $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $elecService->id,
            'mistri_id' => $eligibleMistri->id,
            'service_area_id' => $eligibleMistri->mistriProfile->serviceAreas()->value('service_areas.id'),
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Salt Lake Sector V, Kolkata',
            'problem_description' => 'Switchboard repair',
        ])->assertCreated();

        $bookingId = (int) $createRes->json('data.id');
        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'customer_id' => $customer->id,
            'mistri_id' => $eligibleMistri->id,
            'status' => BookingStatus::Pending->value,
        ]);

        // Mistri accepts the booking
        Sanctum::actingAs($eligibleMistri, ['mistri']);
        $this->postJson("/api/v1/mistri/bookings/{$bookingId}/accept")
            ->assertOk();

        $this->assertSame(BookingStatus::Confirmed, Booking::findOrFail($bookingId)->status);
    }

    public function test_individual_category_details_page_works_dynamically_for_all_14_categories(): void
    {
        (new DemoMistriSeeder())->run();

        // 1 & 2. All 14 Main Categories (including Cook Service and Electrical Service) open their Category Page
        foreach (OfficialServiceCatalogueSeeder::definition() as $def) {
            $this->get('/services/'.$def['slug'])
                ->assertOk()
                ->assertSee($def['name'])
                ->assertSee('Subcategories')
                ->assertSee($def['subcategories'][0]['name']);
        }

        // 3, 4, 5, 6. Cook Service subcategory switching stays on Category Page, and each service opens ONLY its own Mistri Listing
        $cook = ServiceCategory::query()->where('slug', 'cook-service')->firstOrFail();
        $dailySub = $cook->children()->where('name', 'Daily Home Cook')->firstOrFail();
        $partySub = $cook->children()->where('name', 'Party & Event Cook')->firstOrFail();

        $dailyService = Service::query()->where('category_id', $cook->id)->where('subcategory_id', $dailySub->id)->firstOrFail();
        $partyService = Service::create([
            'category_id' => $cook->id,
            'subcategory_id' => $partySub->id,
            'name' => 'House Party Chef Service',
            'slug' => 'house-party-chef-service',
            'pricing_type' => 'fixed',
            'base_price' => 1499.00,
            'is_active' => true,
        ]);

        $kolkataCity = \App\Models\City::query()->whereRaw('LOWER(name) = ?', ['kolkata'])->first();
        $viewer = User::factory()->create(['status' => 'active', 'preferred_city_id' => $kolkataCity?->id, 'preferred_location_label' => 'Kolkata']);
        $viewer->assignRole('customer');
        $this->actingAs($viewer);

        // Give Cook Mistri 1 a Mistri-specific price for Daily Home Cook, and leave Party Service without Mistri price
        Livewire::test(CategoryDetails::class, ['category' => $cook])
            ->assertSee('Services in Daily Home Cook')
            ->assertSee($dailyService->name)
            ->assertDontSee($partyService->name)
            ->assertSee('/services/'.$dailyService->slug.'/mistris')
            ->call('selectSubcategory', $partySub->id)
            ->assertSee('Services in Party &amp; Event Cook', false)
            ->assertSee($partyService->name)
            ->assertSee('Pricing by Mistri')
            ->assertDontSee('1,499')
            ->assertSee('/services/'.$partyService->slug.'/mistris');

        $this->get('/services/'.$dailyService->slug.'/mistris')
            ->assertOk()
            ->assertSee('Available Professionals for '.$dailyService->name)
            ->assertDontSee($partyService->name);

        $this->get('/services/'.$partyService->slug.'/mistris')
            ->assertOk()
            ->assertSee('Available Professionals for '.$partyService->name)
            ->assertDontSee($dailyService->name);
    }

    public function test_single_service_details_page_renders_dynamically_across_categories(): void
    {
        (new DemoMistriSeeder())->run();

        // Verify Plumbing, Electrical, AC, and Cleaning seeded services render dynamically
        $targetSlugs = [
            'plumbing-service',
            'electrical-service',
            'ac-service-repair',
            'cleaning-service',
        ];

        foreach ($targetSlugs as $catSlug) {
            $category = ServiceCategory::query()->where('slug', $catSlug)->firstOrFail();
            $service = Service::query()->where('category_id', $category->id)->where('is_active', true)->firstOrFail();

            $this->get('/services/'.$service->slug)
                ->assertOk()
                ->assertSee($service->name)
                ->assertSee($category->name)
                ->assertSee('Service Price')
                ->assertSee('How It Works')
                ->assertSee('Book Service')
                ->assertSee('Mistri Assignment')
                ->assertSee('Service at Home')
                ->assertSee('Completion &amp; Feedback', false)
                ->assertSee('Book Now')
                ->assertSee("/services/{$service->slug}/mistris");
        }

        // Verify Related Services, Gallery Thumbnails, and Inspection Fee on a Plumbing service
        $plumbing = ServiceCategory::query()->where('slug', 'plumbing-service')->firstOrFail();
        $plumbingSub = $plumbing->children()->firstOrFail();
        $tapService = Service::create([
            'category_id' => $plumbing->id,
            'subcategory_id' => $plumbingSub->id,
            'name' => 'Premium Mixer Installation',
            'slug' => 'premium-mixer-installation',
            'short_description' => 'Wall mixer fitting and leak check.',
            'description' => "Leakage inspection\nWall mixer mounting",
            'pricing_type' => 'fixed',
            'base_price' => 549.00,
            'inspection_fee' => 79.00,
            'estimated_duration_mins' => 45,
            'warranty_days' => 30,
            'gallery_paths' => ['images/website/service-plumbing.jpg', 'images/website/hero-technician.jpg'],
            'is_active' => true,
        ]);

        $this->get('/services/premium-mixer-installation')
            ->assertOk()
            ->assertSee('549.00')
            ->assertSee('79.00')
            ->assertSee('30-day service warranty support')
            ->assertSee('Leakage inspection')
            ->assertSee('Related Services')
            ->assertSee('data-gallery-thumb', false);
    }
}
