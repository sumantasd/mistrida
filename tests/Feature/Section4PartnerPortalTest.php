<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Areas;
use App\Livewire\Partner\Availability;
use App\Livewire\Partner\Bookings;
use App\Livewire\Partner\Kyc;
use App\Livewire\Partner\Login;
use App\Livewire\Partner\Pricing;
use App\Livewire\Partner\Profile;
use App\Livewire\Partner\Register;
use App\Livewire\Partner\Services;
use App\Livewire\Partner\Support;
use App\Models\Booking;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\OtpVerification;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Admin\KycManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Section4PartnerPortalTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogFixture(): array
    {
        $cat = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'description' => 'Electrical work',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $sub = ServiceCategory::create([
            'parent_id' => $cat->id,
            'name' => 'Switches & Sockets',
            'slug' => 'electrical-service-switches-sockets',
            'description' => 'Switches',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $skill = Skill::create([
            'service_category_id' => $cat->id,
            'name' => 'Switches & Sockets',
            'slug' => 'electrical-switches',
            'is_active' => true,
        ]);
        $service = Service::create([
            'category_id' => $cat->id,
            'subcategory_id' => $sub->id,
            'name' => 'Switchboard Repair',
            'slug' => 'switchboard-repair',
            'short_description' => 'Switchboard repair',
            'description' => 'Detailed switchboard repair',
            'pricing_type' => 'inspection_based',
            'base_price' => 0,
            'is_active' => true,
        ]);
        $city = City::create([
            'name' => 'Kolkata',
            'slug' => 'kolkata',
            'state' => 'West Bengal',
            'is_active' => true,
        ]);
        $area = ServiceArea::create([
            'city_id' => $city->id,
            'name' => 'Salt Lake',
            'pincode' => '700091',
            'is_active' => true,
        ]);
        CommissionRule::create([
            'name' => 'Default Platform Commission',
            'scope_type' => 'global',
            'commission_type' => 'percentage',
            'commission_value' => 10.00,
            'effective_from' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);

        return compact('cat', 'sub', 'skill', 'service', 'city', 'area');
    }

    private function makePartner(string $phone = '9811110001', MistriVerificationStatus $status = MistriVerificationStatus::Verified): array
    {
        Role::findOrCreate('mistri', 'web');
        $user = User::factory()->create([
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-P'.$user->id,
            'gender' => 'male',
            'experience_years' => 4,
            'bio' => 'Experienced home technician.',
            'verification_status' => $status,
            'is_available' => true,
        ]);

        return [$user, $profile];
    }

    public function test_partner_9_step_registration_and_duplicate_mobile_prevention(): void
    {
        Storage::fake('local');
        $fx = $this->seedCatalogFixture();

        // Existing user with same phone prevents duplicate registration
        User::factory()->create(['phone' => '9876543210', 'status' => UserStatus::Active]);

        Livewire::test(Register::class)
            ->set('name', 'Ramesh Mistri')
            ->set('phone', '9876543210')
            ->call('sendOtp')
            ->assertHasErrors('phone');

        // Fresh partner registration
        $component = Livewire::test(Register::class)
            ->set('name', 'Suresh Electrician')
            ->set('phone', '9876543211')
            ->set('email', 'suresh@example.com')
            ->call('sendOtp')
            ->assertSet('otpSent', true);

        // Set known OTP hash for verification
        $otpRow = OtpVerification::query()->where('identifier', '9876543211')->latest('id')->firstOrFail();
        $otpRow->update(['otp_hash' => Hash::make('123456')]);

        $component
            ->set('otp', '123456')
            ->call('verifyOtp')
            ->assertSet('phoneVerified', true)
            ->call('nextStep')
            ->assertSet('step', 2)
            ->set('gender', 'male')
            ->set('serviceAreaSummary', 'Salt Lake')
            ->call('nextStep')
            ->assertSet('step', 3)
            ->set('experienceYears', 6)
            ->set('bio', 'Certified electrician with 6 years of residential wiring experience.')
            ->call('nextStep')
            ->assertSet('step', 4)
            ->set('selectedCategoryIds', [$fx['cat']->id])
            ->set('selectedSkillIds', [$fx['skill']->id])
            ->call('nextStep')
            ->assertSet('step', 5)
            ->set('selectedAreaIds', [$fx['area']->id])
            ->call('nextStep')
            ->assertSet('step', 6)
            ->set("servicePrices.{$fx['service']->id}", '450')
            ->call('nextStep')
            ->assertSet('step', 7)
            ->set('availabilityDays', [1, 2, 3, 4, 5])
            ->set('availabilityStart', '09:00')
            ->set('availabilityEnd', '18:00')
            ->call('nextStep')
            ->assertSet('step', 8)
            ->set('documentType', 'aadhaar')
            ->set('documentFile', UploadedFile::fake()->image('aadhaar.jpg'))
            ->call('nextStep')
            ->assertSet('step', 9)
            ->call('submit')
            ->assertRedirect(route('partner.dashboard'));

        $createdUser = User::query()->where('phone', '9876543211')->firstOrFail();
        $this->assertTrue($createdUser->hasRole('mistri'));

        $profile = $createdUser->mistriProfile;
        $this->assertNotNull($profile);
        $this->assertSame(MistriVerificationStatus::Pending, $profile->verification_status);
        $this->assertDatabaseHas('mistri_service_prices', [
            'mistri_profile_id' => $profile->id,
            'service_id' => $fx['service']->id,
            'price' => 450.00,
        ]);
        $this->assertSame(1, MistriDocument::query()->where('mistri_profile_id', $profile->id)->count());
    }

    public function test_partner_otp_login_and_rbac_isolation(): void
    {
        [$partner] = $this->makePartner('9811110002');
        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9811110003', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        // Guest redirected to login
        $this->get('/partner/dashboard')->assertRedirect('/login');

        // Customer blocked from partner portal
        $this->actingAs($customer)->get('/partner/dashboard')->assertForbidden();
        $this->actingAs($customer)->get('/partner/bookings')->assertForbidden();

        // Partner blocked from admin panel
        $this->actingAs($partner)->get('/md-control-center')->assertForbidden();

        // Partner OTP login
        $login = Livewire::test(Login::class)
            ->set('phone', '9811110002')
            ->call('sendOtp')
            ->assertSet('otpSent', true);

        $otpRow = OtpVerification::query()
            ->where('identifier', '9811110002')
            ->where('purpose', OtpPurpose::Login->value)
            ->latest('id')
            ->firstOrFail();
        $otpRow->update(['otp_hash' => Hash::make('654321')]);

        $login->set('otp', '654321')
            ->call('verifyOtp')
            ->assertRedirect(route('partner.dashboard'));
    }

    public function test_admin_kyc_approval_rejection_and_private_document_isolation(): void
    {
        Storage::fake('local');
        Role::findOrCreate('admin', 'web');
        Permission::findOrCreate('mistris.verify', 'web');
        $admin = User::factory()->create(['phone' => '9811110004', 'status' => UserStatus::Active]);
        $admin->assignRole('admin');
        $admin->givePermissionTo('mistris.verify');

        [$partner1, $profile1] = $this->makePartner('9811110005', MistriVerificationStatus::Pending);
        [$partner2] = $this->makePartner('9811110006', MistriVerificationStatus::Pending);

        $this->actingAs($partner1);
        Livewire::test(Kyc::class)
            ->set('documentType', 'pan')
            ->set('documentNumber', 'ABCDE1234F')
            ->set('documentFile', UploadedFile::fake()->image('pan.jpg'))
            ->call('uploadDocument')
            ->assertHasNoErrors();

        $doc = MistriDocument::query()->where('mistri_profile_id', $profile1->id)->firstOrFail();

        // Partner 1 can view own document; Partner 2 gets 403
        $this->actingAs($partner1)->get(route('partner.kyc.document', $doc->id))->assertOk();
        $this->actingAs($partner2)->get(route('partner.kyc.document', $doc->id))->assertForbidden();

        // Admin rejects with reason, then approves
        $kycService = app(KycManagementService::class);
        $kycService->rejectKyc($admin, $profile1->id, 'Image is blurry, please re-upload.');
        $this->assertSame(MistriVerificationStatus::Rejected, $profile1->fresh()->verification_status);
        $this->assertSame('Image is blurry, please re-upload.', $profile1->fresh()->kyc_rejection_reason);

        $kycService->approveKyc($admin, $profile1->id, 'Verified against PAN.');
        $this->assertSame(MistriVerificationStatus::Verified, $profile1->fresh()->verification_status);
    }

    public function test_partner_profile_services_pricing_areas_and_availability(): void
    {
        $fx = $this->seedCatalogFixture();
        [$partner, $profile] = $this->makePartner('9811110007');
        $profile->update([
            'application_status' => \App\Enums\PartnerApplicationStatus::ProfileIncomplete,
            'verification_status' => \App\Enums\MistriVerificationStatus::Pending,
        ]);
        $this->actingAs($partner);

        Livewire::test(Profile::class)
            ->set('name', 'Updated Partner Name')
            ->set('experienceYears', 8)
            ->set('bio', 'Updated professional bio.')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('Updated Partner Name', $partner->fresh()->name);

        Livewire::test(Services::class)
            ->set('selectedCategoryIds', [$fx['cat']->id])
            ->set('selectedSkillIds', [$fx['skill']->id])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertCount(1, $profile->fresh()->categories);

        Livewire::test(Pricing::class)
            ->set("prices.{$fx['service']->id}", '599')
            ->call('saveServicePrice', $fx['service']->id)
            ->assertHasNoErrors();
        $this->assertDatabaseHas('mistri_service_prices', [
            'mistri_profile_id' => $profile->id,
            'service_id' => $fx['service']->id,
            'price' => 599.00,
        ]);

        Livewire::test(Areas::class)
            ->set('selectedAreaIds', [$fx['area']->id])
            ->set('primaryAreaId', $fx['area']->id)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertCount(1, $profile->fresh()->serviceAreas);

        Livewire::test(Availability::class)
            ->set('dayOfWeek', 1)
            ->set('startTime', '09:00')
            ->set('endTime', '17:00')
            ->call('addSlot')
            ->assertHasNoErrors()
            ->set('leaveStartDate', now()->addDays(2)->toDateString())
            ->set('leaveEndDate', now()->addDays(3)->toDateString())
            ->set('leaveReason', 'Family event')
            ->call('addLeave')
            ->assertHasNoErrors();

        $this->assertSame(1, $profile->availabilities()->count());
        $this->assertSame(1, $profile->unavailableDates()->count());
    }

    public function test_partner_bookings_accept_reject_complete_pay_on_service_and_ownership(): void
    {
        $fx = $this->seedCatalogFixture();
        [$partner1] = $this->makePartner('9811110008');
        [$partner2] = $this->makePartner('9811110009');
        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9811110010', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $booking = Booking::create([
            'booking_number' => 'BK-S4-001',
            'customer_id' => $customer->id,
            'mistri_id' => $partner1->id,
            'service_id' => $fx['service']->id,
            'service_area_id' => $fx['area']->id,
            'service_name_snapshot' => $fx['service']->name,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00:00',
            'address_snapshot' => ['address_line' => 'Sector 5, Salt Lake'],
            'problem_description' => 'Switchboard sparking issue.',
            'status' => BookingStatus::Pending,
            'service_base_price_snapshot' => 500,
            'pricing_type_snapshot' => 'fixed',
            'estimated_total_snapshot' => 500,
            'request_expires_at' => now()->addHour(),
        ]);

        Payment::create([
            'payment_number' => 'PAY-S4-001',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner1->id,
            'amount' => 500,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Pending,
        ]);

        // Partner 1 accepts -> booking confirmed -> starts, completes, and records Pay on Service
        $this->actingAs($partner1);
        Livewire::test(Bookings::class)
            ->call('acceptBooking', $booking->id);

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        Livewire::test(Bookings::class)
            ->call('startBooking', $booking->id)
            ->call('completeBooking', $booking->id)
            ->call('collectPayOnService', $booking->id);

        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
        $this->assertSame($partner1->id, $booking->fresh()->mistri_id);
        $this->assertSame(PaymentStatus::Paid, $booking->payments()->firstOrFail()->status);

        // Partner 2 cannot act on Partner 1's booking
        $booking2 = Booking::create([
            'booking_number' => 'BK-S4-002',
            'customer_id' => $customer->id,
            'mistri_id' => $partner1->id,
            'service_id' => $fx['service']->id,
            'service_area_id' => $fx['area']->id,
            'service_name_snapshot' => $fx['service']->name,
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'scheduled_time' => '11:00:00',
            'address_snapshot' => ['address_line' => 'Sector 5, Salt Lake'],
            'problem_description' => 'Switchboard sparking issue.',
            'status' => BookingStatus::Pending,
            'service_base_price_snapshot' => 500,
            'pricing_type_snapshot' => 'fixed',
            'estimated_total_snapshot' => 500,
            'request_expires_at' => now()->addHour(),
        ]);

        $this->actingAs($partner2);
        Livewire::test(Bookings::class)
            ->call('acceptBooking', $booking2->id);
        $this->assertSame(BookingStatus::Pending, $booking2->fresh()->status);

        // Partner 1 rejects booking2 with mandatory reason -> customer-selected Mistri preserved in record
        $this->actingAs($partner1);
        Livewire::test(Bookings::class)
            ->call('openReject', $booking2->id)
            ->set('rejectionReason', 'Unavailable at that specific slot.')
            ->call('rejectBooking');
        $this->assertSame(BookingStatus::Rejected, $booking2->fresh()->status);
    }

    public function test_partner_all_routes_render_earnings_payouts_reviews_support_and_no_duplicate_routes(): void
    {
        $fx = $this->seedCatalogFixture();
        [$partner] = $this->makePartner('9811110011');
        Role::findOrCreate('customer', 'web');
        $customer = User::factory()->create(['phone' => '9811110012', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $booking = Booking::create([
            'booking_number' => 'BK-S4-003',
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'service_id' => $fx['service']->id,
            'service_area_id' => $fx['area']->id,
            'service_name_snapshot' => $fx['service']->name,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'address_snapshot' => ['address_line' => 'Salt Lake'],
            'problem_description' => 'Switchboard repair completed.',
            'status' => BookingStatus::Completed,
            'service_base_price_snapshot' => 500,
            'pricing_type_snapshot' => 'fixed',
            'estimated_total_snapshot' => 500,
            'request_expires_at' => now()->addHour(),
        ]);

        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'service_id' => $fx['service']->id,
            'rating' => 5,
            'comment' => 'Great punctual work.',
            'status' => 'approved',
        ]);

        // Public partner routes
        $this->get('/partner')->assertOk()->assertSee('Mistri Da');
        $this->get('/partner/register')->assertOk()->assertSee('Partner Registration');
        $this->get('/partner/login')->assertOk()->assertSee('Partner Login');

        // Authenticated partner routes
        $this->actingAs($partner);
        foreach ([
            '/partner/dashboard',
            '/partner/profile',
            '/partner/kyc',
            '/partner/services',
            '/partner/pricing',
            '/partner/areas',
            '/partner/availability',
            '/partner/bookings',
            '/partner/earnings',
            '/partner/payouts',
            '/partner/reviews',
            '/partner/support',
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // Support ticket creation
        Livewire::test(Support::class)
            ->set('subject', 'Need help with KYC')
            ->set('category', 'booking_issue')
            ->set('description', 'Please check my uploaded Aadhaar card.')
            ->call('submitTicket')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $partner->id,
            'subject' => 'Need help with KYC',
        ]);

        // Verify no duplicate route names
        $names = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name !== null && $name !== '') {
                $this->assertArrayNotHasKey($name, $names, "Duplicate route name: {$name}");
                $names[$name] = true;
            }
        }
    }
}
