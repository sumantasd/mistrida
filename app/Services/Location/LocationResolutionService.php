<?php

namespace App\Services\Location;

use App\Models\ServiceArea;
use Illuminate\Validation\ValidationException;

class LocationResolutionService
{
    public const EARTH_RADIUS_KM = 6371.0;

    public const NO_COVERAGE_MESSAGE = 'No service provider available in this location.';

    /**
     * Validate raw latitude and longitude values.
     *
     * @return array{latitude: float, longitude: float}
     */
    public function validateCoordinates(mixed $latitude, mixed $longitude): array
    {
        $errors = [];

        if ($latitude === null || $latitude === '' || is_bool($latitude) || ! is_numeric($latitude)) {
            $errors['latitude'] = ['Latitude must be a valid numeric coordinate.'];
        } else {
            $lat = (float) $latitude;
            if (! is_finite($lat) || $lat < -90.0 || $lat > 90.0) {
                $errors['latitude'] = ['Latitude must be between -90 and 90 degrees.'];
            }
        }

        if ($longitude === null || $longitude === '' || is_bool($longitude) || ! is_numeric($longitude)) {
            $errors['longitude'] = ['Longitude must be a valid numeric coordinate.'];
        } else {
            $lng = (float) $longitude;
            if (! is_finite($lng) || $lng < -180.0 || $lng > 180.0) {
                $errors['longitude'] = ['Longitude must be between -180 and 180 degrees.'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'latitude' => round((float) $latitude, 7),
            'longitude' => round((float) $longitude, 7),
        ];
    }

    /**
     * Calculate great-circle distance in kilometers using the Haversine formula.
     */
    public function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $latFrom = deg2rad($lat1);
        $lngFrom = deg2rad($lng1);
        $latTo = deg2rad($lat2);
        $lngTo = deg2rad($lng2);

        $latDelta = $latTo - $latFrom;
        $lngDelta = $lngTo - $lngFrom;

        $sinLat = sin($latDelta / 2);
        $sinLng = sin($lngDelta / 2);

        $a = ($sinLat * $sinLat) + (cos($latFrom) * cos($latTo) * ($sinLng * $sinLng));
        $a = min(1.0, max(0.0, $a));

        $c = 2 * asin(sqrt($a));

        return round(self::EARTH_RADIUS_KM * $c, 4);
    }

    /**
     * Resolve customer GPS coordinates against active Admin-configured Service Areas.
     *
     * Overlapping Service Area Resolution Policy:
     * 1. Only active Service Areas belonging to active Cities with valid GPS coordinates
     *    (latitude, longitude, and radius_km > 0) are eligible.
     * 2. A Service Area matches when distance_km <= radius_km.
     * 3. If multiple areas match, select the area with the shortest distance_km from its center.
     * 4. If distances are effectively equal (difference < 0.0001 km), use service_area_id ascending
     *    as a deterministic, stable tie-breaker.
     *
     * @return array{
     *     success: bool,
     *     in_coverage: bool,
     *     latitude: float,
     *     longitude: float,
     *     service_area_id: ?int,
     *     service_area_name: ?string,
     *     city_id: ?int,
     *     city_name: ?string,
     *     distance_km: ?float,
     *     radius_km: ?float,
     *     matched_areas: list<array{
     *         service_area_id: int,
     *         service_area_name: string,
     *         city_id: int,
     *         city_name: string,
     *         district: ?string,
     *         state: ?string,
     *         pincode: ?string,
     *         distance_km: float,
     *         radius_km: float
     *     }>,
     *     message: string
     * }
     */
    public function resolve(mixed $latitude, mixed $longitude): array
    {
        $coords = $this->validateCoordinates($latitude, $longitude);
        $lat = $coords['latitude'];
        $lng = $coords['longitude'];

        $areas = ServiceArea::query()
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('radius_km', '>', 0)
            ->whereHas('city', fn ($q) => $q->where('is_active', true))
            ->with('city:id,name,district,state')
            ->get([
                'id',
                'city_id',
                'name',
                'pincode',
                'latitude',
                'longitude',
                'radius_km',
            ]);

        $matched = [];
        foreach ($areas as $area) {
            $areaLat = (float) $area->latitude;
            $areaLng = (float) $area->longitude;
            $radiusKm = round((float) $area->radius_km, 4);

            $distanceKm = $this->haversineKm($lat, $lng, $areaLat, $areaLng);
            if ($distanceKm <= $radiusKm) {
                $matched[] = [
                    'service_area_id' => (int) $area->id,
                    'service_area_name' => (string) $area->name,
                    'city_id' => (int) $area->city_id,
                    'city_name' => (string) ($area->city?->name ?? ''),
                    'district' => $area->city?->district,
                    'state' => $area->city?->state,
                    'pincode' => $area->pincode,
                    'distance_km' => round($distanceKm, 2),
                    'radius_km' => round($radiusKm, 2),
                    '_raw_distance' => $distanceKm,
                ];
            }
        }

        if ($matched === []) {
            return [
                'success' => true,
                'in_coverage' => false,
                'latitude' => $lat,
                'longitude' => $lng,
                'service_area_id' => null,
                'service_area_name' => null,
                'city_id' => null,
                'city_name' => null,
                'distance_km' => null,
                'radius_km' => null,
                'matched_areas' => [],
                'message' => self::NO_COVERAGE_MESSAGE,
            ];
        }

        usort($matched, static function (array $a, array $b): int {
            $diff = $a['_raw_distance'] <=> $b['_raw_distance'];
            if (abs($a['_raw_distance'] - $b['_raw_distance']) >= 0.0001) {
                return $diff;
            }

            return $a['service_area_id'] <=> $b['service_area_id'];
        });

        $cleanMatched = array_map(static function (array $item): array {
            unset($item['_raw_distance']);

            return $item;
        }, $matched);

        $primary = $cleanMatched[0];

        return [
            'success' => true,
            'in_coverage' => true,
            'latitude' => $lat,
            'longitude' => $lng,
            'service_area_id' => $primary['service_area_id'],
            'service_area_name' => $primary['service_area_name'],
            'city_id' => $primary['city_id'],
            'city_name' => $primary['city_name'],
            'distance_km' => $primary['distance_km'],
            'radius_km' => $primary['radius_km'],
            'matched_areas' => $cleanMatched,
            'message' => "Location resolved to {$primary['service_area_name']}.",
        ];
    }
}
