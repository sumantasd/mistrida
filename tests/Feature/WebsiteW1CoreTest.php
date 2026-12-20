<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Website\ServicesCatalog;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\ServiceCategory;
use App\Models\ServiceFaq;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteW1CoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_responsive_navigation_guest_and_authenticated_customer_states(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('images/mistri-da-logo.png')
            ->assertSee('website-menu-toggle')
            ->assertSee('website-mobile-menu')
            ->assertSee('Login')
            ->assertSee('Register');

        $customer = User::factory()->create([
            'name' => 'Riya Sen',
            'phone' => '+919030000001',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $this->actingAs($customer, 'web')
            ->get('/')
            ->assertOk()
            ->assertSee('Riya Sen')
            ->assertDontSee('>Login<', false);
    }

    public function test_services_listing_search_category_filter_and_pagination(): void
    {
        $elec = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $plumb = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);

        Service::create([
            'category_id' => $plumb->id,
            'name' => 'Pipe Leak Repair',
            'slug' => 'pipe-leak-repair',
            'pricing_type' => 'fixed',
            'base_price' => 350.00,
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 13; $i++) {
            Service::create([
                'category_id' => $elec->id,
                'name' => "Wiring Service {$i}",
                'slug' => "wiring-service-{$i}",
                'pricing_type' => 'fixed',
                'base_price' => 250.00,
                'is_active' => true,
            ]);
        }

        $city = \App\Models\City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata-w1', 'is_active' => true]);
        $area = \App\Models\ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'pincode' => '700091', 'is_active' => true]);
        $mistri = User::factory()->create(['status' => UserStatus::Active]);
        $mistri->assignRole('mistri');
        $profile = \App\Models\MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MST-W1-1',
            'verification_status' => \App\Enums\MistriVerificationStatus::Verified,
            'is_available' => true,
        ]);
        $profile->categories()->sync([$elec->id => ['is_active' => true], $plumb->id => ['is_active' => true]]);
        $profile->serviceAreas()->sync([$area->id => ['is_primary' => true]]);

        $viewer = User::factory()->create([
            'status' => UserStatus::Active,
            'preferred_city_id' => $city->id,
            'preferred_service_area_id' => $area->id,
            'preferred_location_label' => 'Kolkata',
        ]);
        $viewer->assignRole('customer');
        $this->actingAs($viewer);

        $this->get('/services')->assertOk()
            ->assertSee('All Service Categories')
            ->assertSee('Explore All Service');

        Livewire::test(ServicesCatalog::class)
            ->assertSee('Wiring Service 1')
            ->set('search', 'Pipe Leak')
            ->assertSee('Pipe Leak Repair')
            ->assertDontSee('Wiring Service 1')
            ->set('search', 'NoSuchServiceXYZ')
            ->assertSee('No services found')
            ->call('clearFilters')
            ->call('selectCategory', (string) $elec->id)
            ->assertDontSee('Pipe Leak Repair')
            ->assertSee('Next');
    }

    public function test_service_details_page_and_404_for_unavailable_slug(): void
    {
        $cat = ServiceCategory::create(['name' => 'AC Service', 'slug' => 'ac-service', 'is_active' => true]);

        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Split AC Foam Jet Cleaning',
            'slug' => 'split-ac-foam-jet-cleaning',
            'short_description' => 'Deep jet cleaning for split AC indoor and outdoor units.',
            'description' => 'Includes coil wash, drain pipe flush, and cooling check.',
            'pricing_type' => 'fixed',
            'base_price' => 599.00,
            'inspection_fee' => 99.00,
            'is_active' => true,
        ]);

        $addon = ServiceAddon::create(['name' => 'Anti-Rust Spray', 'slug' => 'anti-rust-spray', 'price' => 149.00, 'is_active' => true]);
        $service->addons()->attach($addon->id, ['is_active' => true]);

        ServiceFaq::create([
            'service_id' => $service->id,
            'question' => 'How long does it take?',
            'answer' => 'Approximately 45 to 60 minutes.',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Service::create([
            'category_id' => $cat->id,
            'name' => 'Hidden Inactive Service',
            'slug' => 'hidden-inactive-service',
            'pricing_type' => 'fixed',
            'base_price' => 100.00,
            'is_active' => false,
        ]);

        $this->get('/services/split-ac-foam-jet-cleaning')
            ->assertOk()
            ->assertSee('Split AC Foam Jet Cleaning')
            ->assertSee('599.00')
            ->assertSee('99.00')
            ->assertSee('Anti-Rust Spray')
            ->assertSee('How long does it take?')
            ->assertSee('Book Now')
            ->assertSee('rel="canonical"', false);

        $this->get('/services/hidden-inactive-service')->assertNotFound();
        $this->get('/services/does-not-exist')->assertNotFound();
    }

    public function test_homepage_renders_reference_sections_and_no_hardcoded_location(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Book Trusted Mistris for')
            ->assertSee('Explore Our Service Categories')
            ->assertSee('Select Location')
            ->assertSee('Detect My Location')
            ->assertDontSee('Dhaka, Bangladesh')
            ->assertDontSee('MDHOME10')
            ->assertDontSee('Rahim Ahmed');
    }

    public function test_reverse_geocode_api_validates_and_resolves_city_via_nominatim_fallback(): void
    {
        $this->postJson('/api/v1/website/reverse-geocode', [
            'latitude' => 999,
            'longitude' => 88.5,
        ])->assertStatus(422);

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                'address' => [
                    'town' => 'Ranaghat',
                    'state' => 'West Bengal',
                    'country' => 'India',
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/website/reverse-geocode', [
            'latitude' => 23.1786,
            'longitude' => 88.5612,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.label', 'Ranaghat, West Bengal')
            ->assertJsonPath('data.city', 'Ranaghat');
    }

    public function test_reverse_geocode_api_handles_upstream_failure_cleanly(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response(['error' => 'unavailable'], 503),
        ]);

        $this->postJson('/api/v1/website/reverse-geocode', [
            'latitude' => 22.5726,
            'longitude' => 88.3639,
        ])
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
