<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Finance\CashOnService;
use App\Livewire\Admin\Finance\Commissions;
use App\Livewire\Admin\Finance\Gateway;
use App\Livewire\Admin\Finance\Payouts;
use App\Livewire\Admin\Finance\Refunds;
use App\Livewire\Admin\Finance\Reports;
use App\Livewire\Admin\Finance\Settings;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\IntegrationSetting;
use App\Models\MistriEarning;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Finance\FinanceService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase28FinanceManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $phoneSuffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9199999'.$phoneSuffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    protected function makeBooking(User $customer, User $mistri, Service $service, BookingStatus $status = BookingStatus::Completed, float $total = 1000.00): Booking
    {
        static $seq = 100;
        $seq++;

        return Booking::query()->create([
            'booking_number' => 'BK-2026-'.$seq,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => $status,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['line1' => '12 Park Street', 'city' => 'Kolkata'],
            'problem_description' => 'Standard service request',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => $total,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'estimated_total_snapshot' => $total,
            'request_expires_at' => now()->addHour(),
        ]);
    }

    public function test_payment_creation_derives_amount_blocks_disabled_gateway_and_prevents_duplicates(): void
    {
        $admin = $this->makeUser('admin', '00001');
        $customer = $this->makeUser('customer', '00002');
        $mistri = $this->makeUser('mistri', '00003');
        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Tap Repair', 'slug' => 'tap-repair', 'pricing_type' => 'fixed', 'base_price' => 500, 'is_active' => true]);
        $booking = $this->makeBooking($customer, $mistri, $service, BookingStatus::Confirmed, 750.00);

        $finance = app(FinanceService::class);

        // Online gateway is disabled by default.
        try {
            $finance->createPaymentRecord($booking, PaymentMethod::OnlineGateway, $admin);
            $this->fail('Expected ValidationException when online gateway is disabled.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_method', $e->errors());
        }

        $payment = $finance->createPaymentRecord($booking, PaymentMethod::CashOnService, $admin);
        $this->assertSame('750.00', (string) $payment->amount);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertCount(1, $payment->transactions);
        $this->assertTrue(ActivityLog::query()->where('action', 'payment.created')->exists());

        // Configure global 10% and category 20% rule -> category wins when wallet commission settles.
        $finance->saveCommissionRule(['commission_type' => 'percentage', 'commission_value' => 10, 'is_active' => true], $admin);
        $finance->saveCommissionRule(['category_id' => $cat->id, 'commission_type' => 'percentage', 'commission_value' => 20, 'is_active' => true], $admin);

        $booking->update(['status' => BookingStatus::Completed, 'completed_at' => now()]);
        $confirmed = $finance->confirmCashOnService($payment, $admin, 'CASH-001');
        $this->assertSame(PaymentStatus::Paid, $confirmed->status);
        $this->assertNull($confirmed->earning);
        $this->assertTrue(ActivityLog::query()->where('action', 'payment.confirmed')->exists());

        $ledger = app(\App\Services\Finance\PartnerWalletService::class)->settleBookingCommission($booking, $admin);
        $this->assertSame('150.00', (string) $ledger->commission_amount);

        // Duplicate payment for already paid booking is blocked.
        try {
            $finance->createPaymentRecord($booking, PaymentMethod::CashOnService, $admin);
            $this->fail('Expected duplicate paid payment rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('booking_id', $e->errors());
        }

        // Updating commission rule later does NOT retroactively alter existing BookingCommissionLedger.
        $finance->saveCommissionRule(['category_id' => $cat->id, 'commission_type' => 'percentage', 'commission_value' => 30, 'is_active' => true], $admin);
        $this->assertSame('150.00', (string) $ledger->fresh()->commission_amount);
    }

    public function test_mistri_payout_lifecycle_enforces_balance_masks_account_and_logs_audit(): void
    {
        $admin = $this->makeUser('admin', '00011');
        $customer = $this->makeUser('customer', '00012');
        $mistri = $this->makeUser('mistri', '00013');
        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Fan Fix', 'slug' => 'fan-fix', 'pricing_type' => 'fixed', 'base_price' => 1000, 'is_active' => true]);
        $booking = $this->makeBooking($customer, $mistri, $service, BookingStatus::Completed, 1000.00);

        $finance = app(FinanceService::class);
        $rule = $finance->saveCommissionRule(['commission_type' => 'percentage', 'commission_value' => 15, 'is_active' => true], $admin);
        $onlinePayment = Payment::create([
            'payment_number' => 'PAY-ONL-'.uniqid(),
            'payment_purpose' => 'booking',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'payment_method' => PaymentMethod::OnlineGateway,
            'status' => PaymentStatus::Paid,
            'amount' => 1000.00,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'paid_at' => now(),
        ]);
        MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $onlinePayment->id,
            'mistri_id' => $mistri->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 1000.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 15,
            'commission_amount' => 150.00,
            'net_amount' => 850.00, // Net = 850.00
            'status' => 'available',
            'calculated_at' => now(),
        ]);

        Sanctum::actingAs($mistri, ['mistri']);

        // Over-balance payout fails.
        $this->postJson('/api/v1/mistri/payouts', [
            'amount' => 900,
            'payout_method' => 'upi',
            'account_identifier' => 'mistri@upi',
        ])->assertStatus(422);

        // Valid payout succeeds & masks account identifier.
        $resp = $this->postJson('/api/v1/mistri/payouts', [
            'amount' => 500,
            'payout_method' => 'bank_transfer',
            'account_identifier' => '123456789012',
        ])->assertStatus(201);

        $payoutId = (int) $resp->json('data.id');
        $this->assertSame('********9012', $resp->json('data.payout_account_masked'));

        // Available balance reduced to 350.00 while payout is requested.
        $summary = $this->getJson('/api/v1/mistri/earnings/summary')->assertOk();
        $this->assertEquals(350.0, $summary->json('data.balance.available_balance'));

        // Admin approves and processes payout.
        Sanctum::actingAs($admin, ['admin']);
        $this->postJson("/api/v1/admin/finance/payouts/{$payoutId}/review", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/v1/admin/finance/payouts/{$payoutId}/process", ['manual_reference' => 'UTR998877'])->assertOk();

        $this->assertDatabaseHas('mistri_payouts', [
            'id' => $payoutId,
            'status' => 'processed',
            'manual_reference' => 'UTR998877',
        ]);
        $this->assertTrue(ActivityLog::query()->where('action', 'payout.requested')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'payout.approved')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'payout.processed')->exists());
    }

    public function test_partial_and_full_refund_lifecycle_enforces_limits_and_updates_payment(): void
    {
        $admin = $this->makeUser('admin', '00021');
        $customer = $this->makeUser('customer', '00022');
        $mistri = $this->makeUser('mistri', '00023');
        $cat = ServiceCategory::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Sofa Clean', 'slug' => 'sofa-clean', 'pricing_type' => 'fixed', 'base_price' => 1000, 'is_active' => true]);
        $booking = $this->makeBooking($customer, $mistri, $service, BookingStatus::Completed, 1000.00);

        $finance = app(FinanceService::class);
        $finance->saveCommissionRule(['commission_type' => 'fixed', 'commission_value' => 100, 'is_active' => true], $admin);
        $payment = $finance->createPaymentRecord($booking, PaymentMethod::CashOnService, $admin);
        $finance->confirmCashOnService($payment, $admin);

        Sanctum::actingAs($admin, ['admin']);

        // Refund exceeding paid amount fails.
        $this->postJson("/api/v1/admin/finance/payments/{$payment->id}/refunds", [
            'amount' => 1200,
            'reason' => 'Too high',
        ])->assertStatus(422);

        // Partial refund 400 -> approve -> process.
        $r1 = $this->postJson("/api/v1/admin/finance/payments/{$payment->id}/refunds", [
            'amount' => 400,
            'reason' => 'Partial adjustment',
        ])->assertStatus(201);
        $refundId1 = (int) $r1->json('data.id');

        $this->postJson("/api/v1/admin/finance/refunds/{$refundId1}/review", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/v1/admin/finance/refunds/{$refundId1}/process", ['manual_reference' => 'REF-MAN-1'])->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->status);
        $this->assertSame('400.00', (string) $payment->refunded_amount);

        // Remaining refund 600 -> approve -> process -> payment becomes refunded.
        $r2 = $this->postJson("/api/v1/admin/finance/payments/{$payment->id}/refunds", [
            'amount' => 600,
            'reason' => 'Remaining adjustment',
        ])->assertStatus(201);
        $refundId2 = (int) $r2->json('data.id');

        $this->postJson("/api/v1/admin/finance/refunds/{$refundId2}/review", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/v1/admin/finance/refunds/{$refundId2}/process", ['manual_reference' => 'REF-MAN-2'])->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Refunded, $payment->status);
        $this->assertSame('1000.00', (string) $payment->refunded_amount);

        $report = $finance->getReportSummary();
        $this->assertSame(1000.0, $report['gross_collected']);
        $this->assertSame(1000.0, $report['total_refunded']);
        $this->assertSame(0.0, $report['net_collected']);
    }

    public function test_gateway_secrets_never_exposed_and_ownership_and_rbac_enforced(): void
    {
        $admin = $this->makeUser('admin', '00031');
        $staff = $this->makeUser('staff', '00032');
        $customerA = $this->makeUser('customer', '00033');
        $customerB = $this->makeUser('customer', '00034');
        $mistriA = $this->makeUser('mistri', '00035');
        $mistriB = $this->makeUser('mistri', '00036');

        $cat = ServiceCategory::create(['name' => 'AC', 'slug' => 'ac', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'AC Gas', 'slug' => 'ac-gas', 'pricing_type' => 'fixed', 'base_price' => 1500, 'is_active' => true]);
        $booking = $this->makeBooking($customerA, $mistriA, $service, BookingStatus::Confirmed, 1500.00);

        // Customer A generates cash instructions; Customer B & Mistri B are forbidden.
        Sanctum::actingAs($customerA, ['customer']);
        $this->postJson("/api/v1/customer/bookings/{$booking->id}/payment/cash-instructions")->assertOk();

        Sanctum::actingAs($customerB, ['customer']);
        $this->getJson("/api/v1/customer/bookings/{$booking->id}/payment")->assertStatus(403);

        Sanctum::actingAs($mistriB, ['mistri']);
        $this->getJson("/api/v1/mistri/bookings/{$booking->id}/payment")->assertStatus(403);

        // Staff lacks finance permissions.
        Sanctum::actingAs($staff, ['staff']);
        $this->getJson('/api/v1/admin/finance/payments')->assertStatus(403);
        $this->getJson('/api/v1/admin/finance/gateway')->assertStatus(403);
        $this->actingAs($staff, 'web')->get('/admin/finance/payments')->assertStatus(403);

        // Admin updates gateway config; secret never returned in response.
        Sanctum::actingAs($admin, ['admin']);
        $gwResp = $this->putJson('/api/v1/admin/finance/gateway', [
            'mode' => 'test',
            'is_enabled' => true,
            'key_id' => 'rzp_test_1234567890',
            'key_secret' => 'super_secret_value_xyz',
            'webhook_secret' => 'whsec_secret_abc',
        ])->assertOk();

        $this->assertStringNotContainsString('super_secret_value_xyz', $gwResp->getContent());
        $this->assertStringNotContainsString('whsec_secret_abc', $gwResp->getContent());
        $this->assertTrue($gwResp->json('data.has_credentials'));
        $this->assertTrue(IntegrationSetting::query()->where('category', 'payment')->where('provider_key', 'razorpay')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'gateway.configuration_updated')->exists());
    }

    public function test_admin_finance_web_routes_and_livewire_components_render_and_save(): void
    {
        $admin = $this->makeUser('admin', '00041');
        $this->actingAs($admin);

        foreach ([
            'admin.finance.transactions',
            'admin.finance.payments.index',
            'admin.finance.cash-on-service',
            'admin.finance.gateway',
            'admin.finance.earnings',
            'admin.finance.commissions',
            'admin.finance.payouts',
            'admin.finance.refunds',
            'admin.finance.reports',
            'admin.finance.settings',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }

        Livewire::test(Commissions::class)
            ->set('commissionType', 'percentage')
            ->set('commissionValue', '12.5')
            ->call('saveRule')
            ->assertHasNoErrors();

        Livewire::test(Settings::class)
            ->set('minimumPayoutAmount', '250.00')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(Gateway::class)->assertOk();
        Livewire::test(CashOnService::class)->assertOk();
        Livewire::test(Payouts::class)->assertOk();
        Livewire::test(Refunds::class)->assertOk();
        Livewire::test(Reports::class)->assertOk();
    }
}
