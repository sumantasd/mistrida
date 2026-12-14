<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a> /
            <span class="text-[#092D55] font-semibold">Service Areas</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Mistri Service Areas</h1>
        <p class="mt-1 text-sm text-slate-600">Manage city/area coverage and assign primary &amp; secondary service areas to Mistris.</p>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Create Area --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Add City &amp; Service Area</h2>
            <form wire:submit="createArea" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <input type="text" wire:model="city_name" placeholder="City (e.g. Kolkata)" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <input type="text" wire:model="district" placeholder="District (Optional)" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <input type="text" wire:model="state" placeholder="State (e.g. West Bengal)" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <input type="text" wire:model="area_name" placeholder="Area (e.g. Salt Lake)" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <input type="text" wire:model="pincode" placeholder="Pincode" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <input type="number" step="0.5" min="1" wire:model="radius_km" placeholder="Radius km" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Add Service Area</button>
            </form>
        </div>

        {{-- Assign Area to Mistri --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Assign Area to Mistri</h2>
            <form wire:submit="assignArea" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <select wire:model="assignMistriProfileId" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select Mistri...</option>
                        @foreach ($mistriProfiles as $mp)
                            <option value="{{ $mp->id }}">{{ $mp->provider_code }} — {{ $mp->user?->name }}</option>
                        @endforeach
                    </select>
                    <select wire:model="assignServiceAreaId" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select Area...</option>
                        @foreach ($allAreas as $ar)
                            <option value="{{ $ar->id }}">{{ $ar->name }} ({{ $ar->city?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <input type="number" step="0.5" min="1" wire:model="assignRadiusKm" class="w-32 rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input type="checkbox" wire:model="isPrimary" class="rounded border-slate-300 text-[#FF7900]">
                        <span>Set as Primary Area</span>
                    </label>
                    <button type="submit" class="rounded-xl bg-[#092D55] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Assign Area</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Service Areas Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 bg-[#F4F7FB] border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search area or pincode..." class="sm:col-span-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
            <select wire:model.live="cityFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">All Cities</option>
                @foreach ($cities as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}, {{ $c->state }}</option>
                @endforeach
            </select>
        </div>
        @if ($areas->count() === 0)
            <div class="p-8 text-center text-sm text-slate-500">No service areas configured yet.</div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Area</th>
                        <th class="px-5 py-3 font-semibold">City / State</th>
                        <th class="px-5 py-3 font-semibold">Pincode</th>
                        <th class="px-5 py-3 font-semibold">Default Radius</th>
                        <th class="px-5 py-3 font-semibold">Assigned Mistris</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($areas as $area)
                        <tr>
                            <td class="px-5 py-3 font-semibold text-[#092D55]">{{ $area->name }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $area->city?->name }}, {{ $area->city?->state }}</td>
                            <td class="px-5 py-3 font-mono text-xs text-slate-600">{{ $area->pincode ?? '—' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $area->radius_km }} km</td>
                            <td class="px-5 py-3 text-slate-600">{{ $area->mistri_profiles_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
