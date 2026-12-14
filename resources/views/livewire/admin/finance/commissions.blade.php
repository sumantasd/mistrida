<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    @can('commission.manage')
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-[#092D55] mb-3">Configure Commission Rule</h3>
            <form wire:submit="saveRule" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Category (Optional)</label>
                    <select wire:model="categoryId" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Global / All Categories</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Service (Optional)</label>
                    <select wire:model="serviceId" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">All Services</option>
                        @foreach ($services as $srv)
                            <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Type</label>
                    <select wire:model="commissionType" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed Amount (₹)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Value</label>
                    <input type="number" step="0.01" wire:model="commissionValue" placeholder="e.g. 15" class="w-full rounded-lg border-slate-300 text-sm" />
                </div>
                <div>
                    <button type="submit" class="w-full rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-4 py-2 text-sm">
                        Save Rule
                    </button>
                </div>
            </form>
        </div>
    @endcan

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Scope</th>
                        <th class="px-4 py-3 text-left">Type</th>
                        <th class="px-4 py-3 text-right">Value</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Effective From</th>
                        <th class="px-4 py-3 text-left">Configured By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rules as $rule)
                        <tr>
                            <td class="px-4 py-3 font-medium text-[#092D55]">
                                {{ $rule->service?->name ?? $rule->category?->name ?? 'Global Default' }}
                            </td>
                            <td class="px-4 py-3 capitalize">{{ $rule->commission_type }}</td>
                            <td class="px-4 py-3 text-right font-semibold">
                                {{ $rule->commission_type === 'percentage' ? $rule->commission_value.'%' : '₹'.number_format((float) $rule->commission_value, 2) }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $rule->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $rule->is_active ? 'Active' : 'Historical' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $rule->effective_from?->format('d M Y, h:i A') }}</td>
                            <td class="px-4 py-3 text-xs">{{ $rule->creator?->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">No commission rules configured yet. Configure a rule before confirming Cash on Service.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $rules->links() }}</div>
    </div>
</div>
