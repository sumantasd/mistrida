<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CmsMediaAsset extends Model
{
    protected $fillable = [
        'file_name',
        'disk',
        'file_path',
        'mime_type',
        'file_size',
        'alt_text',
        'caption',
        'folder',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): ?string
    {
        return app(\App\Services\Media\MediaStorageService::class)->publicUrl(
            $this->file_path,
            null,
            $this->disk ?: null
        );
    }
}
