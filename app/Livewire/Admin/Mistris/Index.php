<?php

namespace App\Livewire\Admin\Mistris;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\MistriManagementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    #[Url(as: 'verification')]
    public string $verificationFilter = '';

    #[Url(as: 'status')]
    public string $statusFilter = '';

    public bool $showStatusConfirmModal = false;

    public ?int $statusTargetId = null;

    public string $statusTargetName = '';

    public string $statusTargetValue = '';

    public ?string $flashSuccess = null;

    public function mount(MistriManagementService $service): void
    {
        $service->authorizeActor($this->actor());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingVerificationFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function confirmStatusChange(int $mistriId, string $targetStatus, MistriManagementService $service): void
    {
        $statusEnum = UserStatus::tryFrom($targetStatus);
        if ($statusEnum === null) {
            return;
        }

        $target = $service->findMistriForActor($this->actor(), $mistriId);
        $this->statusTargetId = $target->id;
        $this->statusTargetName = (string) $target->name;
        $this->statusTargetValue = $statusEnum->value;
        $this->showStatusConfirmModal = true;
    }

    public function executeStatusChange(MistriManagementService $service): void
    {
        if ($this->statusTargetId === null) {
            return;
        }

        $statusEnum = UserStatus::from($this->statusTargetValue);
        $updated = $service->changeAccountStatus($this->actor(), $this->statusTargetId, $statusEnum);

        $this->flashSuccess = "Mistri [{$updated->name}] account is now {$statusEnum->value}.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showStatusConfirmModal = false;
        $this->statusTargetId = null;
        $this->statusTargetName = '';
        $this->statusTargetValue = '';
    }

    public function render(MistriManagementService $service): View
    {
        return view('livewire.admin.mistris.index', [
            'mistris' => $service->paginateMistris(
                actor: $this->actor(),
                search: $this->search,
                verificationFilter: $this->verificationFilter,
                statusFilter: $this->statusFilter,
                perPage: 10,
            ),
            'verificationStatuses' => MistriVerificationStatus::cases(),
            'accountStatuses' => UserStatus::cases(),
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
