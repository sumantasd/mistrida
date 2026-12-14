<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <span class="text-[#092D55] font-semibold">Service Categories</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">All Service Categories</h1>
            <p class="mt-1 text-sm text-slate-600">Manage central service categories shared across Services and Mistri Profiles.</p>
        </div>
        <button type="button" wire:click="openCreate" class="rounded-xl bg-[#FF7900] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer shrink-0">
            + Add Category
        </button>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif
    @error('category')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $message }}</div>
    @enderror

    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search categories..." class="sm:col-span-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
        <select wire:model.live="statusFilter" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
            <option value="">All Statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
        </select>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($categories->count() === 0)
            <div class="p-10 text-center text-sm text-slate-500">No categories created yet.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Category</th>
                            <th class="px-5 py-3 font-semibold">Slug</th>
                            <th class="px-5 py-3 font-semibold">Subcategories / Services</th>
                            <th class="px-5 py-3 font-semibold">Eligible Mistris</th>
                            <th class="px-5 py-3 font-semibold">Homepage Visibility</th>
                            <th class="px-5 py-3 font-semibold">Order</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($categories as $cat)
                            @php
                                $eligibleCount = $eligibleMistriCounts[$cat->id] ?? 0;
                                $reasons = $unavailabilityReasons[$cat->id] ?? [];
                            @endphp
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($cat->imageUrl())
                                            <img src="{{ $cat->imageUrl() }}" alt="{{ $cat->name }}" class="w-10 h-10 rounded-xl object-cover border border-slate-200 shrink-0">
                                        @else
                                            <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 flex items-center justify-center text-[10px] font-bold text-slate-400 shrink-0">IMG</div>
                                        @endif
                                        <div>
                                            <p class="font-semibold text-[#092D55]">{{ $cat->name }}</p>
                                            @if ($cat->description)
                                                <p class="text-xs text-slate-500 line-clamp-1 max-w-xs">{{ $cat->description }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3 font-mono text-xs text-slate-500">{{ $cat->slug }}</td>
                                <td class="px-5 py-3 text-xs text-slate-600">{{ $cat->children_count }} sub / {{ $cat->active_services_count ?? $cat->services_count }} active srv</td>
                                <td class="px-5 py-3 text-xs font-semibold {{ $eligibleCount > 0 ? 'text-emerald-700' : 'text-slate-500' }}">
                                    {{ $eligibleCount }} verified active
                                </td>
                                <td class="px-5 py-3 text-xs">
                                    @if (empty($reasons))
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 font-semibold text-emerald-700">Visible on Homepage</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 font-semibold text-amber-800">Hidden</span>
                                        <p class="mt-1 text-[11px] text-slate-500 leading-snug">{{ implode(' • ', $reasons) }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ $cat->sort_order }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $cat->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $cat->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right space-x-2 whitespace-nowrap">
                                    <button type="button" wire:click="openEdit({{ $cat->id }})" class="rounded-lg border border-[#092D55]/30 px-2.5 py-1 text-xs font-medium text-[#092D55] cursor-pointer">Edit</button>
                                    <button type="button" wire:click="confirmDelete({{ $cat->id }})" class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white cursor-pointer">Delete</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($categories->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">{{ $categories->links() }}</div>
            @endif
        @endif
    </div>

    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">{{ $editingId ? 'Edit Category' : 'Add Category' }}</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="save" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Name</label>
                        <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Slug (Optional)</label>
                            <input type="text" wire:model="slug" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @error('slug') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Sort Order</label>
                            <input type="number" min="0" wire:model="sort_order" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Description</label>
                        <textarea wire:model="description" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Category Image (JPG/JPEG/PNG/WEBP, max 5 MB)</label>
                        @if ($image && method_exists($image, 'temporaryUrl'))
                            <img src="{{ $image->temporaryUrl() }}" alt="Preview" class="mb-2 h-20 w-28 rounded-xl object-cover border border-slate-200">
                        @elseif ($existingImageUrl)
                            <div class="mb-2 flex items-center gap-3">
                                <img src="{{ $existingImageUrl }}" alt="Current image" class="h-20 w-28 rounded-xl object-cover border border-slate-200">
                                <button type="button" wire:click="removeExistingImage" class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer">Remove Image</button>
                            </div>
                        @endif
                        <input type="file" wire:model="image" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600">
                        @error('image') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-[#FF7900]">
                        <span>Active</span>
                    </label>
                    <div class="pt-2 flex justify-end gap-3 border-t border-slate-100">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Save</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Delete Category</h3>
                <p class="text-sm text-slate-600">Delete <span class="font-semibold">{{ $deleteTargetName }}</span>? Categories with linked services, subcategories, skills, or Mistris cannot be deleted.</p>
                <div class="flex justify-end gap-3">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeDelete" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white cursor-pointer">Delete</button>
                </div>
            </div>
        </div>
    @endif
</div>
