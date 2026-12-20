<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Website\AllCategories;
use App\Livewire\Website\AvailableMistris;
use App\Livewire\Website\CategoryDetails;
use App\Livewire\Website\ServicesCatalog;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Location\CustomerLocationContext;
use App\Services\Location\LocationResolutionService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LocationFilteringPhaseBTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function seedMarketplaceFixture(): array
    {
        $ranaghat = City::create(['name' => 'Ranaghat', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'ranaghat-pb', 'is_active' => true]);
        $santipur = City::create(['name' => 'Santipur', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'santipur-pb', 'is_active' => true]);
        $kolkata = City::create(['name' => 'Kolkata', 'district' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata-pb', 'is_active' => true]);

        $areaRanaghat = ServiceArea::create(['city_id' => $ranaghat->id, 'name' => 'Ranaghat Central', 'pincode' => '741201', 'latitude' => 23.1786, 'longitude' => 88.5612, 'radius_km' => 6, 'is_active' => true]);
        $areaSantipur = ServiceArea::create(['city_id' => $santipur->id, 'name' => 'Santipur Town', 'pincode' => '741404', 'latitude' => 23.2545, 'longitude' => 88.4357, 'radius_km' => 6, 'is_active' => true]);
        $areaKolkata = ServiceArea::create(['city_id' => $kolkata->id, 'name' => 'Salt Lake', 'pincode' => '700091', 'latitude' => 22.5867, 'longitude' => 88.4171, 'radius_km' => 8, 'is_active' => true]);
        $inactiveArea = ServiceArea::create(['city_id' => $kolkata->id, 'name' => 'Inactive Area', 'pincode' => '700099', 'latitude' => 22.5000, 'longitude' => 88.3500, 'radius_km' => 5, 'is_active' => false]);

        $catElec = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'electrical-pb', 'is_active' => true, 'sort_order' => 1]);
        $subElec = ServiceCategory::create(['parent_id' => $catElec->id, 'name' => 'Switches & Wiring', 'slug' => 'switches-pb', 'is_active' => true, 'sort_order' => 1]);
        $srvElec = Service::create([
            'category_id' => $catElec->id,
            'subcategory_id' => $subElec->id,
            'name' => 'Switchboard Repair',
            'slug' => 'switchboard-pb',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
            'is_featured' => true,
        ]);

        // Ranaghat-only Partner
        $ranaghatUser = User::factory()->create(['name' => 'Ranaghat Only Mistri', 'phone' => '+919876522201', 'status' => UserStatus::Active]);
        $ranaghatUser->assignRole('mistri');
        $ranaghatProfile = MistriProfile::create([
            'user_id' => $ranaghatUser->id,
            'provider_code' => 'MST-RNG-1',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);
        $ranaghatProfile->categories()->sync([$catElec->id => ['is_active' => true]]);
        $ranaghatProfile->serviceAreas()->sync([$areaRanaghat->id => ['radius_km' => 6, 'is_primary' => true]]);
        MistriServicePrice::create(['mistri_profile_id' => $ranaghatProfile->id, 'service_id' => $srvElec->id, 'price' => 299, 'pricing_type' => 'fixed', 'is_active' => true]);

        // Ranaghat + Santipur Dual-Area Partner
        $dualUser = User::factory()->create(['name' => 'Nadia Dual Mistri', 'phone' => '+919876522202', 'status' => UserStatus::Active]);
        $dualUser->assignRole('mistri');
        $dualProfile = MistriProfile::create([
            'user_id' => $dualUser->id,
            'provider_code' => 'MST-DUAL-2',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);
        $dualProfile->categories()->sync([$catElec->id => ['is_active' => true]]);
        $dualProfile->serviceAreas()->sync([
            $areaRanaghat->id => ['radius_km' => 6, 'is_primary' => true],
            $areaSantipur->id => ['radius_km' => 6, 'is_primary' => false],
        ]);
        MistriServicePrice::create(['mistri_profile_id' => $dualProfile->id, 'service_id' => $srvElec->id, 'price' => 349, 'pricing_type' => 'fixed', 'is_active' => true]);

        $customer = User::factory()->create(['name' => 'Customer One', 'phone' => '+919876522299', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        return compact(
            'ranaghat', 'santipur', 'kolkata',
            'areaRanaghat', 'areaSantipur', 'areaKolkata', 'inactiveArea',
            'catElec', 'subElec', 'srvElec',
            'ranaghatUser', 'ranaghatProfile', 'dualUser', 'dualProfile', 'customer'
        );
    }

    public function test_kolkata_selection_never_shows_ranaghat_partner_across_homepage_categories_and_mistris(): void
    {
        $fx = $this->seedMarketplaceFixture();

        // Missing location does NOT return unrestricted Partner results
        $this->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertDontSee('Ranaghat Only Mistri')
            ->assertDontSee('Nadia Dual Mistri')
            ->assertSee(LocationResolutionService::NO_COVERAGE_MESSAGE);

        // Customer selects Kolkata via header POST /location (no ?city= in URL)
        $this->postJson(route('website.location.save'), ['city' => 'Kolkata', 'label' => 'Kolkata'])
            ->assertOk()
            ->assertJsonPath('data.city_name', 'Kolkata');

        // Available Mistris without ?city= respects session Kolkata -> Ranaghat partners MUST NOT appear
        $this->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertDontSee('Ranaghat Only Mistri')
            ->assertDontSee('Nadia Dual Mistri');

        // Homepage, All Categories, Category Details, and ServicesCatalog respect Kolkata -> Ranaghat-only category hidden
        $this->get(route('website.home'))
            ->assertOk()
            ->assertDontSee('Switchboard Repair');

        Livewire::test(AllCategories::class)->assertDontSee('Electrical Service');
        Livewire::test(CategoryDetails::class, ['category' => $fx['catElec']])->assertDontSee('Switchboard Repair');
        Livewire::test(ServicesCatalog::class)->assertDontSee('Switchboard Repair');

        // Direct mistri profile / book page blocks out-of-area partner for Kolkata
        $this->get(route('website.mistris.show', ['mistriSlug' => $fx['ranaghatProfile']->provider_code]))
            ->assertOk()
            ->assertSee('Not available in your selected location');

        $this->get(route('website.services.book', ['service' => $fx['srvElec']->slug, 'mistriSlug' => $fx['ranaghatProfile']->provider_code]))
            ->assertOk()
            ->assertSee(LocationResolutionService::NO_COVERAGE_MESSAGE);
    }

    public function test_ranaghat_and_santipur_area_visibility_and_location_switching(): void
    {
        $fx = $this->seedMarketplaceFixture();

        // Select Ranaghat -> both Ranaghat Only & Dual Mistri appear
        $this->postJson(route('website.location.save'), ['city' => 'Ranaghat', 'label' => 'Ranaghat'])
            ->assertOk();

        $this->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertSee('Ranaghat Only Mistri')
            ->assertSee('Nadia Dual Mistri');

        $this->get(route('website.home'))
            ->assertOk()
            ->assertSee('Electrical Service')
            ->assertSee('Switchboard Repair');

        $this->get(route('website.services'))
            ->assertOk()
            ->assertSee('Electrical Service');

        $this->get(route('website.services.show', $fx['catElec']->slug))
            ->assertOk()
            ->assertSee('Switchboard Repair');

        // Switch to Santipur -> Dual Mistri appears, Ranaghat-only Mistri disappears immediately
        $this->postJson(route('website.location.save'), ['city' => 'Santipur', 'label' => 'Santipur'])
            ->assertOk();

        $this->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertSee('Nadia Dual Mistri')
            ->assertDontSee('Ranaghat Only Mistri');

        // Switch to Kolkata -> previous Santipur/Ranaghat results completely removed
        $this->postJson(route('website.location.save'), ['city' => 'Kolkata', 'label' => 'Kolkata'])
            ->assertOk();

        $this->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertDontSee('Nadia Dual Mistri')
            ->assertDontSee('Ranaghat Only Mistri');
    }

    public function test_gps_resolution_persistence_user_preference_cookie_and_out_of_coverage(): void
    {
        $fx = $this->seedMarketplaceFixture();

        // 1. Invalid coordinates rejected
        $this->postJson('/api/v1/website/reverse-geocode', ['latitude' => 999, 'longitude' => 88.5])
            ->assertStatus(422);

        // 2. GPS inside Ranaghat resolves service_area_id & saves to authenticated user + session
        $this->actingAs($fx['customer'])
            ->postJson(route('website.location.save'), ['latitude' => 23.1786, 'longitude' => 88.5612])
            ->assertOk()
            ->assertJsonPath('data.in_coverage', true)
            ->assertJsonPath('data.service_area_id', $fx['areaRanaghat']->id);

        $this->assertSame($fx['areaRanaghat']->id, $fx['customer']->fresh()->preferred_service_area_id);

        // Fresh session using authenticated user's saved preferred_service_area_id
        $this->app['session']->flush();
        $this->actingAs($fx['customer'])
            ->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertSee('Ranaghat Only Mistri');

        // 3. GPS outside all active service areas -> in_coverage = false, NO Kolkata fallback, stale results cleared
        $this->actingAs($fx['customer'])
            ->postJson(route('website.location.save'), ['latitude' => 28.6139, 'longitude' => 77.2090])
            ->assertOk()
            ->assertJsonPath('data.in_coverage', false)
            ->assertJsonPath('data.service_area_id', null)
            ->assertJsonPath('data.message', LocationResolutionService::NO_COVERAGE_MESSAGE);

        $this->actingAs($fx['customer'])
            ->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertDontSee('Ranaghat Only Mistri')
            ->assertDontSee('Nadia Dual Mistri')
            ->assertSee(LocationResolutionService::NO_COVERAGE_MESSAGE);

        // 4. Cookie-based location resolution (real encrypted cookie from POST /location, with session cleared)
        $cookieResp = $this->postJson(route('website.location.save'), ['service_area_id' => $fx['areaSantipur']->id]);
        $cookieResp->assertOk();
        $cookie = collect($cookieResp->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === CustomerLocationContext::COOKIE_NAME);
        $this->app['session']->forget(CustomerLocationContext::SESSION_KEY);

        $this->withCookie(CustomerLocationContext::COOKIE_NAME, $cookie->getValue())
            ->get(route('website.services.mistris', $fx['srvElec']->slug))
            ->assertOk()
            ->assertSee('Nadia Dual Mistri')
            ->assertDontSee('Ranaghat Only Mistri');
    }

    public function test_public_and_customer_apis_enforce_location_and_reject_invalid_or_inactive_area(): void
    {
        $fx = $this->seedMarketplaceFixture();

        // Missing location returns empty (not unrestricted)
        $this->getJson("/api/v1/services/{$fx['srvElec']->id}/mistris")
            ->assertOk()
            ->assertJsonPath('in_coverage', false)
            ->assertJsonCount(0, 'data');

        // Invalid or inactive service_area_id rejected (422)
        $this->getJson("/api/v1/services/{$fx['srvElec']->id}/mistris?service_area_id={$fx['inactiveArea']->id}")
            ->assertStatus(422);

        $this->getJson("/api/v1/services/{$fx['srvElec']->id}/mistris?service_area_id=999999")
            ->assertStatus(422);

        // Kolkata area returns 0 for Ranaghat-only / Santipur partners
        $this->getJson("/api/v1/services/{$fx['srvElec']->id}/mistris?service_area_id={$fx['areaKolkata']->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Ranaghat GPS coordinates return both Ranaghat partners
        $this->getJson("/api/v1/services/{$fx['srvElec']->id}/mistris?latitude=23.1786&longitude=88.5612")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Santipur GPS coordinates return only Dual partner
        $this->getJson("/api/v1/services/{$fx['srvElec']->id}/mistris?latitude=23.2545&longitude=88.4357")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.provider_code', 'MST-DUAL-2');

        // CustomerBookingController::eligibleMistris enforces the same rules
        $controller = app(\App\Http\Controllers\Api\V1\Customer\CustomerBookingController::class);
        $kolkataReq = \Illuminate\Http\Request::create("/api/v1/customer/services/{$fx['srvElec']->id}/mistris", 'GET', ['service_area_id' => $fx['areaKolkata']->id]);
        $kolkataReq->setUserResolver(fn () => $fx['customer']);
        $kolkataResp = app()->call([$controller, 'eligibleMistris'], ['request' => $kolkataReq, 'serviceId' => $fx['srvElec']->id]);
        $this->assertCount(0, $kolkataResp->getData(true)['data']);

        $santipurReq = \Illuminate\Http\Request::create("/api/v1/customer/services/{$fx['srvElec']->id}/mistris", 'GET', ['service_area_id' => $fx['areaSantipur']->id]);
        $santipurReq->setUserResolver(fn () => $fx['customer']);
        $santipurResp = app()->call([$controller, 'eligibleMistris'], ['request' => $santipurReq, 'serviceId' => $fx['srvElec']->id]);
        $this->assertCount(1, $santipurResp->getData(true)['data']);
    }
}
