<?php

namespace App\Services\Booking;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\Skill;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AvailableMistriService
{
    private const TIMEZONE = 'Asia/Kolkata';

    /**
     * Build the strict eligibility query for Mistris qualified to perform $service.
     *
     * Rules enforced:
     * 1. User account is active (not suspended/blocked) and holds the `mistri` role.
     * 2. Mistri profile is verified (`verification_status = verified`).
     * 3. Mistri is currently available (`is_available = true`).
     * 4. Mistri has active Main Category association (`mistri_categories.is_active = true`).
     * 5. If subcategory/service-specific skills exist, Mistri has the matching active Skill (`mistri_skills`).
     * 6. Mistri serves at least one active ServiceArea in an active City (matching `$cityFilter` / `$serviceAreaId` if provided).
     * 7. If `$scheduledDate` / `$scheduledTime` are provided, Mistri is not on leave, matches availability slots (if configured), and has no overlapping active booking.
     *
     * @return Builder<MistriProfile>
     */
    public function eligibleQuery(
        Service $service,
        ?string $cityFilter = null,
        ?int $serviceAreaId = null,
        ?string $scheduledDate = null,
        ?string $scheduledTime = null,
    ): Builder {
        $service->loadMissing(['category', 'subcategory']);

        if (! $service->is_active || ! $service->category?->is_active) {
            return MistriProfile::query()->whereRaw('1 = 0');
        }

        if ($service->subcategory_id !== null && ! $service->subcategory?->is_active) {
            return MistriProfile::query()->whereRaw('1 = 0');
        }

        $matchingSkillIds = $this->resolveRequiredSkillIds($service);

        return MistriProfile::query()
            ->where('mistri_profiles.verification_status', MistriVerificationStatus::Verified->value)
            ->where('mistri_profiles.is_available', true)
            ->whereHas('user', fn ($u) => $u
                ->where('users.status', UserStatus::Active->value)
                ->whereHas('roles', fn ($r) => $r->where('name', 'mistri')))
            ->whereHas('categories', fn ($c) => $c
                ->where('service_categories.id', $service->category_id)
                ->where('mistri_categories.is_active', true))
            ->when($matchingSkillIds->isNotEmpty(), function ($q) use ($matchingSkillIds): void {
                $q->whereHas('skills', fn ($s) => $s
                    ->whereIn('skills.id', $matchingSkillIds)
                    ->where('skills.is_active', true));
            })
            ->whereHas('serviceAreas', function ($sa) use ($cityFilter, $serviceAreaId): void {
                $sa->where('service_areas.is_active', true)
                    ->when($serviceAreaId !== null && $serviceAreaId > 0, fn ($q) => $q->where('service_areas.id', $serviceAreaId))
                    ->whereHas('city', function ($c) use ($cityFilter): void {
                        $c->where('cities.is_active', true);
                        if ($cityFilter !== null && trim($cityFilter) !== '') {
                            $cityName = trim(explode(',', $cityFilter)[0]);
                            $c->whereRaw('LOWER(cities.name) = ?', [strtolower($cityName)]);
                        }
                    });
            })
            ->when($scheduledDate !== null && trim($scheduledDate) !== '', function ($q) use ($scheduledDate, $scheduledTime): void {
                $dateStr = CarbonImmutable::parse($scheduledDate, self::TIMEZONE)->toDateString();

                $q->whereDoesntHave('unavailableDates', fn ($u) => $u
                    ->where('start_date', '<=', $dateStr)
                    ->where('end_date', '>=', $dateStr));

                if ($scheduledTime !== null && trim($scheduledTime) !== '') {
                    $dayOfWeek = CarbonImmutable::parse($dateStr, self::TIMEZONE)->dayOfWeek;
                    $timeStr = CarbonImmutable::parse($scheduledTime, self::TIMEZONE)->format('H:i:s');

                    $q->where(function ($availQ) use ($dayOfWeek, $timeStr): void {
                        $availQ->whereDoesntHave('availabilities')
                            ->orWhereHas('availabilities', fn ($slotQ) => $slotQ
                                ->where('day_of_week', $dayOfWeek)
                                ->where('is_active', true)
                                ->where('start_time', '<=', $timeStr)
                                ->where('end_time', '>=', $timeStr));
                    });

                    $activeStatuses = [
                        BookingStatus::Pending->value,
                        BookingStatus::Accepted->value,
                        BookingStatus::Confirmed->value,
                        BookingStatus::InProgress->value,
                    ];

                    $q->whereDoesntHave('user.mistriBookings', fn ($b) => $b
                        ->whereDate('scheduled_date', $dateStr)
                        ->where('scheduled_time', $timeStr)
                        ->whereIn('status', $activeStatuses));
                }
            });
    }

    /**
     * Paginate eligible Mistris with filter and sort options for public listing & APIs.
     *
     * @param  array{
     *     city?: ?string,
     *     service_area_id?: ?int,
     *     min_rating?: ?float,
     *     min_experience?: ?int,
     *     available_only?: ?bool,
     *     sort?: ?string,
     *     latitude?: ?float,
     *     longitude?: ?float,
     * }  $filters
     */
    public function paginateForService(Service $service, array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $query = $this->eligibleQuery(
            $service,
            $filters['city'] ?? null,
            $filters['service_area_id'] ?? null,
        )->with([
            'user:id,name,avatar_path,status',
            'serviceAreas' => fn ($q) => $q->where('service_areas.is_active', true)->with('city:id,name,state'),
            'skills' => fn ($q) => $q->where('skills.is_active', true),
            'servicePrices' => fn ($q) => $q->where('service_id', $service->id)->where('is_active', true),
        ])->withMin(
            ['servicePrices as configured_service_price' => fn ($q) => $q->where('service_id', $service->id)->where('is_active', true)],
            'price'
        );

        if (isset($filters['min_rating']) && (float) $filters['min_rating'] > 0) {
            $query->where('mistri_profiles.avg_rating', '>=', (float) $filters['min_rating']);
        }

        if (isset($filters['min_experience']) && (int) $filters['min_experience'] > 0) {
            $query->where('mistri_profiles.experience_years', '>=', (int) $filters['min_experience']);
        }

        $sort = (string) ($filters['sort'] ?? 'recommended');
        match ($sort) {
            'highest_rated' => $query->orderByDesc('mistri_profiles.avg_rating')->orderByDesc('mistri_profiles.total_reviews'),
            'most_experienced' => $query->orderByDesc('mistri_profiles.experience_years')->orderByDesc('mistri_profiles.total_jobs_completed'),
            'lowest_price' => $query->orderByRaw('CASE WHEN configured_service_price IS NULL THEN 1 ELSE 0 END')
                ->orderBy('configured_service_price')
                ->orderByDesc('mistri_profiles.avg_rating'),
            'highest_price' => $query->orderByRaw('CASE WHEN configured_service_price IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('configured_service_price')
                ->orderByDesc('mistri_profiles.avg_rating'),
            default => $query->orderByDesc('mistri_profiles.avg_rating')
                ->orderByDesc('mistri_profiles.total_jobs_completed')
                ->orderByDesc('mistri_profiles.experience_years'),
        };

        $paginator = $query->paginate($perPage);

        $paginator->getCollection()->each(function (MistriProfile $profile): void {
            $priceRow = $profile->servicePrices->first();
            $profile->setAttribute('service_specific_price', $priceRow !== null ? (float) $priceRow->price : null);
        });

        $lat = isset($filters['latitude']) && is_numeric($filters['latitude']) ? (float) $filters['latitude'] : null;
        $lng = isset($filters['longitude']) && is_numeric($filters['longitude']) ? (float) $filters['longitude'] : null;

        if ($lat !== null && $lng !== null) {
            $paginator->getCollection()->each(function (MistriProfile $profile) use ($lat, $lng): void {
                if ($profile->current_latitude !== null && $profile->current_longitude !== null) {
                    $profile->setAttribute(
                        'distance_km',
                        $this->haversineKm($lat, $lng, (float) $profile->current_latitude, (float) $profile->current_longitude)
                    );
                }
            });
        }

        return $paginator;
    }

    public function startingAtPriceForService(Service $service, ?string $cityFilter = null, ?int $serviceAreaId = null): ?float
    {
        $eligibleIds = $this->eligibleQuery($service, $cityFilter, $serviceAreaId)->pluck('mistri_profiles.id');
        if ($eligibleIds->isEmpty()) {
            return null;
        }

        $min = MistriServicePrice::query()
            ->where('service_id', $service->id)
            ->where('is_active', true)
            ->where('price', '>', 0)
            ->whereIn('mistri_profile_id', $eligibleIds)
            ->min('price');

        return $min !== null ? (float) $min : null;
    }

    public function isMistriEligibleForService(
        MistriProfile $profile,
        Service $service,
        ?int $serviceAreaId = null,
        ?string $scheduledDate = null,
        ?string $scheduledTime = null,
    ): bool {
        return $this->eligibleQuery($service, null, $serviceAreaId, $scheduledDate, $scheduledTime)
            ->where('mistri_profiles.id', $profile->id)
            ->exists();
    }

    /**
     * Resolve public MistriProfile by provider_code slug (case-insensitive).
     */
    public function findPublicProfileBySlug(string $slug): MistriProfile
    {
        return MistriProfile::query()
            ->whereRaw('LOWER(provider_code) = ?', [strtolower(trim($slug))])
            ->where('verification_status', MistriVerificationStatus::Verified->value)
            ->whereHas('user', fn ($u) => $u->where('status', UserStatus::Active->value))
            ->with([
                'user:id,name,avatar_path,status',
                'categories' => fn ($q) => $q->where('service_categories.is_active', true)->where('mistri_categories.is_active', true),
                'skills' => fn ($q) => $q->where('skills.is_active', true)->with('category:id,name,slug'),
                'serviceAreas' => fn ($q) => $q->where('service_areas.is_active', true)->with('city:id,name,state'),
                'availabilities' => fn ($q) => $q->where('is_active', true)->orderBy('day_of_week')->orderBy('start_time'),
            ])
            ->firstOrFail();
    }

    /**
     * Resolve required Skill IDs for a Service when subcategory/service skills exist in the catalogue.
     *
     * @return Collection<int, int>
     */
    public function resolveRequiredSkillIds(Service $service): Collection
    {
        if ($service->subcategory_id !== null && $service->subcategory !== null) {
            $subName = mb_strtolower(trim($service->subcategory->name));
            $subSlug = $service->subcategory->slug;

            $subSkills = Skill::query()
                ->where('is_active', true)
                ->where(function ($q) use ($service, $subName, $subSlug): void {
                    $q->where('service_category_id', $service->subcategory_id)
                        ->orWhere(function ($catQ) use ($service, $subName, $subSlug): void {
                            $catQ->where('service_category_id', $service->category_id)
                                ->where(fn ($match) => $match
                                    ->whereRaw('LOWER(name) = ?', [$subName])
                                    ->orWhere('slug', $subSlug));
                        });
                })
                ->pluck('id');

            if ($subSkills->isNotEmpty()) {
                return $subSkills;
            }
        }

        return collect();
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return round($earthRadius * 2 * asin(min(1.0, sqrt($a))), 1);
    }
}
