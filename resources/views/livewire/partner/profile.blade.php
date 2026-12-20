<div class="space-y-6 pb-20 lg:pb-6">
    {{-- Header + Profile Completion Indicator --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-6 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-extrabold uppercase tracking-wider text-[#F47716]">{{ $profile->provider_code }}</p>
                <h1 class="text-xl sm:text-2xl font-extrabold text-[#0C2942]">Partner Profile</h1>
                <p class="text-xs sm:text-sm text-[#718096] mt-0.5">Manage your personal, professional, and residential address details.</p>
            </div>
            <div class="text-left sm:text-right">
                <span class="text-xs font-bold text-[#0C2942]">Profile Completion: <strong class="text-[#F47716]">{{ $completion['percentage'] }}%</strong></span>
                <p class="text-[11px] text-[#718096]">{{ $completion['completed_count'] }} of {{ $completion['total_count'] }} sections completed</p>
            </div>
        </div>

        <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
            <div class="bg-[#F47716] h-2.5 rounded-full transition-all" style="width: {{ $completion['percentage'] }}%"></div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1">
            @foreach ($completion['sections'] as $sec)
                <div class="rounded-xl border px-3 py-2 text-[11px] {{ $sec['completed'] ? 'border-emerald-200 bg-emerald-50/60 text-[#079669]' : 'border-slate-200 bg-[#F4F7FA] text-[#718096]' }}">
                    <p class="font-bold truncate">{{ $sec['label'] }}</p>
                    <p class="text-[10px] opacity-85 truncate">{{ $sec['status_note'] }}</p>
                </div>
            @endforeach
        </div>

        {{-- Profile Modules Quick Hub --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 pt-2 border-t border-slate-100">
            @foreach ([
                ['Categories & Services', 'partner.services'],
                ['Service Pricing', 'partner.pricing'],
                ['Service Areas', 'partner.areas'],
                ['Weekly Availability', 'partner.availability'],
                ['KYC Documents', 'partner.kyc'],
                ['Bank Details', 'partner.bank-details'],
            ] as [$hubLabel, $hubRoute])
                <a href="{{ route($hubRoute) }}" class="rounded-xl border border-slate-200 bg-[#F4F7FA] hover:border-[#F47716] px-3 py-2 text-[11px] font-bold text-[#0C2942] text-center transition truncate">
                    {{ $hubLabel }} &rarr;
                </a>
            @endforeach
        </div>
    </div>

    <x-partner.flash-banner :flash-message="$flashMessage" />

    <form wire:submit="save" class="space-y-6">
        {{-- Profile Photo --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs">
            <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540] mb-4">Partner Photo</h2>
            <div class="flex flex-col sm:flex-row sm:items-center gap-5">
                <div class="w-24 h-24 rounded-full bg-[#0A2540] text-white flex items-center justify-center overflow-hidden shrink-0 ring-4 ring-[#FFF1E6] mx-auto sm:mx-0">
                    @if ($photo && method_exists($photo, 'temporaryUrl'))
                        <img src="{{ $photo->temporaryUrl() }}" alt="Preview" class="w-full h-full object-cover">
                    @elseif ($uploadedPhotoUrl)
                        <img src="{{ $uploadedPhotoUrl }}" alt="{{ $name }}" class="w-full h-full object-cover">
                    @else
                        <img src="{{ $profile->avatarUrl() }}" alt="{{ $name }}" class="w-full h-full object-contain p-1">
                    @endif
                </div>

                <div class="flex-1 space-y-2 text-center sm:text-left">
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5">
                        <label class="inline-flex items-center justify-center rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2.5 text-xs font-bold text-white cursor-pointer transition">
                            <span>{{ $uploadedPhotoUrl ? 'Change Photo' : 'Upload Photo' }}</span>
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="hidden">
                        </label>
                        @if ($uploadedPhotoUrl || $photo)
                            <button type="button" wire:click="removeProfilePhoto" class="rounded-xl border border-rose-200 bg-white hover:bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600 cursor-pointer">
                                Remove Photo
                            </button>
                        @endif
                    </div>
                    <p class="text-[11px] text-slate-500">JPEG, PNG, or WebP up to 5 MB. Automatically optimized to WebP. Public customer listings continue using standardized illustrated avatars.</p>
                    @error('photo') <p class="text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- Personal Details --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">Personal Information</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Full Name *</label>
                    <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Display Name (Optional)</label>
                    <input type="text" wire:model="displayName" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>

                {{-- Read-only mobile --}}
                <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-[#F8FAFC] p-3.5 space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#0A2540]">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V7a4 4 0 118 0v4"/></svg>
                            <span>Registered Mobile Number (Read-Only)</span>
                        </span>
                        <span class="text-[10px] font-bold text-slate-500">OTP verification required for changes</span>
                    </div>
                    <input type="text" value="{{ $phone }}" disabled readonly class="w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 text-sm font-bold text-slate-600 cursor-not-allowed">
                </div>

                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Email Address</label>
                    <input type="email" wire:model="email" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                    @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Alternate Contact Number</label>
                    <input type="tel" wire:model="alternatePhone" placeholder="10-digit mobile number" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                    @error('alternatePhone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Gender *</label>
                    <select wire:model="gender" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label for="partner-profile-dob" class="block text-xs font-bold text-[#0A2540] mb-1">Date of Birth</label>
                    <x-indian-date-picker
                        id="partner-profile-dob"
                        model="dob"
                        inputClass="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] pl-3.5 pr-11 py-2.5 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none"
                    />
                    @error('dob') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Preferred Language</label>
                    <select wire:model="preferredLanguage" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                        <option value="en">English</option>
                        <option value="hi">Hindi</option>
                        <option value="bn">Bengali</option>
                    </select>
                </div>
            </div>
        </section>

        {{-- Professional Profile --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">Professional Details</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Professional Headline</label>
                    <input type="text" wire:model="headline" placeholder="e.g., Certified Residential Electrician" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Experience (Years) *</label>
                    <input type="number" min="0" max="60" wire:model="experienceYears" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Languages Spoken (Comma-separated)</label>
                    <input type="text" wire:model="languagesText" placeholder="Bengali, Hindi, English" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">About / Bio</label>
                    <textarea wire:model="bio" rows="3" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm"></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Work Description &amp; Work History</label>
                    <textarea wire:model="workHistory" rows="2" placeholder="Previous employers, certifications, or key residential projects..." class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm"></textarea>
                </div>
            </div>
        </section>

        {{-- Private Residential Address --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <div>
                <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">Address Details (Private)</h2>
                <p class="text-[11px] text-slate-500">Your private residential address is never displayed publicly on customer listings.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Street / House Address</label>
                    <input type="text" wire:model="addressLine" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">City</label>
                    <input type="text" wire:model="city" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">State</label>
                    <input type="text" wire:model="state" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0C2942] mb-1">PIN Code</label>
                    <input type="text" inputmode="numeric" wire:model="pincode" maxlength="6" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3.5 py-2.5 text-sm">
                    @error('pincode') <p class="mt-1 text-xs text-[#DC3545]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Public Area Summary</label>
                    <input type="text" wire:model="serviceAreaSummary" placeholder="e.g., Salt Lake, New Town" class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm">
                </div>
            </div>
        </section>

        <div class="sticky bottom-20 lg:static z-20 bg-white/95 backdrop-blur rounded-2xl border border-slate-200 p-3.5 sm:p-4 shadow-md lg:shadow-2xs flex justify-end">
            <button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto rounded-xl bg-[#F47716] hover:bg-[#e56d00] px-7 py-3 min-h-[44px] text-sm font-extrabold text-white cursor-pointer transition">
                Save Profile
            </button>
        </div>
    </form>
</div>
