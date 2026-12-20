<?php

namespace App\Livewire\Admin\Finance;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\MistriEarning;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Models\User;
use App\Services\Finance\OnlinePaymentService;
use App\Services\Finance\PartnerWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Wallets extends Component
{
    use WithPagination;

    public string $tab = 'wallets';
    public string $search = '';
    public string $rechargeStatusFilter = '';
    public string $rechargeGatewayFilter = '';
    public string $legacyDateFilter = '';
    public ?int $selectedPartnerId = null;

    /** @var array<int, string> */
    public array $legacyApprovedTypes = [];

    /** @var array<int, string> */
    public array $legacyApprovedRates = [];

    /** @var array<int, string> */
    public array $legacyApprovalReasons = [];

    public string $adjustType = 'admin_credit';
    public string $adjustAmount = '';
    public string $adjustReason = '';

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRechargeStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedRechargeGatewayFilter(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['wallets', 'recharges', 'missing_rules', 'legacy_reconciliation'], true) ? $tab : 'wallets';
        $this->resetPage();
    }

    public function reconcileLegacyVerified(int $bookingId, PartnerWalletService $walletService): void
    {
        abort_unless(auth()->user()?->can('payments.manage'), 403);
        $this->flashMessage = null;
        $this->errorMessage = null;

        $booking = Booking::query()->findOrFail($bookingId);

        try {
            $ledger = $walletService->reconcileLegacyBookingCommission(
                booking: $booking,
                actor: auth()->user(),
            );
            $this->flashMessage = "Legacy commission reconciled for {$booking->booking_number} (₹{$ledger->commission_amount}, {$ledger->status}).";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function approveLegacyCommission(int $bookingId, PartnerWalletService $walletService): void
    {
        abort_unless(auth()->user()?->can('payments.manage'), 403);
        $this->flashMessage = null;
        $this->errorMessage = null;

        $booking = Booking::query()->findOrFail($bookingId);
        $type = $this->legacyApprovedTypes[$bookingId] ?? 'percentage';
        $rate = $this->legacyApprovedRates[$bookingId] ?? '';
        $reason = $this->legacyApprovalReasons[$bookingId] ?? '';

        if (! is_numeric($rate)) {
            $this->errorMessage = 'Please enter a valid numeric commission rate.';

            return;
        }

        try {
            $ledger = $walletService->reconcileLegacyBookingCommission(
                booking: $booking,
                actor: auth()->user(),
                approvedRate: (float) $rate,
                approvedType: $type,
                reason: $reason,
            );
            unset($this->legacyApprovedTypes[$bookingId], $this->legacyApprovedRates[$bookingId], $this->legacyApprovalReasons[$bookingId]);
            $this->flashMessage = "Approved & reconciled legacy commission for {$booking->booking_number} (₹{$ledger->commission_amount}).";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function inspectPartner(int $partnerId): void
    {
        abort_unless(auth()->user()?->can('payments.view') || auth()->user()?->can('payments.manage'), 403);
        $this->selectedPartnerId = $partnerId;
        $this->adjustAmount = '';
        $this->adjustReason = '';
    }

    public function closePartner(): void
    {
        $this->selectedPartnerId = null;
    }

    public function submitAdjustment(PartnerWalletService $walletService): void
    {
        abort_unless(auth()->user()?->can('payments.manage'), 403);
        $this->flashMessage = null;
        $this->errorMessage = null;

        $this->validate([
            'selectedPartnerId' => ['required', 'integer', 'exists:users,id'],
            'adjustType' => ['required', 'in:admin_credit,admin_debit'],
            'adjustAmount' => ['required', 'numeric', 'gt:0'],
            'adjustReason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        $partner = User::query()->findOrFail((int) $this->selectedPartnerId);

        try {
            $walletService->adminAdjustWallet(
                $partner,
                $this->adjustType,
                (float) $this->adjustAmount,
                $this->adjustReason,
                auth()->user()
            );
            $this->adjustAmount = '';
            $this->adjustReason = '';
            $this->flashMessage = 'Wallet adjustment recorded in immutable ledger.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function reconcileRecharge(int $rechargeId, OnlinePaymentService $onlinePaymentService): void
    {
        abort_unless(auth()->user()?->can('payments.manage'), 403);
        $this->flashMessage = null;
        $this->errorMessage = null;

        $recharge = PartnerWalletRecharge::query()->with('payment')->findOrFail($rechargeId);
        if (! $recharge->payment) {
            $this->errorMessage = 'No linked payment record found for this recharge.';

            return;
        }

        try {
            $onlinePaymentService->syncPaymentStatus($recharge->payment, auth()->user());
            $this->flashMessage = "Reconciled recharge #{$recharge->id}.";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function retryMissingRuleSettlement(int $bookingId, PartnerWalletService $walletService): void
    {
        abort_unless(auth()->user()?->can('payments.manage') || auth()->user()?->can('commission.manage'), 403);
        $this->flashMessage = null;
        $this->errorMessage = null;

        $booking = Booking::query()->findOrFail($bookingId);
        $ledger = $walletService->settleBookingCommission($booking, auth()->user());

        if ($ledger->status === BookingCommissionLedger::STATUS_RULE_MISSING) {
            $this->errorMessage = "Still no active commission rule found for booking {$booking->booking_number}. Configure a rule first.";

            return;
        }

        $this->flashMessage = "Commission settled for booking {$booking->booking_number} (₹{$ledger->commission_amount}).";
    }

    public function render(): View
    {
        abort_unless(auth()->user()?->can('payments.view') || auth()->user()?->can('payments.manage'), 403);

        $walletAgg = PartnerWalletAccount::query()
            ->selectRaw('COALESCE(SUM(balance), 0) as total_balance, COALESCE(SUM(outstanding_balance), 0) as total_outstanding')
            ->first();

        $ledgerAgg = BookingCommissionLedger::query()
            ->where('status', '!=', BookingCommissionLedger::STATUS_RULE_MISSING)
            ->selectRaw('COALESCE(SUM(commission_amount), 0) as total_generated, COALESCE(SUM(commission_amount - outstanding_amount), 0) as total_collected')
            ->first();

        $rechargeStats = [
            'total_amount' => (float) PartnerWalletRecharge::query()->where('status', 'paid')->sum('amount'),
            'paid_count' => PartnerWalletRecharge::query()->where('status', 'paid')->count(),
            'pending_count' => PartnerWalletRecharge::query()->where('status', 'pending')->count(),
            'failed_count' => PartnerWalletRecharge::query()->whereIn('status', ['failed', 'cancelled'])->count(),
        ];

        $trimmedSearch = trim($this->search);

        $wallets = PartnerWalletAccount::query()
            ->with(['partner:id,name,phone', 'partner.mistriProfile:id,user_id,provider_code'])
            ->when($trimmedSearch !== '', function ($q) use ($trimmedSearch): void {
                $like = '%'.$trimmedSearch.'%';
                $q->whereHas('partner', function ($pq) use ($like, $trimmedSearch): void {
                    $pq->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('id', is_numeric($trimmedSearch) ? (int) $trimmedSearch : 0);
                });
            })
            ->orderByDesc('outstanding_balance')
            ->orderByDesc('balance')
            ->paginate(12);

        $recharges = PartnerWalletRecharge::query()
            ->with(['partner:id,name,phone', 'payment:id,partner_wallet_recharge_id,payment_number,status'])
            ->when($this->rechargeStatusFilter !== '', fn ($q) => $q->where('status', $this->rechargeStatusFilter))
            ->when($this->rechargeGatewayFilter !== '', fn ($q) => $q->where('gateway', $this->rechargeGatewayFilter))
            ->when($trimmedSearch !== '', function ($q) use ($trimmedSearch): void {
                $like = '%'.$trimmedSearch.'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('gateway_order_id', 'like', $like)
                        ->orWhere('gateway_payment_id', 'like', $like)
                        ->orWhereHas('partner', fn ($pq) => $pq->where('name', 'like', $like)->orWhere('phone', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(12);

        $missingRuleLedgers = BookingCommissionLedger::query()
            ->with(['booking:id,booking_number,service_name_snapshot,estimated_total_snapshot', 'partner:id,name,phone'])
            ->where('status', BookingCommissionLedger::STATUS_RULE_MISSING)
            ->latest('id')
            ->paginate(12);

        $walletService = app(PartnerWalletService::class);
        $legacyBookings = Booking::query()
            ->with([
                'mistri:id,name,phone',
                'service:id,category_id,name',
                'payments' => fn ($q) => $q->latest('id'),
                'otps' => fn ($q) => $q->where('purpose', \App\Models\BookingOtp::PURPOSE_COMPLETE_JOB),
            ])
            ->where('status', BookingStatus::Completed->value)
            ->doesntHave('commissionLedger')
            ->when($this->legacyDateFilter !== '', fn ($q) => $q->whereDate('completed_at', $this->legacyDateFilter))
            ->when($trimmedSearch !== '', function ($q) use ($trimmedSearch): void {
                $like = '%'.$trimmedSearch.'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('booking_number', 'like', $like)
                        ->orWhere('service_name_snapshot', 'like', $like)
                        ->orWhereHas('mistri', fn ($mq) => $mq->where('name', 'like', $like)->orWhere('phone', 'like', $like));
                });
            })
            ->latest('completed_at')
            ->paginate(12);

        $legacyEvidenceMap = [];
        $legacyEarningsMap = [];
        foreach ($legacyBookings as $lb) {
            $legacyEvidenceMap[$lb->id] = $walletService->resolveLegacyCommissionEvidence($lb);
            $legacyEarningsMap[$lb->id] = MistriEarning::query()->where('booking_id', $lb->id)->latest('id')->first();
        }

        $inspectedPartner = null;
        $inspectedTransactions = collect();
        $inspectedLedgers = collect();
        if ($this->selectedPartnerId !== null) {
            $inspectedPartner = PartnerWalletAccount::query()
                ->with(['partner:id,name,phone'])
                ->where('partner_id', $this->selectedPartnerId)
                ->first();
            $inspectedTransactions = PartnerWalletTransaction::query()
                ->where('partner_id', $this->selectedPartnerId)
                ->latest('id')
                ->limit(15)
                ->get();
            $inspectedLedgers = BookingCommissionLedger::query()
                ->with('booking:id,booking_number,service_name_snapshot')
                ->where('partner_id', $this->selectedPartnerId)
                ->latest('id')
                ->limit(15)
                ->get();
        }

        return view('livewire.admin.finance.wallets', [
            'totalWalletBalance' => (float) ($walletAgg->total_balance ?? 0),
            'totalOutstanding' => (float) ($walletAgg->total_outstanding ?? 0),
            'totalCommissionGenerated' => (float) ($ledgerAgg->total_generated ?? 0),
            'totalCommissionCollected' => (float) ($ledgerAgg->total_collected ?? 0),
            'rechargeStats' => $rechargeStats,
            'wallets' => $wallets,
            'recharges' => $recharges,
            'missingRuleLedgers' => $missingRuleLedgers,
            'legacyBookings' => $legacyBookings,
            'legacyEvidenceMap' => $legacyEvidenceMap,
            'legacyEarningsMap' => $legacyEarningsMap,
            'inspectedPartner' => $inspectedPartner,
            'inspectedTransactions' => $inspectedTransactions,
            'inspectedLedgers' => $inspectedLedgers,
        ]);
    }
}
