<?php

namespace App\Livewire\Admin\Finance;

use App\Models\MistriPayout;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Payouts extends Component
{
    use WithPagination;

    public string $status = '';
    public array $references = [];
    public array $reasons = [];
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function approve(int $payoutId, FinanceService $financeService): void
    {
        abort_unless(auth()->user()?->can('payouts.manage'), 403);
        $this->resetMessages();
        try {
            $payout = MistriPayout::query()->findOrFail($payoutId);
            $financeService->reviewPayout($payout, auth()->user(), 'approve');
            $this->flashMessage = "Payout {$payout->payout_number} approved.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function reject(int $payoutId, FinanceService $financeService): void
    {
        abort_unless(auth()->user()?->can('payouts.manage'), 403);
        $this->resetMessages();
        try {
            $payout = MistriPayout::query()->findOrFail($payoutId);
            $financeService->reviewPayout($payout, auth()->user(), 'reject', $this->reasons[$payoutId] ?? '');
            $this->flashMessage = "Payout {$payout->payout_number} rejected.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function process(int $payoutId, FinanceService $financeService): void
    {
        abort_unless(auth()->user()?->can('payouts.manage'), 403);
        $this->resetMessages();
        try {
            $payout = MistriPayout::query()->findOrFail($payoutId);
            $financeService->processPayout($payout, auth()->user(), $this->references[$payoutId] ?? '');
            $this->flashMessage = "Payout {$payout->payout_number} marked as processed.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(): View
    {
        $query = MistriPayout::query()
            ->with([
                'mistri:id,name,phone',
                'mistri.mistriProfile:id,user_id',
                'mistri.mistriProfile.bankAccount:id,mistri_profile_id,bank_name,account_number_masked,ifsc_code,upi_id,is_verified',
                'reviewer:id,name',
                'processor:id,name',
            ])
            ->latest('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.finance.payouts', [
            'payouts' => $query->paginate(15),
        ]);
    }
}
