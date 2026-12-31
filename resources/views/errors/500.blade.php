@extends('errors.layout')

@section('code', '500')
@section('title', 'Something Went Wrong')
@section('message', 'We encountered an unexpected issue while processing your request. Our team has been notified and is working on it.')

@section('actions')
    <a href="{{ url('/') }}" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-sm font-bold transition">
        Go to Homepage
    </a>
    <button type="button" onclick="window.history.back()" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-[#082B46] text-sm font-bold transition cursor-pointer">
        Go Back
    </button>
@endsection
