@extends('layouts.admin')

@section('title', 'Archived Mistri Details')
@section('page_title', 'Archived Mistri Details')

@section('content')
    <livewire:admin.mistris.archived-show :userId="$userId" />
@endsection
