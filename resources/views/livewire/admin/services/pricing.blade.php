<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.services.index') }}" class="hover:text-[#092D55]">Services</a> /
            <span class="text-[#092D55] font-semibold">Pricing</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Service Pricing (INR &#8377;)</h1>
        <p class="mt-1 text-sm text-slate-600">Configure fixed, hourly, inspection-based, or min/max pricing with full history.</p>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search services..." class="w-full sm:w-80 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($services->count() === 0)
            <div class="p-10 text-center text-sm text-slate-500">No services found.</div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Service</th>
                        <th class="px-5 py-3 font-semibold">Type</th>
                        <th class="px-5 py-3 font-semibold">Base Price</th>
                        <th class="px-5 py-3 font-semibold">Min / Max</th>
                        <th class="px-5 py-3 font-semibold">Inspection</th>
                        <th class="px-5 py-3 font-semibold text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($services as $srv)
                        <tr>
                            <td class="px-5 py-3 font-semibold text-[#092D55]">{{ $srv->name }}</td>
                            <td class="px-5 py-3 text-xs text-slate-600">{{ ucfirst(str_replace('_', ' ', $srv->pricing_type)) }}</td>
                            <td class="px-5 py-3 font-semibold">&#8377;{{ number_format((float) $srv->base_price, 2) }}</td>
                            <td class="px-5 py-3 text-xs text-slate-600">
                                {{ $srv->min_price !== null ? '₹'.number_format((float) $srv->min_price, 2) : '—' }} /
                                {{ $srv->max_price !== null ? '₹'.number_format((float) $srv->max_price, 2) : '—' }}
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-600">&#8377;{{ number_format((float) $srv->inspection_fee, 2) }}</td>
                            <td class="px-5 py-3 text-right">
                                <button type="button" wire:click="openEdit({{ $srv->id }})" class="rounded-lg bg-[#092D55] px-3 py-1 text-xs font-semibold text-white cursor-pointer">
                                    Update Pricing
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($services->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">{{ $services->links() }}</div>
            @endif
        @endif
    </div>

    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Update Pricing: {{ $editingServiceName }}</h3>
                    <button type="button" wire:click="$set('showModal', false)" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="savePricing" class="p-6 space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Pricing Type</label>
                            <select wire:model="pricing_type" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                                @foreach ($pricingTypes as $pt)
                                    <option value="{{ $pt }}">{{ ucfirst(str_replace('_', ' ', $pt)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Base Price (&#8377;)</label>
                            <input type="number" step="0.01" min="0" wire:model="base_price" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @error('base_price') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Min (&#8377;)</label>
                            <input type="number" step="0.01" min="0" wire:model="min_price" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Max (&#8377;)</label>
                            <input type="number" step="0.01" min="0" wire:model="max_price" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @error('max_price') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Inspection (&#8377;)</label>
                            <input type="number" step="0.01" min="0" wire:model="inspection_fee" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Change Notes</label>
                        <input type="text" wire:model="notes" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="pt-2 flex justify-end gap-3 border-t border-slate-100">
                        <button type="button" wire:click="$set('showModal', false)" class="rounded-xl border border-slate-300 px-4 py-2 text-sm cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Save Pricing</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
