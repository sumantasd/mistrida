<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#092D55]">Mistri Partner Dashboard</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">Manage customer-selected booking requests, active jobs, and availability.</p>
        </div>

        @if ($profile)
            <button
                type="button"
                wire:click="toggleAvailability"
                class="rounded-xl px-4 py-2.5 text-xs font-bold transition cursor-pointer {{ $profile->is_available ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700' }}"
            >
                {{ $profile->is_available ? 'Accepting Bookings (Active)' : 'Availability Paused' }}
            </button>
        @endif
    </div>

    @if ($flashMessage)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="flex flex-wrap gap-2">
        @foreach (['requests' => 'New Requests', 'upcoming' => 'Upcoming', 'in_progress' => 'In Progress', 'history' => 'History'] as $key => $label)
            <button
                type="button"
                wire:click="setTab('{{ $key }}')"
                class="rounded-xl px-4 py-2 text-xs font-bold transition cursor-pointer {{ $tab === $key ? 'bg-[#092D55] text-white' : 'bg-white border border-slate-200 text-[#092D55]' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="space-y-4">
        @forelse ($bookings as $bk)
            @php
                $latestPayment = $bk->payments->sortByDesc('id')->first();
            @endphp
            <article class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <span class="font-mono text-xs font-bold text-[#FF7900]">{{ $bk->booking_number }}</span>
                        <h2 class="text-base font-bold text-[#092D55]">{{ $bk->service_name_snapshot }}</h2>
                        <p class="text-xs text-slate-600">Customer: <span class="font-semibold">{{ $bk->customer?->name }}</span></p>
                        <p class="text-xs text-slate-500 mt-1">{{ $bk->problem_description }}</p>
                    </div>
                    <div class="text-left sm:text-right space-y-1">
                        <div class="flex flex-wrap sm:justify-end gap-1.5">
                            <span class="inline-block rounded-full bg-[#FFF4E8] text-[#FF7900] px-3 py-0.5 text-xs font-bold">
                                {{ $bk->status?->label() }}
                            </span>
                            @if ($latestPayment)
                                <span class="inline-block rounded-full px-3 py-0.5 text-xs font-bold {{ $latestPayment->status === \App\Enums\PaymentStatus::Paid ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $latestPayment->payment_method?->label() }}: {{ $latestPayment->status?->label() }}
                                </span>
                            @endif
                        </div>
                        <p class="text-sm font-extrabold text-[#092D55] mt-1">&#8377;{{ number_format((float) $bk->estimated_total_snapshot, 2) }}</p>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500">
                    <span>{{ $bk->scheduled_date?->format('d M Y') }} at {{ $bk->scheduled_time }}</span>
                    <div class="flex items-center gap-2">
                        @if ($bk->status === \App\Enums\BookingStatus::Pending)
                            <button type="button" wire:click="acceptBooking({{ $bk->id }})" class="rounded-lg bg-emerald-600 px-3.5 py-1.5 font-bold text-white cursor-pointer">
                                Accept Booking
                            </button>
                            <button type="button" wire:click="openReject({{ $bk->id }})" class="rounded-lg bg-rose-600 px-3.5 py-1.5 font-bold text-white cursor-pointer">
                                Reject
                            </button>
                        @elseif (in_array($bk->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true))
                            <button type="button" wire:click="startBooking({{ $bk->id }})" class="rounded-lg bg-[#FF7900] px-3.5 py-1.5 font-bold text-white cursor-pointer">
                                Start Job
                            </button>
                        @elseif ($bk->status === \App\Enums\BookingStatus::InProgress)
                            <button type="button" wire:click="completeBooking({{ $bk->id }})" class="rounded-lg bg-emerald-600 px-3.5 py-1.5 font-bold text-white cursor-pointer">
                                Complete Job
                            </button>
                        @elseif ($bk->status === \App\Enums\BookingStatus::Completed && $latestPayment && $latestPayment->payment_method === \App\Enums\PaymentMethod::CashOnService && $latestPayment->status === \App\Enums\PaymentStatus::Pending)
                            <button type="button" wire:click="collectPayOnService({{ $bk->id }})" class="rounded-lg bg-[#092D55] px-3.5 py-1.5 font-bold text-white cursor-pointer">
                                Mark Payment Collected
                            </button>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-white border border-slate-200 p-10 text-center text-sm text-slate-500">
                No bookings in this section.
            </div>
        @endforelse
    </div>

    @if ($bookings->hasPages())
        <div>{{ $bookings->links() }}</div>
    @endif

    @if ($rejectingBookingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 space-y-4 shadow-xl">
                <h3 class="text-base font-bold text-[#092D55]">Reject Booking Request</h3>
                <textarea wire:model="rejectionReason" rows="3" placeholder="Provide reason for rejection..." class="w-full rounded-xl border border-slate-300 p-3 text-sm"></textarea>
                @error('rejectionReason') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('rejectingBookingId', null)" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold cursor-pointer">Close</button>
                    <button type="button" wire:click="rejectBooking" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white cursor-pointer">Confirm Reject</button>
                </div>
            </div>
        </div>
    @endif
</div>
