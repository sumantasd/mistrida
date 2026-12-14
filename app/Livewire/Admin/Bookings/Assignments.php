<?php

namespace App\Livewire\Admin\Bookings;

use App\Models\BookingReassignment;
use App\Models\BookingStatusHistory;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Assignments extends Component
{
    use WithPagination;

    public function mount(BookingService $service): void
    {
        if (! $service->isActiveAdminWithPermission($this->actor(), 'bookings.history.view')) {
            abort(403, 'Unauthorized.');
        }
    }

    public function render(BookingService $service): View
    {
        if (! $service->isActiveAdminWithPermission($this->actor(), 'bookings.history.view')) {
            abort(403, 'Unauthorized.');
        }

        return view('livewire.admin.bookings.assignments', [
            'reassignments' => BookingReassignment::query()
                ->with(['booking:id,booking_number', 'fromMistri:id,name', 'toMistri:id,name', 'actor:id,name'])
                ->latest('id')
                ->paginate(10, ['*'], 'reassignPage'),
            'histories' => BookingStatusHistory::query()
                ->with(['booking:id,booking_number', 'actor:id,name'])
                ->latest('id')
                ->paginate(15, ['*'], 'historyPage'),
        ]);
    }

    private function actor(): User
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if ($user === null) {
            abort(403, 'Unauthorized.');
        }

        return $user;
    }
}
