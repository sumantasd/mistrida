@extends('layouts.admin')
@section('title', 'Service Details')
@section('page_title', 'Service Details')
@section('content')
    <livewire:admin.services.show :service-id="$service->id" />
@endsection
