<?php

namespace App\Services\Admin;

use App\Models\Booking;
use App\Models\City;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\Location\LocationResolutionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LocationManagementService
{
    public function __construct(
        protected ActivityLogger $activityLogger
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateCities(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = City::query()
            ->withCount('serviceAreas')
            ->orderBy('state')
            ->orderBy('name');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%")
                    ->orWhere('state', 'like', "%{$search}%");
            });
        }

        if (($state = trim((string) ($filters['state'] ?? ''))) !== '') {
            $query->where('state', $state);
        }

        if (($district = trim((string) ($filters['district'] ?? ''))) !== '') {
            $query->where('district', $district);
        }

        if (($status = (string) ($filters['status'] ?? '')) !== '') {
            $query->where('is_active', $status === 'active');
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCity(array $data, User $actor, ?City $city = null): City
    {
        $name = trim((string) $data['name']);
        $district = isset($data['district']) && trim((string) $data['district']) !== '' ? trim((string) $data['district']) : null;
        $state = trim((string) $data['state']);
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        $duplicate = City::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->whereRaw('LOWER(state) = ?', [mb_strtolower($state)])
            ->when($city !== null, fn ($q) => $q->whereKeyNot($city->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => "City '{$name}' already exists in {$state}.",
            ]);
        }

        $slugBase = Str::slug("{$name}-{$state}");
        $slug = $slugBase;
        $counter = 1;
        while (City::query()->where('slug', $slug)->when($city !== null, fn ($q) => $q->whereKeyNot($city->id))->exists()) {
            $slug = "{$slugBase}-{$counter}";
            $counter++;
        }

        return DB::transaction(function () use ($city, $name, $district, $state, $slug, $isActive, $actor): City {
            if ($city === null) {
                $created = City::query()->create([
                    'name' => $name,
                    'district' => $district,
                    'state' => $state,
                    'slug' => $slug,
                    'is_active' => $isActive,
                ]);

                $this->activityLogger->log(
                    action: 'location.city_created',
                    summary: "Created city {$created->name}, {$created->state}",
                    actor: $actor,
                    subject: $created,
                    newValues: ['name' => $created->name, 'is_active' => $created->is_active]
                );

                return $created;
            }

            $oldName = $city->name;
            $city->update([
                'name' => $name,
                'district' => $district,
                'state' => $state,
                'slug' => $slug,
                'is_active' => $isActive,
            ]);

            $this->activityLogger->log(
                action: 'location.city_updated',
                summary: "Updated city {$city->name}, {$city->state}",
                actor: $actor,
                subject: $city,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $city->name, 'is_active' => $city->is_active]
            );

            return $city->fresh();
        });
    }

    public function toggleCityStatus(City $city, User $actor): City
    {
        $old = $city->is_active;
        $city->update(['is_active' => ! $old]);

        $this->activityLogger->log(
            action: 'location.city_status_changed',
            summary: ($city->is_active ? 'Activated' : 'Deactivated')." city {$city->name}",
            actor: $actor,
            subject: $city,
            oldValues: ['is_active' => $old],
            newValues: ['is_active' => $city->is_active]
        );

        return $city->fresh();
    }

    public function deleteCity(City $city, User $actor): void
    {
        if ($city->serviceAreas()->exists()) {
            throw ValidationException::withMessages([
                'city' => 'Cannot delete this city because it has associated service areas. Remove or reassign service areas first.',
            ]);
        }

        $name = $city->name;
        $city->delete();

        $this->activityLogger->log(
            action: 'location.city_deleted',
            summary: "Deleted city {$name}",
            actor: $actor,
            oldValues: ['name' => $name]
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateServiceAreas(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ServiceArea::query()
            ->with('city:id,name,district,state,is_active')
            ->withCount('mistriProfiles')
            ->orderBy('name');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('pincode', 'like', "%{$search}%")
                    ->orWhereHas('city', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('state', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['city_id'])) {
            $query->where('city_id', (int) $filters['city_id']);
        }

        if (($status = (string) ($filters['status'] ?? '')) !== '') {
            $query->where('is_active', $status === 'active');
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveServiceArea(array $data, User $actor, ?ServiceArea $area = null): ServiceArea
    {
        $cityId = (int) $data['city_id'];
        $name = trim((string) $data['name']);
        $pincode = isset($data['pincode']) && trim((string) $data['pincode']) !== '' ? trim((string) $data['pincode']) : null;
        $rawLat = $data['latitude'] ?? null;
        $rawLng = $data['longitude'] ?? null;
        $hasLat = $rawLat !== null && trim((string) $rawLat) !== '';
        $hasLng = $rawLng !== null && trim((string) $rawLng) !== '';

        if ($hasLat xor $hasLng) {
            throw ValidationException::withMessages([
                $hasLat ? 'longitude' : 'latitude' => 'Both latitude and longitude must be provided together.',
            ]);
        }

        $latitude = null;
        $longitude = null;
        if ($hasLat && $hasLng) {
            $validatedCoords = app(LocationResolutionService::class)->validateCoordinates($rawLat, $rawLng);
            $latitude = $validatedCoords['latitude'];
            $longitude = $validatedCoords['longitude'];
        }

        $rawRadius = $data['radius_km'] ?? 5.00;
        if (! is_numeric($rawRadius) || (float) $rawRadius <= 0 || (float) $rawRadius > 100) {
            throw ValidationException::withMessages([
                'radius_km' => 'Service radius must be greater than 0 and at most 100 km.',
            ]);
        }
        $radiusKm = round((float) $rawRadius, 2);
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        $duplicate = ServiceArea::query()
            ->where('city_id', $cityId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($area !== null, fn ($q) => $q->whereKeyNot($area->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => "Service area '{$name}' already exists in this city.",
            ]);
        }

        return DB::transaction(function () use ($area, $cityId, $name, $pincode, $latitude, $longitude, $radiusKm, $isActive, $actor): ServiceArea {
            $payload = [
                'city_id' => $cityId,
                'name' => $name,
                'pincode' => $pincode,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'radius_km' => $radiusKm,
                'is_active' => $isActive,
            ];

            if ($area === null) {
                $created = ServiceArea::query()->create($payload);

                $this->activityLogger->log(
                    action: 'location.area_created',
                    summary: "Created service area {$created->name}",
                    actor: $actor,
                    subject: $created,
                    newValues: ['name' => $created->name, 'is_active' => $created->is_active]
                );

                return $created->load('city');
            }

            $oldName = $area->name;
            $area->update($payload);

            $this->activityLogger->log(
                action: 'location.area_updated',
                summary: "Updated service area {$area->name}",
                actor: $actor,
                subject: $area,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $area->name, 'is_active' => $area->is_active]
            );

            return $area->fresh('city');
        });
    }

    public function toggleServiceAreaStatus(ServiceArea $area, User $actor): ServiceArea
    {
        $old = $area->is_active;
        $area->update(['is_active' => ! $old]);

        $this->activityLogger->log(
            action: 'location.area_status_changed',
            summary: ($area->is_active ? 'Activated' : 'Deactivated')." service area {$area->name}",
            actor: $actor,
            subject: $area,
            oldValues: ['is_active' => $old],
            newValues: ['is_active' => $area->is_active]
        );

        return $area->fresh('city');
    }

    public function deleteServiceArea(ServiceArea $area, User $actor): void
    {
        if ($area->mistriProfiles()->exists()) {
            throw ValidationException::withMessages([
                'service_area' => 'Cannot delete this service area because Mistris are assigned to it.',
            ]);
        }

        if (Booking::query()->where('service_area_id', $area->id)->exists()) {
            throw ValidationException::withMessages([
                'service_area' => 'Cannot delete this service area because historical bookings reference it.',
            ]);
        }

        $name = $area->name;
        $area->delete();

        $this->activityLogger->log(
            action: 'location.area_deleted',
            summary: "Deleted service area {$name}",
            actor: $actor,
            oldValues: ['name' => $name]
        );
    }

    /**
     * @return Collection<int, \App\Models\MistriProfile>
     */
    public function getAssignedMistrisForArea(ServiceArea $area): Collection
    {
        return $area->mistriProfiles()
            ->with('user:id,name,status')
            ->orderByDesc('mistri_service_areas.is_primary')
            ->get();
    }

    /**
     * @return list<string>
     */
    public function distinctStates(): array
    {
        return City::query()->select('state')->distinct()->orderBy('state')->pluck('state')->all();
    }

    /**
     * @return list<string>
     */
    public function distinctDistricts(?string $state = null): array
    {
        return City::query()
            ->whereNotNull('district')
            ->when($state !== null && $state !== '', fn ($q) => $q->where('state', $state))
            ->select('district')
            ->distinct()
            ->orderBy('district')
            ->pluck('district')
            ->all();
    }
}
