<?php

namespace App\Livewire\Partner;

use App\Enums\PaymentStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\BookingCommissionLedger;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Services\Finance\FinanceService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use App\Services\Finance\PartnerWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Wallet extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public string $rechargeAmount = '500';
    public string $txFilter = 'all';
    public ?int $activeRechargeId = null;
    public ?array $checkoutPayload = null;
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function updatedTxFilter(): void
    {
        $this->resetPage();
    }

    public function setQuickAmount(int $amount): void
    {
        $this->rechargeAmount = (string) $amount;
        $this->resetErrorBag('rechargeAmount');
    }

    public function initiateRecharge(OnlinePaymentService $onlinePaymentService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        $this->checkoutPayload = null;

        $this->validate([
            'rechargeAmount' => ['required', 'numeric', 'min:100', 'max:50000'],
        ]);

        $partner = $this->partnerUser();

        try {
            $result = $onlinePaymentService->initiateWalletRecharge($partner, (float) $this->rechargeAmount);
            $this->activeRechargeId = $result['recharge']->id;
            $this->checkoutPayload = $result['checkout'];
            $this->flashMessage = "Recharge order {$result['recharge']->gateway_order_id} created. Complete payment through the active gateway.";

            if (($result['checkout']['provider'] ?? null) === 'razorpay') {
                $this->dispatch('open-razorpay-checkout', payload: $this->buildRazorpayCheckoutOptions($result['recharge'], $result['checkout'], $partner));
            }
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function verifyRazorpayCallback(int $rechargeId, array $payload, OnlinePaymentService $onlinePaymentService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        $partner = $this->partnerUser();

        $recharge = PartnerWalletRecharge::query()
            ->where('partner_id', $partner->id)
            ->with('payment')
            ->findOrFail($rechargeId);

        try {
            $verified = $onlinePaymentService->verifyWalletRechargeCallback($recharge, $partner, $payload);
            $this->checkoutPayload = null;
            $this->activeRechargeId = null;

            if ($verified->status === PartnerWalletRecharge::STATUS_PAID) {
                $this->flashMessage = "Recharge #{$verified->id} (₹{$verified->amount}) verified and credited to your wallet.";
            } else {
                $this->flashMessage = "Recharge #{$verified->id} status: {$verified->status}.";
            }
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function handleRazorpayDismissed(int $rechargeId): void
    {
        $this->flashMessage = null;
        $this->errorMessage = "Payment cancelled before completion for recharge #{$rechargeId}. No wallet balance was credited.";
    }

    public function markRazorpayFailed(int $rechargeId, string $reason, OnlinePaymentService $onlinePaymentService, FinanceService $financeService): void
    {
        $this->flashMessage = null;
        $partner = $this->partnerUser();

        $recharge = PartnerWalletRecharge::query()
            ->where('partner_id', $partner->id)
            ->with('payment')
            ->findOrFail($rechargeId);

        try {
            if ($recharge->payment && in_array($recharge->payment->status, [PaymentStatus::Pending, PaymentStatus::Initiated], true)) {
                $financeService->markPaymentFailed($recharge->payment, $partner, $reason !== '' ? $reason : 'Razorpay checkout payment failed');
                $recharge->update([
                    'status' => PartnerWalletRecharge::STATUS_FAILED,
                    'failure_reason' => $reason !== '' ? $reason : 'Razorpay checkout payment failed',
                ]);
            }
            $this->checkoutPayload = null;
            $this->activeRechargeId = null;
        } catch (\Throwable) {
            // Keep UI responsive even if webhook already transitioned the payment.
        }

        $this->errorMessage = $reason !== '' ? "Razorpay payment failed: {$reason}" : 'Razorpay payment failed.';
    }

    /**
     * @param  array<string, mixed>  $checkout
     * @return array<string, mixed>
     */
    private function buildRazorpayCheckoutOptions(PartnerWalletRecharge $recharge, array $checkout, \App\Models\User $partner): array
    {
        return [
            'recharge_id' => $recharge->id,
            'key' => (string) ($checkout['key_id'] ?? ''),
            'amount' => (int) ($checkout['amount_paise'] ?? 0),
            'currency' => (string) ($checkout['currency'] ?? 'INR'),
            'name' => 'Mistri Da',
            'description' => "Partner Wallet Recharge #{$recharge->id}",
            'order_id' => (string) ($checkout['order_id'] ?? ''),
            'prefill' => [
                'name' => (string) $partner->name,
                'email' => (string) ($partner->email ?? ''),
                'contact' => (string) ($partner->phone ?? ''),
            ],
            'theme' => [
                'color' => '#FF6B00',
            ],
        ];
    }

    public function syncRechargeStatus(int $rechargeId, OnlinePaymentService $onlinePaymentService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        $partner = $this->partnerUser();

        $recharge = PartnerWalletRecharge::query()
            ->where('partner_id', $partner->id)
            ->with('payment')
            ->findOrFail($rechargeId);

        if (! $recharge->payment) {
            $this->errorMessage = 'Linked gateway payment record not found.';

            return;
        }

        try {
            $onlinePaymentService->syncPaymentStatus($recharge->payment, $partner);
            $fresh = $recharge->fresh();
            if ($fresh->status === PartnerWalletRecharge::STATUS_PAID) {
                $this->checkoutPayload = null;
                $this->activeRechargeId = null;
                $this->flashMessage = "Recharge #{$fresh->id} (₹{$fresh->amount}) verified and credited to your wallet.";
            } else {
                $this->flashMessage = "Recharge #{$fresh->id} status: ".strtoupper((string) $fresh->status).'.';
            }
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(PartnerWalletService $walletService, GatewayConfigService $gatewayConfig): View
    {
        $partner = $this->partnerUser();
        $account = $walletService->getOrCreateWalletAccount($partner->id);

        $totalRecharged = (string) PartnerWalletRecharge::query()
            ->where('partner_id', $partner->id)
            ->where('status', PartnerWalletRecharge::STATUS_PAID)
            ->sum('amount');

        $ledgerAgg = BookingCommissionLedger::query()
            ->where('partner_id', $partner->id)
            ->where('status', '!=', BookingCommissionLedger::STATUS_RULE_MISSING)
            ->selectRaw('COALESCE(SUM(commission_amount), 0) as total_generated, COALESCE(SUM(wallet_deducted_amount), 0) as total_deducted')
            ->first();

        $totalOutstandingPaid = (string) PartnerWalletTransaction::query()
            ->where('partner_id', $partner->id)
            ->where('transaction_type', PartnerWalletTransaction::TYPE_OUTSTANDING_SETTLEMENT)
            ->sum('amount');

        $txQuery = PartnerWalletTransaction::query()
            ->where('partner_id', $partner->id);

        if ($this->txFilter === 'recharge') {
            $txQuery->where('transaction_type', PartnerWalletTransaction::TYPE_WALLET_RECHARGE);
        } elseif ($this->txFilter === 'commission') {
            $txQuery->where('transaction_type', PartnerWalletTransaction::TYPE_COMMISSION_DEDUCTED ?? PartnerWalletTransaction::TYPE_COMMISSION_DEDUCTION);
        } elseif ($this->txFilter === 'settlement') {
            $txQuery->where('transaction_type', PartnerWalletTransaction::TYPE_OUTSTANDING_SETTLEMENT);
        } elseif ($this->txFilter === 'adjustment') {
            $txQuery->whereIn('transaction_type', [
                PartnerWalletTransaction::TYPE_ADMIN_CREDIT,
                PartnerWalletTransaction::TYPE_ADMIN_DEBIT,
                PartnerWalletTransaction::TYPE_ADJUSTMENT,
            ]);
        }

        $recentRecharges = PartnerWalletRecharge::query()
            ->where('partner_id', $partner->id)
            ->latest('id')
            ->limit(5)
            ->get();

        $publicGatewayConfig = $gatewayConfig->getPublicPaymentConfig();

        return view('livewire.partner.wallet', [
            'account' => $account,
            'totalRecharged' => $totalRecharged,
            'totalCommissionGenerated' => (float) ($ledgerAgg->total_generated ?? 0),
            'totalCommissionDeducted' => (float) ($ledgerAgg->total_deducted ?? 0),
            'totalOutstandingPaid' => (float) $totalOutstandingPaid,
            'transactions' => $txQuery->latest('id')->paginate(12),
            'recentRecharges' => $recentRecharges,
            'activeGatewayLabel' => $publicGatewayConfig['active_provider_label'] ?? null,
        ])->title('Partner Wallet & Commission | Mistri Da');
    }
}
