<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentWebhookLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'provider_key',
        'event_id',
        'event_type',
        'gateway_order_id',
        'payment_id',
        'signature_valid',
        'processing_status',
        'error_message',
        'processed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
