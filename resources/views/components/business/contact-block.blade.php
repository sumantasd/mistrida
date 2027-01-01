@props(['class' => 'space-y-2 text-sm'])
@php
    $contact = app(\App\Services\BusinessContactService::class)->get();
@endphp
<div {{ $attributes->merge(['class' => $class]) }}>
    <p class="font-bold text-[#0A2540]">{{ $contact['business_name'] }}</p>
    <p><span class="font-semibold">Phone:</span> <x-business.phone class="text-[#0A2540] hover:text-[#FF6B00] underline-offset-2 hover:underline" /></p>
    <p><span class="font-semibold">Email:</span> <x-business.email class="text-[#0A2540] hover:text-[#FF6B00] underline-offset-2 hover:underline" /></p>
    <p><span class="font-semibold">Address:</span> <x-business.address /></p>
</div>
