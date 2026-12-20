@props([
    'title',
    'subtitle' => null,
    'eyebrow' => null,
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3']) }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="text-[11px] font-extrabold uppercase tracking-wider text-[#F47716]">{{ $eyebrow }}</p>
        @endif
        <h1 class="text-lg sm:text-2xl font-extrabold text-[#0C2942] tracking-tight">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-xs sm:text-sm text-[#718096] mt-0.5 leading-relaxed">{{ $subtitle }}</p>
        @endif
    </div>
    @if (isset($actions))
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            {{ $actions }}
        </div>
    @endif
</div>
