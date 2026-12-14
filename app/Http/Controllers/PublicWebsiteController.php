<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\CmsHomepageSection;
use App\Models\CmsNavigationItem;
use App\Models\CmsPage;
use App\Models\MistriProfile;
use App\Models\Offer;
use App\Models\PromotionalBanner;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Admin\ServiceCatalogService;
use App\Services\Admin\WebsiteCmsService;
use App\Services\Booking\AvailableMistriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PublicWebsiteController extends Controller
{
    public function home(Request $request, WebsiteCmsService $cms, ServiceCatalogService $catalog, AvailableMistriService $availableMistris): View|Response
    {
        $cms->ensureInitialContent();
        $settings = $cms->getWebsiteSettings();
        if ($settings['maintenance_mode']) {
            return response()->view('website.maintenance', ['settings' => $settings], 503);
        }

        $seo = $cms->getSeoSettings();
        $sections = CmsHomepageSection::query()
            ->where('is_enabled', true)
            ->orderBy('display_order')
            ->get();

        $cityFilter = $request->string('city')->trim()->toString();
        $categories = $catalog->eligibleHomepageCategories($cityFilter !== '' ? $cityFilter : null);
        $eligibleCategoryIds = $categories->pluck('id');
        $allEligibleServices = Service::query()
            ->where('is_active', true)
            ->whereIn('category_id', $eligibleCategoryIds)
            ->with(['category:id,name,slug,is_active', 'subcategory:id,name,is_active'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $services = $allEligibleServices
            ->where('is_featured', true)
            ->take(6)
            ->values();
        $now = now();
        $banners = PromotionalBanner::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->get();

        $offers = Offer::query()
            ->where('is_active', true)
            ->where('is_premium_only', false)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now))
            ->latest('id')
            ->limit(4)
            ->get();

        $testimonials = Review::query()
            ->where('status', 'approved')
            ->where('is_featured_testimonial', true)
            ->with(['customer:id,name', 'service:id,name'])
            ->orderBy('testimonial_order')
            ->limit(6)
            ->get();

        $avgRating = Review::query()->where('status', 'approved')->avg('rating');

        $showcaseSpecs = [
            [
                'key' => 'electrical-appliance',
                'title' => 'Electrical & Appliance Services',
                'slugs' => ['electrical-service', 'appliance-repair', 'refrigerator-service', 'ro-water-purifier'],
            ],
            [
                'key' => 'plumbing-ac',
                'title' => 'Plumbing & AC Services',
                'slugs' => ['plumbing-service', 'ac-service-repair'],
            ],
            [
                'key' => 'cleaning-pest',
                'title' => 'Cleaning & Pest Control Services',
                'slugs' => ['cleaning-service', 'pest-control-service'],
            ],
            [
                'key' => 'home-improvement',
                'title' => 'Home Improvement Services',
                'slugs' => ['carpentry-service', 'painting-service', 'home-shifting-moving'],
            ],
        ];

        $usedShowcaseIds = [];
        $showcaseSections = [];
        $servicesForPricing = $services->keyBy('id');

        foreach ($showcaseSpecs as $spec) {
            $groupServices = $allEligibleServices
                ->filter(fn (Service $srv): bool => in_array($srv->category?->slug, $spec['slugs'], true) && ! in_array($srv->id, $usedShowcaseIds, true))
                ->take(6)
                ->values();

            if ($groupServices->isEmpty()) {
                continue;
            }

            foreach ($groupServices as $srv) {
                $usedShowcaseIds[] = $srv->id;
                $servicesForPricing->put($srv->id, $srv);
            }

            $primaryCat = $categories->first(fn (ServiceCategory $cat): bool => in_array($cat->slug, $spec['slugs'], true));
            $showcaseSections[] = [
                'key' => $spec['key'],
                'title' => $spec['title'],
                'view_all_url' => $primaryCat
                    ? route('website.services.show', array_filter(['slug' => $primaryCat->slug, 'city' => $cityFilter !== '' ? $cityFilter : null]))
                    : route('website.services'),
                'services' => $groupServices,
            ];
        }

        $featuredStartingPrices = [];
        foreach ($servicesForPricing as $srv) {
            $featuredStartingPrices[$srv->id] = $availableMistris->startingAtPriceForService($srv, $cityFilter !== '' ? $cityFilter : null);
        }

        return view('website.home', array_merge($this->sharedLayoutData($cms), [
            'seoTitle' => $seo['default_title'],
            'seoDescription' => $seo['default_description'],
            'seoKeywords' => $seo['default_keywords'],
            'sections' => $sections,
            'categories' => $categories,
            'services' => $services,
            'showcaseSections' => $showcaseSections,
            'featuredStartingPrices' => $featuredStartingPrices,
            'banners' => $banners,
            'offers' => $offers,
            'testimonials' => $testimonials,
            'cities' => City::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'platformStats' => [
                'happy_customers_count' => \App\Models\CustomerProfile::query()->count(),
                'categories_count' => ServiceCategory::query()->where('is_active', true)->count(),
                'services_count' => Service::query()->where('is_active', true)->count(),
                'verified_mistris_count' => MistriProfile::query()->where('verification_status', MistriVerificationStatus::Verified->value)->count(),
                'completed_bookings_count' => Booking::query()->where('status', BookingStatus::Completed->value)->count(),
                'average_rating' => $avgRating !== null ? round((float) $avgRating, 1) : null,
                'approved_reviews_count' => Review::query()->where('status', 'approved')->count(),
            ],
        ]));
    }

    public function services(WebsiteCmsService $cms): View
    {
        $cms->ensureInitialContent();

        return view('website.services', array_merge($this->sharedLayoutData($cms), [
            'seoTitle' => 'Services | '.$cms->getWebsiteSettings()['site_name'],
            'seoDescription' => 'Browse verified Mistri Da home services and categories.',
            'seoKeywords' => 'home services, mistri da',
            'canonicalUrl' => route('website.services'),
        ]));
    }

    public function showService(string $slug, WebsiteCmsService $cms, ServiceCatalogService $catalog): View
    {
        $cms->ensureInitialContent();
        $siteName = $cms->getWebsiteSettings()['site_name'];

        $service = Service::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with([
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'addons' => fn ($q) => $q->where('service_addons.is_active', true),
                'faqs' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
            ])
            ->first();

        if ($service !== null) {
            $relatedServices = Service::query()
                ->where('is_active', true)
                ->where('id', '!=', $service->id)
                ->where('category_id', $service->category_id)
                ->with('category:id,name,slug')
                ->orderByRaw('CASE WHEN subcategory_id = ? THEN 0 ELSE 1 END', [$service->subcategory_id ?? 0])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(3)
                ->get();

            return view('website.service-show', array_merge($this->sharedLayoutData($cms), [
                'service' => $service,
                'relatedServices' => $relatedServices,
                'seoTitle' => "{$service->name} | {$siteName}",
                'seoDescription' => $service->short_description ?: "Book {$service->name} with verified Mistris on {$siteName}.",
                'seoKeywords' => implode(', ', array_filter([$service->name, $service->category?->name, 'Mistri Da'])),
                'canonicalUrl' => route('website.services.show', $service->slug),
            ]));
        }

        $category = ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
            ->firstOrFail();

        return view('website.category-show', array_merge($this->sharedLayoutData($cms), [
            'category' => $category,
            'seoTitle' => "{$category->name} | {$siteName}",
            'seoDescription' => $category->description ?: "Browse verified {$category->name} professionals on {$siteName}.",
            'seoKeywords' => implode(', ', array_filter([$category->name, 'Mistri Da'])),
            'canonicalUrl' => route('website.services.show', $category->slug),
        ]));
    }

    public function serviceMistris(Service $service, WebsiteCmsService $cms): View
    {
        $cms->ensureInitialContent();
        $service->loadMissing(['category:id,name,slug,is_active', 'subcategory:id,name,slug,is_active']);

        abort_unless($service->is_active && $service->category?->is_active, 404);
        if ($service->subcategory_id !== null && ! $service->subcategory?->is_active) {
            abort(404);
        }

        $siteName = $cms->getWebsiteSettings()['site_name'];

        return view('website.service-mistris', array_merge($this->sharedLayoutData($cms), [
            'service' => $service,
            'seoTitle' => "Available Professionals for {$service->name} | {$siteName}",
            'seoDescription' => "Compare verified Mistris for {$service->name} and choose your preferred professional.",
            'seoKeywords' => implode(', ', array_filter([$service->name, $service->category?->name, $service->subcategory?->name, 'Mistri Da'])),
            'canonicalUrl' => route('website.services.mistris', $service->slug),
        ]));
    }

    public function mistriProfile(Request $request, string $mistriSlug, WebsiteCmsService $cms, AvailableMistriService $availableMistris): View
    {
        $cms->ensureInitialContent();
        $profile = $availableMistris->findPublicProfileBySlug($mistriSlug);

        $selectedService = null;
        if ($request->filled('service')) {
            $selectedService = Service::query()
                ->where('slug', $request->string('service')->toString())
                ->where('is_active', true)
                ->with(['category:id,name,slug', 'subcategory:id,name,slug'])
                ->first();
        }

        $reviews = Review::query()
            ->where('mistri_id', $profile->user_id)
            ->where('status', 'approved')
            ->with(['customer:id,name', 'service:id,name'])
            ->latest('id')
            ->limit(10)
            ->get();

        $qualifiedServices = Service::query()
            ->where('is_active', true)
            ->whereIn('category_id', $profile->categories->pluck('id'))
            ->with(['category:id,name,slug', 'subcategory:id,name,slug'])
            ->orderBy('sort_order')
            ->limit(12)
            ->get();

        $siteName = $cms->getWebsiteSettings()['site_name'];

        return view('website.mistri-profile', array_merge($this->sharedLayoutData($cms), [
            'profile' => $profile,
            'selectedService' => $selectedService,
            'reviews' => $reviews,
            'qualifiedServices' => $qualifiedServices,
            'seoTitle' => "{$profile->user->name} — Verified Mistri | {$siteName}",
            'seoDescription' => $profile->bio ?: "View verified Mistri profile, skills, service areas, and availability for {$profile->user->name}.",
            'canonicalUrl' => route('website.mistris.show', $profile->provider_code),
        ]));
    }

    public function bookMistri(Service $service, string $mistriSlug, WebsiteCmsService $cms, AvailableMistriService $availableMistris): View
    {
        $cms->ensureInitialContent();
        $service->loadMissing(['category:id,name,slug,is_active', 'subcategory:id,name,slug,is_active', 'addons' => fn ($q) => $q->where('service_addons.is_active', true)]);

        abort_unless($service->is_active && $service->category?->is_active, 404);
        $profile = $availableMistris->findPublicProfileBySlug($mistriSlug);

        $siteName = $cms->getWebsiteSettings()['site_name'];

        return view('website.book-mistri', array_merge($this->sharedLayoutData($cms), [
            'service' => $service,
            'profile' => $profile,
            'seoTitle' => "Book {$profile->user->name} for {$service->name} | {$siteName}",
            'seoDescription' => "Schedule {$service->name} with {$profile->user->name} on {$siteName}.",
        ]));
    }

    public function customerBookingShow(Booking $booking, WebsiteCmsService $cms): View
    {
        abort_unless((int) $booking->customer_id === (int) auth()->id(), 403);

        $booking->load([
            'mistri:id,name,avatar_path',
            'mistri.mistriProfile:id,user_id,provider_code,gender,verification_status,experience_years,avg_rating,total_reviews',
            'service:id,name,slug,category_id,subcategory_id',
            'service.category:id,name,slug',
            'service.subcategory:id,name,slug',
            'addons',
            'payments',
            'statusHistories' => fn ($q) => $q->latest('id'),
        ]);

        return view('customer.booking-show', array_merge($this->sharedLayoutData($cms), [
            'booking' => $booking,
            'seoTitle' => "Booking {$booking->booking_number} | ".$cms->getWebsiteSettings()['site_name'],
        ]));
    }

    public function redirectLegacyPage(string $slug, WebsiteCmsService $cms): RedirectResponse
    {
        $cms->ensureInitialContent();
        $page = CmsPage::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        return redirect()->route('website.page', ['slug' => $page->slug], 301);
    }

    public function page(string $slug, WebsiteCmsService $cms): View
    {
        $cms->ensureInitialContent();
        $page = CmsPage::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        $seo = $cms->getSeoSettings();

        return view('website.page', array_merge($this->sharedLayoutData($cms), [
            'page' => $page,
            'seoTitle' => $page->seo_title ?: $page->title,
            'seoDescription' => $page->meta_description ?: $seo['default_description'],
            'seoKeywords' => $page->meta_keywords ?: $seo['default_keywords'],
            'canonicalUrl' => $page->canonical_url ?: route('website.page', $page->slug),
            'ogTitle' => $page->og_title ?: ($page->seo_title ?: $page->title),
            'ogDescription' => $page->og_description ?: ($page->meta_description ?: $seo['default_description']),
        ]));
    }

    public function contact(WebsiteCmsService $cms): View
    {
        $cms->ensureInitialContent();
        $contactPage = CmsPage::query()->where('slug', 'contact-us')->where('status', 'published')->first();
        $siteName = $cms->getWebsiteSettings()['site_name'];

        return view('website.contact', array_merge($this->sharedLayoutData($cms), [
            'contactPage' => $contactPage,
            'seoTitle' => $contactPage?->seo_title ?: "Contact Us | {$siteName}",
            'seoDescription' => $contactPage?->meta_description ?: 'Have a question about a booking, need assistance or want to work with Mistri Da? Get in touch with our team.',
            'seoKeywords' => $contactPage?->meta_keywords ?: 'contact mistri da, customer support, partner enquiry',
            'canonicalUrl' => route('website.contact'),
        ]));
    }

    public function offers(Request $request, WebsiteCmsService $cms): View
    {
        $cms->ensureInitialContent();
        $now = now();
        $filter = $request->string('filter')->toString();

        $activeOffers = Offer::query()
            ->where('is_active', true)
            ->where(function ($q) use ($now): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now);
            })
            ->where(function ($q): void {
                $q->whereNull('usage_limit')->orWhereColumn('redemption_count', '<', 'usage_limit');
            })
            ->latest('id')
            ->get();

        $filteredOffers = match ($filter) {
            'service' => $activeOffers->filter(fn (Offer $o) => ! empty($o->applicable_service_ids))->values(),
            'category' => $activeOffers->filter(fn (Offer $o) => ! empty($o->applicable_category_ids))->values(),
            default => $activeOffers,
        };

        $expiredOffers = Offer::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->latest('expires_at')
            ->limit(6)
            ->get();

        $siteName = $cms->getWebsiteSettings()['site_name'];

        return view('website.offers', array_merge($this->sharedLayoutData($cms), [
            'offers' => $filteredOffers,
            'allActiveCount' => $activeOffers->count(),
            'serviceOfferCount' => $activeOffers->filter(fn (Offer $o) => ! empty($o->applicable_service_ids))->count(),
            'categoryOfferCount' => $activeOffers->filter(fn (Offer $o) => ! empty($o->applicable_category_ids))->count(),
            'activeFilter' => in_array($filter, ['service', 'category'], true) ? $filter : 'all',
            'expiredOffers' => $expiredOffers,
            'categoryNames' => ServiceCategory::query()->pluck('name', 'id'),
            'serviceNames' => Service::query()->pluck('name', 'id'),
            'seoTitle' => "Offers & Coupons | {$siteName}",
            'seoDescription' => 'Explore available offers and coupon codes on home services through Mistri Da.',
            'seoKeywords' => 'mistri da offers, coupons, home service discounts',
            'canonicalUrl' => route('website.offers'),
        ]));
    }

    public function submitContact(Request $request, WebsiteCmsService $cms): RedirectResponse
    {
        if ($request->filled('website_hp')) {
            abort(422, 'Spam check failed.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:160'],
            'enquiry_type' => ['required', 'in:general,booking,partner,technical'],
            'booking_reference' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'min:3', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $typeLabels = [
            'general' => 'General Enquiry',
            'booking' => 'Booking Support',
            'partner' => 'Partner Enquiry',
            'technical' => 'Technical Support',
        ];
        $typeTag = $typeLabels[$validated['enquiry_type']] ?? 'General Enquiry';
        $bookingRef = trim((string) ($validated['booking_reference'] ?? ''));

        $payload = [
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => (string) ($validated['email'] ?? ''),
            'subject' => "[{$typeTag}] ".trim($validated['subject']),
            'message' => ($bookingRef !== '' ? "Booking Reference: {$bookingRef}\n\n" : '').trim($validated['message']),
        ];

        $inquiry = $cms->submitInquiry($payload, $request->ip());

        return back()->with('inquiry_success', "Thank you! Your inquiry ({$inquiry->inquiry_number}) has been received.");
    }

    public function saveLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:80'],
        ]);

        $label = trim((string) ($validated['label'] ?? ''));
        $cityInput = trim((string) ($validated['city'] ?? ''));

        if ($label === '' && $cityInput === '') {
            $request->session()->forget('website_location');
            if ($request->user()) {
                $request->user()->update([
                    'preferred_city_id' => null,
                    'preferred_location_label' => null,
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => ['label' => '', 'city' => '', 'supported' => false],
            ])->withoutCookie('mistri_da_location');
        }

        $lookupCity = $cityInput !== '' ? $cityInput : $label;
        $matchedCity = City::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [strtolower($lookupCity)])
            ->first();

        if ($matchedCity === null) {
            return response()->json([
                'success' => false,
                'message' => 'Selected city is not currently supported.',
                'errors' => ['city' => ['Selected city is not currently supported.']],
            ], 422);
        }

        $payload = [
            'label' => $label !== '' ? $label : $matchedCity->name,
            'city' => $matchedCity->name,
            'city_id' => $matchedCity->id,
            'supported' => true,
        ];

        $request->session()->put('website_location', $payload);
        if ($request->user()) {
            $request->user()->update([
                'preferred_city_id' => $matchedCity->id,
                'preferred_location_label' => $payload['label'],
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $payload,
        ])->cookie('mistri_da_location', json_encode($payload), 60 * 24 * 30, '/', null, false, false);
    }

    public function sitemap(WebsiteCmsService $cms): Response
    {
        $cms->ensureInitialContent();

        return response($cms->buildSitemapXml(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(WebsiteCmsService $cms): Response
    {
        return response($cms->getSeoSettings()['robots_txt'], 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedLayoutData(WebsiteCmsService $cms): array
    {
        $headerNav = CmsNavigationItem::query()
            ->where('location', 'header')
            ->whereNull('parent_id')
            ->where('is_visible', true)
            ->with(['children' => fn ($q) => $q->where('is_visible', true)])
            ->orderBy('display_order')
            ->get();

        $footerQuick = CmsNavigationItem::query()
            ->where('location', 'footer_quick')
            ->where('is_visible', true)
            ->orderBy('display_order')
            ->get();

        $footerServices = CmsNavigationItem::query()
            ->where('location', 'footer_services')
            ->where('is_visible', true)
            ->orderBy('display_order')
            ->get();

        $footerSupport = CmsNavigationItem::query()
            ->where('location', 'footer_support')
            ->where('is_visible', true)
            ->orderBy('display_order')
            ->get();

        $savedLocation = request()->session()->get('website_location');
        if (! is_array($savedLocation) && request()->user()?->preferred_city_id) {
            $prefCity = request()->user()->preferredCity()->where('is_active', true)->first();
            if ($prefCity !== null) {
                $savedLocation = [
                    'label' => request()->user()->preferred_location_label ?: $prefCity->name,
                    'city' => $prefCity->name,
                    'city_id' => $prefCity->id,
                    'supported' => true,
                ];
            }
        }
        if (! is_array($savedLocation) && request()->cookies->has('mistri_da_location')) {
            $decoded = json_decode((string) request()->cookie('mistri_da_location'), true);
            if (is_array($decoded) && ! empty($decoded['label'])) {
                $savedLocation = $decoded;
            }
        }

        $cityParam = request()->string('city')->trim()->toString();
        $headerCity = $cityParam !== ''
            ? $cityParam
            : (is_array($savedLocation) ? ($savedLocation['city'] ?? null) : null);

        $headerCategories = app(ServiceCatalogService::class)->eligibleHomepageCategories($headerCity);

        return [
            'websiteSettings' => $cms->getWebsiteSettings(),
            'headerNav' => $headerNav,
            'headerCategories' => $headerCategories,
            'savedLocation' => is_array($savedLocation) ? $savedLocation : null,
            'footerQuick' => $footerQuick,
            'footerServices' => $footerServices,
            'footerSupport' => $footerSupport,
            'cities' => City::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
