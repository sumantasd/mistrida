@extends('layouts.website')

@section('content')
    <div class="bg-[#F8FAFC] border-t border-slate-100">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pt-5 pb-4 sm:py-10 space-y-6">
            <nav aria-label="Breadcrumb" class="hidden lg:flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500">
                <a href="{{ route('website.home') }}" class="hover:text-[#FF7900] transition">Home</a>
                <span>&gt;</span>
                <a href="{{ route('website.services.mistris', $service->slug) }}" class="hover:text-[#FF7900] transition">{{ $service->name }}</a>
                <span>&gt;</span>
                <span class="text-[#092D55] font-semibold">Book {{ $profile->user?->name }}</span>
            </nav>

            @if (! ($locationEligible ?? true))
                <div class="rounded-2xl bg-white border border-amber-200 p-8 text-center space-y-3 shadow-xs">
                    <h1 class="text-lg font-extrabold text-[#0A2540]">No service provider available in this location.</h1>
                    <p class="text-sm text-slate-600">
                        {{ $profile->user?->name }} does not serve your selected location. Please choose an eligible professional in your area or change your location.
                    </p>
                    <a href="{{ route('website.services.mistris', $service->slug) }}" class="inline-flex items-center justify-center rounded-xl bg-[#FF6B00] px-5 py-2.5 text-sm font-bold text-white">
                        Browse Available Mistris
                    </a>
                </div>
            @else
                <livewire:website.book-mistri :service="$service" :profile="$profile" />
            @endif
        </div>
    </div>
@endsection
