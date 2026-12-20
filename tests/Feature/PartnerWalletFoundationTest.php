<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\CommissionRule;
use App\Models\CustomerProfile;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class PartnerWalletFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_one_wallet_account_per_partner_and_duplicate_prevention(): void
    {
        $partner = $this->makePartner('+919811100001');

        $account = PartnerWalletAccount::create([
            'partner_id' => $partner->id,
            'balance' => '250.75',
            'outstanding_balance' => '0.00',
            'currency' => 'INR',
            'status' => PartnerWalletAccount::STATUS_ACTIVE,
        ]);

        $this->assertSame('250.75', $account->balance);
        $this->assertSame('0.00', $account->outstanding_balance);
        $this->assertSame($partner->id, $account->partner->id);
        $this->assertSame($account->id, $partner->walletAccount->id);

        $this->expectException(QueryException::class);
        PartnerWalletAccount::create([
            'partner_id' => $partner->id,
            'balance' => '100.00',
        ]);
    }

    public function test_wallet_transactions_recharges_immutability_and_idempotency(): void
    {
        $partner = $this->makePartner('+919811100002');
        $account = PartnerWalletAccount::create([
            'partner_id' => $partner->id,
            'balance' => '500.50',
            'outstanding_balance' => '0.00',
        ]);

        $recharge = PartnerWalletRecharge::create([
            'wallet_account_id' => $account->id,
            'partner_id' => $partner->id,
            'amount' => '500.50',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_test_1',
            'idempotency_key' => 'rch_unique_001',
            'status' => PartnerWalletRecharge::STATUS_PENDING,
            'metadata' => ['source' => 'partner_portal'],
        ]);

        $this->assertSame('500.50', $recharge->amount);
        $this->assertSame($account->id, $recharge->walletAccount->id);
        $this->assertSame($partner->id, $recharge->partner->id);
        $this->assertCount(1, $account->recharges);
        $this->assertCount(1, $partner->walletRecharges);

        $tx = PartnerWalletTransaction::create([
            'wallet_account_id' => $account->id,
            'partner_id' => $partner->id,
            'transaction_type' => PartnerWalletTransaction::TYPE_WALLET_RECHARGE,
            'direction' => PartnerWalletTransaction::DIRECTION_CREDIT,
            'amount' => '500.50',
            'balance_before' => '0.00',
            'balance_after' => '500.50',
            'reference_type' => PartnerWalletRecharge::class,
            'reference_id' => $recharge->id,
            'idempotency_key' => 'tx_unique_001',
            'description' => 'Wallet recharge test',
            'metadata' => ['note' => 'decimal check'],
            'created_at' => now(),
        ]);

        $this->assertSame('500.50', $tx->amount);
        $this->assertSame('0.00', $tx->balance_before);
        $this->assertSame('500.50', $tx->balance_after);
        $this->assertSame($recharge->id, $tx->reference->id);
        $this->assertCount(1, $account->transactions);
        $this->assertCount(1, $partner->walletTransactions);

        // Ledger transactions are immutable
        try {
            $tx->update(['amount' => '999.00']);
            $this->fail('Expected LogicException when updating wallet transaction.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $tx->delete();
            $this->fail('Expected LogicException when deleting wallet transaction.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Duplicate idempotency key on recharge is blocked
        $this->expectException(QueryException::class);
        PartnerWalletRecharge::create([
            'wallet_account_id' => $account->id,
            'partner_id' => $partner->id,
            'amount' => '100.00',
            'idempotency_key' => 'rch_unique_001',
            'status' => PartnerWalletRecharge::STATUS_PENDING,
        ]);
    }

    public function test_booking_commission_ledger_uniqueness_relationships_and_historical_preservation(): void
    {
        $partner = $this->makePartner('+919811100003');
        $customer = User::create([
            'name' => 'Customer Hist',
            'phone' => '+919711100003',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing-wa', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Tap Fix',
            'slug' => 'tap-fix-wa',
            'pricing_type' => 'fixed',
            'base_price' => 400.00,
            'is_active' => true,
        ]);
        $rule = CommissionRule::create([
            'category_id' => $cat->id,
            'commission_type' => 'percentage',
            'commission_value' => 15.00,
            'is_active' => true,
            'effective_from' => now()->subDay(),
        ]);

        $booking = Booking::create([
            'booking_number' => 'BK-WA-001',
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'address_snapshot' => ['line_1' => 'Test'],
            'problem_description' => '',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 400.00,
            'inspection_fee_snapshot' => 0.00,
            'addons_total_snapshot' => 0.00,
            'estimated_total_snapshot' => 400.00,
            'request_expires_at' => now()->addHour(),
        ]);

        // Historical MistriEarning & MistriPayout remain untouched
        $payment = Payment::create([
            'payment_number' => 'PAY-WA-001',
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'payment_method' => PaymentMethod::CashOnService,
            'status' => PaymentStatus::Paid,
            'amount' => 400.00,
        ]);
        $earning = MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $payment->id,
            'mistri_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'gross_amount' => 400.00,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 15.00,
            'commission_amount' => 60.00,
            'net_amount' => 340.00,
            'status' => 'available',
            'calculated_at' => now(),
        ]);
        $payout = MistriPayout::create([
            'payout_number' => 'PO-WA-001',
            'mistri_id' => $partner->id,
            'amount' => 340.00,
            'status' => 'requested',
            'payout_method' => 'upi',
        ]);

        $ledger = BookingCommissionLedger::create([
            'booking_id' => $booking->id,
            'partner_id' => $partner->id,
            'commission_rule_id' => $rule->id,
            'booking_amount' => '400.00',
            'commission_rate' => '15.00',
            'commission_amount' => '60.00',
            'wallet_deducted_amount' => '20.00',
            'outstanding_amount' => '40.00',
            'status' => BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED,
            'calculated_at' => now(),
        ]);

        $this->assertSame($booking->id, $ledger->booking->id);
        $this->assertSame($partner->id, $ledger->partner->id);
        $this->assertSame($rule->id, $ledger->commissionRule->id);
        $this->assertSame($ledger->id, $booking->commissionLedger->id);
        $this->assertCount(1, $partner->bookingCommissionLedgers);
        $this->assertSame('60.00', $ledger->commission_amount);

        // Historical records untouched
        $this->assertSame('340.00', $earning->fresh()->net_amount);
        $this->assertSame('340.00', $payout->fresh()->amount);

        // Duplicate booking_id on booking_commission_ledgers is blocked
        $this->expectException(QueryException::class);
        BookingCommissionLedger::create([
            'booking_id' => $booking->id,
            'partner_id' => $partner->id,
            'booking_amount' => '400.00',
            'commission_rate' => '15.00',
            'commission_amount' => '60.00',
            'calculated_at' => now(),
        ]);
    }

    private function makePartner(string $phone): User
    {
        $user = User::create([
            'name' => 'Partner '.$phone,
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MD-W-'.substr($phone, -4),
            'verification_status' => MistriVerificationStatus::Verified,
        ]);

        return $user;
    }
}
