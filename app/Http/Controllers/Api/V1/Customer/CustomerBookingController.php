<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerBookingController extends Controller
{
    public function eligibleMistris(Request $request, int $serviceId, BookingService $service): JsonResponse
    {
        $mistris = $service->listEligibleMistris(
            serviceId: $serviceId,
            serviceAreaId: $request->query('service_area_id') ? (int) $request->query('service_area_id') : null,
            scheduledDate: $request->query('scheduled_date') ? (string) $request->query('scheduled_date') : null,
            scheduledTime: $request->query('scheduled_time') ? (string) $request->query('scheduled_time') : null,
            customer: $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Eligible Mistris retrieved.',
            'data' => $mistris,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $bookings = Booking::query()
            ->where('customer_id', $request->user()->id)
            ->with(['service:id,name,slug', 'mistri:id,name', 'mistri.mistriProfile:id,user_id,provider_code'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Customer bookings retrieved.',
            'data' => $bookings,
        ]);
    }

    public function store(Request $request, BookingService $service): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'mistri_id' => ['required', 'integer', 'exists:users,id'],
            'service_area_id' => ['nullable', 'integer', 'exists:service_areas,id'],
            'scheduled_date' => ['required', 'date'],
            'scheduled_time' => ['required', 'string'],
            'address' => ['nullable', 'array'],
            'address_line' => ['required_without:address', 'string', 'max:500'],
            'problem_description' => ['required', 'string', 'min:5', 'max:2000'],
            'addon_ids' => ['nullable', 'array'],
            'addon_ids.*' => ['integer', 'exists:service_addons,id'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        $booking = $service->createBooking(
            customer: $request->user(),
            data: $validated,
            attachments: $request->file('attachments', []),
        );

        return response()->json([
            'success' => true,
            'message' => 'Booking request created.',
            'data' => $booking,
        ], 201);
    }

    public function show(Request $request, int $bookingId): JsonResponse
    {
        $booking = Booking::query()
            ->with(['addons', 'attachments', 'statusHistories', 'service:id,name', 'mistri:id,name', 'mistri.mistriProfile:id,user_id,provider_code'])
            ->findOrFail($bookingId);

        if ($booking->customer_id !== $request->user()->id) {
            abort(403, 'Unauthorized to access this booking.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking details retrieved.',
            'data' => $booking,
        ]);
    }

    public function confirm(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $booking = $service->confirmBooking($request->user(), $bookingId);

        return response()->json([
            'success' => true,
            'message' => 'Booking confirmed.',
            'data' => $booking,
        ]);
    }

    public function cancel(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $booking = $service->cancelBooking($request->user(), $bookingId, $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Booking cancelled.',
            'data' => $booking,
        ]);
    }
}
