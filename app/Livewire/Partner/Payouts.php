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
    public string $payoutMethod = 'upi';
    public string $accountIdentifier = '';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function requestPayout(FinanceService $financeService): void
    {
        $this->errorMessage = null;
        $user = $this->partnerUser();

        $validated = $this->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payoutMethod' => ['required', 'in:bank_transfer,upi'],
            'accountIdentifier' => ['required', 'string', 'min:4', 'max:100'],
        ]);

        try {
            $financeService->requestPayout(
                mistri: $user,
                amount: (float) $validated['amount'],
                payoutMethod: $validated['payoutMethod'],
                accountIdentifier: trim($validated['accountIdentifier']),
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
        $balance = $financeService->getMistriBalanceSummary($user->id);
        $settings = $financeService->getFinanceSettings();

        $payouts = MistriPayout::query()
            ->where('mistri_id', $user->id)
            ->with('transactions')
            ->latest('id')
            ->paginate(15);

        return view('livewire.partner.payouts', [
            'balance' => $balance,
            'settings' => $settings,
            'payouts' => $payouts,
        ])->title('Payout History | Mistri Da');
    }
}
