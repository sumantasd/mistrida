@extends('errors.layout')

@section('code', '503')
@section('title', 'Scheduled Maintenance')
@section('message', 'Mistri Da is undergoing brief maintenance to serve you better. Please check back in a few minutes.')

@section('actions')
    <button type="button" onclick="window.location.reload()" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-sm font-bold transition cursor-pointer">
        Try Again
    </button>
@endsection
