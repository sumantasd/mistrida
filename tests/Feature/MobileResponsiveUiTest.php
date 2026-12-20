<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\Addresses;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Livewire\Customer\Login as CustomerLogin;
use App\Livewire\Customer\Payments;
use App\Models\Booking;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Offer;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MobileResponsiveUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_mobile_bottom_nav_and_plus_jakarta_sans_render_on_public_pages(): void
    {
        $response = $this->get(route('website.home'));

        $response->assertOk()
            ->assertSee('Plus Jakarta Sans')
            ->assertSee('Mobile Bottom Navigation')
            ->assertSee('grid-cols-5')
            ->assertSee('Home')
            ->assertSee('Services')
            ->assertSee('Bookings')
            ->assertSee('Offers')
            ->assertSee('Profile')
            ->assertSee('id="site-footer"', false)
            ->assertSee('bg-[#061F36]', false)
            ->assertSee('Quick Links')
            ->assertSee('Need Assistance?')
            ->assertSee('Send an Inquiry')
            ->assertSee('Secure Booking Experience')
            ->assertSee('Admin-Approved Partners')
            ->assertSee('Booking Status Updates')
            ->assertSee('How It Works?')
            ->assertSee('Service at Your')
            ->assertSee('What Our Customers Say')
            ->assertSee('for Better Home Services')
            ->assertDontSee('Mobile web &amp; app experience powered by Mistri Da', false)
            ->assertSee('Welcome to Mistri Da');
    }

    public function test_offers_page_renders_only_active_valid_offers(): void
    {
        Offer::create([
            'title' => 'Monsoon Home Care',
            'code' => 'MONSOON150',
            'description' => 'Flat ₹150 off on plumbing and electrical services.',
            'offer_type' => 'fixed',
            'discount_value' => 150,
            'min_booking_amount' => 499,
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(10),
        ]);

        Offer::create([
            'title' => 'Expired Offer',
            'code' => 'EXPIRED99',
            'offer_type' => 'fixed',
            'discount_value' => 99,
            'is_active' => true,
            'starts_at' => now()->subDays(10),
            'expires_at' => now()->subDay(),
        ]);

        $this->get(route('website.offers'))
            ->assertOk()
            ->assertSee('MONSOON150')
            ->assertSee('Monsoon Home Care')
            ->assertDontSee('EXPIRED99');
    }

    public function test_customer_can_login_via_mobile_otp_screen(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, new class($capturedOtp) implements OtpProviderInterface
        {
            public function __construct(private ?string &$captured) {}

            public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
            {
                $this->captured = $otp;

                return new OtpDeliveryResult(true, 'sent', 'msg-1');
            }
        });

        $customer = User::create([
            'name' => 'Arijit Customer',
            'email' => 'arijit@example.com',
            'phone' => '+919876543210',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
            'is_active' => true,
        ]);
        $customer->assignRole('customer');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Customer Sign In')
            ->assertSee('Forgot Password?');

        Livewire::test(CustomerLogin::class)
            ->set('phone', '9876543210')
            ->call('sendOtp')
            ->assertSet('otpSent', true)
            ->assertHasNoErrors()
            ->set('otp', (string) $capturedOtp)
            ->call('verifyOtp')
            ->assertRedirect(route('customer.dashboard'));

        $this->assertAuthenticatedAs($customer);
    }

    public function test_guest_is_redirected_from_customer_portal_pages(): void
    {
        $this->get(route('customer.profile'))->assertRedirect(route('login'));
        $this->get(route('customer.addresses'))->assertRedirect(route('login'));
        $this->get(route('customer.payments'))->assertRedirect(route('login'));
    }

    public function test_customer_profile_addresses_crud_and_payments_history_work(): void
    {
        $customer = User::create([
            'name' => 'Suman Ghosh',
            'email' => 'suman@example.com',
            'phone' => '+919830011223',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
            'is_active' => true,
        ]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $this->actingAs($customer)
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Suman Ghosh')
            ->assertSee('Saved Addresses')
            ->assertSee('Payment History');

        $this->actingAs($customer)
            ->get(route('customer.addresses'))
            ->assertOk()
            ->assertSee('Saved Addresses');

        Livewire::actingAs($customer)
            ->test(Addresses::class)
            ->call('openCreate')
            ->set('label', 'Home')
            ->set('recipient_name', 'Suman Ghosh')
            ->set('phone', '9830011223')
            ->set('address_line', '42 Lake Gardens Road')
            ->set('city', 'Kolkata')
            ->set('pincode', '700045')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('42 Lake Gardens Road')
            ->assertSee('Kolkata');

        $address = CustomerAddress::where('user_id', $customer->id)->firstOrFail();
        $this->assertTrue($address->is_default);

        Livewire::actingAs($customer)
            ->test(Addresses::class)
            ->call('delete', $address->id)
            ->assertDontSee('42 Lake Gardens Road');

        $cat = ServiceCategory::create(['name' => 'Plumbing Service', 'slug' => 'plumbing-service', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ]);
        $mistri = User::create([
            'name' => 'Raju Mistri',
            'email' => 'raju@example.com',
            'phone' => '+919830099887',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
            'is_active' => true,
        ]);
        $mistri->assignRole('mistri');

        $booking = Booking::create([
            'booking_number' => 'MD-TEST-9001',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'service_name_snapshot' => 'Tap Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 299,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 299,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00 AM',
            'problem_description' => 'Leaking kitchen tap needs washer replacement',
            'address_snapshot' => ['line_1' => '42 Lake Gardens Road'],
            'status' => BookingStatus::InProgress,
            'request_expires_at' => now()->addHours(2),
        ]);

        Payment::create([
            'payment_number' => 'PAY-TEST-9001',
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Pending,
            'amount' => 299,
            'currency' => 'INR',
        ]);

        $this->actingAs($customer)
            ->get(route('customer.payments'))
            ->assertOk()
            ->assertSee('PAY-TEST-9001')
            ->assertSee('Pay on Service')
            ->assertSee('299');

        Livewire::actingAs($customer)
            ->test(Payments::class)
            ->call('setFilter', 'paid')
            ->assertDontSee('PAY-TEST-9001')
            ->call('setFilter', 'pending')
            ->assertSee('PAY-TEST-9001');

        Livewire::actingAs($customer)
            ->test(CustomerDashboard::class)
            ->call('setTab', 'completed')
            ->assertDontSee('MD-TEST-9001')
            ->call('setTab', 'active')
            ->assertSee('MD-TEST-9001');

        $this->actingAs($customer)
            ->get(route('customer.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Booking Progress')
            ->assertSee('Work Started');
    }

    public function test_mobile_sticky_cta_bars_render_on_mistri_profile_and_booking_checkout(): void
    {
        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'slug' => 'salt-lake', 'is_active' => true]);
        $cat = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'electrical-service', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Switch Repair',
            'slug' => 'switch-repair',
            'pricing_type' => 'fixed',
            'base_price' => 249,
            'is_active' => true,
        ]);

        $mistri = User::create([
            'name' => 'Bikash Electrician',
            'email' => 'bikash@example.com',
            'phone' => '+919831122334',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
            'is_active' => true,
        ]);
        $mistri->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MSTR-101',
            'gender' => 'male',
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
            'experience_years' => 6,
            'avg_rating' => 4.8,
            'total_reviews' => 22,
        ]);
        $profile->serviceAreas()->attach($area->id);
        $profile->categories()->attach($cat->id, ['is_active' => true]);
        MistriServicePrice::create([
            'mistri_profile_id' => $profile->id,
            'service_id' => $service->id,
            'price' => 249,
            'is_active' => true,
        ]);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]]);

        $this->get(route('website.mistris.show', ['mistriSlug' => $profile->provider_code, 'service' => $service->slug]))
            ->assertOk()
            ->assertSee('Book This Mistri');

        $this->get(route('website.services.book', ['service' => $service->slug, 'mistriSlug' => $profile->provider_code]))
            ->assertOk()
            ->assertSee('Confirm Booking')
            ->assertSee('Pay on Service');
    }

    public function test_mobile_homepage_uses_mistri_specific_pricing_and_hides_empty_offers(): void
    {
        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'slug' => 'salt-lake', 'is_active' => true]);
        $cat = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'electrical-service', 'is_active' => true]);

        $pricedService = Service::create([
            'category_id' => $cat->id,
            'name' => 'Fan Installation',
            'slug' => 'fan-installation',
            'pricing_type' => 'fixed',
            'base_price' => 999,
            'is_featured' => true,
            'is_active' => true,
        ]);

        $unpricedService = Service::create([
            'category_id' => $cat->id,
            'name' => 'Inverter Wiring',
            'slug' => 'inverter-wiring',
            'pricing_type' => 'fixed',
            'base_price' => 888,
            'is_featured' => true,
            'is_active' => true,
        ]);

        $mistri = User::create([
            'name' => 'Rohan Mistri',
            'email' => 'rohan@example.com',
            'phone' => '+919831199001',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
        ]);
        $mistri->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MSTR-202',
            'gender' => 'male',
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
        ]);
        $profile->serviceAreas()->attach($area->id);
        $profile->categories()->attach($cat->id, ['is_active' => true]);
        MistriServicePrice::create([
            'mistri_profile_id' => $profile->id,
            'service_id' => $pricedService->id,
            'price' => 349,
            'is_active' => true,
        ]);

        // Without offers, Special Offers section must be hidden; unpriced service must show "Pricing by Mistri"
        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get(route('website.home'))
            ->assertOk()
            ->assertSee('Popular Services')
            ->assertSee('Featured Services')
            ->assertSee('Electrical &amp; Appliance Services', false)
            ->assertSee('Why Choose Mistri Da?')
            ->assertSee('From ₹349')
            ->assertSee('Pricing by Mistri')
            ->assertDontSee('Special Offers for You');

        // With an active non-expired offer, Special Offers section must appear
        Offer::create([
            'title' => 'Festive Discount',
            'code' => 'FESTIVE50',
            'offer_type' => 'fixed',
            'discount_value' => 50,
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(5),
        ]);

        $customer = User::create([
            'name' => 'Sumanta Das',
            'email' => 'sumanta@example.com',
            'phone' => '+919831199002',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('website.home'))
            ->assertOk()
            ->assertSee('Hello, Sumanta!')
            ->assertSee('Special Offers for You');
    }

    public function test_mobile_side_drawer_renders_left_drawer_guest_and_authenticated_states(): void
    {
        $guestHtml = $this->get(route('website.home'))
            ->assertOk()
            ->assertSee('id="website-mobile-drawer-backdrop"', false)
            ->assertSee('id="website-mobile-menu"', false)
            ->assertSee('w-[82vw] max-w-[360px]', false)
            ->assertSee('-translate-x-full', false)
            ->assertSee('YOUR LOCATION')
            ->assertSee('Book trusted professionals for your home.')
            ->assertSee('All Services')
            ->assertSee('My Bookings')
            ->assertSee('About Mistri Da')
            ->assertSee('Trusted Home Services at Your Doorstep')
            ->assertSee('Mistri Da &bull; Home Services Made Easy', false)
            ->getContent();

        $this->assertSame(1, substr_count($guestHtml, 'id="website-mobile-menu"'));
        $drawerGuest = substr($guestHtml, (int) strpos($guestHtml, 'id="website-mobile-menu"'));
        $drawerGuest = substr($drawerGuest, 0, (int) strpos($drawerGuest, '</aside>'));
        $this->assertStringContainsString('Welcome to Mistri Da', $drawerGuest);
        $this->assertStringContainsString('bg-[#FFF1E6]', $drawerGuest);
        $this->assertStringNotContainsString('My Profile', $drawerGuest);
        $this->assertStringNotContainsString('/admin', $drawerGuest);
        $this->assertStringNotContainsString('/partner', $drawerGuest);

        $customer = User::create([
            'name' => 'Ananya Roy',
            'email' => 'ananya@example.com',
            'phone' => '+919831199099',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $authHtml = $this->actingAs($customer)
            ->get(route('website.home'))
            ->assertOk()
            ->getContent();

        $drawerAuth = substr($authHtml, (int) strpos($authHtml, 'id="website-mobile-menu"'));
        $drawerAuth = substr($drawerAuth, 0, (int) strpos($drawerAuth, '</aside>'));
        $this->assertStringContainsString('Ananya Roy', $drawerAuth);
        $this->assertStringContainsString('My Profile', $drawerAuth);
        $this->assertStringContainsString('Logout', $drawerAuth);
        $this->assertStringNotContainsString('/admin', $drawerAuth);
    }
}
