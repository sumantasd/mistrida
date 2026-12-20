@extends('layouts.website')

@section('content')
<div class="bg-[#F8FAFC] border-t border-slate-100">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="font-mono text-xs font-bold text-[#FF7900]">{{ $booking->booking_number }}</p>
                <h1 class="text-2xl font-extrabold text-[#092D55]">{{ $booking->service_name_snapshot }}</h1>
            </div>
            <a href="{{ route('customer.dashboard') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-[#092D55]">
                &larr; My Bookings
            </a>
        </div>

        @if ($booking->status === \App\Enums\BookingStatus::Rejected)
            <div class="rounded-2xl bg-rose-50 border border-rose-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <p class="text-sm font-bold text-rose-800">Selected Mistri Could Not Accept</p>
                    <p class="text-xs text-rose-700 mt-0.5">{{ $booking->rejection_reason ?: 'Please select another verified Mistri for this service.' }}</p>
                </div>
                @if ($booking->service)
                    <a href="{{ route('website.services.mistris', $booking->service->slug) }}" class="rounded-xl bg-[#FF7900] px-4 py-2.5 text-xs font-bold text-white shrink-0">
                        Select Another Mistri
                    </a>
                @endif
            </div>
        @endif

        @if (session('status'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">
                {{ session('status') }}
            </div>
        @endif
        @if (session('error'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800">
                {{ session('error') }}
            </div>
        @endif

        @php
            $latestPayment = $booking->payments->sortByDesc('id')->first();
            $mistriAvatar = $booking->mistri?->mistriProfile?->avatarUrl() ?? \App\Support\MistriAvatar::url(null);
            $timelineSteps = [
                'pending' => 'Booking Submitted',
                'confirmed' => 'Booking Confirmed',
                'on_the_way' => 'Mistri is on the way',
                'arrived' => 'Mistri has arrived',
                'in_progress' => 'Work Started',
                'awaiting_customer_verification' => 'Awaiting Customer Verification',
                'completed' => 'Work Completed',
            ];
            $currentStatusValue = $booking->status?->value ?? 'pending';
            $normalizedStepKey = $currentStatusValue === 'accepted' ? 'confirmed' : $currentStatusValue;
            $stepKeys = array_keys($timelineSteps);
            $activeStepIndex = array_search($normalizedStepKey, $stepKeys, true);
        @endphp

        {{-- Start Job OTP Card (Visible ONLY to authenticated booking owner) --}}
        @if (in_array($booking->status, [\App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::OnTheWay, \App\Enums\BookingStatus::Arrived], true))
            <section class="rounded-2xl bg-white border-2 border-[#0A2540]/15 p-5 sm:p-6 shadow-xs space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-700">Your Booking is Confirmed</p>
                        <h2 class="text-base sm:text-lg font-extrabold text-[#0A2540] mt-0.5">Start Job Verification Code</h2>
                    </div>
                    <form method="POST" action="{{ route('customer.bookings.refresh-otp', $booking) }}">
                        @csrf
                        <input type="hidden" name="purpose" value="start_job">
                        <button type="submit" class="rounded-xl border border-slate-200 bg-[#F8FAFC] hover:border-[#FF6B00] px-3 py-1.5 text-xs font-bold text-[#0A2540] cursor-pointer">
                            Refresh Code
                        </button>
                    </form>
                </div>

                @if (! empty($startJobOtp['code']))
                    <div class="rounded-2xl bg-[#0A2540] text-white px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] uppercase tracking-wider text-slate-300 font-bold">6-Digit Start OTP</p>
                            <p class="font-mono text-2xl sm:text-3xl font-extrabold tracking-[0.25em] text-[#FF6B00] mt-1">{{ $startJobOtp['code'] }}</p>
                        </div>
                        <p class="text-xs text-slate-200 max-w-xs leading-relaxed">
                            Share this code with your Mistri only after they arrive and are ready to start the service.
                        </p>
                    </div>
                @else
                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
                        Your previous Start Job code expired or exceeded attempts. Click <strong>Refresh Code</strong> above to generate a new 6-digit code.
                    </div>
                @endif
            </section>
        @endif

        {{-- Completion Verification OTP Card (Visible ONLY when Partner requests completion) --}}
        @if ($booking->status === \App\Enums\BookingStatus::AwaitingCustomerVerification)
            <section class="rounded-2xl bg-white border-2 border-[#FF6B00]/40 p-5 sm:p-6 shadow-xs space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-extrabold uppercase tracking-wider text-[#FF6B00]">Mistri has requested job completion verification.</p>
                        <h2 class="text-base sm:text-lg font-extrabold text-[#0A2540] mt-0.5">Completion Verification Code</h2>
                    </div>
                    <form method="POST" action="{{ route('customer.bookings.refresh-otp', $booking) }}">
                        @csrf
                        <input type="hidden" name="purpose" value="complete_job">
                        <button type="submit" class="rounded-xl border border-slate-200 bg-[#F8FAFC] hover:border-[#FF6B00] px-3 py-1.5 text-xs font-bold text-[#0A2540] cursor-pointer">
                            Refresh Code
                        </button>
                    </form>
                </div>

                @if (! empty($completionOtp['code']))
                    <div class="rounded-2xl bg-[#FFF4E8] border border-[#FF6B00]/30 px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] uppercase tracking-wider text-[#0A2540]/70 font-bold">6-Digit Completion OTP</p>
                            <p class="font-mono text-2xl sm:text-3xl font-extrabold tracking-[0.25em] text-[#FF6B00] mt-1">{{ $completionOtp['code'] }}</p>
                        </div>
                        <p class="text-xs text-[#0A2540] max-w-xs leading-relaxed">
                            Share this code with your Mistri only after checking that the service has been completed satisfactorily.
                        </p>
                    </div>
                @else
                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
                        Your Completion Verification Code expired or exceeded attempts. Click <strong>Refresh Code</strong> above to generate a new 6-digit code.
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs text-slate-600">
                    <span>Not satisfied with the work? Do not share the code yet.</span>
                    <a href="{{ route('website.contact') }}" class="font-bold text-[#FF6B00] hover:underline">Report a problem / Contact Support &rarr;</a>
                </div>
            </section>
        @endif

        @if ($booking->status === \App\Enums\BookingStatus::Completed)
            <div id="review-section">
                <livewire:customer.booking-review :booking="$booking" />
            </div>
        @endif

        @if($activeStepIndex !== false)
            <section class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-sm font-extrabold text-[#0A2540] mb-4">Booking Progress</h2>
                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
                    @foreach($timelineSteps as $stepKey => $stepLabel)
                        @php
                            $idx = array_search($stepKey, $stepKeys, true);
                            $isDone = $idx <= $activeStepIndex;
                            $isCurrent = $idx === $activeStepIndex;
                        @endphp
                        <div class="flex flex-col items-center text-center gap-1.5">
                            <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-xs font-extrabold border-2 transition {{ $isCurrent ? 'bg-[#FF6B00] border-[#FF6B00] text-white' : ($isDone ? 'bg-[#0A2540] border-[#0A2540] text-white' : 'bg-white border-slate-200 text-slate-400') }}">
                                {{ $idx + 1 }}
                            </div>
                            <span class="text-[10px] sm:text-xs font-bold leading-tight {{ $isDone ? 'text-[#0A2540]' : 'text-slate-400' }}">
                                {{ $stepLabel }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-3">
                <h2 class="text-base font-extrabold text-[#092D55]">Selected Mistri</h2>
                <div class="flex items-center gap-3.5">
                    <img src="{{ $mistriAvatar }}" alt="{{ $booking->mistri?->name }}" class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-[#F4F7FB] shrink-0">
                    <div>
                        <p class="text-sm font-bold text-[#092D55]">{{ $booking->mistri?->name }}</p>
                        <p class="text-xs text-slate-500">Booking Status: <span class="font-bold text-[#FF7900]">{{ $booking->status?->customerLabel() }}</span></p>
                    </div>
                </div>
                <p class="text-xs text-slate-600">Scheduled: {{ $booking->scheduled_date?->format('d M Y') }} at {{ $booking->scheduled_time }}</p>
                <p class="text-xs text-slate-600">Address: {{ $booking->address_snapshot['line_1'] ?? ($booking->address_snapshot['address_line_1'] ?? '') }}</p>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-2.5 text-xs sm:text-sm">
                <h2 class="text-base font-extrabold text-[#092D55]">Price &amp; Payment</h2>
                <div class="flex justify-between"><span>Base Price</span><span>&#8377;{{ number_format((float) $booking->service_base_price_snapshot, 2) }}</span></div>
                @if ((float) $booking->inspection_fee_snapshot > 0)
                    <div class="flex justify-between"><span>Inspection Fee</span><span>&#8377;{{ number_format((float) $booking->inspection_fee_snapshot, 2) }}</span></div>
                @endif
                @if ((float) $booking->addons_total_snapshot > 0)
                    <div class="flex justify-between"><span>Add-ons</span><span>&#8377;{{ number_format((float) $booking->addons_total_snapshot, 2) }}</span></div>
                @endif
                @if ((float) $booking->discount_amount_snapshot > 0)
                    <div class="flex justify-between text-emerald-700"><span>Discount</span><span>-&#8377;{{ number_format((float) $booking->discount_amount_snapshot, 2) }}</span></div>
                @endif
                <div class="pt-2 border-t border-slate-100 flex justify-between font-extrabold text-[#092D55]">
                    <span>Total Payable</span>
                    <span>&#8377;{{ number_format((float) $booking->estimated_total_snapshot, 2) }}</span>
                </div>
                @if ($latestPayment)
                    <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="text-slate-600">Payment Method: <strong class="text-[#092D55]">{{ $latestPayment->payment_method?->label() }}</strong></span>
                        <span class="rounded-full px-2.5 py-0.5 font-bold {{ $latestPayment->status === \App\Enums\PaymentStatus::Paid ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                            {{ $latestPayment->status?->label() }}
                        </span>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
