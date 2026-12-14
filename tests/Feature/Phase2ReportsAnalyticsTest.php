<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Reports\Index as ReportsIndex;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\CustomerSubscription;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Admin\ReportsAnalyticsService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2ReportsAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix, ?string $name = null): User
    {
        $user = User::factory()->create([
            'name' => $name ?? ucfirst($role).' '.$suffix,
            'phone' => '+9196666'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        if ($role === 'customer') {
            CustomerProfile::create(['user_id' => $user->id]);
        }

        return $user;
    }

    public function test_permissions_empty_state_and_livewire_tabs(): void
    {
        $admin = $this->makeUser('admin', '00001');
        $staff = $this->makeUser('staff', '00002');
        $customer = $this->makeUser('customer', '00003');

        $this->actingAs($customer, 'web')->get('/admin/reports')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/reports')->assertOk();
        $this->actingAs($staff, 'web')->get('/admin/reports/export?type=bookings')->assertForbidden();
        $this->actingAs($admin, 'web')->get('/admin/reports')->assertOk();

        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/admin/reports/overview')->assertForbidden();

        Sanctum::actingAs($staff, ['staff']);
        $this->getJson('/api/v1/admin/reports/overview')->assertOk()->assertJsonPath('data.total_bookings', 0);
        $this->getJson('/api/v1/admin/reports/export?type=bookings')->assertForbidden();

        // Empty state across all 11 Livewire tabs
        $this->actingAs($admin, 'web');
        Livewire::test(ReportsIndex::class)
            ->assertSee('Reports & Analytics', false)
            ->set('activeTab', 'bookings')
            ->set('activeTab', 'revenue')
            ->set('activeTab', 'customers')
            ->set('activeTab', 'mistris')
            ->set('activeTab', 'services')
            ->set('activeTab', 'payments')
            ->set('activeTab', 'subscriptions')
            ->set('activeTab', 'offers')
            ->set('activeTab', 'support_reviews')
            ->set('activeTab', 'export')
            ->assertSee('CSV Export Center');
    }

    public function test_revenue_timezone_subscriptions_offers_support_reviews_and_csv_formula_protection(): void
    {
        $admin = $this->makeUser('admin', '10001');
        // Name starts with '=' to test CSV formula-injection neutralization
        $customer = $this->makeUser('customer', '10002', '=CMD("calc")');
        $mistri = $this->makeUser('mistri', '10003', 'Ramesh Mistri');
        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MST-RPT-1',
            'verification_status' => MistriVerificationStatus::Verified,
            'avg_rating' => 4.5,
            'total_reviews' => 1,
        ]);

        $cat = ServiceCategory::create(['name' => 'Carpentry', 'slug' => 'carpentry', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Door Lock Fix',
            'slug' => 'door-lock-fix',
            'pricing_type' => 'fixed',
            'base_price' => 500.00,
            'is_active' => true,
        ]);
        $profile->categories()->attach($cat->id, ['is_active' => true]);

        // 2026-12-05 18:45:00 UTC == 2026-12-06 00:15:00 IST
        $istMorningUtc = CarbonImmutable::parse('2026-12-06 00:15:00', 'Asia/Kolkata')->utc();

        $booking = Booking::query()->create([
            'booking_number' => 'BK-RPT-001',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => '2026-12-06',
            'scheduled_time' => '10:00',
            'address_snapshot' => ['line' => 'Kolkata'],
            'problem_description' => 'Lock jammed',
            'service_name_snapshot' => 'Door Lock Fix',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 500.00,
            'inspection_fee_snapshot' => 0.00,
            'addons_total_snapshot' => 0.00,
            'estimated_total_snapshot' => 500.00,
            'request_expires_at' => $istMorningUtc->addHour(),
        ]);
        $booking->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        // Paid payment (500) + Failed payment (999, must be excluded) + Initiated (400, excluded) + Refund (100)
        $paidPay = Payment::query()->create([
            'payment_number' => 'PAY-RPT-1',
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'gateway_key' => 'razorpay',
            'status' => PaymentStatus::PartiallyRefunded,
            'amount' => 500.00,
            'refunded_amount' => 100.00,
            'currency' => 'INR',
            'paid_at' => $istMorningUtc,
        ]);
        $paidPay->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        $failedPay = Payment::query()->create([
            'payment_number' => 'PAY-RPT-FAIL',
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'gateway_key' => 'razorpay',
            'status' => PaymentStatus::Failed,
            'amount' => 999.00,
            'currency' => 'INR',
        ]);
        $failedPay->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        $refund = Refund::query()->create([
            'refund_number' => 'REF-RPT-1',
            'payment_id' => $paidPay->id,
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => 100.00,
            'status' => 'completed',
            'reason' => 'Partial adjustment',
            'processed_at' => $istMorningUtc,
        ]);
        $refund->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        $earning = MistriEarning::query()->create([
            'booking_id' => $booking->id,
            'payment_id' => $paidPay->id,
            'mistri_id' => $mistri->id,
            'gross_amount' => 500.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 15.00,
            'commission_amount' => 75.00,
            'net_amount' => 425.00,
            'status' => 'available',
            'calculated_at' => $istMorningUtc,
        ]);
        $earning->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        $payout = MistriPayout::query()->create([
            'payout_number' => 'PO-RPT-1',
            'mistri_id' => $mistri->id,
            'amount' => 300.00,
            'status' => 'paid',
            'processed_at' => $istMorningUtc,
        ]);
        $payout->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        // Offer redemption
        $offer = Offer::query()->create([
            'title' => 'VIP 50',
            'code' => 'VIP50',
            'offer_type' => 'fixed',
            'discount_value' => 50.00,
            'is_active' => true,
            'is_premium_only' => true,
        ]);
        OfferRedemption::query()->create([
            'offer_id' => $offer->id,
            'customer_id' => $customer->id,
            'booking_id' => $booking->id,
            'coupon_code_snapshot' => 'VIP50',
            'offer_type_snapshot' => 'fixed',
            'discount_value_snapshot' => 50.00,
            'original_amount' => 500.00,
            'discount_amount' => 50.00,
            'final_amount' => 450.00,
            'status' => 'applied',
            'created_at' => $istMorningUtc,
        ]);

        // Subscription
        $plan = SubscriptionPlan::query()->create([
            'name' => 'Gold',
            'slug' => 'gold',
            'billing_interval' => 'monthly',
            'price' => 199.00,
            'duration_days' => 30,
            'is_active' => true,
        ]);
        $sub = CustomerSubscription::query()->create([
            'subscription_number' => 'SUB-RPT-1',
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'price_snapshot' => 199.00,
            'billing_interval_snapshot' => 'monthly',
            'duration_days_snapshot' => 30,
            'starts_at' => $istMorningUtc,
            'ends_at' => $istMorningUtc->addDays(30),
        ]);
        $sub->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        // Support ticket & review
        $ticket = SupportTicket::query()->create([
            'ticket_number' => 'TKT-RPT-1',
            'user_id' => $customer->id,
            'user_type' => 'customer',
            'category' => 'other',
            'priority' => 'high',
            'status' => 'resolved',
            'subject' => 'Test',
            'description' => 'Test desc',
            'resolved_at' => $istMorningUtc->addMinutes(30),
        ]);
        $ticket->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        $review = Review::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'rating' => 5,
            'comment' => 'Great',
            'status' => 'approved',
        ]);
        $review->forceFill(['created_at' => $istMorningUtc])->saveQuietly();

        Sanctum::actingAs($admin, ['admin']);

        // 2026-12-05 IST must NOT include the 2026-12-06 00:15 IST records
        $this->getJson('/api/v1/admin/reports/revenue?date_from=2026-12-05&date_to=2026-12-05')
            ->assertOk()
            ->assertJsonPath('data.summary.gross_collections', 0);

        // 2026-12-06 IST includes Gross 500, Refunds 100, Net 400 (excludes 999 failed payment)
        $this->getJson('/api/v1/admin/reports/revenue?date_from=2026-12-06&date_to=2026-12-06')
            ->assertOk()
            ->assertJsonPath('data.summary.gross_collections', 500)
            ->assertJsonPath('data.summary.refunds_total', 100)
            ->assertJsonPath('data.summary.net_collections', 400)
            ->assertJsonPath('data.summary.commission_total', 75)
            ->assertJsonPath('data.summary.payouts_paid', 300);

        $this->getJson('/api/v1/admin/reports/offers?date_from=2026-12-06&date_to=2026-12-06')
            ->assertOk()
            ->assertJsonPath('data.offers.0.redemption_count', 1)
            ->assertJsonPath('data.offers.0.total_discount', 50);

        $this->getJson('/api/v1/admin/reports/subscriptions?date_from=2026-12-06&date_to=2026-12-06')
            ->assertOk()
            ->assertJsonPath('data.summary.active_premium', 1);

        $this->getJson('/api/v1/admin/reports/support-reviews?date_from=2026-12-06&date_to=2026-12-06')
            ->assertOk()
            ->assertJsonPath('data.support.total_tickets', 1)
            ->assertJsonPath('data.support.avg_resolution_minutes', 30)
            ->assertJsonPath('data.reviews.total_reviews', 1);

        // CSV Export formula injection neutralization check
        $this->actingAs($admin, 'web');
        $csvResponse = $this->get('/admin/reports/export?type=bookings&date_from=2026-12-06&date_to=2026-12-06')->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=CMD(\"\"calc\"\")", $csvContent);
        $this->assertStringContainsString('BK-RPT-001', $csvContent);

        // Unit check on sanitizeCsvCell
        $svc = app(ReportsAnalyticsService::class);
        $this->assertSame("'+1+1", $svc->sanitizeCsvCell('+1+1'));
        $this->assertSame("'-cmd", $svc->sanitizeCsvCell('-cmd'));
        $this->assertSame("'@SUM", $svc->sanitizeCsvCell('@SUM'));
    }
}
