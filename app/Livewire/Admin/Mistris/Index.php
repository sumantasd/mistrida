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

    public bool $showDeleteConfirmModal = false;

    public ?int $deleteTargetId = null;

    public string $deleteTargetName = '';

    public string $deleteReason = '';

    /** @var array{bookings: int, earnings: int, payouts: int, payments: int, documents: int, other_refs: int, has_history: bool} */
    public array $deleteDependencies = [
        'bookings' => 0,
        'earnings' => 0,
        'payouts' => 0,
        'payments' => 0,
        'documents' => 0,
        'other_refs' => 0,
        'has_history' => false,
    ];

    public ?string $flashSuccess = null;

    public ?string $flashError = null;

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

    public function confirmDeleteMistri(int $mistriId, MistriManagementService $service): void
    {
        $this->flashError = null;
        $target = $service->findMistriForActor($this->actor(), $mistriId);
        $this->deleteTargetId = $target->id;
        $this->deleteTargetName = (string) $target->name;
        $this->deleteReason = '';
        $this->deleteDependencies = $service->inspectMistriDependencies($this->actor(), $mistriId);
        $this->showDeleteConfirmModal = true;
    }

    public function executeDeleteMistri(MistriManagementService $service): void
    {
        if ($this->deleteTargetId === null) {
            return;
        }

        $this->validate([
            'deleteReason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        try {
            $mode = $service->safeDeleteOrArchiveMistri($this->actor(), $this->deleteTargetId, $this->deleteReason);
            $this->flashSuccess = $mode === 'archived'
                ? "Mistri [{$this->deleteTargetName}] archived safely while preserving booking and financial history."
                : "Demo/clean Mistri [{$this->deleteTargetName}] permanently deleted.";
            $this->closeModals();
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function closeModals(): void
    {
        $this->showStatusConfirmModal = false;
        $this->statusTargetId = null;
        $this->statusTargetName = '';
        $this->statusTargetValue = '';
        $this->showDeleteConfirmModal = false;
        $this->deleteTargetId = null;
        $this->deleteTargetName = '';
        $this->deleteReason = '';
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
