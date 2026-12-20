<?php

namespace App\Livewire\Admin\Finance;

use App\Models\PaymentTransaction;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Transactions extends Component
{
    use WithPagination;

    public string $search = '';
    public string $type = '';
    public string $purpose = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedPurpose(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = PaymentTransaction::query()
            ->with(['payment.booking:id,booking_number', 'actor:id,name'])
            ->latest('id');

        if ($this->type !== '') {
            $query->where('type', $this->type);
        }

        if ($this->purpose !== '') {
            $query->whereHas('payment', function ($pq): void {
                if ($this->purpose === 'partner_subscription') {
                    $pq->where('payment_purpose', 'subscription')->whereNotNull('partner_subscription_id');
                } elseif ($this->purpose === 'customer_subscription') {
                    $pq->where('payment_purpose', 'subscription')->whereNotNull('customer_subscription_id');
                } else {
                    $pq->where('payment_purpose', $this->purpose);
                }
            });
        }

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('transaction_number', 'like', "%{$term}%")
                    ->orWhere('reference', 'like', "%{$term}%")
                    ->orWhereHas('payment', fn ($pq) => $pq->where('payment_number', 'like', "%{$term}%"));
            });
        }

        return view('livewire.admin.finance.transactions', [
            'transactions' => $query->paginate(15),
        ]);
    }
}
