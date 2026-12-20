<div class="space-y-5">
    @php
        $stepLabels = [
            1 => 'Account & OTP',
            2 => 'Personal Info',
            3 => 'Experience',
            4 => 'Categories & Skills',
            5 => 'Service Areas',
            6 => 'Service Pricing',
            7 => 'Availability',
            8 => 'KYC Upload',
            9 => 'Review & Submit',
        ];
    @endphp

    <div class="space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-[#FF6B00]/10 text-[#FF6B00] text-[10px] font-extrabold uppercase tracking-wider">Step {{ $step }} of 9</span>
                <h2 class="mt-1 text-xl font-extrabold text-[#082B46] tracking-tight">Partner Registration</h2>
                <p class="text-xs text-[#64748B]">{{ $stepLabels[$step] }}</p>
            </div>
            <a href="{{ route('partner.login') }}" data-switch-auth-tab="login" class="text-xs font-bold text-[#FF6B00] hover:underline shrink-0">Already registered?</a>
        </div>
        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden">
            <div class="bg-[#FF6B00] h-2 rounded-full transition-all" style="width: {{ round(($step / 9) * 100) }}%"></div>
        </div>
    </div>

    @if ($statusMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs font-medium text-emerald-800">{{ $statusMessage }}</div>
    @endif

    {{-- Step 1 --}}
    @if ($step === 1 && ! $otpMandatory)
        <form wire:submit="registerAccountWithPassword" class="space-y-4">
            <div>
                <label for="partner-reg-name" class="block text-xs font-bold text-[#0A2540] mb-1">Full Name *</label>
                <input id="partner-reg-name" type="text" wire:model="name" class="w-full rounded-[12px] border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:bg-white focus:outline-none" placeholder="Your full name" />
                @error('name') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="partner-reg-phone" class="block text-xs font-bold text-[#0A2540] mb-1">Mobile Number *</label>
                    <div class="flex items-center rounded-[12px] border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <span class="pl-3.5 pr-2 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                        <input id="partner-reg-phone" type="tel" wire:model="phone" class="w-full bg-transparent px-3 py-2.5 text-sm focus:outline-none" placeholder="10-digit mobile number" />
                    </div>
                    @error('phone') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="partner-reg-email" class="block text-xs font-bold text-[#0A2540] mb-1">Email (Optional)</label>
                    <input id="partner-reg-email" type="email" wire:model="email" class="w-full rounded-[12px] border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:bg-white focus:outline-none" placeholder="you@example.com" />
                    @error('email') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="partner-reg-password" class="block text-xs font-bold text-[#0A2540] mb-1">Password *</label>
                    <div class="relative flex items-center rounded-[12px] border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <input id="partner-reg-password" type="password" wire:model="password" class="w-full bg-transparent pl-3.5 pr-14 py-2.5 text-sm focus:outline-none" placeholder="Min. 8 chars (letters & numbers)" />
                        <button type="button" onclick="const i = document.getElementById('partner-reg-password'); const s = i.type === 'password'; i.type = s ? 'text' : 'password'; this.textContent = s ? 'Hide' : 'Show';" class="absolute right-3 text-xs font-bold text-[#0A2540]/70 hover:text-[#FF6B00] cursor-pointer">Show</button>
                    </div>
                    @error('password') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="partner-reg-password-confirm" class="block text-xs font-bold text-[#0A2540] mb-1">Confirm Password *</label>
                    <div class="relative flex items-center rounded-[12px] border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <input id="partner-reg-password-confirm" type="password" wire:model="password_confirmation" class="w-full bg-transparent pl-3.5 pr-14 py-2.5 text-sm focus:outline-none" placeholder="Re-enter password" />
                        <button type="button" onclick="const i = document.getElementById('partner-reg-password-confirm'); const s = i.type === 'password'; i.type = s ? 'text' : 'password'; this.textContent = s ? 'Hide' : 'Show';" class="absolute right-3 text-xs font-bold text-[#0A2540]/70 hover:text-[#FF6B00] cursor-pointer">Show</button>
                    </div>
                </div>
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full rounded-[12px] bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="registerAccountWithPassword">Create Partner Account &amp; Continue &rarr;</span>
                <span wire:loading wire:target="registerAccountWithPassword">Creating Account...</span>
            </button>
        </form>
    @elseif ($step === 1)
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Full Name *</label>
                <input type="text" wire:model="name" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Your full name" />
                @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Mobile Number *</label>
                    <input type="tel" wire:model="phone" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="10-digit mobile number" @disabled($phoneVerified) />
                    @error('phone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Email (Optional)</label>
                    <input type="email" wire:model="email" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="you@example.com" />
                    @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            @if (! $phoneVerified)
                @if (! $otpSent)
                    <button type="button" wire:click="sendOtp" class="rounded-[12px] bg-[#0A2540] hover:bg-[#12375c] px-5 py-2.5 text-xs font-bold text-white cursor-pointer">
                        Send Verification OTP
                    </button>
                @else
                    <div class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-end">
                        <div class="flex-1">
                            <label class="block text-xs font-bold text-[#0A2540] mb-1">Enter OTP *</label>
                            <input type="text" wire:model="otp" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="6-digit OTP" />
                            @error('otp') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <button type="button" wire:click="verifyOtp" class="rounded-[12px] bg-[#FF6B00] px-5 py-2.5 text-xs font-bold text-white cursor-pointer">Verify OTP</button>
                        <button type="button" wire:click="sendOtp" class="rounded-[12px] border border-slate-200 px-4 py-2.5 text-xs font-bold text-[#0A2540] cursor-pointer">Resend</button>
                    </div>
                @endif
            @else
                <p class="text-xs font-bold text-emerald-700">Mobile number verified.</p>
            @endif
        </div>
    @elseif ($step === 2)
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Gender *</label>
                <select wire:model="gender" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm">
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                </select>
                <p class="mt-1 text-[11px] text-slate-500">Customer marketplace displays a standardized illustrated avatar based on gender (personal photos are never shown publicly).</p>
                @error('gender') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Primary Locality / Landmark Summary</label>
                <input type="text" wire:model="serviceAreaSummary" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="e.g. Salt Lake & New Town, Kolkata" />
                @error('serviceAreaSummary') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>
    @elseif ($step === 3)
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Years of Experience *</label>
                <input type="number" min="0" max="60" wire:model="experienceYears" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                @error('experienceYears') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Professional Bio &amp; Work Experience *</label>
                <textarea rows="4" wire:model="bio" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Describe your tools, specialties, and hands-on experience..."></textarea>
                @error('bio') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>
    @elseif ($step === 4)
        <div class="space-y-5">
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-2">Select Service Categories *</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-60 overflow-y-auto p-1">
                    @foreach ($categories as $cat)
                        <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-slate-200 hover:border-[#FF6B00] cursor-pointer text-xs font-semibold">
                            <input type="checkbox" value="{{ $cat->id }}" wire:model.live="selectedCategoryIds" class="rounded text-[#FF6B00] focus:ring-[#FF6B00]" />
                            <span>{{ $cat->name }}</span>
                        </label>
                    @endforeach
                </div>
                @error('selectedCategoryIds') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            @if ($skills->isNotEmpty())
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-2">Select Specific Skills</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-52 overflow-y-auto p-1">
                        @foreach ($skills as $skill)
                            <label class="flex items-center gap-2 p-2 rounded-xl border border-slate-100 bg-slate-50 text-xs cursor-pointer">
                                <input type="checkbox" value="{{ $skill->id }}" wire:model="selectedSkillIds" class="rounded text-[#FF6B00]" />
                                <span>{{ $skill->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @elseif ($step === 5)
        <div class="space-y-3">
            <label class="block text-xs font-bold text-[#0A2540]">Select Your Service Areas *</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-72 overflow-y-auto p-1">
                @foreach ($serviceAreas as $area)
                    <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-slate-200 hover:border-[#FF6B00] cursor-pointer text-xs">
                        <input type="checkbox" value="{{ $area->id }}" wire:model="selectedAreaIds" class="rounded text-[#FF6B00]" />
                        <span><strong>{{ $area->name }}</strong> ({{ $area->city?->name }}@if($area->pincode) - {{ $area->pincode }}@endif)</span>
                    </label>
                @endforeach
            </div>
            @error('selectedAreaIds') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
    @elseif ($step === 6)
        <div class="space-y-4">
            <p class="text-xs text-slate-600">Set your own service-specific prices (in INR). Leave blank for services you want to quote after inspection or configure later in your Partner Portal.</p>
            <div class="space-y-2.5 max-h-80 overflow-y-auto pr-1">
                @foreach ($services as $srv)
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-3 rounded-xl border border-slate-200">
                        <span class="text-xs font-bold text-[#0A2540]">{{ $srv->name }}</span>
                        <input type="number" min="1" step="1" wire:model="servicePrices.{{ $srv->id }}" placeholder="Price (INR)" class="sm:w-40 rounded-[12px] border border-slate-200 px-3 py-1.5 text-xs" />
                    </div>
                @endforeach
            </div>
            @error('servicePrices.*') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
    @elseif ($step === 7)
        <div class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-2">Weekly Working Days *</label>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @foreach ([0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'] as $dayNum => $dayName)
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" value="{{ $dayNum }}" wire:model="availabilityDays" class="rounded text-[#FF6B00]" />
                            <span>{{ $dayName }}</span>
                        </label>
                    @endforeach
                </div>
                @error('availabilityDays') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Start Time *</label>
                    <input type="time" wire:model="availabilityStart" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">End Time *</label>
                    <input type="time" wire:model="availabilityEnd" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                    @error('availabilityEnd') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>
    @elseif ($step === 8)
        <div class="space-y-4">
            <div class="rounded-xl bg-amber-50 border border-amber-200 p-3.5 text-xs text-amber-900">
                KYC documents are stored privately and reviewed by an administrator before your profile can receive bookings.
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Document Type *</label>
                    <select wire:model="documentType" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm">
                        <option value="aadhaar">Aadhaar Card</option>
                        <option value="pan">PAN Card</option>
                        <option value="voter_id">Voter ID</option>
                        <option value="driving_license">Driving License</option>
                        <option value="police_verification">Police Verification</option>
                        <option value="trade_certificate">Trade Certificate</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Document Number (Optional)</label>
                    <input type="text" wire:model="documentNumber" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Stored masked" />
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Upload Document (JPG, PNG, or PDF, max 5MB) *</label>
                <input type="file" wire:model="documentFile" accept=".jpg,.jpeg,.png,.pdf" class="block w-full text-xs text-slate-600" />
                @error('documentFile') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>
    @elseif ($step === 9)
        <div class="space-y-4 text-xs sm:text-sm">
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2">
                <p><strong>Name:</strong> {{ $name }} ({{ $phone }})</p>
                <p><strong>Gender &amp; Experience:</strong> {{ ucfirst($gender) }} &middot; {{ $experienceYears }} years</p>
                <p><strong>Selected Categories:</strong> {{ count($selectedCategoryIds) }} &middot; <strong>Skills:</strong> {{ count($selectedSkillIds) }}</p>
                <p><strong>Service Areas:</strong> {{ count($selectedAreaIds) }} selected</p>
                <p><strong>Working Hours:</strong> {{ count($availabilityDays) }} days ({{ $availabilityStart }} – {{ $availabilityEnd }})</p>
                <p><strong>KYC Document:</strong> {{ strtoupper(str_replace('_', ' ', $documentType)) }}</p>
            </div>
            <p class="text-xs text-slate-500">Submitting sets your account to <strong>Pending Review</strong> until our admin team verifies your KYC documents.</p>
        </div>
    @endif

    @if ($step > 1 || $otpMandatory)
        <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
            @if ($step > 1)
                <button type="button" wire:click="previousStep" class="rounded-[12px] border border-slate-200 px-5 py-2.5 text-xs font-bold text-[#0A2540] hover:bg-slate-50 cursor-pointer">
                    &larr; Back
                </button>
            @else
                <span></span>
            @endif

            @if ($step < 9)
                <button type="button" wire:click="nextStep" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-2.5 text-xs font-bold text-white shadow-xs cursor-pointer">
                    Continue &rarr;
                </button>
            @else
                <button type="button" wire:click="submit" wire:loading.attr="disabled" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-2.5 text-xs font-bold text-white shadow-xs cursor-pointer">
                    Submit Registration
                </button>
            @endif
        </div>
    @endif
</div>
