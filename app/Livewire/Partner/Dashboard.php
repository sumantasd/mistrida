<?php

namespace App\Livewire\Partner;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Finance\FinanceService;
use App\Services\Partner\PartnerOnboardingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Dashboard extends Component
{
    use ResolvesPartnerProfile;

    public string $bookingTab = 'all';

    public ?string $flashMessage = null;

    public ?string $errorMessage = null;

    public function setBookingTab(string $tab): void
    {
        $this->bookingTab = in_array($tab, ['all', 'upcoming', 'in_progress', 'completed', 'cancelled'], true)
            ? $tab
            : 'all';
    }

    public function toggleAvailability(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        $profile = $this->partnerProfile();

        if (! $profile->canAcceptJobs()) {
            $profile->forceFill(['is_available' => false])->save();
            $this->errorMessage = 'Only approved and active partners can enable availability for new bookings.';

            return;
        }

        $profile->forceFill(['is_available' => ! $profile->is_available])->save();
        $this->flashMessage = $profile->is_available
            ? 'You are now Available for new booking requests.'
            : 'Your availability is paused.';
    }

    public function render(FinanceService $financeService, PartnerOnboardingService $onboarding): View
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile()->loadCount(['categories', 'skills', 'serviceAreas', 'availabilities', 'documents', 'servicePrices']);

        $completion = $onboarding->completionSummary($profile);
        $appStatus = $profile->effectiveApplicationStatus();

        $todayIst = CarbonImmutable::today('Asia/Kolkata')->toDateString();
        $upcomingStatuses = [
            BookingStatus::Accepted->value,
            BookingStatus::Confirmed->value,
            BookingStatus::OnTheWay->value,
            BookingStatus::Arrived->value,
        ];
        $inProgressStatuses = [
            BookingStatus::InProgress->value,
            BookingStatus::AwaitingCustomerVerification->value,
        ];
        $closedStatuses = [
            BookingStatus::Rejected->value,
            BookingStatus::Cancelled->value,
            BookingStatus::Expired->value,
        ];

        $bookingsBase = Booking::query()->where('mistri_id', $user->id);

        $todayCount = (clone $bookingsBase)
            ->whereDate('scheduled_date', $todayIst)
            ->whereNotIn('status', $closedStatuses)
            ->count();

        $pendingCount = (clone $bookingsBase)->where('status', BookingStatus::Pending->value)->count();
        $acceptedCount = (clone $bookingsBase)->whereIn('status', $upcomingStatuses)->count();
        $upcomingCount = (clone $bookingsBase)
            ->whereIn('status', $upcomingStatuses)
            ->where(function ($q) use ($todayIst): void {
                $q->whereDate('scheduled_date', '>=', $todayIst)
                    ->orWhereIn('status', [BookingStatus::OnTheWay->value, BookingStatus::Arrived->value]);
            })
            ->count();
        $completedCount = (clone $bookingsBase)->where('status', BookingStatus::Completed->value)->count();
        $rejectedCancelledCount = (clone $bookingsBase)
            ->whereIn('status', $closedStatuses)
            ->count();

        $recentBookings = (clone $bookingsBase)
            ->with(['service:id,name', 'customer:id,name'])
            ->when($this->bookingTab === 'upcoming', fn ($q) => $q->whereIn('status', $upcomingStatuses)
                ->where(function ($sub) use ($todayIst): void {
                    $sub->whereDate('scheduled_date', '>=', $todayIst)
                        ->orWhereIn('status', [BookingStatus::OnTheWay->value, BookingStatus::Arrived->value]);
                }))
            ->when($this->bookingTab === 'in_progress', fn ($q) => $q->whereIn('status', $inProgressStatuses))
            ->when($this->bookingTab === 'completed', fn ($q) => $q->where('status', BookingStatus::Completed->value))
            ->when($this->bookingTab === 'cancelled', fn ($q) => $q->whereIn('status', $closedStatuses))
            ->latest('id')
            ->limit(6)
            ->get();

        $balance = $financeService->getMistriBalanceSummary($user->id);

        $recentReviews = Review::query()
            ->where('mistri_id', $user->id)
            ->where('status', 'approved')
            ->with(['customer:id,name', 'service:id,name'])
            ->latest('id')
            ->limit(3)
            ->get();

        $notifications = $user->notifications()->latest()->limit(5)->get();

        $requiredActions = [];
        if ($appStatus === PartnerApplicationStatus::Rejected || $profile->verification_status === MistriVerificationStatus::Rejected) {
            $requiredActions[] = ['label' => 'Update & resubmit your application', 'route' => 'partner.onboarding'];
        } elseif ($profile->documents_count === 0) {
            $requiredActions[] = ['label' => 'Upload KYC documents for verification', 'route' => 'partner.kyc'];
        }
        if ($profile->categories_count === 0) {
            $requiredActions[] = ['label' => 'Select your service categories & skills', 'route' => 'partner.services'];
        }
        if ($profile->service_areas_count === 0) {
            $requiredActions[] = ['label' => 'Add your service areas', 'route' => 'partner.areas'];
        }
        if ($profile->service_prices_count === 0) {
            $requiredActions[] = ['label' => 'Set Mistri-specific service prices', 'route' => 'partner.pricing'];
        }
        if ($profile->availabilities_count === 0) {
            $requiredActions[] = ['label' => 'Set your weekly availability', 'route' => 'partner.availability'];
        }

        $nowIst = CarbonImmutable::now('Asia/Kolkata');

        $activeProSub = $user->partnerSubscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where(function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->latest('ends_at')
            ->latest('id')
            ->first();

        $expiredProSub = $activeProSub ? null : $user->partnerSubscriptions()
            ->with('plan')
            ->where(function ($q): void {
                $q->where('status', 'expired')
                    ->orWhere(function ($sub): void {
                        $sub->where('status', 'active')->whereNotNull('ends_at')->where('ends_at', '<=', now());
                    });
            })
            ->latest('ends_at')
            ->latest('id')
            ->first();

        if ($activeProSub && $activeProSub->isCurrentlyActive()) {
            $endsIst = $activeProSub->ends_at?->timezone('Asia/Kolkata');
            $durationDays = max(1, (int) $activeProSub->duration_days_snapshot);
            $remainingDays = $endsIst
                ? max(0, (int) $nowIst->startOfDay()->diffInDays($endsIst->copy()->startOfDay(), false))
                : $durationDays;
            $progressPercent = (int) min(100, max(5, round(($remainingDays / $durationDays) * 100)));

            $proSubscription = [
                'state' => 'active',
                'plan_name' => $activeProSub->plan?->name ?? 'Mistri Da Pro',
                'status_label' => 'ACTIVE MEMBER',
                'starts_at' => $activeProSub->starts_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'expires_at' => $endsIst?->format('d M Y'),
                'duration_days' => $durationDays,
                'remaining_days' => $remainingDays,
                'progress_percent' => $progressPercent,
                'featured_badge' => (bool) $activeProSub->featured_badge_snapshot,
                'premium_badge' => (bool) $activeProSub->premium_badge_snapshot,
                'visibility_boost' => (bool) $activeProSub->profile_visibility_boost_snapshot,
                'search_priority' => (bool) $activeProSub->search_priority_snapshot,
            ];
        } elseif ($expiredProSub) {
            $proSubscription = [
                'state' => 'expired',
                'plan_name' => $expiredProSub->plan?->name ?? 'Previous Pro Plan',
                'status_label' => 'Expired',
                'starts_at' => $expiredProSub->starts_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'expires_at' => $expiredProSub->ends_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'duration_days' => (int) $expiredProSub->duration_days_snapshot,
                'remaining_days' => 0,
                'progress_percent' => 0,
                'featured_badge' => false,
                'premium_badge' => false,
                'visibility_boost' => false,
                'search_priority' => false,
            ];
        } else {
            $proSubscription = [
                'state' => 'free',
                'plan_name' => 'Standard Partner (Free)',
                'status_label' => 'Free Plan',
                'starts_at' => null,
                'expires_at' => null,
                'duration_days' => null,
                'remaining_days' => null,
                'progress_percent' => 0,
                'featured_badge' => false,
                'premium_badge' => false,
                'visibility_boost' => false,
                'search_priority' => false,
            ];
        }

        return view('livewire.partner.dashboard', [
            'user' => $user,
            'profile' => $profile,
            'appStatus' => $appStatus,
            'completion' => $completion,
            'profileCompletion' => $completion['percentage'],
            'proSubscription' => $proSubscription,
            'todayCount' => $todayCount,
            'pendingCount' => $pendingCount,
            'acceptedCount' => $acceptedCount,
            'upcomingCount' => $upcomingCount,
            'completedCount' => $completedCount,
            'rejectedCancelledCount' => $rejectedCancelledCount,
            'recentBookings' => $recentBookings,
            'balance' => $balance,
            'recentReviews' => $recentReviews,
            'notifications' => $notifications,
            'requiredActions' => $requiredActions,
        ])->title('Partner Dashboard | Mistri Da');
    }
}
