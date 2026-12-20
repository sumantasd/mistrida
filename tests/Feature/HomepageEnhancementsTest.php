<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Services\Index as AdminServicesIndex;
use App\Livewire\Admin\Website\Index as AdminWebsiteIndex;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\WebsiteCmsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class HomepageEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeAdmin(): User
    {
        $user = User::factory()->create([
            'phone' => '+919444400001',
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_homepage_displays_promotional_statistics_counters(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('10K+')
            ->assertSee('Happy Customers')
            ->assertSee('500+')
            ->assertSee('Verified Mistris')
            ->assertSee('5K+')
            ->assertSee('Services Completed')
            ->assertSee('100+')
            ->assertSee('Active Services');
    }

    public function test_admin_featured_services_max_six_limit_and_homepage_visibility(): void
    {
        $admin = $this->makeAdmin();
        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'slug' => 'salt-lake', 'is_active' => true]);
        $cat = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'electrical-service', 'is_active' => true]);

        $mistriUser = User::factory()->create(['phone' => '+919444400002', 'status' => UserStatus::Active]);
        $mistriUser->assignRole('mistri');
        $profile = MistriProfile::create([
            'user_id' => $mistriUser->id,
            'provider_code' => 'MSTR-901',
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
        ]);
        $profile->serviceAreas()->attach($area->id);
        $profile->categories()->attach($cat->id, ['is_active' => true]);

        $services = [];
        for ($i = 1; $i <= 7; $i++) {
            $services[] = Service::create([
                'category_id' => $cat->id,
                'name' => "Test Service {$i}",
                'slug' => "test-service-{$i}",
                'pricing_type' => 'fixed',
                'base_price' => 299,
                'is_featured' => false,
                'is_active' => true,
            ]);
        }

        // With 0 featured services, Featured Services section is hidden
        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="featured-services"', false);

        // Admin features 6 services
        $this->actingAs($admin);
        for ($i = 0; $i < 6; $i++) {
            Livewire::test(AdminServicesIndex::class)
                ->call('openEdit', $services[$i]->id)
                ->set('is_featured', true)
                ->call('save')
                ->assertHasNoErrors();
        }

        // Attempting to feature a 7th service is rejected
        Livewire::test(AdminServicesIndex::class)
            ->call('openEdit', $services[6]->id)
            ->set('is_featured', true)
            ->call('save')
            ->assertHasErrors(['is_featured']);

        $this->assertFalse((bool) $services[6]->fresh()->is_featured);

        // Homepage displays the 6 featured services and NOT the 7th
        $html = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="featured-services"', $html);
        $featuredSection = substr($html, (int) strpos($html, 'id="featured-services"'));
        $featuredSection = substr($featuredSection, 0, (int) strpos($featuredSection, '</section>'));
        $this->assertStringContainsString('Test Service 1', $featuredSection);
        $this->assertStringContainsString('Test Service 6', $featuredSection);
        $this->assertStringNotContainsString('Test Service 7', $featuredSection);

        // Unfeaturing Service 1 removes it from Featured Services
        Livewire::test(AdminServicesIndex::class)
            ->call('openEdit', $services[0]->id)
            ->set('is_featured', false)
            ->call('save')
            ->assertHasNoErrors();

        $htmlAfter = $this->get('/')->assertOk()->getContent();
        $featuredAfter = substr($htmlAfter, (int) strpos($htmlAfter, 'id="featured-services"'));
        $featuredAfter = substr($featuredAfter, 0, (int) strpos($featuredAfter, '</section>'));
        $this->assertStringNotContainsString('Test Service 1', $featuredAfter);
        $this->assertStringContainsString('Test Service 2', $featuredAfter);
    }

    public function test_app_promotion_section_and_admin_cms_controls(): void
    {
        Storage::fake('public');

        // Default Coming Soon state + Browse Services Online
        $this->get('/')
            ->assertOk()
            ->assertSee('id="app-promotion"', false)
            ->assertSee('Get the Mistri Da App')
            ->assertSee('Browse Services Online')
            ->assertSee('Coming Soon');

        $customer = User::factory()->create(['phone' => '+919444400003', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $this->actingAs($customer)->get('/admin/website')->assertForbidden();

        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        // Reject invalid download URL
        Livewire::test(AdminWebsiteIndex::class)
            ->set('appPromoDownloadUrl', 'javascript:alert(1)')
            ->call('saveAppPromoSettings')
            ->assertNotSet('errorMessage', null);

        // Upload image, set custom heading & valid Android URL
        Livewire::test(AdminWebsiteIndex::class)
            ->set('appPromoEnabled', true)
            ->set('appPromoHeading', 'Mistri Da Android App')
            ->set('appPromoDescription', 'Fast home services from your phone.')
            ->set('appPromoDownloadUrl', 'https://play.google.com/store/apps/details?id=in.mistrida.app')
            ->set('appPromoButtonLabel', 'Download on Android')
            ->set('appPromoImageFile', UploadedFile::fake()->image('app-new.webp', 600, 800))
            ->call('saveAppPromoSettings')
            ->assertSet('errorMessage', null);

        $ws = app(WebsiteCmsService::class)->getWebsiteSettings();
        $this->assertSame('Mistri Da Android App', $ws['app_promo_heading']);
        Storage::disk('public')->assertExists($ws['app_promo_image_path']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Mistri Da Android App')
            ->assertSee('Fast home services from your phone.')
            ->assertSee('Download on Android')
            ->assertSee('https://play.google.com/store/apps/details?id=in.mistrida.app', false);

        // Disable App Promotion section
        Livewire::test(AdminWebsiteIndex::class)
            ->set('appPromoEnabled', false)
            ->call('saveAppPromoSettings')
            ->assertSet('errorMessage', null);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="app-promotion"', false);
    }
}
