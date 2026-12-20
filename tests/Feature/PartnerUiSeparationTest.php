<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Models\MistriProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnerUiSeparationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function makePartner(
        PartnerApplicationStatus $appStatus = PartnerApplicationStatus::Approved,
        MistriVerificationStatus $verStatus = MistriVerificationStatus::Verified,
        string $phone = '+919876500701'
    ): array {
        $user = User::factory()->create([
            'name' => 'Partner User',
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-SEP-'.$user->id,
            'gender' => 'male',
            'verification_status' => $verStatus,
            'application_status' => $appStatus,
            'is_available' => true,
        ]);

        return [$user, $profile];
    }

    public function test_guest_partner_landing_login_and_register_render_without_customer_shell(): void
    {
        foreach ([
            route('partner.landing'),
            route('partner.login'),
            route('partner.register'),
        ] as $url) {
            $response = $this->get($url);

            $response->assertOk()
                ->assertSee('Partner Portal')
                ->assertSee('images/mistri-da-logo.png', false)
                ->assertSee('images/website/hero-technician.jpg', false)
                ->assertSee('Welcome to Mistri Da Partner')
                ->assertSee('More Bookings')
                ->assertSee('Your Own Pricing')
                ->assertSee('Transparent Payouts')
                ->assertSee('id="partner-guest-left-drawer"', false)
                ->assertSee('aria-label="Partner Bottom Navigation"', false)
                ->assertSee('Availability')
                ->assertSee('Profile')
                ->assertDontSee('Select Location')
                ->assertDontSee('Become a Mistri')
                ->assertDontSee('Saved Addresses')
                ->assertDontSee('Popular Services');

            $guestHtml = $response->getContent();
            $gNavStart = strpos($guestHtml, 'aria-label="Partner Bottom Navigation"');
            $this->assertNotFalse($gNavStart);
            $gNavEnd = strpos($guestHtml, '</nav>', $gNavStart);
            $gNavHtml = substr($guestHtml, $gNavStart, $gNavEnd - $gNavStart);
            $this->assertStringContainsString('Profile', $gNavHtml);
            $this->assertStringContainsString(route('partner.login'), $gNavHtml);
            $this->assertStringNotContainsString('Support', $gNavHtml);
        }

        $this->get(route('partner.landing'))
            ->assertSee('Grow Your Service')
            ->assertSee('Get More Customer Bookings')
            ->assertSee('Set Your Own Service Pricing')
            ->assertSee('Transparent Earnings &amp; Payouts', false)
            ->assertSee('data-auth-tab="login"', false)
            ->assertSee('data-auth-tab="register"', false)
            ->assertSee('data-initial-tab="login"', false)
            ->assertDontSee('Verified Platform')
            ->assertDontSee('How Partner Onboarding Works')
            ->assertDontSee('Need Help With Onboarding, KYC, or Payouts?');

        $this->get(route('partner.login'))
            ->assertSee('data-initial-tab="login"', false)
            ->assertSee('Partner Sign In')
            ->assertSee('Forgot Password?')
            ->assertSee('Remember me')
            ->assertSee('Create an account');

        $this->get(route('partner.register'))
            ->assertSee('data-initial-tab="register"', false)
            ->assertSee('Partner Registration');
    }

    public function test_authenticated_partner_layout_has_only_partner_desktop_and_mobile_navigation(): void
    {
        [$partner] = $this->makePartner();

        $response = $this->actingAs($partner)->get(route('partner.dashboard'));

        $response->assertOk()
            ->assertSee('Partner Sidebar Navigation')
            ->assertSee('Partner Bottom Navigation')
            ->assertSee('images/mistri-da-logo.png', false)
            ->assertSee('images/website/hero-technician.jpg', false)
            ->assertSee('id="partner-left-drawer"', false)
            ->assertSee('id="partner-drawer-open"', false)
            ->assertSee('env(safe-area-inset-bottom)', false)
            ->assertSee('Home')
            ->assertSee('Jobs')
            ->assertSee('Earnings')
            ->assertSee('Availability')
            ->assertSee('Profile')
            ->assertSee('Help &amp; Support', false)
            ->assertSee('Wallet &amp; Recharge', false)
            ->assertDontSee('Payouts')
            ->assertSee('Bank Details')
            ->assertSee('KYC &amp; Verification', false)
            ->assertDontSee('Select Location')
            ->assertDontSee('Become a Mistri')
            ->assertDontSee('Saved Addresses')
            ->assertDontSee('Offers &amp; Coupons');

        $this->actingAs($partner)
            ->get(route('partner.profile'))
            ->assertOk()
            ->assertSee('Partner Bottom Navigation')
            ->assertSee('bg-[#FFF1E6] text-[#FF6B00]', false);

        // Confirm bottom nav links to partner.profile and does NOT contain Support
        $html = $this->actingAs($partner)->get(route('partner.dashboard'))->getContent();
        $navStart = strpos($html, 'aria-label="Partner Bottom Navigation"');
        $this->assertNotFalse($navStart);
        $navEnd = strpos($html, '</nav>', $navStart);
        $navHtml = substr($html, $navStart, $navEnd - $navStart);
        $this->assertStringContainsString('Profile', $navHtml);
        $this->assertStringContainsString(route('partner.profile'), $navHtml);
        $this->assertStringNotContainsString('Support', $navHtml);

        foreach ([
            route('partner.dashboard'),
            route('partner.bookings'),
            route('partner.earnings'),
            route('partner.availability'),
            route('partner.profile'),
            route('partner.profile.edit'),
        ] as $navRoute) {
            $this->actingAs($partner)
                ->get($navRoute)
                ->assertOk()
                ->assertSee('bg-[#FFF1E6] text-[#FF6B00]', false);
        }
    }

    public function test_partner_application_states_redirect_and_render_in_partner_layout(): void
    {
        // Incomplete -> Onboarding
        [$draftPartner] = $this->makePartner(
            PartnerApplicationStatus::Draft,
            MistriVerificationStatus::Pending,
            '+919876500702'
        );
        $this->actingAs($draftPartner)
            ->get(route('partner.landing'))
            ->assertRedirect(route('partner.onboarding'));

        // Approved -> Dashboard
        [$approvedPartner] = $this->makePartner(
            PartnerApplicationStatus::Approved,
            MistriVerificationStatus::Verified,
            '+919876500703'
        );
        $this->actingAs($approvedPartner)
            ->get(route('partner.landing'))
            ->assertRedirect(route('partner.dashboard'));

        // Pending Review / Rejected / Suspended -> Redirect to /partner/status and render in Partner layout (no customer shell)
        foreach ([
            [PartnerApplicationStatus::PendingReview, MistriVerificationStatus::Pending, '+919876500704', 'Application Under Admin Review'],
            [PartnerApplicationStatus::Rejected, MistriVerificationStatus::Rejected, '+919876500705', 'Application Requires Updates'],
            [PartnerApplicationStatus::Suspended, MistriVerificationStatus::Suspended, '+919876500706', 'Partner Account Suspended'],
        ] as [$appSt, $verSt, $phone, $expectedHeading]) {
            [$user] = $this->makePartner($appSt, $verSt, $phone);
            $this->actingAs($user)
                ->get(route('partner.landing'))
                ->assertRedirect(route('partner.status'));

            $this->actingAs($user)
                ->get(route('partner.status'))
                ->assertOk()
                ->assertSee($expectedHeading)
                ->assertSee('Partner Sidebar Navigation')
                ->assertDontSee('Become a Mistri')
                ->assertDontSee('Select Location');
        }
    }

    public function test_customer_cannot_access_partner_dashboard_or_protected_routes(): void
    {
        $customer = User::factory()->create(['status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->actingAs($customer)->get(route('partner.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.bookings'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.earnings'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.payouts'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.profile'))->assertForbidden();
    }
}
