<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminBookingController extends Controller
{
    public function index(Request $request, BookingService $service): JsonResponse
    {
        $bookings = $service->paginateForAdmin(
            actor: $request->user(),
            search: (string) $request->query('search', ''),
            status: (string) $request->query('status', ''),
            serviceId: $request->query('service_id') ? (int) $request->query('service_id') : null,
            customerId: $request->query('customer_id') ? (int) $request->query('customer_id') : null,
            mistriId: $request->query('mistri_id') ? (int) $request->query('mistri_id') : null,
            dateFrom: (string) $request->query('date_from', ''),
            dateTo: (string) $request->query('date_to', ''),
            perPage: min(50, max(1, (int) $request->query('per_page', 15))),
        );

        return response()->json(['success' => true, 'message' => 'Bookings retrieved.', 'data' => $bookings]);
    }

    public function show(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        if (! $service->isActiveAdminWithPermission($request->user(), 'bookings.view')) {
            abort(403, 'Unauthorized.');
        }

        $booking = Booking::query()
            ->with(['customer:id,name,phone', 'mistri:id,name,phone', 'mistri.mistriProfile:id,user_id,provider_code', 'service:id,name', 'addons', 'attachments', 'statusHistories.actor:id,name', 'reassignments.toMistri:id,name'])
            ->findOrFail($bookingId);

        return response()->json(['success' => true, 'message' => 'Booking details retrieved.', 'data' => $booking]);
    }

    public function confirm(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $booking = $service->confirmBooking($request->user(), $bookingId);

        return response()->json(['success' => true, 'message' => 'Booking confirmed.', 'data' => $booking]);
    }

    public function cancel(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $booking = $service->cancelBooking($request->user(), $bookingId, $validated['reason']);

        return response()->json(['success' => true, 'message' => 'Booking cancelled.', 'data' => $booking]);
    }

    public function reassign(Request $request, int $bookingId, BookingService $service): JsonResponse
    {
        $validated = $request->validate([
            'mistri_id' => ['required', 'integer', 'exists:users,id'],
            'customer_consent_recorded' => ['required', 'boolean', 'accepted'],
            'consent_method' => ['required', 'string', 'max:60'],
            'consent_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $booking = $service->reassignBookingWithConsent(
            admin: $request->user(),
            bookingId: $bookingId,
            newMistriUserId: (int) $validated['mistri_id'],
            customerConsentRecorded: (bool) $validated['customer_consent_recorded'],
            consentMethod: (string) $validated['consent_method'],
            consentNotes: (string) ($validated['consent_notes'] ?? ''),
        );

        return response()->json(['success' => true, 'message' => 'Booking reassigned with customer consent.', 'data' => $booking]);
    }

    public function streamAttachment(Request $request, int $attachmentId, BookingService $service): StreamedResponse
    {
        return $service->streamAttachment($request->user(), $attachmentId, $request->boolean('download'));
    }
}
