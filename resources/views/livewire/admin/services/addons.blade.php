<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.services.index') }}" class="hover:text-[#092D55]">Services</a> /
            <span class="text-[#092D55] font-semibold">Add-ons</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Service Add-ons</h1>
        <p class="mt-1 text-sm text-slate-600">Create reusable service add-ons and assign them to relevant services.</p>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif
    @error('addon')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $message }}</div>
    @enderror

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">{{ $editingId ? 'Edit Add-on' : 'Create Add-on' }}</h2>
            <form wire:submit="saveAddon" class="space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Add-on Name</label>
                        <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Price (&#8377;)</label>
                        <input type="number" step="0.01" min="0" wire:model="price" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <textarea wire:model="description" rows="2" placeholder="Description..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                <div class="flex items-center justify-between">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-[#FF7900]">
                        <span>Active</span>
                    </label>
                    <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Save Add-on</button>
                </div>
            </form>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Assign Add-ons to Service</h2>
            <form wire:submit="assignToService" class="space-y-3">
                <select wire:model.live="assignServiceId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Select Service...</option>
                    @foreach ($services as $srv)
                        <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-2 max-h-36 overflow-y-auto rounded-xl bg-[#F4F7FB] p-3 border border-slate-200">
                    @foreach ($allAddons as $ad)
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" value="{{ $ad->id }}" wire:model="selectedAddonIds" class="rounded border-slate-300 text-[#FF7900]">
                            <span>{{ $ad->name }} (&#8377;{{ number_format((float) $ad->price, 0) }})</span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="rounded-xl bg-[#092D55] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Save Assignments</button>
            </form>
        </div>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 bg-[#F4F7FB] border-b border-slate-200">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search add-ons..." class="w-full sm:w-80 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
        </div>
        @if ($addons->count() === 0)
            <div class="p-8 text-center text-sm text-slate-500">No add-ons created yet.</div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Add-on</th>
                        <th class="px-5 py-3 font-semibold">Price</th>
                        <th class="px-5 py-3 font-semibold">Services</th>
                        <th class="px-5 py-3 font-semibold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($addons as $ad)
                        <tr>
                            <td class="px-5 py-3 font-semibold text-[#092D55]">{{ $ad->name }}</td>
                            <td class="px-5 py-3">&#8377;{{ number_format((float) $ad->price, 2) }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $ad->services_count }}</td>
                            <td class="px-5 py-3 text-right space-x-2">
                                <button type="button" wire:click="editAddon({{ $ad->id }})" class="rounded-lg border border-[#092D55]/30 px-2.5 py-1 text-xs font-medium text-[#092D55] cursor-pointer">Edit</button>
                                <button type="button" wire:click="deleteAddon({{ $ad->id }})" class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white cursor-pointer">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
