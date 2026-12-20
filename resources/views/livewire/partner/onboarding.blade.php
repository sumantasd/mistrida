<div class="w-full space-y-6">
    @php
        $allSteps = [
            1 => 'Account',
            2 => 'Personal',
            3 => 'Professional',
            4 => 'Services',
            5 => 'Pricing',
            6 => 'Areas',
            7 => 'KYC',
            8 => 'Bank',
            9 => 'Review & Submit',
        ];
    @endphp

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-[#FF6B00]/10 text-[#FF6B00] text-[11px] font-bold uppercase tracking-wider">
                    Partner Onboarding &bull; Step {{ $step }} of 9
                </span>
                <h1 class="mt-1.5 text-xl sm:text-2xl font-extrabold text-[#0A2540]">Complete Your Partner Application</h1>
            </div>
            <span class="inline-flex items-center self-start sm:self-auto rounded-full bg-[#F5F8FC] border border-slate-200 px-3 py-1 text-xs font-bold text-[#0A2540]">
                Status: {{ $profile->effectiveApplicationStatus()->label() }}
            </span>
        </div>

        {{-- Desktop Full-Width 9-Step Horizontal Stepper --}}
        <div class="hidden lg:grid grid-cols-9 gap-2">
            @foreach ($allSteps as $num => $label)
                @php
                    $isCurrent = $step === $num;
                    $isCompleted = $num === 1 || $num < (int) ($profile->onboarding_step ?: $step);
                @endphp
                @if ($num === 1)
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-2.5 py-2.5 text-center">
                        <span class="mx-auto w-6 h-6 rounded-full bg-emerald-600 text-white text-[11px] font-extrabold inline-flex items-center justify-center">&#10003;</span>
                        <span class="mt-1.5 block text-[11px] font-bold text-emerald-900 leading-tight">1. {{ $label }}</span>
                    </div>
                @else
                    <button type="button"
                            wire:click="goToStep({{ $num }})"
                            class="rounded-xl border px-2 py-2.5 text-center transition cursor-pointer {{ $isCurrent ? 'border-[#FF6B00] bg-[#FFF1E6] shadow-xs' : ($isCompleted ? 'border-emerald-200 bg-emerald-50/70 hover:bg-emerald-50' : 'border-slate-200 bg-[#F8FAFC] hover:border-slate-300') }}">
                        <span class="mx-auto w-6 h-6 rounded-full text-[11px] font-extrabold inline-flex items-center justify-center {{ $isCurrent ? 'bg-[#FF6B00] text-white' : ($isCompleted ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700') }}">
                            @if ($isCompleted && ! $isCurrent) &#10003; @else {{ $num }} @endif
                        </span>
                        <span class="mt-1.5 block text-[11px] font-bold leading-tight {{ $isCurrent ? 'text-[#FF6B00]' : ($isCompleted ? 'text-emerald-900' : 'text-slate-600') }}">
                            {{ $num }}. {{ $label }}
                        </span>
                    </button>
                @endif
            @endforeach
        </div>

        {{-- Mobile / Tablet Horizontal Stepper (< lg) --}}
        <div class="lg:hidden flex items-center gap-1.5 overflow-x-auto pb-1">
            @foreach ($allSteps as $num => $label)
                @if ($num === 1)
                    <span class="shrink-0 rounded-xl bg-emerald-50 border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800">
                        1. {{ $label }} &#10003;
                    </span>
                @else
                    <button type="button"
                            wire:click="goToStep({{ $num }})"
                            class="shrink-0 rounded-xl px-3 py-1.5 text-xs font-bold transition cursor-pointer {{ $step === $num ? 'bg-[#FF6B00] text-white shadow-xs' : 'bg-[#F8FAFC] border border-slate-200 text-slate-600 hover:bg-slate-100' }}">
                        {{ $num }}. {{ $label }}
                    </button>
                @endif
            @endforeach
        </div>
    </div>

    @if ($statusMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif
    @error('application')
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-700">
            {{ $message }}
        </div>
    @enderror

    <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
        @if ($step === 2)
            <h2 class="text-base font-extrabold text-[#0A2540]">Personal Profile</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Full Name *</label>
                    <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Registered Mobile (Read-Only)</label>
                    <input type="text" value="{{ $user->phone }}" disabled class="w-full rounded-xl border border-slate-200 bg-slate-100 px-3.5 py-2.5 text-sm font-bold text-slate-600 cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Email (Optional)</label>
                    <input type="email" wire:model="email" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Display Name (Optional)</label>
                    <input type="text" wire:model="display_name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Gender *</label>
                    <select wire:model="gender" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label for="partner-onboarding-dob" class="block text-xs font-bold text-[#0A2540] mb-1">Date of Birth (Optional)</label>
                    <x-indian-date-picker id="partner-onboarding-dob" model="dob" />
                    @error('dob') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        @elseif ($step === 3)
            <h2 class="text-base font-extrabold text-[#0A2540]">Professional Details</h2>
            <div class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-[#0A2540] mb-1">Experience (Years) *</label>
                        <input type="number" min="1" max="60" wire:model="experience_years" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        @error('experience_years') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-[#0A2540] mb-1">Languages (Comma-separated)</label>
                        <input type="text" wire:model="languages_text" placeholder="Bengali, Hindi, English" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">About / Introduction *</label>
                    <textarea wire:model="bio" rows="3" placeholder="Describe your experience and expertise..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea>
                    @error('bio') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Work Description (Optional)</label>
                    <textarea wire:model="work_description" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea>
                </div>
            </div>
        @elseif ($step === 4)
            <h2 class="text-base font-extrabold text-[#0A2540]">Select Categories &amp; Skills</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach ($categories as $cat)
                    <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 p-3 text-sm cursor-pointer">
                        <input type="checkbox" wire:model.live="selectedCategoryIds" value="{{ $cat->id }}" class="rounded border-slate-300 text-[#FF6B00]">
                        <span class="font-semibold text-[#0A2540]">{{ $cat->name }}</span>
                    </label>
                @endforeach
            </div>
            @error('selectedCategoryIds') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

            @if ($skills->isNotEmpty())
                <div class="pt-3 border-t border-slate-100">
                    <p class="text-xs font-bold text-[#0A2540] mb-2">Skills</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($skills as $sk)
                            <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-xs cursor-pointer">
                                <input type="checkbox" wire:model="selectedSkillIds" value="{{ $sk->id }}" class="rounded border-slate-300 text-[#FF6B00]">
                                <span>{{ $sk->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif
        @elseif ($step === 5)
            <h2 class="text-base font-extrabold text-[#0A2540]">Service Pricing Setup</h2>
            <div class="space-y-3">
                @forelse ($services as $srv)
                    <div class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-3">
                        <span class="text-sm font-bold text-[#0A2540]">{{ $srv->name }}</span>
                        <input type="number" min="1" step="1" wire:model="servicePrices.{{ $srv->id }}" placeholder="₹ Price" class="w-36 rounded-xl border border-slate-200 px-3 py-2 text-sm text-right">
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Select categories in Step 4 to configure service pricing.</p>
                @endforelse
            </div>
        @elseif ($step === 6)
            <h2 class="text-base font-extrabold text-[#0A2540]">Service Areas &amp; Location</h2>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <input type="text" wire:model="state" placeholder="State" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                <input type="text" wire:model="city" placeholder="City" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                <input type="text" wire:model="pincode" placeholder="PIN Code" maxlength="6" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                <input type="number" wire:model="service_radius_km" min="1" max="100" placeholder="Radius (km)" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2">
                @foreach ($serviceAreas as $area)
                    <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 p-3 text-xs cursor-pointer">
                        <input type="checkbox" wire:model="selectedAreaIds" value="{{ $area->id }}" class="rounded border-slate-300 text-[#FF6B00]">
                        <span class="font-semibold text-[#0A2540]">{{ $area->name }} ({{ $area->city?->name }})</span>
                    </label>
                @endforeach
            </div>
            @error('selectedAreaIds') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
        @elseif ($step === 7)
            <h2 class="text-base font-extrabold text-[#0A2540]">KYC Document Upload (Private Storage)</h2>
            <p class="text-xs text-slate-500">Uploaded KYC files are stored on private storage and only accessible to you and authorized Admins.</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <select wire:model="documentType" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                    <option value="aadhaar">Aadhaar Card</option>
                    <option value="pan">PAN Card</option>
                    <option value="driving_license">Driving License</option>
                    <option value="voter_id">Voter ID</option>
                    <option value="trade_license">Trade License</option>
                </select>
                <input type="text" wire:model="documentNumber" placeholder="Document Number (Masked)" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                <input type="file" wire:model="documentFile" accept=".jpg,.jpeg,.png,.pdf" class="text-xs">
            </div>
            @error('documentFile') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            @if ($profile->documents->isNotEmpty())
                <p class="text-xs font-bold text-emerald-700">{{ $profile->documents->count() }} KYC document(s) uploaded.</p>
            @endif
        @elseif ($step === 8)
            <h2 class="text-base font-extrabold text-[#0A2540]">Bank Details (Encrypted &amp; Masked)</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Account Holder Name *</label>
                    <input type="text" wire:model="account_holder_name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('account_holder_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Bank Name *</label>
                    <input type="text" wire:model="bank_name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('bank_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Account Number *</label>
                    <input type="password" wire:model="account_number" placeholder="{{ $profile->bankAccount ? 'Saved: '.$profile->bankAccount->account_number_masked : 'Enter account number' }}" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('account_number') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">IFSC Code *</label>
                    <input type="text" wire:model="ifsc_code" placeholder="HDFC0001234" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm uppercase">
                    @error('ifsc_code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Account Type</label>
                    <select wire:model="account_type" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        <option value="savings">Savings</option>
                        <option value="current">Current</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">UPI ID (Optional)</label>
                    <input type="text" wire:model="upi_id" placeholder="name@upi" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                </div>
            </div>
        @elseif ($step === 9)
            <h2 class="text-base font-extrabold text-[#0A2540]">Review &amp; Submit Application</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-[#F8FAFC] rounded-xl p-4 border border-slate-200">
                <div><strong class="text-[#0A2540]">Name:</strong> {{ $user->name }}</div>
                <div><strong class="text-[#0A2540]">Mobile:</strong> {{ $user->phone }}</div>
                <div><strong class="text-[#0A2540]">Experience:</strong> {{ $profile->experience_years }} yrs</div>
                <div><strong class="text-[#0A2540]">Categories:</strong> {{ $profile->categories->count() }}</div>
                <div><strong class="text-[#0A2540]">Service Areas:</strong> {{ $profile->serviceAreas->count() }}</div>
                <div><strong class="text-[#0A2540]">KYC Documents:</strong> {{ $profile->documents->count() }}</div>
                <div><strong class="text-[#0A2540]">Bank Account:</strong> {{ $profile->bankAccount?->account_number_masked ?? 'Not added' }}</div>
            </div>
            @if ($missingSections !== [])
                <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs font-semibold text-amber-800">
                    Incomplete sections: {{ implode(', ', $missingSections) }}
                </div>
            @endif
        @endif

        <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
            @if ($step > 2)
                <button type="button" wire:click="goToStep({{ $step - 1 }})" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-[#0A2540] cursor-pointer">
                    &larr; Previous
                </button>
            @else
                <span></span>
            @endif

            @if ($step < 9)
                <button type="button" wire:click="saveAndNext" class="rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-2.5 text-xs font-extrabold text-white cursor-pointer">
                    Save &amp; Continue &rarr;
                </button>
            @else
                <button type="button" wire:click="submitApplication" class="rounded-xl bg-emerald-600 hover:bg-emerald-700 px-6 py-2.5 text-xs font-extrabold text-white cursor-pointer">
                    Submit Application for Review
                </button>
            @endif
        </div>
    </div>
</div>
