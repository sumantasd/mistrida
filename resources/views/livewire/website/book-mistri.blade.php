<div class="grid grid-cols-1 lg:grid-cols-12 gap-7 items-start pb-[calc(1rem+env(safe-area-inset-bottom))] lg:pb-6">
    {{-- Checkout Form (2nd on mobile below summary, 1st/left on desktop) --}}
    <div class="lg:col-span-7 order-2 lg:order-1 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-8 shadow-xs space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-[#FF7900]">Secure Booking Checkout</p>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-[#092D55] mt-0.5">Confirm Your Service Booking</h1>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-3 py-1 text-xs font-semibold text-emerald-700 self-start sm:self-center">
                    &#10003; Verified Professional
                </span>
            </div>

            @if ($errorMessage)
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs sm:text-sm text-rose-800">
                    {{ $errorMessage }}
                </div>
            @endif

            @if ($addressFlash)
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm text-emerald-800">
                    {{ $addressFlash }}
                </div>
            @endif

            @if (! $isCustomerAuthenticated)
                <div class="rounded-2xl border border-[#FF7900]/40 bg-[#FFF4E8] p-5 space-y-2">
                    <p class="text-sm font-bold text-[#092D55]">Customer Sign-In Required</p>
                    <p class="text-xs text-slate-600 leading-relaxed">
                        Please sign in with your customer account to confirm this booking with {{ $profile->user?->name }}.
                    </p>
                    @if (Route::has('login'))
                        <a href="{{ route('login') }}" class="inline-flex items-center rounded-xl bg-[#FF7900] px-4 py-2 text-xs font-bold text-white mt-1">
                            Customer Login
                        </a>
                    @endif
                </div>
            @elseif ($customerUser)
                {{-- 1. Selected Service & Partner Summary (Mobile-visible) --}}
                <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200/70 p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div>
                        <p class="font-bold uppercase tracking-wider text-slate-400 text-[10px]">Booking For</p>
                        <p class="font-bold text-[#092D55] text-sm mt-0.5">{{ $customerUser->name }}</p>
                    </div>
                    <div class="text-left sm:text-right text-slate-600">
                        @if ($customerUser->phone)
                            <p class="font-semibold text-[#092D55]">{{ $customerUser->phone }}</p>
                        @endif
                        @if ($customerUser->email)
                            <p>{{ $customerUser->email }}</p>
                        @endif
                    </div>
                </div>
            @endif

            <form wire:submit="submitBooking" class="space-y-6">
                {{-- 2 & 3. Zomato-Style Saved Service Address + GPS Verification --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">1. Saved Service Address</h2>
                        @if ($isCustomerAuthenticated)
                            <button type="button" wire:click="openAddAddressModal"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#FFF4E8] border border-[#FF7900]/40 px-3 py-1.5 text-xs font-bold text-[#FF7900] hover:bg-[#FF7900] hover:text-white transition cursor-pointer">
                                + Add New Address
                            </button>
                        @endif
                    </div>

                    @if ($isCustomerAuthenticated && $savedAddresses->isNotEmpty())
                        <div class="grid grid-cols-1 gap-3">
                            @foreach ($savedAddresses as $addr)
                                @php
                                    $isSelected = $selectedAddressId === $addr->id;
                                    $typeLabel = ucfirst($addr->address_type ?: $addr->label ?: 'Home');
                                @endphp
                                <div class="rounded-2xl border p-4 transition {{ $isSelected ? 'border-[#FF7900] bg-[#FFF9F4] shadow-xs' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <button type="button" wire:click="selectAddress({{ $addr->id }})" class="text-left flex-1 cursor-pointer">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="rounded-md bg-[#092D55] px-2 py-0.5 text-[10px] font-bold uppercase text-white">{{ $typeLabel }}</span>
                                                <span class="font-bold text-sm text-[#092D55]">{{ $addr->recipient_name }}</span>
                                                <span class="text-xs font-mono text-slate-600">{{ $addr->phone }}</span>
                                                @if ($addr->is_default)
                                                    <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">Default</span>
                                                @endif
                                                @if ($isSelected)
                                                    <span class="rounded-full bg-[#FF7900] px-2 py-0.5 text-[10px] font-bold text-white">Selected</span>
                                                @endif
                                            </div>
                                            <p class="mt-1.5 text-xs text-slate-700 leading-relaxed">{{ $addr->address_line }}</p>
                                            @if ($addr->landmark)
                                                <p class="mt-0.5 text-[11px] text-slate-500">Landmark: {{ $addr->landmark }}</p>
                                            @endif
                                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                                @if ($addr->is_gps_verified && $addr->serviceArea)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
                                                        &#10003; {{ $addr->serviceArea->name }} ({{ $addr->serviceArea->city?->name }})
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">
                                                        GPS Unverified — Pin Required
                                                    </span>
                                                @endif
                                            </div>
                                        </button>

                                        <div class="flex flex-col items-end gap-1.5 shrink-0 text-[11px] font-semibold">
                                            <button type="button" wire:click="openEditAddressModal({{ $addr->id }})" class="text-[#092D55] hover:underline cursor-pointer">Edit</button>
                                            @if (! $addr->is_default)
                                                <button type="button" wire:click="setDefaultAddress({{ $addr->id }})" class="text-slate-600 hover:underline cursor-pointer">Set Default</button>
                                            @endif
                                            <button type="button" wire:click="deleteAddress({{ $addr->id }})" class="text-rose-600 hover:underline cursor-pointer">Delete</button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @elseif ($isCustomerAuthenticated)
                        <div class="rounded-2xl border border-dashed border-slate-300 bg-[#F8FAFC] p-4 text-xs text-slate-600 space-y-3">
                            <p class="font-semibold text-[#092D55]">No saved addresses yet. Add an address with GPS verification or enter service area &amp; address below:</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-600 mb-1">Service Area</label>
                                    <select wire:model="service_area_id" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm">
                                        <option value="">Select service area...</option>
                                        @foreach ($profile->serviceAreas as $area)
                                            <option value="{{ $area->id }}">{{ $area->name }} ({{ $area->city?->name }})</option>
                                        @endforeach
                                    </select>
                                    @error('service_area_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-600 mb-1">Full Service Address</label>
                                    <input type="text" wire:model="address_line" placeholder="House / Flat no., Street, Landmark" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm">
                                    @error('address_line') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($selectedAddressId !== null)
                        <div class="rounded-xl px-4 py-2.5 text-xs border {{ $partnerEligibleForAddress ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' }}">
                            <strong>GPS Area Check:</strong> {{ $resolvedAreaLabel ?? 'Pending' }}
                            @if (! $partnerEligibleForAddress)
                                &mdash; Selected Mistri is not available for this address. Please choose another address or professional.
                            @endif
                        </div>
                    @endif
                </div>

                {{-- 4 & 5. Preferred Booking Date & Smart 2-Hour Slots --}}
                <div class="space-y-4 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">2. Preferred Date &amp; Time Slot</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1.5">Preferred Booking Date</label>
                            <input type="date" wire:model.live="scheduled_date" min="{{ $minDateIst }}"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none">
                            @error('scheduled_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1.5">Coupon Code (Optional)</label>
                            <input type="text" wire:model="coupon_code" placeholder="Enter coupon code"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm uppercase focus:border-[#FF7900] focus:outline-none">
                            @error('coupon_code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-bold text-slate-600">Available Time Slots (2-hour intervals, min 3h advance)</label>
                            <span wire:loading wire:target="scheduled_date,selectAddress" class="text-[11px] font-semibold text-[#FF7900]">Refreshing slots...</span>
                        </div>
                        @if ($slotSummary['available'] && count($slotSummary['slots']) > 0)
                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                @foreach ($slotSummary['slots'] as $slot)
                                    @php
                                        $formattedSlot = \Carbon\CarbonImmutable::createFromFormat('H:i', $slot, 'Asia/Kolkata')->format('h:i A');
                                        $activeSlot = $scheduled_time === $slot;
                                    @endphp
                                    <button type="button" wire:click="$set('scheduled_time', '{{ $slot }}')"
                                            class="rounded-xl border px-3 py-2.5 text-xs font-bold transition cursor-pointer {{ $activeSlot ? 'bg-[#092D55] border-[#092D55] text-white shadow-xs' : 'bg-white border-slate-200 text-[#092D55] hover:border-[#FF7900]' }}">
                                        {{ $formattedSlot }}
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-800">
                                {{ $slotSummary['reason'] ?? 'No available time slots' }}
                            </div>
                        @endif
                        @error('scheduled_time') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                {{-- 6 & 7. Work Instructions (Optional) --}}
                <div class="space-y-3 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">3. Work Instructions / Problem Details (Optional)</h2>
                    <textarea wire:model="problem_description" rows="3" placeholder="Optional: describe the issue or instructions for the Mistri..."
                              class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none"></textarea>
                    @error('problem_description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                @if ($service->addons->isNotEmpty())
                    <div class="space-y-2.5 pt-4 border-t border-slate-100">
                        <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">Optional Service Add-ons</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach ($service->addons as $addon)
                                <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs cursor-pointer hover:border-[#FF7900]">
                                    <span class="flex items-center gap-2">
                                        <input type="checkbox" wire:model.live="addon_ids" value="{{ $addon->id }}" class="rounded border-slate-300 text-[#FF7900]">
                                        <span class="font-semibold text-[#092D55]">{{ $addon->name }}</span>
                                    </span>
                                    <span class="font-bold text-[#FF7900]">+&#8377;{{ number_format((float) $addon->price, 0) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- 9. Payment Method --}}
                <div class="space-y-3 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">4. Payment Method</h2>
                    <label class="flex items-start gap-3 rounded-2xl border-2 border-[#092D55] bg-[#F4F7FB] p-4 cursor-pointer">
                        <input type="radio" wire:model="payment_method" value="cash_on_service" checked class="mt-1 text-[#FF7900]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-[#092D55]">Pay on Service (Cash / UPI after service completion)</span>
                                <span class="rounded-full bg-[#FF7900]/15 px-2.5 py-0.5 text-[10px] font-bold text-[#FF7900]">Active</span>
                            </div>
                            <p class="text-xs text-slate-600 mt-1">No advance payment required now. Pay directly once your Mistri completes the job.</p>
                        </div>
                    </label>
                    @error('payment_method') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                {{-- 10. Confirm Booking --}}
                <div class="pt-2">
                    <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="submitBooking"
                            @disabled(! $isCustomerAuthenticated || ($selectedAddressId !== null && ! $partnerEligibleForAddress))
                            class="w-full rounded-xl bg-[#FF7900] hover:bg-[#e56d00] disabled:opacity-50 px-6 py-3.5 text-sm sm:text-base font-extrabold text-white shadow-sm transition cursor-pointer">
                        <span wire:loading.remove wire:target="submitBooking">Confirm Booking &mdash; &#8377;{{ number_format($estimatedTotal, 0) }}</span>
                        <span wire:loading wire:target="submitBooking">Confirming Booking...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Booking Summary & Price Breakdown (1st/top on mobile, sticky right on desktop) --}}
    <aside class="lg:col-span-5 order-1 lg:order-2 lg:sticky lg:top-24 space-y-5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs space-y-5">
            <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-3">Booking Summary</h2>

            <div class="flex items-center gap-3.5">
                <img src="{{ $profile->avatarUrl() }}" alt="{{ $profile->user?->name }}" class="w-16 h-16 rounded-2xl object-cover border border-slate-200 bg-[#F4F7FB] shrink-0">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold text-[#FF7900] uppercase tracking-wider">{{ $profile->provider_code }}</p>
                    <p class="text-base font-extrabold text-[#092D55] truncate">{{ $profile->user?->name }}</p>
                    <p class="text-xs text-slate-500 mt-0.5">{{ $profile->experience_years }} yrs exp &bull; &#9733; {{ number_format((float) $profile->avg_rating, 1) }}</p>
                </div>
            </div>

            <div class="rounded-xl bg-[#F4F7FB] p-4 space-y-1 text-xs">
                <p class="font-bold uppercase tracking-wider text-slate-400 text-[10px]">Selected Service</p>
                <p class="text-sm font-bold text-[#092D55]">{{ $service->name }}</p>
                <p class="text-slate-500">{{ $service->category?->name }} @if($service->subcategory) &gt; {{ $service->subcategory->name }} @endif</p>
            </div>

            <div class="space-y-2.5 text-sm border-t border-slate-100 pt-4">
                <div class="flex items-center justify-between text-slate-600">
                    <span>Service Base Price</span>
                    <span class="font-semibold text-[#092D55]">&#8377;{{ number_format($basePrice, 2) }}</span>
                </div>
                @if ($inspectionFee > 0)
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Inspection Fee</span>
                        <span class="font-semibold text-[#092D55]">&#8377;{{ number_format($inspectionFee, 2) }}</span>
                    </div>
                @endif
                <div class="flex items-center justify-between text-slate-600">
                    <span>Selected Add-ons</span>
                    <span class="font-semibold text-[#092D55]">&#8377;{{ number_format($addonsTotal, 2) }}</span>
                </div>
                <div class="flex items-center justify-between border-t border-slate-200 pt-3 text-base font-extrabold text-[#092D55]">
                    <span>Estimated Total</span>
                    <span class="text-[#FF7900]">&#8377;{{ number_format($estimatedTotal, 2) }}</span>
                </div>
            </div>
        </div>
    </aside>

    {{-- Zomato-Style Map-First Add / Edit Service Address Screen --}}
    @if ($showAddressModal)
        <div class="fixed inset-0 z-50 flex flex-col lg:items-center lg:justify-center bg-white lg:bg-slate-900/60 lg:p-4 overflow-hidden"
             role="dialog" aria-modal="true" aria-label="Select service location">
            <div class="w-full h-full lg:h-[90dvh] lg:max-w-xl lg:rounded-3xl bg-white flex flex-col overflow-hidden shadow-2xl">

                {{-- A. Top Navigation & Location Search Bar --}}
                <div class="shrink-0 bg-white border-b border-slate-100 px-3 sm:px-4 pt-[max(0.75rem,env(safe-area-inset-top))] pb-3 space-y-2.5 z-20">
                    <div class="flex items-center gap-2.5">
                        <button type="button" wire:click="closeAddressModal"
                                aria-label="Back to checkout"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-full text-[#092D55] hover:bg-slate-100 transition cursor-pointer">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>
                        <h3 class="text-base sm:text-lg font-extrabold text-[#092D55]">
                            {{ $editingAddressId ? 'Edit service location' : 'Select service location' }}
                        </h3>
                    </div>

                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-[#FF7900]">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                            </svg>
                        </span>
                        <input id="mistri-location-search-input"
                               type="text"
                               wire:model.live.debounce.300ms="locationSearchQuery"
                               placeholder="Search for area, street name..."
                               autocomplete="off"
                               class="w-full rounded-2xl border border-slate-200 bg-[#F8FAFC] pl-10 pr-4 py-2.5 text-sm text-[#092D55] placeholder:text-slate-400 focus:border-[#FF7900] focus:bg-white focus:outline-none shadow-2xs">

                        @if ($locationSuggestions !== [])
                            <div class="absolute left-0 right-0 top-full mt-1.5 rounded-2xl border border-slate-200 bg-white shadow-xl max-h-56 overflow-y-auto z-30 divide-y divide-slate-100">
                                @foreach ($locationSuggestions as $idx => $suggestion)
                                    <button type="button"
                                            wire:click="selectLocationSuggestion({{ $idx }})"
                                            class="w-full text-left px-4 py-2.5 hover:bg-[#FFF4E8] transition flex items-start gap-2.5 cursor-pointer">
                                        <span class="mt-0.5 text-[#FF7900] shrink-0">
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd" />
                                            </svg>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-sm font-bold text-[#092D55] truncate">{{ $suggestion['label'] }}</span>
                                            @if ($suggestion['subtitle'] !== '')
                                                <span class="block text-xs text-slate-500 truncate">{{ $suggestion['subtitle'] }}</span>
                                            @endif
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                {{-- B. Interactive Map with Fixed Center Pin --}}
                <div class="relative w-full shrink-0 bg-slate-100 overflow-hidden transition-all duration-200 {{ $addrSheetExpanded ? 'h-32 sm:h-40' : 'h-[34dvh] min-h-[210px] max-h-[300px]' }}">
                    <div id="mistri-address-map"
                         wire:ignore
                         data-gmaps-key="{{ $googleMapsApiKey }}"
                         data-initial-lat="{{ $addrLatitude ?? '' }}"
                         data-initial-lng="{{ $addrLongitude ?? '' }}"
                         class="w-full h-full z-0"></div>

                    {{-- Fixed Center Pin & Tooltip --}}
                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center z-10">
                        <div class="-translate-y-5 flex flex-col items-center">
                            <div class="rounded-lg bg-[#092D55] px-2.5 py-1 text-[11px] font-semibold text-white shadow-md whitespace-nowrap mb-1.5">
                                Move pin to your exact location
                            </div>
                            <svg class="w-9 h-9 text-[#FF7900] drop-shadow-md" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5A2.5 2.5 0 1112 6.5a2.5 2.5 0 010 5z"/>
                            </svg>
                        </div>
                    </div>

                    {{-- Use Current Location Floating Pill --}}
                    <button type="button"
                            onclick="window.mistriCheckoutDetectGps && window.mistriCheckoutDetectGps()"
                            class="absolute bottom-5 left-1/2 -translate-x-1/2 z-10 inline-flex items-center gap-1.5 rounded-full bg-white border border-slate-200 px-3.5 py-1.5 text-xs font-bold text-[#FF7900] shadow-md hover:bg-[#FFF4E8] transition cursor-pointer whitespace-nowrap">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Use current location
                    </button>
                </div>

                {{-- C. Expandable Bottom Sheet + Fixed Save Address Footer --}}
                <form wire:submit="saveAddress" class="flex-1 min-h-0 flex flex-col bg-white rounded-t-3xl -mt-3 relative z-10 shadow-[0_-6px_24px_rgba(9,45,85,0.10)] overflow-hidden">
                    {{-- Drag / Tap Handle --}}
                    <div class="shrink-0 flex flex-col items-center pt-2.5 pb-1.5 bg-white">
                        <button type="button"
                                wire:click="toggleAddressSheet"
                                aria-label="Expand or collapse address sheet"
                                class="w-12 h-1.5 rounded-full bg-slate-300 hover:bg-slate-400 transition cursor-pointer"></button>
                    </div>

                    {{-- Scrollable Form Content --}}
                    <div class="flex-1 overflow-y-auto px-4 sm:px-5 pt-1 pb-6 space-y-4">

                        {{-- D. Service Location Card --}}
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Service location</p>
                                <button type="button"
                                        onclick="document.getElementById('mistri-location-search-input')?.focus()"
                                        class="text-xs font-bold text-[#FF7900] hover:underline cursor-pointer">
                                    Change
                                </button>
                            </div>
                            <div class="rounded-2xl border {{ $addrGpsInCoverage ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-[#F8FAFC]' }} p-3.5 flex items-start gap-3">
                                <span class="mt-0.5 text-[#FF7900] shrink-0">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd" />
                                    </svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-extrabold text-[#092D55] truncate">
                                        {{ $addrResolvedPlace !== '' ? $addrResolvedPlace : ($addrArea !== '' ? $addrArea : 'Pin your service location on map') }}
                                    </p>
                                    <p class="text-xs text-slate-500 truncate mt-0.5">
                                        {{ trim(implode(', ', array_filter([$addrStreet, $addrResolvedCity]))) ?: 'Drag map pin or search area above' }}
                                    </p>
                                    @if ($addrGpsStatus)
                                        <p class="mt-1.5 text-xs font-bold {{ $addrGpsInCoverage ? 'text-emerald-700' : 'text-rose-700' }}">
                                            {{ $addrGpsStatus }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            {{-- Manual GPS Coordinate Fallback --}}
                            <div class="grid grid-cols-2 gap-2 pt-1">
                                <input type="text" wire:model="addrLatitude" placeholder="Latitude (e.g. 23.1786)"
                                       class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-1.5 text-xs font-mono text-slate-700">
                                <input type="text" wire:model="addrLongitude" placeholder="Longitude (e.g. 88.5612)"
                                       class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-1.5 text-xs font-mono text-slate-700">
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <button type="button" wire:click="previewGpsCoordinates"
                                        class="rounded-lg border border-[#092D55]/25 bg-white px-2.5 py-1 text-[11px] font-bold text-[#092D55] hover:bg-slate-50 cursor-pointer">
                                    Verify Coordinates &amp; Service Area
                                </button>
                                @error('addrLatitude') <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        {{-- E. Address Details --}}
                        <div class="space-y-3">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Address details *</p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div class="sm:col-span-2">
                                    <input type="text" wire:model="addrHouse" placeholder="House / Flat / Building No. *"
                                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                    @error('addrHouse') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <input type="text" wire:model="addrFloor" placeholder="Floor (opt.)"
                                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                    @error('addrFloor') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <input type="text" wire:model="addrStreet" placeholder="Street / Road *"
                                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                    @error('addrStreet') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <input type="text" wire:model="addrArea" placeholder="Area / Locality *"
                                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                    @error('addrArea') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <input type="text" wire:model="addrLandmark" placeholder="Landmark (optional)"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                <input type="text" wire:model="addrInstructions" placeholder="Additional instructions (optional)"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                            </div>
                        </div>

                        {{-- F. Contact Person Selection --}}
                        <div class="space-y-2.5 pt-1 border-t border-slate-100">
                            <p class="text-xs font-bold text-[#092D55]">Who should we contact for this service?</p>
                            <div class="flex items-center gap-4">
                                <label class="inline-flex items-center gap-2 text-sm font-semibold text-[#092D55] cursor-pointer">
                                    <input type="radio" wire:model.live="addrContactMode" value="myself" class="text-[#FF7900] focus:ring-[#FF7900]">
                                    <span>Myself</span>
                                </label>
                                <label class="inline-flex items-center gap-2 text-sm font-semibold text-[#092D55] cursor-pointer">
                                    <input type="radio" wire:model.live="addrContactMode" value="someone_else" class="text-[#FF7900] focus:ring-[#FF7900]">
                                    <span>Someone else</span>
                                </label>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 mb-1">Receiver's Name *</label>
                                    <input type="text" wire:model="addrRecipientName" placeholder="Receiver's Name"
                                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                    @error('addrRecipientName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 mb-1">Receiver's Phone *</label>
                                    <input type="tel" wire:model="addrPhone" placeholder="Receiver's Phone"
                                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-[#092D55] focus:border-[#FF7900] focus:outline-none">
                                    @error('addrPhone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        {{-- G. Save Address As --}}
                        <div class="space-y-2 pt-1 border-t border-slate-100">
                            <p class="text-xs font-bold text-slate-500">Save address as</p>
                            <div class="flex flex-wrap items-center gap-2.5">
                                @foreach ([
                                    'home' => 'Home',
                                    'work' => 'Work',
                                    'other' => 'Other',
                                ] as $tKey => $tVal)
                                    <button type="button" wire:click="$set('addrType', '{{ $tKey }}')"
                                            class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold transition cursor-pointer {{ $addrType === $tKey ? 'bg-[#FFF4E8] border-[#FF7900] text-[#FF7900]' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                                        @if ($tKey === 'home')
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                                            </svg>
                                        @elseif ($tKey === 'work')
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                            </svg>
                                        @else
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                        @endif
                                        <span>{{ $tVal }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        {{-- H. Optional Door / Building Image --}}
                        <div class="space-y-2 pt-1 border-t border-slate-100">
                            <p class="text-xs font-bold text-slate-500">Door / Building Image (optional)</p>
                            @if ($addrDoorImage && method_exists($addrDoorImage, 'temporaryUrl'))
                                <div class="rounded-2xl border border-slate-200 p-3 flex items-center gap-3 bg-[#F8FAFC]">
                                    <img src="{{ $addrDoorImage->temporaryUrl() }}" alt="Door preview" class="w-16 h-16 rounded-xl object-cover border border-slate-200">
                                    <div class="flex-1 min-w-0">
                                        <p class="text-xs font-bold text-[#092D55]">New photo selected</p>
                                        <div class="flex items-center gap-3 mt-1.5">
                                            <label class="text-xs font-bold text-[#FF7900] cursor-pointer hover:underline">
                                                Replace
                                                <input type="file" wire:model="addrDoorImage" accept="image/jpeg,image/png,image/webp" class="hidden">
                                            </label>
                                            <button type="button" wire:click="removeDoorImage" class="text-xs font-bold text-rose-600 cursor-pointer hover:underline">Remove</button>
                                        </div>
                                    </div>
                                </div>
                            @elseif ($addrExistingDoorImageUrl && ! $addrRemoveDoorImage)
                                <div class="rounded-2xl border border-slate-200 p-3 flex items-center gap-3 bg-[#F8FAFC]">
                                    <img src="{{ $addrExistingDoorImageUrl }}" alt="Saved door image" class="w-16 h-16 rounded-xl object-cover border border-slate-200">
                                    <div class="flex-1 min-w-0">
                                        <p class="text-xs font-bold text-[#092D55]">Saved building photo</p>
                                        <div class="flex items-center gap-3 mt-1.5">
                                            <label class="text-xs font-bold text-[#FF7900] cursor-pointer hover:underline">
                                                Replace
                                                <input type="file" wire:model="addrDoorImage" accept="image/jpeg,image/png,image/webp" class="hidden">
                                            </label>
                                            <button type="button" wire:click="removeDoorImage" class="text-xs font-bold text-rose-600 cursor-pointer hover:underline">Remove</button>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <label class="block rounded-2xl border border-dashed border-slate-300 bg-[#F8FAFC] hover:border-[#FF7900] px-4 py-4 text-center cursor-pointer transition">
                                    <span class="inline-flex items-center gap-1.5 text-sm font-bold text-[#FF7900]">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        Add an image
                                    </span>
                                    <span class="block text-xs text-slate-500 mt-1">This helps your Mistri find your exact location faster.</span>
                                    <input type="file" wire:model="addrDoorImage" accept="image/jpeg,image/png,image/webp" class="hidden">
                                </label>
                            @endif
                            <div wire:loading wire:target="addrDoorImage" class="text-xs font-semibold text-[#FF7900]">Uploading image...</div>
                            @error('addrDoorImage') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer pb-2">
                            <input type="checkbox" wire:model="addrIsDefault" class="rounded border-slate-300 text-[#FF7900]">
                            <span>Set as default service address</span>
                        </label>
                    </div>

                    {{-- I. Fixed Save Address Button --}}
                    <div class="shrink-0 border-t border-slate-100 bg-white px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveAddress,addrDoorImage"
                                class="w-full rounded-xl bg-[#FF7900] hover:bg-[#e56d00] disabled:opacity-50 px-5 py-3.5 text-sm font-extrabold text-white shadow-sm transition cursor-pointer">
                            <span wire:loading.remove wire:target="saveAddress">Save Address</span>
                            <span wire:loading wire:target="saveAddress">Saving Address...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@script
<script>
    let mistriMapInstance = null;
    let mistriMapProvider = null;

    function initMistriAddressMap() {
        const el = document.getElementById('mistri-address-map');
        if (!el || el.dataset.initialized === '1') return;

        const gmapsKey = (el.dataset.gmapsKey || '').trim();
        const initLat = parseFloat(el.dataset.initialLat) || 23.1765;
        const initLng = parseFloat(el.dataset.initialLng) || 88.5670;
        el.dataset.initialized = '1';

        const handleCenterChange = (lat, lng) => {
            const latStr = Number(lat).toFixed(6);
            const lngStr = Number(lng).toFixed(6);
            fetch('/api/v1/location/reverse-geocode', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ latitude: parseFloat(latStr), longitude: parseFloat(lngStr) })
            })
            .then(r => r.ok ? r.json() : null)
            .then(json => {
                const d = json?.data || {};
                $wire.call('updateMapCoordinates', latStr, lngStr, d.service_area_name || d.label || null, null, d.service_area_name || null, d.city || null);
            })
            .catch(() => {
                $wire.call('updateMapCoordinates', latStr, lngStr);
            });
        };

        if (gmapsKey !== '') {
            mistriMapProvider = 'google';
            const bootGoogle = () => {
                mistriMapInstance = new google.maps.Map(el, {
                    center: { lat: initLat, lng: initLng },
                    zoom: 16,
                    disableDefaultUI: true,
                    gestureHandling: 'greedy',
                });
                mistriMapInstance.addListener('idle', () => {
                    const c = mistriMapInstance.getCenter();
                    if (c) handleCenterChange(c.lat(), c.lng());
                });
            };
            if (window.google?.maps) {
                bootGoogle();
            } else {
                const s = document.createElement('script');
                s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(gmapsKey) + '&libraries=places';
                s.async = true;
                s.onload = bootGoogle;
                document.head.appendChild(s);
            }
            return;
        }

        // OpenStreetMap + Leaflet interactive fallback when Google Maps API key is not configured
        mistriMapProvider = 'leaflet';
        const bootLeaflet = () => {
            if (!window.L) return;
            mistriMapInstance = L.map(el, { zoomControl: false }).setView([initLat, initLng], 16);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(mistriMapInstance);
            mistriMapInstance.on('moveend', () => {
                const c = mistriMapInstance.getCenter();
                handleCenterChange(c.lat, c.lng);
            });
        };

        if (window.L) {
            bootLeaflet();
        } else {
            const css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(css);

            const js = document.createElement('script');
            js.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
            js.onload = bootLeaflet;
            document.head.appendChild(js);
        }
    }

    window.mistriCheckoutDetectGps = function () {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(function (pos) {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            if (mistriMapInstance) {
                if (mistriMapProvider === 'google') mistriMapInstance.panTo({ lat, lng });
                if (mistriMapProvider === 'leaflet') mistriMapInstance.setView([lat, lng], 16);
            }
            $wire.call('updateMapCoordinates', lat.toFixed(6), lng.toFixed(6));
        });
    };

    $wire.on('mistri-map-move-to', ({ lat, lng }) => {
        if (!mistriMapInstance) return;
        if (mistriMapProvider === 'google') mistriMapInstance.panTo({ lat: parseFloat(lat), lng: parseFloat(lng) });
        if (mistriMapProvider === 'leaflet') mistriMapInstance.setView([parseFloat(lat), parseFloat(lng)], 16);
    });

    const observer = new MutationObserver(() => initMistriAddressMap());
    observer.observe(document.body, { childList: true, subtree: true });
    initMistriAddressMap();
</script>
@endscript
