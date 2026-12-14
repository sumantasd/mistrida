<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Payout History &amp; Requests</h1>
        <p class="text-xs sm:text-sm text-slate-600">Minimum payout amount: &#8377;{{ number_format((float) ($settings['minimum_payout_amount'] ?? 0), 2) }}</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <form wire:submit="requestPayout" class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Request Payout</h2>
            <p class="text-xs text-slate-500">Available Balance: <strong class="text-[#0A2540]">&#8377;{{ number_format((float) ($balance['available_balance'] ?? 0), 2) }}</strong></p>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Amount (INR) *</label>
                <input type="number" step="0.01" wire:model="amount" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-sm" />
                @error('amount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Method *</label>
                <select wire:model="payoutMethod" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-sm">
                    <option value="upi">UPI</option>
                    <option value="bank_transfer">Bank Transfer</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">UPI ID / Bank Account *</label>
                <input type="text" wire:model="accountIdentifier" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-sm" />
                @error('accountIdentifier') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="w-full rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2.5 text-xs font-bold text-white cursor-pointer">Submit Request</button>
        </form>

        <div class="lg:col-span-2 rounded-[16px] bg-white border border-slate-200 overflow-x-auto shadow-xs">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Reference</th>
                        <th class="px-4 py-3">Method</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payouts as $payout)
                        <tr>
                            <td class="px-4 py-3 font-bold text-[#0A2540]">{{ $payout->payout_number ?? '#'.$payout->id }}</td>
                            <td class="px-4 py-3">{{ strtoupper(str_replace('_', ' ', (string) $payout->payout_method)) }}</td>
                            <td class="px-4 py-3 font-bold">&#8377;{{ number_format((float) $payout->amount, 2) }}</td>
                            <td class="px-4 py-3">{{ ucfirst($payout->status?->value ?? $payout->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No payout requests yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4 border-t border-slate-100">{{ $payouts->links() }}</div>
        </div>
    </div>
</div>
