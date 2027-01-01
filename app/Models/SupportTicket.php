<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    protected $fillable = [
        'ticket_number',
        'complaint_code',
        'is_safety_complaint',
        'user_id',
        'user_type',
        'booking_id',
        'reported_user_id',
        'reported_user_type',
        'assigned_to',
        'category',
        'priority',
        'status',
        'safety_status',
        'subject',
        'description',
        'is_escalated',
        'escalation_reason',
        'escalated_by',
        'escalated_at',
        'resolution_notes',
        'idempotency_key',
        'resolved_by',
        'resolved_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_safety_complaint' => 'boolean',
            'is_escalated' => 'boolean',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function safetyStatusLabel(): string
    {
        return match ($this->safety_status) {
            'pending' => 'Pending',
            'under_review' => 'Under Review',
            'additional_info_required' => 'Additional Information Required',
            'resolved' => 'Resolved',
            'rejected' => 'Rejected',
            default => ucfirst(str_replace('_', ' ', (string) ($this->safety_status ?? $this->status))),
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function escalatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalated_by');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }

    public function publicMessages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->where('is_internal', false)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class)->orderBy('id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(SupportTicketStatusHistory::class)->latest('id');
    }
}
