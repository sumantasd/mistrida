<?php

namespace App\Livewire\Mistri;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\MistriProfile;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Dashboard extends Component
{
    use WithPagination;

    public string $tab = 'requests';

    public ?int $rejectingBookingId = null;

    public string $rejectionReason = '';

    public ?string $flashMessage = null;

    public ?string $errorMessage = null;

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->resetPage();
    }

    public function toggleAvailability(): void
    {
        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();
        $profile = MistriProfile::query()->where('user_id', $mistri->id)->firstOrFail();
        $profile->update(['is_available' => ! $profile->is_available]);
        $this->flashMessage = $profile->is_available ? 'You are now available for new booking requests.' : 'Availability paused for new booking requests.';
    }

    public function acceptBooking(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();

        try {
            $bookingService->acceptBooking($mistri, $bookingId);
            $this->flashMessage = 'Booking accepted.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openReject(int $bookingId): void
    {
        $this->rejectingBookingId = $bookingId;
        $this->rejectionReason = '';
    }

    public function rejectBooking(BookingService $bookingService): void
    {
        $this->validate([
            'rejectingBookingId' => ['required', 'integer'],
            'rejectionReason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();
        $bookingService->rejectBooking($mistri, (int) $this->rejectingBookingId, $this->rejectionReason);

        $this->rejectingBookingId = null;
        $this->rejectionReason = '';
        $this->flashMessage = 'Booking rejected.';
    }

    public function startBooking(int $bookingId, BookingService $bookingService): void
    {
        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();
        $bookingService->startBooking($mistri, $bookingId);
        $this->flashMessage = 'Booking marked as In Progress.';
    }

    public function completeBooking(int $bookingId, BookingService $bookingService): void
    {
        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();
        $bookingService->completeBooking($mistri, $bookingId);
        $this->flashMessage = 'Booking completed.';
    }

    public function collectPayOnService(int $bookingId, FinanceService $financeService): void
    {
        $this->errorMessage = null;
        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();

        $booking = Booking::query()->with('payments')->findOrFail($bookingId);
        abort_unless((int) $booking->mistri_id === (int) $mistri->id, 403);

        if ($booking->status !== BookingStatus::Completed) {
            $this->errorMessage = 'Payment can only be marked collected after the booking is completed.';

            return;
        }

        $payment = $booking->payments
            ->where('payment_method', PaymentMethod::CashOnService)
            ->where('status', PaymentStatus::Pending)
            ->sortByDesc('id')
            ->first();

        if ($payment === null) {
            $this->errorMessage = 'No pending Pay on Service record found for this booking.';

            return;
        }

        try {
            $financeService->confirmCashOnService($payment, $mistri, null, 'Pay on Service collected by Mistri upon completion');
            $this->flashMessage = 'Pay on Service payment recorded as Paid.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(): View
    {
        /** @var User $mistri */
        $mistri = Auth::guard('web')->user();
        $profile = MistriProfile::query()->where('user_id', $mistri->id)->with('availabilities')->first();

        $statuses = match ($this->tab) {
            'upcoming' => [BookingStatus::Accepted->value, BookingStatus::Confirmed->value],
            'in_progress' => [BookingStatus::InProgress->value],
            'history' => [BookingStatus::Completed->value, BookingStatus::Rejected->value, BookingStatus::Cancelled->value, BookingStatus::Expired->value],
            default => [BookingStatus::Pending->value],
        };

        $bookings = Booking::query()
            ->where('mistri_id', $mistri->id)
            ->whereIn('status', $statuses)
            ->with(['customer:id,name', 'service:id,name', 'payments'])
            ->latest('id')
            ->paginate(10);

        return view('livewire.mistri.dashboard', [
            'profile' => $profile,
            'bookings' => $bookings,
        ]);
    }
}
