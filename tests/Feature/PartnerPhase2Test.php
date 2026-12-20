<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Partner\Areas;
use App\Livewire\Partner\Availability;
use App\Livewire\Partner\Pricing;
use App\Livewire\Partner\Profile;
use App\Livewire\Partner\Services;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Partner\PartnerOnboardingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function makePartner(string $phone = '+919876500001'): array
    {
        $user = User::factory()->create([
            'name' => 'Ramesh Partner',
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-P2-'.$user->id,
            'gender' => 'male',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);

        return [$user, $profile];
    }

    private function seedCatalog(): array
    {
        $cat1 = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'electrical', 'is_active' => true, 'sort_order' => 1]);
        $cat2 = ServiceCategory::create(['name' => 'Plumbing Service', 'slug' => 'plumbing', 'is_active' => true, 'sort_order' => 2]);
        $sub1 = ServiceCategory::create(['parent_id' => $cat1->id, 'name' => 'Switches', 'slug' => 'switches', 'is_active' => true, 'sort_order' => 1]);
        $sub2 = ServiceCategory::create(['parent_id' => $cat2->id, 'name' => 'Taps', 'slug' => 'taps', 'is_active' => true, 'sort_order' => 1]);
        $skill1 = Skill::create(['service_category_id' => $cat1->id, 'name' => 'MCB Wiring', 'slug' => 'mcb-wiring', 'is_active' => true]);
        $srv1 = Service::create(['category_id' => $cat1->id, 'subcategory_id' => $sub1->id, 'name' => 'Switchboard Repair', 'slug' => 'switchboard-repair', 'pricing_type' => 'fixed', 'base_price' => 299, 'is_active' => true]);
        $srv2 = Service::create(['category_id' => $cat2->id, 'subcategory_id' => $sub2->id, 'name' => 'Tap Replacement', 'slug' => 'tap-replacement', 'pricing_type' => 'fixed', 'base_price' => 399, 'is_active' => true]);
        $city = City::create(['name' => 'Kolkata', 'slug' => 'kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'pincode' => '700091', 'is_active' => true]);

        return compact('cat1', 'cat2', 'skill1', 'srv1', 'srv2', 'city', 'area');
    }

    public function test_partner_profile_update_photo_lifecycle_and_mobile_immutability(): void
    {
        [$user, $profile] = $this->makePartner();
        $this->actingAs($user);

        $photo1 = UploadedFile::fake()->image('p1.jpg', 800, 800);
        Livewire::test(Profile::class)
            ->set('name', 'Ramesh Kumar')
            ->set('displayName', 'Ramesh Electricals')
            ->set('phone', '+919999999999') // attempt spoof
            ->set('email', 'ramesh.p@example.com')
            ->set('alternatePhone', '9830011223')
            ->set('dob', '1990-02-15')
            ->set('preferredLanguage', 'hi')
            ->set('headline', 'Certified Residential Electrician')
            ->set('experienceYears', 7)
            ->set('bio', '7 years residential wiring & fault diagnosis.')
            ->set('workHistory', 'Lead electrician at Metro Services')
            ->set('languagesText', 'Hindi, Bengali, English')
            ->set('addressLine', 'House 12, Block B')
            ->set('city', 'Kolkata')
            ->set('state', 'West Bengal')
            ->set('pincode', '700091')
            ->set('photo', $photo1)
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $profile->refresh();

        $this->assertSame('Ramesh Kumar', $user->name);
        $this->assertSame('+919876500001', $user->phone); // immutable
        $this->assertSame('ramesh.p@example.com', $user->email);
        $this->assertNotNull($user->avatar_path);
        $this->assertStringStartsWith('profiles/', $user->avatar_path);
        $this->assertStringEndsWith('.webp', $user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);

        $this->assertSame('Ramesh Electricals', $profile->display_name);
        $this->assertSame('Certified Residential Electrician', $profile->headline);
        $this->assertSame('+919830011223', $profile->alternate_phone);
        $this->assertSame(['Hindi', 'Bengali', 'English'], $profile->languages);
        $this->assertSame('700091', $profile->pincode);

        $firstPhotoPath = $user->avatar_path;
        Livewire::test(Profile::class)->call('removeProfilePhoto')->assertHasNoErrors();
        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($firstPhotoPath);
    }

    public function test_partner_multi_category_service_selection_pricing_areas_availability_and_completion(): void
    {
        $fx = $this->seedCatalog();
        [$user, $profile] = $this->makePartner('+919876500002');
        $profile->update([
            'application_status' => \App\Enums\PartnerApplicationStatus::ProfileIncomplete,
            'verification_status' => \App\Enums\MistriVerificationStatus::Pending,
        ]);
        $this->actingAs($user);

        // Multi-category & multi-service selection (including duplicate IDs deduplicated)
        Livewire::test(Services::class)
            ->set('selectedCategoryIds', [$fx['cat1']->id, $fx['cat2']->id, $fx['cat1']->id])
            ->set('selectedSkillIds', [$fx['skill1']->id])
            ->set('selectedServiceIds', [$fx['srv1']->id, $fx['srv2']->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2, $profile->categories()->count());
        $this->assertSame(2, MistriServicePrice::where('mistri_profile_id', $profile->id)->where('is_active', true)->count());

        // Fixed + Quote-based pricing
        Livewire::test(Pricing::class)
            ->set("pricingTypes.{$fx['srv1']->id}", 'fixed')
            ->set("prices.{$fx['srv1']->id}", '450')
            ->call('saveServicePrice', $fx['srv1']->id)
            ->assertHasNoErrors()
            ->set("pricingTypes.{$fx['srv2']->id}", 'quote_based')
            ->call('saveServicePrice', $fx['srv2']->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('mistri_service_prices', [
            'mistri_profile_id' => $profile->id,
            'service_id' => $fx['srv1']->id,
            'price' => 450.00,
            'pricing_type' => 'fixed',
        ]);
        $this->assertDatabaseHas('mistri_service_prices', [
            'mistri_profile_id' => $profile->id,
            'service_id' => $fx['srv2']->id,
            'price' => 0.00,
            'pricing_type' => 'quote_based',
        ]);

        // Service areas & PIN validation
        Livewire::test(Areas::class)
            ->set('city', 'Kolkata')
            ->set('state', 'West Bengal')
            ->set('serviceRadiusKm', 15)
            ->set('newPincode', '700091')
            ->call('addPincode')
            ->set('newPincode', '700091') // duplicate ignored
            ->call('addPincode')
            ->set('newPincode', '12345') // invalid 5-digit PIN rejected
            ->call('addPincode')
            ->assertHasErrors(['newPincode'])
            ->set('selectedAreaIds', [$fx['area']->id])
            ->call('save')
            ->assertHasNoErrors();

        $profile->refresh();
        $this->assertSame(['700091'], $profile->service_pincodes);
        $this->assertSame(15, $profile->service_radius_km);

        // Weekly availability + overlap rejection
        Livewire::test(Availability::class)
            ->set('dayOfWeek', 1)
            ->set('startTime', '09:00')
            ->set('endTime', '13:00')
            ->call('addSlot')
            ->assertSet('errorMessage', null)
            ->set('dayOfWeek', 1)
            ->set('startTime', '12:00') // overlaps 09:00-13:00
            ->set('endTime', '16:00')
            ->call('addSlot')
            ->assertSet('errorMessage', fn ($val) => is_string($val) && $val !== '');

        // Completion calculator reflects real saved sections
        $profile->forceFill(['experience_years' => 5, 'bio' => 'Pro technician'])->save();
        $summary = app(PartnerOnboardingService::class)->completionSummary($profile->fresh());
        $this->assertTrue($summary['sections']['services']['completed']);
        $this->assertTrue($summary['sections']['pricing']['completed']);
        $this->assertTrue($summary['sections']['areas']['completed']);
        $this->assertTrue($summary['sections']['availability']['completed']);
        $this->assertFalse($summary['sections']['kyc']['completed']);
        $this->assertFalse($summary['sections']['bank']['completed']);
    }

    public function test_customer_cannot_access_partner_phase2_routes(): void
    {
        $customer = User::factory()->create(['phone' => '+919876500099', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->actingAs($customer)->get(route('partner.profile'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.services'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.pricing'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.areas'))->assertForbidden();
        $this->actingAs($customer)->get(route('partner.availability'))->assertForbidden();
    }

    public function test_partner_dob_indian_format_calendar_conversion_and_validation(): void
    {
        [$user, $profile] = $this->makePartner('+919876500088');
        $profile->forceFill([
            'application_status' => PartnerApplicationStatus::ProfileIncomplete,
            'verification_status' => MistriVerificationStatus::Pending,
        ])->save();
        $this->actingAs($user);

        // Renders custom DD/MM/YYYY picker (no native <input type="date">)
        Livewire::test(\App\Livewire\Partner\Onboarding::class)
            ->set('step', 2)
            ->assertSee('placeholder="DD/MM/YYYY"', false)
            ->assertSee('data-indian-datepicker', false)
            ->assertDontSee('type="date"', false)
            ->set('name', 'Ramesh Partner')
            ->set('gender', 'male')
            ->set('dob', '27/01/1998')
            ->call('saveAndNext')
            ->assertHasNoErrors();

        $this->assertSame('1998-01-27', $profile->fresh()->dob?->format('Y-m-d'));

        // Displays stored YYYY-MM-DD back as DD/MM/YYYY in both Onboarding and Profile
        Livewire::test(\App\Livewire\Partner\Onboarding::class)
            ->assertSet('dob', '27/01/1998');

        Livewire::test(Profile::class)
            ->assertSet('dob', '27/01/1998')
            ->assertSee('placeholder="DD/MM/YYYY"', false)
            ->assertDontSee('type="date"', false)
            // Impossible date 31/02/1998 rejected
            ->set('dob', '31/02/1998')
            ->call('save')
            ->assertHasErrors(['dob'])
            // US format 01/27/1998 rejected
            ->set('dob', '01/27/1998')
            ->call('save')
            ->assertHasErrors(['dob'])
            // Future date rejected
            ->set('dob', now()->addDay()->format('d/m/Y'))
            ->call('save')
            ->assertHasErrors(['dob'])
            // Valid DD/MM/YYYY accepted
            ->set('dob', '15/08/1995')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('1995-08-15', $profile->fresh()->dob?->format('Y-m-d'));
    }
}
