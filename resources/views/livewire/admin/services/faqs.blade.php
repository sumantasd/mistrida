<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.services.index') }}" class="hover:text-[#092D55]">Services</a> /
            <span class="text-[#092D55] font-semibold">FAQs</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Service FAQs</h1>
        <p class="mt-1 text-sm text-slate-600">Create and order FAQs assigned to service categories or individual services.</p>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
        <h2 class="text-base font-bold text-[#092D55] mb-3">{{ $editingId ? 'Edit FAQ' : 'Add FAQ' }}</h2>
        <form wire:submit="saveFaq" class="space-y-3">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <select wire:model="service_category_id" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Category (Optional)</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
                <select wire:model="service_id" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Service (Optional)</option>
                    @foreach ($services as $srv)
                        <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                    @endforeach
                </select>
                <input type="number" min="0" wire:model="sort_order" placeholder="Sort order" class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            @error('service_category_id') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            <input type="text" wire:model="question" placeholder="Question..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            @error('question') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            <textarea wire:model="answer" rows="2" placeholder="Answer..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
            @error('answer') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            <div class="flex items-center justify-between">
                <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-[#FF7900]">
                    <span>Active</span>
                </label>
                <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Save FAQ</button>
            </div>
        </form>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 bg-[#F4F7FB] border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search questions..." class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
            <select wire:model.live="categoryFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">All Categories</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="serviceFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">All Services</option>
                @foreach ($services as $srv)
                    <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                @endforeach
            </select>
        </div>

        @if ($faqs->count() === 0)
            <div class="p-8 text-center text-sm text-slate-500">No FAQs created yet.</div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach ($faqs as $faq)
                    <div class="p-4 flex items-start justify-between gap-4">
                        <div>
                            <p class="font-semibold text-[#092D55] text-sm">{{ $faq->question }}</p>
                            <p class="text-xs text-slate-600 mt-1">{{ $faq->answer }}</p>
                            <p class="text-[11px] text-slate-400 mt-1">
                                {{ $faq->category?->name ?? '' }} {{ $faq->service?->name ? '• '.$faq->service->name : '' }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button" wire:click="editFaq({{ $faq->id }})" class="rounded-lg border border-[#092D55]/30 px-2.5 py-1 text-xs font-medium text-[#092D55] cursor-pointer">Edit</button>
                            <button type="button" wire:click="deleteFaq({{ $faq->id }})" class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white cursor-pointer">Delete</button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
