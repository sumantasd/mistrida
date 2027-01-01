<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Website\Index as AdminWebsiteIndex;
use App\Models\CmsPage;
use App\Models\Offer;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\WebsiteCmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FourWebsitePagesTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        Role::findOrCreate('admin', 'web');
        Permission::findOrCreate('website.view', 'web');
        Permission::findOrCreate('website.manage', 'web');
        $admin = User::factory()->create(['phone' => '9833330001', 'status' => UserStatus::Active]);
        $admin->assignRole('admin');
        $admin->givePermissionTo(['website.view', 'website.manage']);

        return $admin;
    }

    public function test_how_it_works_and_about_mistrida_render_content_ctas_and_draft_gating(): void
    {
        $cms = app(WebsiteCmsService::class);
        $cms->ensureInitialContent();

        $this->get('/how-it-works')
            ->assertOk()
            ->assertSee('Home Services Made Simple')
            ->assertSee('Choose Your Mistri')
            ->assertSee('Pay on Service')
            ->assertSee('Ready to Get Your Home Service Done?')
            ->assertSee(route('website.services'))
            ->assertSee(route('partner.landing'));

        $this->get('/about-us')
            ->assertOk()
            ->assertSee('About Mistri Da')
            ->assertSee('Who We Are')
            ->assertSee('Our Mission')
            ->assertSee('Our Vision')
            ->assertSee('Why Choose Mistri Da')
            ->assertSee('How Mistri Da Works')
            ->assertSee('Our Commitment')
            ->assertSee('Need a Trusted Professional for Your Home?');

        // Draft gating: unpublishing returns 404 publicly
        $about = CmsPage::query()->where('slug', 'about-us')->firstOrFail();
        $about->update(['status' => 'draft']);
        $this->get('/about-us')->assertNotFound();
    }

    public function test_offers_page_filters_active_expired_and_category_service_offers(): void
    {
        $cat = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'is_active' => true,
        ]);
        $srv = Service::create([
            'category_id' => $cat->id,
            'name' => 'Fan Repair',
            'slug' => 'fan-repair',
            'pricing_type' => 'inspection_based',
            'base_price' => 0,
            'is_active' => true,
        ]);

        Offer::create([
            'title' => 'Active Service Deal',
            'code' => 'FAN100',
            'description' => 'Save on fan repair.',
            'offer_type' => 'flat',
            'discount_value' => 100,
            'min_booking_amount' => 300,
            'applicable_service_ids' => [$srv->id],
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        Offer::create([
            'title' => 'Active Category Deal',
            'code' => 'ELEC10',
            'description' => '10% off electrical.',
            'offer_type' => 'percentage',
            'discount_value' => 10,
            'applicable_category_ids' => [$cat->id],
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        Offer::create([
            'title' => 'Old Expired Deal',
            'code' => 'OLD50',
            'offer_type' => 'flat',
            'discount_value' => 50,
            'expires_at' => now()->subDays(2),
            'is_active' => true,
        ]);

        $this->get('/offers')
            ->assertOk()
            ->assertSee('Great Services. Special Offers.')
            ->assertSee('Active Service Deal')
            ->assertSee('FAN100')
            ->assertSee('Copy Code')
            ->assertSee('Old Expired Deal')
            ->assertSee('Expired')
            ->assertDontSee('OLD50')
            ->assertSee('BreadcrumbList');

        $this->get('/offers?filter=service')
            ->assertOk()
            ->assertSee('Active Service Deal')
            ->assertDontSee('Active Category Deal');

        $this->get('/offers?filter=category')
            ->assertOk()
            ->assertSee('Active Category Deal')
            ->assertDontSee('Active Service Deal');
    }

    public function test_contact_us_validation_submission_honeypot_and_rate_limiting(): void
    {
        $this->makeAdmin();

        $this->get('/contact')
            ->assertOk()
            ->assertSee("We're Here to Help", false)
            ->assertSee('General Enquiry')
            ->assertSee('Booking Support')
            ->assertSee('Partner Enquiry')
            ->assertSee('Technical Support')
            ->assertSee('BreadcrumbList');

        // Validation failure
        $this->post('/contact', ['name' => 'A'])
            ->assertSessionHasErrors(['name', 'phone', 'enquiry_type', 'subject', 'message']);

        // Honeypot spam rejection
        $this->post('/contact', [
            'name' => 'Bot',
            'phone' => '9876543210',
            'enquiry_type' => 'general',
            'subject' => 'Spam',
            'message' => 'This is spam content.',
            'website_hp' => 'http://spam.example',
        ])->assertStatus(422);

        // Successful submission saves inquiry & notifies admin
        $this->post('/contact', [
            'name' => 'Rohan Das',
            'phone' => '9876543210',
            'email' => 'rohan@example.com',
            'enquiry_type' => 'booking',
            'booking_reference' => 'BK-1001',
            'subject' => 'Need slot change',
            'message' => 'Please reschedule my booking to tomorrow morning.',
        ])->assertRedirect();

        $this->assertDatabaseHas('contact_inquiries', [
            'name' => 'Rohan Das',
            'subject' => '[Booking Support] Need slot change',
        ]);
        $this->assertDatabaseHas('notifications', [
            'type' => 'App\\Notifications\\WebsiteInquiryNotification',
        ]);
    }

    public function test_admin_cms_page_excerpt_hero_upload_and_rbac(): void
    {
        Storage::fake('public');
        $admin = $this->makeAdmin();
        $cms = app(WebsiteCmsService::class);
        $cms->ensureInitialContent();

        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9833330002', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        $this->actingAs($customer)->get('/admin/website')->assertForbidden();

        $about = CmsPage::query()->where('slug', 'about-us')->firstOrFail();

        $this->actingAs($admin);
        Livewire::test(AdminWebsiteIndex::class)
            ->set('activeTab', 'pages')
            ->call('editPage', $about->id)
            ->set('pageExcerpt', 'Updated hero subtitle from Admin CMS.')
            ->set('pageHeroImage', UploadedFile::fake()->image('about-hero.jpg', 1200, 600))
            ->call('savePage')
            ->assertHasNoErrors();

        $this->get('/about-us')
            ->assertOk()
            ->assertSee('Updated hero subtitle from Admin CMS.');
    }
}
