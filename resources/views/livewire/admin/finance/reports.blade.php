<div class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-4 items-end">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">From Date</label>
            <input type="date" wire:model.live="fromDate" class="rounded-lg border-slate-300 text-sm" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">To Date</label>
            <input type="date" wire:model.live="toDate" class="rounded-lg border-slate-300 text-sm" />
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Gross Collected ({{ $currency }})</div>
            <div class="mt-1 text-2xl font-bold text-[#092D55]">₹{{ number_format($summary['gross_collected'], 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Net Revenue After Refunds</div>
            <div class="mt-1 text-2xl font-bold text-emerald-700">₹{{ number_format($summary['net_collected'], 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Platform Commission Earned</div>
            <div class="mt-1 text-2xl font-bold text-[#FF7900]">₹{{ number_format($summary['total_commission'], 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Mistri Net Earnings</div>
            <div class="mt-1 text-2xl font-bold text-slate-800">₹{{ number_format($summary['total_mistri_net_earnings'], 2) }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Total Refunded</div>
            <div class="mt-1 text-xl font-bold text-rose-600">₹{{ number_format($summary['total_refunded'], 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Payouts Processed</div>
            <div class="mt-1 text-xl font-bold text-slate-800">₹{{ number_format($summary['payouts_processed'], 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500">Pending Payout Liability</div>
            <div class="mt-1 text-xl font-bold text-amber-700">₹{{ number_format($summary['payouts_pending'], 2) }}</div>
        </div>
    </div>
</div>
