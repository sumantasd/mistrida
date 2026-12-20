@extends('layouts.partner-guest')

@section('title', 'Mistri Da Partner Portal | Grow Your Service Business')

@section('content')
    @include('partner.partials.auth-portal', ['initialTab' => 'login'])
@endsection
