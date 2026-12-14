<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CmsHomepageSection extends Model
{
    protected $fillable = [
        'section_key',
        'title',
        'subtitle',
        'badge_text',
        'cta_label',
        'cta_url',
        'secondary_cta_label',
        'secondary_cta_url',
        'image_path',
        'draft_payload',
        'published_payload',
        'status',
        'is_enabled',
        'display_order',
        'updated_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'draft_payload' => 'array',
            'published_payload' => 'array',
            'is_enabled' => 'boolean',
            'display_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
