<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ServiceCategory extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'description',
        'icon_path',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function skills(): HasMany
    {
        return $this->hasMany(Skill::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'category_id');
    }

    public function subcategoryServices(): HasMany
    {
        return $this->hasMany(Service::class, 'subcategory_id');
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(ServiceFaq::class, 'service_category_id')->orderBy('sort_order');
    }

    public function mistriProfiles(): BelongsToMany
    {
        return $this->belongsToMany(MistriProfile::class, 'mistri_categories')
            ->withPivot(['is_active'])
            ->withTimestamps();
    }

    public function imageUrl(): ?string
    {
        return app(\App\Services\Media\MediaStorageService::class)->publicUrl($this->icon_path);
    }
}
