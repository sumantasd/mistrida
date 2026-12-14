<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionalBanner extends Model
{
    protected $fillable = [
        'title',
        'subtitle',
        'image_path',
        'mobile_image_path',
        'target_url',
        'cta_text',
        'display_position',
        'starts_at',
        'ends_at',
        'sort_order',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function imageUrl(): ?string
    {
        return app(\App\Services\Media\MediaStorageService::class)->publicUrl($this->image_path);
    }

    public function mobileImageUrl(): ?string
    {
        return app(\App\Services\Media\MediaStorageService::class)->publicUrl($this->mobile_image_path)
            ?? $this->imageUrl();
    }
}
