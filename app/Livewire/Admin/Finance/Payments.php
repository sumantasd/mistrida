<?php

namespace App\Livewire\Admin\Finance;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Payments extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public string $method = '';

    public string $bookingId = '';
    public string $newMethod = 'cash_on_service';
    public string $notes = '';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedMethod(): void
    {
        $this->resetPage();
    }

    public function createPayment(FinanceService $financeService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        $this->validate([
            'bookingId' => ['required', 'integer', 'exists:bookings,id'],
            'newMethod' => ['required', 'in:cash_on_service,online_gateway'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $booking = Booking::query()->findOrFail((int) $this->bookingId);
            $payment = $financeService->createPaymentRecord(
                booking: $booking,
                method: PaymentMethod::from($this->newMethod),
                actor: auth()->user(),
                notes: $this->notes !== '' ? $this->notes : null
            );

            $this->bookingId = '';
            $this->notes = '';
            $this->flashMessage = "Payment {$payment->payment_number} created.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function render(): View
    {
        $query = Payment::query()
            ->where('payment_purpose', 'booking')
            ->with(['booking:id,booking_number,service_name_snapshot,status', 'customer:id,name,phone', 'mistri:id,name'])
            ->latest('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        if ($this->method !== '') {
            $query->where('payment_method', $this->method);
        }

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('payment_number', 'like', "%{$term}%")
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$term}%"));
            });
        }

        return view('livewire.admin.finance.payments', [
            'payments' => $query->paginate(15),
        ]);
    }
}
