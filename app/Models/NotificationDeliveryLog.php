<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDeliveryLog extends Model
{
    protected $fillable = [
        'notification_id',
        'booking_id',
        'template_id',
        'recipient_id',
        'user_device_id',
        'recipient_type',
        'target_audience',
        'target_app',
        'sender_id',
        'channel',
        'notification_type',
        'title',
        'message',
        'image_path',
        'action_url',
        'status',
        'provider_key',
        'provider_response',
        'error_message',
        'idempotency_key',
        'batch_key',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function userDevice(): BelongsTo
    {
        return $this->belongsTo(UserDevice::class, 'user_device_id');
    }

    public function imageUrl(): ?string
    {
        if (empty($this->image_path)) {
            return null;
        }

        return str_starts_with($this->image_path, 'http')
            ? $this->image_path
            : asset('storage/'.ltrim($this->image_path, '/'));
    }
}
