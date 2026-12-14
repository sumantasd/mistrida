@extends('layouts.admin')

@section('title', 'Mistri Details')
@section('page_title', 'Mistri Details')

@section('content')
    <livewire:admin.mistris.show :mistri-id="$user->id" />
@endsection
