<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Subscriptions\Index as SubscriptionsIndex;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\CustomerSubscription;
use App\Models\MistriProfile;
use App\Models\NotificationDeliveryLog;
use App\Models\Offer;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\GatewayConfigService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2SubscriptionsTest extends TestCase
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
            'phone' => '+9194444'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        if ($role === 'customer') {
            CustomerProfile::create(['user_id' => $user->id]);
        }

        return $user;
    }

    protected function makeMistri(string $suffix, ServiceCategory $cat, float $avgRating = 4.5, int $jobs = 10): User
    {
        $user = User::factory()->create([
            'phone' => '+9195555'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-SUB-'.$suffix,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
            'avg_rating' => $avgRating,
            'total_jobs_completed' => $jobs,
        ]);
        $profile->categories()->attach($cat->id, ['is_active' => true]);

        $city = \App\Models\City::firstOrCreate(['slug' => 'kolkata-sub'], ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]);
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

    protected function configureActiveRazorpayGateway(User $admin): void
    {
        $gatewayService = app(GatewayConfigService::class);
        $gatewayService->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_sub123',
            'key_secret' => 'rzp_secret_sub_xyz',
            'webhook_secret' => 'whsec_sub_123',
        ], $admin);
        $gatewayService->activateProvider('razorpay', $admin);
    }

    public function test_plan_crud_permissions_free_default_and_safe_delete(): void
    {
        $admin = $this->makeUser('admin', '00001');
        $staff = $this->makeUser('staff', '00002');
        $customer = $this->makeUser('customer', '00003');

        $this->actingAs($customer, 'web')->get('/admin/subscriptions')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/subscriptions')->assertForbidden();
        $this->actingAs($admin, 'web')->get('/admin/subscriptions')->assertOk();

        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/admin/subscriptions/plans')->assertForbidden();

        // Free default plan assigned automatically
        $this->getJson('/api/v1/customer/subscriptions/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.billing_interval_snapshot', 'free');

        $this->getJson('/api/v1/customer/subscriptions/benefits')
            ->assertOk()
            ->assertJsonPath('data.is_premium', false);

        // Admin creates plans
        Sanctum::actingAs($admin, ['admin']);
        $planResp = $this->postJson('/api/v1/admin/subscriptions/plans', [
            'name' => 'Gold Monthly',
            'slug' => 'gold-monthly',
            'billing_interval' => 'monthly',
            'price' => 199,
            'duration_days' => 30,
            'priority_access' => true,
            'exclusive_offers' => true,
            'special_support' => true,
            'booking_priority' => true,
            'is_active' => true,
            'display_order' => 1,
        ])->assertStatus(201);

        $planId = (int) $planResp->json('data.id');

        $this->putJson("/api/v1/admin/subscriptions/plans/{$planId}", [
            'name' => 'Gold Plus Monthly',
            'slug' => 'gold-monthly',
            'billing_interval' => 'monthly',
            'price' => 249,
            'duration_days' => 30,
            'priority_access' => true,
            'exclusive_offers' => true,
            'special_support' => true,
            'booking_priority' => true,
            'is_active' => true,
            'display_order' => 2,
        ])->assertOk()->assertJsonPath('data.name', 'Gold Plus Monthly');

        $this->patchJson("/api/v1/admin/subscriptions/plans/{$planId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Safe delete allowed when unused
        $this->deleteJson("/api/v1/admin/subscriptions/plans/{$planId}")->assertOk();
        $this->assertSoftDeleted('subscription_plans', ['id' => $planId]);
    }

    public function test_online_payment_activation_duplicate_callback_failure_and_ownership(): void
    {
        $admin = $this->makeUser('admin', '10001');
        $customer1 = $this->makeUser('customer', '10002');
        $customer2 = $this->makeUser('customer', '10003');
        $this->configureActiveRazorpayGateway($admin);
        app(\App\Services\Finance\GatewayConfigService::class)->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $admin);

        $plan = app(SubscriptionService::class)->savePlan([
            'name' => 'Premium Quarterly',
            'slug' => 'premium-quarterly',
            'billing_interval' => 'quarterly',
            'price' => 499,
            'duration_days' => 90,
            'priority_access' => true,
            'exclusive_offers' => true,
            'special_support' => true,
            'booking_priority' => true,
            'is_active' => true,
        ], $admin);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => 'order_sub_001', 'status' => 'created'], 200)
                ->push(['id' => 'order_sub_002', 'status' => 'created'], 200),
        ]);

        Sanctum::actingAs($customer1, ['customer']);

        $purchase = $this->postJson('/api/v1/customer/subscriptions/purchase', [
            'plan_id' => $plan->id,
        ])->assertStatus(201);

        $subId = (int) $purchase->json('data.subscription.id');
        $paymentId = (int) $purchase->json('data.payment.id');

        // Customer2 cannot verify or cancel customer1's payment/subscription
        Sanctum::actingAs($customer2, ['customer']);
        $this->postJson("/api/v1/customer/subscriptions/payments/{$paymentId}/verify", [])->assertForbidden();
        $this->postJson("/api/v1/customer/subscriptions/{$subId}/cancel", [])->assertForbidden();

        // Customer1 verifies with invalid signature -> 422 and NOT activated
        Sanctum::actingAs($customer1, ['customer']);
        $this->postJson("/api/v1/customer/subscriptions/payments/{$paymentId}/verify", [
            'razorpay_order_id' => 'order_sub_001',
            'razorpay_payment_id' => 'pay_sub_001',
            'razorpay_signature' => 'invalid_sig',
        ])->assertUnprocessable();

        $this->assertSame('pending', CustomerSubscription::query()->findOrFail($subId)->status);

        // Valid Razorpay HMAC signature activates Premium
        $validSig = hash_hmac('sha256', 'order_sub_001|pay_sub_001', 'rzp_secret_sub_xyz');
        $this->postJson("/api/v1/customer/subscriptions/payments/{$paymentId}/verify", [
            'razorpay_order_id' => 'order_sub_001',
            'razorpay_payment_id' => 'pay_sub_001',
            'razorpay_signature' => $validSig,
        ])->assertOk()->assertJsonPath('data.status', PaymentStatus::Paid->value);

        $sub = CustomerSubscription::query()->findOrFail($subId);
        $this->assertSame('active', $sub->status);
        $this->assertNotNull($sub->starts_at);
        $this->assertNotNull($sub->ends_at);

        // Duplicate callback is idempotent (still 1 notification)
        $this->postJson("/api/v1/customer/subscriptions/payments/{$paymentId}/verify", [
            'razorpay_order_id' => 'order_sub_001',
            'razorpay_payment_id' => 'pay_sub_001',
            'razorpay_signature' => $validSig,
        ])->assertOk();

        $this->assertSame(
            1,
            NotificationDeliveryLog::query()->where('recipient_id', $customer1->id)->where('title', 'Premium Subscription Activated')->count()
        );

        // Plan referenced by subscription cannot be deleted
        Sanctum::actingAs($admin, ['admin']);
        $this->deleteJson("/api/v1/admin/subscriptions/plans/{$plan->id}")->assertUnprocessable();

        // Failed webhook on a second purchase marks failed and does not activate
        Sanctum::actingAs($customer1, ['customer']);
        $purchase2 = $this->postJson('/api/v1/customer/subscriptions/renew', [
            'plan_id' => $plan->id,
        ])->assertStatus(201);
        $sub2Id = (int) $purchase2->json('data.subscription.id');

        $webhookBody = json_encode([
            'event' => 'payment.failed',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_sub_fail_002',
                        'order_id' => 'order_sub_002',
                        'status' => 'failed',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $whSig = hash_hmac('sha256', $webhookBody, 'whsec_sub_123');

        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
        ], $webhookBody)->assertOk();

        $this->assertSame('failed', CustomerSubscription::query()->findOrFail($sub2Id)->status);
        $this->assertSame(
            1,
            NotificationDeliveryLog::query()->where('recipient_id', $customer1->id)->where('title', 'Subscription Payment Failed')->count()
        );
    }

    public function test_manual_activation_scheduled_expiry_and_premium_benefits_enforcement(): void
    {
        $admin = $this->makeUser('admin', '20001');
        $premiumCust = $this->makeUser('customer', '20002');
        $freeCust = $this->makeUser('customer', '20003');

        $cat = ServiceCategory::create(['name' => 'AC Repair', 'slug' => 'ac-repair', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'AC Gas Refill',
            'slug' => 'ac-gas-refill',
            'pricing_type' => 'fixed',
            'base_price' => 1200.00,
            'is_active' => true,
        ]);

        $lowRatedMistri = $this->makeMistri('20004', $cat, 3.2, 2);
        $topRatedMistri = $this->makeMistri('20005', $cat, 4.9, 50);

        $subService = app(SubscriptionService::class);
        $plan = $subService->savePlan([
            'name' => 'VIP Yearly',
            'slug' => 'vip-yearly',
            'billing_interval' => 'yearly',
            'price' => 999,
            'duration_days' => 365,
            'priority_access' => true,
            'exclusive_offers' => true,
            'special_support' => true,
            'booking_priority' => true,
            'is_active' => true,
        ], $admin);

        // Manual activation requires reason
        Sanctum::actingAs($admin, ['admin']);
        $this->postJson('/api/v1/admin/subscriptions/manual-activate', [
            'customer_id' => $premiumCust->id,
            'plan_id' => $plan->id,
            'reason' => '',
        ])->assertUnprocessable();

        $manualResp = $this->postJson('/api/v1/admin/subscriptions/manual-activate', [
            'customer_id' => $premiumCust->id,
            'plan_id' => $plan->id,
            'reason' => 'VIP customer goodwill upgrade',
        ])->assertStatus(201);
        $premiumSubId = (int) $manualResp->json('data.id');

        // 1) Priority access: Premium customer sees top-rated Mistri first & recommended
        $areaId = \App\Models\ServiceArea::query()->value('id');
        Sanctum::actingAs($premiumCust, ['customer']);
        $mistrisResp = $this->getJson("/api/v1/customer/services/{$service->id}/eligible-mistris?service_area_id={$areaId}")
            ->assertOk();
        $this->assertSame($topRatedMistri->id, $mistrisResp->json('data.0.id'));
        $this->assertTrue((bool) $mistrisResp->json('data.0.is_premium_recommended'));

        // 2) Booking priority: Premium booking appears before Free booking in Mistri queue
        $futureDate = CarbonImmutable::now('Asia/Kolkata')->addDays(2)->toDateString();

        Sanctum::actingAs($freeCust, ['customer']);
        $freeBooking = $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $service->id,
            'mistri_id' => $topRatedMistri->id,
            'service_area_id' => $areaId,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '11:00',
            'address_line' => 'Park Street, Kolkata',
            'problem_description' => 'Cooling low',
        ])->assertStatus(201);

        Sanctum::actingAs($premiumCust, ['customer']);
        $premBooking = $this->postJson('/api/v1/customer/bookings', [
            'service_id' => $service->id,
            'mistri_id' => $topRatedMistri->id,
            'service_area_id' => $areaId,
            'scheduled_date' => $futureDate,
            'scheduled_time' => '13:00',
            'address_line' => 'Ballygunge, Kolkata',
            'problem_description' => 'VIP AC service',
        ])->assertStatus(201);

        $this->assertFalse((bool) Booking::query()->findOrFail($freeBooking->json('data.id'))->is_priority_booking);
        $this->assertTrue((bool) Booking::query()->findOrFail($premBooking->json('data.id'))->is_priority_booking);

        Sanctum::actingAs($topRatedMistri, ['mistri']);
        $queue = $this->getJson('/api/v1/mistri/bookings')->assertOk();
        $this->assertSame((int) $premBooking->json('data.id'), (int) $queue->json('data.data.0.id'));

        // 3) Exclusive offers: Free rejected, Premium allowed
        Offer::query()->create([
            'title' => 'VIP Only 200 Off',
            'code' => 'VIP200',
            'offer_type' => 'fixed',
            'discount_value' => 200,
            'is_active' => true,
            'is_premium_only' => true,
        ]);

        Sanctum::actingAs($freeCust, ['customer']);
        $this->postJson('/api/v1/customer/offers/validate-coupon', [
            'coupon_code' => 'VIP200',
            'service_id' => $service->id,
            'booking_amount' => 1200,
        ])->assertUnprocessable();

        Sanctum::actingAs($premiumCust, ['customer']);
        $this->postJson('/api/v1/customer/offers/validate-coupon', [
            'coupon_code' => 'VIP200',
            'service_id' => $service->id,
            'booking_amount' => 1200,
        ])->assertOk()->assertJsonPath('data.discount_amount', 200);

        // 4) Special support priority: Premium gets 'high', Free gets 'medium'
        Sanctum::actingAs($freeCust, ['customer']);
        $this->postJson('/api/v1/customer/support', [
            'subject' => 'Free ticket',
            'description' => 'Need help with address.',
            'category' => 'other',
        ])->assertStatus(201)->assertJsonPath('data.priority', 'medium');

        Sanctum::actingAs($premiumCust, ['customer']);
        $this->postJson('/api/v1/customer/support', [
            'subject' => 'VIP ticket',
            'description' => 'Need urgent AC callback.',
            'category' => 'booking_issue',
        ])->assertStatus(201)->assertJsonPath('data.priority', 'high');

        // 5) Scheduled expiry & downgrade to Free (idempotent)
        CustomerSubscription::query()->whereKey($premiumSubId)->update([
            'ends_at' => now()->subMinute(),
        ]);

        $this->artisan('subscriptions:process-lifecycle')->assertSuccessful();
        $this->artisan('subscriptions:process-lifecycle')->assertSuccessful();

        $this->assertSame('expired', CustomerSubscription::query()->findOrFail($premiumSubId)->status);
        $this->assertFalse($subService->hasBenefit($premiumCust->fresh(), 'exclusive_offers'));
        $this->assertSame('free', $subService->getCurrentSubscription($premiumCust->fresh())->billing_interval_snapshot);
        $this->assertSame(
            1,
            NotificationDeliveryLog::query()->where('recipient_id', $premiumCust->id)->where('title', 'Subscription Expired')->count()
        );

        // 6) Admin Livewire UI renders across tabs
        $this->actingAs($admin, 'web');
        Livewire::test(SubscriptionsIndex::class)
            ->assertSee('Subscriptions Management')
            ->set('activeTab', 'plans')
            ->assertSee('VIP Yearly')
            ->set('activeTab', 'payments')
            ->set('activeTab', 'settings')
            ->assertSee('Subscription Settings');
    }
}
