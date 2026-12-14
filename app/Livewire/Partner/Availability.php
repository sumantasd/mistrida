<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Services\Admin\MistriOperationsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Availability extends Component
{
    use ResolvesPartnerProfile;

    public int $dayOfWeek = 1;
    public string $startTime = '09:00';
    public string $endTime = '18:00';

    public string $leaveStartDate = '';
    public string $leaveEndDate = '';
    public string $leaveReason = '';

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function toggleGeneralAvailability(): void
    {
        $profile = $this->partnerProfile();
        $profile->update(['is_available' => ! $profile->is_available]);
        $this->flashMessage = $profile->is_available
            ? 'You are now marked Available for new booking requests.'
            : 'Availability paused for new booking requests.';
    }

    public function addSlot(MistriOperationsService $opsService): void
    {
        $this->errorMessage = null;
        $profile = $this->partnerProfile();

        $this->validate([
            'dayOfWeek' => ['required', 'integer', 'min:0', 'max:6'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i', 'after:startTime'],
        ]);

        try {
            $opsService->addAvailabilitySlot(
                profile: $profile,
                dayOfWeek: $this->dayOfWeek,
                startTime: $this->startTime,
                endTime: $this->endTime,
                isActive: true,
            );
            $this->flashMessage = 'Availability slot added.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function toggleSlot(int $slotId, MistriOperationsService $opsService): void
    {
        $profile = $this->partnerProfile();
        $opsService->toggleAvailabilitySlot($profile, $slotId);
        $this->flashMessage = 'Availability slot updated.';
    }

    public function deleteSlot(int $slotId, MistriOperationsService $opsService): void
    {
        $profile = $this->partnerProfile();
        $opsService->deleteAvailabilitySlot($profile, $slotId);
        $this->flashMessage = 'Availability slot removed.';
    }

    public function addLeave(MistriOperationsService $opsService): void
    {
        $this->errorMessage = null;
        $profile = $this->partnerProfile();

        $this->validate([
            'leaveStartDate' => ['required', 'date', 'after_or_equal:today'],
            'leaveEndDate' => ['required', 'date', 'after_or_equal:leaveStartDate'],
            'leaveReason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $opsService->addUnavailableDateRange(
                profile: $profile,
                startDate: $this->leaveStartDate,
                endDate: $this->leaveEndDate,
                reason: trim($this->leaveReason) !== '' ? trim($this->leaveReason) : null,
            );
            $this->reset(['leaveStartDate', 'leaveEndDate', 'leaveReason']);
            $this->flashMessage = 'Leave / unavailable dates saved.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function deleteLeave(int $leaveId, MistriOperationsService $opsService): void
    {
        $profile = $this->partnerProfile();
        $opsService->deleteUnavailableDateRange($profile, $leaveId);
        $this->flashMessage = 'Leave range removed.';
    }

    public function render(): View
    {
        $profile = $this->partnerProfile()->load(['availabilities', 'unavailableDates']);

        return view('livewire.partner.availability', [
            'profile' => $profile,
        ])->title('Availability & Leave | Mistri Da');
    }
}
