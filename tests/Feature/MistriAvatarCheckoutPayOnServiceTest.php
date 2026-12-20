<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Livewire\Mistri\Dashboard as MistriDashboard;
use App\Livewire\Website\AvailableMistris;
use App\Livewire\Website\BookMistri;
use App\Models\Booking;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Support\MistriAvatar;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MistriAvatarCheckoutPayOnServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_gender_based_mistri_avatars_never_expose_original_uploaded_photos(): void
    {
        $cat = ServiceCategory::create(['name' => 'Electrical Service', 'slug' => 'electrical-service', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Switchboard Service',
            'slug' => 'switchboard-service',
            'pricing_type' => 'fixed',
            'base_price' => 300.00,
            'is_active' => true,
        ]);

        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'is_active' => true]);

        $male = $this->makeMistri('Male Mistri', '+919444400001', 'MD-M1', 'male', 'personal/male-secret.jpg', $cat->id, $area->id);
        $female = $this->makeMistri('Female Mistri', '+919444400002', 'MD-F1', 'female', 'personal/female-secret.jpg', $cat->id, $area->id);
        $neutral = $this->makeMistri('Neutral Mistri', '+919444400003', 'MD-N1', null, 'personal/neutral-secret.jpg', $cat->id, $area->id);

        $this->assertStringEndsWith(MistriAvatar::MALE_PATH, $male->mistriProfile->avatarUrl());
        $this->assertStringEndsWith(MistriAvatar::FEMALE_PATH, $female->mistriProfile->avatarUrl());
        $this->assertStringEndsWith(MistriAvatar::NEUTRAL_PATH, $neutral->mistriProfile->avatarUrl());

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]]);

        $this->get('/services/switchboard-service/mistris')
            ->assertOk()
            ->assertSee(MistriAvatar::MALE_PATH)
            ->assertSee(MistriAvatar::FEMALE_PATH)
            ->assertSee(MistriAvatar::NEUTRAL_PATH)
            ->assertDontSee('personal/male-secret.jpg')
            ->assertDontSee('personal/female-secret.jpg')
            ->assertDontSee('personal/neutral-secret.jpg');

        $this->get('/mistris/MD-F1?service=switchboard-service')
            ->assertOk()
            ->assertSee(MistriAvatar::FEMALE_PATH)
            ->assertDontSee('personal/female-secret.jpg');

        $this->get('/services/switchboard-service/book/MD-M1')
            ->assertOk()
            ->assertSee(MistriAvatar::MALE_PATH)
            ->assertDontSee('personal/male-secret.jpg');
    }

    public function test_available_mistris_filters_sorting_empty_rating_and_view_profile_ui(): void
    {
        $cat = ServiceCategory::create(['name' => 'Appliance Repair', 'slug' => 'appliance-repair', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Washing Machine Service',
            'slug' => 'washing-machine-service',
            'pricing_type' => 'fixed',
            'base_price' => 549.00,
            'is_active' => true,
        ]);

        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'is_active' => true]);

        $rated = $this->makeMistri('Rahul Das', '+919777700001', 'MD-R1', 'male', null, $cat->id, $area->id);
        $rated->mistriProfile->update(['avg_rating' => 4.8, 'total_reviews' => 124, 'experience_years' => 6, 'total_jobs_completed' => 350]);
        MistriServicePrice::create(['mistri_profile_id' => $rated->mistriProfile->id, 'service_id' => $service->id, 'price' => 900.00, 'is_active' => true]);

        $newMistri = $this->makeMistri('Priya Sarkar', '+919777700002', 'MD-P1', 'female', null, $cat->id, $area->id);
        $newMistri->mistriProfile->update(['avg_rating' => 0, 'total_reviews' => 0, 'experience_years' => 2, 'total_jobs_completed' => 0]);
        MistriServicePrice::create(['mistri_profile_id' => $newMistri->mistriProfile->id, 'service_id' => $service->id, 'price' => 700.00, 'is_active' => true]);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/services/washing-machine-service/mistris')
            ->assertOk()
            ->assertSee('Available Professionals for Washing Machine Service')
            ->assertSee('Starting at')
            ->assertSee('700')
            ->assertSee('900')
            ->assertSee('4.8')
            ->assertSee('124 Reviews')
            ->assertSee('New Mistri')
            ->assertSee('No reviews yet')
            ->assertSee('Details')
            ->assertSee('Book Now')
            ->assertSee('/mistris/MD-R1?service=washing-machine-service')
            ->assertSee('/services/washing-machine-service/book/MD-R1')
            ->assertDontSee('Call Now')
            ->assertDontSee('+919777700001')
            ->assertDontSee('+919777700002');

        Livewire::test(AvailableMistris::class, ['service' => $service])
            ->set('city', 'Kolkata')
            ->set('minRating', '3.0')
            ->assertSee('Rahul Das')
            ->assertDontSee('Priya Sarkar')
            ->call('clearFilters')
            ->set('city', 'Kolkata')
            ->set('minExperience', '5')
            ->assertSee('Rahul Das')
            ->assertDontSee('Priya Sarkar')
            ->call('clearFilters')
            ->set('city', 'Kolkata')
            ->set('sort', 'lowest_price')
            ->assertSee('Rahul Das')
            ->set('sort', 'highest_price')
            ->assertSee('Priya Sarkar');
    }

    public function test_checkout_inspection_fee_and_pay_on_service_payment_lifecycle(): void
    {
        $cat = ServiceCategory::create(['name' => 'Plumbing Service', 'slug' => 'plumbing-service', 'is_active' => true]);
        $serviceWithFee = Service::create([
            'category_id' => $cat->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'pricing_type' => 'fixed',
            'base_price' => 449.00,
            'inspection_fee' => 99.00,
            'is_active' => true,
        ]);
        $serviceWithoutFee = Service::create([
            'category_id' => $cat->id,
            'name' => 'Pipe Check',
            'slug' => 'pipe-check',
            'pricing_type' => 'fixed',
            'base_price' => 300.00,
            'inspection_fee' => 0.00,
            'is_active' => true,
        ]);

        $city = City::create(['name' => 'Kolkata', 'state' => 'West Bengal', 'slug' => 'kolkata', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Salt Lake', 'is_active' => true]);
        $mistri = $this->makeMistri('Rohan Mistri', '+919555500001', 'MD-PAY-01', 'male', null, $cat->id, $area->id);
        $otherMistri = $this->makeMistri('Other Mistri', '+919555500002', 'MD-PAY-02', 'male', null, $cat->id, $area->id);

        $customer = User::factory()->create(['name' => 'Payal Customer', 'phone' => '+919666600001', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $admin = User::factory()->create(['status' => UserStatus::Active]);
        $admin->assignRole('super_admin');
        CommissionRule::create([
            'name' => 'Default Platform Commission',
            'scope_type' => 'global',
            'commission_type' => 'percentage',
            'commission_value' => 15.00,
            'effective_from' => now()->subDay()->toDateString(),
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        // Without inspection fee: Inspection Fee line is hidden and total = 300.00
        Livewire::actingAs($customer)
            ->test(BookMistri::class, ['service' => $serviceWithoutFee, 'profile' => $mistri->mistriProfile])
            ->assertDontSee('Inspection Fee')
            ->assertSee('300.00')
            ->assertSee('Pay on Service');

        // With inspection fee: 449.00 + 99.00 = 548.00, Pay on Service creates Pending payment
        $date = now('Asia/Kolkata')->addDays(2)->toDateString();
        Livewire::actingAs($customer)
            ->test(BookMistri::class, ['service' => $serviceWithFee, 'profile' => $mistri->mistriProfile])
            ->assertSee('Inspection Fee')
            ->assertSee('548.00')
            ->set('service_area_id', (string) $area->id)
            ->set('scheduled_date', $date)
            ->set('scheduled_time', '10:00')
            ->set('address_line', 'Sector 5, Salt Lake')
            ->set('problem_description', 'Kitchen tap dripping')
            ->call('submitBooking')
            ->assertHasNoErrors();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame('548.00', $booking->estimated_total_snapshot);
        $this->assertSame('99.00', $booking->inspection_fee_snapshot);

        $payment = Payment::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(PaymentMethod::CashOnService, $payment->payment_method);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame('548.00', $payment->amount);

        // Customer sees Pending Pay on Service on booking detail page
        $this->actingAs($customer)
            ->get("/customer/bookings/{$booking->id}")
            ->assertOk()
            ->assertSee('Pay on Service')
            ->assertSee('Pending')
            ->assertSee(MistriAvatar::MALE_PATH);

        // Unauthorized Mistri cannot mark another Mistri's payment as collected
        Livewire::actingAs($otherMistri)
            ->test(MistriDashboard::class)
            ->call('collectPayOnService', $booking->id)
            ->assertForbidden();

        // Assigned Mistri accepts (auto-confirms) -> Mistri starts -> completes -> marks Pay on Service collected
        Livewire::actingAs($mistri)
            ->test(MistriDashboard::class)
            ->call('acceptBooking', $booking->id)
            ->assertHasNoErrors();

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        Livewire::actingAs($mistri)
            ->test(MistriDashboard::class)
            ->call('startBooking', $booking->id)
            ->call('completeBooking', $booking->id)
            ->call('collectPayOnService', $booking->id)
            ->assertHasNoErrors();

        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    private function makeMistri(
        string $name,
        string $phone,
        string $code,
        ?string $gender,
        ?string $avatarPath,
        int $categoryId,
        int $areaId,
    ): User {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'avatar_path' => $avatarPath,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => $code,
            'gender' => $gender,
            'verification_status' => MistriVerificationStatus::Verified->value,
            'verified_at' => now(),
            'is_available' => true,
            'experience_years' => 4,
        ]);
        $profile->categories()->attach($categoryId, ['is_active' => true]);
        $profile->serviceAreas()->attach($areaId, ['radius_km' => 10, 'is_primary' => true]);

        return $user;
    }
}
