<div class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center justify-between">
        <div class="flex flex-wrap gap-3 items-center">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search TXN #, PAY #, or reference..."
                class="w-72 rounded-lg border-slate-300 text-sm focus:border-[#092D55] focus:ring-[#092D55]" />
            <select wire:model.live="purpose" class="rounded-lg border-slate-300 text-sm focus:border-[#092D55] focus:ring-[#092D55]">
                <option value="">All Categories</option>
                <option value="booking">Booking Payment</option>
                <option value="wallet_recharge">Partner Wallet Recharge</option>
                <option value="customer_subscription">Customer Subscription</option>
                <option value="partner_subscription">Partner Subscription</option>
            </select>
            <select wire:model.live="type" class="rounded-lg border-slate-300 text-sm focus:border-[#092D55] focus:ring-[#092D55]">
                <option value="">All Types</option>
                <option value="charge">Charge</option>
                <option value="confirmation">Confirmation</option>
                <option value="refund">Refund</option>
                <option value="failure">Failure</option>
                <option value="cancellation">Cancellation</option>
            </select>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Transaction #</th>
                        <th class="px-4 py-3 text-left">Payment #</th>
                        <th class="px-4 py-3 text-left">Category</th>
                        <th class="px-4 py-3 text-left">Booking #</th>
                        <th class="px-4 py-3 text-left">Type</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-left">Reference / Actor</th>
                        <th class="px-4 py-3 text-left">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $txn)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium text-[#092D55]">{{ $txn->transaction_number }}</td>
                            <td class="px-4 py-3">
                                @if ($txn->payment)
                                    <a href="{{ route('admin.finance.payments.show', $txn->payment) }}" class="text-[#FF7900] hover:underline font-medium">
                                        {{ $txn->payment->payment_number }}
                                    </a>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $pPurpose = $txn->payment?->payment_purpose ?? 'booking';
                                    $catLabel = match (true) {
                                        $pPurpose === 'wallet_recharge' => 'Partner Wallet Recharge',
                                        $pPurpose === 'subscription' && $txn->payment?->partner_subscription_id !== null => 'Partner Subscription',
                                        $pPurpose === 'subscription' => 'Customer Subscription',
                                        default => 'Booking Payment',
                                    };
                                    $catClass = match (true) {
                                        $pPurpose === 'wallet_recharge' => 'bg-indigo-50 text-indigo-700',
                                        $pPurpose === 'subscription' => 'bg-amber-50 text-amber-800',
                                        default => 'bg-emerald-50 text-emerald-700',
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $catClass }}">{{ $catLabel }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $txn->payment?->booking?->booking_number ?? '—' }}</td>
                            <td class="px-4 py-3 capitalize">{{ $txn->type }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-700 capitalize">
                                    {{ str_replace('_', ' ', $txn->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold">₹{{ number_format((float) $txn->amount, 2) }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                <div>{{ $txn->reference ?: '—' }}</div>
                                <div>{{ $txn->actor?->name ?? 'System' }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $txn->created_at?->format('d M Y, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-500">No payment transactions recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $transactions->links() }}</div>
    </div>
</div>
