<?php

namespace App\Livewire\Admin\Finance;

use App\Models\Refund;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Refunds extends Component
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

    public function approve(int $refundId, FinanceService $financeService): void
    {
        $this->resetMessages();
        try {
            $refund = Refund::query()->findOrFail($refundId);
            $financeService->reviewRefund($refund, auth()->user(), 'approve');
            $this->flashMessage = "Refund {$refund->refund_number} approved.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function reject(int $refundId, FinanceService $financeService): void
    {
        $this->resetMessages();
        try {
            $refund = Refund::query()->findOrFail($refundId);
            $financeService->reviewRefund($refund, auth()->user(), 'reject', $this->reasons[$refundId] ?? '');
            $this->flashMessage = "Refund {$refund->refund_number} rejected.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function process(int $refundId, FinanceService $financeService): void
    {
        $this->resetMessages();
        try {
            $refund = Refund::query()->findOrFail($refundId);
            $financeService->processRefund($refund, auth()->user(), $this->references[$refundId] ?? '');
            $this->flashMessage = "Refund {$refund->refund_number} processed.";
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
        $query = Refund::query()
            ->with(['payment:id,payment_number,amount,refunded_amount,status', 'booking:id,booking_number', 'requester:id,name'])
            ->latest('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.finance.refunds', [
            'refunds' => $query->paginate(15),
        ]);
    }
}
