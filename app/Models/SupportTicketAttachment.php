<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportTicketAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'support_ticket_id',
        'message_id',
        'uploaded_by',
        'disk',
        'file_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'created_at',
    ];

    protected $hidden = [
        'disk',
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
