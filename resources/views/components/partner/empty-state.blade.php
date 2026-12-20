@props([
    'title' => 'Nothing here yet',
    'message' => '',
    'iconPath' => 'M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4',
])

<div {{ $attributes->merge(['class' => 'rounded-2xl bg-white border border-slate-200/80 p-8 text-center shadow-2xs']) }}>
    <div class="mx-auto w-11 h-11 rounded-2xl bg-[#F4F7FA] text-[#0C2942] flex items-center justify-center mb-3">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPath }}" />
        </svg>
    </div>
    <p class="text-sm font-extrabold text-[#0C2942]">{{ $title }}</p>
    @if ($message !== '')
        <p class="text-xs text-[#718096] mt-1 max-w-sm mx-auto">{{ $message }}</p>
    @endif
    @if (isset($action))
        <div class="mt-4">{{ $action }}</div>
    @endif
</div>
