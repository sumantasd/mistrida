<div class="space-y-5">
    <div>
        <nav class="hidden lg:flex text-xs text-slate-500 items-center gap-1.5 mb-2" aria-label="Breadcrumb">
            <a href="{{ route('website.home') }}" class="hover:text-[#0A2540]">Home</a>
            <span>&gt;</span>
            <a href="{{ route('customer.profile') }}" class="hover:text-[#0A2540]">Profile</a>
            <span>&gt;</span>
            <span class="text-[#0A2540] font-semibold">Payment History</span>
        </nav>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Payment History</h1>
        <p class="text-xs sm:text-sm text-slate-600">Review your Pay on Service bills, completed payments, and receipts.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach(['all' => 'All', 'pending' => 'Pending', 'paid' => 'Paid', 'refunded' => 'Refunded'] as $key => $label)
            <button type="button"
                    wire:click="setFilter('{{ $key }}')"
                    class="rounded-xl px-3.5 py-2 text-xs font-bold border transition {{ $statusFilter === $key ? 'bg-[#0A2540] border-[#0A2540] text-white' : 'bg-white border-slate-200 text-[#0A2540]' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if($payments->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center shadow-sm">
            <h2 class="text-base font-extrabold text-[#0A2540]">No Payments Found</h2>
            <p class="mt-1 text-xs sm:text-sm text-slate-600">Your booking payment records will appear here.</p>
            <a href="{{ route('website.services') }}" class="mt-4 inline-flex items-center justify-center rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2 text-xs font-bold text-white transition">
                Browse Services
            </a>
        </div>
    @else
        <div class="space-y-3">
            @foreach($payments as $payment)
                @php
                    $methodValue = $payment->payment_method?->value ?? (string) $payment->payment_method;
                    $methodLabel = $methodValue === 'cash_on_service' ? 'Pay on Service' : ucfirst(str_replace('_', ' ', $methodValue));
                    $statusValue = $payment->status?->value ?? (string) $payment->status;
                    $statusClasses = match ($statusValue) {
                        'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'refunded' => 'bg-blue-50 text-blue-700 border-blue-200',
                        'failed' => 'bg-red-50 text-red-700 border-red-200',
                        default => 'bg-amber-50 text-amber-700 border-amber-200',
                    };
                @endphp
                <article class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-extrabold text-[#0A2540]">{{ $payment->payment_number }}</span>
                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold {{ $statusClasses }}">
                                {{ ucfirst($statusValue) }}
                            </span>
                            <span class="inline-flex items-center rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                {{ $methodLabel }}
                            </span>
                        </div>
                        <p class="text-sm font-bold text-[#0A2540]">
                            {{ $payment->booking?->service?->name ?? 'Mistri Da Service' }}
                        </p>
                        @if($payment->booking)
                            <p class="text-xs text-slate-500">
                                Booking #{{ $payment->booking->booking_number }}
                                @if($payment->paid_at)
                                    &middot; Paid {{ $payment->paid_at->format('d M Y, h:i A') }}
                                @elseif($payment->booking->scheduled_date)
                                    &middot; Scheduled {{ $payment->booking->scheduled_date->format('d M Y') }}
                                @endif
                            </p>
                        @endif
                    </div>

                    <div class="flex items-center justify-between sm:justify-end gap-4 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                        <div class="text-left sm:text-right">
                            <p class="text-[11px] text-slate-500">Amount</p>
                            <p class="text-lg font-extrabold text-[#0A2540]">₹{{ number_format((float) $payment->amount, 0) }}</p>
                        </div>
                        @if($payment->booking_id)
                            <a href="{{ route('customer.bookings.show', $payment->booking_id) }}" class="rounded-xl border border-slate-200 hover:border-[#0A2540] px-3.5 py-2 text-xs font-bold text-[#0A2540] transition">
                                View Booking
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
