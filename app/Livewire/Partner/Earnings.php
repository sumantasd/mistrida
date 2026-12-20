<?php

namespace App\Livewire\Partner;

use App\Enums\BookingStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\Booking;
use App\Models\PartnerWalletTransaction;
use App\Services\Finance\FinanceService;
use App\Services\Finance\PartnerWalletService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Earnings extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public string $period = 'all';

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public string $search = '';

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->period = 'custom';
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->period = 'custom';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setPeriod(string $period): void
    {
        $this->period = in_array($period, ['all', 'this_month', 'last_month', 'custom'], true) ? $period : 'all';
        if ($this->period !== 'custom') {
            $this->dateFrom = null;
            $this->dateTo = null;
        }
        $this->resetPage();
    }

    public function render(PartnerWalletService $walletService, FinanceService $financeService): View
    {
        $user = $this->partnerUser();
        $walletAccount = $walletService->getOrCreateWalletAccount($user->id);
        $balanceSummary = $financeService->getMistriBalanceSummary($user->id);

        $totalOutstandingSettled = (float) PartnerWalletTransaction::query()
            ->where('partner_id', $user->id)
            ->where('transaction_type', PartnerWalletTransaction::TYPE_OUTSTANDING_SETTLEMENT)
            ->sum('amount');

        $totalWalletRecharge = (float) PartnerWalletTransaction::query()
            ->where('partner_id', $user->id)
            ->where('transaction_type', PartnerWalletTransaction::TYPE_WALLET_RECHARGE)
            ->sum('amount');

        $adminCredits = (float) PartnerWalletTransaction::query()
            ->where('partner_id', $user->id)
            ->where('transaction_type', PartnerWalletTransaction::TYPE_ADMIN_CREDIT)
            ->sum('amount');

        $adminDebits = (float) PartnerWalletTransaction::query()
            ->where('partner_id', $user->id)
            ->where('transaction_type', PartnerWalletTransaction::TYPE_ADMIN_DEBIT)
            ->sum('amount');

        $adminNetAdjustments = round($adminCredits - $adminDebits, 2);

        $bookingsQuery = Booking::query()
            ->where('mistri_id', $user->id)
            ->where('status', BookingStatus::Completed->value)
            ->with([
                'payments' => fn ($q) => $q->latest('id'),
                'commissionLedger',
                'otps' => fn ($q) => $q->where('purpose', \App\Models\BookingOtp::PURPOSE_COMPLETE_JOB)->whereNotNull('consumed_at'),
            ]);

        if ($this->period === 'this_month') {
            $bookingsQuery->whereBetween('completed_at', [now()->startOfMonth(), now()->endOfMonth()]);
        } elseif ($this->period === 'last_month') {
            $last = now()->subMonthNoOverflow();
            $bookingsQuery->whereBetween('completed_at', [$last->copy()->startOfMonth(), $last->copy()->endOfMonth()]);
        } elseif ($this->period === 'custom') {
            if ($this->dateFrom) {
                $bookingsQuery->whereDate('completed_at', '>=', $this->dateFrom);
            }
            if ($this->dateTo) {
                $bookingsQuery->whereDate('completed_at', '<=', $this->dateTo);
            }
        }

        $trimmedSearch = trim($this->search);
        if ($trimmedSearch !== '') {
            $like = '%'.$trimmedSearch.'%';
            $bookingsQuery->where(function ($bq) use ($like): void {
                $bq->where('booking_number', 'like', $like)
                    ->orWhere('service_name_snapshot', 'like', $like);
            });
        }

        return view('livewire.partner.earnings', [
            'kpis' => [
                'wallet_balance' => round((float) $walletAccount->balance, 2),
                'outstanding_commission' => round((float) $walletAccount->outstanding_balance, 2),
                'total_service_value' => $balanceSummary['total_gross'],
                'total_commission_generated' => $balanceSummary['total_commission'],
                'total_commission_deducted' => $balanceSummary['total_commission_deducted'],
                'net_partner_earnings' => $balanceSummary['total_net_earned'],
                'total_outstanding_settled' => round($totalOutstandingSettled, 2),
                'total_wallet_recharge' => round($totalWalletRecharge, 2),
                'total_admin_adjustments' => $adminNetAdjustments,
            ],
            'completedBookings' => $bookingsQuery->latest('completed_at')->latest('id')->paginate(15),
        ])->title('Partner Earnings & Commission | Mistri Da');
    }
}
