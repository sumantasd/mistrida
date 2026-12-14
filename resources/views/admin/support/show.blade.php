@extends('layouts.admin')
@section('title', 'Support Ticket #' . $ticket->ticket_number)
@section('page_title', 'Support Ticket #' . $ticket->ticket_number)
@section('content')
    <livewire:admin.support.show :ticket="$ticket" />
@endsection
