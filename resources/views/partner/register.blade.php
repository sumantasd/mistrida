@extends('layouts.partner-guest')

@section('title', 'Partner Registration | Mistri Da Partner Portal')

@section('content')
    @include('partner.partials.auth-portal', ['initialTab' => 'register'])
@endsection
