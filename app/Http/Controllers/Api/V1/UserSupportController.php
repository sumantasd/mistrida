<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\Admin\SupportManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserSupportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->with(['booking:id,booking_number', 'assignee:id,name'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Support tickets retrieved.',
            'data' => $tickets,
        ]);
    }

    public function store(Request $request, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'description' => ['required', 'string', 'min:5', 'max:3000'],
            'category' => ['required', 'string', 'max:40'],
            'booking_id' => ['nullable', 'integer', 'exists:bookings,id'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $ticket = $service->createTicket(
            $request->user(),
            $validated,
            $request->file('attachments', [])
        );

        return response()->json([
            'success' => true,
            'message' => 'Support ticket created.',
            'data' => $ticket,
        ], 201);
    }

    public function show(Request $request, int $ticketId): JsonResponse
    {
        $ticket = SupportTicket::query()
            ->with([
                'booking:id,booking_number',
                'assignee:id,name',
                'publicMessages.sender:id,name',
                'publicMessages.attachments',
                'attachments',
            ])
            ->findOrFail($ticketId);

        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 403, 'Unauthorized ticket access.');

        return response()->json([
            'success' => true,
            'message' => 'Support ticket details retrieved.',
            'data' => $ticket,
        ]);
    }

    public function reply(Request $request, int $ticketId, SupportManagementService $service): JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 403, 'Unauthorized ticket access.');

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:3000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $msg = $service->replyByUser(
            $ticket,
            $request->user(),
            $validated['message'],
            $request->file('attachments', [])
        );

        return response()->json([
            'success' => true,
            'message' => 'Reply sent.',
            'data' => $msg,
        ], 201);
    }

    public function streamAttachment(Request $request, int $attachmentId, SupportManagementService $service): StreamedResponse
    {
        return $service->streamAttachment($request->user(), $attachmentId, $request->boolean('download'));
    }
}
