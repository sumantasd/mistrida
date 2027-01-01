@props(['class' => ''])
@php
    $contact = app(\App\Services\BusinessContactService::class)->get();
@endphp
<span {{ $attributes->merge(['class' => $class]) }}>{{ $contact['full_address'] }}</span>
