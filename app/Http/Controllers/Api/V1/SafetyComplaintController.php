<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\Admin\SupportManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SafetyComplaintController extends Controller
{
    public function eligibleBookings(Request $request, SupportManagementService $service): JsonResponse
    {
        $user = $request->user();
        $isPartner = $user->hasRole('mistri');

        $bookings = $service->eligibleBookingsForSafetyComplaint($user)->map(function ($b) use ($isPartner): array {
            return [
                'id' => $b->id,
                'booking_number' => $b->booking_number,
                'service_name' => $b->service_name_snapshot,
                'scheduled_date' => $b->scheduled_date?->toDateString(),
                'status' => $b->status->value,
                'other_party_name' => $isPartner ? ($b->customer?->name ?? 'Customer') : ($b->mistri?->name ?? 'Partner'),
                'other_party_role' => $isPartner ? 'Customer' : 'Partner',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Eligible bookings retrieved.',
            'data' => [
                'categories' => SupportManagementService::SAFETY_CATEGORIES,
                'bookings' => $bookings,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $complaints = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->where('is_safety_complaint', true)
            ->with(['booking:id,booking_number', 'reportedUser:id,name', 'attachments'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Safety complaints retrieved.',
            'data' => $complaints,
        ]);
    }

    public function store(Request $request, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(SupportManagementService::SAFETY_CATEGORIES))],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'attachments' => ['nullable', 'array', 'max:4'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:20480'],
        ]);

        $complaint = $service->createSafetyComplaint(
            $request->user(),
            $validated,
            $request->file('attachments', [])
        );

        return response()->json([
            'success' => true,
            'message' => 'Safety complaint submitted.',
            'data' => $complaint,
        ], 201);
    }

    public function show(Request $request, int $complaintId): JsonResponse
    {
        $complaint = SupportTicket::query()
            ->where('is_safety_complaint', true)
            ->with([
                'booking:id,booking_number',
                'reportedUser:id,name',
                'publicMessages.sender:id,name',
                'publicMessages.attachments',
                'attachments',
            ])
            ->findOrFail($complaintId);

        abort_unless((int) $complaint->user_id === (int) $request->user()->id, 403, 'Unauthorized complaint access.');

        return response()->json([
            'success' => true,
            'message' => 'Safety complaint details retrieved.',
            'data' => $complaint,
        ]);
    }

    public function streamAttachment(Request $request, int $attachmentId, SupportManagementService $service): StreamedResponse
    {
        return $service->streamAttachment($request->user(), $attachmentId, $request->boolean('download'));
    }
}
