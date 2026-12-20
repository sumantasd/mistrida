@props([
    'label',
    'value',
    'valueClass' => 'text-[#0C2942]',
    'iconPath' => null,
    'accent' => false,
    'hint' => null,
])

<div {{ $attributes->merge([
    'class' => $accent
        ? 'rounded-2xl bg-[#0C2942] text-white p-4 shadow-xs flex flex-col justify-between gap-1.5'
        : 'rounded-2xl bg-white border border-slate-200/80 p-4 shadow-2xs flex flex-col justify-between gap-1.5',
]) }}>
    <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] font-bold uppercase tracking-wider {{ $accent ? 'text-white/75' : 'text-[#718096]' }}">{{ $label }}</p>
        @if ($iconPath)
            <span class="w-7 h-7 rounded-xl inline-flex items-center justify-center shrink-0 {{ $accent ? 'bg-white/10 text-[#F47716]' : 'bg-[#F4F7FA] text-[#0C2942]' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPath }}" />
                </svg>
            </span>
        @endif
    </div>
    <p class="text-xl sm:text-2xl font-extrabold tracking-tight {{ $accent ? 'text-[#F47716]' : $valueClass }}">{{ $value }}</p>
    @if ($hint)
        <p class="text-[11px] {{ $accent ? 'text-white/70' : 'text-[#718096]' }}">{{ $hint }}</p>
    @endif
</div>
