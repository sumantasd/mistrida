@extends('layouts.website')

@section('content')
    @include('website.partials.auth-portal', ['initialTab' => 'login'])
@endsection
