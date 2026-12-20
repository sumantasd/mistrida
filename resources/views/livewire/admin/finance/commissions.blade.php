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
            <form wire:submit="saveRule" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Partner (Optional)</label>
                    <select wire:model="partnerId" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">All Partners</option>
                        @foreach ($partners as $pt)
                            <option value="{{ $pt->id }}">{{ $pt->name }} ({{ $pt->phone }})</option>
                        @endforeach
                    </select>
                </div>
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

    {{-- Rule Priority & Applicable Rule Lookup --}}
    <div class="bg-[#F4F7FB] rounded-xl border border-slate-200 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
        <div>
            <p class="font-bold text-[#092D55]">Resolution Priority: 1. Partner+Service &rarr; 2. Partner+Category &rarr; 3. Partner Global &rarr; 4. Service &rarr; 5. Category &rarr; 6. Global</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="lookupPartnerId" class="rounded-lg border-slate-300 bg-white text-xs">
                <option value="">Lookup Partner (Optional)</option>
                @foreach ($partners as $pt)
                    <option value="{{ $pt->id }}">{{ $pt->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="lookupServiceId" class="rounded-lg border-slate-300 bg-white text-xs">
                <option value="">Lookup Service...</option>
                @foreach ($services as $srv)
                    <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                @endforeach
            </select>
            @if ($lookupServiceId !== '')
                <span class="rounded-lg px-2.5 py-1 font-bold {{ $resolvedLookupRule ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700' }}">
                    @if ($resolvedLookupRule)
                        Applies: {{ $resolvedLookupRule->commission_type === 'percentage' ? $resolvedLookupRule->commission_value.'%' : '₹'.$resolvedLookupRule->commission_value }} (Rule #{{ $resolvedLookupRule->id }})
                    @else
                        No Active Rule (Missing)
                    @endif
                </span>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search Partner, Service, or Category..." class="w-full sm:w-72 rounded-lg border-slate-300 text-sm" />
            <select wire:model.live="scopeFilter" class="rounded-lg border-slate-300 text-sm">
                <option value="">All Scopes</option>
                <option value="partner_service">P1: Partner + Service</option>
                <option value="partner_category">P2: Partner + Category</option>
                <option value="partner_global">P3: Partner Global</option>
                <option value="service">P4: Service</option>
                <option value="category">P5: Category</option>
                <option value="global">P6: Global Default</option>
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Priority &amp; Scope</th>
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
                                @php
                                    $priorityBadge = match (true) {
                                        $rule->partner_id && $rule->service_id => 'P1 Partner+Service',
                                        $rule->partner_id && $rule->category_id => 'P2 Partner+Category',
                                        (bool) $rule->partner_id => 'P3 Partner Global',
                                        (bool) $rule->service_id => 'P4 Service',
                                        (bool) $rule->category_id => 'P5 Category',
                                        default => 'P6 Global',
                                    };
                                @endphp
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700 mr-1">{{ $priorityBadge }}</span>
                                @if ($rule->partner)
                                    <span class="rounded bg-[#FFF1E6] px-1.5 py-0.5 text-[11px] font-bold text-[#FF6B00] mr-1">{{ $rule->partner->name }}</span>
                                @endif
                                {{ $rule->service?->name ?? $rule->category?->name ?? ($rule->partner ? 'Partner Override' : 'Global Default') }}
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
