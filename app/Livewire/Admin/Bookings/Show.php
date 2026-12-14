<?php

namespace App\Livewire\Admin\Bookings;

use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Show extends Component
{
    public int $bookingId;

    public bool $showCancelModal = false;

    public string $cancellationReason = '';

    public bool $showReassignModal = false;

    public string $newMistriId = '';

    public bool $customerConsentRecorded = false;

    public string $consentMethod = '';

    public string $consentNotes = '';

    public ?string $flashSuccess = null;

    public function mount(int $bookingId, BookingService $service): void
    {
        if (! $service->isActiveAdminWithPermission($this->actor(), 'bookings.view')) {
            abort(403, 'Unauthorized.');
        }

        $this->bookingId = $bookingId;
        Booking::query()->findOrFail($this->bookingId);
    }

    public function confirmBooking(BookingService $service): void
    {
        $service->confirmBooking($this->actor(), $this->bookingId);
        $this->flashSuccess = 'Booking confirmed.';
    }

    public function startBooking(BookingService $service): void
    {
        $service->startBooking($this->actor(), $this->bookingId);
        $this->flashSuccess = 'Booking started.';
    }

    public function completeBooking(BookingService $service): void
    {
        $service->completeBooking($this->actor(), $this->bookingId);
        $this->flashSuccess = 'Booking completed.';
    }

    public function openCancelModal(): void
    {
        $this->resetErrorBag();
        $this->showCancelModal = true;
    }

    public function cancelBooking(BookingService $service): void
    {
        $this->validate([
            'cancellationReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $service->cancelBooking($this->actor(), $this->bookingId, $this->cancellationReason);
        $this->cancellationReason = '';
        $this->showCancelModal = false;
        $this->flashSuccess = 'Booking cancelled.';
    }

    public function openReassignModal(): void
    {
        $this->resetErrorBag();
        $this->showReassignModal = true;
    }

    public function reassignBooking(BookingService $service): void
    {
        $this->validate([
            'newMistriId' => ['required', 'integer', 'exists:users,id'],
            'customerConsentRecorded' => ['accepted'],
            'consentMethod' => ['required', 'string', 'max:60'],
            'consentNotes' => ['nullable', 'string', 'max:500'],
        ]);

        $service->reassignBookingWithConsent(
            admin: $this->actor(),
            bookingId: $this->bookingId,
            newMistriUserId: (int) $this->newMistriId,
            customerConsentRecorded: $this->customerConsentRecorded,
            consentMethod: $this->consentMethod,
            consentNotes: $this->consentNotes,
        );

        $this->reset(['newMistriId', 'customerConsentRecorded', 'consentMethod', 'consentNotes', 'showReassignModal']);
        $this->flashSuccess = 'Booking reassigned with recorded customer consent.';
    }

    public function closeModals(): void
    {
        $this->showCancelModal = false;
        $this->showReassignModal = false;
    }

    public function render(BookingService $service): View
    {
        $booking = Booking::query()
            ->with([
                'customer:id,name,phone,email',
                'mistri:id,name,phone',
                'mistri.mistriProfile:id,user_id,provider_code',
                'service:id,name',
                'serviceArea.city:id,name',
                'addons',
                'attachments',
                'statusHistories.actor:id,name',
                'reassignments.fromMistri:id,name',
                'reassignments.toMistri:id,name',
                'reassignments.actor:id,name',
            ])
            ->findOrFail($this->bookingId);

        $eligibleMistris = $service->listEligibleMistris(
            serviceId: $booking->service_id,
            serviceAreaId: $booking->service_area_id,
            scheduledDate: $booking->scheduled_date?->toDateString(),
            scheduledTime: $booking->scheduled_time,
        )->where('id', '!=', $booking->mistri_id);

        return view('livewire.admin.bookings.show', [
            'booking' => $booking,
            'eligibleMistris' => $eligibleMistris,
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
