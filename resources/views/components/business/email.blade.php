@props(['class' => 'hover:text-[#FF6B00] transition'])
@php
    $contact = app(\App\Services\BusinessContactService::class)->get();
@endphp
<a href="{{ $contact['email_href'] }}" {{ $attributes->merge(['class' => $class]) }}>{{ $contact['email'] }}</a>
