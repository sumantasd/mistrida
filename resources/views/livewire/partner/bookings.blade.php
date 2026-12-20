<div class="space-y-5">
    {{-- Header & Search --}}
    <x-partner.page-header title="Booking Management" subtitle="Manage customer-selected bookings, job progress, and Pay on Service collection.">
        <x-slot:actions>
            <div class="w-full sm:w-72">
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search booking ID, service, customer..."
                    class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3.5 py-2.5 min-h-[42px] text-xs font-medium text-[#0C2942] placeholder:text-[#718096] focus:border-[#F47716] focus:bg-white focus:outline-none"
                />
            </div>
        </x-slot:actions>
    </x-partner.page-header>

    @if (! $profile->canAcceptJobs())
        <div class="rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs font-semibold text-amber-900">
            Your partner account is not yet approved/active. You can review records, but accepting new jobs is disabled until Admin approval.
        </div>
    @endif

    <x-partner.flash-banner :flash-message="$flashMessage" :error-message="$errorMessage" />

    {{-- Filter Tabs --}}
    <div class="flex items-center gap-2 overflow-x-auto pb-1">
        @foreach ([
            'requests' => 'New Requests',
            'accepted' => 'Accepted',
            'upcoming' => 'Upcoming',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'rejected' => 'Rejected',
            'all' => 'All',
        ] as $key => $label)
            <button
                type="button"
                wire:click="setTab('{{ $key }}')"
                class="shrink-0 inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 min-h-[40px] text-xs font-bold transition cursor-pointer {{ $tab === $key ? 'bg-[#0C2942] text-white shadow-xs' : 'bg-white border border-slate-200 text-[#0C2942] hover:border-[#F47716]' }}"
            >
                <span>{{ $label }}</span>
                <span class="rounded-full px-1.5 py-0.5 text-[10px] font-extrabold {{ $tab === $key ? 'bg-[#F47716] text-white' : 'bg-[#F4F7FA] text-[#718096]' }}">
                    {{ $counts[$key] ?? 0 }}
                </span>
            </button>
        @endforeach
    </div>

    <div wire:loading.flex wire:target="setTab,search" class="flex-col gap-3 animate-pulse">
        <div class="h-24 rounded-2xl bg-white border border-slate-200/80"></div>
        <div class="h-24 rounded-2xl bg-white border border-slate-200/80"></div>
    </div>

    {{-- Rejection Inline Panel --}}
    @if ($rejectingBookingId !== null)
        <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 sm:p-5 space-y-3">
            <h2 class="text-sm font-extrabold text-rose-900">Reject Booking Request</h2>
            <p class="text-xs text-rose-800">Provide a clear reason. The customer will be notified and can choose another Mistri.</p>
            <textarea rows="2" wire:model="rejectionReason" class="w-full rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs" placeholder="Reason for rejection (min 5 characters)"></textarea>
            @error('rejectionReason') <p class="text-xs text-rose-700">{{ $message }}</p> @enderror
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="rejectBooking" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white cursor-pointer">Confirm Reject</button>
                <button type="button" wire:click="$set('rejectingBookingId', null)" class="rounded-xl bg-white border border-slate-200 px-4 py-2 text-xs font-bold text-slate-700 cursor-pointer">Cancel</button>
            </div>
        </div>
    @endif

    {{-- Booking Details & Journey Panel --}}
    @if ($selectedBooking)
        @php
            $bookingService = app(\App\Services\Booking\BookingService::class);
            $selPayment = $selectedBooking->payments->sortByDesc('id')->first();
            $canSeeContact = in_array($selectedBooking->status, [
                \App\Enums\BookingStatus::Accepted,
                \App\Enums\BookingStatus::Confirmed,
                \App\Enums\BookingStatus::OnTheWay,
                \App\Enums\BookingStatus::Arrived,
                \App\Enums\BookingStatus::InProgress,
                \App\Enums\BookingStatus::Completed,
            ], true);
            $snap = $selectedBooking->address_snapshot ?? [];
            $houseFlat = $snap['house_flat_building'] ?? null;
            $floorText = $snap['floor'] ?? null;
            $streetRoad = $snap['street_road'] ?? ($snap['line_1'] ?? null);
            $areaLocality = $snap['area_locality'] ?? ($snap['resolved_service_area_name'] ?? $selectedBooking->serviceArea?->name);
            $cityName = $snap['city'] ?? $selectedBooking->serviceArea?->city?->name;
            $addressText = collect([
                $snap['address_line'] ?? ($snap['address'] ?? ($snap['line_1'] ?? null)),
                $snap['landmark'] ?? null,
                $areaLocality,
                $cityName,
                $snap['pincode'] ?? $selectedBooking->serviceArea?->pincode,
            ])->filter()->unique()->implode(', ');
            $contactPhone = $snap['receiver_mobile'] ?? ($snap['contact_phone'] ?? $selectedBooking->customer?->phone);
            $contactName = $snap['receiver_name'] ?? ($selectedBooking->customer?->name ?? 'Customer');
            $directionsUrl = $selectedBooking->externalDirectionsUrl();
            $canStartJourney = $bookingService->canStartJourney($selectedBooking);
        @endphp
        <section class="rounded-2xl bg-white border-2 border-[#0A2540]/20 p-5 sm:p-6 shadow-sm space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-xs font-extrabold text-[#FF6B00]">{{ $selectedBooking->booking_number }}</span>
                        <span class="rounded-full bg-[#F5F8FC] border border-slate-200 px-2.5 py-0.5 text-[11px] font-bold text-[#0A2540]">{{ $selectedBooking->status->label() }}</span>
                    </div>
                    <h2 class="text-base sm:text-lg font-extrabold text-[#0A2540] mt-1">{{ $selectedBooking->service_name_snapshot ?: $selectedBooking->service?->name }}</h2>
                </div>
                <button type="button" wire:click="closeDetails" class="self-start rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">
                    Close Details
                </button>
            </div>

            {{-- Journey & External Navigation Action Bar --}}
            <div class="rounded-xl bg-[#F5F8FC] border border-slate-200/80 p-3.5 sm:p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    @if ($directionsUrl && in_array($selectedBooking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::OnTheWay, \App\Enums\BookingStatus::Arrived], true))
                        <a href="{{ $directionsUrl }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="inline-flex items-center gap-1.5 rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2.5 text-xs font-bold text-white shadow-xs transition">
                            <span>Get Directions</span>
                            <span>&nearr;</span>
                        </a>
                    @elseif (in_array($selectedBooking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::OnTheWay, \App\Enums\BookingStatus::Arrived], true))
                        <span class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-[11px] font-semibold text-amber-800">
                            Navigation unavailable: customer location has not been GPS verified.
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if (in_array($selectedBooking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true))
                        @if ($canStartJourney)
                            <button type="button"
                                    wire:click="startJourney({{ $selectedBooking->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="startJourney"
                                    class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-5 py-2.5 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                                Start Journey
                            </button>
                        @else
                            <span class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-[11px] font-bold text-slate-500">
                                Start Journey unlocks 2h before scheduled time
                            </span>
                        @endif
                    @elseif ($selectedBooking->status === \App\Enums\BookingStatus::OnTheWay)
                        <button type="button"
                                wire:click="markArrived({{ $selectedBooking->id }})"
                                wire:loading.attr="disabled"
                                wire:target="markArrived"
                                class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-5 py-2.5 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                            Arrived at Location
                        </button>
                    @elseif ($selectedBooking->status === \App\Enums\BookingStatus::Arrived)
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text"
                                   inputmode="numeric"
                                   maxlength="6"
                                   wire:model="startOtpInputs.{{ $selectedBooking->id }}"
                                   placeholder="Enter 6-digit Start OTP"
                                   class="w-44 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-mono font-bold tracking-widest text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                            <button type="button"
                                    wire:click="verifyStartJobOtp({{ $selectedBooking->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="verifyStartJobOtp"
                                    class="rounded-xl bg-[#0A2540] hover:bg-[#173B5A] disabled:opacity-50 px-5 py-2.5 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                                Verify &amp; Start Job
                            </button>
                        </div>
                    @elseif ($selectedBooking->status === \App\Enums\BookingStatus::InProgress)
                        <button type="button"
                                wire:click="requestCompletionVerification({{ $selectedBooking->id }})"
                                wire:loading.attr="disabled"
                                wire:target="requestCompletionVerification"
                                class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-5 py-2.5 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                            Request Completion Verification
                        </button>
                    @elseif ($selectedBooking->status === \App\Enums\BookingStatus::AwaitingCustomerVerification)
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text"
                                   inputmode="numeric"
                                   maxlength="6"
                                   wire:model="completeOtpInputs.{{ $selectedBooking->id }}"
                                   placeholder="Enter 6-digit Completion OTP"
                                   class="w-48 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-mono font-bold tracking-widest text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                            <button type="button"
                                    wire:click="verifyCompleteJobOtp({{ $selectedBooking->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="verifyCompleteJobOtp"
                                    class="rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 px-5 py-2.5 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                                Verify &amp; Complete Job
                            </button>
                        </div>
                    @elseif ($selectedBooking->status === \App\Enums\BookingStatus::Completed)
                        @php
                            $cashEligibility = app(\App\Services\Finance\FinanceService::class)->cashCollectionEligibility($selectedBooking);
                        @endphp
                        @if ($cashEligibility['eligible'])
                            <button type="button"
                                    wire:click="collectPayOnService({{ $selectedBooking->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="collectPayOnService"
                                    class="rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 px-5 py-2.5 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                                Collect Cash
                            </button>
                        @elseif ($cashEligibility['missing_commission_rule'])
                            <span class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2 text-[11px] font-semibold text-amber-900">
                                {{ $cashEligibility['reason'] }}
                            </span>
                        @endif
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="rounded-xl bg-[#F5F8FC] p-4 space-y-2">
                    <p class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Customer &amp; Location Snapshot</p>
                    <p><span class="text-slate-500">Customer:</span> <strong class="text-[#0A2540]">{{ $contactName }}</strong></p>
                    <p>
                        <span class="text-slate-500">Contact:</span>
                        @if ($canSeeContact && $contactPhone)
                            <strong class="text-[#0A2540]">{{ $contactPhone }}</strong>
                        @else
                            <span class="text-slate-500">Available after acceptance</span>
                        @endif
                    </p>
                    <p><span class="text-slate-500">Booking Date:</span> <strong class="text-[#0A2540]">{{ $selectedBooking->scheduled_date?->format('d M Y') }}</strong></p>
                    <p><span class="text-slate-500">Booking Time:</span> <strong class="text-[#0A2540]">{{ $selectedBooking->scheduled_time }}</strong></p>
                    <p><span class="text-slate-500">Estimated Duration:</span> <strong class="text-[#0A2540]">{{ $selectedBooking->estimated_duration_mins ?? 60 }} mins</strong></p>
                    @if ($houseFlat)
                        <p><span class="text-slate-500">House / Flat / Building:</span> <strong class="text-[#0A2540]">{{ $houseFlat }}{{ $floorText ? " (Floor {$floorText})" : '' }}</strong></p>
                    @endif
                    @if ($streetRoad)
                        <p><span class="text-slate-500">Street / Road:</span> <strong class="text-[#0A2540]">{{ $streetRoad }}</strong></p>
                    @endif
                    @if ($areaLocality)
                        <p><span class="text-slate-500">Area / Locality:</span> <strong class="text-[#0A2540]">{{ $areaLocality }}</strong></p>
                    @endif
                    @if ($cityName)
                        <p><span class="text-slate-500">City:</span> <strong class="text-[#0A2540]">{{ $cityName }}</strong></p>
                    @endif
                    <p><span class="text-slate-500">Full Address:</span> <strong class="text-[#0A2540]">{{ $addressText ?: 'Not provided' }}</strong></p>
                    <p>
                        <span class="text-slate-500">GPS Snapshot:</span>
                        @if ($selectedBooking->hasValidGpsCoordinates())
                            <span class="font-mono font-bold text-[#0A2540]">{{ $selectedBooking->customer_latitude }}, {{ $selectedBooking->customer_longitude }}</span>
                        @else
                            <span class="text-amber-700 font-semibold">Not GPS verified</span>
                        @endif
                    </p>
                    @if ($selectedBooking->problem_description)
                        <p><span class="text-slate-500">Customer Instructions:</span> <span class="text-[#0A2540] font-medium">{{ $selectedBooking->problem_description }}</span></p>
                    @endif
                    @if ($selectedBooking->rejection_reason)
                        <p class="text-rose-700"><span class="font-bold">Rejection Reason:</span> {{ $selectedBooking->rejection_reason }}</p>
                    @endif
                    @if ($selectedBooking->cancellation_reason)
                        <p class="text-rose-700"><span class="font-bold">Cancellation Reason:</span> {{ $selectedBooking->cancellation_reason }}</p>
                    @endif
                </div>

                <div class="rounded-xl bg-[#F5F8FC] p-4 space-y-2">
                    <p class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Pricing &amp; Payment</p>
                    <div class="flex justify-between"><span class="text-slate-500">Service Price</span><span class="font-bold text-[#0A2540]">&#8377;{{ number_format((float) $selectedBooking->service_base_price_snapshot, 2) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Inspection Fee</span><span class="font-bold text-[#0A2540]">&#8377;{{ number_format((float) $selectedBooking->inspection_fee_snapshot, 2) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Add-ons</span><span class="font-bold text-[#0A2540]">&#8377;{{ number_format((float) $selectedBooking->addons_total_snapshot, 2) }}</span></div>
                    <div class="flex justify-between border-t border-slate-200 pt-2"><span class="font-bold text-[#0A2540]">Estimated Total</span><span class="font-extrabold text-[#FF6B00]">&#8377;{{ number_format((float) $selectedBooking->estimated_total_snapshot, 2) }}</span></div>
                    @if ($selPayment)
                        <p class="pt-1"><span class="text-slate-500">Payment:</span> <strong class="text-[#0A2540]">{{ $selPayment->payment_method->label() }} ({{ $selPayment->status->label() }})</strong></p>
                    @endif
                </div>
            </div>

            {{-- Booking History Timeline --}}
            <div class="space-y-2.5">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Booking Status History</h3>
                @if ($selectedBooking->statusHistories->isNotEmpty())
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
                        @foreach ($selectedBooking->statusHistories as $hist)
                            <div class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1 text-xs">
                                <div>
                                    <span class="font-bold text-[#0A2540]">
                                        {{ $hist->from_status ? ucfirst(str_replace('_', ' ', $hist->from_status)).' → ' : '' }}{{ ucfirst(str_replace('_', ' ', $hist->to_status)) }}
                                    </span>
                                    @if ($hist->remarks)
                                        <span class="text-slate-500">&mdash; {{ $hist->remarks }}</span>
                                    @endif
                                </div>
                                <span class="text-[11px] text-slate-400">
                                    {{ $hist->created_at?->format('d M Y, h:i A') }}
                                    @if ($hist->actor)
                                        &bull; {{ $hist->actor->name }}
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500">No status history entries recorded yet.</p>
                @endif
            </div>
        </section>
    @endif

    {{-- Desktop Table (>= lg) --}}
    <div class="hidden lg:block rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-[#F5F8FC] border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                    <th class="px-4 py-3">Booking</th>
                    <th class="px-4 py-3">Customer &amp; Locality</th>
                    <th class="px-4 py-3">Schedule</th>
                    <th class="px-4 py-3">Amount &amp; Payment</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-xs">
                @forelse ($bookings as $booking)
                    @php
                        $bookingService = app(\App\Services\Booking\BookingService::class);
                        $latestPayment = $booking->payments->sortByDesc('id')->first();
                        $snap = $booking->address_snapshot ?? [];
                        $locality = collect([$booking->serviceArea?->name, $snap['city'] ?? $booking->serviceArea?->city?->name])->filter()->implode(', ');
                        $canSeePhone = in_array($booking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::OnTheWay, \App\Enums\BookingStatus::Arrived, \App\Enums\BookingStatus::InProgress, \App\Enums\BookingStatus::Completed], true);
                        $rowDirectionsUrl = $booking->externalDirectionsUrl();
                    @endphp
                    <tr class="hover:bg-[#F5F8FC]/60 transition">
                        <td class="px-4 py-3.5 align-top">
                            <span class="font-mono font-extrabold text-[#FF6B00]">{{ $booking->booking_number }}</span>
                            <p class="font-bold text-[#0A2540] text-sm mt-0.5">{{ $booking->service_name_snapshot ?: $booking->service?->name }}</p>
                            @if ($booking->problem_description)
                                <p class="text-slate-500 line-clamp-1 mt-0.5">{{ $booking->problem_description }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <p class="font-bold text-[#0A2540]">{{ $booking->customer?->name ?? 'Customer' }}</p>
                            @if ($canSeePhone && ($snap['contact_phone'] ?? $booking->customer?->phone))
                                <p class="text-slate-500">{{ $snap['contact_phone'] ?? $booking->customer?->phone }}</p>
                            @endif
                            <p class="text-slate-500">{{ $locality ?: ($snap['address_line'] ?? '') }}</p>
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <p class="font-bold text-[#0A2540]">{{ $booking->scheduled_date?->format('d M Y') }}</p>
                            <p class="text-slate-500">{{ $booking->scheduled_time }}</p>
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <p class="font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) ($booking->estimated_total_snapshot ?? 0), 2) }}</p>
                            @if ($latestPayment)
                                <p class="text-[11px] text-slate-500">{{ $latestPayment->payment_method->label() }} ({{ $latestPayment->status->label() }})</p>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <span class="inline-block rounded-full bg-[#F5F8FC] border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-[#0A2540]">
                                {{ $booking->status->label() }}
                            </span>
                        </td>
                        <td class="px-4 py-3.5 align-top text-right">
                            <div class="inline-flex flex-wrap justify-end gap-1.5">
                                <button type="button" wire:click="viewDetails({{ $booking->id }})" class="rounded-xl border border-slate-200 hover:border-[#0A2540] px-3 py-1.5 text-xs font-bold text-[#0A2540] cursor-pointer">Details</button>
                                @if ($booking->status === \App\Enums\BookingStatus::Pending && $profile->canAcceptJobs())
                                    <button type="button" wire:click="acceptBooking({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Accept</button>
                                    <button type="button" wire:click="openReject({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl border border-rose-200 text-rose-700 hover:bg-rose-50 px-3 py-1.5 text-xs font-bold cursor-pointer">Reject</button>
                                @elseif (in_array($booking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true))
                                    @if ($rowDirectionsUrl)
                                        <a href="{{ $rowDirectionsUrl }}" target="_blank" rel="noopener noreferrer" class="rounded-xl border border-[#0A2540]/25 px-3 py-1.5 text-xs font-bold text-[#0A2540] hover:bg-slate-50">Directions &nearr;</a>
                                    @endif
                                    @if ($bookingService->canStartJourney($booking))
                                        <button type="button" wire:click="startJourney({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Start Journey</button>
                                    @endif
                                @elseif ($booking->status === \App\Enums\BookingStatus::OnTheWay)
                                    @if ($rowDirectionsUrl)
                                        <a href="{{ $rowDirectionsUrl }}" target="_blank" rel="noopener noreferrer" class="rounded-xl border border-[#0A2540]/25 px-3 py-1.5 text-xs font-bold text-[#0A2540] hover:bg-slate-50">Directions &nearr;</a>
                                    @endif
                                    <button type="button" wire:click="markArrived({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Arrived</button>
                                @elseif ($booking->status === \App\Enums\BookingStatus::Arrived)
                                    <button type="button" wire:click="viewDetails({{ $booking->id }})" class="rounded-xl bg-[#0A2540] px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Enter Start OTP</button>
                                @elseif ($booking->status === \App\Enums\BookingStatus::InProgress)
                                    <button type="button" wire:click="requestCompletionVerification({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] disabled:opacity-50 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Request Completion</button>
                                @elseif ($booking->status === \App\Enums\BookingStatus::AwaitingCustomerVerification)
                                    <button type="button" wire:click="viewDetails({{ $booking->id }})" class="rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Enter Completion OTP</button>
                                @elseif ($booking->status === \App\Enums\BookingStatus::Completed)
                                    @php
                                        $rowCashEligibility = app(\App\Services\Finance\FinanceService::class)->cashCollectionEligibility($booking);
                                    @endphp
                                    @if ($rowCashEligibility['eligible'])
                                        <button type="button" wire:click="collectPayOnService({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-emerald-600 disabled:opacity-50 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Collect Cash</button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-500">No bookings found in this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Mobile App-Like Cards (< lg) --}}
    <div class="lg:hidden space-y-3.5">
        @forelse ($bookings as $booking)
            @php
                $bookingService = app(\App\Services\Booking\BookingService::class);
                $latestPayment = $booking->payments->sortByDesc('id')->first();
                $snap = $booking->address_snapshot ?? [];
                $locality = collect([$snap['address_line'] ?? null, $booking->serviceArea?->name, $snap['city'] ?? $booking->serviceArea?->city?->name])->filter()->implode(', ');
                $canSeePhone = in_array($booking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::OnTheWay, \App\Enums\BookingStatus::Arrived, \App\Enums\BookingStatus::InProgress, \App\Enums\BookingStatus::Completed], true);
                $mobileDirectionsUrl = $booking->externalDirectionsUrl();
            @endphp
            <article class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="font-mono text-[11px] font-extrabold text-[#FF6B00]">{{ $booking->booking_number }}</span>
                        <h2 class="text-sm font-extrabold text-[#0A2540]">{{ $booking->service_name_snapshot ?: $booking->service?->name }}</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ $booking->customer?->name ?? 'Customer' }}
                            @if ($canSeePhone && ($snap['contact_phone'] ?? $booking->customer?->phone))
                                &bull; {{ $snap['contact_phone'] ?? $booking->customer?->phone }}
                            @endif
                        </p>
                        @if ($locality)
                            <p class="text-xs text-slate-500">{{ $locality }}</p>
                        @endif
                    </div>
                    <div class="text-right shrink-0">
                        <span class="inline-block px-2.5 py-1 rounded-full bg-[#F5F8FC] border border-slate-200 text-[10px] font-bold text-[#0A2540]">{{ $booking->status->label() }}</span>
                        <p class="mt-1 text-sm font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) ($booking->estimated_total_snapshot ?? 0), 2) }}</p>
                    </div>
                </div>

                @if ($booking->problem_description)
                    <p class="text-xs text-slate-600 bg-[#F5F8FC] rounded-xl px-3 py-2">{{ $booking->problem_description }}</p>
                @endif

                <div class="text-xs text-slate-600 flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                    <span>
                        <strong>{{ $booking->scheduled_date?->format('d M Y') }}</strong> &bull; {{ $booking->scheduled_time }}
                    </span>
                    @if ($latestPayment)
                        <span class="text-[11px] font-semibold">{{ $latestPayment->payment_method->label() }} ({{ $latestPayment->status->label() }})</span>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-2 pt-1">
                    <button type="button" wire:click="viewDetails({{ $booking->id }})" class="rounded-xl border border-slate-200 py-2.5 text-xs font-bold text-[#0A2540] cursor-pointer">View Details</button>
                    @if ($booking->status === \App\Enums\BookingStatus::Pending && $profile->canAcceptJobs())
                        <button type="button" wire:click="acceptBooking({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] py-2.5 text-xs font-bold text-white cursor-pointer">Accept</button>
                        <button type="button" wire:click="openReject({{ $booking->id }})" wire:loading.attr="disabled" class="col-span-2 rounded-xl border border-rose-200 text-rose-700 py-2.5 text-xs font-bold cursor-pointer">Reject</button>
                    @elseif (in_array($booking->status, [\App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true))
                        @if ($mobileDirectionsUrl)
                            <a href="{{ $mobileDirectionsUrl }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-[#0A2540] text-center py-2.5 text-xs font-bold text-white">Get Directions &nearr;</a>
                        @endif
                        @if ($bookingService->canStartJourney($booking))
                            <button type="button" wire:click="startJourney({{ $booking->id }})" wire:loading.attr="disabled" class="col-span-2 rounded-xl bg-[#FF6B00] py-2.5 text-xs font-bold text-white cursor-pointer">Start Journey</button>
                        @endif
                    @elseif ($booking->status === \App\Enums\BookingStatus::OnTheWay)
                        @if ($mobileDirectionsUrl)
                            <a href="{{ $mobileDirectionsUrl }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-[#0A2540] text-center py-2.5 text-xs font-bold text-white">Get Directions &nearr;</a>
                        @endif
                        <button type="button" wire:click="markArrived({{ $booking->id }})" wire:loading.attr="disabled" class="col-span-2 rounded-xl bg-[#FF6B00] py-2.5 text-xs font-bold text-white cursor-pointer">Arrived at Location</button>
                    @elseif ($booking->status === \App\Enums\BookingStatus::Arrived)
                        <div class="col-span-2 flex items-center gap-2 pt-1">
                            <input type="text" inputmode="numeric" maxlength="6" wire:model="startOtpInputs.{{ $booking->id }}" placeholder="Start OTP" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono font-bold tracking-widest text-[#0A2540]">
                            <button type="button" wire:click="verifyStartJobOtp({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#0A2540] px-4 py-2.5 text-xs font-bold text-white cursor-pointer">Start Job</button>
                        </div>
                    @elseif ($booking->status === \App\Enums\BookingStatus::InProgress)
                        <button type="button" wire:click="requestCompletionVerification({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] py-2.5 text-xs font-bold text-white cursor-pointer">Request Completion</button>
                    @elseif ($booking->status === \App\Enums\BookingStatus::AwaitingCustomerVerification)
                        <div class="col-span-2 flex items-center gap-2 pt-1">
                            <input type="text" inputmode="numeric" maxlength="6" wire:model="completeOtpInputs.{{ $booking->id }}" placeholder="Completion OTP" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono font-bold tracking-widest text-[#0A2540]">
                            <button type="button" wire:click="verifyCompleteJobOtp({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white cursor-pointer">Complete Job</button>
                        </div>
                    @elseif ($booking->status === \App\Enums\BookingStatus::Completed)
                        @php
                            $mobileCashEligibility = app(\App\Services\Finance\FinanceService::class)->cashCollectionEligibility($booking);
                        @endphp
                        @if ($mobileCashEligibility['eligible'])
                            <button type="button" wire:click="collectPayOnService({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-xl bg-emerald-600 py-2.5 text-xs font-bold text-white cursor-pointer">Collect Cash</button>
                        @elseif ($mobileCashEligibility['missing_commission_rule'])
                            <span class="col-span-2 rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-[11px] font-semibold text-amber-900">
                                {{ $mobileCashEligibility['reason'] }}
                            </span>
                        @endif
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-xs text-slate-500">
                No bookings found in this filter.
            </div>
        @endforelse
    </div>

    <div>{{ $bookings->links() }}</div>
</div>
