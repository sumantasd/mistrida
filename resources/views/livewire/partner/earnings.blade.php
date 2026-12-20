<div class="space-y-6">
    {{-- Header --}}
    <x-partner.page-header title="Earnings & Commission Summary" subtitle="Direct customer collections from completed jobs, wallet balance, and platform commission settlements.">
        <x-slot:actions>
            <a href="{{ route('partner.wallet') }}" class="rounded-xl border border-slate-200 bg-white hover:border-[#0C2942] px-4 py-2.5 text-xs font-extrabold text-[#0C2942] transition">
                Wallet Dashboard
            </a>
            <a href="{{ route('partner.wallet') }}#recharge" class="rounded-xl bg-[#F47716] hover:bg-[#e56d00] px-4 py-2.5 text-xs font-extrabold text-white shadow-xs transition">
                Recharge Wallet &rarr;
            </a>
        </x-slot:actions>
    </x-partner.page-header>

    {{-- Wallet & Commission KPIs --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <x-partner.stat-card
            label="Wallet Balance"
            :value="'₹'.number_format((float) ($kpis['wallet_balance'] ?? 0), 2)"
            :accent="true"
            class="col-span-2 md:col-span-1"
            icon-path="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"
        />
        <x-partner.stat-card
            label="Outstanding Commission"
            :value="'₹'.number_format((float) ($kpis['outstanding_commission'] ?? 0), 2)"
            :value-class="($kpis['outstanding_commission'] ?? 0) > 0 ? 'text-[#DC3545]' : 'text-[#079669]'"
        />
        @foreach ([
            ['Total Service Value (Completed)', '₹'.number_format((float) ($kpis['total_service_value'] ?? 0), 2), 'text-[#0C2942]'],
            ['Total Commission Generated', '₹'.number_format((float) ($kpis['total_commission_generated'] ?? 0), 2), 'text-[#0C2942]'],
            ['Total Commission Deducted', '₹'.number_format((float) ($kpis['total_commission_deducted'] ?? 0), 2), 'text-[#079669]'],
            ['Total Outstanding Settled', '₹'.number_format((float) ($kpis['total_outstanding_settled'] ?? 0), 2), 'text-[#079669]'],
            ['Total Wallet Recharge', '₹'.number_format((float) ($kpis['total_wallet_recharge'] ?? 0), 2), 'text-[#0C2942]'],
            ['Admin Wallet Adjustments', '₹'.number_format((float) ($kpis['total_admin_adjustments'] ?? 0), 2), 'text-[#123B59]'],
        ] as [$label, $val, $color])
            <x-partner.stat-card :label="$label" :value="$val" :value-class="$color" />
        @endforeach
    </div>

    {{-- Direct Collection Model Notice --}}
    <div class="rounded-2xl bg-[#F5F8FC] border border-slate-200/80 px-4 py-3 text-xs text-slate-600 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <span>
            <strong class="text-[#0A2540]">Direct Collection Model:</strong> You collect service payments directly from customers via Cash or UPI. Platform commission is deducted from your Partner Wallet after job completion OTP verification.
        </span>
        <a href="{{ route('partner.wallet') }}" class="shrink-0 font-extrabold text-[#FF6B00] hover:underline">Manage Wallet &rarr;</a>
    </div>

    {{-- Filters & Search --}}
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-center gap-2 overflow-x-auto pb-1 lg:pb-0">
            @foreach ([
                'all' => 'All Time',
                'this_month' => 'This Month',
                'last_month' => 'Last Month',
                'custom' => 'Custom Dates',
            ] as $pKey => $pLabel)
                <button
                    type="button"
                    wire:click="setPeriod('{{ $pKey }}')"
                    class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer {{ $period === $pKey ? 'bg-[#0A2540] text-white' : 'bg-[#F5F8FC] text-[#0A2540] hover:bg-slate-100' }}"
                >
                    {{ $pLabel }}
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input type="date" wire:model.live="dateFrom" aria-label="From Date" class="rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2 text-xs text-[#0A2540]" />
            <input type="date" wire:model.live="dateTo" aria-label="To Date" class="rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2 text-xs text-[#0A2540]" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search booking # or service..." class="w-full sm:w-56 rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2 text-xs text-[#0A2540]" />
        </div>
    </div>

    {{-- Desktop Table (>= lg) --}}
    <div class="hidden lg:block rounded-2xl bg-white border border-slate-200/80 overflow-hidden shadow-xs">
        <table class="w-full text-left text-xs">
            <thead class="bg-[#F5F8FC] text-slate-500 uppercase border-b border-slate-200 text-[11px] font-extrabold">
                <tr>
                    <th class="px-4 py-3">A. Booking Info</th>
                    <th class="px-4 py-3">B. Customer Payment (Direct)</th>
                    <th class="px-4 py-3">C. Platform Commission</th>
                    <th class="px-4 py-3">Commission Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($completedBookings as $booking)
                    @php
                        $latestPayment = $booking->payments->first();
                        $ledger = $booking->commissionLedger;
                        $otpVerified = $booking->otps->isNotEmpty();
                    @endphp
                    <tr class="hover:bg-[#F5F8FC]/60">
                        <td class="px-4 py-3.5">
                            <span class="font-mono font-extrabold text-[#FF6B00]">{{ $booking->booking_number }}</span>
                            <div class="font-bold text-[#0A2540]">{{ $booking->service_name_snapshot }}</div>
                            <div class="text-[11px] text-slate-400">
                                Completed {{ $booking->completed_at?->format('d M Y, h:i A') ?? '—' }}
                                &bull;
                                <span class="font-semibold {{ $otpVerified ? 'text-emerald-700' : 'text-slate-500' }}">
                                    {{ $otpVerified ? 'Completion OTP Verified' : 'Completed' }}
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $booking->estimated_total_snapshot, 2) }}</div>
                            <div class="text-[11px] text-slate-500">
                                {{ $latestPayment?->payment_method?->label() ?? 'Direct Cash/UPI' }}
                                &bull;
                                {{ $latestPayment?->status?->label() ?? 'Direct Collection' }}
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            @if ($ledger)
                                <div class="font-extrabold text-rose-700">&#8377;{{ number_format((float) $ledger->commission_amount, 2) }}</div>
                                <div class="text-[11px] text-slate-500">
                                    Deducted: &#8377;{{ number_format((float) $ledger->wallet_deducted_amount, 2) }}
                                    @if ((float) $ledger->outstanding_amount > 0)
                                        &bull; <span class="text-rose-700 font-semibold">Due: &#8377;{{ number_format((float) $ledger->outstanding_amount, 2) }}</span>
                                    @endif
                                </div>
                            @else
                                <span class="font-semibold text-amber-700">Commission Pending Admin Review</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5">
                            @php
                                $ledgerStatus = $ledger?->status ?? 'pending_review';
                                $badgeClass = match ($ledgerStatus) {
                                    'deducted' => 'bg-emerald-100 text-emerald-800',
                                    'partially_deducted' => 'bg-amber-100 text-amber-800',
                                    'outstanding' => 'bg-rose-100 text-rose-800',
                                    'rule_missing', 'pending_review' => 'bg-amber-100 text-amber-800',
                                    default => 'bg-slate-100 text-slate-600',
                                };
                                $badgeLabel = $ledgerStatus === 'pending_review'
                                    ? 'Commission Pending Admin Review'
                                    : ucwords(str_replace('_', ' ', $ledgerStatus));
                            @endphp
                            <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $badgeClass }}">
                                {{ $badgeLabel }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-12 text-center text-slate-500">No completed bookings found for the selected filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Mobile Cards (< lg) --}}
    <div class="lg:hidden space-y-3">
        @forelse ($completedBookings as $booking)
            @php
                $latestPayment = $booking->payments->first();
                $ledger = $booking->commissionLedger;
                $otpVerified = $booking->otps->isNotEmpty();
            @endphp
            <article class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="font-mono text-xs font-extrabold text-[#FF6B00]">{{ $booking->booking_number }}</span>
                        <h3 class="text-sm font-extrabold text-[#0A2540]">{{ $booking->service_name_snapshot }}</h3>
                        <p class="text-[11px] text-slate-500">
                            {{ $booking->completed_at?->format('d M Y, h:i A') ?? '—' }}
                            &bull; {{ $otpVerified ? 'OTP Verified' : 'Completed' }}
                        </p>
                    </div>
                    <span class="rounded-full bg-[#F5F8FC] border border-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-[#0A2540]">
                        {{ $ledger ? ucwords(str_replace('_', ' ', $ledger->status)) : 'Pending Admin Review' }}
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-2 rounded-xl bg-[#F5F8FC] p-3 text-xs">
                    <div>
                        <p class="text-[10px] text-slate-500 uppercase font-semibold">Direct Collection</p>
                        <p class="font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $booking->estimated_total_snapshot, 2) }}</p>
                        <p class="text-[10px] text-slate-500">{{ $latestPayment?->payment_method?->label() ?? 'Direct Cash/UPI' }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] text-slate-500 uppercase font-semibold">Platform Commission</p>
                        @if ($ledger)
                            <p class="font-extrabold text-rose-700">&#8377;{{ number_format((float) $ledger->commission_amount, 2) }}</p>
                            <p class="text-[10px] text-slate-500">Deducted: &#8377;{{ number_format((float) $ledger->wallet_deducted_amount, 2) }}</p>
                        @else
                            <p class="font-bold text-amber-700">Commission Pending Admin Review</p>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-xs text-slate-500">
                No completed bookings found for the selected filter.
            </div>
        @endforelse
    </div>

    <div>{{ $completedBookings->links() }}</div>
</div>
