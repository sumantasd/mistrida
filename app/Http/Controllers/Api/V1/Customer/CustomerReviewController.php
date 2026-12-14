<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Admin\ReviewManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $reviews = Review::query()
            ->where('customer_id', $request->user()->id)
            ->with(['booking:id,booking_number', 'mistri:id,name', 'service:id,name', 'images'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Customer reviews retrieved.',
            'data' => $reviews,
        ]);
    }

    public function store(Request $request, int $bookingId, ReviewManagementService $service): JsonResponse
    {
        $booking = Booking::query()->findOrFail($bookingId);
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 403, 'Unauthorized booking access.');

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1500'],
            'dimensions' => ['nullable', 'array'],
            'dimensions.punctuality' => ['nullable', 'integer', 'min:1', 'max:5'],
            'dimensions.quality' => ['nullable', 'integer', 'min:1', 'max:5'],
            'dimensions.behavior' => ['nullable', 'integer', 'min:1', 'max:5'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $review = $service->submitCustomerReview(
            $booking,
            $request->user(),
            $validated,
            $request->file('images', [])
        );

        return response()->json([
            'success' => true,
            'message' => 'Review submitted for moderation.',
            'data' => $review,
        ], 201);
    }
}
