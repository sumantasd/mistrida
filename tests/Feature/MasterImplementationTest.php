<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\CashOnService;
use App\Livewire\Admin\Finance\Commissions;
use App\Livewire\Admin\Finance\Payments;
use App\Livewire\Admin\Subscriptions\Index as AdminSubscriptionsIndex;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\PartnerSubscription;
use App\Models\PartnerWalletAccount;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use App\Services\Booking\AvailableMistriService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MasterImplementationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        foreach ([
            'finance.view',
            'finance.manage',
            'subscriptions.view',
            'subscriptions.manage',
            'subscriptions.plans.manage',
            'subscriptions.activate_manual',
            'subscriptions.settings.manage',
        ] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->admin = User::factory()->create(['name' => 'Master Admin', 'phone' => '9990001111']);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Test Customer', 'phone' => '9990002222']);
        $this->customer->assignRole('customer');

        $this->partner = User::factory()->create(['name' => 'Test Partner', 'phone' => '9990003333']);
        $this->partner->assignRole('mistri');
    }

    public function test_finance_payments_isolation_and_cash_on_service_readonly(): void
    {
        $bookingPay = Payment::query()->create([
            'payment_number' => 'PAY-BK-1001',
            'payment_purpose' => 'booking',
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 450,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        Payment::query()->create([
            'payment_number' => 'PAY-WAL-1002',
            'payment_purpose' => 'wallet_recharge',
            'customer_id' => $this->partner->id,
            'mistri_id' => $this->partner->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 1000,
            'refunded_amount' => 0,
            'currency' => 'INR',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(Payments::class)
            ->assertSee($bookingPay->payment_number)
            ->assertDontSee('PAY-WAL-1002');

        $this->assertFalse(method_exists(CashOnService::class, 'confirmPayment'));
        Livewire::test(CashOnService::class)->assertStatus(200);
    }

    public function test_gateway_feature_flags_default_disabled_and_independent(): void
    {
        $config = app(GatewayConfigService::class);
        $config->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_abc',
            'key_secret' => 'rzp_secret_abc',
        ], $this->admin);
        $config->activateProvider('razorpay', $this->admin);
        $this->assertFalse($config->isCustomerBookingOnlineEnabled());
        $this->assertFalse($config->isSubscriptionOnlineEnabled());

        $publicConfig = $config->getPublicPaymentConfig();
        $this->assertFalse($publicConfig['online_payment_enabled']);
        $this->assertTrue($publicConfig['wallet_recharge_online_payment_enabled']);

        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);
        $this->assertTrue($config->isSubscriptionOnlineEnabled());
        $this->assertFalse($config->isCustomerBookingOnlineEnabled());
    }

    public function test_commission_management_ui_filters_and_priority_lookup(): void
    {
        $category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Switch Repair',
            'slug' => 'switch-repair',
            'base_price' => 200,
            'is_active' => true,
        ]);

        CommissionRule::query()->create([
            'name' => 'Global Default 10%',
            'commission_type' => 'percentage',
            'commission_value' => 10,
            'priority' => 10,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        CommissionRule::query()->create([
            'partner_id' => $this->partner->id,
            'service_id' => $service->id,
            'commission_type' => 'percentage',
            'commission_value' => 5,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(Commissions::class)
            ->set('lookupPartnerId', (string) $this->partner->id)
            ->set('lookupServiceId', (string) $service->id)
            ->assertSee('Applies: 5.00%')
            ->assertSee('P1 Partner+Service')
            ->set('scopeFilter', 'partner_service')
            ->assertSee('P1 Partner+Service')
            ->assertDontSee('P6 Global');
    }

    public function test_customer_and_partner_plans_separation_and_custom_duration(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AdminSubscriptionsIndex::class)
            ->set('activeTab', 'customer_plans')
            ->set('planName', 'Customer Priority 45')
            ->set('planSlug', 'customer-priority-45')
            ->set('planDurationDays', '45')
            ->set('planPrice', '249')
            ->call('savePlan')
            ->set('activeTab', 'partner_plans')
            ->set('planName', 'Partner Growth 15')
            ->set('planSlug', 'partner-growth-15')
            ->set('planDurationDays', '15')
            ->set('planPrice', '399')
            ->set('planFeaturedBadge', true)
            ->set('planSearchPriority', true)
            ->call('savePlan');

        $custPlan = SubscriptionPlan::query()->where('slug', 'customer-priority-45')->firstOrFail();
        $partPlan = SubscriptionPlan::query()->where('slug', 'partner-growth-15')->firstOrFail();

        $this->assertSame('customer', $custPlan->user_type);
        $this->assertSame(45, $custPlan->duration_days);
        $this->assertSame('partner', $partPlan->user_type);
        $this->assertSame(15, $partPlan->duration_days);
        $this->assertTrue($partPlan->featured_badge);

        // API separation check
        Sanctum::actingAs($this->customer, ['customer']);
        $this->getJson('/api/v1/customer/subscriptions/plans')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'customer-priority-45'])
            ->assertJsonMissing(['slug' => 'partner-growth-15']);

        Sanctum::actingAs($this->partner, ['mistri']);
        $this->getJson('/api/v1/mistri/subscriptions/plans')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'partner-growth-15'])
            ->assertJsonMissing(['slug' => 'customer-priority-45']);
    }

    public function test_subscription_portal_auth_and_role_guards(): void
    {
        $this->get('/subscriptions')->assertRedirect();
        $this->get('/partner/subscription')->assertRedirect();

        $this->actingAs($this->customer)
            ->get('/subscriptions')
            ->assertOk();

        $this->actingAs($this->customer)
            ->get('/partner/subscription')
            ->assertForbidden();

        $this->actingAs($this->partner)
            ->get('/partner/subscription')
            ->assertOk();

        $this->actingAs($this->partner)
            ->get('/subscriptions')
            ->assertForbidden();
    }

    public function test_partner_subscription_manual_activation_and_ranking_respects_stage1_eligibility(): void
    {
        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $cat = ServiceCategory::query()->create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::query()->create(['category_id' => $cat->id, 'name' => 'Tap Repair', 'slug' => 'tap-repair', 'base_price' => 150, 'is_active' => true]);

        // Eligible Partner A (4.5 rating, no subscription)
        $userA = User::factory()->create(['name' => 'Partner A', 'phone' => '9990004444', 'status' => UserStatus::Active]);
        $userA->assignRole('mistri');
        $profA = MistriProfile::query()->create([
            'user_id' => $userA->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-A',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
            'avg_rating' => 4.5,
            'experience_years' => 3,
            'total_jobs_completed' => 10,
        ]);
        $profA->categories()->attach($cat->id);
        $profA->serviceAreas()->attach($area->id);
        MistriServicePrice::query()->create([
            'mistri_profile_id' => $profA->id,
            'service_id' => $service->id,
            'price' => 150,
            'is_active' => true,
            'status' => MistriServicePrice::STATUS_APPROVED,
        ]);

        // Eligible Partner B (4.5 rating, WITH Featured + Search Priority subscription)
        $userB = User::factory()->create(['name' => 'Partner B', 'phone' => '9990005555', 'status' => UserStatus::Active]);
        $userB->assignRole('mistri');
        $profB = MistriProfile::query()->create([
            'user_id' => $userB->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-B',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
            'avg_rating' => 4.5,
            'experience_years' => 3,
            'total_jobs_completed' => 10,
        ]);
        $profB->categories()->attach($cat->id);
        $profB->serviceAreas()->attach($area->id);
        MistriServicePrice::query()->create([
            'mistri_profile_id' => $profB->id,
            'service_id' => $service->id,
            'price' => 150,
            'is_active' => true,
            'status' => MistriServicePrice::STATUS_APPROVED,
        ]);

        // Ineligible Partner C (unverified, WITH subscription) -> MUST NOT APPEAR
        $userC = User::factory()->create(['name' => 'Partner C', 'phone' => '9990006666', 'status' => UserStatus::Active]);
        $userC->assignRole('mistri');
        $profC = MistriProfile::query()->create([
            'user_id' => $userC->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-C',
            'application_status' => PartnerApplicationStatus::UnderReview,
            'verification_status' => MistriVerificationStatus::Pending,
            'is_active' => true,
            'is_available' => true,
            'avg_rating' => 5.0,
        ]);
        $profC->categories()->attach($cat->id);
        $profC->serviceAreas()->attach($area->id);

        $partnerPlan = SubscriptionPlan::query()->create([
            'name' => 'Partner Pro 30',
            'slug' => 'partner-pro-30',
            'user_type' => 'partner',
            'billing_interval' => 'custom',
            'price' => 499,
            'duration_days' => 30,
            'featured_badge' => true,
            'premium_badge' => true,
            'search_priority' => true,
            'profile_visibility_boost' => true,
            'is_active' => true,
        ]);

        $subService = app(SubscriptionService::class);
        $subB = $subService->manualActivatePartner($userB, $partnerPlan, $this->admin, 'Test partner pro');
        $subService->manualActivatePartner($userC, $partnerPlan, $this->admin, 'Test unverified partner');

        $this->assertSame(30, $subB->duration_days_snapshot);
        $this->assertTrue($subB->isCurrentlyActive());

        $results = app(AvailableMistriService::class)->paginateForService($service, ['service_area_id' => $area->id]);
        $ids = $results->getCollection()->pluck('id')->all();

        $this->assertNotContains($profC->id, $ids);
        $this->assertSame([$profB->id, $profA->id], $ids);
        $this->assertTrue((bool) $results->getCollection()->first()->featured_badge);
        $this->assertTrue((bool) $results->getCollection()->first()->premium_badge);
    }
}
