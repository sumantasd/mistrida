<div class="space-y-5 sm:space-y-6">
    {{-- Desktop Breadcrumb --}}
    <nav aria-label="Breadcrumb" class="hidden lg:flex items-center gap-2 text-xs text-slate-500">
        <a href="{{ route('website.home') }}" class="hover:text-[#0A2540]">Home</a>
        <span>&gt;</span>
        <a href="{{ route('customer.profile') }}" class="hover:text-[#0A2540]">My Profile</a>
        <span>&gt;</span>
        <span class="text-[#0A2540] font-semibold">Edit Profile</span>
    </nav>

    {{-- Header --}}
    <div class="flex items-center justify-between gap-3 bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-6 shadow-xs">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ route('customer.profile') }}"
               aria-label="Back to My Profile"
               class="w-9 h-9 rounded-xl bg-[#F8FAFC] border border-slate-200 text-[#0A2540] hover:border-[#FF6B00] flex items-center justify-center shrink-0 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                </svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-lg sm:text-2xl font-extrabold text-[#0A2540] tracking-tight truncate">Edit Profile</h1>
                <p class="text-xs sm:text-sm text-slate-500 truncate">Update your personal details, photo, and address information.</p>
            </div>
        </div>
    </div>

    @if ($successMessage)
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800 flex items-center justify-between gap-3">
            <span>{{ $successMessage }}</span>
            <a href="{{ route('customer.profile') }}" class="text-xs font-extrabold text-emerald-900 underline shrink-0">View Profile</a>
        </div>
    @endif

    <form wire:submit="save" class="space-y-5 sm:space-y-6">
        {{-- Section 1: Profile Photo --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs">
            <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540] mb-4">Profile Photo</h2>
            <div class="flex flex-col sm:flex-row sm:items-center gap-5">
                <div class="w-24 h-24 rounded-full bg-[#0A2540] text-white flex items-center justify-center text-2xl font-extrabold overflow-hidden shrink-0 ring-4 ring-[#FFF1E6] mx-auto sm:mx-0">
                    @if ($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                        <img src="{{ $photo->temporaryUrl() }}" alt="Preview" class="w-full h-full object-cover">
                    @elseif ($existingAvatarUrl)
                        <img src="{{ $existingAvatarUrl }}" alt="{{ $name }}" class="w-full h-full object-cover">
                    @else
                        <span>{{ $initials }}</span>
                    @endif
                </div>

                <div class="flex-1 space-y-2.5 text-center sm:text-left">
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5">
                        <label class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2.5 text-xs font-bold text-white cursor-pointer transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                            </svg>
                            <span>{{ $existingAvatarUrl ? 'Change Photo' : 'Upload Photo' }}</span>
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="hidden">
                        </label>

                        @if ($existingAvatarUrl || $photo)
                            <button type="button"
                                    wire:click="removeProfilePhoto"
                                    class="inline-flex items-center justify-center rounded-xl border border-rose-200 bg-white hover:bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600 cursor-pointer transition">
                                Remove Photo
                            </button>
                        @endif
                    </div>

                    <p class="text-[11px] text-slate-500">
                        JPEG, PNG, or WebP up to 5 MB. Automatically optimized to WebP.
                    </p>
                    <div wire:loading wire:target="photo" class="text-xs font-semibold text-[#FF6B00]">
                        Preparing image preview...
                    </div>
                    @error('photo')
                        <p class="text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        {{-- Section 2: Personal Information --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">Personal Information</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="profile-name" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Full Name <span class="text-rose-500">*</span>
                    </label>
                    <input id="profile-name"
                           type="text"
                           wire:model="name"
                           placeholder="Enter your full name"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('name') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                {{-- Read-Only Registered Mobile Number --}}
                <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-[#F8FAFC] p-3.5 sm:p-4 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="profile-phone-readonly" class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                            <svg class="w-3.5 h-3.5 text-[#0A2540]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="5" y="11" width="14" height="10" rx="2"/>
                                <path stroke-linecap="round" d="M8 11V7a4 4 0 118 0v4"/>
                            </svg>
                            <span>Registered Mobile Number</span>
                        </label>
                        <span class="rounded-full bg-slate-200/80 px-2.5 py-0.5 text-[10px] font-bold text-slate-600">
                            Change Mobile: Coming Soon
                        </span>
                    </div>
                    <input id="profile-phone-readonly"
                           type="text"
                           value="{{ $phone }}"
                           disabled
                           readonly
                           class="w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2.5 text-sm font-bold text-slate-600 cursor-not-allowed">
                    <p class="text-[11px] text-slate-500">
                        Mobile number changes require OTP verification.
                    </p>
                </div>

                <div>
                    <label for="profile-email" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Email Address <span class="text-slate-400 font-normal normal-case">(Optional)</span>
                    </label>
                    <input id="profile-email"
                           type="email"
                           wire:model="email"
                           placeholder="you@example.com"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('email') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-alt-phone" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Alternate Contact Number <span class="text-slate-400 font-normal normal-case">(Optional)</span>
                    </label>
                    <input id="profile-alt-phone"
                           type="tel"
                           wire:model="alternate_phone"
                           placeholder="10-digit mobile number"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('alternate_phone') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-gender" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Gender <span class="text-slate-400 font-normal normal-case">(Optional)</span>
                    </label>
                    <select id="profile-gender"
                            wire:model="gender"
                            class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                        <option value="">Select gender</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                        <option value="prefer_not_to_say">Prefer not to say</option>
                    </select>
                    @error('gender') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-dob" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Date of Birth <span class="text-slate-400 font-normal normal-case">(Optional)</span>
                    </label>
                    <input id="profile-dob"
                           type="date"
                           wire:model="dob"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('dob') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- Section 3: Address Information --}}
        <section class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">Address Information</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="profile-house" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        House / Flat Number
                    </label>
                    <input id="profile-house"
                           type="text"
                           wire:model="house_number"
                           placeholder="e.g., Flat 4B, Block C"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('house_number') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-street" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Street / Area
                    </label>
                    <input id="profile-street"
                           type="text"
                           wire:model="street_area"
                           placeholder="e.g., Sector V, Salt Lake"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('street_area') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-landmark" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Landmark
                    </label>
                    <input id="profile-landmark"
                           type="text"
                           wire:model="landmark"
                           placeholder="Near metro station / park"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('landmark') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-city" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        City
                    </label>
                    <input id="profile-city"
                           type="text"
                           wire:model="city"
                           placeholder="City"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('city') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-state" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        State
                    </label>
                    <input id="profile-state"
                           type="text"
                           wire:model="state"
                           placeholder="State"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('state') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-pincode" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        PIN Code
                    </label>
                    <input id="profile-pincode"
                           type="text"
                           inputmode="numeric"
                           maxlength="6"
                           wire:model="pincode"
                           placeholder="6-digit PIN code"
                           class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                    @error('pincode') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- Action Bar --}}
        <div class="sticky bottom-18 lg:static z-30 bg-white/95 backdrop-blur rounded-2xl border border-slate-200/80 p-3.5 sm:p-5 shadow-md lg:shadow-xs flex flex-col-reverse sm:flex-row items-center justify-end gap-3">
            <a href="{{ route('customer.profile') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-5 py-3 text-sm font-bold text-[#0A2540] transition">
                Cancel
            </a>
            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-6 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="save">Save Changes</span>
                <span wire:loading wire:target="save">Saving...</span>
            </button>
        </div>
    </form>
</div>
