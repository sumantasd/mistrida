<?php

namespace App\Http\Controllers\Api\V1\Mistri;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MistriBookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $bookings = Booking::query()
            ->where('mistri_id', $request->user()->id)
            ->with(['service:id,name,slug', 'customer:id,name'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', (string) $status))
            ->orderByDesc('is_priority_booking')
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Assigned bookings retrieved.',
            'data' => $bookings,
        ]);
    }

    public function show(Request $request, int $bookingId): JsonResponse
    {
        $booking = Booking::query()
            ->with(['addons', 'attachments', 'statusHistories', 'service:id,name', 'customer:id,name'])
            ->findOrFail($bookingId);

        if ($booking->mistri_id !== $request->user()->id) {
            abort(403, 'Unauthorized to access this booking.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking details retrieved.',
            'data' => $booking,
        ]);
    }

    public function accept(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $booking = $service->acceptBooking($request->user(), $bookingId);

        return response()->json([
            'success' => true,
            'message' => 'Booking accepted.',
            'data' => $booking,
        ]);
    }

    public function reject(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $booking = $service->rejectBooking($request->user(), $bookingId, $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Booking rejected.',
            'data' => $booking,
        ]);
    }

    public function start(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $booking = $service->startBooking($request->user(), $bookingId);

        return response()->json([
            'success' => true,
            'message' => 'Booking marked in progress.',
            'data' => $booking,
        ]);
    }

    public function complete(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $booking = $service->completeBooking($request->user(), $bookingId);

        return response()->json([
            'success' => true,
            'message' => 'Booking marked completed.',
            'data' => $booking,
        ]);
    }
}
