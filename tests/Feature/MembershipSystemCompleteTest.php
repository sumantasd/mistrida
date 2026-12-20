<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Livewire\Admin\Subscriptions\Index as AdminSubscriptionsIndex;
use App\Livewire\Customer\Subscriptions as CustomerSubscriptionsComponent;
use App\Livewire\Partner\Subscription as PartnerSubscriptionComponent;
use App\Livewire\Partner\Wallet as PartnerWalletComponent;
use App\Models\CustomerSubscription;
use App\Models\MistriProfile;
use App\Models\PartnerSubscription;
use App\Models\PartnerWalletRecharge;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use Database\Seeders\MembershipPlansSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MembershipSystemCompleteTest extends TestCase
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

        $this->admin = User::factory()->create(['name' => 'Admin User', 'phone' => '9111111111']);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer User', 'phone' => '9222222222']);
        $this->customer->assignRole('customer');

        $this->partner = User::factory()->create(['name' => 'Partner User', 'phone' => '9333333333']);
        $this->partner->assignRole('mistri');

        MistriProfile::query()->create([
            'user_id' => $this->partner->id,
            'provider_code' => 'MST-TEST01',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);

        $this->seed(MembershipPlansSeeder::class);
    }

    public function test_membership_plans_seeder_creates_official_plans_idempotently(): void
    {
        // Run seeder a second time to verify idempotency
        $this->seed(MembershipPlansSeeder::class);

        $carePlans = SubscriptionPlan::query()
            ->where('user_type', 'customer')
            ->whereIn('slug', ['care-monthly', 'care-plus', 'care-premium', 'care-elite'])
            ->orderBy('sort_order')
            ->get();

        $this->assertCount(4, $carePlans);
        $this->assertSame(
            [
                ['Care Monthly', 30, 49.0, false],
                ['Care Plus', 90, 129.0, false],
                ['Care Premium', 180, 199.0, true],
                ['Care Elite', 365, 299.0, false],
            ],
            $carePlans->map(fn ($p) => [$p->name, (int) $p->duration_days, (float) $p->price, (bool) $p->is_featured_plan])->all()
        );

        $proPlans = SubscriptionPlan::query()
            ->where('user_type', 'partner')
            ->whereIn('slug', ['pro-starter', 'pro-growth', 'pro-premium', 'pro-elite'])
            ->orderBy('sort_order')
            ->get();

        $this->assertCount(4, $proPlans);
        $this->assertSame(
            [
                ['Pro Starter', 30, 99.0, false],
                ['Pro Growth', 90, 249.0, false],
                ['Pro Premium', 180, 449.0, true],
                ['Pro Elite', 365, 799.0, false],
            ],
            $proPlans->map(fn ($p) => [$p->name, (int) $p->duration_days, (float) $p->price, (bool) $p->is_featured_plan])->all()
        );
    }

    public function test_customer_and_partner_pages_render_official_plans_and_enforce_role_separation(): void
    {
        $this->actingAs($this->customer);
        $this->get('/subscriptions')->assertOk();

        Livewire::test(CustomerSubscriptionsComponent::class)
            ->assertSee('Mistri Da Care')
            ->assertSee('Standard Customer (Free)')
            ->assertSee('Care Monthly')
            ->assertSee('Care Plus')
            ->assertSee('Care Premium')
            ->assertSee('Care Elite')
            ->assertSee('Most Popular')
            ->assertDontSee('Pro Starter')
            ->assertDontSee('Pro Premium');

        $proStarter = SubscriptionPlan::query()->where('slug', 'pro-starter')->firstOrFail();

        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $proStarter->id)
            ->assertSet('errorMessage', fn (?string $msg) => ! empty($msg));

        $this->assertDatabaseMissing('customer_subscriptions', [
            'customer_id' => $this->customer->id,
            'subscription_plan_id' => $proStarter->id,
        ]);

        // Partner page
        $this->actingAs($this->partner);
        $this->get('/partner/subscription')->assertOk();

        Livewire::test(PartnerSubscriptionComponent::class)
            ->assertSee('Mistri Da Pro')
            ->assertSee('Standard Partner (Free)')
            ->assertSee('Pro Starter')
            ->assertSee('Pro Growth')
            ->assertSee('Pro Premium')
            ->assertSee('Pro Elite')
            ->assertSee('Most Popular')
            ->assertDontSee('Care Monthly')
            ->assertDontSee('Care Elite');

        $careMonthly = SubscriptionPlan::query()->where('slug', 'care-monthly')->firstOrFail();

        Livewire::test(PartnerSubscriptionComponent::class)
            ->call('subscribe', $careMonthly->id)
            ->assertSet('errorMessage', fn (?string $msg) => ! empty($msg));

        $this->assertDatabaseMissing('partner_subscriptions', [
            'partner_id' => $this->partner->id,
            'subscription_plan_id' => $careMonthly->id,
        ]);
    }

    public function test_end_to_end_mocked_razorpay_purchase_verification_and_renewal_chaining(): void
    {
        $config = app(GatewayConfigService::class);
        $config->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_123',
            'key_secret' => 'rzp_secret_123',
        ], $this->admin);
        $config->activateProvider('razorpay', $this->admin);
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', true, $this->admin);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['id' => 'order_care_1', 'status' => 'created'], 200)
                ->push(['id' => 'order_care_2', 'status' => 'created'], 200)
                ->push(['id' => 'order_pro_1', 'status' => 'created'], 200),
            'https://api.razorpay.com/v1/orders/order_care_1' => Http::response([
                'id' => 'order_care_1',
                'status' => 'paid',
                'amount' => 4900,
                'amount_paid' => 4900,
            ], 200),
            'https://api.razorpay.com/v1/orders/order_care_1/payments' => Http::response([
                'items' => [[
                    'id' => 'pay_care_1',
                    'status' => 'captured',
                    'amount' => 4900,
                ]],
            ], 200),
            'https://api.razorpay.com/v1/orders/order_care_2' => Http::response([
                'id' => 'order_care_2',
                'status' => 'paid',
                'amount' => 19900,
                'amount_paid' => 19900,
            ], 200),
            'https://api.razorpay.com/v1/orders/order_care_2/payments' => Http::response([
                'items' => [[
                    'id' => 'pay_care_2',
                    'status' => 'captured',
                    'amount' => 19900,
                ]],
            ], 200),
            'https://api.razorpay.com/v1/orders/order_pro_1' => Http::response([
                'id' => 'order_pro_1',
                'status' => 'paid',
                'amount' => 44900,
                'amount_paid' => 44900,
            ], 200),
            'https://api.razorpay.com/v1/orders/order_pro_1/payments' => Http::response([
                'items' => [[
                    'id' => 'pay_pro_1',
                    'status' => 'captured',
                    'amount' => 44900,
                ]],
            ], 200),
        ]);

        // 1. Customer Care Monthly purchase + verification (idempotent)
        $careMonthly = SubscriptionPlan::query()->where('slug', 'care-monthly')->firstOrFail();
        $res1 = app(SubscriptionService::class)->initiatePurchase($this->customer, $careMonthly);
        $sub1 = $res1['subscription'];
        $pay1 = $res1['payment'];

        $this->assertSame('pending', $sub1->status);
        app(OnlinePaymentService::class)->syncPaymentStatus($pay1, $this->customer);
        app(OnlinePaymentService::class)->syncPaymentStatus($pay1->fresh(), $this->customer);

        $sub1->refresh();
        $this->assertSame('active', $sub1->status);
        $this->assertNotNull($sub1->starts_at);
        $this->assertNotNull($sub1->ends_at);
        $this->assertSame(1, CustomerSubscription::query()->where('customer_id', $this->customer->id)->where('status', 'active')->count());

        $this->actingAs($this->customer);
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->assertViewHas('remainingDays', fn ($days) => $days >= 29 && $days <= 31)
            ->assertSee('Care Monthly');

        // 2. Customer upgrade to Care Premium chains renewed_from_id
        $carePremium = SubscriptionPlan::query()->where('slug', 'care-premium')->firstOrFail();
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->call('subscribe', $carePremium->id)
            ->assertSet('errorMessage', null);

        $pendingUpgrade = CustomerSubscription::query()
            ->where('customer_id', $this->customer->id)
            ->where('plan_id', $carePremium->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->assertSame($sub1->id, $pendingUpgrade->renewed_from_id);

        $upgradePayment = Payment::query()->where('customer_subscription_id', $pendingUpgrade->id)->firstOrFail();
        app(OnlinePaymentService::class)->syncPaymentStatus($upgradePayment, $this->customer);

        $this->assertSame('active', $pendingUpgrade->fresh()->status);

        // 3. Partner Pro Premium purchase + verification
        $proPremium = SubscriptionPlan::query()->where('slug', 'pro-premium')->firstOrFail();
        $resPro = app(SubscriptionService::class)->initiatePartnerPurchase($this->partner, $proPremium);
        app(OnlinePaymentService::class)->syncPaymentStatus($resPro['payment'], $this->partner);

        $proSub = $resPro['subscription']->fresh();
        $this->assertSame('active', $proSub->status);
        $this->assertNotNull($proSub->starts_at);
        $this->assertNotNull($proSub->ends_at);

        $this->actingAs($this->partner);
        Livewire::test(PartnerSubscriptionComponent::class)
            ->assertViewHas('current', fn ($c) => $c && $c->isCurrentlyActive())
            ->assertSee('Pro Premium')
            ->assertSee('days remaining');
    }

    public function test_expiry_lifecycle_independent_payment_toggles_and_admin_custom_plan_management(): void
    {
        $config = app(GatewayConfigService::class);
        $config->updateProviderConfig('razorpay', [
            'environment' => 'sandbox',
            'key_id' => 'rzp_test_123',
            'key_secret' => 'rzp_secret_123',
        ], $this->admin);
        $config->activateProvider('razorpay', $this->admin);

        // Subscription toggle OFF, Wallet recharge still operational
        $config->setPaymentFeatureFlag('subscription_online_payment_enabled', false, $this->admin);
        $this->assertFalse($config->isSubscriptionOnlineEnabled());

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_wallet_1',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $this->actingAs($this->partner);
        Livewire::test(PartnerWalletComponent::class)
            ->set('rechargeAmount', '500')
            ->call('initiateRecharge')
            ->assertDispatched('open-razorpay-checkout');

        $this->assertDatabaseHas('partner_wallet_recharges', [
            'partner_id' => $this->partner->id,
            'amount' => 500,
            'status' => 'pending',
        ]);

        // Expiry lifecycle reverts display cleanly to Free
        $carePlus = SubscriptionPlan::query()->where('slug', 'care-plus')->firstOrFail();
        $proStarter = SubscriptionPlan::query()->where('slug', 'pro-starter')->firstOrFail();

        $custSub = CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-TEST-CUST-EXP1',
            'customer_id' => $this->customer->id,
            'plan_id' => $carePlus->id,
            'status' => 'active',
            'price_snapshot' => $carePlus->price,
            'billing_interval_snapshot' => $carePlus->billing_interval,
            'duration_days_snapshot' => $carePlus->duration_days,
            'starts_at' => now()->subDays(95),
            'ends_at' => now()->subDay(),
        ]);

        $partSub = PartnerSubscription::query()->create([
            'subscription_number' => 'SUB-TEST-PART-EXP1',
            'partner_id' => $this->partner->id,
            'plan_id' => $proStarter->id,
            'status' => 'active',
            'price_snapshot' => $proStarter->price,
            'billing_interval_snapshot' => $proStarter->billing_interval,
            'duration_days_snapshot' => $proStarter->duration_days,
            'starts_at' => now()->subDays(35),
            'ends_at' => now()->subDay(),
        ]);

        app(SubscriptionService::class)->processScheduledLifecycle();

        $this->assertSame('expired', $custSub->fresh()->status);
        $this->assertSame('expired', $partSub->fresh()->status);

        $this->actingAs($this->customer);
        Livewire::test(CustomerSubscriptionsComponent::class)
            ->assertSee('Standard Customer (Free)');

        $this->actingAs($this->partner);
        Livewire::test(PartnerSubscriptionComponent::class)
            ->assertSee('Standard Partner (Free)');

        // Admin can create custom duration & pricing plan
        $this->actingAs($this->admin);
        Livewire::test(AdminSubscriptionsIndex::class)
            ->set('planName', 'Care Custom 45')
            ->set('planSlug', 'care-custom-45')
            ->set('planUserType', 'customer')
            ->set('planInterval', 'custom')
            ->set('planPrice', '79')
            ->set('planDurationDays', '45')
            ->set('planDescription', 'Custom 45 day care plan')
            ->set('planIsActive', true)
            ->call('savePlan')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('subscription_plans', [
            'slug' => 'care-custom-45',
            'user_type' => 'customer',
            'price' => 79.00,
            'duration_days' => 45,
        ]);
    }
}
