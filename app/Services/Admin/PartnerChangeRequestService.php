<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\PartnerChangeRequest;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Notifications\PartnerApplicationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerChangeRequestService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function authorizeActor(User $actor): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || (! $actor->can('mistris.verify') && ! $actor->can('mistris.manage'))
        ) {
            throw new AuthorizationException('Unauthorized to review partner change requests.');
        }
    }

    /**
     * @param  array<string, mixed>|null  $currentPayload
     * @param  array<string, mixed>  $requestedPayload
     */
    public function submitRequest(
        MistriProfile $profile,
        string $requestType,
        ?int $targetId,
        ?array $currentPayload,
        array $requestedPayload,
    ): PartnerChangeRequest {
        return DB::transaction(function () use ($profile, $requestType, $targetId, $currentPayload, $requestedPayload): PartnerChangeRequest {
            $existing = PartnerChangeRequest::query()
                ->where('mistri_profile_id', $profile->id)
                ->where('request_type', $requestType)
                ->when($targetId !== null, fn ($q) => $q->where('target_id', $targetId), fn ($q) => $q->whereNull('target_id'))
                ->where('status', 'pending')
                ->first();

            if ($existing !== null) {
                $existing->update([
                    'current_payload' => $currentPayload,
                    'requested_payload' => $requestedPayload,
                ]);

                return $existing->fresh();
            }

            return PartnerChangeRequest::create([
                'mistri_profile_id' => $profile->id,
                'request_type' => $requestType,
                'target_id' => $targetId,
                'current_payload' => $currentPayload,
                'requested_payload' => $requestedPayload,
                'status' => 'pending',
            ]);
        });
    }

    public function approveRequest(User $actor, int $requestId): PartnerChangeRequest
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $requestId): PartnerChangeRequest {
            $req = PartnerChangeRequest::query()
                ->with('mistriProfile.user')
                ->lockForUpdate()
                ->findOrFail($requestId);

            if ($req->status !== 'pending') {
                throw ValidationException::withMessages([
                    'request' => 'This change request has already been reviewed.',
                ]);
            }

            $profile = $req->mistriProfile;
            $payload = $req->requested_payload ?? [];

            match ($req->request_type) {
                'category' => $this->applyCategory($profile, (int) $req->target_id),
                'skill' => $this->applySkill($profile, $actor, (int) $req->target_id, $payload),
                'service' => $this->applyService($profile, (int) $req->target_id, $payload),
                'price' => $this->applyPrice($profile, (int) $req->target_id, $payload),
                'area_add' => $this->applyAreaAdd($profile, (int) $req->target_id, $payload),
                'area_remove' => $this->applyAreaRemove($profile, (int) $req->target_id),
                default => throw ValidationException::withMessages(['request' => 'Unsupported request type.']),
            };

            $req->forceFill([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $this->activityLogger->log(
                action: 'partner.change_request_approved',
                summary: "Approved {$req->typeLabel()} for {$profile->provider_code}",
                actor: $actor,
                subject: $req,
                oldValues: $req->current_payload ?? [],
                newValues: array_merge($req->requested_payload ?? [], ['request_type' => $req->request_type, 'target_id' => $req->target_id]),
            );

            $itemLabel = $this->resolveItemLabel($req);
            $title = "{$req->typeLabel()} Approved";
            $message = $itemLabel !== null
                ? "Your {$req->typeLabel()} request for {$itemLabel} has been approved and is now active."
                : "Your {$req->typeLabel()} request has been approved and is now active.";

            if ($profile->user && ! $this->hasChangeRequestNotification($profile->user, $req->id, $title)) {
                $profile->user->notify(new PartnerApplicationNotification(
                    title: $title,
                    message: $message,
                    actionUrl: route('partner.dashboard'),
                    meta: [
                        'change_request_id' => $req->id,
                        'request_type' => $req->request_type,
                        'target_id' => $req->target_id,
                    ],
                ));
            }

            return $req->fresh(['mistriProfile', 'reviewer']);
        });
    }

    public function rejectRequest(User $actor, int $requestId, string $reason): PartnerChangeRequest
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'rejectionReason' => 'A rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use ($actor, $requestId, $trimmed): PartnerChangeRequest {
            $req = PartnerChangeRequest::query()
                ->with('mistriProfile.user')
                ->lockForUpdate()
                ->findOrFail($requestId);

            if ($req->status !== 'pending') {
                throw ValidationException::withMessages([
                    'request' => 'This change request has already been reviewed.',
                ]);
            }

            $req->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'rejection_reason' => Str::limit($trimmed, 500, ''),
            ])->save();

            $this->activityLogger->log(
                action: 'partner.change_request_rejected',
                summary: "Rejected {$req->typeLabel()} for {$req->mistriProfile->provider_code}",
                actor: $actor,
                subject: $req,
                newValues: ['request_type' => $req->request_type, 'target_id' => $req->target_id, 'reason' => $trimmed],
            );

            $itemLabel = $this->resolveItemLabel($req);
            $title = "{$req->typeLabel()} Rejected";
            $message = $itemLabel !== null
                ? "Your {$req->typeLabel()} request for {$itemLabel} was rejected: {$trimmed}"
                : "Your {$req->typeLabel()} request was rejected: {$trimmed}";

            if ($req->mistriProfile->user && ! $this->hasChangeRequestNotification($req->mistriProfile->user, $req->id, $title)) {
                $req->mistriProfile->user->notify(new PartnerApplicationNotification(
                    title: $title,
                    message: $message,
                    actionUrl: route('partner.dashboard'),
                    meta: [
                        'change_request_id' => $req->id,
                        'request_type' => $req->request_type,
                        'target_id' => $req->target_id,
                    ],
                ));
            }

            return $req->fresh(['mistriProfile', 'reviewer']);
        });
    }

    private function resolveItemLabel(PartnerChangeRequest $req): ?string
    {
        $payload = $req->requested_payload ?? [];
        foreach (['skill_name', 'service_name', 'category_name', 'area_name', 'name'] as $key) {
            if (! empty($payload[$key])) {
                return (string) $payload[$key];
            }
        }

        $targetId = (int) $req->target_id;
        if ($targetId <= 0) {
            return null;
        }

        return match ($req->request_type) {
            'skill' => Skill::query()->whereKey($targetId)->value('name'),
            'service', 'price' => Service::query()->whereKey($targetId)->value('name'),
            'category' => ServiceCategory::query()->whereKey($targetId)->value('name'),
            'area_add', 'area_remove' => ServiceArea::query()->whereKey($targetId)->value('name'),
            default => null,
        };
    }

    private function hasChangeRequestNotification(User $user, int $changeRequestId, string $title): bool
    {
        return $user->notifications()
            ->where('type', PartnerApplicationNotification::class)
            ->where('data->title', $title)
            ->where('data->meta->change_request_id', $changeRequestId)
            ->exists();
    }

    private function applyCategory(MistriProfile $profile, int $categoryId): void
    {
        $cat = ServiceCategory::query()->where('is_active', true)->findOrFail($categoryId);
        $profile->categories()->syncWithoutDetaching([$cat->id => ['is_active' => true]]);
        DB::table('mistri_categories')
            ->where('mistri_profile_id', $profile->id)
            ->where('service_category_id', $cat->id)
            ->update(['is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applySkill(MistriProfile $profile, User $actor, int $skillId, array $payload): void
    {
        $skill = Skill::query()->where('is_active', true)->findOrFail($skillId);
        $this->applyCategory($profile, (int) $skill->service_category_id);

        $level = (string) ($payload['proficiency_level'] ?? 'intermediate');
        $profile->skills()->syncWithoutDetaching([
            $skill->id => [
                'proficiency_level' => $level,
                'is_verified_claim' => true,
                'verification_status' => 'verified',
                'rejection_reason' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ],
        ]);

        DB::table('mistri_skills')
            ->where('mistri_profile_id', $profile->id)
            ->where('skill_id', $skill->id)
            ->update([
                'is_verified_claim' => true,
                'verification_status' => 'verified',
                'rejection_reason' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyService(MistriProfile $profile, int $serviceId, array $payload): void
    {
        $service = Service::query()->where('is_active', true)->findOrFail($serviceId);
        $this->applyCategory($profile, (int) $service->category_id);

        $pricingType = in_array($payload['pricing_type'] ?? '', ['fixed', 'quote_based', 'quote'], true)
            ? (string) $payload['pricing_type']
            : ($service->pricing_type ?? 'fixed');
        $price = in_array($pricingType, ['quote_based', 'quote'], true)
            ? 0.00
            : max(1.00, round((float) ($payload['price'] ?? $service->base_price ?? 0), 2));

        MistriServicePrice::updateOrCreate(
            ['mistri_profile_id' => $profile->id, 'service_id' => $service->id],
            ['price' => $price, 'pricing_type' => $pricingType, 'is_active' => true]
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyPrice(MistriProfile $profile, int $serviceId, array $payload): void
    {
        $service = Service::query()->where('is_active', true)->findOrFail($serviceId);
        $pricingType = in_array($payload['pricing_type'] ?? '', ['fixed', 'quote_based', 'quote'], true)
            ? (string) $payload['pricing_type']
            : 'fixed';
        $price = in_array($pricingType, ['quote_based', 'quote'], true)
            ? 0.00
            : max(1.00, round((float) ($payload['price'] ?? 0), 2));

        MistriServicePrice::updateOrCreate(
            ['mistri_profile_id' => $profile->id, 'service_id' => $service->id],
            ['price' => $price, 'pricing_type' => $pricingType, 'is_active' => true]
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyAreaAdd(MistriProfile $profile, int $areaId, array $payload): void
    {
        $area = ServiceArea::query()->where('is_active', true)->findOrFail($areaId);
        $radius = max(1, min(100, (int) ($payload['radius_km'] ?? $area->radius_km ?? 10)));
        $isPrimary = (bool) ($payload['is_primary'] ?? false);

        if ($isPrimary) {
            DB::table('mistri_service_areas')
                ->where('mistri_profile_id', $profile->id)
                ->update(['is_primary' => false]);
        }

        $profile->serviceAreas()->syncWithoutDetaching([
            $area->id => [
                'radius_km' => $radius,
                'is_primary' => $isPrimary,
            ],
        ]);
    }

    private function applyAreaRemove(MistriProfile $profile, int $areaId): void
    {
        $remaining = $profile->serviceAreas()->where('service_areas.id', '!=', $areaId)->count();
        if ($remaining === 0) {
            throw ValidationException::withMessages([
                'request' => 'Cannot remove the last service area of an active Partner.',
            ]);
        }

        $profile->serviceAreas()->detach($areaId);
    }
}
