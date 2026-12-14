<?php

namespace App\Livewire\Admin\Reviews;

use App\Models\Review;
use App\Models\ReviewModerationLog;
use App\Models\Service;
use App\Services\Admin\ReviewManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'all';

    public string $search = '';
    public string $statusFilter = '';
    public string $ratingFilter = '';
    public string $serviceFilter = '';
    public string $fromDate = '';
    public string $toDate = '';

    public ?Review $selectedReview = null;
    public string $moderationReason = '';

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('reviews.view') || auth()->user()?->can('reviews.manage'), 403);

        if (! in_array($this->activeTab, ['all', 'pending', 'flagged', 'analytics', 'history'], true)) {
            $this->activeTab = 'all';
        }
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['all', 'pending', 'flagged', 'analytics', 'history'], true) ? $tab : 'all';
        $this->selectedReview = null;
        $this->resetMessages();
        $this->resetPage();
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'ratingFilter', 'serviceFilter', 'fromDate', 'toDate'], true)) {
            $this->resetPage();
        }
    }

    public function inspectReview(int $reviewId): void
    {
        $this->resetMessages();
        $this->moderationReason = '';
        $this->selectedReview = Review::query()
            ->with(['booking:id,booking_number', 'customer:id,name', 'mistri:id,name', 'service:id,name', 'moderator:id,name', 'moderationLogs.actor:id,name'])
            ->findOrFail($reviewId);
    }

    public function closeReview(): void
    {
        $this->selectedReview = null;
        $this->moderationReason = '';
    }

    public function moderate(int $reviewId, string $action, ReviewManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('reviews.moderate') || auth()->user()?->can('reviews.manage'), 403);

        try {
            $review = Review::query()->findOrFail($reviewId);
            $updated = $service->moderateReview($review, auth()->user(), $action, $this->moderationReason);
            $this->moderationReason = '';
            $this->selectedReview = $this->selectedReview?->id === $reviewId ? $updated : null;
            $this->flashMessage = "Review #{$updated->id} marked as {$updated->status}.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(ReviewManagementService $service): View
    {
        $effectiveStatus = match ($this->activeTab) {
            'pending' => 'pending',
            'flagged' => 'flagged',
            default => $this->statusFilter,
        };

        return view('livewire.admin.reviews.index', [
            'reviews' => in_array($this->activeTab, ['all', 'pending', 'flagged'], true)
                ? $service->paginateAdminReviews([
                    'search' => $this->search,
                    'status' => $effectiveStatus,
                    'rating' => $this->ratingFilter,
                    'service_id' => $this->serviceFilter,
                    'from_date' => $this->fromDate,
                    'to_date' => $this->toDate,
                ])
                : null,
            'analytics' => $this->activeTab === 'analytics' ? $service->getAnalyticsSummary() : null,
            'history' => $this->activeTab === 'history'
                ? ReviewModerationLog::query()->with(['review:id,booking_id,rating', 'review.booking:id,booking_number', 'actor:id,name'])->latest('id')->paginate(20)
                : null,
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
