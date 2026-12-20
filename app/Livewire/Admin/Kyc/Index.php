<?php

namespace App\Livewire\Admin\Kyc;

use App\Enums\MistriVerificationStatus;
use App\Models\User;
use App\Services\Admin\KycManagementService;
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

    #[Url(as: 'application')]
    public string $applicationFilter = '';

    public function mount(KycManagementService $service): void
    {
        $service->authorizeActor($this->actor());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingApplicationFilter(): void
    {
        $this->resetPage();
    }

    public function render(KycManagementService $service): View
    {
        return view('livewire.admin.kyc.index', [
            'applications' => $service->paginateApplications(
                actor: $this->actor(),
                search: $this->search,
                statusFilter: $this->statusFilter,
                perPage: 10,
                applicationFilter: $this->applicationFilter,
            ),
            'statuses' => MistriVerificationStatus::cases(),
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
