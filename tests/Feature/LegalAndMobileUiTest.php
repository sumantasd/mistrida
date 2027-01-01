<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\CmsPage;
use App\Models\User;
use App\Services\Admin\WebsiteCmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LegalAndMobileUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        $this->admin = User::factory()->create(['name' => 'Super Admin', 'phone' => '9700000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');
    }

    public function test_all_eleven_legal_pages_render_with_centralized_company_info_and_refund_rules(): void
    {
        $cms = app(WebsiteCmsService::class);
        $cms->ensureInitialContent();

        // Publish the 3 primary legal pages (which seed as draft for draft-gating tests)
        foreach (['privacy-policy', 'terms-and-conditions', 'cancellation-and-refund-policy'] as $slug) {
            $page = CmsPage::query()->where('slug', $slug)->firstOrFail();
            $cms->savePage([
                'title' => $page->title,
                'slug' => $page->slug,
                'content' => $page->content,
                'status' => 'published',
                'seo_title' => $page->seo_title,
                'meta_description' => $page->meta_description,
            ], $this->admin, $page);
        }

        // All 11 legal pages load HTTP 200 with 01 January 2027 dates and zero placeholders
        foreach (WebsiteCmsService::LEGAL_PAGES as $slug => $meta) {
            $response = $this->get('/'.$slug)->assertOk();
            $response->assertSee($meta['title']);
            $response->assertSee('Effective Date: 01 January 2027');
            $response->assertSee('Last Updated: 01 January 2027');
            $response->assertDontSee('Owner Approval Required', false);
            $response->assertDontSee('Pending confirmation', false);
            $response->assertDontSee('To be confirmed', false);
            $response->assertDontSee('Rathdanga Muchipara Lana', false);
            $response->assertDontSee('support@mistrida.in', false);
            $response->assertDontSee('lorem ipsum', false);
        }

        // Refund policy distinguishes Customer Policy vs Partner Wallet Policy
        $this->get('/cancellation-and-refund-policy')
            ->assertOk()
            ->assertSee('Customer Refund Policy')
            ->assertSee('Partner Wallet Recharge Policy')
            ->assertSee('Pay on Service')
            ->assertSee('Mistrida Technologies')
            ->assertSee('support@mistrida.com')
            ->assertSee('+91 7029737769');

        // Contact & Legal Information displays centralized company info with mailto/tel links and exact Lane spelling
        $this->get('/contact-and-legal-information')
            ->assertOk()
            ->assertSee('Mistrida Technologies')
            ->assertSee('2 No. Rathdanga Muchipara Lane, Rathtala Busstand, Ranaghat, Nadia, West Bengal, India')
            ->assertSee('741201')
            ->assertSee('mailto:support@mistrida.com', false)
            ->assertSee('tel:+917029737769', false)
            ->assertSee('https://mistrida.com');

        $this->get('/safety-and-misconduct-policy')
            ->assertOk()
            ->assertSee('Safety, Misconduct, Harassment &amp; Personal Responsibility Policy', false)
            ->assertSee('Prohibited Conduct')
            ->assertSee('Emergency Situations')
            ->assertSee('mailto:support@mistrida.com', false)
            ->assertSee('tel:+917029737769', false);

        // Homepage desktop footer displays dedicated Legal & Policies, Follow Us, and 2027 copyright
        $this->get('/')
            ->assertOk()
            ->assertSee('Legal &amp; Policies', false)
            ->assertSee('Follow Us')
            ->assertSee('© 2027 Mistrida Technologies | All rights reserved.');
    }

    public function test_mobile_drawer_has_help_and_legal_accordions_and_breadcrumbs_are_hidden_on_mobile(): void
    {
        app(WebsiteCmsService::class)->ensureInitialContent();

        $response = $this->get('/contact-and-legal-information')->assertOk();

        // Mobile drawer has Help & Support accordion items (not direct FAQ link on Help & Support)
        $response->assertSee('Help &amp; Support', false);
        $response->assertSee('Help Center');
        $response->assertSee('Raise a Support Ticket');

        // Mobile drawer has LEGAL & POLICIES accordion with all 11 pages
        $response->assertSee('LEGAL &amp; POLICIES', false);
        $response->assertSee('Grievance Redressal Policy');
        $response->assertSee('Service Delivery Policy');
        $response->assertSee('Partner Terms & Conditions');

        // Breadcrumb nav uses hidden lg:flex so it is hidden on mobile
        $response->assertSee('aria-label="Breadcrumb" class="hidden lg:flex', false);
    }

    public function test_centralized_company_settings_update_reflects_on_legal_pages(): void
    {
        $cms = app(WebsiteCmsService::class);
        $cms->ensureInitialContent();

        app(\App\Services\BusinessContactService::class)->update([
            'business_name' => 'Mistrida Tech Pvt Ltd',
            'phone_country_code' => '+91',
            'phone_number' => '9876543210',
            'email' => 'care@mistrida.com',
            'address_line' => '10 Main Road',
            'area_locality' => 'Ranaghat',
            'city' => 'Ranaghat',
            'district' => 'Nadia',
            'state' => 'West Bengal',
            'country' => 'India',
            'pin_code' => '741201',
            'website_url' => 'https://mistrida.com',
        ], $this->admin);

        $this->get('/contact-and-legal-information')
            ->assertOk()
            ->assertSee('Mistrida Tech Pvt Ltd')
            ->assertSee('mailto:care@mistrida.com', false)
            ->assertSee('tel:+919876543210', false);
    }
}
