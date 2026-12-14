<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.bookings.index') }}" class="hover:text-[#092D55]">Bookings</a> /
            <span class="text-[#092D55] font-semibold">Assignment &amp; History</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Booking Assignments &amp; Status History</h1>
        <p class="mt-1 text-sm text-slate-600">Audit trail of consent-verified Mistri reassignments and booking status transitions.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Consent-Based Reassignments</h2>
            @if ($reassignments->count() === 0)
                <p class="text-xs text-slate-500">No booking reassignments recorded yet.</p>
            @else
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($reassignments as $re)
                        <li class="py-2.5">
                            <p class="font-semibold text-[#092D55]">{{ $re->booking?->booking_number }}: {{ $re->fromMistri?->name }} &rarr; {{ $re->toMistri?->name }}</p>
                            <p class="text-slate-600">Consent: {{ $re->consent_method }} by {{ $re->actor?->name }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Recent Status Transitions</h2>
            @if ($histories->count() === 0)
                <p class="text-xs text-slate-500">No booking status transitions recorded yet.</p>
            @else
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($histories as $h)
                        <li class="py-2 flex justify-between gap-2">
                            <span><span class="font-mono font-semibold text-[#092D55]">{{ $h->booking?->booking_number }}</span>: {{ $h->from_status ?? 'new' }} &rarr; {{ $h->to_status }}</span>
                            <span class="text-slate-400">{{ $h->created_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
