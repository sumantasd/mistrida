<?php

namespace App\Livewire\Admin\Bookings;

use App\Enums\BookingStatus;
use App\Models\Service;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    #[Url(as: 'status')]
    public string $statusFilter = '';

    public string $serviceFilter = '';

    public string $customerFilter = '';

    public string $mistriFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function mount(BookingService $service): void
    {
        if (! $service->isActiveAdminWithPermission($this->actor(), 'bookings.view')) {
            abort(403, 'Unauthorized.');
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingServiceFilter(): void
    {
        $this->resetPage();
    }

    public function render(BookingService $service): View
    {
        return view('livewire.admin.bookings.index', [
            'bookings' => $service->paginateForAdmin(
                actor: $this->actor(),
                search: $this->search,
                status: $this->statusFilter,
                serviceId: $this->serviceFilter !== '' ? (int) $this->serviceFilter : null,
                customerId: $this->customerFilter !== '' ? (int) $this->customerFilter : null,
                mistriId: $this->mistriFilter !== '' ? (int) $this->mistriFilter : null,
                dateFrom: $this->dateFrom,
                dateTo: $this->dateTo,
                perPage: 10,
            ),
            'statuses' => BookingStatus::cases(),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
            'customers' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'customer'))->orderBy('name')->get(['id', 'name']),
            'mistris' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'mistri'))->orderBy('name')->get(['id', 'name']),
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
