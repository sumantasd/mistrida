@extends('layouts.partner')

@section('content')
<div class="max-w-2xl mx-auto py-6 space-y-5">
    @php
        $statusLabel = $applicationStatus->label();
        $badgeColor = match ($applicationStatus) {
            \App\Enums\PartnerApplicationStatus::Rejected, \App\Enums\PartnerApplicationStatus::Suspended => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-amber-50 text-amber-800 border-amber-200',
        };
    @endphp

    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-xs space-y-4">
        <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-bold {{ $badgeColor }}">
            Application Status: {{ $statusLabel }}
        </span>

        @if ($applicationStatus === \App\Enums\PartnerApplicationStatus::Rejected)
            <h1 class="text-xl font-extrabold text-[#0A2540]">Application Requires Updates</h1>
            <p class="text-sm text-slate-600">
                Your partner application was rejected.
                @if ($profile->kyc_rejection_reason)
                    Reason: <strong>{{ $profile->kyc_rejection_reason }}</strong>
                @endif
            </p>
            <a href="{{ route('partner.onboarding') }}" class="inline-flex items-center rounded-xl bg-[#FF6B00] px-5 py-2.5 text-xs font-extrabold text-white">
                Update &amp; Resubmit Application
            </a>
        @elseif ($applicationStatus === \App\Enums\PartnerApplicationStatus::Suspended)
            <h1 class="text-xl font-extrabold text-[#0A2540]">Partner Account Suspended</h1>
            <p class="text-sm text-slate-600">
                Your partner account is currently suspended and cannot receive bookings. Please contact Mistri Da support.
            </p>
            <a href="{{ route('partner.support') }}" class="inline-flex items-center rounded-xl bg-[#0A2540] px-5 py-2.5 text-xs font-extrabold text-white">
                Contact Partner Support
            </a>
        @else
            <h1 class="text-xl font-extrabold text-[#0A2540]">Application Under Admin Review</h1>
            <p class="text-sm text-slate-600">
                Thank you for submitting your Mistri Da Partner application ({{ $profile->provider_code }}). Our team is reviewing your profile, KYC documents, and bank details. Booking participation unlocks once approved.
            </p>
            <div class="flex flex-wrap gap-3 pt-1">
                <a href="{{ route('partner.profile') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-[#0A2540]">
                    View Profile
                </a>
                <a href="{{ route('partner.kyc') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-[#0A2540]">
                    View KYC Documents
                </a>
            </div>
        @endif
    </div>
</div>
@endsection
