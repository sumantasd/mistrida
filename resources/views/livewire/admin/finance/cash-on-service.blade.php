<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-between">
        <div class="text-sm text-slate-600">Confirm Cash on Service collections once service is confirmed, in progress, or completed.</div>
        <select wire:model.live="status" class="rounded-lg border-slate-300 text-sm">
            <option value="pending">Pending Collection</option>
            <option value="paid">Confirmed / Paid</option>
            <option value="">All Cash on Service</option>
        </select>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Payment #</th>
                        <th class="px-4 py-3 text-left">Booking</th>
                        <th class="px-4 py-3 text-left">Customer</th>
                        <th class="px-4 py-3 text-left">Mistri</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="px-4 py-3 font-medium text-[#092D55]">
                                <a href="{{ route('admin.finance.payments.show', $payment) }}" class="hover:underline">{{ $payment->payment_number }}</a>
                            </td>
                            <td class="px-4 py-3">{{ $payment->booking?->booking_number ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $payment->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $payment->mistri?->name ?? 'Unassigned' }}</td>
                            <td class="px-4 py-3 text-right font-semibold">₹{{ number_format((float) $payment->amount, 2) }}</td>
                            <td class="px-4 py-3">{{ $payment->status->label() }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($payment->status === \App\Enums\PaymentStatus::Pending)
                                    @can('payments.confirm')
                                        <button wire:click="confirmPayment({{ $payment->id }})" class="rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 text-xs font-semibold">
                                            Confirm Cash
                                        </button>
                                    @endcan
                                @else
                                    <a href="{{ route('admin.finance.payments.show', $payment) }}" class="text-[#FF7900] text-xs font-semibold hover:underline">View</a>
                                @endif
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
