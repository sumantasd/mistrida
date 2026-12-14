<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-between">
        <div class="text-sm text-slate-600">Manage customer refund requests and record manual refund references.</div>
        <select wire:model.live="status" class="rounded-lg border-slate-300 text-sm">
            <option value="">All Statuses</option>
            <option value="requested">Requested</option>
            <option value="approved">Approved</option>
            <option value="processed">Processed</option>
            <option value="rejected">Rejected</option>
        </select>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Refund #</th>
                        <th class="px-4 py-3 text-left">Payment / Booking</th>
                        <th class="px-4 py-3 text-left">Reason</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($refunds as $refund)
                        <tr>
                            <td class="px-4 py-3 font-medium text-[#092D55]">{{ $refund->refund_number }}</td>
                            <td class="px-4 py-3 text-xs">
                                <div class="font-semibold">{{ $refund->payment?->payment_number }}</div>
                                <div class="text-slate-500">{{ $refund->booking?->booking_number }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $refund->reason }}</td>
                            <td class="px-4 py-3 text-right font-semibold">₹{{ number_format((float) $refund->amount, 2) }}</td>
                            <td class="px-4 py-3 capitalize">{{ $refund->status }}</td>
                            <td class="px-4 py-3 text-right">
                                @can('refunds.manage')
                                    @if ($refund->status === 'requested')
                                        <div class="inline-flex flex-wrap gap-2 items-center justify-end">
                                            <button wire:click="approve({{ $refund->id }})" class="rounded bg-emerald-600 text-white px-2.5 py-1 text-xs font-semibold">Approve</button>
                                            <input type="text" wire:model="reasons.{{ $refund->id }}" placeholder="Rejection reason" class="w-36 rounded border-slate-300 text-xs py-1" />
                                            <button wire:click="reject({{ $refund->id }})" class="rounded bg-rose-600 text-white px-2.5 py-1 text-xs font-semibold">Reject</button>
                                        </div>
                                    @elseif ($refund->status === 'approved')
                                        <div class="inline-flex gap-2 items-center justify-end">
                                            <input type="text" wire:model="references.{{ $refund->id }}" placeholder="Refund ref #" class="w-36 rounded border-slate-300 text-xs py-1" />
                                            <button wire:click="process({{ $refund->id }})" class="rounded bg-[#FF7900] text-white px-2.5 py-1 text-xs font-semibold">Process</button>
                                        </div>
                                    @else
                                        <span class="text-xs text-slate-500">{{ $refund->manual_reference ?: $refund->rejection_reason ?: '—' }}</span>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">No refund requests found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $refunds->links() }}</div>
    </div>
</div>
