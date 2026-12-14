<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Service extends Model
{
    use SoftDeletes;

    public const PRICING_TYPES = [
        'fixed',
        'hourly',
        'inspection_based',
        'range',
    ];

    protected $fillable = [
        'category_id',
        'subcategory_id',
        'name',
        'slug',
        'short_description',
        'description',
        'pricing_type',
        'base_price',
        'min_price',
        'max_price',
        'inspection_fee',
        'estimated_duration_mins',
        'warranty_days',
        'image_path',
        'gallery_paths',
        'sort_order',
        'is_featured',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'inspection_fee' => 'decimal:2',
            'estimated_duration_mins' => 'integer',
            'warranty_days' => 'integer',
            'gallery_paths' => 'array',
            'sort_order' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'subcategory_id');
    }

    public function pricingHistories(): HasMany
    {
        return $this->hasMany(ServicePricingHistory::class)->latest('id');
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(ServiceAddon::class, 'service_addon_assignments')
            ->withPivot(['is_active'])
            ->withTimestamps();
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(ServiceFaq::class)->orderBy('sort_order');
    }

    public function imageUrl(): string
    {
        if ($this->image_path) {
            return app(\App\Services\Media\MediaStorageService::class)->publicUrl(
                $this->image_path,
                $this->category?->imageUrl() ?: asset('images/mistri-da-icon.png')
            ) ?? asset('images/mistri-da-icon.png');
        }

        if ($this->category && method_exists($this->category, 'imageUrl') && $this->category->imageUrl()) {
            return $this->category->imageUrl();
        }

        return asset('images/mistri-da-icon.png');
    }

    /**
     * @return list<string>
     */
    public function galleryUrls(): array
    {
        $urls = [$this->imageUrl()];
        $media = app(\App\Services\Media\MediaStorageService::class);

        foreach ($this->gallery_paths ?? [] as $path) {
            if (! is_string($path) || trim($path) === '') {
                continue;
            }
            $resolved = $media->publicUrl($path);
            if ($resolved && ! in_array($resolved, $urls, true)) {
                $urls[] = $resolved;
            }
        }

        return $urls;
    }
}
