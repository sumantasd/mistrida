<?php

namespace App\Livewire\Admin\Finance;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class CashOnService extends Component
{
    use WithPagination;

    public string $status = 'pending';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function confirmPayment(int $paymentId, FinanceService $financeService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        try {
            $payment = Payment::query()->findOrFail($paymentId);
            $confirmed = $financeService->confirmCashOnService($payment, auth()->user());
            $this->flashMessage = "Confirmed Cash on Service for {$confirmed->payment_number}.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function render(): View
    {
        $query = Payment::query()
            ->where('payment_method', PaymentMethod::CashOnService->value)
            ->with(['booking:id,booking_number,service_name_snapshot,status', 'customer:id,name,phone', 'mistri:id,name'])
            ->latest('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.finance.cash-on-service', [
            'payments' => $query->paginate(15),
        ]);
    }
}
