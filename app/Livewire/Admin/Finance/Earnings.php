<?php

namespace App\Livewire\Admin\Finance;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletTransaction;
use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Earnings extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showReversed = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedShowReversed(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $completedServiceValue = (float) Booking::query()
            ->where('status', BookingStatus::Completed->value)
            ->sum('estimated_total_snapshot');

        $customerDirectCollection = (float) Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->where('payment_method', PaymentMethod::CashOnService->value)
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Completed->value))
            ->sum('amount');

        $ledgerAgg = BookingCommissionLedger::query()
            ->where('status', '!=', BookingCommissionLedger::STATUS_REVERSED)
            ->selectRaw('COALESCE(SUM(commission_amount), 0) as generated, COALESCE(SUM(wallet_deducted_amount), 0) as deducted')
            ->first();

        $outstandingSettled = (float) PartnerWalletTransaction::query()
            ->where('transaction_type', PartnerWalletTransaction::TYPE_OUTSTANDING_SETTLEMENT)
            ->sum('amount');

        $walletAgg = PartnerWalletAccount::query()
            ->selectRaw('COALESCE(SUM(balance), 0) as total_balance, COALESCE(SUM(outstanding_balance), 0) as total_outstanding')
            ->first();

        $walletRecharges = (float) PartnerWalletTransaction::query()
            ->where('transaction_type', PartnerWalletTransaction::TYPE_WALLET_RECHARGE)
            ->sum('amount');

        $adminCredits = (float) PartnerWalletTransaction::query()
            ->where('transaction_type', PartnerWalletTransaction::TYPE_ADMIN_CREDIT)
            ->sum('amount');

        $adminDebits = (float) PartnerWalletTransaction::query()
            ->where('transaction_type', PartnerWalletTransaction::TYPE_ADMIN_DEBIT)
            ->sum('amount');

        $legacyPayouts = (float) MistriPayout::query()
            ->where('status', 'processed')
            ->sum('amount');

        $query = MistriEarning::query()
            ->with(['booking:id,booking_number,service_name_snapshot,status', 'mistri:id,name,phone', 'payment:id,payment_number,status'])
            ->latest('id');

        if (! $this->showReversed) {
            $query->where('status', '!=', 'reversed')
                ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Completed->value));
        }

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term): void {
                $q->whereHas('mistri', fn ($mq) => $mq->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$term}%"));
            });
        }

        return view('livewire.admin.finance.earnings', [
            'summary' => [
                'completed_service_value' => round($completedServiceValue, 2),
                'customer_direct_collection' => round($customerDirectCollection, 2),
                'commission_generated' => round((float) ($ledgerAgg->generated ?? 0), 2),
                'commission_collected' => round((float) ($ledgerAgg->deducted ?? 0) + $outstandingSettled, 2),
                'outstanding_commission' => round((float) ($walletAgg->total_outstanding ?? 0), 2),
                'partner_wallet_balances' => round((float) ($walletAgg->total_balance ?? 0), 2),
                'wallet_recharges' => round($walletRecharges, 2),
                'admin_wallet_adjustments' => round($adminCredits - $adminDebits, 2),
                'legacy_historical_payouts' => round($legacyPayouts, 2),
            ],
            'earnings' => $query->paginate(15),
        ]);
    }
}
