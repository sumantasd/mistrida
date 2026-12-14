@extends('layouts.admin')

@section('title', 'Customer Details')
@section('page_title', 'Customer Details')

@section('content')
    <livewire:admin.customers.show :customer-id="$user->id" />
@endsection
