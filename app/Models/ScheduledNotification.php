<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledNotification extends Model
{
    protected $fillable = [
        'title',
        'message',
        'image_path',
        'notification_type',
        'action_url',
        'channel',
        'target_audience',
        'target_app',
        'recipient_ids',
        'target_device_id',
        'template_id',
        'created_by',
        'scheduled_for',
        'status',
        'batch_key',
        'idempotency_key',
        'sent_count',
        'failed_count',
        'error_message',
        'processed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'recipient_ids' => 'array',
            'scheduled_for' => 'datetime',
            'processed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function targetDevice(): BelongsTo
    {
        return $this->belongsTo(UserDevice::class, 'target_device_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
