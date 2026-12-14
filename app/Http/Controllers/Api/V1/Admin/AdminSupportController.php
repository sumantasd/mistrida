<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\Admin\SupportManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminSupportController extends Controller
{
    public function index(Request $request, SupportManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Support tickets retrieved.',
            'data' => $service->paginateAdminTickets($request->only([
                'search', 'status', 'priority', 'category', 'assigned_to', 'user_type', 'escalated_only', 'from_date', 'to_date',
            ])),
        ]);
    }

    public function show(int $ticketId): JsonResponse
    {
        $ticket = SupportTicket::query()
            ->with([
                'user:id,name,phone',
                'booking:id,booking_number',
                'assignee:id,name',
                'escalatedBy:id,name',
                'resolvedBy:id,name',
                'messages.sender:id,name',
                'messages.attachments',
                'attachments',
                'statusHistories.actor:id,name',
            ])
            ->findOrFail($ticketId);

        return response()->json([
            'success' => true,
            'message' => 'Support ticket details retrieved.',
            'data' => $ticket,
        ]);
    }

    public function assign(Request $request, int $ticketId, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
        ]);

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $updated = $service->assignTicket($ticket, (int) $validated['assigned_to'], $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Ticket assigned.',
            'data' => $updated,
        ]);
    }

    public function updateStatus(Request $request, int $ticketId, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,waiting_for_user,waiting_for_admin,resolved,closed'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $updated = $service->updateStatus($ticket, $request->user(), $validated['status'], $validated['note'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Ticket status updated to {$updated->status}.",
            'data' => $updated,
        ]);
    }

    public function updatePriority(Request $request, int $ticketId, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'priority' => ['required', 'in:low,medium,high,urgent'],
        ]);

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $updated = $service->updatePriority($ticket, $request->user(), $validated['priority']);

        return response()->json([
            'success' => true,
            'message' => "Ticket priority updated to {$updated->priority}.",
            'data' => $updated,
        ]);
    }

    public function reply(Request $request, int $ticketId, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:3000'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $msg = $service->replyByAdmin(
            $ticket,
            $request->user(),
            $validated['message'],
            (bool) ($validated['is_internal'] ?? false),
            $request->file('attachments', [])
        );

        return response()->json([
            'success' => true,
            'message' => $msg->is_internal ? 'Internal note added.' : 'Reply sent to user.',
            'data' => $msg,
        ], 201);
    }

    public function escalate(Request $request, int $ticketId, SupportManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $updated = $service->escalateTicket($ticket, $request->user(), $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Ticket escalated.',
            'data' => $updated,
        ]);
    }

    public function analytics(SupportManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Support analytics retrieved.',
            'data' => $service->getAnalytics(),
        ]);
    }

    public function streamAttachment(Request $request, int $attachmentId, SupportManagementService $service): StreamedResponse
    {
        return $service->streamAttachment($request->user(), $attachmentId, $request->boolean('download'));
    }
}
