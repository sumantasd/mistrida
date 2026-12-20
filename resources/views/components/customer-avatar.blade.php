@props([
    'user' => null,
    'sizeClass' => 'w-11 h-11',
    'textClass' => 'text-sm',
    'fallback' => 'illustration',
    'lazy' => false,
    'alt' => null,
])

@php
    $uploadedUrl = \App\Support\CustomerAvatar::url($user);
    $initials = \App\Support\CustomerAvatar::initials($user);
    $altText = $alt ?? ($user?->name ? $user->name.' avatar' : 'Customer Avatar');
@endphp

@if ($uploadedUrl)
    <img
        src="{{ $uploadedUrl }}"
        alt="{{ $altText }}"
        @if ($lazy) loading="lazy" @endif
        {{ $attributes->merge(['class' => "{$sizeClass} rounded-full object-cover shrink-0"]) }}
    >
@elseif ($fallback === 'initials')
    <span {{ $attributes->merge(['class' => "{$sizeClass} rounded-full bg-[#FF6B00] text-white inline-flex items-center justify-center font-extrabold {$textClass} shrink-0"]) }}>
        {{ $initials }}
    </span>
@else
    <img
        src="{{ asset(\App\Support\CustomerAvatar::FALLBACK_PATH) }}"
        alt="{{ $altText }}"
        @if ($lazy) loading="lazy" @endif
        {{ $attributes->merge(['class' => "{$sizeClass} rounded-full object-contain shrink-0"]) }}
    >
@endif
