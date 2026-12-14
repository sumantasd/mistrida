<div class="max-w-2xl space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-6">
        <form wire:submit="save" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Currency Code</label>
                    <input type="text" wire:model="currency" maxlength="3" class="w-full rounded-lg border-slate-300 text-sm uppercase" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Minimum Payout Amount</label>
                    <input type="number" step="0.01" wire:model="minimumPayoutAmount" class="w-full rounded-lg border-slate-300 text-sm" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Refund Window (Days)</label>
                    <input type="number" wire:model="refundWindowDays" class="w-full rounded-lg border-slate-300 text-sm" />
                </div>
                <div class="flex items-center gap-6 pt-5">
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="cashOnServiceEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Cash on Service</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="onlineGatewayEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Online Gateway</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Payout Schedule Note</label>
                <textarea wire:model="payoutScheduleNote" rows="3" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
            </div>

            <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-5 py-2 text-sm">
                Save Financial Settings
            </button>
        </form>
    </div>
</div>
