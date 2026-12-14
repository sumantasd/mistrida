@extends('layouts.admin')
@section('title', 'Booking Details')
@section('page_title', 'Booking Details')
@section('content')
    <livewire:admin.bookings.show :booking-id="$booking->id" />
@endsection
