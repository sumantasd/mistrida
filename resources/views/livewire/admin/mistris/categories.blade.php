<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a> /
                <span class="text-[#092D55] font-semibold">Categories</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Mistri Service Categories</h1>
            <p class="mt-1 text-sm text-slate-600">Manage central service categories and assign them to Mistri profiles.</p>
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Create/Edit Category --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">{{ $editingCategoryId ? 'Edit Category' : 'Add Service Category' }}</h2>
            <form wire:submit="saveCategory" class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Category Name</label>
                    <input type="text" wire:model="name" placeholder="e.g. Electrical Service" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Sort Order</label>
                        <input type="number" min="0" wire:model="sort_order" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="flex items-end pb-2">
                        <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-[#FF7900]">
                            <span>Active</span>
                        </label>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Description</label>
                    <textarea wire:model="description" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>
                <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">
                    {{ $editingCategoryId ? 'Update Category' : 'Create Category' }}
                </button>
            </form>
        </div>

        {{-- Assign Categories to Mistri --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Assign Categories to Mistri</h2>
            <form wire:submit="assignToMistri" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Select Mistri</label>
                    <select wire:model.live="selectedMistriProfileId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Choose Mistri...</option>
                        @foreach ($mistriProfiles as $mp)
                            <option value="{{ $mp->id }}">{{ $mp->provider_code }} — {{ $mp->user?->name }}</option>
                        @endforeach
                    </select>
                    @error('selectedMistriProfileId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto rounded-xl bg-[#F4F7FB] p-3 border border-slate-200">
                    @forelse ($allCategories as $cat)
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" value="{{ $cat->id }}" wire:model="selectedCategoryIds" class="rounded border-slate-300 text-[#FF7900]">
                            <span>{{ $cat->name }}</span>
                        </label>
                    @empty
                        <p class="col-span-2 text-xs text-slate-500">Create at least one active category first.</p>
                    @endforelse
                </div>

                <button type="submit" class="rounded-xl bg-[#092D55] px-4 py-2 text-sm font-semibold text-white hover:bg-[#072240] cursor-pointer">
                    Save Category Assignments
                </button>
            </form>
        </div>
    </div>

    {{-- Categories Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 bg-[#F4F7FB] border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search categories..." class="sm:col-span-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
            <select wire:model.live="statusFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        @if ($categories->count() === 0)
            <div class="p-8 text-center text-sm text-slate-500">No service categories created yet.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Category</th>
                            <th class="px-5 py-3 font-semibold">Skills</th>
                            <th class="px-5 py-3 font-semibold">Assigned Mistris</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($categories as $cat)
                            <tr>
                                <td class="px-5 py-3 font-semibold text-[#092D55]">{{ $cat->name }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $cat->skills_count }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $cat->mistri_profiles_count }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $cat->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $cat->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <button type="button" wire:click="editCategory({{ $cat->id }})" class="rounded-lg border border-[#092D55]/30 px-2.5 py-1 text-xs font-medium text-[#092D55] cursor-pointer">Edit</button>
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
</div>
