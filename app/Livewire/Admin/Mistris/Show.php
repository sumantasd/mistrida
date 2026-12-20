<?php

namespace App\Livewire\Admin\Mistris;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\MistriManagementService;
use App\Services\Admin\PartnerChangeRequestService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Show extends Component
{
    public int $mistriId;

    public bool $showEditModal = false;

    public string $name = '';

    public string $email = '';

    public string $bio = '';

    public int $experience_years = 0;

    public string $service_area_summary = '';

    public bool $is_available = false;

    public bool $showStatusConfirmModal = false;

    public string $statusTargetValue = '';

    /** @var array<int, string> */
    public array $skillRejectionReasons = [];

    /** @var array<int, string> */
    public array $changeRequestRejectReasons = [];

    /** @var array<int, string> */
    public array $serviceActionReasons = [];

    public ?string $flashSuccess = null;

    public ?string $flashError = null;

    public function mount(int $mistriId, MistriManagementService $service): void
    {
        $this->mistriId = $mistriId;
        $service->findMistriForActor($this->actor(), $this->mistriId);
    }

    public function openEdit(MistriManagementService $service): void
    {
        $mistri = $service->findMistriForActor($this->actor(), $this->mistriId);
        $this->resetErrorBag();
        $this->name = (string) $mistri->name;
        $this->email = (string) ($mistri->email ?? '');
        $this->bio = (string) ($mistri->mistriProfile?->bio ?? '');
        $this->experience_years = (int) ($mistri->mistriProfile?->experience_years ?? 0);
        $this->service_area_summary = (string) ($mistri->mistriProfile?->service_area_summary ?? '');
        $this->is_available = (bool) ($mistri->mistriProfile?->is_available ?? false);
        $this->showEditModal = true;
    }

    public function saveMistri(MistriManagementService $service): void
    {
        $actor = $this->actor();
        $service->authorizeActor($actor);

        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->mistriId)],
            'bio' => ['nullable', 'string', 'max:2000'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:70'],
            'service_area_summary' => ['nullable', 'string', 'max:255'],
            'is_available' => ['boolean'],
        ]);

        $service->updateMistri($actor, $this->mistriId, $validated);
        $this->flashSuccess = 'Mistri profile updated successfully.';
        $this->showEditModal = false;
    }

    public function confirmStatusChange(string $targetStatus): void
    {
        if (UserStatus::tryFrom($targetStatus) === null) {
            return;
        }

        $this->statusTargetValue = $targetStatus;
        $this->showStatusConfirmModal = true;
    }

    public function executeStatusChange(MistriManagementService $service): void
    {
        $statusEnum = UserStatus::from($this->statusTargetValue);
        $service->changeAccountStatus($this->actor(), $this->mistriId, $statusEnum);

        $this->flashSuccess = "Mistri account is now {$statusEnum->value}.";
        $this->showStatusConfirmModal = false;
    }

    public function verifySkill(int $skillId, MistriManagementService $service): void
    {
        $this->flashError = null;
        $mistri = $service->findMistriForActor($this->actor(), $this->mistriId);
        if (! $mistri->mistriProfile) {
            return;
        }
        $service->verifySkill($this->actor(), $mistri->mistriProfile->id, $skillId);
        $this->flashSuccess = 'Skill claim verified.';
    }

    public function rejectSkill(int $skillId, MistriManagementService $service): void
    {
        $this->flashError = null;
        $mistri = $service->findMistriForActor($this->actor(), $this->mistriId);
        if (! $mistri->mistriProfile) {
            return;
        }
        try {
            $service->rejectSkill($this->actor(), $mistri->mistriProfile->id, $skillId, $this->skillRejectionReasons[$skillId] ?? '');
            unset($this->skillRejectionReasons[$skillId]);
            $this->flashSuccess = 'Skill claim rejected.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function approveChangeRequest(int $requestId, PartnerChangeRequestService $service): void
    {
        $this->flashError = null;
        try {
            $service->approveRequest($this->actor(), $requestId);
            $this->flashSuccess = 'Partner change request approved.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function rejectChangeRequest(int $requestId, PartnerChangeRequestService $service): void
    {
        $this->flashError = null;
        try {
            $service->rejectRequest($this->actor(), $requestId, $this->changeRequestRejectReasons[$requestId] ?? '');
            unset($this->changeRequestRejectReasons[$requestId]);
            $this->flashSuccess = 'Partner change request rejected.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function disableService(int $serviceId, MistriManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->disablePartnerService($this->actor(), $this->mistriId, $serviceId, $this->serviceActionReasons[$serviceId] ?? '');
            unset($this->serviceActionReasons[$serviceId]);
            $this->flashSuccess = 'Partner service disabled. New bookings for this service are blocked.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function enableService(int $serviceId, MistriManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->enablePartnerService($this->actor(), $this->mistriId, $serviceId, $this->serviceActionReasons[$serviceId] ?? null);
            unset($this->serviceActionReasons[$serviceId]);
            $this->flashSuccess = 'Partner service enabled.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function removeService(int $serviceId, MistriManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->removePartnerService($this->actor(), $this->mistriId, $serviceId, $this->serviceActionReasons[$serviceId] ?? '');
            unset($this->serviceActionReasons[$serviceId]);
            $this->flashSuccess = 'Partner service association removed. Global service and historical bookings remain intact.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function closeModals(): void
    {
        $this->showEditModal = false;
        $this->showStatusConfirmModal = false;
    }

    public function render(MistriManagementService $service): View
    {
        $mistri = $service->findMistriForActor($this->actor(), $this->mistriId);

        return view('livewire.admin.mistris.show', [
            'mistri' => $mistri,
            'bookingSummary' => $service->getBookingSummary($mistri),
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
