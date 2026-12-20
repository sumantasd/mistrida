<?php

namespace App\Livewire\Partner;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Services\Finance\FinanceService;
use Carbon\CarbonImmutable;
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
    public string $search = '';
    public ?int $selectedBookingId = null;
    public ?int $rejectingBookingId = null;
    public string $rejectionReason = '';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    /** @var array<int, string> */
    public array $startOtpInputs = [];

    /** @var array<int, string> */
    public array $completeOtpInputs = [];

    public function mount(): void
    {
        $bookingId = request()->integer('booking');
        if ($bookingId > 0) {
            $mistri = $this->partnerUser();
            $booking = Booking::query()->where('mistri_id', $mistri->id)->find($bookingId);
            if ($booking) {
                $this->selectedBookingId = $booking->id;
                $this->tab = 'all';
            }
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $allowed = ['all', 'requests', 'accepted', 'upcoming', 'in_progress', 'completed', 'cancelled', 'rejected', 'closed'];
        $this->tab = in_array($tab, $allowed, true) ? $tab : 'requests';
        $this->resetPage();
    }

    public function viewDetails(int $bookingId): void
    {
        $mistri = $this->partnerUser();
        $booking = Booking::query()->where('mistri_id', $mistri->id)->findOrFail($bookingId);
        $this->selectedBookingId = $booking->id;
    }

    public function closeDetails(): void
    {
        $this->selectedBookingId = null;
    }

    public function acceptBooking(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();
        $profile = $this->partnerProfile();

        if (! $profile->canAcceptJobs()) {
            $this->errorMessage = 'Only approved and active partners can accept bookings.';

            return;
        }

        try {
            $bookingService->acceptBooking($mistri, $bookingId);
            $this->flashMessage = 'Booking accepted and confirmed.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openReject(int $bookingId): void
    {
        $mistri = $this->partnerUser();
        Booking::query()->where('mistri_id', $mistri->id)->findOrFail($bookingId);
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

    public function startJourney(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        try {
            $bookingService->startJourney($mistri, $bookingId);
            $this->flashMessage = 'Journey started. Customer has been notified that you are on the way.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function markArrived(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        try {
            $bookingService->markArrived($mistri, $bookingId);
            $this->flashMessage = 'Arrival confirmed. You can now start the job.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function startJob(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        try {
            $bookingService->startJob($mistri, $bookingId);
            $this->flashMessage = 'Job started. Customer has been notified.';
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

    public function verifyStartJobOtp(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();
        $otp = (string) ($this->startOtpInputs[$bookingId] ?? '');

        try {
            $bookingService->startJobWithOtp($mistri, $bookingId, $otp);
            unset($this->startOtpInputs[$bookingId]);
            $this->flashMessage = 'Start Job OTP verified. Work has started.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function requestCompletionVerification(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        try {
            $bookingService->requestCompletionVerification($mistri, $bookingId);
            $this->flashMessage = 'Completion verification requested. Ask the customer for their 6-digit Completion Verification Code.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function verifyCompleteJobOtp(int $bookingId, BookingService $bookingService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();
        $otp = (string) ($this->completeOtpInputs[$bookingId] ?? '');

        try {
            $bookingService->completeJobWithOtp($mistri, $bookingId, $otp);
            unset($this->completeOtpInputs[$bookingId]);
            $this->flashMessage = 'Completion OTP verified. Booking marked as Completed.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function collectPayOnService(int $bookingId, FinanceService $financeService): void
    {
        $this->errorMessage = null;
        $mistri = $this->partnerUser();

        $booking = Booking::query()->with(['payments', 'service'])->findOrFail($bookingId);
        abort_unless((int) $booking->mistri_id === (int) $mistri->id, 403);

        $eligibility = $financeService->cashCollectionEligibility($booking);
        if (! $eligibility['eligible'] || $eligibility['payment'] === null) {
            $this->errorMessage = $eligibility['reason'] ?? 'Cash collection is not permitted for this booking.';

            return;
        }

        try {
            $financeService->confirmCashOnService($eligibility['payment'], $mistri, null, 'Pay on Service collected by Mistri upon completion');
            $this->flashMessage = 'Pay on Service payment recorded as Paid.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(): View
    {
        $mistri = $this->partnerUser();
        $profile = $this->partnerProfile();

        $baseQuery = Booking::query()->where('mistri_id', $mistri->id);

        $todayIst = CarbonImmutable::today('Asia/Kolkata')->toDateString();
        $upcomingStatuses = [
            BookingStatus::Accepted->value,
            BookingStatus::Confirmed->value,
            BookingStatus::OnTheWay->value,
            BookingStatus::Arrived->value,
        ];

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'requests' => (clone $baseQuery)->where('status', BookingStatus::Pending->value)->count(),
            'accepted' => (clone $baseQuery)->whereIn('status', $upcomingStatuses)->count(),
            'upcoming' => (clone $baseQuery)
                ->whereIn('status', $upcomingStatuses)
                ->where(function ($q) use ($todayIst): void {
                    $q->whereDate('scheduled_date', '>=', $todayIst)
                        ->orWhereIn('status', [BookingStatus::OnTheWay->value, BookingStatus::Arrived->value]);
                })
                ->count(),
            'in_progress' => (clone $baseQuery)->whereIn('status', [
                BookingStatus::InProgress->value,
                BookingStatus::AwaitingCustomerVerification->value,
            ])->count(),
            'completed' => (clone $baseQuery)->where('status', BookingStatus::Completed->value)->count(),
            'cancelled' => (clone $baseQuery)->whereIn('status', [BookingStatus::Cancelled->value, BookingStatus::Expired->value])->count(),
            'rejected' => (clone $baseQuery)->where('status', BookingStatus::Rejected->value)->count(),
        ];

        $query = (clone $baseQuery)
            ->with(['customer:id,name,phone', 'service:id,name,category_id', 'serviceArea.city:id,name', 'payments', 'addons']);

        match ($this->tab) {
            'all' => null,
            'requests' => $query->where('status', BookingStatus::Pending->value),
            'accepted' => $query->whereIn('status', $upcomingStatuses),
            'upcoming' => $query->whereIn('status', $upcomingStatuses)
                ->where(function ($q) use ($todayIst): void {
                    $q->whereDate('scheduled_date', '>=', $todayIst)
                        ->orWhereIn('status', [BookingStatus::OnTheWay->value, BookingStatus::Arrived->value]);
                }),
            'in_progress' => $query->whereIn('status', [
                BookingStatus::InProgress->value,
                BookingStatus::AwaitingCustomerVerification->value,
            ]),
            'completed' => $query->where('status', BookingStatus::Completed->value),
            'cancelled' => $query->whereIn('status', [BookingStatus::Cancelled->value, BookingStatus::Expired->value]),
            'rejected' => $query->where('status', BookingStatus::Rejected->value),
            default => $query->whereIn('status', [
                BookingStatus::Rejected->value,
                BookingStatus::Cancelled->value,
                BookingStatus::Expired->value,
            ]),
        };

        $trimmedSearch = trim($this->search);
        if ($trimmedSearch !== '') {
            $query->where(function ($q) use ($trimmedSearch): void {
                $like = '%'.$trimmedSearch.'%';
                $q->where('booking_number', 'like', $like)
                    ->orWhere('service_name_snapshot', 'like', $like)
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $like))
                    ->orWhereHas('serviceArea', fn ($aq) => $aq->where('name', 'like', $like));
            });
        }

        $selectedBooking = null;
        if ($this->selectedBookingId !== null) {
            $selectedBooking = Booking::query()
                ->where('mistri_id', $mistri->id)
                ->with(['customer:id,name,phone', 'service:id,name,category_id', 'serviceArea.city:id,name', 'payments', 'addons', 'statusHistories.actor:id,name'])
                ->find($this->selectedBookingId);
        }

        return view('livewire.partner.bookings', [
            'bookings' => $query->latest('id')->paginate(10),
            'counts' => $counts,
            'profile' => $profile,
            'selectedBooking' => $selectedBooking,
        ])->title('Partner Bookings | Mistri Da');
    }
}
