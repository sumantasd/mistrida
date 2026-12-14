<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Booking Management</h1>
        <p class="text-xs sm:text-sm text-slate-600">Review customer-selected booking requests, update job progress, and record Pay on Service.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800">{{ $errorMessage }}</div>
    @endif

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2">
        @foreach ([
            'requests' => 'New Requests',
            'accepted' => 'Accepted',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'closed' => 'Rejected / Cancelled',
        ] as $key => $label)
            <button
                type="button"
                wire:click="setTab('{{ $key }}')"
                class="rounded-[12px] px-4 py-2 text-xs font-bold transition cursor-pointer {{ $tab === $key ? 'bg-[#0A2540] text-white' : 'bg-white border border-slate-200 text-[#0A2540] hover:border-[#FF6B00]' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Rejection Modal/Inline Box --}}
    @if ($rejectingBookingId !== null)
        <div class="rounded-[16px] bg-rose-50 border border-rose-200 p-4 sm:p-5 space-y-3">
            <h2 class="text-sm font-extrabold text-rose-900">Reject Booking Request</h2>
            <p class="text-xs text-rose-800">Provide a clear reason. The customer will be notified and can choose another Mistri.</p>
            <textarea rows="2" wire:model="rejectionReason" class="w-full rounded-[12px] border border-rose-200 bg-white px-3 py-2 text-xs" placeholder="Reason for rejection (min 5 characters)"></textarea>
            @error('rejectionReason') <p class="text-xs text-rose-700">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <button type="button" wire:click="rejectBooking" class="rounded-[12px] bg-rose-600 px-4 py-2 text-xs font-bold text-white cursor-pointer">Confirm Reject</button>
                <button type="button" wire:click="$set('rejectingBookingId', null)" class="rounded-[12px] bg-white border border-slate-200 px-4 py-2 text-xs font-bold text-slate-700 cursor-pointer">Cancel</button>
            </div>
        </div>
    @endif

    {{-- Booking Cards --}}
    <div class="space-y-3.5">
        @forelse ($bookings as $booking)
            @php
                $latestPayment = $booking->payments->sortByDesc('id')->first();
            @endphp
            <article class="rounded-[16px] bg-white border border-slate-200 p-4 sm:p-5 shadow-xs space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <span class="text-[11px] font-bold text-[#FF6B00]">{{ $booking->booking_number }}</span>
                        <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">{{ $booking->service_name_snapshot ?: $booking->service?->name }}</h2>
                        <p class="text-xs text-slate-500">Customer: {{ $booking->customer?->name ?? 'Customer' }} &middot; {{ $booking->serviceArea?->city?->name ?? '' }} {{ $booking->address_snapshot['address_line'] ?? '' }}</p>
                    </div>
                    <div class="text-left sm:text-right">
                        <span class="inline-block px-2.5 py-1 rounded-full bg-slate-100 text-[11px] font-bold text-[#0A2540]">{{ ucfirst(str_replace('_', ' ', $booking->status->value)) }}</span>
                        <p class="mt-1 text-sm font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) ($booking->estimated_total_snapshot ?? 0), 2) }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100 text-xs">
                    <span class="text-slate-600">
                        Scheduled: <strong>{{ $booking->scheduled_date?->format('d M Y') }}</strong> {{ $booking->scheduled_time }}
                        @if ($latestPayment)
                            &middot; Payment: <strong>{{ strtoupper(str_replace('_', ' ', $latestPayment->payment_method->value)) }} ({{ ucfirst($latestPayment->status->value) }})</strong>
                        @endif
                    </span>

                    <div class="flex flex-wrap gap-2">
                        @if ($booking->status === \App\Enums\BookingStatus::Pending)
                            <button type="button" wire:click="acceptBooking({{ $booking->id }})" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2 text-xs font-bold text-white cursor-pointer">Accept</button>
                            <button type="button" wire:click="openReject({{ $booking->id }})" class="rounded-[12px] border border-rose-200 text-rose-700 hover:bg-rose-50 px-4 py-2 text-xs font-bold cursor-pointer">Reject</button>
                        @elseif ($booking->status === \App\Enums\BookingStatus::Confirmed)
                            <button type="button" wire:click="startBooking({{ $booking->id }})" class="rounded-[12px] bg-[#0A2540] px-4 py-2 text-xs font-bold text-white cursor-pointer">Start Work</button>
                        @elseif ($booking->status === \App\Enums\BookingStatus::InProgress)
                            <button type="button" wire:click="completeBooking({{ $booking->id }})" class="rounded-[12px] bg-emerald-600 px-4 py-2 text-xs font-bold text-white cursor-pointer">Mark Completed</button>
                        @elseif ($booking->status === \App\Enums\BookingStatus::Completed && $latestPayment && $latestPayment->payment_method === \App\Enums\PaymentMethod::CashOnService && $latestPayment->status === \App\Enums\PaymentStatus::Pending)
                            <button type="button" wire:click="collectPayOnService({{ $booking->id }})" class="rounded-[12px] bg-emerald-600 px-4 py-2 text-xs font-bold text-white cursor-pointer">Mark Pay on Service Collected</button>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-[16px] bg-white border border-slate-200 p-8 text-center text-xs sm:text-sm text-slate-500">
                No bookings found in this tab.
            </div>
        @endforelse
    </div>

    <div>{{ $bookings->links() }}</div>
</div>
