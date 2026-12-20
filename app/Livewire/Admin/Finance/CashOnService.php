<?php

namespace App\Livewire\Admin\Finance;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class CashOnService extends Component
{
    use WithPagination;

    public string $status = '';

    public string $search = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = Payment::query()
            ->where('payment_purpose', 'booking')
            ->where('payment_method', PaymentMethod::CashOnService->value)
            ->with([
                'booking:id,booking_number,service_name_snapshot,status,estimated_total_snapshot',
                'booking.commissionLedger',
                'customer:id,name,phone',
                'mistri:id,name',
            ])
            ->latest('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term): void {
                $q->where('payment_number', 'like', "%{$term}%")
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$term}%"))
                    ->orWhereHas('mistri', fn ($mq) => $mq->where('name', 'like', "%{$term}%"));
            });
        }

        return view('livewire.admin.finance.cash-on-service', [
            'payments' => $query->paginate(15),
        ]);
    }
}
