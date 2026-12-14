@php
    $ws = $ws ?? ($websiteSettings ?? app(\App\Services\Admin\WebsiteCmsService::class)->getWebsiteSettings());
    $footerEnabled = (bool) ($ws['footer_enabled'] ?? true);
    $footerWavesVisible = (bool) ($ws['footer_waves_visible'] ?? true);
    $footerServicesVisible = (bool) ($ws['footer_services_visible'] ?? true);
    $footerServicesLimit = max(2, min(10, (int) ($ws['footer_services_limit'] ?? 4)));
    $footerInquiryVisible = (bool) ($ws['footer_inquiry_visible'] ?? true);
    $footerLegalVisible = (bool) ($ws['footer_legal_visible'] ?? true);
    $footerLegalHeadingVisible = (bool) ($ws['footer_legal_heading_visible'] ?? true);
    $footerSocialVisible = (bool) ($ws['footer_social_visible'] ?? true);
    $footerSocialHeading = trim((string) ($ws['footer_social_heading'] ?? 'Follow Us')) ?: 'Follow Us';
    $footerTrustVisible = (bool) ($ws['footer_trust_visible'] ?? true);

    $footerLogoRaw = trim((string) ($ws['footer_logo_path'] ?? ''));
    $footerLogoUrl = app(\App\Services\Media\MediaStorageService::class)->publicUrl(
        $footerLogoRaw !== '' ? $footerLogoRaw : null,
        $primaryLogoUrl ?? asset('images/mistri-da-logo.png')
    ) ?? ($primaryLogoUrl ?? asset('images/mistri-da-logo.png'));

    $footerDescription = trim((string) ($ws['footer_description'] ?? 'Book verified and skilled Mistris for all your home and local service needs. Fast, Reliable and Hassle-Free.'));
    $currentYear = date('Y');
    $rawCopyright = trim((string) ($ws['copyright_text'] ?? '© '.$currentYear.' Mistri Da. All rights reserved.'));
    if ($rawCopyright === '© Mistri Da. All rights reserved.') {
        $rawCopyright = '© {year} Mistri Da. All rights reserved.';
    }
    $resolvedCopyright = str_replace(['{year}', '2026'], $currentYear, $rawCopyright);

    $normalizeFooterUrl = static fn (?string $url): string => preg_replace('#^/pages/([a-z0-9-]+)$#i', '/$1', trim((string) $url)) ?? '/';

    $quickLinks = ($footerQuick ?? collect())->isNotEmpty()
        ? $footerQuick
        : \App\Models\CmsNavigationItem::query()->where('location', 'footer_quick')->where('is_visible', true)->orderBy('display_order')->get();

    $supportLinks = ($footerSupport ?? collect())->isNotEmpty()
        ? $footerSupport
        : \App\Models\CmsNavigationItem::query()->where('location', 'footer_support')->where('is_visible', true)->orderBy('display_order')->get();

    $popularCategories = isset($headerCategories) && $headerCategories instanceof \Illuminate\Support\Collection
        ? $headerCategories->take($footerServicesLimit)
        : app(\App\Services\Admin\ServiceCatalogService::class)->eligibleHomepageCategories()->take($footerServicesLimit);

    $configuredLegalSlots = [
        [
            'visible' => (bool) ($ws['footer_legal_privacy_visible'] ?? true),
            'label' => trim((string) ($ws['footer_legal_privacy_label'] ?? 'Privacy Policy')) ?: 'Privacy Policy',
            'slug' => trim((string) ($ws['footer_legal_privacy_slug'] ?? 'privacy-policy')) ?: 'privacy-policy',
            'order' => (int) ($ws['footer_legal_privacy_order'] ?? 1),
        ],
        [
            'visible' => (bool) ($ws['footer_legal_terms_visible'] ?? true),
            'label' => trim((string) ($ws['footer_legal_terms_label'] ?? 'Terms & Conditions')) ?: 'Terms & Conditions',
            'slug' => trim((string) ($ws['footer_legal_terms_slug'] ?? 'terms-and-conditions')) ?: 'terms-and-conditions',
            'order' => (int) ($ws['footer_legal_terms_order'] ?? 2),
        ],
        [
            'visible' => (bool) ($ws['footer_legal_refund_visible'] ?? true),
            'label' => trim((string) ($ws['footer_legal_refund_label'] ?? 'Cancellation & Refund Policy')) ?: 'Cancellation & Refund Policy',
            'slug' => trim((string) ($ws['footer_legal_refund_slug'] ?? 'cancellation-and-refund-policy')) ?: 'cancellation-and-refund-policy',
            'order' => (int) ($ws['footer_legal_refund_order'] ?? 3),
        ],
    ];

    $publishedCmsSlugs = \App\Models\CmsPage::query()
        ->whereIn('slug', array_values(array_unique(array_column($configuredLegalSlots, 'slug'))))
        ->where('status', 'published')
        ->pluck('slug')
        ->all();

    $publishedLegalLinks = collect($configuredLegalSlots)
        ->filter(fn (array $slot): bool => $slot['visible'] && in_array($slot['slug'], $publishedCmsSlugs, true))
        ->sortBy('order')
        ->values()
        ->all();

    $footerSocials = $footerSocialVisible
        ? collect([
            ['platform' => 'facebook', 'name' => 'Facebook', 'badge' => 'f', 'default_order' => 1],
            ['platform' => 'instagram', 'name' => 'Instagram', 'badge' => 'ig', 'default_order' => 2],
            ['platform' => 'youtube', 'name' => 'YouTube', 'badge' => 'yt', 'default_order' => 3],
            ['platform' => 'linkedin', 'name' => 'LinkedIn', 'badge' => 'in', 'default_order' => 4],
            ['platform' => 'x', 'name' => 'X', 'badge' => 'x', 'default_order' => 5],
        ])->map(function (array $meta) use ($ws): ?array {
            $p = $meta['platform'];
            $url = trim((string) ($ws["{$p}_url"] ?? ''));
            $isValidUrl = $url !== '' && preg_match('/^https?:\/\//i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
            if (empty($ws["footer_{$p}_visible"]) || ! $isValidUrl) {
                return null;
            }
            return [
                'platform' => $p,
                'name' => $meta['name'],
                'badge' => $meta['badge'],
                'url' => $url,
                'icon_visible' => (bool) ($ws["footer_{$p}_icon_visible"] ?? true),
                'order' => (int) ($ws["footer_{$p}_order"] ?? $meta['default_order']),
            ];
        })->filter()->sortBy('order')->values()->all()
        : [];
@endphp

@if ($footerEnabled)
<footer id="site-footer" class="hidden lg:block bg-[#061F36] text-white relative overflow-hidden pt-12 pb-24 lg:pb-12 border-t border-white/10">
    @if ($footerWavesVisible)
        <svg class="pointer-events-none absolute top-0 left-0 w-44 sm:w-56 h-20 sm:h-24 text-[#FF6B00] opacity-95" viewBox="0 0 220 90" fill="none" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 0H220C130 16 55 46 0 90V0Z" fill="currentColor"/>
        </svg>
        <svg class="pointer-events-none absolute bottom-0 inset-x-0 w-full h-10 sm:h-12 text-[#FF6B00] opacity-95" viewBox="0 0 1440 48" fill="none" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 32C320 4 640 42 960 22C1180 8 1340 14 1440 28V48H0V32Z" fill="currentColor"/>
        </svg>
    @endif

    <div class="relative z-10 max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
        {{-- Top Footer: 5 Visual Areas --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-8 items-start">
            {{-- Column 1: Brand & Introduction --}}
            <div class="lg:col-span-3 space-y-4">
                <a href="{{ route('website.home') }}" class="inline-flex items-center bg-white rounded-xl px-3 py-1.5 shadow-sm">
                    <img src="{{ $footerLogoUrl }}" alt="{{ $siteName ?? 'Mistri Da' }}" class="h-9 w-auto object-contain" />
                </a>
                <p class="text-xs sm:text-sm text-white/80 leading-relaxed">
                    {{ $footerDescription }}
                </p>
                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4 gap-2 pt-1">
                    @foreach ([
                        ['Fast Booking', 'bolt'],
                        ['Approved Partners', 'shield'],
                        ['Transparent Pricing', 'rupee'],
                        ['Support & Help', 'headset'],
                    ] as [$badgeLabel, $badgeIcon])
                        <div class="rounded-xl bg-white/10 border border-white/10 px-2 py-2.5 text-center space-y-1">
                            <span class="mx-auto w-6 h-6 rounded-lg bg-[#FF6B00]/15 text-[#FF6B00] flex items-center justify-center">
                                @if ($badgeIcon === 'bolt')
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 2L4.5 13.5H11L10 22L19.5 10.5H13V2Z"/></svg>
                                @elseif ($badgeIcon === 'shield')
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                                @elseif ($badgeIcon === 'rupee')
                                    <span class="text-[11px] font-extrabold">&#8377;</span>
                                @else
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 14v-3a9 9 0 0118 0v3M4 14h2a1 1 0 011 1v3a1 1 0 01-1 1H5a2 2 0 01-2-2v-2a1 1 0 011-1zm14 0h2a1 1 0 011 1v2a2 2 0 01-2 2h-1a1 1 0 01-1-1v-3a1 1 0 011-1z"/></svg>
                                @endif
                            </span>
                            <span class="block text-[10px] font-bold text-white/90 leading-tight">{{ $badgeLabel }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Column 2: Quick Links --}}
            <div class="lg:col-span-2">
                <h3 class="text-sm font-extrabold text-white flex items-center gap-2">
                    <span class="w-5 h-5 rounded-md bg-[#FF6B00]/15 text-[#FF6B00] flex items-center justify-center text-xs">&rarr;</span>
                    <span>Quick Links</span>
                </h3>
                <div class="w-8 h-0.5 bg-[#FF6B00] rounded-full mt-2 mb-4"></div>
                <ul class="space-y-2.5 text-xs sm:text-sm text-white/80">
                    @if ($quickLinks->isNotEmpty())
                        @foreach ($quickLinks as $item)
                            <li>
                                <a href="{{ url($normalizeFooterUrl($item->url)) }}" @if($item->is_external) target="_blank" rel="noopener noreferrer" @endif class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition">
                                    <span class="text-[#FF6B00] text-xs">&rsaquo;</span>
                                    <span>{{ $item->label }}</span>
                                </a>
                            </li>
                        @endforeach
                    @else
                        <li><a href="{{ route('website.page', 'about-us') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>About Mistrida</span></a></li>
                        <li><a href="{{ route('website.page', 'how-it-works') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>How It Works</span></a></li>
                        <li><a href="{{ route('partner.landing') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>Become a Mistri</span></a></li>
                        <li><a href="{{ route('website.contact') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>Contact Us</span></a></li>
                    @endif
                </ul>
            </div>

            {{-- Column 3: Popular Services --}}
            @if ($footerServicesVisible)
                <div class="lg:col-span-2">
                    <h3 class="text-sm font-extrabold text-white flex items-center gap-2">
                        <span class="w-5 h-5 rounded-md bg-[#FF6B00]/15 text-[#FF6B00] flex items-center justify-center text-xs">&#9638;</span>
                        <span>Popular Services</span>
                    </h3>
                    <div class="w-8 h-0.5 bg-[#FF6B00] rounded-full mt-2 mb-4"></div>
                    <ul class="space-y-2.5 text-xs sm:text-sm text-white/80">
                        @foreach ($popularCategories as $fCat)
                            <li>
                                <a href="{{ route('website.services.show', $fCat->slug) }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition">
                                    <span class="w-5 h-5 rounded-md bg-white/10 text-[#FF6B00] flex items-center justify-center text-[10px] shrink-0">&bull;</span>
                                    <span class="truncate">{{ $fCat->name }}</span>
                                </a>
                            </li>
                        @endforeach
                        <li>
                            <a href="{{ route('website.services') }}" class="inline-flex items-center gap-2 font-semibold text-white hover:text-[#FF6B00] transition">
                                <span class="w-5 h-5 rounded-md bg-[#FF6B00]/20 text-[#FF6B00] flex items-center justify-center text-[10px] shrink-0">&rarr;</span>
                                <span>Browse All Services</span>
                            </a>
                        </li>
                    </ul>
                </div>
            @endif

            {{-- Column 4: Support --}}
            <div class="lg:col-span-2">
                <h3 class="text-sm font-extrabold text-white flex items-center gap-2">
                    <span class="w-5 h-5 rounded-md bg-[#FF6B00]/15 text-[#FF6B00] flex items-center justify-center text-xs">?</span>
                    <span>Support</span>
                </h3>
                <div class="w-8 h-0.5 bg-[#FF6B00] rounded-full mt-2 mb-4"></div>
                <ul class="space-y-2.5 text-xs sm:text-sm text-white/80">
                    @if ($supportLinks->isNotEmpty())
                        @foreach ($supportLinks as $sItem)
                            <li>
                                <a href="{{ url($normalizeFooterUrl($sItem->url)) }}" @if($sItem->is_external) target="_blank" rel="noopener noreferrer" @endif class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition">
                                    <span class="text-[#FF6B00]">&rsaquo;</span>
                                    <span>{{ $sItem->label }}</span>
                                </a>
                            </li>
                        @endforeach
                    @else
                        @if (in_array('faq', $publishedCmsSlugs, true))
                            <li><a href="{{ route('website.page', 'faq') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>FAQ</span></a></li>
                        @endif
                        <li><a href="{{ route('website.contact') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>Help Center</span></a></li>
                        <li><a href="{{ route('website.contact') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>Raise a Support Ticket</span></a></li>
                        <li><a href="{{ route('website.page', 'how-it-works') }}" class="inline-flex items-center gap-2 hover:text-[#FF6B00] transition"><span class="text-[#FF6B00]">&rsaquo;</span><span>Service Guidelines</span></a></li>
                    @endif
                </ul>
            </div>

            {{-- Column 5: Need Assistance Card --}}
            @if ($footerInquiryVisible)
                <div class="lg:col-span-3">
                    <div class="rounded-2xl bg-white/10 border border-[#FF6B00]/60 p-5 sm:p-6 space-y-3.5 shadow-lg relative overflow-hidden">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="text-base font-extrabold text-white">{{ $ws['footer_inquiry_heading'] ?? 'Need Assistance?' }}</h3>
                            <span class="w-8 h-8 rounded-xl bg-white/10 text-[#FF6B00] flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                            </span>
                        </div>
                        <p class="text-xs text-white/80 leading-relaxed">
                            {{ $ws['footer_inquiry_description'] ?? 'Have a custom repair request or partnership inquiry? Reach our support team directly.' }}
                        </p>
                        <a
                            href="{{ url($ws['footer_inquiry_cta_url'] ?? '/contact') }}"
                            class="inline-flex items-center justify-center gap-2 w-full rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2.5 text-xs sm:text-sm font-bold text-white shadow-sm transition"
                        >
                            <span>{{ $ws['footer_inquiry_cta_label'] ?? 'Send an Inquiry' }}</span>
                            <span>&rarr;</span>
                        </a>
                    </div>
                </div>
            @endif
        </div>

        {{-- Legal & Policies + Follow Us Row --}}
        @if ($footerLegalVisible || $footerSocialVisible)
            <div class="py-5 border-y border-white/10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                @if ($footerLegalVisible)
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-5">
                        @if ($footerLegalHeadingVisible)
                            <p class="text-xs font-extrabold uppercase tracking-wider text-white flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-[#FF6B00]"></span>
                                <span>Legal &amp; Policies</span>
                            </p>
                        @endif
                        @if ($publishedLegalLinks !== [])
                            <nav aria-label="Legal and Policies" class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-semibold text-white/85">
                                @foreach ($publishedLegalLinks as $lLink)
                                    <a href="{{ route('website.page', $lLink['slug']) }}" class="inline-flex items-center gap-1.5 hover:text-[#FF6B00] transition">
                                        <span class="text-[#FF6B00]">&bull;</span>
                                        <span>{{ $lLink['label'] }}</span>
                                    </a>
                                @endforeach
                            </nav>
                        @else
                            <p class="text-xs text-white/65">Our policies are being updated.</p>
                        @endif
                    </div>
                @endif

                @if ($footerSocialVisible)
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-white flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-[#FF6B00]"></span>
                            <span>{{ $footerSocialHeading }}</span>
                        </span>
                        @if ($footerSocials !== [])
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach ($footerSocials as $sItem)
                                    @if ($sItem['icon_visible'])
                                        <a href="{{ $sItem['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $sItem['name'] }}" title="{{ $sItem['name'] }}" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-[#FF6B00] border border-white/10 flex items-center justify-center text-white transition">
                                            @if ($sItem['platform'] === 'facebook')
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 22v-8h2.7l.4-3h-3.1V9.1c0-.9.3-1.5 1.6-1.5h1.6V4.9c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.4-4 4.1V11H7.7v3h2.6v8h3.2z"/></svg>
                                            @elseif ($sItem['platform'] === 'instagram')
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
                                            @elseif ($sItem['platform'] === 'youtube')
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M21.5 7.5a2.7 2.7 0 00-1.9-1.9C17.9 5.1 12 5.1 12 5.1s-5.9 0-7.6.5A2.7 2.7 0 002.5 7.5 28 28 0 002 12a28 28 0 00.5 4.5 2.7 2.7 0 001.9 1.9c1.7.5 7.6.5 7.6.5s5.9 0 7.6-.5a2.7 2.7 0 001.9-1.9A28 28 0 0022 12a28 28 0 00-.5-4.5zM10 15V9l5 3-5 3z"/></svg>
                                            @elseif ($sItem['platform'] === 'linkedin')
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M6.9 8.5a1.9 1.9 0 110-3.8 1.9 1.9 0 010 3.8zM5.3 19.5V10h3.2v9.5H5.3zm5.2 0V10h3.1v1.3h.1c.4-.8 1.5-1.6 3.1-1.6 3.3 0 3.9 2.2 3.9 5v4.8h-3.2v-4.2c0-1 0-2.3-1.4-2.3s-1.6 1.1-1.6 2.2v4.3h-3.2z"/></svg>
                                            @else
                                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M18.2 3H21l-6.5 7.4L22 21h-5.9l-4.6-6-5.3 6H3.4l7-8L3 3h6l4.2 5.5L18.2 3zm-1 16.2h1.6L8 4.7H6.3l10.9 14.5z"/></svg>
                                            @endif
                                        </a>
                                    @else
                                        <a href="{{ $sItem['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $sItem['name'] }}" class="px-2.5 h-8 rounded-lg bg-white/10 hover:bg-[#FF6B00] border border-white/10 inline-flex items-center justify-center text-[11px] font-semibold text-white transition">
                                            {{ $sItem['name'] }}
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-white/65">Connect with us soon.</p>
                        @endif
                    </div>
                @endif
            </div>
        @endif

        {{-- Bottom Copyright & Trust Bar --}}
        <div class="flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-white/75">
            <p>{{ $resolvedCopyright }}</p>
            @if ($footerTrustVisible)
                <div class="flex flex-wrap items-center justify-center gap-4">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="text-[#FF6B00] font-bold">&#10003;</span>
                        <span>{{ $ws['footer_trust_1'] ?? 'Secure Booking Experience' }}</span>
                    </span>
                    <span class="hidden sm:inline-block h-3.5 w-px bg-white/20"></span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="text-[#FF6B00] font-bold">&#10003;</span>
                        <span>{{ $ws['footer_trust_2'] ?? 'Admin-Approved Partners' }}</span>
                    </span>
                    <span class="hidden sm:inline-block h-3.5 w-px bg-white/20"></span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="text-[#FF6B00] font-bold">&#10003;</span>
                        <span>{{ $ws['footer_trust_3'] ?? 'Booking Status Updates' }}</span>
                    </span>
                </div>
            @endif
        </div>
    </div>
</footer>
@endif
