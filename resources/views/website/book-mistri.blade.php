@extends('layouts.website')

@section('content')
    <div class="bg-[#F8FAFC] border-t border-slate-100">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
            <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500">
                <a href="{{ route('website.home') }}" class="hover:text-[#FF7900] transition">Home</a>
                <span>&gt;</span>
                <a href="{{ route('website.services.mistris', $service->slug) }}" class="hover:text-[#FF7900] transition">{{ $service->name }}</a>
                <span>&gt;</span>
                <span class="text-[#092D55] font-semibold">Book {{ $profile->user?->name }}</span>
            </nav>

            <livewire:website.book-mistri :service="$service" :profile="$profile" />
        </div>
    </div>
@endsection
