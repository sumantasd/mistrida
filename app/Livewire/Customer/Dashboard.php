<?php

namespace App\Livewire\Customer;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Dashboard extends Component
{
    use WithPagination;

    public string $statusFilter = '';

    public string $tab = 'all';

    public ?int $cancellingBookingId = null;

    public string $cancellationReason = '';

    public ?string $flashMessage = null;

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['all', 'active', 'completed', 'cancelled'], true) ? $tab : 'all';
        $this->statusFilter = '';
        $this->resetPage();
    }

    public function openCancel(int $bookingId): void
    {
        $this->cancellingBookingId = $bookingId;
        $this->cancellationReason = '';
    }

    public function cancelBooking(BookingService $bookingService): void
    {
        $this->validate([
            'cancellingBookingId' => ['required', 'integer'],
            'cancellationReason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $customer */
        $customer = Auth::guard('web')->user();
        $bookingService->cancelBooking($customer, (int) $this->cancellingBookingId, $this->cancellationReason);

        $this->cancellingBookingId = null;
        $this->cancellationReason = '';
        $this->flashMessage = 'Booking cancelled successfully.';
    }

    public function confirmBooking(int $bookingId, BookingService $bookingService): void
    {
        /** @var User $customer */
        $customer = Auth::guard('web')->user();
        $bookingService->confirmBooking($customer, $bookingId);
        $this->flashMessage = 'Booking confirmed.';
    }

    public function render(): View
    {
        /** @var User $customer */
        $customer = Auth::guard('web')->user();

        $summaryRow = Booking::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'accepted', 'confirmed', 'in_progress') THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw("SUM(CASE WHEN status IN ('cancelled', 'rejected') THEN 1 ELSE 0 END) as cancelled_count")
            ->first();

        $summary = [
            'total' => (int) ($summaryRow->total_count ?? 0),
            'active' => (int) ($summaryRow->active_count ?? 0),
            'completed' => (int) ($summaryRow->completed_count ?? 0),
            'cancelled' => (int) ($summaryRow->cancelled_count ?? 0),
        ];

        $bookings = Booking::query()
            ->where('customer_id', $customer->id)
            ->with([
                'mistri:id,name',
                'mistri.mistriProfile:id,user_id,provider_code,gender,avg_rating,verification_status',
                'service:id,name,slug',
                'payments',
                'review' => fn ($q) => $q->where('customer_id', $customer->id),
            ])
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->statusFilter === '' && $this->tab === 'active', fn ($q) => $q->whereIn('status', [
                BookingStatus::Pending->value,
                BookingStatus::Accepted->value,
                BookingStatus::Confirmed->value,
                BookingStatus::InProgress->value,
            ]))
            ->when($this->statusFilter === '' && $this->tab === 'completed', fn ($q) => $q->where('status', BookingStatus::Completed->value))
            ->when($this->statusFilter === '' && $this->tab === 'cancelled', fn ($q) => $q->whereIn('status', [
                BookingStatus::Cancelled->value,
                BookingStatus::Rejected->value,
            ]))
            ->latest('id')
            ->paginate(10);

        $nowIst = \Carbon\CarbonImmutable::now('Asia/Kolkata');

        $activeSub = $customer->customerSubscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where('billing_interval_snapshot', '!=', 'free')
            ->where(function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->latest('ends_at')
            ->latest('id')
            ->first();

        $expiredSub = $activeSub ? null : $customer->customerSubscriptions()
            ->with('plan')
            ->where('billing_interval_snapshot', '!=', 'free')
            ->where(function ($q): void {
                $q->where('status', 'expired')
                    ->orWhere(function ($sub): void {
                        $sub->where('status', 'active')->whereNotNull('ends_at')->where('ends_at', '<=', now());
                    });
            })
            ->latest('ends_at')
            ->latest('id')
            ->first();

        if ($activeSub && $activeSub->isPremium()) {
            $endsIst = $activeSub->ends_at?->timezone('Asia/Kolkata');
            $remainingDays = $endsIst
                ? max(0, (int) $nowIst->startOfDay()->diffInDays($endsIst->copy()->startOfDay(), false))
                : null;
            $planBenefits = is_array($activeSub->plan?->benefits) && $activeSub->plan->benefits !== []
                ? array_slice($activeSub->plan->benefits, 0, 3)
                : array_values(array_filter([
                    $activeSub->booking_priority_snapshot ? 'Priority Booking Dispatch' : null,
                    $activeSub->exclusive_offers_snapshot ? 'Exclusive Member Offers' : null,
                    $activeSub->special_support_snapshot ? 'Dedicated Priority Support' : null,
                ]));

            $membership = [
                'state' => 'active',
                'is_premium' => true,
                'plan_name' => $activeSub->plan?->name ?? 'Premium Membership',
                'status_label' => 'Active',
                'starts_at' => $activeSub->starts_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'expires_at' => $endsIst?->format('d M Y'),
                'duration_days' => (int) $activeSub->duration_days_snapshot,
                'remaining_days' => $remainingDays,
                'benefits' => $planBenefits,
            ];
        } elseif ($expiredSub) {
            $membership = [
                'state' => 'expired',
                'is_premium' => false,
                'plan_name' => $expiredSub->plan?->name ?? 'Previous Paid Plan',
                'status_label' => 'Expired',
                'starts_at' => $expiredSub->starts_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'expires_at' => $expiredSub->ends_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'duration_days' => (int) $expiredSub->duration_days_snapshot,
                'remaining_days' => 0,
                'benefits' => [],
            ];
        } else {
            $membership = [
                'state' => 'free',
                'is_premium' => false,
                'plan_name' => 'Standard Customer (Free)',
                'status_label' => 'Free Plan',
                'starts_at' => null,
                'expires_at' => null,
                'duration_days' => null,
                'remaining_days' => null,
                'benefits' => [],
            ];
        }

        return view('livewire.customer.dashboard', [
            'customerName' => $customer->name,
            'summary' => $summary,
            'bookings' => $bookings,
            'statuses' => BookingStatus::cases(),
            'membership' => $membership,
        ]);
    }
}
