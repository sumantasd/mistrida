<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <span class="text-[#092D55] font-semibold">All Services</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Services Catalog</h1>
            <p class="mt-1 text-sm text-slate-600">Create, edit, and manage Mistri Da services, categories, durations, and visibility.</p>
        </div>
        <div class="flex items-center gap-3 shrink-0">
            <span class="rounded-xl bg-[#FFF4E8] border border-[#FF7900]/30 px-3 py-2 text-xs font-bold text-[#092D55]">
                Featured: <span class="text-[#FF7900]">{{ $featuredCount ?? 0 }} / 6</span>
            </span>
            <button type="button" wire:click="openCreate" class="rounded-xl bg-[#FF7900] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer shrink-0">
                + Add Service
            </button>
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search services..." class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
        <select wire:model.live="categoryFilter" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
            <option value="">All Categories</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="statusFilter" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
            <option value="">All Statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
        </select>
        <select wire:model.live="featuredFilter" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm">
            <option value="">All Services</option>
            <option value="featured">Featured Only</option>
        </select>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($services->count() === 0)
            <div class="p-10 text-center text-sm text-slate-500">No services created yet.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Service</th>
                            <th class="px-5 py-3 font-semibold">Category</th>
                            <th class="px-5 py-3 font-semibold">Base Price</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($services as $srv)
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <img src="{{ $srv->imageUrl() }}" alt="{{ $srv->name }}" class="w-11 h-9 rounded-lg object-cover border border-slate-200 shrink-0 bg-slate-100">
                                        <div>
                                            <p class="font-semibold text-[#092D55]">
                                                {{ $srv->name }}
                                                @if ($srv->is_featured)
                                                    <span class="ml-1 rounded bg-[#FFF4E8] px-1.5 py-0.5 text-[10px] font-semibold text-[#FF7900]">Featured</span>
                                                @endif
                                            </p>
                                            <p class="font-mono text-xs text-slate-500">{{ $srv->slug }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-600">
                                    {{ $srv->category?->name }}
                                    @if ($srv->subcategory)
                                        / {{ $srv->subcategory->name }}
                                    @endif
                                </td>
                                <td class="px-5 py-3 font-semibold text-slate-900">&#8377;{{ number_format((float) $srv->base_price, 2) }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $srv->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $srv->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('admin.services.show', $srv->id) }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700">View</a>
                                    <button type="button" wire:click="openEdit({{ $srv->id }})" class="rounded-lg border border-[#092D55]/30 px-2.5 py-1 text-xs font-medium text-[#092D55] cursor-pointer">Edit</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($services->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">{{ $services->links() }}</div>
            @endif
        @endif
    </div>

    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden max-h-[90vh] flex flex-col">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white shrink-0">
                    <h3 class="text-base font-semibold">{{ $editingId ? 'Edit Service' : 'Add Service' }}</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="save" class="p-6 space-y-5 overflow-y-auto bg-[#F8FAFC]">
                    {{-- 1. Service Information --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 sm:p-5 space-y-4">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">1. Service Information</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Category *</label>
                                <select wire:model.live="category_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                    <option value="">Select Category...</option>
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat->id }}">{{ $cat->name }}{{ $cat->is_active ? '' : ' (Inactive)' }}</option>
                                    @endforeach
                                </select>
                                @error('category_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Subcategory (Optional)</label>
                                <select wire:model="subcategory_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                    <option value="">None</option>
                                    @foreach ($subcategories as $sub)
                                        <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                                    @endforeach
                                </select>
                                @error('subcategory_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Service Name *</label>
                                <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Slug (Optional)</label>
                                <input type="text" wire:model="slug" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @error('slug') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Description</label>
                            <textarea wire:model="description" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none" placeholder="Clear service scope, inclusions, and notes..."></textarea>
                            @error('description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- 2. Pricing Information --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 sm:p-5 space-y-4">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">2. Pricing Information</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3.5">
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
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Inspection Fee (&#8377;)</label>
                                <input type="number" step="0.01" min="0" wire:model="inspection_fee" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                                @error('inspection_fee') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Duration (Mins)</label>
                                <input type="number" min="5" wire:model="estimated_duration_mins" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                                @error('estimated_duration_mins') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    {{-- 3. Media & Gallery --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 sm:p-5 space-y-4">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">3. Media &amp; Gallery</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Cover Image (JPG/PNG/WEBP, max 3 MB)</label>
                                @if ($image && method_exists($image, 'temporaryUrl'))
                                    <img src="{{ $image->temporaryUrl() }}" alt="Preview" class="mb-2 h-24 w-36 rounded-xl object-cover border border-slate-200">
                                @elseif ($existingImageUrl)
                                    <div class="mb-2 flex items-center gap-3">
                                        <img src="{{ $existingImageUrl }}" alt="Current image" class="h-24 w-36 rounded-xl object-cover border border-slate-200">
                                        <button type="button" wire:click="removeExistingImage" class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer">Remove Image</button>
                                    </div>
                                @endif
                                <input type="file" wire:model="image" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600">
                                @error('image') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Gallery Images</label>
                                <input type="file" multiple wire:model="gallery" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600">
                                @error('gallery.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    {{-- 4. Visibility & Promotion --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 sm:p-5 space-y-3">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">4. Visibility &amp; Promotion</h4>
                        <div class="flex flex-wrap items-center gap-6">
                            <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700 cursor-pointer">
                                <input type="checkbox" wire:model="is_featured" class="rounded border-slate-300 text-[#FF7900]">
                                <span>Featured Service <span class="text-xs text-slate-400">(max 6)</span></span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700 cursor-pointer">
                                <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-[#FF7900]">
                                <span>Active</span>
                            </label>
                        </div>
                        @error('is_featured') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="pt-2 flex justify-end gap-3">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-xl bg-[#FF7900] hover:bg-[#e56d00] px-5 py-2 text-sm font-bold text-white cursor-pointer">Save Service</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
