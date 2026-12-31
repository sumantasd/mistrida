@extends('errors.layout')

@section('code', '419')
@section('title', 'Session Expired')
@section('message', 'Your page session has expired for security reasons. Please refresh the page and try again.')

@section('actions')
    <button type="button" onclick="window.location.reload()" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-sm font-bold transition cursor-pointer">
        Refresh Page
    </button>
    <a href="{{ url('/') }}" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-[#082B46] text-sm font-bold transition">
        Go to Homepage
    </a>
@endsection
