<?php

namespace App\Livewire\Admin\Finance;

use App\Models\MistriEarning;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Earnings extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = MistriEarning::query()
            ->with(['booking:id,booking_number,service_name_snapshot', 'mistri:id,name,phone', 'payment:id,payment_number,status'])
            ->latest('id');

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->whereHas('mistri', fn ($mq) => $mq->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$term}%"));
            });
        }

        return view('livewire.admin.finance.earnings', [
            'earnings' => $query->paginate(15),
        ]);
    }
}
