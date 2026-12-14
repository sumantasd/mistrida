<div class="grid grid-cols-1 lg:grid-cols-12 gap-7 items-start">
    {{-- Left: Checkout Form --}}
    <div class="lg:col-span-7 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-6 sm:p-8 shadow-xs space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-[#FF7900]">Secure Booking Checkout</p>
                    <h1 class="text-2xl font-extrabold text-[#092D55] mt-0.5">Confirm Your Service Booking</h1>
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
                {{-- Customer Contact Summary --}}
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

            <form wire:submit="submitBooking" class="space-y-5">
                {{-- Schedule & Location --}}
                <div class="space-y-4">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">1. Schedule &amp; Service Address</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1.5">Service Area</label>
                            <select wire:model="service_area_id" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none">
                                <option value="">Select service area...</option>
                                @foreach ($profile->serviceAreas as $area)
                                    <option value="{{ $area->id }}">{{ $area->name }} ({{ $area->city?->name }})</option>
                                @endforeach
                            </select>
                            @error('service_area_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1.5">Preferred Date</label>
                            <input type="date" wire:model="scheduled_date" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none">
                            @error('scheduled_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1.5">Preferred Time Slot</label>
                            <select wire:model="scheduled_time" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none">
                                <option value="09:00">09:00 AM</option>
                                <option value="10:00">10:00 AM</option>
                                <option value="11:00">11:00 AM</option>
                                <option value="12:00">12:00 PM</option>
                                <option value="14:00">02:00 PM</option>
                                <option value="16:00">04:00 PM</option>
                                <option value="18:00">06:00 PM</option>
                            </select>
                            @error('scheduled_time') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1.5">Coupon Code (Optional)</label>
                            <input type="text" wire:model="coupon_code" placeholder="Enter coupon code" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm uppercase focus:border-[#FF7900] focus:outline-none">
                            @error('coupon_code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1.5">Full Service Address</label>
                        <input type="text" wire:model="address_line" placeholder="House / Flat no., Street, Landmark" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none">
                        @error('address_line') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1.5">Work Instructions / Problem Details</label>
                        <textarea wire:model="problem_description" rows="3" placeholder="Describe the issue or instructions for the Mistri..." class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#FF7900] focus:outline-none"></textarea>
                        @error('problem_description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                @if ($service->addons->isNotEmpty())
                    <div class="space-y-2.5 pt-4 border-t border-slate-100">
                        <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">2. Optional Service Add-ons</h2>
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

                {{-- Payment Method: Pay on Service --}}
                <div class="space-y-3 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#092D55]">
                        {{ $service->addons->isNotEmpty() ? '3.' : '2.' }} Payment Method
                    </h2>

                    <label class="flex items-start gap-3.5 rounded-2xl border-2 border-[#FF7900] bg-[#FFF4E8]/60 p-4 cursor-pointer">
                        <input type="radio" wire:model="payment_method" value="cash_on_service" checked class="mt-1 text-[#FF7900] focus:ring-[#FF7900]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-extrabold text-[#092D55]">Pay on Service</span>
                                <span class="rounded-full bg-[#FF7900] px-2.5 py-0.5 text-[10px] font-bold text-white uppercase">Selected</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-600">Pay directly after the service is completed. No advance online payment required.</p>
                        </div>
                    </label>
                    @error('payment_method') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                @error('mistri_id') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="submitBooking"
                    @disabled(! $isCustomerAuthenticated)
                    class="w-full rounded-xl bg-[#FF7900] hover:bg-[#e56d00] disabled:opacity-50 disabled:cursor-not-allowed py-3.5 px-6 text-sm font-bold text-white shadow-md transition cursor-pointer flex items-center justify-center gap-2"
                >
                    <span wire:loading.remove wire:target="submitBooking">Confirm Booking &bull; &#8377;{{ number_format($estimatedTotal, 2) }}</span>
                    <span wire:loading wire:target="submitBooking">Submitting Booking Request...</span>
                </button>
            </form>
        </div>
    </div>

    {{-- Right: Mistri Summary & Itemized Price Breakdown --}}
    <aside class="lg:col-span-5 space-y-5 lg:sticky lg:top-24">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <p class="text-xs font-bold uppercase tracking-wider text-[#FF7900]">Selected Professional</p>
            <div class="flex items-center gap-3.5">
                <img src="{{ $profile->avatarUrl() }}" alt="{{ $profile->user?->name }}" class="w-14 h-14 rounded-2xl object-cover border border-slate-200 bg-[#F4F7FB] shrink-0">
                <div>
                    <h2 class="text-base font-bold text-[#092D55]">{{ $profile->user?->name }}</h2>
                    <div class="flex flex-wrap items-center gap-2 mt-0.5">
                        @if ($profile->isVerified())
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">&#10003; Verified</span>
                        @endif
                        @if ((int) $profile->experience_years > 0)
                            <span class="text-xs text-slate-500">{{ $profile->experience_years }} yrs exp</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-2 text-xs sm:text-sm">
                <div class="flex justify-between gap-2">
                    <span class="text-slate-500">Category</span>
                    <span class="font-semibold text-[#092D55] text-right">{{ $service->category?->name }}</span>
                </div>
                @if ($service->subcategory)
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Subcategory</span>
                        <span class="font-semibold text-[#092D55] text-right">{{ $service->subcategory->name }}</span>
                    </div>
                @endif
                <div class="flex justify-between gap-2">
                    <span class="text-slate-500">Service</span>
                    <span class="font-semibold text-[#092D55] text-right">{{ $service->name }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-slate-500">Scheduled</span>
                    <span class="font-semibold text-[#092D55] text-right">{{ $scheduled_date }} &bull; {{ $scheduled_time }}</span>
                </div>
            </div>
        </div>

        <div class="bg-[#092D55] text-white rounded-2xl p-6 shadow-md space-y-3 text-sm">
            <h3 class="text-base font-extrabold">Itemized Price Breakdown</h3>
            <div class="flex justify-between text-white/85">
                <span>Service Charge ({{ ucfirst(str_replace('_', ' ', $service->pricing_type)) }})</span>
                <span class="font-semibold text-white">&#8377;{{ number_format($basePrice, 2) }}</span>
            </div>
            @if ($inspectionFee > 0)
                <div class="flex justify-between text-white/85">
                    <span>Inspection Fee</span>
                    <span class="font-semibold text-white">&#8377;{{ number_format($inspectionFee, 2) }}</span>
                </div>
            @endif
            @if ($addonsTotal > 0)
                <div class="flex justify-between text-white/85">
                    <span>Selected Add-ons</span>
                    <span class="font-semibold text-white">&#8377;{{ number_format($addonsTotal, 2) }}</span>
                </div>
            @endif
            <div class="pt-3 border-t border-white/15 flex justify-between items-center text-base font-extrabold">
                <span>Final Payable Amount</span>
                <span class="text-xl text-[#FF7900]">&#8377;{{ number_format($estimatedTotal, 2) }}</span>
            </div>
            <div class="rounded-xl bg-white/10 px-3.5 py-2.5 text-xs text-white/90">
                Payment Method: <span class="font-bold text-[#FF7900]">Pay on Service</span> &mdash; Payable upon completion.
            </div>
        </div>
    </aside>

    {{-- Mobile Sticky Checkout Confirm Bar --}}
    <div class="lg:hidden fixed bottom-16 inset-x-0 z-30 bg-white/95 backdrop-blur border-t border-slate-200 px-4 py-3 shadow-[0_-4px_14px_rgba(10,37,64,0.08)] flex items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-semibold text-slate-500">Pay on Service</p>
            <p class="text-base font-extrabold text-[#0A2540]">&#8377;{{ number_format($estimatedTotal, 2) }}</p>
        </div>
        <button
            type="button"
            wire:click="submitBooking"
            wire:loading.attr="disabled"
            class="shrink-0 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-2.5 text-xs font-extrabold text-white shadow-sm transition disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="submitBooking">Confirm Booking</span>
            <span wire:loading wire:target="submitBooking">Confirming...</span>
        </button>
    </div>
</div>
