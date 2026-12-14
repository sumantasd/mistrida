<div class="space-y-5 sm:space-y-6">
    {{-- A. Customer Dashboard Header --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 lg:p-7 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="min-w-0">
            @if (! empty($customerName))
                <p class="inline-flex items-center gap-1.5 text-xs font-bold text-[#FF6B00] mb-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    <span>Welcome back, {{ $customerName }}</span>
                </p>
            @endif
            <h1 class="text-2xl sm:text-[28px] font-extrabold text-[#0A2540] tracking-tight leading-tight">My Bookings</h1>
            <p class="text-xs sm:text-sm text-[#64748B] mt-1 leading-relaxed">
                Track your selected Mistri, booking status, pricing, and schedule updates.
            </p>
        </div>

        <a href="{{ route('website.services') }}"
           class="w-full sm:w-auto shrink-0 inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Book New Service</span>
        </a>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800 flex items-center justify-between gap-3">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="text-emerald-700 hover:text-emerald-900 text-xs font-bold cursor-pointer">&times;</button>
        </div>
    @endif

    {{-- B. Booking Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-[#0A2540]/5 text-[#0A2540] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="8" y="2" width="8" height="4" rx="1"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 4h2a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2"/>
                    <path stroke-linecap="round" d="M9 12h6M9 16h4"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Total Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['total'] }}</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Active Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['active'] }}</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12.5l2.5 2.5 4.5-5"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Completed Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['completed'] }}</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 9l-6 6M9 9l6 6"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Cancelled Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['cancelled'] }}</p>
            </div>
        </div>
    </div>

    {{-- C. Booking Filter Section --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 sm:p-4 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0">
            @foreach (['all' => 'All', 'active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $tabKey => $tabLabel)
                <button type="button"
                        wire:click="setTab('{{ $tabKey }}')"
                        class="shrink-0 rounded-xl px-4 py-2 text-xs font-bold transition cursor-pointer {{ $tab === $tabKey && $statusFilter === '' ? 'bg-[#0A2540] text-white shadow-xs' : 'bg-[#F5F8FC] text-[#172B45] hover:bg-slate-100' }}">
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>
        <select wire:model.live="statusFilter"
                aria-label="Filter by booking status"
                class="w-full sm:w-52 rounded-xl border border-slate-200 bg-[#F5F8FC] px-3.5 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
            <option value="">All Statuses</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->value }}">{{ $st->label() }}</option>
            @endforeach
        </select>
    </div>

    {{-- D. Booking List / Cards --}}
    <div class="space-y-4">
        @forelse ($bookings as $bk)
            @php
                $latestPayment = $bk->payments->sortByDesc('id')->first();
                $mistriAvatar = $bk->mistri?->mistriProfile?->avatarUrl() ?? \App\Support\MistriAvatar::url(null);

                $statusClasses = match ($bk->status) {
                    \App\Enums\BookingStatus::Pending => 'bg-amber-50 text-amber-700 border-amber-200',
                    \App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed => 'bg-blue-50 text-blue-700 border-blue-200',
                    \App\Enums\BookingStatus::InProgress => 'bg-[#FFF1E6] text-[#FF6B00] border-[#FDE4C8]',
                    \App\Enums\BookingStatus::Completed => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    \App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::Rejected => 'bg-rose-50 text-rose-700 border-rose-200',
                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                };
            @endphp
            <article class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 lg:p-6 shadow-xs hover:shadow-md transition space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3.5">
                    <div class="flex items-start gap-3.5 min-w-0">
                        <img src="{{ $mistriAvatar }}"
                             alt="{{ $bk->mistri?->name ?? 'Mistri' }}"
                             class="w-12 h-12 sm:w-14 sm:h-14 rounded-xl object-contain border border-slate-200 bg-[#F5F8FC] p-1 shrink-0">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-extrabold text-[#FF6B00]">{{ $bk->booking_number }}</span>
                                <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold {{ $statusClasses }}">
                                    {{ $bk->status?->label() }}
                                </span>
                            </div>
                            <h2 class="mt-1 text-base sm:text-lg font-extrabold text-[#0A2540] leading-snug">
                                {{ $bk->service_name_snapshot }}
                            </h2>
                            <p class="text-xs text-[#64748B] mt-0.5">
                                Selected Mistri:
                                <span class="font-bold text-[#172B45]">{{ $bk->mistri?->name ?? 'Selected Mistri' }}</span>
                                @if ($bk->mistri?->mistriProfile?->provider_code)
                                    <span class="mx-1 text-slate-300">&bull;</span>
                                    <a href="{{ route('website.mistris.show', $bk->mistri->mistriProfile->provider_code) }}"
                                       class="font-bold text-[#FF6B00] hover:underline">
                                        View Profile
                                    </a>
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex sm:flex-col items-center sm:items-end justify-between sm:justify-start gap-2 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100 shrink-0">
                        <p class="text-base sm:text-lg font-extrabold text-[#0A2540]">
                            &#8377;{{ number_format((float) $bk->estimated_total_snapshot, 2) }}
                        </p>
                        @if ($latestPayment)
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $latestPayment->status === \App\Enums\PaymentStatus::Paid ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                                {{ $latestPayment->payment_method?->label() }}: {{ $latestPayment->status?->label() }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-slate-100 text-slate-600 px-2.5 py-0.5 text-[11px] font-semibold">
                                Pay on Service
                            </span>
                        @endif
                    </div>
                </div>

                @if ($bk->status === \App\Enums\BookingStatus::Rejected && $bk->rejection_reason)
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs text-rose-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span>Mistri could not accept: {{ $bk->rejection_reason }}</span>
                        @if ($bk->service)
                            <a href="{{ route('website.services.mistris', $bk->service->slug) }}" class="font-bold text-[#FF6B00] hover:underline shrink-0">
                                Choose Another Mistri &rarr;
                            </a>
                        @endif
                    </div>
                @endif

                <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-[#64748B]">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 min-w-0">
                        <span class="inline-flex items-center gap-1.5 font-medium text-[#172B45]">
                            <svg class="w-3.5 h-3.5 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2"/>
                                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                            </svg>
                            <span>{{ $bk->scheduled_date?->format('d M Y') }} at {{ $bk->scheduled_time }}</span>
                        </span>

                        @php
                            $addrSnapshot = $bk->address_snapshot;
                            $formattedAddress = is_array($addrSnapshot)
                                ? implode(', ', array_filter([
                                    $addrSnapshot['address_line'] ?? null,
                                    $addrSnapshot['landmark'] ?? null,
                                    $addrSnapshot['city'] ?? null,
                                    $addrSnapshot['pincode'] ?? null,
                                ]))
                                : (string) ($addrSnapshot ?? '');
                        @endphp
                        @if ($formattedAddress !== '')
                            <span class="inline-flex items-center gap-1.5 min-w-0 truncate max-w-full sm:max-w-xs">
                                <svg class="w-3.5 h-3.5 text-[#0A2540]/60 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/>
                                </svg>
                                <span class="truncate">{{ $formattedAddress }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        @if ($bk->status === \App\Enums\BookingStatus::Accepted)
                            <button type="button"
                                    wire:click="confirmBooking({{ $bk->id }})"
                                    class="rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white transition cursor-pointer">
                                Confirm Booking
                            </button>
                        @endif
                        @if (in_array($bk->status, [\App\Enums\BookingStatus::Pending, \App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true))
                            <button type="button"
                                    wire:click="openCancel({{ $bk->id }})"
                                    class="rounded-xl border border-rose-200 bg-rose-50/60 hover:bg-rose-100 px-3.5 py-2 text-xs font-bold text-rose-700 transition cursor-pointer">
                                Cancel
                            </button>
                        @endif
                        <a href="{{ route('customer.bookings.show', $bk->id) }}"
                           class="rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2 text-xs font-bold text-white transition">
                            View Details
                        </a>
                    </div>
                </div>
            </article>
        @empty
            {{-- E. Premium Empty State --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 p-7 sm:p-10 lg:p-12 shadow-xs text-center">
                <div class="mx-auto w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-8 h-8 sm:w-10 sm:h-10" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="3"/>
                        <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 15.5l2 2 3.5-4"/>
                    </svg>
                </div>

                @if ($summary['total'] > 0)
                    <h2 class="mt-4 text-lg sm:text-xl font-extrabold text-[#0A2540]">No Matching Bookings</h2>
                    <p class="mt-1.5 text-xs sm:text-sm text-[#64748B] max-w-md mx-auto">
                        No bookings match the selected status filter right now.
                    </p>
                    <button type="button"
                            wire:click="setTab('all')"
                            class="mt-5 inline-flex items-center justify-center rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-5 py-2.5 text-xs sm:text-sm font-bold text-white transition cursor-pointer">
                        Show All Bookings
                    </button>
                @else
                    <h2 class="mt-4 text-lg sm:text-xl font-extrabold text-[#0A2540]">No Bookings Yet</h2>
                    <p class="mt-1.5 text-xs sm:text-sm text-[#64748B] max-w-md mx-auto leading-relaxed">
                        Your home service journey starts here. Find a trusted professional and book your first service.
                    </p>
                    <p class="mt-1 text-[11px] text-slate-400">Your upcoming bookings will appear here.</p>
                    <a href="{{ route('website.services') }}"
                       class="mt-5 inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-6 py-3 text-sm font-extrabold text-white shadow-sm transition">
                        <span>Explore Services</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                        </svg>
                    </a>
                @endif
            </div>
        @endforelse
    </div>

    @if ($bookings->hasPages())
        <div>{{ $bookings->links() }}</div>
    @endif

    @if ($cancellingBookingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 space-y-4 shadow-xl border border-slate-200">
                <h3 class="text-base font-extrabold text-[#0A2540]">Cancel Booking</h3>
                <textarea wire:model="cancellationReason" rows="3" placeholder="Reason for cancellation..." class="w-full rounded-xl border border-slate-300 p-3 text-sm focus:border-[#FF6B00] focus:outline-none"></textarea>
                @error('cancellationReason') <p class="text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('cancellingBookingId', null)" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-[#0A2540] cursor-pointer">Close</button>
                    <button type="button" wire:click="cancelBooking" class="rounded-xl bg-rose-600 hover:bg-rose-700 px-4 py-2 text-xs font-bold text-white cursor-pointer">Confirm Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>
