<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Personal &amp; Professional Profile</h1>
        <p class="text-xs sm:text-sm text-slate-600">Manage your public professional details. Verification status is controlled by Admin.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-4">
            <div class="flex items-center gap-4">
                <img src="{{ $profile->avatarUrl() }}" alt="Partner Avatar" class="w-16 h-16 rounded-full bg-slate-100 object-cover border border-slate-200" />
                <div>
                    <p class="text-sm font-extrabold text-[#0A2540]">{{ $user->name }}</p>
                    <p class="text-xs text-slate-500">{{ $user->phone }}</p>
                    <span class="mt-1 inline-block px-2.5 py-0.5 rounded-full bg-slate-100 text-[11px] font-bold text-[#0A2540]">
                        {{ ucfirst($profile->verification_status?->value ?? 'pending') }}
                    </span>
                </div>
            </div>
            <p class="text-[11px] text-slate-500 leading-relaxed">
                For partner privacy, Mistri Da displays a standardized illustrated avatar on the customer marketplace rather than personal photographs.
            </p>
        </div>

        <form wire:submit="save" class="lg:col-span-2 rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Full Name *</label>
                    <input type="text" wire:model="name" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Email</label>
                    <input type="email" wire:model="email" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                    @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Gender *</label>
                    <select wire:model="gender" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm">
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Experience (Years) *</label>
                    <input type="number" min="0" max="60" wire:model="experienceYears" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                    @error('experienceYears') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Service Locality Summary</label>
                <input type="text" wire:model="serviceAreaSummary" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
            </div>

            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Professional Description / Bio</label>
                <textarea rows="4" wire:model="bio" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm"></textarea>
                @error('bio') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-2.5 text-xs font-bold text-white shadow-xs cursor-pointer">
                Save Profile
            </button>
        </form>
    </div>
</div>
