<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\City;
use App\Models\MistriAvailability;
use App\Models\MistriProfile;
use App\Models\MistriUnavailableDate;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MistriOperationsService
{
    public const PROFICIENCY_LEVELS = ['beginner', 'intermediate', 'expert'];

    private const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function authorizeAdmin(User $actor): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || ! $actor->can('mistris.manage')
        ) {
            throw new AuthorizationException('Unauthorized to manage Mistri operations.');
        }
    }

    public function paginateCategories(User $actor, string $search = '', string $statusFilter = '', int $perPage = 10): LengthAwarePaginator
    {
        $this->authorizeAdmin($actor);

        return ServiceCategory::query()
            ->withCount(['mistriProfiles', 'skills'])
            ->with(['mistriProfiles.user:id,name'])
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array{name: string, description?: ?string, sort_order?: int|string, is_active?: bool}  $data
     */
    public function saveCategory(User $actor, ?int $categoryId, array $data): ServiceCategory
    {
        $this->authorizeAdmin($actor);

        $name = trim((string) $data['name']);
        $slug = Str::slug($name);
        if ($slug === '') {
            throw ValidationException::withMessages(['name' => 'Category name must contain valid characters.']);
        }

        return DB::transaction(function () use ($actor, $categoryId, $data, $name, $slug): ServiceCategory {
            $duplicate = ServiceCategory::query()
                ->where('slug', $slug)
                ->when($categoryId !== null, fn ($q) => $q->where('id', '!=', $categoryId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name' => 'A service category with this name already exists.']);
            }

            if ($categoryId === null) {
                $category = ServiceCategory::create([
                    'name' => $name,
                    'slug' => $slug,
                    'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                    'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->activityLogger->log(
                    action: 'service_category.created',
                    summary: "Created service category [{$category->name}]",
                    actor: $actor,
                    subject: $category,
                    newValues: ['name' => $category->name, 'is_active' => $category->is_active],
                );

                return $category;
            }

            $category = ServiceCategory::query()->lockForUpdate()->findOrFail($categoryId);
            $oldName = $category->name;
            $category->forceFill([
                'name' => $name,
                'slug' => $slug,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            $this->activityLogger->log(
                action: 'service_category.updated',
                summary: "Updated service category [{$category->name}]",
                actor: $actor,
                subject: $category,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $category->name, 'is_active' => $category->is_active],
            );

            return $category;
        });
    }

    /**
     * @param  list<int|string>  $categoryIds
     */
    public function syncMistriCategories(User $actor, int $mistriProfileId, array $categoryIds, bool $isActive = true): MistriProfile
    {
        $this->authorizeAdmin($actor);

        $ids = array_values(array_unique(array_map('intval', $categoryIds)));
        if ($ids !== []) {
            $validCount = ServiceCategory::query()->whereIn('id', $ids)->count();
            if ($validCount !== count($ids)) {
                throw ValidationException::withMessages(['categoryIds' => 'One or more selected categories are invalid.']);
            }
        }

        return DB::transaction(function () use ($actor, $mistriProfileId, $ids, $isActive): MistriProfile {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($mistriProfileId);
            $syncData = [];
            foreach ($ids as $id) {
                $syncData[$id] = ['is_active' => $isActive];
            }

            $profile->categories()->sync($syncData);
            $profile->refresh()->load('categories');

            $this->activityLogger->log(
                action: 'mistri.categories_updated',
                summary: "Updated categories for Mistri ({$profile->provider_code})",
                actor: $actor,
                subject: $profile,
                newValues: ['notes' => 'Categories count: '.count($ids)],
            );

            return $profile;
        });
    }

    public function paginateSkills(User $actor, string $search = '', ?int $categoryId = null, int $perPage = 10): LengthAwarePaginator
    {
        $this->authorizeAdmin($actor);

        return Skill::query()
            ->with(['category:id,name'])
            ->withCount('mistriProfiles')
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->when($categoryId !== null && $categoryId > 0, fn ($q) => $q->where('service_category_id', $categoryId))
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array{service_category_id: int|string, name: string, description?: ?string, is_active?: bool}  $data
     */
    public function saveSkill(User $actor, ?int $skillId, array $data): Skill
    {
        $this->authorizeAdmin($actor);

        $name = trim((string) $data['name']);
        $slug = Str::slug($name);
        $category = ServiceCategory::query()->findOrFail((int) $data['service_category_id']);

        return DB::transaction(function () use ($actor, $skillId, $data, $name, $slug, $category): Skill {
            $duplicate = Skill::query()
                ->where('slug', $slug)
                ->when($skillId !== null, fn ($q) => $q->where('id', '!=', $skillId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name' => 'A skill with this name already exists.']);
            }

            if ($skillId === null) {
                $skill = Skill::create([
                    'service_category_id' => $category->id,
                    'name' => $name,
                    'slug' => $slug,
                    'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->activityLogger->log(
                    action: 'skill.created',
                    summary: "Created skill [{$skill->name}]",
                    actor: $actor,
                    subject: $skill,
                    newValues: ['name' => $skill->name],
                );

                return $skill;
            }

            $skill = Skill::query()->lockForUpdate()->findOrFail($skillId);
            $skill->forceFill([
                'service_category_id' => $category->id,
                'name' => $name,
                'slug' => $slug,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            $this->activityLogger->log(
                action: 'skill.updated',
                summary: "Updated skill [{$skill->name}]",
                actor: $actor,
                subject: $skill,
                newValues: ['name' => $skill->name],
            );

            return $skill;
        });
    }

    public function assignSkillToMistri(
        User $actor,
        int $mistriProfileId,
        int $skillId,
        string $proficiencyLevel = 'intermediate',
        int $experienceYears = 0,
        bool $isVerifiedClaim = false,
    ): MistriProfile {
        $this->authorizeAdmin($actor);

        if (! in_array($proficiencyLevel, self::PROFICIENCY_LEVELS, true)) {
            throw ValidationException::withMessages(['proficiencyLevel' => 'Invalid proficiency level.']);
        }

        return DB::transaction(function () use ($actor, $mistriProfileId, $skillId, $proficiencyLevel, $experienceYears, $isVerifiedClaim): MistriProfile {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($mistriProfileId);
            $skill = Skill::query()->findOrFail($skillId);

            $hasCategory = $profile->categories()
                ->where('service_categories.id', $skill->service_category_id)
                ->exists();

            if (! $hasCategory) {
                throw ValidationException::withMessages([
                    'skillId' => 'Mistri must be assigned to the skill\'s service category before assigning this skill.',
                ]);
            }

            $profile->skills()->syncWithoutDetaching([
                $skill->id => [
                    'proficiency_level' => $proficiencyLevel,
                    'experience_years' => max(0, $experienceYears),
                    'is_verified_claim' => $isVerifiedClaim,
                ],
            ]);

            $profile->skills()->updateExistingPivot($skill->id, [
                'proficiency_level' => $proficiencyLevel,
                'experience_years' => max(0, $experienceYears),
                'is_verified_claim' => $isVerifiedClaim,
            ]);

            $this->activityLogger->log(
                action: 'mistri.skill_assigned',
                summary: "Assigned skill [{$skill->name}] to {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
                newValues: ['name' => $skill->name, 'experience_years' => $experienceYears],
            );

            return $profile->refresh()->load('skills.category');
        });
    }

    public function removeSkillFromMistri(User $actor, int $mistriProfileId, int $skillId): void
    {
        $this->authorizeAdmin($actor);

        DB::transaction(function () use ($actor, $mistriProfileId, $skillId): void {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($mistriProfileId);
            $profile->skills()->detach($skillId);

            $this->activityLogger->log(
                action: 'mistri.skill_removed',
                summary: "Removed skill #{$skillId} from {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
            );
        });
    }

    public function addAvailabilitySlot(
        MistriProfile $profile,
        int $dayOfWeek,
        string $startTime,
        string $endTime,
        bool $isActive = true,
        ?User $adminActor = null,
    ): MistriAvailability {
        if ($adminActor !== null) {
            $this->authorizeAdmin($adminActor);
        }

        if ($dayOfWeek < 0 || $dayOfWeek > 6) {
            throw ValidationException::withMessages(['dayOfWeek' => 'Day of week must be between 0 (Sunday) and 6 (Saturday).']);
        }

        $startNorm = CarbonImmutable::parse($startTime, self::TIMEZONE)->format('H:i:s');
        $endNorm = CarbonImmutable::parse($endTime, self::TIMEZONE)->format('H:i:s');

        if ($startNorm >= $endNorm) {
            throw ValidationException::withMessages(['endTime' => 'End time must be after start time.']);
        }

        return DB::transaction(function () use ($profile, $dayOfWeek, $startNorm, $endNorm, $isActive, $adminActor): MistriAvailability {
            $overlap = MistriAvailability::query()
                ->where('mistri_profile_id', $profile->id)
                ->where('day_of_week', $dayOfWeek)
                ->where('start_time', '<', $endNorm)
                ->where('end_time', '>', $startNorm)
                ->lockForUpdate()
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages(['startTime' => 'This time slot overlaps an existing slot on the same day.']);
            }

            $slot = MistriAvailability::create([
                'mistri_profile_id' => $profile->id,
                'day_of_week' => $dayOfWeek,
                'start_time' => $startNorm,
                'end_time' => $endNorm,
                'is_active' => $isActive,
            ]);

            if ($adminActor !== null) {
                $this->activityLogger->log(
                    action: 'mistri.availability_updated',
                    summary: "Added availability slot for {$profile->provider_code}",
                    actor: $adminActor,
                    subject: $profile,
                    newValues: ['notes' => MistriAvailability::DAYS[$dayOfWeek]." {$startNorm}-{$endNorm}"],
                );
            }

            return $slot;
        });
    }

    public function toggleAvailabilitySlot(MistriProfile $profile, int $slotId, ?User $adminActor = null): MistriAvailability
    {
        if ($adminActor !== null) {
            $this->authorizeAdmin($adminActor);
        }

        $slot = MistriAvailability::query()
            ->where('mistri_profile_id', $profile->id)
            ->findOrFail($slotId);

        $slot->forceFill(['is_active' => ! $slot->is_active])->save();

        if ($adminActor !== null) {
            $this->activityLogger->log(
                action: 'mistri.availability_updated',
                summary: "Toggled availability slot #{$slot->id} for {$profile->provider_code}",
                actor: $adminActor,
                subject: $profile,
                newValues: ['is_active' => $slot->is_active],
            );
        }

        return $slot;
    }

    public function deleteAvailabilitySlot(MistriProfile $profile, int $slotId, ?User $adminActor = null): void
    {
        if ($adminActor !== null) {
            $this->authorizeAdmin($adminActor);
        }

        MistriAvailability::query()
            ->where('mistri_profile_id', $profile->id)
            ->findOrFail($slotId)
            ->delete();
    }

    public function addUnavailableDateRange(
        MistriProfile $profile,
        string $startDate,
        string $endDate,
        ?string $reason = null,
        ?User $adminActor = null,
    ): MistriUnavailableDate {
        if ($adminActor !== null) {
            $this->authorizeAdmin($adminActor);
        }

        $start = CarbonImmutable::parse($startDate, self::TIMEZONE)->startOfDay();
        $end = CarbonImmutable::parse($endDate, self::TIMEZONE)->startOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['endDate' => 'End date must be on or after start date.']);
        }

        $leave = MistriUnavailableDate::create([
            'mistri_profile_id' => $profile->id,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'reason' => $reason !== null && trim($reason) !== '' ? Str::limit(trim($reason), 255, '') : null,
        ]);

        if ($adminActor !== null) {
            $this->activityLogger->log(
                action: 'mistri.unavailable_dates_updated',
                summary: "Added unavailable dates for {$profile->provider_code}",
                actor: $adminActor,
                subject: $profile,
                newValues: ['notes' => "{$start->toDateString()} to {$end->toDateString()}"],
            );
        }

        return $leave;
    }

    public function deleteUnavailableDateRange(MistriProfile $profile, int $leaveId, ?User $adminActor = null): void
    {
        if ($adminActor !== null) {
            $this->authorizeAdmin($adminActor);
        }

        MistriUnavailableDate::query()
            ->where('mistri_profile_id', $profile->id)
            ->findOrFail($leaveId)
            ->delete();
    }

    public function paginateServiceAreas(User $actor, string $search = '', ?int $cityId = null, int $perPage = 10): LengthAwarePaginator
    {
        $this->authorizeAdmin($actor);

        return ServiceArea::query()
            ->with(['city:id,name,district,state'])
            ->withCount('mistriProfiles')
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%')
                ->orWhere('pincode', 'like', '%'.trim($search).'%'))
            ->when($cityId !== null && $cityId > 0, fn ($q) => $q->where('city_id', $cityId))
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array{city_name: string, district?: ?string, state: string, area_name: string, pincode?: ?string, radius_km?: float|int|string}  $data
     */
    public function createCityAndArea(User $actor, array $data): ServiceArea
    {
        $this->authorizeAdmin($actor);

        $cityName = trim((string) $data['city_name']);
        $state = trim((string) $data['state']);
        $citySlug = Str::slug("{$cityName}-{$state}");

        return DB::transaction(function () use ($actor, $data, $cityName, $state, $citySlug): ServiceArea {
            $city = City::firstOrCreate(
                ['slug' => $citySlug],
                [
                    'name' => $cityName,
                    'district' => isset($data['district']) && trim((string) $data['district']) !== '' ? trim((string) $data['district']) : null,
                    'state' => $state,
                    'is_active' => true,
                ]
            );

            $area = ServiceArea::create([
                'city_id' => $city->id,
                'name' => trim((string) $data['area_name']),
                'pincode' => isset($data['pincode']) && trim((string) $data['pincode']) !== '' ? trim((string) $data['pincode']) : null,
                'radius_km' => max(1, (float) ($data['radius_km'] ?? 5)),
                'is_active' => true,
            ]);

            $this->activityLogger->log(
                action: 'service_area.created',
                summary: "Created service area [{$area->name}, {$city->name}]",
                actor: $actor,
                subject: $area,
                newValues: ['name' => $area->name],
            );

            return $area;
        });
    }

    public function assignServiceAreaToMistri(
        User $actor,
        int $mistriProfileId,
        int $serviceAreaId,
        ?float $radiusKm = null,
        bool $isPrimary = false,
    ): MistriProfile {
        $this->authorizeAdmin($actor);

        return DB::transaction(function () use ($actor, $mistriProfileId, $serviceAreaId, $radiusKm, $isPrimary): MistriProfile {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($mistriProfileId);
            $area = ServiceArea::query()->findOrFail($serviceAreaId);

            if ($isPrimary) {
                DB::table('mistri_service_areas')
                    ->where('mistri_profile_id', $profile->id)
                    ->update(['is_primary' => false]);
            }

            $pivotData = [
                'radius_km' => $radiusKm !== null ? max(1, $radiusKm) : null,
                'is_primary' => $isPrimary,
            ];

            $profile->serviceAreas()->syncWithoutDetaching([$area->id => $pivotData]);
            $profile->serviceAreas()->updateExistingPivot($area->id, $pivotData);

            $this->activityLogger->log(
                action: 'mistri.service_area_updated',
                summary: "Assigned service area [{$area->name}] to {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
                newValues: ['service_area_summary' => $area->name],
            );

            return $profile->refresh()->load('serviceAreas.city');
        });
    }

    public function removeServiceAreaFromMistri(User $actor, int $mistriProfileId, int $serviceAreaId): void
    {
        $this->authorizeAdmin($actor);

        DB::transaction(function () use ($actor, $mistriProfileId, $serviceAreaId): void {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($mistriProfileId);
            $profile->serviceAreas()->detach($serviceAreaId);

            $this->activityLogger->log(
                action: 'mistri.service_area_removed',
                summary: "Removed service area #{$serviceAreaId} from {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
            );
        });
    }
}
