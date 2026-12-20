<?php

namespace App\Services\Location;

use App\Models\City;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

class CustomerLocationContext
{
    public const SESSION_KEY = 'website_location';

    public const COOKIE_NAME = 'mistri_da_location';

    public function __construct(
        private readonly LocationResolutionService $resolver,
    ) {}

    /**
     * Resolve the authoritative Customer location context from request/session/user/cookie.
     *
     * Priority:
     * 1. Explicit override / request parameters (latitude+longitude, service_area_id, or city)
     * 2. Existing session location
     * 3. Authenticated user's saved preferred location
     * 4. Valid location cookie
     *
     * @param  array<string, mixed>|null  $explicitOverride
     * @return array{
     *     has_location: bool,
     *     in_coverage: bool,
     *     source: string,
     *     service_area_id: ?int,
     *     service_area_name: ?string,
     *     city_id: ?int,
     *     city_name: ?string,
     *     label: string,
     *     latitude: ?float,
     *     longitude: ?float,
     *     message: ?string
     * }
     */
    public function resolveFromRequest(Request $request, ?array $explicitOverride = null): array
    {
        // 1. Explicit override or request query/input
        if ($explicitOverride !== null) {
            return $this->resolveExplicit($explicitOverride);
        }

        $reqLat = $request->input('latitude');
        $reqLng = $request->input('longitude');
        $reqAreaId = $request->input('service_area_id');
        $reqCity = trim((string) $request->input('city', ''));

        if (($reqLat !== null && $reqLat !== '') || ($reqLng !== null && $reqLng !== '')) {
            return $this->resolveExplicit([
                'latitude' => $reqLat,
                'longitude' => $reqLng,
            ]);
        }

        if ($reqAreaId !== null && $reqAreaId !== '') {
            return $this->resolveExplicit([
                'service_area_id' => $reqAreaId,
            ]);
        }

        if ($reqCity !== '') {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                try {
                    return $this->resolveExplicit([
                        'city' => $reqCity,
                        'label' => trim((string) $request->input('label', '')),
                    ]);
                } catch (ValidationException) {
                    return array_merge($this->emptyContext(), [
                        'has_location' => true,
                        'in_coverage' => false,
                        'source' => 'manual',
                        'city_name' => $reqCity,
                        'label' => $reqCity,
                        'message' => LocationResolutionService::NO_COVERAGE_MESSAGE,
                    ]);
                }
            }

            return $this->resolveExplicit([
                'city' => $reqCity,
                'label' => trim((string) $request->input('label', '')),
            ]);
        }

        // 2. Existing session location
        if ($request->hasSession()) {
            $sessionLoc = $request->session()->get(self::SESSION_KEY);
            if (is_array($sessionLoc)) {
                $resolvedSession = $this->revalidateStoredPayload($sessionLoc, 'session');
                if ($resolvedSession !== null) {
                    return $resolvedSession;
                }
            }
        }

        // 3. Authenticated user's saved preferred location
        $user = $request->user();
        if ($user instanceof User) {
            $resolvedUser = $this->resolveFromUser($user);
            if ($resolvedUser !== null) {
                return $resolvedUser;
            }
        }

        // 4. Valid location cookie
        if ($request->cookies->has(self::COOKIE_NAME)) {
            $decoded = json_decode((string) $request->cookie(self::COOKIE_NAME), true);
            if (is_array($decoded)) {
                $resolvedCookie = $this->revalidateStoredPayload($decoded, 'cookie');
                if ($resolvedCookie !== null) {
                    return $resolvedCookie;
                }
            }
        }

        return $this->emptyContext();
    }

    /**
     * Resolve an explicit GPS, service_area_id, or city selection.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function resolveExplicit(array $input): array
    {
        $hasLat = isset($input['latitude']) && $input['latitude'] !== '';
        $hasLng = isset($input['longitude']) && $input['longitude'] !== '';

        if ($hasLat || $hasLng) {
            $gps = $this->resolver->resolve($input['latitude'] ?? null, $input['longitude'] ?? null);
            $label = $gps['in_coverage']
                ? trim(implode(', ', array_filter([$gps['service_area_name'], $gps['city_name']])))
                : 'Outside Service Area';

            return [
                'has_location' => true,
                'in_coverage' => $gps['in_coverage'],
                'source' => 'gps',
                'service_area_id' => $gps['service_area_id'],
                'service_area_name' => $gps['service_area_name'],
                'city_id' => $gps['city_id'],
                'city_name' => $gps['city_name'],
                'label' => $label,
                'latitude' => $gps['latitude'],
                'longitude' => $gps['longitude'],
                'message' => $gps['message'],
            ];
        }

        if (isset($input['service_area_id']) && $input['service_area_id'] !== '') {
            if (! is_numeric($input['service_area_id']) || (int) $input['service_area_id'] <= 0) {
                throw ValidationException::withMessages(['service_area_id' => 'Invalid service area selected.']);
            }

            $area = ServiceArea::query()
                ->where('id', (int) $input['service_area_id'])
                ->where('is_active', true)
                ->whereHas('city', fn ($q) => $q->where('is_active', true))
                ->with('city:id,name,state')
                ->first();

            if ($area === null) {
                throw ValidationException::withMessages(['service_area_id' => 'Selected service area is inactive or unavailable.']);
            }

            $label = trim((string) ($input['label'] ?? ''));
            if ($label === '') {
                $label = trim(implode(', ', array_filter([$area->name, $area->city?->name])));
            }

            return [
                'has_location' => true,
                'in_coverage' => true,
                'source' => 'manual',
                'service_area_id' => (int) $area->id,
                'service_area_name' => (string) $area->name,
                'city_id' => (int) $area->city_id,
                'city_name' => (string) ($area->city?->name ?? ''),
                'label' => $label,
                'latitude' => $area->latitude !== null ? (float) $area->latitude : null,
                'longitude' => $area->longitude !== null ? (float) $area->longitude : null,
                'message' => null,
            ];
        }

        $cityName = trim((string) ($input['city'] ?? ''));
        $label = trim((string) ($input['label'] ?? ''));
        $lookup = $cityName !== '' ? $cityName : $label;

        if ($lookup === '') {
            return $this->emptyContext();
        }

        $matchedCity = City::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(explode(',', $lookup)[0])])
            ->first();

        if ($matchedCity === null) {
            throw ValidationException::withMessages([
                'city' => 'Selected city is not currently supported.',
            ]);
        }

        $activeAreas = ServiceArea::query()
            ->where('city_id', $matchedCity->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'latitude', 'longitude']);

        if ($activeAreas->isEmpty()) {
            return [
                'has_location' => true,
                'in_coverage' => false,
                'source' => 'manual',
                'service_area_id' => null,
                'service_area_name' => null,
                'city_id' => (int) $matchedCity->id,
                'city_name' => (string) $matchedCity->name,
                'label' => $label !== '' ? $label : (string) $matchedCity->name,
                'latitude' => null,
                'longitude' => null,
                'message' => LocationResolutionService::NO_COVERAGE_MESSAGE,
            ];
        }

        $singleArea = $activeAreas->count() === 1 ? $activeAreas->first() : null;

        return [
            'has_location' => true,
            'in_coverage' => true,
            'source' => 'manual',
            'service_area_id' => $singleArea ? (int) $singleArea->id : null,
            'service_area_name' => $singleArea ? (string) $singleArea->name : null,
            'city_id' => (int) $matchedCity->id,
            'city_name' => (string) $matchedCity->name,
            'label' => $label !== '' ? $label : (string) $matchedCity->name,
            'latitude' => $singleArea?->latitude !== null ? (float) $singleArea->latitude : null,
            'longitude' => $singleArea?->longitude !== null ? (float) $singleArea->longitude : null,
            'message' => null,
        ];
    }

    /**
     * Persist resolved location context to session and authenticated user.
     *
     * @param  array<string, mixed>  $context
     */
    public function persistToSessionAndUser(Request $request, array $context): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $context);
        }

        $user = $request->user();
        if ($user instanceof User) {
            $user->forceFill([
                'preferred_city_id' => $context['city_id'] ?? null,
                'preferred_service_area_id' => $context['service_area_id'] ?? null,
                'preferred_location_label' => ($context['label'] ?? '') !== '' ? $context['label'] : null,
                'preferred_latitude' => $context['latitude'] ?? null,
                'preferred_longitude' => $context['longitude'] ?? null,
            ])->save();
        }
    }

    public function clearLocation(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        $user = $request->user();
        if ($user instanceof User) {
            $user->forceFill([
                'preferred_city_id' => null,
                'preferred_service_area_id' => null,
                'preferred_location_label' => null,
                'preferred_latitude' => null,
                'preferred_longitude' => null,
            ])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function makeCookie(array $context): Cookie
    {
        $payload = [
            'source' => $context['source'] ?? 'manual',
            'in_coverage' => (bool) ($context['in_coverage'] ?? false),
            'service_area_id' => $context['service_area_id'] ?? null,
            'city_id' => $context['city_id'] ?? null,
            'city' => $context['city_name'] ?? '',
            'label' => $context['label'] ?? '',
            'latitude' => $context['latitude'] ?? null,
            'longitude' => $context['longitude'] ?? null,
        ];

        return cookie(self::COOKIE_NAME, json_encode($payload), 60 * 24 * 30, '/', null, false, false);
    }

    /**
     * @return array<string, mixed>
     */
    public function emptyContext(): array
    {
        return [
            'has_location' => false,
            'in_coverage' => false,
            'source' => 'none',
            'service_area_id' => null,
            'service_area_name' => null,
            'city_id' => null,
            'city_name' => null,
            'label' => '',
            'latitude' => null,
            'longitude' => null,
            'message' => 'Please select or detect your location to view available services and professionals.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function revalidateStoredPayload(array $payload, string $source): ?array
    {
        // Authoritative GPS state (including out-of-coverage)
        if (($payload['source'] ?? null) === 'gps' && isset($payload['latitude'], $payload['longitude']) && is_numeric($payload['latitude']) && is_numeric($payload['longitude'])) {
            try {
                $resolved = $this->resolveExplicit([
                    'latitude' => $payload['latitude'],
                    'longitude' => $payload['longitude'],
                ]);
                $resolved['source'] = 'gps';

                return $resolved;
            } catch (ValidationException) {
                return null;
            }
        }

        if (! empty($payload['service_area_id']) && is_numeric($payload['service_area_id'])) {
            try {
                $resolved = $this->resolveExplicit([
                    'service_area_id' => (int) $payload['service_area_id'],
                    'label' => (string) ($payload['label'] ?? ''),
                ]);
                $resolved['source'] = $source;

                return $resolved;
            } catch (ValidationException) {
                return null;
            }
        }

        $cityName = trim((string) ($payload['city_name'] ?? $payload['city'] ?? ''));
        if ($cityName !== '') {
            try {
                $resolved = $this->resolveExplicit([
                    'city' => $cityName,
                    'label' => (string) ($payload['label'] ?? $cityName),
                ]);
                $resolved['source'] = $source;

                return $resolved;
            } catch (ValidationException) {
                return null;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveFromUser(User $user): ?array
    {
        if ($user->preferred_latitude !== null && $user->preferred_longitude !== null) {
            try {
                return $this->resolveExplicit([
                    'latitude' => (float) $user->preferred_latitude,
                    'longitude' => (float) $user->preferred_longitude,
                ]);
            } catch (ValidationException) {
                // fall through
            }
        }

        if ($user->preferred_service_area_id !== null) {
            try {
                $resolved = $this->resolveExplicit([
                    'service_area_id' => (int) $user->preferred_service_area_id,
                    'label' => (string) ($user->preferred_location_label ?? ''),
                ]);
                $resolved['source'] = 'user';

                return $resolved;
            } catch (ValidationException) {
                // fall through
            }
        }

        if ($user->preferred_city_id !== null) {
            $city = City::query()->where('id', $user->preferred_city_id)->where('is_active', true)->first();
            if ($city !== null) {
                $resolved = $this->resolveExplicit([
                    'city' => $city->name,
                    'label' => (string) ($user->preferred_location_label ?: $city->name),
                ]);
                $resolved['source'] = 'user';

                return $resolved;
            }
        }

        return null;
    }
}
