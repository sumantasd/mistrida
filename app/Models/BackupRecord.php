<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupRecord extends Model
{
    protected $fillable = [
        'backup_number',
        'type',
        'trigger_source',
        'disk',
        'file_name',
        'file_path',
        'file_size',
        'checksum_sha256',
        'status',
        'is_verified',
        'verified_at',
        'duration_ms',
        'is_locked',
        'error_message',
        'metadata',
        'created_by',
    ];

    protected $hidden = [
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
            'duration_ms' => 'integer',
            'is_locked' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
