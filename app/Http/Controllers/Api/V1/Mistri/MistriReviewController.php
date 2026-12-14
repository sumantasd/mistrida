<?php

namespace App\Http\Controllers\Api\V1\Mistri;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\Admin\ReviewManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MistriReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Review::query()
            ->where('mistri_id', $request->user()->id)
            ->with(['booking:id,booking_number', 'customer:id,name', 'service:id,name'])
            ->latest('id');

        if ($request->filled('status') && in_array($request->query('status'), ['approved', 'pending', 'rejected', 'flagged'], true)) {
            $query->where('status', (string) $request->query('status'));
        } else {
            $query->where('status', 'approved');
        }

        return response()->json([
            'success' => true,
            'message' => 'Mistri reviews retrieved.',
            'data' => $query->paginate(15),
        ]);
    }

    public function summary(Request $request, ReviewManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Mistri rating summary retrieved.',
            'data' => $service->getMistriRatingSummary($request->user()->id),
        ]);
    }
}
