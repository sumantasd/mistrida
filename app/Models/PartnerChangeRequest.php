<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerChangeRequest extends Model
{
    protected $fillable = [
        'mistri_profile_id',
        'request_type',
        'target_id',
        'current_payload',
        'requested_payload',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'current_payload' => 'array',
            'requested_payload' => 'array',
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

    public function typeLabel(): string
    {
        return match ($this->request_type) {
            'category' => 'Category Addition',
            'service' => 'Service Addition',
            'skill' => 'Skill Addition',
            'price' => 'Price Change',
            'area_add' => 'Service Area Addition',
            'area_remove' => 'Service Area Removal',
            default => ucfirst(str_replace('_', ' ', (string) $this->request_type)),
        };
    }

    public function targetDisplayName(): string
    {
        $id = (int) $this->target_id;
        if ($id <= 0) {
            return 'Unspecified';
        }

        return match ($this->request_type) {
            'service', 'price' => Service::query()->find($id)?->name ?? "Unavailable Service (#{$id})",
            'category' => ServiceCategory::query()->find($id)?->name ?? "Unavailable Category (#{$id})",
            'skill' => Skill::query()->find($id)?->name ?? "Unavailable Skill (#{$id})",
            'area_add', 'area_remove' => ServiceArea::query()->find($id)?->name ?? "Unavailable Area (#{$id})",
            default => "#{$id}",
        };
    }
}
