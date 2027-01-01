@extends('layouts.website')

@section('content')
@php
    $legalSlugs = array_keys(\App\Services\Admin\WebsiteCmsService::LEGAL_PAGES);
    $isLegalPage = in_array($page->slug, $legalSlugs, true);
    $rawContent = (string) (preg_replace('#href=(["\'])/pages/([a-z0-9-]+)\1#i', 'href=$1/$2$1', (string) $page->content) ?? $page->content);
    $rawContent = app(\App\Services\Admin\WebsiteCmsService::class)->resolveCompanyTokens($rawContent);
    $tocItems = [];
    $processedContent = $rawContent;

    if (trim($rawContent) !== '') {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div id="cms-legal-root">'.$rawContent.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        $h2Nodes = $dom->getElementsByTagName('h2');
        $idx = 0;
        foreach ($h2Nodes as $node) {
            $idx++;
            $headingText = trim((string) $node->textContent);
            if ($headingText === '') {
                continue;
            }
            $anchorId = 'section-'.$idx;
            $node->setAttribute('id', $anchorId);
            $node->setAttribute('class', trim($node->getAttribute('class').' scroll-mt-24'));
            $tocItems[] = [
                'id' => $anchorId,
                'label' => $headingText,
            ];
        }

        $root = $dom->getElementById('cms-legal-root');
        if ($root !== null) {
            $innerHtml = '';
            foreach ($root->childNodes as $child) {
                $innerHtml .= $dom->saveHTML($child);
            }
            $processedContent = $innerHtml;
        }
    }

    $hasToc = count($tocItems) >= 2;
    $lastUpdatedDate = $page->published_at ?? $page->updated_at;
@endphp

@if ($page->slug === 'how-it-works')
    @include('website.partials.cms-how-it-works')
@elseif ($page->slug === 'about-us')
    @include('website.partials.cms-about-us')
@elseif ($page->slug === 'faq')
    @include('website.partials.cms-faq')
@else
<div id="legal-page-top" class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- Page Header / Hero --}}
    <section class="relative overflow-hidden bg-[#0A2540] text-white">
        <div class="pointer-events-none absolute -top-16 -right-16 w-64 h-64 rounded-full bg-[#FF6B00]/15 blur-2xl"></div>
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-11 relative z-10">
            <nav aria-label="Breadcrumb" class="hidden lg:flex flex-wrap items-center gap-1.5 text-xs text-white/75 mb-3">
                <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                <span>/</span>
                @if ($isLegalPage)
                    <span>Legal</span>
                    <span>/</span>
                @endif
                <span class="text-white font-semibold">{{ $page->title }}</span>
            </nav>

            <div class="max-w-3xl space-y-2.5">
                <div class="w-12 h-1 bg-[#FF6B00] rounded-full"></div>
                <h1 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight leading-tight">
                    {{ $page->title }}
                </h1>
                @if (!empty($page->meta_description))
                    <p class="text-xs sm:text-sm lg:text-base text-white/80 leading-relaxed">
                        {{ $page->meta_description }}
                    </p>
                @endif
                @if ($isLegalPage)
                    <p class="pt-1 inline-flex flex-wrap items-center gap-2 text-[11px] font-semibold text-[#FF9B4D]">
                        <span class="w-2 h-2 rounded-full bg-[#FF6B00]"></span>
                        <span>Effective Date: 01 January 2027 &bull; Last Updated: 01 January 2027</span>
                    </p>
                @elseif ($lastUpdatedDate)
                    <p class="pt-1 inline-flex items-center gap-2 text-[11px] font-semibold text-[#FF9B4D]">
                        <span class="w-2 h-2 rounded-full bg-[#FF6B00]"></span>
                        <span>Last Updated: {{ $lastUpdatedDate->format('d M Y') }}</span>
                    </p>
                @endif
            </div>
        </div>
    </section>

    {{-- Main Content --}}
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10">
        @if ($hasToc)
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
                {{-- Mobile Collapsible Table of Contents (< lg) --}}
                <div class="lg:hidden">
                    <details class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden group">
                        <summary class="px-4 py-3.5 text-xs sm:text-sm font-extrabold text-[#0A2540] flex items-center justify-between cursor-pointer select-none">
                            <span class="inline-flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-[#FF6B00]"></span>
                                <span>Table of Contents ({{ count($tocItems) }} Sections)</span>
                            </span>
                            <svg class="w-4 h-4 text-slate-500 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </summary>
                        <nav aria-label="Mobile Table of Contents" class="px-4 pb-4 pt-1 border-t border-slate-100 space-y-1.5">
                            @foreach ($tocItems as $item)
                                <a href="#{{ $item['id'] }}" class="block rounded-xl px-3 py-2 text-xs font-semibold text-[#0A2540]/80 hover:bg-[#FFF4E8] hover:text-[#FF6B00] transition">
                                    {{ $item['label'] }}
                                </a>
                            @endforeach
                        </nav>
                    </details>
                </div>

                {{-- Desktop Sticky Table of Contents (lg+) --}}
                <aside class="hidden lg:block lg:col-span-4 lg:sticky lg:top-24">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-3">
                        <div class="pb-2.5 border-b border-slate-100">
                            <p class="text-xs font-extrabold uppercase tracking-wider text-[#0A2540]">On This Page</p>
                            <div class="w-8 h-0.5 bg-[#FF6B00] rounded-full mt-1.5"></div>
                        </div>
                        <nav aria-label="Table of Contents" id="legal-desktop-toc" class="space-y-1">
                            @foreach ($tocItems as $index => $item)
                                <a href="#{{ $item['id'] }}"
                                   data-toc-link="{{ $item['id'] }}"
                                   class="block rounded-xl px-3 py-2 text-xs font-semibold transition {{ $index === 0 ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:bg-slate-50 hover:text-[#0A2540]' }}">
                                    {{ $item['label'] }}
                                </a>
                            @endforeach
                        </nav>
                    </div>
                </aside>

                {{-- Policy Article Body --}}
                <article class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 p-5 sm:p-8 shadow-xs space-y-6 min-w-0">
                    @if ($page->featured_image_path)
                        <img src="{{ asset('storage/'.$page->featured_image_path) }}" alt="{{ $page->title }}" class="w-full max-h-80 object-cover rounded-xl" />
                    @endif

                    <div class="prose prose-slate max-w-none text-sm leading-relaxed text-slate-700 break-words [&_h2]:text-lg [&_h2]:sm:text-xl [&_h2]:font-extrabold [&_h2]:text-[#0A2540] [&_h2]:mt-7 [&_h2]:mb-3 [&_h2]:pb-2 [&_h2]:border-b [&_h2]:border-slate-100 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_ol]:space-y-2 [&_a]:text-[#FF6B00] [&_a]:font-semibold [&_a]:underline [&_em]:block [&_em]:mt-3 [&_em]:rounded-xl [&_em]:bg-[#FFF4E8] [&_em]:border [&_em]:border-[#FF6B00]/25 [&_em]:px-3.5 [&_em]:py-2.5 [&_em]:text-xs [&_em]:not-italic [&_em]:text-[#0A2540]">
                        {!! $processedContent !!}
                    </div>

                    <div class="pt-5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                        <a href="{{ route('website.contact') }}" class="text-xs font-bold text-[#0A2540] hover:text-[#FF6B00] transition">
                            Questions? Contact Mistri Da Support &rarr;
                        </a>
                        <a href="#legal-page-top" class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 hover:bg-[#FFF4E8] px-3.5 py-2 text-xs font-bold text-[#0A2540] hover:text-[#FF6B00] transition">
                            <span>Back to Top</span>
                            <span>&uarr;</span>
                        </a>
                    </div>
                </article>
            </div>
        @else
            {{-- Centered Single-Column Layout for Short Pages --}}
            <article class="max-w-3xl mx-auto bg-white rounded-2xl border border-slate-200 p-5 sm:p-8 shadow-xs space-y-6 min-w-0">
                @if ($page->featured_image_path)
                    <img src="{{ asset('storage/'.$page->featured_image_path) }}" alt="{{ $page->title }}" class="w-full max-h-80 object-cover rounded-xl" />
                @endif
                <div class="prose prose-slate max-w-none text-sm leading-relaxed text-slate-700 break-words [&_h2]:text-lg [&_h2]:font-extrabold [&_h2]:text-[#0A2540] [&_h2]:mt-6 [&_h2]:mb-2 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1.5 [&_a]:text-[#FF6B00] [&_a]:font-semibold [&_a]:underline">
                    {!! $processedContent !!}
                </div>
                <div class="pt-4 border-t border-slate-100 flex justify-end">
                    <a href="#legal-page-top" class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 hover:bg-[#FFF4E8] px-3.5 py-2 text-xs font-bold text-[#0A2540] hover:text-[#FF6B00] transition">
                        <span>Back to Top</span>
                        <span>&uarr;</span>
                    </a>
                </div>
            </article>
        @endif
    </div>
</div>

@if ($hasToc)
<script>
(() => {
    const tocLinks = Array.from(document.querySelectorAll('[data-toc-link]'));
    if (tocLinks.length === 0 || !('IntersectionObserver' in window)) return;

    const setActive = (id) => {
        tocLinks.forEach((link) => {
            const active = link.getAttribute('data-toc-link') === id;
            link.className = 'block rounded-xl px-3 py-2 text-xs font-semibold transition ' +
                (active ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:bg-slate-50 hover:text-[#0A2540]');
        });
    };

    const observer = new IntersectionObserver((entries) => {
        const visible = entries.find((e) => e.isIntersecting);
        if (visible?.target?.id) setActive(visible.target.id);
    }, { rootMargin: '-96px 0px -65% 0px', threshold: 0.1 });

    tocLinks.forEach((link) => {
        const target = document.getElementById(link.getAttribute('data-toc-link'));
        if (target) observer.observe(target);
    });
})();
</script>
@endif
@endif
@endsection
