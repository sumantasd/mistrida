<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Livewire\Website\CategoryDetails;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\ServiceFaq;
use App\Models\User;
use Database\Seeders\OfficialServiceCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Section3ServiceCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogue(): void
    {
        $seeder = new OfficialServiceCatalogueSeeder;
        $seeder->syncCatalogue(true);
        $seeder->syncServicesAndFaqs(true);
    }

    private function makeEligibleMistriForCategory(ServiceCategory $category, string $phone = '9800001111'): array
    {
        Role::findOrCreate('mistri', 'web');
        $user = User::factory()->create([
            'phone' => $phone,
            'status' => 'active',
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-S3-'.$user->id,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
            'is_accepting_bookings' => true,
            'experience_years' => 5,
            'bio' => 'Verified home service professional.',
        ]);

        $city = City::firstOrCreate(['name' => 'Kolkata'], ['slug' => 'kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Salt Lake'],
            ['pincode' => '700091', 'is_active' => true]
        );
        $profile->serviceAreas()->attach($area->id, ['is_primary' => true]);

        $profile->categories()->attach($category->id, ['is_active' => true]);

        $skills = \App\Models\Skill::query()->where('service_category_id', $category->id)->pluck('id');
        if ($skills->isNotEmpty()) {
            $profile->skills()->attach($skills->first());
        }

        return [$user, $profile];
    }

    public function test_official_14_categories_55_subcategories_55_services_and_faqs_seed_without_duplicates(): void
    {
        $this->seedCatalogue();

        $mainCategories = ServiceCategory::query()->whereNull('parent_id')->get();
        $subcategories = ServiceCategory::query()->whereNotNull('parent_id')->get();
        $services = Service::query()->get();

        $this->assertCount(14, $mainCategories);
        $this->assertCount(55, $subcategories);
        $this->assertCount(55, $services);
        $this->assertSame(42, ServiceFaq::query()->count());

        // No duplicate slugs across categories or services
        $this->assertSame(
            ServiceCategory::query()->count(),
            ServiceCategory::query()->distinct('slug')->count('slug')
        );
        $this->assertSame(
            $services->count(),
            Service::query()->distinct('slug')->count('slug')
        );

        // Every subcategory has at least 1 active service and every service has valid image fallback
        foreach ($subcategories as $sub) {
            $this->assertNotNull($sub->parent_id);
            $srv = Service::query()->where('subcategory_id', $sub->id)->where('is_active', true)->first();
            $this->assertNotNull($srv, "Missing active service for subcategory {$sub->name}");
            $this->assertNotEmpty($srv->short_description);
            $this->assertNotEmpty($srv->description);
            $this->assertNotEmpty($srv->image_path);
            $this->assertFileExists(public_path($srv->image_path));
        }

        // Image fallback works cleanly when image_path is null
        $sample = $services->first();
        $sample->image_path = null;
        $this->assertNotEmpty($sample->imageUrl());
    }

    public function test_category_details_subcategory_switching_faqs_and_seo_metadata(): void
    {
        $this->seedCatalogue();
        $electrical = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        $this->makeEligibleMistriForCategory($electrical);

        $subcategories = ServiceCategory::query()
            ->where('parent_id', $electrical->id)
            ->orderBy('sort_order')
            ->get();
        $firstSub = $subcategories[0];
        $secondSub = $subcategories[1];

        $this->get('/services/electrical-service')
            ->assertOk()
            ->assertSee('Electrical Service')
            ->assertSee('Frequently Asked Questions')
            ->assertSee('application/ld+json')
            ->assertSee('BreadcrumbList')
            ->assertSee('<link rel="canonical" href="'.route('website.services.show', 'electrical-service').'">', false);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]]);
        Livewire::test(CategoryDetails::class, ['category' => $electrical])
            ->assertSet('selectedSubcategoryId', $firstSub->id)
            ->call('selectSubcategory', $secondSub->id)
            ->assertSet('selectedSubcategoryId', $secondSub->id)
            ->assertSee($secondSub->name);
    }

    public function test_service_mistri_listing_uses_mistri_specific_pricing_and_renders_faqs_and_seo(): void
    {
        $this->seedCatalogue();
        $electrical = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();
        $service = Service::query()->where('category_id', $electrical->id)->firstOrFail();
        [$mistriUser, $profile] = $this->makeEligibleMistriForCategory($electrical, '9800002222');

        // Without MistriServicePrice, no fabricated base_price is shown
        $service->update(['base_price' => 999.00]);
        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get(route('website.services.mistris', $service->slug))
            ->assertOk()
            ->assertSee($service->name)
            ->assertSee('On Profile / Quote')
            ->assertSee('Frequently Asked Questions')
            ->assertSee('BreadcrumbList')
            ->assertDontSee('999');

        // With MistriServicePrice, exact Mistri-specific price is shown
        MistriServicePrice::create([
            'mistri_profile_id' => $profile->id,
            'service_id' => $service->id,
            'price' => 349.00,
            'is_active' => true,
        ]);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get(route('website.services.mistris', $service->slug))
            ->assertOk()
            ->assertSee('349')
            ->assertSee($mistriUser->name);
    }

    public function test_sitemap_includes_active_catalogue_and_excludes_inactive_records(): void
    {
        $this->seedCatalogue();

        $inactiveCat = ServiceCategory::query()->where('slug', 'driver-service')->firstOrFail();
        $inactiveCat->update(['is_active' => false]);

        $inactiveSrv = Service::query()->where('category_id', '!=', $inactiveCat->id)->firstOrFail();
        $inactiveSrv->update(['is_active' => false]);

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('/services/electrical-service', $sitemap);
        $this->assertStringNotContainsString('/services/driver-service', $sitemap);
        $this->assertStringNotContainsString('/services/'.$inactiveSrv->slug.'/mistris', $sitemap);
        $this->get('/services/'.$inactiveSrv->slug.'/mistris')->assertNotFound();
    }

    public function test_homepage_7_plus_1_more_services_visibility_and_admin_rbac(): void
    {
        $this->seedCatalogue();

        $categories = ServiceCategory::query()->whereNull('parent_id')->orderBy('sort_order')->get();
        // Make 8 categories eligible -> More Services must appear
        foreach ($categories->take(8) as $idx => $cat) {
            $this->makeEligibleMistriForCategory($cat, '98000033'.str_pad((string) $idx, 2, '0', STR_PAD_LEFT));
        }

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')
            ->assertOk()
            ->assertSee('More Services');

        // Admin catalogue routes block customers
        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9800004444', 'status' => 'active']);
        $customer->assignRole('customer');

        $this->actingAs($customer)->get('/admin/services')->assertForbidden();
        $this->actingAs($customer)->get('/admin/services/categories')->assertForbidden();
        $this->actingAs($customer)->get('/admin/services/faqs')->assertForbidden();
    }
}
