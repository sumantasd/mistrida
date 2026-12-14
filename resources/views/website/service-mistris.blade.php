@extends('layouts.website')

@push('structured_data')
    @include('website.partials.breadcrumb-schema', ['items' => array_values(array_filter([
        ['name' => 'Home', 'url' => route('website.home')],
        ['name' => 'Services', 'url' => route('website.services')],
        $service->category ? ['name' => $service->category->name, 'url' => route('website.services.show', $service->category->slug)] : null,
        ['name' => $service->name, 'url' => route('website.services.mistris', $service->slug)],
    ]))])
@endpush

@section('content')
    <div class="bg-[#F5F8FC] border-t border-slate-100">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6 lg:py-8 space-y-4 lg:space-y-6">
            <nav aria-label="Breadcrumb" class="hidden lg:flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500">
                <a href="{{ route('website.home') }}" class="inline-flex items-center gap-1.5 hover:text-[#FF7900] transition">
                    <svg class="w-3.5 h-3.5 text-[#092D55]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
                    </svg>
                    <span>Home</span>
                </a>
                <span>&gt;</span>
                <a href="{{ route('website.services') }}" class="hover:text-[#FF7900] transition">Services</a>
                @if ($service->category)
                    <span>&gt;</span>
                    <a href="{{ route('website.services.show', $service->category->slug) }}" class="hover:text-[#FF7900] transition">{{ $service->category->name }}</a>
                @endif
                <span>&gt;</span>
                <span class="text-[#092D55] font-semibold">{{ $service->name }} &mdash; Choose Mistri</span>
            </nav>

            <livewire:website.available-mistris :service="$service" />
        </div>
    </div>
@endsection
