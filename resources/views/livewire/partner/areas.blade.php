<div class="space-y-6 pb-20 lg:pb-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Service Areas &amp; Coverage</h1>
        <p class="text-xs sm:text-sm text-slate-600">Configure your primary city, service radius, PIN codes, and localities where customers can book you.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    @if ($isApprovedPartner ?? false)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
            <strong>Admin-Controlled Service Areas:</strong> You can select only Admin-configured service areas. Adding or removing areas requires Admin approval.
        </div>

        @if (($areaRequests ?? collect())->isNotEmpty())
            <div class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-2">
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Service Area Change Requests</p>
                <div class="divide-y divide-slate-100 text-xs">
                    @foreach ($areaRequests as $req)
                        <div class="py-2 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-[#0A2540]">{{ $req->typeLabel() }}</span>
                                <span class="text-slate-500 ml-1">Area #{{ $req->target_id }}</span>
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
        <div class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">City, State &amp; Service Radius</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Primary City</label>
                    <input type="text" wire:model="city" placeholder="e.g., Kolkata" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">State</label>
                    <input type="text" wire:model="state" placeholder="e.g., West Bengal" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Service Radius (km)</label>
                    <input type="number" min="1" max="100" wire:model="serviceRadiusKm" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                    @error('serviceRadiusKm') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 space-y-2.5">
                <label class="block text-xs font-bold text-[#0A2540]">Service PIN Codes</label>
                <div class="flex items-center gap-2">
                    <input type="text" wire:model="newPincode" maxlength="6" placeholder="Enter 6-digit PIN code" class="w-48 rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2 text-sm">
                    <button type="button" wire:click="addPincode" class="rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2 text-xs font-bold text-white cursor-pointer">
                        Add PIN
                    </button>
                </div>
                @error('newPincode') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                @if ($servicePincodes !== [])
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach ($servicePincodes as $pin)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF1E6] px-3 py-1 text-xs font-bold text-[#0A2540]">
                                <span>{{ $pin }}</span>
                                <button type="button" wire:click="removePincode('{{ $pin }}')" class="text-[#FF6B00] hover:text-rose-600 font-extrabold cursor-pointer">&times;</button>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Supported Service Localities *</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                @foreach ($areas as $area)
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-[#FF6B00] cursor-pointer text-xs">
                        <input type="checkbox" value="{{ $area->id }}" wire:model.live="selectedAreaIds" class="rounded text-[#FF6B00]" />
                        <span class="min-w-0">
                            <span class="block font-bold text-[#0A2540]">{{ $area->name }}</span>
                            <span class="block text-[11px] text-slate-500">{{ $area->city?->name }} @if($area->pincode) &bull; {{ $area->pincode }} @endif</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('selectedAreaIds') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

            @if ($selectedAreaIds !== [])
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Primary Area</label>
                    <select wire:model="primaryAreaId" class="w-full sm:w-72 rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-2.5 text-xs font-semibold text-[#0A2540]">
                        @foreach ($areas->whereIn('id', array_map('intval', $selectedAreaIds)) as $area)
                            <option value="{{ $area->id }}">{{ $area->name }} ({{ $area->city?->name }})</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        <div class="sticky bottom-3 lg:static z-20">
            <button type="submit" class="w-full sm:w-auto rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-xs sm:text-sm font-extrabold text-white cursor-pointer shadow-sm">
                Save Service Areas
            </button>
        </div>
    </form>
</div>
