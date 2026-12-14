<?php

namespace App\Livewire\Customer;

use App\Models\Payment;
use Illuminate\View\View;
use Livewire\Component;

class Payments extends Component
{
    public string $statusFilter = 'all';

    public function setFilter(string $filter): void
    {
        $this->statusFilter = $filter;
    }

    public function render(): View
    {
        $query = Payment::query()
            ->with(['booking:id,booking_number,service_id,scheduled_date', 'booking.service:id,name'])
            ->where('customer_id', auth()->id())
            ->latest('id');

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.customer.payments', [
            'payments' => $query->get(),
        ]);
    }
}
