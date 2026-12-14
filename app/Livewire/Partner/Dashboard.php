<?php

namespace App\Livewire\Partner;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Dashboard extends Component
{
    use ResolvesPartnerProfile;

    public function render(FinanceService $financeService): View
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile()->loadCount(['categories', 'skills', 'serviceAreas', 'availabilities', 'documents', 'servicePrices']);

        $completionChecks = [
            filled($user->name) && filled($profile->bio),
            $profile->categories_count > 0,
            $profile->service_areas_count > 0,
            $profile->availabilities_count > 0,
            $profile->documents_count > 0,
            $profile->service_prices_count > 0,
        ];
        $profileCompletion = (int) round((count(array_filter($completionChecks)) / count($completionChecks)) * 100);

        $bookingsBase = Booking::query()->where('mistri_id', $user->id);

        $pendingCount = (clone $bookingsBase)->where('status', BookingStatus::Pending->value)->count();
        $acceptedCount = (clone $bookingsBase)->where('status', BookingStatus::Accepted->value)->count();
        $upcomingCount = (clone $bookingsBase)
            ->whereIn('status', [BookingStatus::Accepted->value, BookingStatus::InProgress->value])
            ->whereDate('scheduled_date', '>=', today())
            ->count();
        $completedCount = (clone $bookingsBase)->where('status', BookingStatus::Completed->value)->count();
        $rejectedCancelledCount = (clone $bookingsBase)
            ->whereIn('status', [BookingStatus::Rejected->value, BookingStatus::Cancelled->value, BookingStatus::Expired->value])
            ->count();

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
        if ($profile->verification_status === MistriVerificationStatus::Rejected) {
            $requiredActions[] = ['label' => 'Re-upload corrected KYC documents', 'route' => 'partner.kyc'];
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

        return view('livewire.partner.dashboard', [
            'user' => $user,
            'profile' => $profile,
            'profileCompletion' => $profileCompletion,
            'pendingCount' => $pendingCount,
            'acceptedCount' => $acceptedCount,
            'upcomingCount' => $upcomingCount,
            'completedCount' => $completedCount,
            'rejectedCancelledCount' => $rejectedCancelledCount,
            'balance' => $balance,
            'recentReviews' => $recentReviews,
            'notifications' => $notifications,
            'requiredActions' => $requiredActions,
        ])->title('Partner Dashboard | Mistri Da');
    }
}
