<?php

namespace App\Livewire\Admin\Finance;

use App\Models\Payment;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Show extends Component
{
    public Payment $payment;

    public string $referenceNumber = '';
    public string $actionNotes = '';
    public string $refundAmount = '';
    public string $refundReason = '';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(Payment $payment): void
    {
        $this->payment = $payment->load(['booking', 'customer', 'mistri', 'confirmedBy', 'transactions.actor', 'earning', 'refunds.requester']);
    }

    public function confirmCash(FinanceService $financeService): void
    {
        $this->resetMessages();
        try {
            $this->payment = $financeService->confirmCashOnService(
                payment: $this->payment,
                actor: auth()->user(),
                reference: $this->referenceNumber !== '' ? $this->referenceNumber : null,
                notes: $this->actionNotes !== '' ? $this->actionNotes : null
            );
            $this->flashMessage = 'Cash on Service payment confirmed and Mistri earning recorded.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function markFailed(FinanceService $financeService): void
    {
        $this->resetMessages();
        try {
            $this->payment = $financeService->markPaymentFailed($this->payment, auth()->user(), $this->actionNotes ?: null);
            $this->flashMessage = 'Payment marked as failed.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function cancelPayment(FinanceService $financeService): void
    {
        $this->resetMessages();
        try {
            $this->payment = $financeService->cancelPayment($this->payment, auth()->user(), $this->actionNotes ?: null);
            $this->flashMessage = 'Payment cancelled.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function submitRefund(FinanceService $financeService): void
    {
        $this->resetMessages();
        $this->validate([
            'refundAmount' => ['required', 'numeric', 'min:0.01'],
            'refundReason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $financeService->requestRefund($this->payment, auth()->user(), (float) $this->refundAmount, $this->refundReason);
            $this->refundAmount = '';
            $this->refundReason = '';
            $this->payment = $this->payment->fresh(['booking', 'customer', 'mistri', 'confirmedBy', 'transactions.actor', 'earning', 'refunds.requester']);
            $this->flashMessage = 'Refund request created.';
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
        return view('livewire.admin.finance.show');
    }
}
