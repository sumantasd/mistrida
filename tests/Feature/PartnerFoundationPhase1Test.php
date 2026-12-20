<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\BankDetails;
use App\Livewire\Partner\Bookings;
use App\Livewire\Partner\Login as PartnerLogin;
use App\Livewire\Partner\Onboarding;
use App\Livewire\Partner\Register as PartnerRegister;
use App\Models\City;
use App\Models\MistriBankAccount;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerFoundationPhase1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function seedCatalog(): array
    {
        $cat = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $skill = Skill::create([
            'service_category_id' => $cat->id,
            'name' => 'Wiring',
            'slug' => 'wiring',
            'is_active' => true,
        ]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'MCB Repair',
            'slug' => 'mcb-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ]);
        $city = City::create(['name' => 'Kolkata', 'slug' => 'kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'pincode' => '700091', 'is_active' => true]);

        return compact('cat', 'skill', 'service', 'city', 'area');
    }

    public function test_guest_access_to_partner_entry_and_all_required_routes_exist(): void
    {
        $this->get(route('partner.landing'))
            ->assertOk()
            ->assertSee('Partner Login')
            ->assertSee('Register as a Partner');

        $this->get(route('partner.login'))->assertOk()->assertSee('Partner Login');
        $this->get(route('partner.register'))->assertOk()->assertSee('Create Partner Account');
        $this->get(route('partner.onboarding'))->assertRedirect(route('login'));
        $this->get(route('partner.bank-details'))->assertRedirect(route('login'));
        $this->get(route('partner.profile.edit'))->assertRedirect(route('login'));
    }

    public function test_partner_password_registration_duplicate_rejection_and_login_isolation(): void
    {
        // 1. Register partner account with password
        Livewire::test(PartnerRegister::class)
            ->set('name', 'Ramesh Electrician')
            ->set('phone', '9876543210')
            ->set('email', 'ramesh@example.com')
            ->set('password', 'Partner123')
            ->set('password_confirmation', 'Partner123')
            ->call('registerAccountWithPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('partner.onboarding'));

        $partner = User::where('phone', '+919876543210')->firstOrFail();
        $this->assertTrue($partner->hasRole('mistri'));
        $this->assertNull($partner->phone_verified_at);
        $this->assertNotSame('Partner123', $partner->password);
        $this->assertTrue(Hash::check('Partner123', $partner->password));

        $profile = $partner->mistriProfile;
        $this->assertNotNull($profile);
        $this->assertSame(PartnerApplicationStatus::Draft, $profile->application_status);
        $this->assertSame(MistriVerificationStatus::Pending, $profile->verification_status);
        $this->assertFalse($profile->is_available);

        auth()->logout();

        // 2. Duplicate mobile rejected
        Livewire::test(PartnerRegister::class)
            ->set('name', 'Duplicate Partner')
            ->set('phone', '9876543210')
            ->set('password', 'Partner123')
            ->set('password_confirmation', 'Partner123')
            ->call('registerAccountWithPassword')
            ->assertHasErrors(['phone']);

        // 3. Invalid password rejected
        Livewire::test(PartnerLogin::class)
            ->set('phone', '9876543210')
            ->set('password', 'WrongPass123')
            ->call('loginWithPassword')
            ->assertHasErrors(['phone']);
        $this->assertGuest();

        // 4. Customer & Admin cannot login via Partner login
        $customer = User::factory()->create(['phone' => '+919811112222', 'password' => Hash::make('CustPass123'), 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $admin = User::factory()->create(['phone' => '+919822223333', 'password' => Hash::make('AdminPass123'), 'status' => UserStatus::Active]);
        $admin->assignRole('admin');

        Livewire::test(PartnerLogin::class)
            ->set('phone', '9811112222')
            ->set('password', 'CustPass123')
            ->call('loginWithPassword')
            ->assertHasErrors(['phone']);
        $this->assertGuest();

        Livewire::test(PartnerLogin::class)
            ->set('phone', '9822223333')
            ->set('password', 'AdminPass123')
            ->call('loginWithPassword')
            ->assertHasErrors(['phone']);
        $this->assertGuest();

        // Customer cannot access partner dashboard or get redirected there from /partner
        $this->actingAs($customer)->get(route('partner.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.landing'))->assertOk();
        auth()->logout();

        // 5. Valid Partner login regenerates session & redirects to smart /partner entry
        $oldSession = session()->getId();
        Livewire::test(PartnerLogin::class)
            ->set('phone', '9876543210')
            ->set('password', 'Partner123')
            ->set('remember', true)
            ->call('loginWithPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('partner.landing'));

        $this->assertAuthenticatedAs($partner);
        $this->assertNotSame($oldSession, session()->getId());
    }

    public function test_onboarding_persistence_submission_validation_kyc_isolation_and_smart_entry(): void
    {
        $fx = $this->seedCatalog();

        Livewire::test(PartnerRegister::class)
            ->set('name', 'Suresh Plumber')
            ->set('phone', '9830099887')
            ->set('password', 'Partner123')
            ->set('password_confirmation', 'Partner123')
            ->call('registerAccountWithPassword');

        $partner = User::where('phone', '+919830099887')->firstOrFail();
        $profile = $partner->mistriProfile;

        // Incomplete partner redirected from /partner to /partner/onboarding
        $this->actingAs($partner)->get(route('partner.landing'))->assertRedirect(route('partner.onboarding'));

        // Cannot submit incomplete application
        Livewire::test(Onboarding::class)
            ->call('submitApplication')
            ->assertHasErrors(['application']);

        // Complete steps 2 -> 8 with DB persistence
        Livewire::test(Onboarding::class)
            ->set('name', 'Suresh Kumar')
            ->set('gender', 'male')
            ->call('saveAndNext') // step 2 -> 3
            ->set('experience_years', 5)
            ->set('bio', 'Experienced residential electrician and wiring specialist.')
            ->call('saveAndNext') // step 3 -> 4
            ->set('selectedCategoryIds', [$fx['cat']->id])
            ->set('selectedSkillIds', [$fx['skill']->id])
            ->call('saveAndNext') // step 4 -> 5
            ->set("servicePrices.{$fx['service']->id}", '350')
            ->call('saveAndNext') // step 5 -> 6
            ->set('city', 'Kolkata')
            ->set('state', 'West Bengal')
            ->set('pincode', '700091')
            ->set('selectedAreaIds', [$fx['area']->id])
            ->call('saveAndNext') // step 6 -> 7
            ->set('documentType', 'aadhaar')
            ->set('documentNumber', '123456789012')
            ->set('documentFile', UploadedFile::fake()->image('aadhaar.jpg'))
            ->call('saveAndNext') // step 7 -> 8
            ->set('account_holder_name', 'Suresh Kumar')
            ->set('bank_name', 'State Bank of India')
            ->set('account_number', '123456789012')
            ->set('ifsc_code', 'SBIN0001234')
            ->set('account_type', 'savings')
            ->call('saveAndNext') // step 8 -> 9
            ->assertSet('step', 9)
            ->call('submitApplication')
            ->assertRedirect(route('partner.landing'));

        $profile->refresh();
        $this->assertSame(PartnerApplicationStatus::PendingReview, $profile->application_status);
        $this->assertNotNull($profile->application_submitted_at);

        // Bank account encrypted & masked
        $bank = MistriBankAccount::where('mistri_profile_id', $profile->id)->firstOrFail();
        $this->assertSame('********9012', $bank->account_number_masked);
        $this->assertStringNotContainsString('123456789012', json_encode($bank->toArray()));

        // Pending partner redirects from /partner to /partner/status and cannot accept bookings
        $this->get(route('partner.landing'))
            ->assertRedirect(route('partner.status'));

        $this->get(route('partner.status'))
            ->assertOk()
            ->assertSee('Pending Review');

        Livewire::test(Bookings::class)
            ->call('acceptBooking', 999)
            ->assertSee('Only approved and active partners can accept bookings.');

        // KYC isolation: another partner cannot access Suresh's KYC document
        $doc = MistriDocument::where('mistri_profile_id', $profile->id)->firstOrFail();
        $otherPartner = User::factory()->create(['phone' => '+919800011122', 'status' => UserStatus::Active]);
        $otherPartner->assignRole('mistri');
        MistriProfile::create(['user_id' => $otherPartner->id, 'provider_code' => 'MST-OTHER']);

        $this->actingAs($otherPartner)
            ->get(route('partner.kyc.document', $doc->id))
            ->assertForbidden();

        // Approved partner redirected from /partner -> /partner/dashboard
        $profile->forceFill([
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
        ])->save();

        $this->actingAs($partner)
            ->get(route('partner.landing'))
            ->assertRedirect(route('partner.dashboard'));
    }
}
