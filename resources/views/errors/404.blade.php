@extends('errors.layout')

@section('code', '404')
@section('title', 'Page Not Found')
@section('message', 'The page you are looking for may have been moved, renamed, or is temporarily unavailable.')

@section('actions')
    <a href="{{ url('/') }}" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-sm font-bold transition">
        Go to Homepage
    </a>
    <a href="{{ url('/services') }}" class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-[#082B46] text-sm font-bold transition">
        Browse Services
    </a>
@endsection
