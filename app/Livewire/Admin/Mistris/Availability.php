<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\MistriAvailability;
use App\Models\MistriProfile;
use App\Models\User;
use App\Services\Admin\MistriOperationsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Availability extends Component
{
    public string $selectedProfileId = '';

    public int $dayOfWeek = 1;

    public string $startTime = '09:00';

    public string $endTime = '18:00';

    public string $leaveStartDate = '';

    public string $leaveEndDate = '';

    public string $leaveReason = '';

    public ?string $flashSuccess = null;

    public function mount(MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
        $first = MistriProfile::query()->orderBy('provider_code')->value('id');
        if ($first !== null) {
            $this->selectedProfileId = (string) $first;
        }
    }

    public function addSlot(MistriOperationsService $service): void
    {
        $this->validate([
            'selectedProfileId' => ['required', 'integer', 'exists:mistri_profiles,id'],
            'dayOfWeek' => ['required', 'integer', 'min:0', 'max:6'],
            'startTime' => ['required', 'string'],
            'endTime' => ['required', 'string'],
        ]);

        $profile = MistriProfile::query()->findOrFail((int) $this->selectedProfileId);
        $service->addAvailabilitySlot($profile, $this->dayOfWeek, $this->startTime, $this->endTime, true, $this->actor());
        $this->flashSuccess = 'Availability slot added (Asia/Kolkata).';
    }

    public function toggleSlot(int $slotId, MistriOperationsService $service): void
    {
        $profile = MistriProfile::query()->findOrFail((int) $this->selectedProfileId);
        $service->toggleAvailabilitySlot($profile, $slotId, $this->actor());
    }

    public function deleteSlot(int $slotId, MistriOperationsService $service): void
    {
        $profile = MistriProfile::query()->findOrFail((int) $this->selectedProfileId);
        $service->deleteAvailabilitySlot($profile, $slotId, $this->actor());
        $this->flashSuccess = 'Availability slot removed.';
    }

    public function addLeave(MistriOperationsService $service): void
    {
        $this->validate([
            'selectedProfileId' => ['required', 'integer', 'exists:mistri_profiles,id'],
            'leaveStartDate' => ['required', 'date'],
            'leaveEndDate' => ['required', 'date'],
            'leaveReason' => ['nullable', 'string', 'max:255'],
        ]);

        $profile = MistriProfile::query()->findOrFail((int) $this->selectedProfileId);
        $service->addUnavailableDateRange($profile, $this->leaveStartDate, $this->leaveEndDate, $this->leaveReason, $this->actor());
        $this->leaveStartDate = '';
        $this->leaveEndDate = '';
        $this->leaveReason = '';
        $this->flashSuccess = 'Unavailable date range added.';
    }

    public function deleteLeave(int $leaveId, MistriOperationsService $service): void
    {
        $profile = MistriProfile::query()->findOrFail((int) $this->selectedProfileId);
        $service->deleteUnavailableDateRange($profile, $leaveId, $this->actor());
        $this->flashSuccess = 'Unavailable date range removed.';
    }

    public function render(MistriOperationsService $service): View
    {
        $service->authorizeAdmin($this->actor());
        $selectedProfile = $this->selectedProfileId !== ''
            ? MistriProfile::query()->with(['user:id,name,status', 'availabilities', 'unavailableDates'])->find((int) $this->selectedProfileId)
            : null;

        return view('livewire.admin.mistris.availability', [
            'profiles' => MistriProfile::query()->with('user:id,name')->orderBy('provider_code')->get(['id', 'user_id', 'provider_code']),
            'selectedProfile' => $selectedProfile,
            'days' => MistriAvailability::DAYS,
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
