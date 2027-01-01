@props([
    'variant' => 'card', // 'topbar' | 'footer' | 'card'
    'placement' => null,
    'links' => null,
])

@php
    $resolvedPlacement = $placement ?? ($variant === 'footer' ? 'footer' : null);
    $items = is_array($links)
        ? $links
        : app(\App\Services\Admin\WebsiteCmsService::class)->getActiveSocialLinks($resolvedPlacement);
@endphp

@if ($items !== [])
    <div {{ $attributes->merge([
        'class' => match ($variant) {
            'topbar' => 'flex items-center gap-2',
            'footer' => 'flex flex-wrap items-center gap-2.5',
            default => 'flex flex-wrap items-center gap-2.5',
        },
        'aria-label' => 'Social Media',
    ]) }}>
        @foreach ($items as $item)
            @php
                $platform = $item['platform'];
                $label = $item['name'];
                $url = $item['url'];
                $linkClass = match ($variant) {
                    'topbar' => 'w-6 h-6 rounded-full bg-white/10 hover:bg-[#FF6B00] text-white flex items-center justify-center transition',
                    'footer' => 'w-9 h-9 rounded-lg bg-white/10 hover:bg-[#FF6B00] border border-white/10 flex items-center justify-center text-white transition',
                    default => 'w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 hover:bg-[#FF6B00] hover:border-[#FF6B00] text-[#0A2540] hover:text-white flex items-center justify-center transition shadow-2xs',
                };
                $iconSize = $variant === 'topbar' ? 'w-3.5 h-3.5' : 'w-4.5 h-4.5';
            @endphp

            @if ($variant === 'footer' && isset($item['icon_visible']) && ! $item['icon_visible'])
                <a
                    href="{{ $url }}"
                    target="_blank" rel="noopener noreferrer"
                    aria-label="{{ $label }}"
                    class="px-2.5 h-8 rounded-lg bg-white/10 hover:bg-[#FF6B00] border border-white/10 inline-flex items-center justify-center text-[11px] font-semibold text-white transition"
                >
                    {{ $label }}
                </a>
            @else
                <a
                    href="{{ $url }}"
                    target="_blank" rel="noopener noreferrer"
                    aria-label="{{ $label }}"
                    title="{{ $label }}"
                    class="{{ $linkClass }}"
                >
                    @if ($platform === 'facebook')
                        <svg class="{{ $iconSize }}" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M13.5 22v-8h2.7l.4-3h-3.1V9.1c0-.9.3-1.5 1.6-1.5h1.6V4.9c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.4-4 4.1V11H7.7v3h2.6v8h3.2z"/>
                        </svg>
                    @elseif ($platform === 'instagram')
                        <svg class="{{ $iconSize }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18" rx="5"/>
                            <circle cx="12" cy="12" r="4"/>
                            <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
                        </svg>
                    @elseif ($platform === 'youtube')
                        <svg class="{{ $iconSize }}" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M21.5 7.5a2.7 2.7 0 00-1.9-1.9C17.9 5.1 12 5.1 12 5.1s-5.9 0-7.6.5A2.7 2.7 0 002.5 7.5 28 28 0 002 12a28 28 0 00.5 4.5 2.7 2.7 0 001.9 1.9c1.7.5 7.6.5 7.6.5s5.9 0 7.6-.5a2.7 2.7 0 001.9-1.9A28 28 0 0022 12a28 28 0 00-.5-4.5zM10 15V9l5 3-5 3z"/>
                        </svg>
                    @elseif ($platform === 'linkedin')
                        <svg class="{{ $iconSize }}" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6.9 8.5a1.9 1.9 0 110-3.8 1.9 1.9 0 010 3.8zM5.3 19.5V10h3.2v9.5H5.3zm5.2 0V10h3.1v1.3h.1c.4-.8 1.5-1.6 3.1-1.6 3.3 0 3.9 2.2 3.9 5v4.8h-3.2v-4.2c0-1 0-2.3-1.4-2.3s-1.6 1.1-1.6 2.2v4.3h-3.2z"/>
                        </svg>
                    @elseif ($platform === 'whatsapp')
                        <svg class="{{ $iconSize }}" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2zm5.8 14.12c-.24.68-1.4 1.3-1.95 1.38-.5.07-1.13.1-1.82-.12-.42-.13-.96-.31-1.65-.61-2.9-1.25-4.79-4.18-4.94-4.38-.14-.19-1.18-1.57-1.18-3 0-1.43.75-2.13 1.01-2.42.27-.29.58-.36.78-.36.19 0 .39 0 .56.01.18.01.42-.07.66.5.24.59.83 2.03.9 2.18.07.14.12.31.02.5-.1.19-.15.31-.29.48-.15.17-.31.38-.44.51-.15.15-.3.31-.13.61.17.29.77 1.27 1.65 2.05 1.13 1.01 2.09 1.32 2.38 1.47.29.14.46.12.63-.07.17-.19.73-.85.93-1.14.19-.29.39-.24.66-.14.27.1 1.7.8 1.99.95.29.14.48.22.55.34.07.12.07.69-.17 1.37z"/>
                        </svg>
                    @else
                        <svg class="{{ $variant === 'topbar' ? 'w-3 h-3' : 'w-4 h-4' }}" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M18.2 3H21l-6.5 7.4L22 21h-5.9l-4.6-6-5.3 6H3.4l7-8L3 3h6l4.2 5.5L18.2 3zm-1 16.2h1.6L8 4.7H6.3l10.9 14.5z"/>
                        </svg>
                    @endif
                </a>
            @endif
        @endforeach
    </div>
@endif
