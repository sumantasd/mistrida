@extends('layouts.admin')

@section('title', 'KYC Application Review')
@section('page_title', 'KYC Application Review')

@section('content')
    <livewire:admin.kyc.show :profile-id="$mistriProfile->id" />
@endsection
