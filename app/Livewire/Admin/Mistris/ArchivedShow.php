<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\User;
use App\Services\Admin\MistriManagementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class ArchivedShow extends Component
{
    public int $userId;

    public bool $showRestoreModal = false;

    public string $restoreReason = '';

    public ?string $flashError = null;

    public function mount(int $userId, MistriManagementService $service): void
    {
        $this->userId = $userId;
        $service->findArchivedMistriForActor($this->actor(), $this->userId);
    }

    public function openRestoreModal(): void
    {
        $this->flashError = null;
        $this->restoreReason = '';
        $this->showRestoreModal = true;
    }

    public function executeRestore(MistriManagementService $service): mixed
    {
        try {
            $restored = $service->restoreArchivedMistri($this->actor(), $this->userId, $this->restoreReason);
            session()->flash('success', "Mistri [{$restored->name}] restored and requires Admin verification before accepting bookings.");

            return redirect()->route('admin.mistris.show', $restored->id);
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            $this->showRestoreModal = false;

            return null;
        }
    }

    public function closeModals(): void
    {
        $this->showRestoreModal = false;
        $this->restoreReason = '';
    }

    public function render(MistriManagementService $service): View
    {
        $details = $service->findArchivedMistriForActor($this->actor(), $this->userId);

        return view('livewire.admin.mistris.archived-show', $details);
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
