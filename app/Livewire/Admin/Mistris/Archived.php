<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\User;
use App\Services\Admin\MistriManagementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Archived extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showRestoreModal = false;

    public ?int $restoreTargetId = null;

    public string $restoreTargetName = '';

    public string $restoreReason = '';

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

    public function confirmRestore(int $userId, string $name): void
    {
        $this->flashError = null;
        $this->restoreTargetId = $userId;
        $this->restoreTargetName = $name;
        $this->restoreReason = '';
        $this->showRestoreModal = true;
    }

    public function executeRestore(MistriManagementService $service): void
    {
        if ($this->restoreTargetId === null) {
            return;
        }

        try {
            $restored = $service->restoreArchivedMistri($this->actor(), $this->restoreTargetId, $this->restoreReason);
            $this->flashSuccess = "Mistri [{$restored->name}] restored. Account is initially unavailable and requires Admin re-verification before accepting bookings.";
            $this->closeModals();
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            $this->closeModals();
        }
    }

    public function closeModals(): void
    {
        $this->showRestoreModal = false;
        $this->restoreTargetId = null;
        $this->restoreTargetName = '';
        $this->restoreReason = '';
    }

    public function render(MistriManagementService $service): View
    {
        return view('livewire.admin.mistris.archived', [
            'archivedMistris' => $service->paginateArchivedMistris(
                actor: $this->actor(),
                search: $this->search,
                perPage: 10,
            ),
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
