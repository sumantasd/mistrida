<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\ReviewModerationLog;
use App\Services\Admin\ReviewManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReviewController extends Controller
{
    public function index(Request $request, ReviewManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Reviews retrieved.',
            'data' => $service->paginateAdminReviews($request->only([
                'search', 'status', 'rating', 'service_id', 'mistri_id', 'from_date', 'to_date',
            ])),
        ]);
    }

    public function show(int $reviewId): JsonResponse
    {
        $review = Review::query()
            ->with([
                'booking:id,booking_number,scheduled_date',
                'customer:id,name',
                'mistri:id,name',
                'service:id,name',
                'moderator:id,name',
                'moderationLogs.actor:id,name',
            ])
            ->findOrFail($reviewId);

        return response()->json([
            'success' => true,
            'message' => 'Review details retrieved.',
            'data' => $review,
        ]);
    }

    public function moderate(Request $request, int $reviewId, ReviewManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:approve,reject,flag,restore'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $review = Review::query()->findOrFail($reviewId);
        $updated = $service->moderateReview($review, $request->user(), $validated['action'], $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Review {$updated->status}.",
            'data' => $updated,
        ]);
    }

    public function history(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Moderation history retrieved.',
            'data' => ReviewModerationLog::query()
                ->with(['review:id,booking_id,rating,status', 'review.booking:id,booking_number', 'actor:id,name'])
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function analytics(ReviewManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Review analytics retrieved.',
            'data' => $service->getAnalyticsSummary(),
        ]);
    }
}
