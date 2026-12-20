@props([
    'flashMessage' => null,
    'errorMessage' => null,
])

@if ($flashMessage)
    <div role="status" class="rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800 flex items-center gap-2.5 shadow-2xs">
        <svg class="w-4 h-4 shrink-0 text-[#079669]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span>{{ $flashMessage }}</span>
    </div>
@endif

@if ($errorMessage)
    <div role="alert" class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs sm:text-sm font-semibold text-rose-800 flex items-center gap-2.5 shadow-2xs">
        <svg class="w-4 h-4 shrink-0 text-[#DC3545]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span>{{ $errorMessage }}</span>
    </div>
@endif
