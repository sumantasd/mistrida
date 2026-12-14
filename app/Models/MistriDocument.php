<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MistriDocument extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'mistri_profile_id',
        'document_type',
        'document_number_masked',
        'disk',
        'file_path',
        'preview_path',
        'original_name',
        'mime_type',
        'file_size',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * Never expose internal storage disk or path in serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'disk',
        'file_path',
        'preview_path',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function mistriProfile(): BelongsTo
    {
        return $this->belongsTo(MistriProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
