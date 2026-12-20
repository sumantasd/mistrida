@extends('layouts.website')

@section('content')
    <div class="bg-[#F5F8FC] border-t border-slate-100 min-h-[70vh]">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 lg:py-10">
            <livewire:customer.subscriptions />
        </div>
    </div>
@endsection
