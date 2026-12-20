<?php

namespace App\Services\Admin;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingOtp;
use App\Models\MistriProfile;
use App\Models\Review;
use App\Models\ReviewModerationLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewManagementService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public const STATUSES = ['pending', 'approved', 'rejected', 'flagged'];

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected NotificationManagementService $notificationService,
    ) {}

    /**
     * Customer submits a review for a completed booking they own.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, \Illuminate\Http\UploadedFile>  $imageFiles
     */
    public function submitCustomerReview(Booking $booking, User $customer, array $data, array $imageFiles = []): Review
    {
        $validFiles = array_values(array_filter(
            $imageFiles,
            static fn ($f): bool => $f instanceof \Illuminate\Http\UploadedFile
        ));

        if (count($validFiles) > 4) {
            throw ValidationException::withMessages([
                'images' => 'Maximum 4 images can be attached to a review.',
            ]);
        }

        $rating = (int) ($data['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages([
                'rating' => 'Rating must be between 1 and 5.',
            ]);
        }

        $dimensions = null;
        if (! empty($data['dimensions']) && is_array($data['dimensions'])) {
            $dimensions = [];
            foreach (['punctuality', 'quality', 'behavior'] as $dim) {
                if (isset($data['dimensions'][$dim])) {
                    $val = (int) $data['dimensions'][$dim];
                    if ($val >= 1 && $val <= 5) {
                        $dimensions[$dim] = $val;
                    }
                }
            }
        }

        return DB::transaction(function () use ($booking, $customer, $rating, $data, $dimensions, $validFiles): Review {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedBooking->customer_id !== (int) $customer->id) {
                throw ValidationException::withMessages([
                    'booking_id' => 'You can only review your own bookings.',
                ]);
            }

            if ($lockedBooking->status !== BookingStatus::Completed) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Reviews can only be submitted for completed bookings.',
                ]);
            }

            if (! $lockedBooking->mistri_id) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Booking does not have an assigned Mistri.',
                ]);
            }

            $hasCompletionOtp = BookingOtp::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('purpose', BookingOtp::PURPOSE_COMPLETE_JOB)
                ->exists();

            if ($hasCompletionOtp && ! BookingOtp::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('purpose', BookingOtp::PURPOSE_COMPLETE_JOB)
                ->whereNotNull('consumed_at')
                ->exists()) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Customer Completion OTP verification must be completed before submitting a review.',
                ]);
            }

            if (Review::query()->where('booking_id', $lockedBooking->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'booking_id' => 'A review has already been submitted for this booking.',
                ]);
            }

            $rawComment = isset($data['comment']) ? trim((string) $data['comment']) : '';
            if (! empty($data['require_comment']) && $rawComment === '') {
                throw ValidationException::withMessages([
                    'comment' => 'Please write at least 10 characters in your review.',
                ]);
            }
            if ($rawComment !== '' && mb_strlen($rawComment) < 10) {
                throw ValidationException::withMessages([
                    'comment' => 'Review must be at least 10 characters.',
                ]);
            }
            if (mb_strlen($rawComment) > 1000) {
                throw ValidationException::withMessages([
                    'comment' => 'Review cannot exceed 1000 characters.',
                ]);
            }

            $comment = $rawComment !== '' ? $rawComment : null;

            $review = Review::query()->create([
                'booking_id' => $lockedBooking->id,
                'customer_id' => $lockedBooking->customer_id,
                'mistri_id' => $lockedBooking->mistri_id,
                'service_id' => $lockedBooking->service_id,
                'rating' => $rating,
                'comment' => $comment,
                'dimensions' => $dimensions ?: null,
                'status' => 'approved',
                'moderated_at' => now(),
            ]);

            if ($validFiles !== []) {
                $media = app(\App\Services\Media\MediaStorageService::class);
                foreach ($validFiles as $idx => $imgFile) {
                    $stored = $media->storeOptimizedImage($imgFile, 'review');
                    \App\Models\ReviewImage::query()->create([
                        'review_id' => $review->id,
                        'disk' => $stored['disk'],
                        'image_path' => $stored['path'],
                        'sort_order' => $idx,
                    ]);
                }
            }

            ReviewModerationLog::query()->create([
                'review_id' => $review->id,
                'actor_id' => $customer->id,
                'from_status' => null,
                'to_status' => 'approved',
                'reason' => 'Auto-published upon verified booking completion',
                'created_at' => now(),
            ]);

            $this->recalculateMistriRating($lockedBooking->mistri_id);

            $this->activityLogger->log(
                action: 'review.submitted',
                summary: "Customer submitted and published {$rating}-star review for booking {$lockedBooking->booking_number}",
                actor: $customer,
                subject: $review,
                newValues: ['status' => 'approved']
            );

            $this->notifyModeration(
                $customer->id,
                'Review Published',
                "Thank you for rating booking {$lockedBooking->booking_number} ({$rating}/5). Your review is now live.",
                $customer,
                "review_submitted:{$review->id}"
            );

            $this->notifyModeration(
                $lockedBooking->mistri_id,
                'New Customer Review',
                "You received a {$rating}-star verified review for booking {$lockedBooking->booking_number}.",
                $customer,
                "review_mistri:{$review->id}"
            );

            return $review->load(['booking:id,booking_number', 'service:id,name', 'mistri:id,name', 'images']);
        });
    }

    public function deleteReviewImage(\App\Models\ReviewImage $image, User $actor): void
    {
        $review = $image->review()->first();
        if (! $review || ((int) $review->customer_id !== (int) $actor->id && ! $actor->hasRole('admin'))) {
            abort(403, 'Unauthorized review image deletion.');
        }

        $path = $image->image_path;
        $disk = $image->disk;
        $image->delete();

        app(\App\Services\Media\MediaStorageService::class)->deleteIfUnreferenced($path, $disk ?: null);
    }

    /**
     * Moderate a review: approve, reject, flag, or restore (to pending).
     */
    public function moderateReview(Review $review, User $actor, string $action, ?string $reason = null): Review
    {
        $targetStatus = match ($action) {
            'approve', 'unhide' => 'approved',
            'reject', 'hide' => 'rejected',
            'flag' => 'flagged',
            'restore' => 'pending',
            default => throw ValidationException::withMessages(['action' => 'Invalid moderation action.']),
        };

        $trimmedReason = trim((string) $reason);
        if (in_array($action, ['reject', 'hide', 'flag'], true) && $trimmedReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required when hiding, rejecting, or flagging a review.',
            ]);
        }

        return DB::transaction(function () use ($review, $actor, $action, $targetStatus, $trimmedReason): Review {
            $locked = Review::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            $fromStatus = $locked->status;

            if ($action === 'restore' && ! in_array($fromStatus, ['rejected', 'flagged'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only rejected or flagged reviews can be restored.',
                ]);
            }

            $locked->update([
                'status' => $targetStatus,
                'moderation_reason' => $trimmedReason !== '' ? $trimmedReason : null,
                'moderated_by' => $actor->id,
                'moderated_at' => now(),
            ]);

            $modLog = ReviewModerationLog::query()->create([
                'review_id' => $locked->id,
                'actor_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $targetStatus,
                'reason' => $trimmedReason !== '' ? $trimmedReason : "Moderation: {$action}",
                'created_at' => now(),
            ]);

            $this->recalculateMistriRating($locked->mistri_id);

            if ($targetStatus === 'approved' && $fromStatus !== 'approved') {
                $this->notifyModeration($locked->mistri_id, 'New Approved Review', "You received a {$locked->rating}-star verified review.", $actor, "review_mod:{$locked->id}:approved:{$modLog->id}");
                $this->notifyModeration($locked->customer_id, 'Review Approved', 'Thank you! Your service review has been approved and published.', $actor, "review_mod:{$locked->id}:approved_customer:{$modLog->id}");
            } elseif ($targetStatus === 'rejected' && $fromStatus !== 'rejected') {
                $this->notifyModeration($locked->customer_id, 'Review Moderation Update', "Your review was not approved: {$trimmedReason}", $actor, "review_mod:{$locked->id}:rejected:{$modLog->id}");
            }

            $this->activityLogger->log(
                action: "review.{$targetStatus}",
                summary: "Review #{$locked->id} {$targetStatus} by admin",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => $fromStatus],
                newValues: ['status' => $targetStatus, 'reason' => $trimmedReason]
            );

            return $locked->fresh(['booking:id,booking_number', 'customer:id,name', 'mistri:id,name', 'service:id,name', 'moderator:id,name', 'moderationLogs.actor:id,name']);
        });
    }

    /**
     * Recalculate Mistri aggregate rating strictly from approved reviews.
     *
     * @return array<string, mixed>
     */
    public function recalculateMistriRating(int $mistriUserId): array
    {
        $summary = $this->computeMistriRatingSummary($mistriUserId);

        MistriProfile::query()
            ->where('user_id', $mistriUserId)
            ->update([
                'avg_rating' => $summary['average_rating'],
                'total_reviews' => $summary['total_reviews'],
            ]);

        Cache::forget($this->cacheKey($mistriUserId));

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMistriRatingSummary(int $mistriUserId): array
    {
        return Cache::remember($this->cacheKey($mistriUserId), now()->addMinutes(5), function () use ($mistriUserId): array {
            return $this->computeMistriRatingSummary($mistriUserId);
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateAdminReviews(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Review::query()
            ->with([
                'booking:id,booking_number',
                'customer:id,name',
                'mistri:id,name',
                'service:id,name',
                'moderator:id,name',
            ])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('comment', 'like', "%{$search}%")
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$search}%"))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('mistri', fn ($mq) => $mq->where('name', 'like', "%{$search}%"));
            });
        }

        if (($status = trim((string) ($filters['status'] ?? ''))) !== '') {
            $query->where('status', $status);
        }

        if (! empty($filters['rating'])) {
            $query->where('rating', (int) $filters['rating']);
        }

        if (! empty($filters['service_id'])) {
            $query->where('service_id', (int) $filters['service_id']);
        }

        if (! empty($filters['mistri_id'])) {
            $query->where('mistri_id', (int) $filters['mistri_id']);
        }

        if (! empty($filters['from_date'])) {
            $from = CarbonImmutable::parse((string) $filters['from_date'], self::TIMEZONE)->startOfDay()->utc();
            $query->where('created_at', '>=', $from);
        }

        if (! empty($filters['to_date'])) {
            $to = CarbonImmutable::parse((string) $filters['to_date'], self::TIMEZONE)->endOfDay()->utc();
            $query->where('created_at', '<=', $to);
        }

        return $query->paginate($perPage);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAnalyticsSummary(): array
    {
        $counts = Review::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $approvedAgg = Review::query()
            ->where('status', 'approved')
            ->selectRaw('COUNT(*) as total, COALESCE(AVG(rating), 0) as avg_rating')
            ->first();

        $starRows = Review::query()
            ->where('status', 'approved')
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating')
            ->all();

        $distribution = [];
        for ($s = 5; $s >= 1; $s--) {
            $distribution[$s] = (int) ($starRows[$s] ?? 0);
        }

        return [
            'total_reviews' => array_sum(array_map('intval', $counts)),
            'pending' => (int) ($counts['pending'] ?? 0),
            'approved' => (int) ($counts['approved'] ?? 0),
            'rejected' => (int) ($counts['rejected'] ?? 0),
            'flagged' => (int) ($counts['flagged'] ?? 0),
            'average_approved_rating' => round((float) ($approvedAgg?->avg_rating ?? 0), 2),
            'distribution' => $distribution,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeMistriRatingSummary(int $mistriUserId): array
    {
        $agg = Review::query()
            ->where('mistri_id', $mistriUserId)
            ->where('status', 'approved')
            ->selectRaw('COUNT(*) as total, COALESCE(AVG(rating), 0) as avg_rating')
            ->first();

        $starRows = Review::query()
            ->where('mistri_id', $mistriUserId)
            ->where('status', 'approved')
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating')
            ->all();

        $distribution = [];
        for ($s = 5; $s >= 1; $s--) {
            $distribution[$s] = (int) ($starRows[$s] ?? 0);
        }

        return [
            'mistri_id' => $mistriUserId,
            'average_rating' => round((float) ($agg?->avg_rating ?? 0), 2),
            'total_reviews' => (int) ($agg?->total ?? 0),
            'distribution' => $distribution,
        ];
    }

    protected function notifyModeration(int $recipientId, string $title, string $message, User $actor, string $idempotencyKey): void
    {
        try {
            $this->notificationService->sendToRecipients(
                recipientIds: [$recipientId],
                payload: [
                    'title' => $title,
                    'message' => $message,
                    'channel' => 'in_app',
                    'notification_type' => 'general',
                    'idempotency_key' => $idempotencyKey,
                ],
                sender: $actor
            );
        } catch (\Throwable) {
            // Do not roll back moderation if recipient lacks customer/mistri role in edge cases.
        }
    }

    protected function cacheKey(int $mistriUserId): string
    {
        return "mistri:rating_summary:{$mistriUserId}";
    }
}
