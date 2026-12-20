<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\MistriPayout;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Payouts extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public string $amount = '';

    public string $payoutMethod = 'bank_transfer';

    public string $accountIdentifier = '';

    public bool $useVerifiedBank = true;

    public ?string $flashMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $bank = $this->partnerProfile()->bankAccount;
        if (! $bank || ! $bank->is_verified) {
            $this->useVerifiedBank = false;
            $this->payoutMethod = 'upi';
        }
    }

    public function requestPayout(FinanceService $financeService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        $user = $this->partnerUser();
        $profile = $this->partnerProfile()->load('bankAccount');

        if (! $profile->canAcceptJobs()) {
            $this->errorMessage = 'Only approved and active partners can request payouts.';

            return;
        }

        $balance = $financeService->getMistriBalanceSummary($user->id);
        if (($balance['available_balance'] ?? 0) <= 0) {
            $this->errorMessage = 'Payout requests are disabled for direct Cash/UPI customer collections.';

            return;
        }

        $validated = $this->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payoutMethod' => ['required', 'in:bank_transfer,upi'],
        ]);

        $bank = $profile->bankAccount;
        $identifier = trim($this->accountIdentifier);

        if ($validated['payoutMethod'] === 'bank_transfer') {
            if (! $bank || ! $bank->is_verified) {
                $this->errorMessage = 'A verified bank account is required for bank transfer payouts.';

                return;
            }
            $identifier = $bank->account_number_masked;
        } elseif ($this->useVerifiedBank && $bank && $bank->is_verified && filled($bank->upi_id)) {
            $identifier = (string) $bank->upi_id;
        } else {
            $this->validate([
                'accountIdentifier' => ['required', 'string', 'min:4', 'max:100'],
            ]);
        }

        try {
            $financeService->requestPayout(
                mistri: $user,
                amount: (float) $validated['amount'],
                payoutMethod: $validated['payoutMethod'],
                accountIdentifier: $identifier,
                actor: $user,
            );
            $this->reset(['amount', 'accountIdentifier']);
            $this->flashMessage = 'Payout request submitted for admin review.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(FinanceService $financeService): View
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile()->load('bankAccount');
        $balance = $financeService->getMistriBalanceSummary($user->id);
        $settings = $financeService->getFinanceSettings();

        $payouts = MistriPayout::query()
            ->where('mistri_id', $user->id)
            ->with('transactions')
            ->latest('id')
            ->paginate(15);

        return view('livewire.partner.payouts', [
            'profile' => $profile,
            'bankAccount' => $profile->bankAccount,
            'balance' => $balance,
            'settings' => $settings,
            'payouts' => $payouts,
        ])->title('Payout History | Mistri Da');
    }
}
