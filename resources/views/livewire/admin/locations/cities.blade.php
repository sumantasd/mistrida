<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center justify-between">
        <div class="flex flex-wrap gap-3 items-center">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search city, district, state..."
                   class="w-64 rounded-lg border-slate-300 text-xs" />
            <select wire:model.live="stateFilter" class="rounded-lg border-slate-300 text-xs">
                <option value="">All States</option>
                @foreach ($states as $st)
                    <option value="{{ $st }}">{{ $st }}</option>
                @endforeach
            </select>
            <select wire:model.live="districtFilter" class="rounded-lg border-slate-300 text-xs">
                <option value="">All Districts</option>
                @foreach ($districts as $dist)
                    <option value="{{ $dist }}">{{ $dist }}</option>
                @endforeach
            </select>
            <select wire:model.live="statusFilter" class="rounded-lg border-slate-300 text-xs">
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        <button type="button" wire:click="openCreate" class="rounded-xl bg-[#FF7900] hover:bg-[#e56c00] text-white px-4 py-2 text-xs font-semibold cursor-pointer">
            + Add City
        </button>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">City</th>
                        <th class="px-4 py-3 text-left">District</th>
                        <th class="px-4 py-3 text-left">State</th>
                        <th class="px-4 py-3 text-center">Service Areas</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($cities as $city)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $city->name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $city->district ?: '—' }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $city->state }}</td>
                            <td class="px-4 py-3 text-center font-semibold">{{ $city->service_areas_count }}</td>
                            <td class="px-4 py-3">
                                <button type="button" wire:click="toggleStatus({{ $city->id }})" class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold cursor-pointer {{ $city->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $city->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button type="button" wire:click="openEdit({{ $city->id }})" class="text-[#092D55] hover:underline font-semibold cursor-pointer">Edit</button>
                                <button type="button" wire:click="confirmDelete({{ $city->id }})" class="text-rose-600 hover:underline font-semibold cursor-pointer">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">No cities found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $cities->links() }}</div>
    </div>

    {{-- Create / Edit Modal --}}
    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
                <h3 class="text-base font-bold text-[#092D55]">{{ $editingId ? 'Edit City' : 'Add City' }}</h3>
                <form wire:submit="save" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">City Name</label>
                        <input type="text" wire:model="name" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('name') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">District (Optional)</label>
                        <input type="text" wire:model="district" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">State</label>
                        <input type="text" wire:model="state" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('state') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="isActive" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Active</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] px-4 py-2 text-xs font-semibold text-white cursor-pointer">Save City</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    @if ($confirmDeleteId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-sm w-full p-6 space-y-4 shadow-xl">
                <h3 class="text-base font-bold text-[#092D55]">Delete City?</h3>
                <p class="text-xs text-slate-600">Cities with associated service areas cannot be deleted.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('confirmDeleteId', null)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="deleteConfirmed" class="rounded-lg bg-rose-600 hover:bg-rose-700 px-4 py-2 text-xs font-semibold text-white cursor-pointer">Delete</button>
                </div>
            </div>
        </div>
    @endif
</div>
