<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CmsHomepageSection;
use App\Models\CmsNavigationItem;
use App\Models\CmsPage;
use App\Models\IntegrationSetting;
use App\Models\PromotionalBanner;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Admin\WebsiteCmsService;
use App\Services\Booking\AvailableMistriService;
use App\Services\Location\CustomerLocationContext;
use App\Services\Location\LocationResolutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class PublicWebsiteApiController extends Controller
{
    public function homepage(WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();
        $sections = CmsHomepageSection::query()
            ->where('is_enabled', true)
            ->where('status', 'published')
            ->orderBy('display_order')
            ->get(['section_key', 'published_payload', 'display_order']);

        return response()->json([
            'success' => true,
            'message' => 'Published homepage sections retrieved.',
            'data' => $sections,
        ]);
    }

    public function page(string $slug, WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();
        $page = CmsPage::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail([
                'id', 'title', 'slug', 'content', 'excerpt', 'featured_image_path',
                'seo_title', 'meta_description', 'meta_keywords', 'canonical_url',
                'og_title', 'og_description', 'og_image_path', 'published_at',
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Published page retrieved.',
            'data' => $page,
        ]);
    }

    public function navigation(WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();
        $items = CmsNavigationItem::query()
            ->where('location', 'header')
            ->whereNull('parent_id')
            ->where('is_visible', true)
            ->with(['children' => fn ($q) => $q->where('is_visible', true)])
            ->orderBy('display_order')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Header navigation retrieved.',
            'data' => $items,
        ]);
    }

    public function footer(WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();
        $settings = $cms->getWebsiteSettings();
        $quick = CmsNavigationItem::query()->where('location', 'footer_quick')->where('is_visible', true)->orderBy('display_order')->get();
        $services = CmsNavigationItem::query()->where('location', 'footer_services')->where('is_visible', true)->orderBy('display_order')->get();

        return response()->json([
            'success' => true,
            'message' => 'Footer data retrieved.',
            'data' => [
                'description' => $settings['footer_description'],
                'contact_email' => $settings['contact_email'],
                'contact_phone' => $settings['contact_phone'],
                'contact_address' => $settings['contact_address'],
                'social_links' => [
                    'facebook' => $settings['facebook_url'],
                    'instagram' => $settings['instagram_url'],
                    'youtube' => $settings['youtube_url'],
                ],
                'copyright_text' => $settings['copyright_text'],
                'quick_links' => $quick,
                'service_links' => $services,
            ],
        ]);
    }

    public function banners(): JsonResponse
    {
        $now = now();
        $banners = PromotionalBanner::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->get(['id', 'title', 'subtitle', 'image_path', 'mobile_image_path', 'target_url', 'cta_text', 'display_position', 'sort_order']);

        return response()->json([
            'success' => true,
            'message' => 'Active banners retrieved.',
            'data' => $banners,
        ]);
    }

    public function testimonials(): JsonResponse
    {
        $testimonials = Review::query()
            ->where('status', 'approved')
            ->where('is_featured_testimonial', true)
            ->with(['customer:id,name', 'service:id,name'])
            ->orderBy('testimonial_order')
            ->get(['id', 'customer_id', 'service_id', 'rating', 'comment', 'testimonial_order', 'created_at']);

        return response()->json([
            'success' => true,
            'message' => 'Public testimonials retrieved.',
            'data' => $testimonials,
        ]);
    }

    public function settings(WebsiteCmsService $cms): JsonResponse
    {
        $settings = $cms->getWebsiteSettings();
        $seo = $cms->getSeoSettings();

        return response()->json([
            'success' => true,
            'message' => 'Public website settings retrieved.',
            'data' => [
                'site_name' => $settings['site_name'],
                'tagline' => $settings['tagline'],
                'logo_path' => $settings['logo_path'],
                'favicon_path' => $settings['favicon_path'],
                'timezone' => $settings['timezone'],
                'locale' => $settings['locale'],
                'maintenance_mode' => $settings['maintenance_mode'],
                'seo' => [
                    'default_title' => $seo['default_title'],
                    'default_description' => $seo['default_description'],
                    'default_keywords' => $seo['default_keywords'],
                ],
            ],
        ]);
    }

    public function submitInquiry(Request $request, WebsiteCmsService $cms): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $inquiry = $cms->submitInquiry($validated, $request->ip());

        return response()->json([
            'success' => true,
            'message' => 'Inquiry submitted successfully.',
            'data' => [
                'inquiry_number' => $inquiry->inquiry_number,
                'status' => $inquiry->status,
            ],
        ], 201);
    }

    public function search(Request $request, WebsiteCmsService $cms): JsonResponse
    {
        $settings = $cms->getWebsiteSettings();
        if (! $settings['search_enabled']) {
            return response()->json([
                'success' => false,
                'message' => 'Search is currently disabled.',
            ], 403);
        }

        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        $term = trim((string) $validated['q']);
        $limit = max(3, min(12, (int) ($settings['search_limit'] ?? 8)));
        $like = '%'.addcslashes($term, '%_\\').'%';

        $categories = ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->where('name', 'like', $like)
            ->orderBy('sort_order')
            ->limit($limit)
            ->get(['id', 'name', 'slug'])
            ->map(fn (ServiceCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => 'category',
                'context' => 'Main Category',
                'url' => route('website.services.show', $c->slug),
            ]);

        $subcategories = ServiceCategory::query()
            ->whereNotNull('parent_id')
            ->where('is_active', true)
            ->whereHas('parent', fn ($p) => $p->where('is_active', true))
            ->where('name', 'like', $like)
            ->with('parent:id,name,slug')
            ->orderBy('sort_order')
            ->limit($limit)
            ->get(['id', 'parent_id', 'name', 'slug'])
            ->map(fn (ServiceCategory $sub) => [
                'id' => $sub->id,
                'name' => $sub->name,
                'type' => 'subcategory',
                'context' => $sub->parent?->name ?? 'Subcategory',
                'url' => route('website.services.show', $sub->parent->slug).'?subcategory='.$sub->id,
            ]);

        $services = Service::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($c) => $c->where('is_active', true))
            ->where(function ($q): void {
                $q->whereNull('subcategory_id')
                    ->orWhereHas('subcategory', fn ($s) => $s->where('is_active', true));
            })
            ->where('name', 'like', $like)
            ->with(['category:id,name,slug', 'subcategory:id,name'])
            ->orderBy('sort_order')
            ->limit($limit)
            ->get(['id', 'category_id', 'subcategory_id', 'name', 'slug'])
            ->map(fn (Service $srv) => [
                'id' => $srv->id,
                'name' => $srv->name,
                'type' => 'service',
                'context' => trim(($srv->category?->name ?? '').($srv->subcategory ? ' · '.$srv->subcategory->name : '')),
                'url' => route('website.services.mistris', $srv->slug),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Search results retrieved.',
            'data' => [
                'categories' => $categories->values(),
                'subcategories' => $subcategories->values(),
                'services' => $services->values(),
            ],
        ]);
    }

    public function reverseGeocode(Request $request, LocationResolutionService $resolver): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $gps = $resolver->resolve($lat, $lng);

        try {
            $googleMaps = IntegrationSetting::query()
                ->where('provider_key', 'google_maps')
                ->where('is_enabled', true)
                ->first();

            $apiKey = is_array($googleMaps?->encrypted_credentials)
                ? trim((string) ($googleMaps->encrypted_credentials['api_key'] ?? ''))
                : '';

            if ($apiKey !== '') {
                $googleResponse = Http::timeout(5)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                    'latlng' => $lat.','.$lng,
                    'key' => $apiKey,
                ]);

                if ($googleResponse->successful()) {
                    $results = $googleResponse->json('results', []);
                    if (is_array($results) && isset($results[0]['address_components']) && is_array($results[0]['address_components'])) {
                        $city = null;
                        $state = null;
                        $country = null;

                        foreach ($results[0]['address_components'] as $component) {
                            $types = $component['types'] ?? [];
                            if (! $city && (in_array('locality', $types, true) || in_array('administrative_area_level_2', $types, true))) {
                                $city = $component['long_name'] ?? null;
                            }
                            if (! $state && in_array('administrative_area_level_1', $types, true)) {
                                $state = $component['long_name'] ?? null;
                            }
                            if (! $country && in_array('country', $types, true)) {
                                $country = $component['long_name'] ?? null;
                            }
                        }

                        $label = implode(', ', array_values(array_unique(array_filter([$city, $state ?: $country]))));
                        if ($label !== '') {
                            return response()->json([
                                'success' => true,
                                'message' => $gps['in_coverage'] ? 'Location detected successfully.' : $gps['message'],
                                'data' => [
                                    'label' => $gps['in_coverage'] ? trim(implode(', ', array_filter([$gps['service_area_name'], $gps['city_name'] ?: $city]))) : $label,
                                    'city' => $gps['city_name'] ?? $city,
                                    'state' => $state,
                                    'country' => $country,
                                    'latitude' => $gps['latitude'],
                                    'longitude' => $gps['longitude'],
                                    'in_coverage' => $gps['in_coverage'],
                                    'service_area_id' => $gps['service_area_id'],
                                    'service_area_name' => $gps['service_area_name'],
                                    'city_id' => $gps['city_id'],
                                    'distance_km' => $gps['distance_km'],
                                    'radius_km' => $gps['radius_km'],
                                    'matched_areas' => $gps['matched_areas'],
                                ],
                            ]);
                        }
                    }
                }
            }

            $nominatimResponse = Http::timeout(5)
                ->withHeaders([
                    'User-Agent' => 'MistriDa-Web/1.0',
                    'Accept-Language' => 'en',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 12,
                ]);

            if (! $nominatimResponse->successful()) {
                if ($gps['in_coverage']) {
                    return response()->json([
                        'success' => true,
                        'message' => 'Location detected successfully.',
                        'data' => [
                            'label' => trim(implode(', ', array_filter([$gps['service_area_name'], $gps['city_name']]))),
                            'city' => $gps['city_name'],
                            'state' => null,
                            'country' => null,
                            'latitude' => $gps['latitude'],
                            'longitude' => $gps['longitude'],
                            'in_coverage' => true,
                            'service_area_id' => $gps['service_area_id'],
                            'service_area_name' => $gps['service_area_name'],
                            'city_id' => $gps['city_id'],
                            'distance_km' => $gps['distance_km'],
                            'radius_km' => $gps['radius_km'],
                            'matched_areas' => $gps['matched_areas'],
                        ],
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'Location lookup service is temporarily unavailable. Please select a city manually.',
                ], 503);
            }

            $payload = $nominatimResponse->json();
            $address = is_array($payload['address'] ?? null) ? $payload['address'] : [];

            $city = $address['city']
                ?? $address['town']
                ?? $address['village']
                ?? $address['municipality']
                ?? $address['suburb']
                ?? $address['county']
                ?? $address['state_district']
                ?? null;
            $state = $address['state'] ?? null;
            $country = $address['country'] ?? null;

            $label = implode(', ', array_values(array_unique(array_filter([$city, $state ?: $country]))));
            if ($label === '' && ! empty($payload['display_name'])) {
                $parts = array_slice(array_map('trim', explode(',', (string) $payload['display_name'])), 0, 2);
                $label = implode(', ', array_filter($parts));
            }

            if ($label === '' && ! $gps['in_coverage']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not resolve a city or area for your coordinates. Please select a city manually.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => $gps['in_coverage'] ? 'Location detected successfully.' : $gps['message'],
                'data' => [
                    'label' => $gps['in_coverage'] ? ($label ?: trim(implode(', ', array_filter([$gps['service_area_name'], $gps['city_name']])))) : $label,
                    'city' => $gps['city_name'] ?? $city,
                    'state' => $state,
                    'country' => $country,
                    'latitude' => $gps['latitude'],
                    'longitude' => $gps['longitude'],
                    'in_coverage' => $gps['in_coverage'],
                    'service_area_id' => $gps['service_area_id'],
                    'service_area_name' => $gps['service_area_name'],
                    'city_id' => $gps['city_id'],
                    'distance_km' => $gps['distance_km'],
                    'radius_km' => $gps['radius_km'],
                    'matched_areas' => $gps['matched_areas'],
                ],
            ]);
        } catch (Throwable) {
            if ($gps['in_coverage']) {
                return response()->json([
                    'success' => true,
                    'message' => 'Location detected successfully.',
                    'data' => [
                        'label' => trim(implode(', ', array_filter([$gps['service_area_name'], $gps['city_name']]))),
                        'city' => $gps['city_name'],
                        'state' => null,
                        'country' => null,
                        'latitude' => $gps['latitude'],
                        'longitude' => $gps['longitude'],
                        'in_coverage' => true,
                        'service_area_id' => $gps['service_area_id'],
                        'service_area_name' => $gps['service_area_name'],
                        'city_id' => $gps['city_id'],
                        'distance_km' => $gps['distance_km'],
                        'radius_km' => $gps['radius_km'],
                        'matched_areas' => $gps['matched_areas'],
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Location lookup service is temporarily unavailable. Please select a city manually.',
            ], 503);
        }
    }

    public function serviceMistris(Request $request, int $serviceId, AvailableMistriService $availableMistris, CustomerLocationContext $location): JsonResponse
    {
        $service = Service::query()->with(['category', 'subcategory'])->findOrFail($serviceId);
        $locationContext = $location->resolveFromRequest($request);

        if (! $locationContext['in_coverage']) {
            return response()->json([
                'success' => true,
                'in_coverage' => false,
                'message' => $locationContext['message'] ?? LocationResolutionService::NO_COVERAGE_MESSAGE,
                'data' => [],
                'meta' => [
                    'total' => 0,
                    'current_page' => 1,
                    'last_page' => 1,
                ],
            ]);
        }

        $paginator = $availableMistris->paginateForService($service, [
            'city' => $locationContext['city_name'],
            'city_id' => $locationContext['city_id'],
            'service_area_id' => $locationContext['service_area_id'],
            'enforce_location' => true,
            'min_rating' => $request->input('min_rating'),
            'min_experience' => $request->input('min_experience'),
            'sort' => $request->string('sort')->toString() ?: 'recommended',
            'latitude' => $locationContext['latitude'],
            'longitude' => $locationContext['longitude'],
        ], min(30, max(1, $request->integer('per_page', 12))));

        $items = $paginator->getCollection()->map(fn ($profile) => [
            'id' => $profile->id,
            'user_id' => $profile->user_id,
            'provider_code' => $profile->provider_code,
            'name' => $profile->user?->name,
            'avatar_url' => $profile->avatarUrl(),
            'is_verified' => $profile->isVerified(),
            'is_available' => $profile->is_available,
            'experience_years' => $profile->experience_years,
            'avg_rating' => (float) $profile->avg_rating,
            'total_reviews' => (int) $profile->total_reviews,
            'total_jobs_completed' => (int) $profile->total_jobs_completed,
            'service_price' => $profile->getAttribute('service_specific_price'),
            'distance_km' => $profile->getAttribute('distance_km'),
            'service_areas' => $profile->serviceAreas->map(fn ($sa) => [
                'id' => $sa->id,
                'name' => $sa->name,
                'city' => $sa->city?->name,
            ])->values(),
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'Eligible Mistris retrieved.',
            'data' => $items,
            'meta' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function mistriProfile(string $mistriSlug, AvailableMistriService $availableMistris): JsonResponse
    {
        $profile = $availableMistris->findPublicProfileBySlug($mistriSlug);

        return response()->json([
            'success' => true,
            'message' => 'Mistri public profile retrieved.',
            'data' => [
                'id' => $profile->id,
                'user_id' => $profile->user_id,
                'provider_code' => $profile->provider_code,
                'name' => $profile->user?->name,
                'avatar_url' => $profile->avatarUrl(),
                'bio' => $profile->bio,
                'is_verified' => $profile->isVerified(),
                'is_available' => $profile->is_available,
                'experience_years' => $profile->experience_years,
                'avg_rating' => (float) $profile->avg_rating,
                'total_reviews' => (int) $profile->total_reviews,
                'categories' => $profile->categories->map->only(['id', 'name', 'slug'])->values(),
                'skills' => $profile->skills->map->only(['id', 'name', 'slug', 'service_category_id'])->values(),
                'service_areas' => $profile->serviceAreas->map(fn ($sa) => [
                    'id' => $sa->id,
                    'name' => $sa->name,
                    'city' => $sa->city?->name,
                ])->values(),
            ],
        ]);
    }

    public function mistriAvailability(string $mistriSlug, AvailableMistriService $availableMistris): JsonResponse
    {
        $profile = $availableMistris->findPublicProfileBySlug($mistriSlug);

        return response()->json([
            'success' => true,
            'message' => 'Mistri availability retrieved.',
            'data' => [
                'provider_code' => $profile->provider_code,
                'is_available' => $profile->is_available,
                'slots' => $profile->availabilities->map(fn ($slot) => [
                    'id' => $slot->id,
                    'day_of_week' => $slot->day_of_week,
                    'start_time' => $slot->start_time,
                    'end_time' => $slot->end_time,
                ])->values(),
            ],
        ]);
    }
}
