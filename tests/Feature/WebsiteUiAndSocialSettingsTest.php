<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Settings\Index as AdminSettingsIndex;
use App\Models\CmsPage;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteUiAndSocialSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'phone' => '+919600002001',
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create([
            'name' => 'Sumanta Das',
            'phone' => '+919600002002',
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');

        CmsPage::query()->updateOrCreate(
            ['slug' => 'about-us'],
            [
                'title' => 'About Mistri Da',
                'status' => 'published',
                'excerpt' => 'Trusted home services marketplace.',
                'content' => '',
            ]
        );
    }

    public function test_homepage_greeting_uses_clean_profile_icon_for_guests_and_customers(): void
    {
        $this->get(route('website.home'))
            ->assertOk()
            ->assertSee('Welcome to Mistri Da!')
            ->assertDontSee('Customer Avatar');

        $this->actingAs($this->customer)
            ->get(route('website.home'))
            ->assertOk()
            ->assertSee('Hello, Sumanta!')
            ->assertDontSee('Customer Avatar');
    }

    public function test_about_page_renders_redesigned_corporate_sections(): void
    {
        $this->get(route('website.page', 'about-us'))
            ->assertOk()
            ->assertSee('About Mistri Da')
            ->assertSee('Explore Our Services')
            ->assertSee('Who We Are')
            ->assertSee('Our Mission')
            ->assertSee('Our Vision')
            ->assertSee('Why Choose Mistri Da')
            ->assertSee('How Mistri Da Works')
            ->assertSee('Our Commitment')
            ->assertSee('Need a Trusted Professional for Your Home?')
            ->assertSee('Book a Service')
            ->assertSee('Contact Us');
    }

    public function test_contact_page_hides_partner_joining_section_while_partner_landing_works(): void
    {
        $this->get(route('website.contact'))
            ->assertOk()
            ->assertDontSee('Want to Join Mistri Da?')
            ->assertDontSee('Register as a Partner to manage your profile');

        $this->actingAs($this->customer)
            ->get(route('website.contact'))
            ->assertOk()
            ->assertDontSee('Want to Join Mistri Da?')
            ->assertDontSee('Register as a Partner to manage your profile');

        $this->get(route('partner.landing'))->assertOk();
    }

    public function test_admin_can_manage_global_social_media_links_and_visibility(): void
    {
        // Non-admin cannot access settings
        $this->actingAs($this->customer);
        Livewire::test(AdminSettingsIndex::class)->assertForbidden();

        $this->actingAs($this->admin);
        Livewire::test(AdminSettingsIndex::class)
            ->call('switchTab', 'social_media')
            ->set('socialForms.facebook.url', 'https://facebook.com/mistrida')
            ->set('socialForms.facebook.enabled', true)
            ->set('socialForms.instagram.url', 'https://instagram.com/mistrida')
            ->set('socialForms.instagram.enabled', true)
            ->set('socialForms.whatsapp.url', 'https://wa.me/917029737769')
            ->set('socialForms.whatsapp.enabled', true)
            ->set('socialForms.youtube.url', 'https://youtube.com/@mistrida')
            ->set('socialForms.youtube.enabled', false)
            ->call('saveSocialMedia')
            ->assertHasNoErrors();

        // Enabled links appear on Contact Us, About Us, and Footer; disabled YouTube does not
        $this->get(route('website.contact'))
            ->assertOk()
            ->assertSee('Follow Mistri Da')
            ->assertSee('https://facebook.com/mistrida')
            ->assertSee('https://instagram.com/mistrida')
            ->assertSee('https://wa.me/917029737769')
            ->assertDontSee('https://youtube.com/@mistrida');

        $this->get(route('website.page', 'about-us'))
            ->assertOk()
            ->assertSee('https://facebook.com/mistrida')
            ->assertSee('https://wa.me/917029737769')
            ->assertDontSee('https://youtube.com/@mistrida');

        // Disabling Facebook removes it everywhere
        Livewire::test(AdminSettingsIndex::class)
            ->call('switchTab', 'social_media')
            ->set('socialForms.facebook.enabled', false)
            ->call('saveSocialMedia')
            ->assertHasNoErrors();

        $this->get(route('website.contact'))
            ->assertOk()
            ->assertDontSee('https://facebook.com/mistrida')
            ->assertSee('https://instagram.com/mistrida');
    }

    public function test_faq_page_renders_all_8_categories_41_questions_and_policy_links(): void
    {
        CmsPage::query()->updateOrCreate(
            ['slug' => 'faq'],
            [
                'title' => 'Frequently Asked Questions',
                'status' => 'published',
                'excerpt' => 'Everything you need to know about booking trusted home services with Mistri Da.',
                'content' => '',
            ]
        );

        $response = $this->get(route('website.page', 'faq'))
            ->assertOk()
            ->assertSee('Frequently Asked Questions')
            ->assertSee('General Questions')
            ->assertSee('Booking &amp; Services', false)
            ->assertSee('Pricing &amp; Payments', false)
            ->assertSee('Cancellation &amp; Refunds', false)
            ->assertSee('Mistri &amp; Service Professionals', false)
            ->assertSee('Safety &amp; Complaints', false)
            ->assertSee('Account &amp; Support', false)
            ->assertSee('Partner Registration')
            ->assertSee('Still Have Questions?')
            ->assertSee('Contact Support')
            ->assertSee('Book a Service')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee(route('website.page', 'cancellation-and-refund-policy'))
            ->assertSee(route('website.page', 'payment-policy'))
            ->assertSee(route('website.page', 'safety-misconduct-harassment-policy'))
            ->assertSee(route('website.page', 'privacy-policy'))
            ->assertSee(route('website.page', 'terms-and-conditions'));

        for ($i = 1; $i <= 41; $i++) {
            $response->assertSee("Q{$i}.");
        }
    }
}
