<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Offers\Index as OffersIndex;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\NotificationDeliveryLog;
use App\Models\MarketingCampaign;
use App\Models\MistriProfile;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\PromotionalBanner;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\OffersMarketingService;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2OffersMarketingTest extends TestCase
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
            'phone' => '+9192222'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        if ($role === 'customer') {
            CustomerProfile::create(['user_id' => $user->id]);
        }

        return $user;
    }

    protected function makeMistri(string $suffix, ServiceCategory $cat): User
    {
        $user = User::factory()->create([
            'phone' => '+9193333'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-OF-'.$suffix,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
        ]);

        $profile->categories()->attach($cat->id, ['is_active' => true]);

        $city = \App\Models\City::firstOrCreate(['slug' => 'kolkata-offers'], ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = \App\Models\ServiceArea::firstOrCreate(['pincode' => '700091', 'city_id' => $city->id], ['name' => 'Salt Lake', 'is_active' => true]);
        $profile->serviceAreas()->syncWithoutDetaching([$area->id => ['is_primary' => true]]);

        for ($day = 0; $day <= 6; $day++) {
            \App\Models\MistriAvailability::firstOrCreate(
                ['mistri_profile_id' => $profile->id, 'day_of_week' => $day],
                ['start_time' => '09:00:00', 'end_time' => '21:00:00', 'is_active' => true]
            );
        }

        return $user;
    }

    public function test_offer_permissions_crud_validation_and_safe_delete(): void
    {
        $admin = $this->makeUser('admin', '00001');
        $staff = $this->makeUser('staff', '00002');
        $customer = $this->makeUser('customer', '00003');

        $this->actingAs($customer, 'web')->get('/admin/offers')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/offers')->assertForbidden();
        $this->actingAs($admin, 'web')->get('/admin/offers')->assertOk();

        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/admin/offers')->assertForbidden();

        Sanctum::actingAs($admin, ['admin']);

        // Invalid date range rejected
        $this->postJson('/api/v1/admin/offers', [
            'title' => 'Bad Dates',
            'code' => 'BADDATE',
            'offer_type' => 'fixed',
            'discount_value' => 50,
            'starts_at' => '2026-12-20 10:00:00',
            'expires_at' => '2026-12-10 10:00:00',
        ])->assertUnprocessable();

        // Create valid offer
        $created = $this->postJson('/api/v1/admin/offers', [
            'title' => 'Winter 20% Off',
            'code' => 'winter20',
            'offer_type' => 'percentage',
            'discount_value' => 20,
            'min_booking_amount' => 300,
            'max_discount_amount' => 150,
            'usage_limit' => 10,
            'per_customer_limit' => 2,
            'is_active' => true,
        ])->assertStatus(201);

        $offerId = (int) $created->json('data.id');
        $this->assertSame('WINTER20', $created->json('data.code'));

        // Duplicate code rejected (case-insensitive)
        $this->postJson('/api/v1/admin/offers', [
            'title' => 'Duplicate',
            'code' => 'WINTER20',
            'offer_type' => 'fixed',
            'discount_value' => 50,
        ])->assertUnprocessable();

        // Update & toggle
        $this->putJson("/api/v1/admin/offers/{$offerId}", [
            'title' => 'Winter 25% Off',
            'code' => 'WINTER20',
            'offer_type' => 'percentage',
            'discount_value' => 25,
            'min_booking_amount' => 300,
            'max_discount_amount' => 150,
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.title', 'Winter 25% Off');

        $this->patchJson("/api/v1/admin/offers/{$offerId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Safe delete allowed when no redemptions exist
        $offer = Offer::query()->findOrFail($offerId);
        app(OffersMarketingService::class)->deleteOffer($offer, $admin);
        $this->assertSoftDeleted('offers', ['id' => $offerId]);
    }

    public function test_coupon_validation_caps_limits_booking_redemption_and_cancellation_release(): void
    {
        $admin = $this->makeUser('admin', '10001');
        $customer1 = $this->makeUser('customer', '10002');
        $customer2 = $this->makeUser('customer', '10003');

        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'pricing_type' => 'fixed',
            'base_price' => 500.00,
            'inspection_fee' => 100.00,
            'is_active' => true,
        ]);
        $mistri = $this->makeMistri('10004', $cat);

        $serviceLayer = app(OffersMarketingService::class);

        // Percentage offer capped at max_discount_amount (20% of 600 = 120, capped at 100)
        $pctOffer = $serviceLayer->saveOffer([
            'title' => 'Festive 20',
            'code' => 'FEST20',
            'offer_type' => 'percentage',
            'discount_value' => 20,
            'min_booking_amount' => 400,
            'max_discount_amount' => 100,
            'usage_limit' => 2,
            'per_customer_limit' => 1,
            'is_active' => true,
        ], $admin);

        // Expired offer
        $serviceLayer->saveOffer([
            'title' => 'Expired',
            'code' => 'OLD10',
            'offer_type' => 'fixed',
            'discount_value' => 50,
            'expires_at' => CarbonImmutable::now('Asia/Kolkata')->subDay()->toDateTimeString(),
            'is_active' => true,
        ], $admin);

        Sanctum::actingAs($customer1, ['customer']);

        // Customer validates valid coupon via API
        $this->postJson('/api/v1/customer/offers/validate-coupon', [
            'coupon_code' => 'fest20',
            'service_id' => $service->id,
            'booking_amount' => 600,
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 100)
            ->assertJsonPath('data.final_amount', 500);

        // Below min booking amount fails
        $this->postJson('/api/v1/customer/offers/validate-coupon', [
            'coupon_code' => 'FEST20',
            'service_id' => $service->id,
            'booking_amount' => 250,
        ])->assertUnprocessable();

        // Expired coupon fails
        $this->postJson('/api/v1/customer/offers/validate-coupon', [
            'coupon_code' => 'OLD10',
            'service_id' => $service->id,
            'booking_amount' => 600,
        ])->assertUnprocessable();

        $futureDate = CarbonImmutable::now('Asia/Kolkata')->addDays(2)->toDateString();

        // Create booking with coupon applied
        $areaId = $mistri->mistriProfile->serviceAreas()->value('service_areas.id');
        $bookingResp = $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $areaId,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Salt Lake, Kolkata',
            'problem_description' => 'Leaking kitchen tap',
            'coupon_code' => 'FEST20',
        ])->assertStatus(201);

        $bookingId = (int) $bookingResp->json('data.id');
        $booking = Booking::query()->findOrFail($bookingId);

        $this->assertSame($pctOffer->id, $booking->offer_id);
        $this->assertSame('FEST20', $booking->coupon_code_snapshot);
        $this->assertEquals(100.00, (float) $booking->discount_amount_snapshot);
        $this->assertEquals(500.00, (float) $booking->estimated_total_snapshot);

        $pctOffer->refresh();
        $this->assertSame(1, $pctOffer->redemption_count);

        // Safe delete blocked when redemption exists
        try {
            $serviceLayer->deleteOffer($pctOffer, $admin);
            $this->fail('Expected ValidationException when deleting offer with redemptions.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('offer', $e->errors());
        }

        // Per-customer limit blocks second use by customer1
        $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $service->id,
            'mistri_id' => $mistri->id,
            'service_area_id' => $areaId,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '13:00',
            'address_line' => 'Salt Lake, Kolkata',
            'problem_description' => 'Second tap',
            'coupon_code' => 'FEST20',
        ])->assertUnprocessable();

        // Customer redemptions only shows customer1's redemptions, not customer2's
        $this->getJson('/api/v1/customer/offers/redemptions')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        Sanctum::actingAs($customer2, ['customer']);
        $this->getJson('/api/v1/customer/offers/redemptions')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        // Cancel customer1's booking -> redemption is released and used_count decremented
        app(BookingService::class)->cancelBooking($customer1, $bookingId, 'Changed plans');

        $redemption = OfferRedemption::query()->where('booking_id', $bookingId)->firstOrFail();
        $this->assertSame('released', $redemption->status);
        $this->assertNotNull($redemption->released_at);

        $pctOffer->refresh();
        $this->assertSame(0, $pctOffer->redemption_count);
    }

    public function test_campaigns_idempotent_dispatch_banners_and_livewire_admin_ui(): void
    {
        Storage::fake('public');

        $admin = $this->makeUser('admin', '20001');
        $customer1 = $this->makeUser('customer', '20002');
        $customer2 = $this->makeUser('customer', '20003');

        Sanctum::actingAs($admin, ['admin']);

        $offerResp = $this->postJson('/api/v1/admin/offers', [
            'title' => 'Monsoon Flat 75',
            'code' => 'RAIN75',
            'offer_type' => 'fixed',
            'discount_value' => 75,
            'is_active' => true,
        ])->assertStatus(201);
        $offerId = (int) $offerResp->json('data.id');

        // Selected customers campaign
        $campResp = $this->postJson('/api/v1/admin/offers/campaigns', [
            'name' => 'VIP Monsoon Offer',
            'description' => 'Use code RAIN75 on your next booking.',
            'campaign_type' => 'promo',
            'offer_id' => $offerId,
            'target_audience' => 'selected_customers',
            'target_user_ids' => [$customer1->id],
            'status' => 'active',
        ])->assertStatus(201);
        $campaignId = (int) $campResp->json('data.id');

        // First dispatch sends 1 notification; second dispatch is idempotent (0)
        $this->postJson("/api/v1/admin/offers/campaigns/{$campaignId}/dispatch")
            ->assertOk()
            ->assertJsonPath('data.sent_count', 1);

        $this->postJson("/api/v1/admin/offers/campaigns/{$campaignId}/dispatch")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('campaign');

        $this->assertSame(1, NotificationDeliveryLog::query()->where('recipient_id', $customer1->id)->count());
        $this->assertSame(0, NotificationDeliveryLog::query()->where('recipient_id', $customer2->id)->count());

        // Banner upload + customer active banners endpoint
        $this->postJson('/api/v1/admin/offers/banners', [
            'title' => 'Monsoon Banner',
            'image' => UploadedFile::fake()->image('banner.png', 1200, 400),
            'display_position' => 'home_top',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertStatus(201);

        Sanctum::actingAs($customer1, ['customer']);
        $this->getJson('/api/v1/customer/banners')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Monsoon Banner');

        // Livewire Admin Offers UI across tabs
        $this->actingAs($admin, 'web');
        Livewire::test(OffersIndex::class)
            ->assertSee('RAIN75')
            ->set('activeTab', 'campaigns')
            ->assertSee('VIP Monsoon Offer')
            ->set('activeTab', 'banners')
            ->assertSee('Monsoon Banner')
            ->set('activeTab', 'analytics')
            ->assertSee('Total Offers');
    }
}
