@extends('layouts.admin')
@section('title', 'Payment Details')
@section('page_title', 'Payment Details')
@section('content')
    <livewire:admin.finance.show :payment="$payment" />
@endsection
