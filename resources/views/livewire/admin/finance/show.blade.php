<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-bold text-[#092D55]">{{ $payment->payment_number }}</h2>
                    <p class="text-xs text-slate-500">Booking {{ $payment->booking?->booking_number }} — {{ $payment->booking?->service_name_snapshot }}</p>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-800">{{ $payment->status->label() }}</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm border-t border-slate-100 pt-4">
                <div>
                    <div class="text-xs text-slate-500">Method</div>
                    <div class="font-semibold">{{ $payment->payment_method->label() }}</div>
                </div>
                <div>
                    <div class="text-xs text-slate-500">Amount</div>
                    <div class="font-semibold">₹{{ number_format((float) $payment->amount, 2) }}</div>
                </div>
                <div>
                    <div class="text-xs text-slate-500">Refunded</div>
                    <div class="font-semibold text-rose-600">₹{{ number_format((float) $payment->refunded_amount, 2) }}</div>
                </div>
                <div>
                    <div class="text-xs text-slate-500">Paid At</div>
                    <div class="font-semibold">{{ $payment->paid_at?->format('d M Y, h:i A') ?? 'Not paid yet' }}</div>
                </div>
            </div>

            @if (in_array($payment->status, [\App\Enums\PaymentStatus::Pending, \App\Enums\PaymentStatus::Initiated], true))
                <div class="border-t border-slate-100 pt-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <input type="text" wire:model="referenceNumber" placeholder="Cash receipt / reference # (optional)" class="rounded-lg border-slate-300 text-sm" />
                        <input type="text" wire:model="actionNotes" placeholder="Notes / failure reason (optional)" class="rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($payment->payment_method === \App\Enums\PaymentMethod::CashOnService)
                            @can('payments.confirm')
                                <button wire:click="confirmCash" class="rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 text-sm font-semibold">
                                    Confirm Cash on Service
                                </button>
                            @endcan
                        @endif
                        @can('payments.manage')
                            <button wire:click="markFailed" class="rounded-lg bg-rose-600 hover:bg-rose-700 text-white px-4 py-2 text-sm font-semibold">
                                Mark Failed
                            </button>
                            <button wire:click="cancelPayment" class="rounded-lg bg-slate-600 hover:bg-slate-700 text-white px-4 py-2 text-sm font-semibold">
                                Cancel Payment
                            </button>
                        @endcan
                    </div>
                </div>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
            <h3 class="text-sm font-semibold text-[#092D55]">Mistri Earning Snapshot</h3>
            @if ($payment->earning)
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">Gross:</span><span class="font-semibold">₹{{ number_format((float) $payment->earning->gross_amount, 2) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Commission ({{ $payment->earning->commission_type_snapshot }}):</span><span class="font-semibold text-amber-700">₹{{ number_format((float) $payment->earning->commission_amount, 2) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Mistri Net:</span><span class="font-semibold text-emerald-700">₹{{ number_format((float) $payment->earning->net_amount, 2) }}</span></div>
                </div>
            @else
                <p class="text-xs text-slate-500">Earning snapshot will be created once payment is confirmed.</p>
            @endif

            @if (in_array($payment->status, [\App\Enums\PaymentStatus::Paid, \App\Enums\PaymentStatus::PartiallyRefunded], true))
                @can('refunds.manage')
                    <div class="border-t border-slate-100 pt-4 space-y-2">
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Request Refund</h4>
                        <input type="number" step="0.01" wire:model="refundAmount" placeholder="Refund amount" class="w-full rounded-lg border-slate-300 text-sm" />
                        <input type="text" wire:model="refundReason" placeholder="Reason for refund" class="w-full rounded-lg border-slate-300 text-sm" />
                        <button wire:click="submitRefund" class="w-full rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white px-4 py-2 text-sm font-semibold">
                            Submit Refund Request
                        </button>
                    </div>
                @endcan
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <h3 class="text-sm font-semibold text-[#092D55] mb-3">Transaction Ledger</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-3 py-2 text-left">TXN #</th>
                        <th class="px-3 py-2 text-left">Type</th>
                        <th class="px-3 py-2 text-left">Status</th>
                        <th class="px-3 py-2 text-right">Amount</th>
                        <th class="px-3 py-2 text-left">Reference / Remarks</th>
                        <th class="px-3 py-2 text-left">Actor</th>
                        <th class="px-3 py-2 text-left">Timestamp</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($payment->transactions as $txn)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $txn->transaction_number }}</td>
                            <td class="px-3 py-2 capitalize">{{ $txn->type }}</td>
                            <td class="px-3 py-2 capitalize">{{ str_replace('_', ' ', $txn->status) }}</td>
                            <td class="px-3 py-2 text-right font-semibold">₹{{ number_format((float) $txn->amount, 2) }}</td>
                            <td class="px-3 py-2 text-xs text-slate-600">{{ $txn->reference ?: $txn->remarks }}</td>
                            <td class="px-3 py-2 text-xs">{{ $txn->actor?->name ?? 'System' }}</td>
                            <td class="px-3 py-2 text-xs text-slate-500">{{ $txn->created_at?->format('d M Y, h:i A') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
