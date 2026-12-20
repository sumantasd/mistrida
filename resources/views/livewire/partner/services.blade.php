<div class="space-y-6 pb-20 lg:pb-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Services &amp; Skills</h1>
            <p class="text-xs sm:text-sm text-slate-600">Select multiple categories, individual services, and skills you are qualified to perform.</p>
        </div>
        <a href="{{ route('partner.pricing') }}" class="text-xs font-bold text-[#FF6B00] hover:underline">Configure Service Pricing &rarr;</a>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    @if ($isApprovedPartner ?? false)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
            <strong>Admin Approval Required:</strong> New categories, services, or skills you submit will remain <strong>Pending Approval</strong> until reviewed by Admin. Your existing approved services remain active.
        </div>

        @if (($changeRequests ?? collect())->isNotEmpty())
            <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-2">
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Submitted Service &amp; Skill Requests</p>
                <div class="divide-y divide-slate-100 text-xs">
                    @foreach ($changeRequests as $req)
                        <div class="py-2 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-[#0A2540]">{{ $req->typeLabel() }}</span>
                                <span class="text-slate-700 font-semibold ml-1">{{ $req->targetDisplayName() }}</span>
                                @if ($req->status === 'rejected' && $req->rejection_reason)
                                    <p class="text-rose-700 mt-0.5">Rejection Reason: {{ $req->rejection_reason }}</p>
                                @endif
                            </div>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $req->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($req->status === 'rejected' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800') }}">
                                {{ $req->status === 'pending' ? 'Pending Approval' : ucfirst($req->status) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    <form wire:submit="save" class="space-y-5">
        {{-- Selected Services Summary --}}
        @if ($selectedServices->isNotEmpty())
            <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-2">
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Selected Services ({{ $selectedServices->count() }})</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($selectedServices as $sel)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF1E6] text-[#0A2540] px-3 py-1 text-xs font-bold">
                            <span>{{ $sel->name }}</span>
                            <button type="button" wire:click="removeSelectedService({{ $sel->id }})" class="text-[#FF6B00] hover:text-rose-600 font-extrabold cursor-pointer">&times;</button>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-5">
            <div>
                <h2 class="text-sm font-extrabold text-[#0A2540] mb-2.5">1. Main Service Categories *</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                    @foreach ($categories as $cat)
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-[#FF6B00] cursor-pointer text-xs font-semibold">
                            <input type="checkbox" value="{{ $cat->id }}" wire:model.live="selectedCategoryIds" class="rounded text-[#FF6B00]" />
                            <span>{{ $cat->name }}</span>
                        </label>
                    @endforeach
                </div>
                @error('selectedCategoryIds') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            @if ($selectedCategoryIds !== [])
                <div class="pt-4 border-t border-slate-100 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold text-[#0A2540]">2. Individual Services (Subcategory Hierarchy)</h2>
                        <input type="search"
                               wire:model.live.debounce.200ms="search"
                               placeholder="Search services..."
                               class="w-full sm:w-64 rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-2 text-xs focus:border-[#FF6B00] focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-96 overflow-y-auto pr-1">
                        @forelse ($services as $srv)
                            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-[#FF6B00] bg-[#F8FAFC]/60 cursor-pointer text-xs">
                                <input type="checkbox" value="{{ $srv->id }}" wire:model="selectedServiceIds" class="mt-0.5 rounded text-[#FF6B00]" />
                                <span class="min-w-0">
                                    <span class="block font-bold text-[#0A2540]">{{ $srv->name }}</span>
                                    <span class="block text-[10px] text-slate-500">{{ $srv->category?->name }} @if($srv->subcategory) &rarr; {{ $srv->subcategory->name }} @endif</span>
                                </span>
                            </label>
                        @empty
                            <p class="text-xs text-slate-500 sm:col-span-2">No active services matched your search.</p>
                        @endforelse
                    </div>
                </div>
            @endif

            @if ($skills->isNotEmpty())
                <div class="pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-extrabold text-[#0A2540] mb-2.5">3. Skills &amp; Expertise</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                        @foreach ($skills as $skill)
                            <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-100 bg-slate-50 text-xs cursor-pointer">
                                <input type="checkbox" value="{{ $skill->id }}" wire:model="selectedSkillIds" class="rounded text-[#FF6B00]" />
                                <span>{{ $skill->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="sticky bottom-3 lg:static z-20 pt-2">
                <button type="submit" class="w-full sm:w-auto rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-xs sm:text-sm font-extrabold text-white cursor-pointer shadow-sm">
                    Save Categories, Services &amp; Skills
                </button>
            </div>
        </div>
    </form>
</div>
