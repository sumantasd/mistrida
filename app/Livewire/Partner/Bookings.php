<?php

namespace App\Livewire\Partner;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Bookings extends Component
{
    use ResolvesPartnerProfile;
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

    public function acceptBooking(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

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
        $this->errorMessage = null;
        $this->validate([
            'rejectingBookingId' => ['required', 'integer'],
            'rejectionReason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $mistri = $this->partnerUser();

        try {
            $bookingService->rejectBooking($mistri, (int) $this->rejectingBookingId, $this->rejectionReason);
            $this->rejectingBookingId = null;
            $this->rejectionReason = '';
            $this->flashMessage = 'Booking rejected and customer notified.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function startBooking(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        try {
            $bookingService->startBooking($mistri, $bookingId);
            $this->flashMessage = 'Booking marked as In Progress.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function completeBooking(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        try {
            $bookingService->completeBooking($mistri, $bookingId);
            $this->flashMessage = 'Booking marked as Completed.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function collectPayOnService(int $bookingId, FinanceService $financeService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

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
            $this->errorMessage = 'No pending Pay on Service payment found for this booking.';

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
        $mistri = $this->partnerUser();

        $query = Booking::query()
            ->where('mistri_id', $mistri->id)
            ->with(['customer:id,name', 'service:id,name', 'serviceArea.city:id,name', 'payments']);

        match ($this->tab) {
            'requests' => $query->where('status', BookingStatus::Pending->value),
            'accepted' => $query->whereIn('status', [BookingStatus::Accepted->value, BookingStatus::Confirmed->value]),
            'in_progress' => $query->where('status', BookingStatus::InProgress->value),
            'completed' => $query->where('status', BookingStatus::Completed->value),
            default => $query->whereIn('status', [
                BookingStatus::Rejected->value,
                BookingStatus::Cancelled->value,
                BookingStatus::Expired->value,
            ]),
        };

        return view('livewire.partner.bookings', [
            'bookings' => $query->latest('id')->paginate(10),
        ])->title('Partner Bookings | Mistri Da');
    }
}
