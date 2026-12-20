<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Website\Index as AdminWebsiteIndex;
use App\Models\City;
use App\Models\CmsNavigationItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\WebsiteCmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DesktopHeaderTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        Role::findOrCreate('admin', 'web');
        Permission::findOrCreate('website.view', 'web');
        Permission::findOrCreate('website.manage', 'web');
        $admin = User::factory()->create(['phone' => '9822220001', 'status' => UserStatus::Active]);
        $admin->assignRole('admin');
        $admin->givePermissionTo(['website.view', 'website.manage']);

        return $admin;
    }

    public function test_desktop_header_renders_dynamic_nav_topbar_links_and_auth_states(): void
    {
        $cms = app(WebsiteCmsService::class);
        $cms->ensureInitialContent();

        $this->get('/')
            ->assertOk()
            ->assertSee('Select Location')
            ->assertSee('first-visit-location-prompt')
            ->assertSee('Allow Location')
            ->assertSee('Track Booking')
            ->assertSee('Help &amp; Support', false)
            ->assertSee('Become a Mistri')
            ->assertSee(url('/partner'))
            ->assertSeeInOrder(['Home', 'Services', 'How It Works', 'Offers', 'About Mistrida', 'Contact Us'])
            ->assertDontSee('>Book Now<', false)
            ->assertSee('Login')
            ->assertSee('Register');

        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['name' => 'Aarav Sen', 'phone' => '9822220002', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get('/')
            ->assertOk()
            ->assertSee('Aarav Sen')
            ->assertSee('My Bookings')
            ->assertSee('Logout');
    }

    public function test_admin_header_settings_logo_upload_social_links_and_rbac(): void
    {
        Storage::fake('public');
        $admin = $this->makeAdmin();

        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9822220003', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        // Customer cannot access Admin Website CMS
        $this->actingAs($customer)->get('/admin/website')->assertForbidden();

        $this->actingAs($admin);
        Livewire::test(AdminWebsiteIndex::class)
            ->set('activeTab', 'settings')
            ->set('primaryLogoFile', UploadedFile::fake()->image('brand-logo.png', 240, 60))
            ->set('logoHeightPx', 48)
            ->set('facebookUrl', 'https://facebook.com/mistrida')
            ->set('facebookVisible', true)
            ->set('instagramUrl', 'https://instagram.com/mistrida')
            ->set('instagramVisible', false)
            ->set('linkedinUrl', 'https://linkedin.com/company/mistrida')
            ->set('linkedinVisible', true)
            ->set('loginLabel', 'Sign In')
            ->set('registerVisible', false)
            ->call('saveSettings')
            ->assertHasNoErrors();

        auth()->logout();

        $response = $this->get('/')
            ->assertOk()
            ->assertSee('https://facebook.com/mistrida')
            ->assertSee('https://linkedin.com/company/mistrida')
            ->assertSee('Sign In')
            ->assertDontSee('>Register<', false);

        $html = $response->getContent();
        $headerHtml = substr($html, 0, (int) strpos($html, 'id="site-footer"'));
        $this->assertStringNotContainsString('https://instagram.com/mistrida', $headerHtml);

        // Invalid unsafe URL rejected
        $this->expectException(ValidationException::class);
        app(WebsiteCmsService::class)->saveWebsiteSettings(['facebook_url' => 'javascript:alert(1)'], $admin);
    }

    public function test_admin_navigation_crud_parent_child_and_visibility(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        Livewire::test(AdminWebsiteIndex::class)
            ->set('activeTab', 'navigation')
            ->set('navLabel', 'Safety Promise')
            ->set('navUrl', '/about-us')
            ->set('navOrder', '10')
            ->set('navVisible', true)
            ->call('saveNavItem')
            ->assertHasNoErrors();

        $parent = CmsNavigationItem::query()->where('label', 'Safety Promise')->firstOrFail();

        Livewire::test(AdminWebsiteIndex::class)
            ->set('activeTab', 'navigation')
            ->set('navParentId', (string) $parent->id)
            ->set('navLabel', 'Verified Process')
            ->set('navUrl', '/how-it-works')
            ->set('navOrder', '1')
            ->call('saveNavItem')
            ->assertHasNoErrors();

        $this->get('/')->assertOk()->assertSee('Safety Promise')->assertSee('Verified Process');

        // Reorder navigation item
        $child = CmsNavigationItem::query()->where('label', 'Verified Process')->firstOrFail();
        Livewire::test(AdminWebsiteIndex::class)
            ->set('activeTab', 'navigation')
            ->assertSee('Desktop Navigation Preview')
            ->call('moveNavItem', $parent->id, 'up')
            ->call('toggleNavVisible', $parent->id);

        $this->get('/')->assertOk()->assertDontSee('Safety Promise');

        // Deleting parent detaches child safely
        Livewire::test(AdminWebsiteIndex::class)
            ->call('deleteNavItem', $parent->id);
        $this->assertNull($child->fresh()->parent_id);
    }

    public function test_header_search_across_categories_subcategories_services_and_excludes_inactive(): void
    {
        $activeCat = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $activeSub = ServiceCategory::create([
            'parent_id' => $activeCat->id,
            'name' => 'Electrical Wiring',
            'slug' => 'electrical-wiring',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $activeService = Service::create([
            'category_id' => $activeCat->id,
            'subcategory_id' => $activeSub->id,
            'name' => 'Electrical Panel Check',
            'slug' => 'electrical-panel-check',
            'pricing_type' => 'inspection_based',
            'base_price' => 0,
            'is_active' => true,
        ]);

        $inactiveService = Service::create([
            'category_id' => $activeCat->id,
            'subcategory_id' => $activeSub->id,
            'name' => 'Electrical Hidden Service',
            'slug' => 'electrical-hidden-service',
            'pricing_type' => 'inspection_based',
            'base_price' => 0,
            'is_active' => false,
        ]);

        // Min 2 chars validation
        $this->getJson('/api/v1/website/search?q=a')->assertUnprocessable();

        $res = $this->getJson('/api/v1/website/search?q=Electrical')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.categories.0.url', route('website.services.show', 'electrical-service'))
            ->assertJsonPath('data.subcategories.0.url', route('website.services.show', 'electrical-service').'?subcategory='.$activeSub->id)
            ->assertJsonPath('data.services.0.url', route('website.services.mistris', 'electrical-panel-check'));

        $this->assertStringNotContainsString($inactiveService->name, $res->getContent());
    }

    public function test_guest_and_authenticated_location_persistence_and_validation(): void
    {
        $kolkata = City::create(['name' => 'Kolkata', 'slug' => 'kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        \App\Models\ServiceArea::create(['city_id' => $kolkata->id, 'name' => 'Kolkata Central', 'is_active' => true]);

        // Guest saves supported location
        $this->postJson(route('website.location.save'), [
            'label' => 'Kolkata, West Bengal',
            'city' => 'Kolkata',
        ])->assertOk()
            ->assertJsonPath('data.supported', true)
            ->assertCookie('mistri_da_location');

        $this->get('/')->assertOk()->assertSee('Kolkata, West Bengal');

        // Unsupported city rejected with 422
        $this->postJson(route('website.location.save'), [
            'label' => 'Unknown Town',
            'city' => 'Unknown Town',
        ])->assertUnprocessable();

        // Authenticated customer persistence in DB across fresh session
        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9822220004', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->postJson(route('website.location.save'), [
                'label' => 'Kolkata',
                'city' => 'Kolkata',
            ])->assertOk()
            ->assertJsonPath('data.city', 'Kolkata');

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'preferred_location_label' => 'Kolkata',
        ]);

        // Clear session & simulate new login/device
        session()->flush();
        $this->actingAs($customer->fresh())->get('/')->assertOk()->assertSee('Kolkata');

        // Invalid overly-long location rejected
        $this->postJson(route('website.location.save'), [
            'label' => str_repeat('X', 150),
        ])->assertUnprocessable();
    }
}
