<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center justify-between">
        <div class="flex flex-wrap gap-3 items-center">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search area, pincode, city..."
                   class="w-64 rounded-lg border-slate-300 text-xs" />
            <select wire:model.live="cityFilter" class="rounded-lg border-slate-300 text-xs">
                <option value="">All Cities</option>
                @foreach ($cities as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}, {{ $c->state }}</option>
                @endforeach
            </select>
            <select wire:model.live="statusFilter" class="rounded-lg border-slate-300 text-xs">
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        <button type="button" wire:click="openCreate" class="rounded-xl bg-[#FF7900] hover:bg-[#e56c00] text-white px-4 py-2 text-xs font-semibold cursor-pointer">
            + Add Service Area
        </button>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Service Area</th>
                        <th class="px-4 py-3 text-left">City / State</th>
                        <th class="px-4 py-3 text-left">Pincode</th>
                        <th class="px-4 py-3 text-left">GPS Center</th>
                        <th class="px-4 py-3 text-right">Radius (km)</th>
                        <th class="px-4 py-3 text-center">Assigned Mistris</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($areas as $area)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $area->name }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $area->city?->name }}, {{ $area->city?->state }}</td>
                            <td class="px-4 py-3 font-mono text-slate-600">{{ $area->pincode ?: '—' }}</td>
                            <td class="px-4 py-3 text-xs">
                                @if ($area->latitude !== null && $area->longitude !== null)
                                    <span class="font-mono text-slate-700">{{ number_format((float) $area->latitude, 4) }}, {{ number_format((float) $area->longitude, 4) }}</span>
                                @elseif ($area->is_active)
                                    <span class="inline-flex rounded-full bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-semibold text-amber-800">GPS Missing</span>
                                @else
                                    <span class="text-slate-400">Not set</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">{{ $area->radius_km }}</td>
                            <td class="px-4 py-3 text-center">
                                <button type="button" wire:click="viewMistris({{ $area->id }})" class="rounded-full bg-[#EEF5FF] text-[#2563EB] px-2.5 py-0.5 font-semibold hover:underline cursor-pointer">
                                    {{ $area->mistri_profiles_count }} Mistris
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <button type="button" wire:click="toggleStatus({{ $area->id }})" class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold cursor-pointer {{ $area->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $area->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button type="button" wire:click="openEdit({{ $area->id }})" class="text-[#092D55] hover:underline font-semibold cursor-pointer">Edit</button>
                                <button type="button" wire:click="confirmDelete({{ $area->id }})" class="text-rose-600 hover:underline font-semibold cursor-pointer">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-500">No service areas found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $areas->links() }}</div>
    </div>

    {{-- Create / Edit Modal --}}
    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
                <h3 class="text-base font-bold text-[#092D55]">{{ $editingId ? 'Edit Service Area' : 'Add Service Area' }}</h3>
                <form wire:submit="save" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">City</label>
                        <select wire:model="cityId" class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Select City</option>
                            @foreach ($cities as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}, {{ $c->state }}</option>
                            @endforeach
                        </select>
                        @error('cityId') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Area Name</label>
                        <input type="text" wire:model="name" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('name') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Pincode</label>
                            <input type="text" wire:model="pincode" class="w-full rounded-lg border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Radius (km)</label>
                            <input type="number" step="0.5" wire:model="radiusKm" class="w-full rounded-lg border-slate-300 text-sm" />
                            @error('radiusKm') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Latitude (Optional)</label>
                            <input type="text" wire:model="latitude" placeholder="e.g. 23.1786" class="w-full rounded-lg border-slate-300 text-sm" />
                            @error('latitude') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Longitude (Optional)</label>
                            <input type="text" wire:model="longitude" placeholder="e.g. 88.5612" class="w-full rounded-lg border-slate-300 text-sm" />
                            @error('longitude') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="isActive" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Active</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] px-4 py-2 text-xs font-semibold text-white cursor-pointer">Save Area</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Assigned Mistris Read-only Modal --}}
    @if ($viewingMistrisAreaId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-[#092D55]">Assigned Mistris — {{ $viewingMistrisAreaName }}</h3>
                    <button type="button" wire:click="closeMistrisModal" class="rounded-lg px-2.5 py-1 text-xs font-semibold bg-slate-100 text-slate-700 cursor-pointer">Close</button>
                </div>
                @if (count($assignedMistris) === 0)
                    <p class="text-xs text-slate-500 text-center py-4">No Mistris assigned to this service area yet.</p>
                @else
                    <ul class="divide-y divide-slate-100 text-xs max-h-72 overflow-y-auto">
                        @foreach ($assignedMistris as $m)
                            <li class="py-2 flex items-center justify-between">
                                <div>
                                    <a href="{{ route('admin.mistris.show', $m['user_id']) }}" class="font-semibold text-[#092D55] hover:text-[#FF7900] hover:underline">{{ $m['name'] }}</a>
                                    <span class="text-slate-500 ml-1">({{ $m['provider_code'] }})</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="text-slate-500">{{ $m['radius_km'] }} km</span>
                                    @if ($m['is_primary'])
                                        <span class="rounded-full bg-[#FFF4E8] text-[#FF7900] px-2 py-0.5 text-[10px] font-semibold">Primary</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    @if ($confirmDeleteId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-sm w-full p-6 space-y-4 shadow-xl">
                <h3 class="text-base font-bold text-[#092D55]">Delete Service Area?</h3>
                <p class="text-xs text-slate-600">Service areas with assigned Mistris or booking history cannot be deleted.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('confirmDeleteId', null)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="deleteConfirmed" class="rounded-lg bg-rose-600 hover:bg-rose-700 px-4 py-2 text-xs font-semibold text-white cursor-pointer">Delete</button>
                </div>
            </div>
        </div>
    @endif
</div>
