@extends('layouts.website')

@push('structured_data')
    @include('website.partials.breadcrumb-schema', ['items' => [
        ['name' => 'Home', 'url' => route('website.home')],
        ['name' => 'Services', 'url' => route('website.services')],
        ['name' => $category->name, 'url' => route('website.services.show', $category->slug)],
    ]])
@endpush

@section('content')
    <div class="bg-[#F5F8FC] border-t border-slate-100">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6 lg:py-8">
            <livewire:website.category-details :category="$category" />
        </div>
    </div>
@endsection
