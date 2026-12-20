@extends('layouts.partner-guest')

@section('title', 'Partner Login | Mistri Da Partner Portal')

@section('content')
    @include('partner.partials.auth-portal', ['initialTab' => 'login'])
@endsection
