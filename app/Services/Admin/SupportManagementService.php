<?php

namespace App\Services\Admin;

use App\Models\Booking;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\SupportTicketStatusHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportManagementService
{
    private const TIMEZONE = 'Asia/Kolkata';

    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    private const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public const CATEGORIES = [
        'booking_issue' => 'Booking Issue',
        'payment_issue' => 'Payment Issue',
        'mistri_behaviour' => 'Mistri Behaviour',
        'service_quality' => 'Service Quality',
        'refund_request' => 'Refund Request',
        'account_login' => 'Account / Login',
        'technical_issue' => 'Technical Issue',
        'other' => 'Other',
    ];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    public const STATUSES = ['open', 'in_progress', 'waiting_for_user', 'waiting_for_admin', 'resolved', 'closed'];

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected NotificationManagementService $notificationService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $attachments
     */
    public function createTicket(User $user, array $data, array $attachments = []): SupportTicket
    {
        $category = (string) ($data['category'] ?? 'other');
        if (! array_key_exists($category, self::CATEGORIES)) {
            throw ValidationException::withMessages(['category' => 'Invalid support category.']);
        }

        $bookingId = ! empty($data['booking_id']) ? (int) $data['booking_id'] : null;
        if ($bookingId !== null) {
            $booking = Booking::query()->findOrFail($bookingId);
            if ((int) $booking->customer_id !== (int) $user->id && (int) $booking->mistri_id !== (int) $user->id) {
                throw ValidationException::withMessages(['booking_id' => 'You can only link your own bookings.']);
            }
        }

        $userType = $user->hasRole('mistri') ? 'mistri' : 'customer';
        $initialPriority = ($userType === 'customer' && app(SubscriptionService::class)->hasBenefit($user, 'special_support'))
            ? 'high'
            : 'medium';

        return DB::transaction(function () use ($user, $userType, $bookingId, $category, $data, $attachments, $initialPriority): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'ticket_number' => $this->generateTicketNumber(),
                'user_id' => $user->id,
                'user_type' => $userType,
                'booking_id' => $bookingId,
                'category' => $category,
                'priority' => $initialPriority,
                'status' => 'open',
                'subject' => trim((string) $data['subject']),
                'description' => trim((string) $data['description']),
            ]);

            $msg = SupportTicketMessage::query()->create([
                'support_ticket_id' => $ticket->id,
                'sender_id' => $user->id,
                'sender_type' => $userType,
                'message' => trim((string) $data['description']),
                'is_internal' => false,
            ]);

            $this->storeAttachments($ticket, $msg, $user, $attachments);

            SupportTicketStatusHistory::query()->create([
                'support_ticket_id' => $ticket->id,
                'actor_id' => $user->id,
                'from_status' => null,
                'to_status' => 'open',
                'note' => 'Ticket created',
                'created_at' => now(),
            ]);

            $this->notifyUser(
                recipientId: $user->id,
                title: "Support Ticket {$ticket->ticket_number} Created",
                message: "We have received your support request: {$ticket->subject}",
                sender: $user,
                idempotencyKey: "sup_created:{$ticket->id}"
            );

            $this->activityLogger->log(
                action: 'support.ticket_created',
                summary: "Support ticket {$ticket->ticket_number} created",
                actor: $user,
                subject: $ticket,
                newValues: ['status' => 'open', 'name' => $ticket->ticket_number]
            );

            return $ticket->load(['publicMessages.sender:id,name', 'attachments', 'booking:id,booking_number']);
        });
    }

    /**
     * Customer or Mistri replies to their own open ticket.
     *
     * @param  list<UploadedFile>  $attachments
     */
    public function replyByUser(SupportTicket $ticket, User $user, string $message, array $attachments = []): SupportTicketMessage
    {
        if ((int) $ticket->user_id !== (int) $user->id) {
            throw ValidationException::withMessages(['ticket' => 'Unauthorized ticket access.']);
        }

        if ($ticket->status === 'closed') {
            throw ValidationException::withMessages(['status' => 'Cannot reply to a closed ticket.']);
        }

        $senderType = $user->hasRole('mistri') ? 'mistri' : 'customer';

        return DB::transaction(function () use ($ticket, $user, $senderType, $message, $attachments): SupportTicketMessage {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $msg = SupportTicketMessage::query()->create([
                'support_ticket_id' => $locked->id,
                'sender_id' => $user->id,
                'sender_type' => $senderType,
                'message' => trim($message),
                'is_internal' => false,
            ]);

            $this->storeAttachments($locked, $msg, $user, $attachments);

            if (in_array($locked->status, ['waiting_for_user', 'resolved'], true)) {
                $from = $locked->status;
                $locked->update(['status' => 'waiting_for_admin']);
                SupportTicketStatusHistory::query()->create([
                    'support_ticket_id' => $locked->id,
                    'actor_id' => $user->id,
                    'from_status' => $from,
                    'to_status' => 'waiting_for_admin',
                    'note' => 'User replied',
                    'created_at' => now(),
                ]);
            }

            return $msg->load(['sender:id,name', 'attachments']);
        });
    }

    /**
     * Admin adds either a customer-visible reply or an internal note.
     *
     * @param  list<UploadedFile>  $attachments
     */
    public function replyByAdmin(
        SupportTicket $ticket,
        User $admin,
        string $message,
        bool $isInternal = false,
        array $attachments = []
    ): SupportTicketMessage {
        return DB::transaction(function () use ($ticket, $admin, $message, $isInternal, $attachments): SupportTicketMessage {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $msg = SupportTicketMessage::query()->create([
                'support_ticket_id' => $locked->id,
                'sender_id' => $admin->id,
                'sender_type' => 'admin',
                'message' => trim($message),
                'is_internal' => $isInternal,
            ]);

            $this->storeAttachments($locked, $msg, $admin, $attachments);

            if (! $isInternal && in_array($locked->status, ['open', 'waiting_for_admin'], true)) {
                $from = $locked->status;
                $locked->update(['status' => 'waiting_for_user']);
                SupportTicketStatusHistory::query()->create([
                    'support_ticket_id' => $locked->id,
                    'actor_id' => $admin->id,
                    'from_status' => $from,
                    'to_status' => 'waiting_for_user',
                    'note' => 'Admin replied',
                    'created_at' => now(),
                ]);
            }

            if (! $isInternal) {
                $this->notifyUser(
                    recipientId: $locked->user_id,
                    title: "Reply on Ticket {$locked->ticket_number}",
                    message: Str::limit(trim($message), 140),
                    sender: $admin,
                    idempotencyKey: "sup_reply:{$locked->id}:{$msg->id}"
                );
            }

            $this->activityLogger->log(
                action: $isInternal ? 'support.internal_note_added' : 'support.admin_replied',
                summary: ($isInternal ? 'Added internal note on ' : 'Replied to ')."ticket {$locked->ticket_number}",
                actor: $admin,
                subject: $locked,
                newValues: ['name' => $locked->ticket_number]
            );

            return $msg->load(['sender:id,name', 'attachments']);
        });
    }

    public function assignTicket(SupportTicket $ticket, int $assigneeId, User $actor): SupportTicket
    {
        $assignee = User::query()->findOrFail($assigneeId);
        if (! $assignee->hasAnyRole(['super_admin', 'admin', 'staff'])) {
            throw ValidationException::withMessages(['assigned_to' => 'Ticket can only be assigned to Admin or Staff users.']);
        }

        return DB::transaction(function () use ($ticket, $assignee, $actor): SupportTicket {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $updates = ['assigned_to' => $assignee->id];
            if ($locked->status === 'open') {
                $updates['status'] = 'in_progress';
            }

            $locked->update($updates);

            if ($from !== $locked->status) {
                SupportTicketStatusHistory::query()->create([
                    'support_ticket_id' => $locked->id,
                    'actor_id' => $actor->id,
                    'from_status' => $from,
                    'to_status' => $locked->status,
                    'note' => "Assigned to {$assignee->name}",
                    'created_at' => now(),
                ]);
            }

            $this->activityLogger->log(
                action: 'support.ticket_assigned',
                summary: "Assigned ticket {$locked->ticket_number} to {$assignee->name}",
                actor: $actor,
                subject: $locked,
                newValues: ['name' => $assignee->name, 'status' => $locked->status]
            );

            return $locked->fresh(['user:id,name,phone', 'assignee:id,name', 'booking:id,booking_number']);
        });
    }

    public function updateStatus(SupportTicket $ticket, User $actor, string $status, ?string $note = null): SupportTicket
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Invalid ticket status.']);
        }

        return DB::transaction(function () use ($ticket, $actor, $status, $note): SupportTicket {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $updates = ['status' => $status];
            if ($status === 'resolved') {
                $updates['resolved_by'] = $actor->id;
                $updates['resolved_at'] = now();
                if ($note !== null && trim($note) !== '') {
                    $updates['resolution_notes'] = trim($note);
                }
            } elseif ($status === 'closed') {
                $updates['closed_at'] = now();
            } elseif ($status === 'open') {
                $updates['closed_at'] = null;
            }

            $locked->update($updates);

            $hist = SupportTicketStatusHistory::query()->create([
                'support_ticket_id' => $locked->id,
                'actor_id' => $actor->id,
                'from_status' => $from,
                'to_status' => $status,
                'note' => $note ? trim($note) : "Status updated to {$status}",
                'created_at' => now(),
            ]);

            $this->notifyUser(
                recipientId: $locked->user_id,
                title: "Ticket {$locked->ticket_number} Status Updated",
                message: "Your support ticket status is now: ".str_replace('_', ' ', $status).'.',
                sender: $actor,
                idempotencyKey: "sup_status:{$locked->id}:{$status}:{$hist->id}"
            );

            $this->activityLogger->log(
                action: 'support.status_changed',
                summary: "Ticket {$locked->ticket_number} status {$from} -> {$status}",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => $from],
                newValues: ['status' => $status]
            );

            return $locked->fresh(['user:id,name,phone', 'assignee:id,name', 'statusHistories.actor:id,name']);
        });
    }

    public function updatePriority(SupportTicket $ticket, User $actor, string $priority): SupportTicket
    {
        if (! in_array($priority, self::PRIORITIES, true)) {
            throw ValidationException::withMessages(['priority' => 'Invalid ticket priority.']);
        }

        $old = $ticket->priority;
        $ticket->update(['priority' => $priority]);

        $this->activityLogger->log(
            action: 'support.priority_changed',
            summary: "Ticket {$ticket->ticket_number} priority {$old} -> {$priority}",
            actor: $actor,
            subject: $ticket,
            oldValues: ['status' => $old],
            newValues: ['status' => $priority]
        );

        return $ticket->fresh();
    }

    public function escalateTicket(SupportTicket $ticket, User $actor, string $reason): SupportTicket
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['reason' => 'Escalation reason is required.']);
        }

        return DB::transaction(function () use ($ticket, $actor, $trimmed): SupportTicket {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'is_escalated' => true,
                'escalation_reason' => $trimmed,
                'escalated_by' => $actor->id,
                'escalated_at' => now(),
                'priority' => 'urgent',
            ]);

            $hist = SupportTicketStatusHistory::query()->create([
                'support_ticket_id' => $locked->id,
                'actor_id' => $actor->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'note' => "Escalated: {$trimmed}",
                'created_at' => now(),
            ]);

            $this->notifyUser(
                recipientId: $locked->user_id,
                title: "Ticket {$locked->ticket_number} Escalated",
                message: 'Your support ticket has been escalated to our senior support team.',
                sender: $actor,
                idempotencyKey: "sup_escalate:{$locked->id}:{$hist->id}"
            );

            $this->activityLogger->log(
                action: 'support.ticket_escalated',
                summary: "Escalated ticket {$locked->ticket_number}",
                actor: $actor,
                subject: $locked,
                newValues: ['reason' => $trimmed, 'status' => 'urgent']
            );

            return $locked->fresh(['escalatedBy:id,name', 'statusHistories.actor:id,name']);
        });
    }

    public function streamAttachment(User $actor, int $attachmentId, bool $download = false): StreamedResponse
    {
        $attachment = SupportTicketAttachment::query()->with('ticket')->findOrFail($attachmentId);
        $ticket = $attachment->ticket;

        $isAdminViewer = $actor->hasAnyRole(['super_admin', 'admin']) || $actor->can('support.view') || $actor->can('support.manage');
        $isOwner = $ticket && (int) $ticket->user_id === (int) $actor->id;

        abort_unless($isAdminViewer || $isOwner, 403, 'Unauthorized attachment access.');

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->file_path), 404, 'Attachment file not found.');

        return $download
            ? $disk->download($attachment->file_path, $attachment->original_name)
            : $disk->response($attachment->file_path, $attachment->original_name);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateAdminTickets(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = SupportTicket::query()
            ->with(['user:id,name,phone', 'assignee:id,name', 'booking:id,booking_number'])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$search}%"));
            });
        }

        if (($status = trim((string) ($filters['status'] ?? ''))) !== '') {
            $query->where('status', $status);
        }

        if (($priority = trim((string) ($filters['priority'] ?? ''))) !== '') {
            $query->where('priority', $priority);
        }

        if (($category = trim((string) ($filters['category'] ?? ''))) !== '') {
            $query->where('category', $category);
        }

        if (! empty($filters['assigned_to'])) {
            $query->where('assigned_to', (int) $filters['assigned_to']);
        }

        if (($userType = trim((string) ($filters['user_type'] ?? ''))) !== '') {
            $query->where('user_type', $userType);
        }

        if (! empty($filters['escalated_only'])) {
            $query->where('is_escalated', true);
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
    public function getAnalytics(): array
    {
        $openStatuses = ['open', 'in_progress', 'waiting_for_user', 'waiting_for_admin'];

        $total = SupportTicket::query()->count();
        $open = SupportTicket::query()->whereIn('status', $openStatuses)->count();
        $unassigned = SupportTicket::query()->whereIn('status', $openStatuses)->whereNull('assigned_to')->count();
        $urgent = SupportTicket::query()->whereIn('status', $openStatuses)->where('priority', 'urgent')->count();
        $resolved = SupportTicket::query()->whereIn('status', ['resolved', 'closed'])->count();
        $escalated = SupportTicket::query()->where('is_escalated', true)->count();

        $resolvedTickets = SupportTicket::query()
            ->whereNotNull('resolved_at')
            ->get(['created_at', 'resolved_at']);

        $avgResolutionHours = null;
        if ($resolvedTickets->isNotEmpty()) {
            $totalMinutes = $resolvedTickets->sum(fn (SupportTicket $t) => $t->created_at->diffInMinutes($t->resolved_at));
            $avgResolutionHours = round(($totalMinutes / $resolvedTickets->count()) / 60, 1);
        }

        $byCategory = SupportTicket::query()
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->all();

        return [
            'total_tickets' => $total,
            'open_tickets' => $open,
            'unassigned_tickets' => $unassigned,
            'urgent_tickets' => $urgent,
            'resolved_tickets' => $resolved,
            'escalated_tickets' => $escalated,
            'avg_resolution_hours' => $avgResolutionHours,
            'by_category' => $byCategory,
        ];
    }

    /**
     * @param  list<UploadedFile>  $attachments
     */
    protected function storeAttachments(SupportTicket $ticket, SupportTicketMessage $message, User $uploader, array $attachments): void
    {
        foreach ($attachments as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $mime = (string) $file->getMimeType();
            $ext = strtolower($file->getClientOriginalExtension());
            $size = (int) $file->getSize();

            if (! in_array($mime, self::ALLOWED_MIME, true) || ! in_array($ext, self::ALLOWED_EXT, true)) {
                throw ValidationException::withMessages([
                    'attachments' => 'Attachments must be JPG, PNG, WEBP, or PDF files.',
                ]);
            }

            if ($size > 5 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'attachments' => 'Each attachment must not exceed 5 MB.',
                ]);
            }

            $path = $file->store("support_attachments/{$ticket->id}", 'local');

            SupportTicketAttachment::query()->create([
                'support_ticket_id' => $ticket->id,
                'message_id' => $message->id,
                'uploaded_by' => $uploader->id,
                'disk' => 'local',
                'file_path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'mime_type' => $mime,
                'size_bytes' => $size,
                'created_at' => now(),
            ]);
        }
    }

    protected function notifyUser(int $recipientId, string $title, string $message, User $sender, string $idempotencyKey): void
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
                sender: $sender
            );
        } catch (\Throwable) {
            // Never block ticket transaction if recipient role isn't customer/mistri.
        }
    }

    protected function generateTicketNumber(): string
    {
        do {
            $candidate = sprintf('SUP-%s-%s', now()->format('Ymd'), strtoupper(Str::random(6)));
        } while (SupportTicket::query()->where('ticket_number', $candidate)->exists());

        return $candidate;
    }
}
