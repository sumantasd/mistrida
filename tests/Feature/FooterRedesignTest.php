<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Website\Index as WebsiteIndex;
use App\Models\City;
use App\Models\CmsNavigationItem;
use App\Models\CmsPage;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\WebsiteCmsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FooterRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9196666'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_public_homepage_renders_redesigned_footer_sections_and_db_categories(): void
    {
        $electrical = ServiceCategory::query()->create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $plumbing = ServiceCategory::query()->create([
            'name' => 'Plumbing Service',
            'slug' => 'plumbing-service',
            'is_active' => true,
            'display_order' => 2,
        ]);
        ServiceCategory::query()->create([
            'name' => 'Painting Service',
            'slug' => 'painting-service',
            'is_active' => true,
            'display_order' => 3,
        ]);

        $elSub = ServiceCategory::query()->create([
            'parent_id' => $electrical->id,
            'name' => 'Switches & Sockets',
            'slug' => 'switches-sockets',
            'is_active' => true,
        ]);
        $plSub = ServiceCategory::query()->create([
            'parent_id' => $plumbing->id,
            'name' => 'Taps & Mixers',
            'slug' => 'taps-mixers',
            'is_active' => true,
        ]);

        $elService = Service::query()->create([
            'category_id' => $electrical->id,
            'subcategory_id' => $elSub->id,
            'name' => 'Switch Repair',
            'slug' => 'switch-repair',
            'base_price' => 199,
            'is_active' => true,
        ]);
        $plService = Service::query()->create([
            'category_id' => $plumbing->id,
            'subcategory_id' => $plSub->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'base_price' => 199,
            'is_active' => true,
        ]);

        $city = City::query()->create([
            'name' => 'Kolkata',
            'slug' => 'kolkata',
            'state' => 'West Bengal',
            'is_active' => true,
        ]);
        $area = ServiceArea::query()->create([
            'city_id' => $city->id,
            'name' => 'Salt Lake',
            'slug' => 'salt-lake',
            'is_active' => true,
        ]);

        $mistriUser = $this->makeUser('mistri', '80001');
        $mistri = MistriProfile::query()->create([
            'user_id' => $mistriUser->id,
            'provider_code' => 'MSTR-80001',
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
        ]);
        $mistri->categories()->sync([$electrical->id, $plumbing->id]);
        $mistri->servicePrices()->create([
            'service_id' => $elService->id,
            'price' => 249,
            'is_active' => true,
        ]);
        $mistri->servicePrices()->create([
            'service_id' => $plService->id,
            'price' => 249,
            'is_active' => true,
        ]);
        $mistri->serviceAreas()->sync([$area->id]);

        CmsNavigationItem::query()->create([
            'location' => 'footer_quick',
            'label' => 'About Mistrida',
            'url' => '/about-us',
            'display_order' => 1,
            'is_visible' => true,
        ]);
        CmsNavigationItem::query()->create([
            'location' => 'footer_support',
            'label' => 'Raise a Support Ticket',
            'url' => '/contact',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        $response = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/');

        $response->assertOk();
        $response->assertSee('id="site-footer"', false);
        $response->assertSee('images/mistri-da-logo.png', false);
        $response->assertSee('Fast Booking');
        $response->assertSee('Approved Partners');
        $response->assertSee('Transparent Pricing');
        $response->assertSee('Support &amp; Help', false);
        $response->assertSee('Quick Links');
        $response->assertSee('About Mistrida');
        $response->assertSee('Popular Services');
        $response->assertSee('Electrical Service');
        $response->assertSee('Plumbing Service');
        $response->assertDontSee('Painting Service');
        $response->assertSee('Browse All Services');
        $response->assertSee('Raise a Support Ticket');
        $response->assertSee('Need Assistance?');
        $response->assertSee('Send an Inquiry');
        $response->assertSee('/contact', false);
        $response->assertSee('© 2027 Mistrida Technologies | All rights reserved.');
        $response->assertSee('Admin-Approved Partners');
        $response->assertSee('Secure Booking Experience');
        $response->assertSee('Booking Status Updates');
    }

    public function test_footer_only_displays_published_legal_pages_and_excludes_drafts(): void
    {
        CmsPage::query()->create([
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'status' => 'draft',
            'content_html' => '<p>Draft privacy</p>',
        ]);
        CmsPage::query()->create([
            'title' => 'Terms & Conditions',
            'slug' => 'terms-and-conditions',
            'status' => 'published',
            'content_html' => '<p>Published terms</p>',
        ]);
        CmsPage::query()->create([
            'title' => 'Cancellation & Refund Policy',
            'slug' => 'cancellation-and-refund-policy',
            'status' => 'draft',
            'content_html' => '<p>Draft refund</p>',
        ]);

        $response = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/');

        $response->assertOk();
        $response->assertSee('Legal &amp; Policies', false);
        $response->assertSee('Terms &amp; Conditions', false);
        $response->assertDontSee('/privacy-policy', false);
        $response->assertDontSee('/cancellation-and-refund-policy', false);
    }

    public function test_footer_shows_legal_heading_and_neutral_message_when_all_legal_pages_are_draft(): void
    {
        app(WebsiteCmsService::class)->ensureInitialContent();
        CmsPage::query()
            ->whereIn('slug', array_keys(WebsiteCmsService::LEGAL_PAGES))
            ->update(['status' => 'draft']);

        $response = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/');

        $response->assertOk();
        $response->assertSee('Legal &amp; Policies', false);
        $response->assertSee('Our policies are being updated.');
        $response->assertSee('Follow Us');
        $response->assertSee('Connect with us soon.');
        $response->assertDontSee('/privacy-policy', false);
    }

    public function test_footer_hides_legal_and_follow_us_sections_when_master_toggles_disabled(): void
    {
        $admin = $this->makeUser('super_admin', '90006');
        app(WebsiteCmsService::class)->saveWebsiteSettings([
            'footer_legal_visible' => '0',
            'footer_social_visible' => '0',
        ], $admin);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Legal &amp; Policies', false)
            ->assertDontSee('Our policies are being updated.')
            ->assertDontSee('Follow Us')
            ->assertDontSee('Connect with us soon.');
    }

    public function test_footer_social_links_render_only_when_visible_and_configured(): void
    {
        $admin = $this->makeUser('super_admin', '90000');
        $cms = app(WebsiteCmsService::class);
        $cms->saveWebsiteSettings([
            'footer_facebook_visible' => '1',
            'facebook_url' => 'https://facebook.com/mistrida',
            'footer_instagram_visible' => '0',
            'instagram_url' => 'https://instagram.com/mistrida',
            'footer_youtube_visible' => '1',
            'youtube_url' => '',
            'footer_linkedin_visible' => '0',
            'linkedin_url' => '',
        ], $admin);

        $response = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/');

        $response->assertOk();
        $html = $response->getContent();
        $footerHtml = substr($html, (int) strpos($html, 'id="site-footer"'));
        $this->assertStringContainsString('Follow Us', $footerHtml);
        $this->assertStringContainsString('https://facebook.com/mistrida', $footerHtml);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $footerHtml);
        $this->assertStringNotContainsString('https://instagram.com/mistrida', $footerHtml);
    }

    public function test_admin_can_update_footer_settings_and_unauthorized_user_is_blocked(): void
    {
        $customer = $this->makeUser('customer', '90001');
        $this->actingAs($customer)->get('/admin/website')->assertForbidden();

        $admin = $this->makeUser('super_admin', '90002');
        $this->actingAs($admin);

        Livewire::test(WebsiteIndex::class)
            ->set('footerInquiryHeading', 'Need Custom Help?')
            ->set('footerInquiryCtaLabel', 'Contact Support')
            ->set('footerInquiryCtaUrl', '/contact')
            ->set('footerTrust1', 'Verified Local Partners')
            ->set('footerServicesLimit', 3)
            ->call('saveSettings')
            ->assertSet('errorMessage', null);

        $settings = app(WebsiteCmsService::class)->getWebsiteSettings();
        $this->assertSame('Need Custom Help?', $settings['footer_inquiry_heading']);
        $this->assertSame('Contact Support', $settings['footer_inquiry_cta_label']);
        $this->assertSame('/contact', $settings['footer_inquiry_cta_url']);
        $this->assertSame('Verified Local Partners', $settings['footer_trust_1']);
        $this->assertSame('3', (string) $settings['footer_services_limit']);

        Livewire::test(WebsiteIndex::class)
            ->set('footerInquiryCtaUrl', 'javascript:alert(1)')
            ->call('saveSettings')
            ->assertNotSet('errorMessage', null);

        $this->get('/')
            ->assertOk()
            ->assertSee('Need Custom Help?')
            ->assertSee('Contact Support')
            ->assertSee('Verified Local Partners');
    }

    public function test_footer_can_be_disabled_via_cms_setting(): void
    {
        $admin = $this->makeUser('super_admin', '90003');
        app(WebsiteCmsService::class)->saveWebsiteSettings([
            'footer_enabled' => '0',
        ], $admin);

        $response = $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/');

        $response->assertOk();
        $response->assertDontSee('id="site-footer"', false);
    }

    public function test_admin_legal_policies_controls_labels_ordering_heading_and_draft_gating(): void
    {
        CmsPage::query()->create([
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'status' => 'draft',
            'content_html' => '<p>Draft</p>',
        ]);
        CmsPage::query()->create([
            'title' => 'Terms & Conditions',
            'slug' => 'terms-and-conditions',
            'status' => 'published',
            'content_html' => '<p>Published terms</p>',
        ]);
        CmsPage::query()->create([
            'title' => 'Cancellation & Refund Policy',
            'slug' => 'cancellation-and-refund-policy',
            'status' => 'published',
            'content_html' => '<p>Published refund</p>',
        ]);

        $admin = $this->makeUser('super_admin', '90004');
        $this->actingAs($admin);

        Livewire::test(WebsiteIndex::class)
            ->set('footerLegalVisible', true)
            ->set('footerLegalHeadingVisible', false)
            ->set('footerLegalPrivacyVisible', true)
            ->set('footerLegalTermsVisible', true)
            ->set('footerLegalTermsLabel', 'User Terms')
            ->set('footerLegalTermsOrder', 2)
            ->set('footerLegalRefundVisible', true)
            ->set('footerLegalRefundLabel', 'Refund Rules')
            ->set('footerLegalRefundOrder', 1)
            ->call('saveFooterLegalSettings')
            ->assertSet('errorMessage', null);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('/privacy-policy', $html);
        $this->assertStringNotContainsString('Legal &amp; Policies', $html);
        $this->assertStringContainsString('Refund Rules', $html);
        $this->assertStringContainsString('User Terms', $html);
        $this->assertLessThan(strpos($html, 'User Terms'), strpos($html, 'Refund Rules'));

        // Disable entire Legal & Policies section
        Livewire::test(WebsiteIndex::class)
            ->set('footerLegalVisible', false)
            ->call('saveFooterLegalSettings')
            ->assertSet('errorMessage', null);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Refund Rules')
            ->assertDontSee('User Terms');
    }

    public function test_admin_follow_us_social_controls_validation_ordering_and_header_isolation(): void
    {
        $admin = $this->makeUser('super_admin', '90005');
        app(WebsiteCmsService::class)->saveWebsiteSettings([
            'facebook_visible' => '1',
            'instagram_visible' => '0',
        ], $admin);

        $this->actingAs($admin);

        // Reject invalid URL
        Livewire::test(WebsiteIndex::class)
            ->set('facebookUrl', 'not-a-valid-url')
            ->call('saveFooterSocialSettings')
            ->assertNotSet('errorMessage', null);

        // Save valid footer social settings independently from header visibility
        Livewire::test(WebsiteIndex::class)
            ->set('footerSocialVisible', true)
            ->set('footerSocialHeading', 'Connect With Us')
            ->set('facebookUrl', 'https://facebook.com/mistrida')
            ->set('footerFacebookVisible', false)
            ->set('instagramUrl', 'https://instagram.com/mistrida')
            ->set('footerInstagramVisible', true)
            ->set('footerInstagramIconVisible', false)
            ->set('footerInstagramOrder', 2)
            ->set('xUrl', 'https://x.com/mistrida')
            ->set('footerXVisible', true)
            ->set('footerXIconVisible', true)
            ->set('footerXOrder', 1)
            ->call('saveFooterSocialSettings')
            ->assertSet('errorMessage', null);

        $ws = app(WebsiteCmsService::class)->getWebsiteSettings();
        // Header visibility untouched
        $this->assertTrue($ws['facebook_visible']);
        $this->assertFalse($ws['instagram_visible']);
        $this->assertSame('Connect With Us', $ws['footer_social_heading']);

        $html = $this->get('/')->assertOk()->getContent();
        $footerHtml = substr($html, (int) strpos($html, 'id="site-footer"'));
        $this->assertStringContainsString('Connect With Us', $footerHtml);
        $this->assertStringNotContainsString('https://facebook.com/mistrida', $footerHtml);
        $this->assertStringContainsString('https://x.com/mistrida', $footerHtml);
        $this->assertStringContainsString('<svg', $footerHtml);
        $this->assertStringContainsString('https://instagram.com/mistrida', $footerHtml);
        $this->assertLessThan(strpos($footerHtml, 'https://instagram.com/mistrida'), strpos($footerHtml, 'https://x.com/mistrida'));

        // Saving Legal settings must not overwrite Social settings, and vice versa
        Livewire::test(WebsiteIndex::class)
            ->set('footerLegalPrivacyLabel', 'Updated Privacy Label')
            ->call('saveFooterLegalSettings')
            ->assertSet('errorMessage', null);

        $wsAfterLegal = app(WebsiteCmsService::class)->getWebsiteSettings();
        $this->assertSame('Updated Privacy Label', $wsAfterLegal['footer_legal_privacy_label']);
        $this->assertSame('Connect With Us', $wsAfterLegal['footer_social_heading']);
        $this->assertSame('https://x.com/mistrida', $wsAfterLegal['x_url']);

        // Verify all editable Admin Footer Legal & Social inputs render in Website CMS
        Livewire::test(WebsiteIndex::class)
            ->set('activeTab', 'settings')
            ->assertSeeHtml('wire:model.live="footerLegalPrivacyLabel"')
            ->assertSeeHtml('wire:model.live="footerLegalPrivacySlug"')
            ->assertSeeHtml('wire:model.live="footerLegalPrivacyOrder"')
            ->assertSeeHtml('wire:model.live="footerSocialHeading"')
            ->assertSeeHtml('wire:model.live="facebookUrl"')
            ->assertSeeHtml('wire:model.live="footerFacebookOrder"')
            ->assertSeeHtml('wire:click="saveFooterLegalSettings"')
            ->assertSeeHtml('wire:click="saveFooterSocialSettings"');
    }
}
