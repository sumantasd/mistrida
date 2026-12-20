<div class="space-y-6">
    <div class="rounded-xl bg-[#092D55] text-white p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-bold">Cash / UPI on Service — Read-Only Monitoring</p>
            <p class="text-xs text-slate-300 mt-0.5">Customers pay Partners directly. Platform commission is deducted from the Partner Wallet after Completion OTP verification.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search booking # or Partner..." class="rounded-lg border-0 bg-white/10 text-white placeholder:text-slate-300 px-3 py-1.5 text-xs focus:ring-2 focus:ring-[#FF7900]" />
            <select wire:model.live="status" class="rounded-lg border-0 bg-white text-[#092D55] px-3 py-1.5 text-xs font-semibold">
                <option value="">All Direct Collections</option>
                <option value="pending">Pending</option>
                <option value="paid">Paid (Direct)</option>
            </select>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Booking / Service</th>
                        <th class="px-4 py-3 text-left">Customer &amp; Partner</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-left">Collection &amp; Booking</th>
                        <th class="px-4 py-3 text-right">Commission</th>
                        <th class="px-4 py-3 text-right">Wallet Deducted / Due</th>
                        <th class="px-4 py-3 text-left">Ledger Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $payment)
                        @php
                            $booking = $payment->booking;
                            $ledger = $booking?->commissionLedger;
                            $isCompleted = $booking?->status === \App\Enums\BookingStatus::Completed;
                            $ledgerLabel = match (true) {
                                ! $isCompleted => 'Pending Completion',
                                $ledger === null => 'Pending Admin Review',
                                $ledger->status === 'deducted' => 'Commission Deducted',
                                $ledger->status === 'partially_deducted' => 'Partially Deducted',
                                $ledger->status === 'outstanding' => 'Outstanding',
                                $ledger->status === 'rule_missing' => 'Rule Missing',
                                default => ucwords(str_replace('_', ' ', (string) $ledger->status)),
                            };
                            $ledgerBadge = match ($ledgerLabel) {
                                'Commission Deducted' => 'bg-emerald-50 text-emerald-700',
                                'Partially Deducted', 'Rule Missing', 'Pending Admin Review' => 'bg-amber-50 text-amber-800',
                                'Outstanding' => 'bg-rose-50 text-rose-700',
                                default => 'bg-slate-100 text-slate-700',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.finance.payments.show', $payment) }}" class="font-mono font-bold text-[#092D55] hover:underline">{{ $booking?->booking_number ?? $payment->payment_number }}</a>
                                <div class="text-slate-600">{{ $booking?->service_name_snapshot ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ $payment->customer?->name ?? '—' }}</div>
                                <div class="text-slate-500">Partner: {{ $payment->mistri?->name ?? 'Unassigned' }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold text-[#092D55]">₹{{ number_format((float) ($booking?->estimated_total_snapshot ?? $payment->amount), 2) }}</td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-700">{{ $payment->payment_method->label() }} ({{ $payment->status->label() }})</div>
                                <div class="text-slate-500">Booking: {{ $booking?->status?->label() ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($ledger && $ledger->commission_amount !== null)
                                    <div class="font-bold text-[#092D55]">₹{{ number_format((float) $ledger->commission_amount, 2) }}</div>
                                    <div class="text-slate-400">{{ $ledger->commission_rate }}%</div>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($ledger)
                                    <div class="text-emerald-700 font-semibold">Deducted: ₹{{ number_format((float) $ledger->wallet_deducted_amount, 2) }}</div>
                                    @if ((float) $ledger->outstanding_amount > 0)
                                        <div class="text-rose-700 font-bold">Due: ₹{{ number_format((float) $ledger->outstanding_amount, 2) }}</div>
                                    @endif
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $ledgerBadge }}">
                                    {{ $ledgerLabel }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">No Cash on Service records match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $payments->links() }}</div>
    </div>
</div>
