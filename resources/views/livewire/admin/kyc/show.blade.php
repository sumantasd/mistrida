<div class="space-y-6 pb-20">
    @php
        $appStatus = $profile->effectiveApplicationStatus();
        $vVal = $profile->verification_status?->value ?? 'pending';
        $appBadge = match ($appStatus) {
            \App\Enums\PartnerApplicationStatus::Approved => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            \App\Enums\PartnerApplicationStatus::Rejected => 'bg-rose-50 text-rose-700 border-rose-200',
            \App\Enums\PartnerApplicationStatus::Suspended => 'bg-slate-100 text-slate-700 border-slate-300',
            \App\Enums\PartnerApplicationStatus::UnderReview, \App\Enums\PartnerApplicationStatus::PendingReview => 'bg-blue-50 text-blue-700 border-blue-200',
            default => 'bg-[#FFF4E8] text-[#FF7900] border-[#FDE4C8]',
        };
        $dayNames = [
            0 => 'Sunday',
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
        ];
    @endphp

    {{-- Top Header & Breadcrumb --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-4">
            <img src="{{ $profile->avatarUrl() }}" alt="{{ $profile->user?->name ?? 'Mistri' }}"
                 class="h-14 w-14 rounded-2xl object-cover border border-slate-200 shrink-0 bg-slate-100">
            <div>
                <p class="text-xs font-medium text-slate-500">
                    <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                    <span class="mx-1">/</span>
                    <a href="{{ route('admin.kyc.index') }}" class="hover:text-[#092D55]">Partner Applications &amp; KYC</a>
                    <span class="mx-1">/</span>
                    <span class="text-[#092D55] font-semibold">{{ $profile->provider_code }}</span>
                </p>
                <div class="mt-1.5 flex flex-wrap items-center gap-2.5">
                    <h1 class="text-xl sm:text-2xl font-bold text-[#092D55]">{{ $profile->user?->name ?? 'Mistri' }}</h1>
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $appBadge }}">
                        {{ $appStatus->label() }}
                    </span>
                    <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                        KYC: {{ ucfirst($vVal) }}
                    </span>
                    <span class="rounded-full bg-[#FFF4E8] border border-[#FDE4C8] px-2.5 py-0.5 text-xs font-semibold text-[#FF7900]">
                        Completion: {{ $completion['percentage'] ?? 0 }}%
                    </span>
                </div>
                @if ($profile->kyc_rejection_reason)
                    <p class="mt-2 text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-1.5 inline-block">
                        Note / Reason: {{ $profile->kyc_rejection_reason }}
                    </p>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($appStatus === \App\Enums\PartnerApplicationStatus::Approved)
                <span class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800">
                    Approved
                    @if ($profile->verifiedBy)
                        by {{ $profile->verifiedBy->name }}
                    @endif
                    @if ($profile->verified_at)
                        &bull; {{ $profile->verified_at->timezone('Asia/Kolkata')->format('d/m/Y h:i A') }}
                    @endif
                </span>
            @else
                <button type="button" wire:click="approveApplication"
                        class="rounded-xl bg-[#092D55] px-4 py-2 text-sm font-semibold text-white hover:bg-[#072240] cursor-pointer">
                    Approve Partner Application
                </button>
                <button type="button" wire:click="openChangesModal"
                        class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer">
                    Request Changes
                </button>
                @if ($vVal !== 'rejected')
                    <button type="button" wire:click="openRejectModal"
                            class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                        Reject KYC
                    </button>
                @endif
            @endif
            @if ($appStatus === \App\Enums\PartnerApplicationStatus::Suspended)
                <button type="button" wire:click="reactivatePartner"
                        class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white cursor-pointer">
                    Reactivate Partner
                </button>
            @endif
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif
    @if ($flashError)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $flashError }}</div>
    @endif

    {{-- Section A: Personal & Professional Information --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
            <h2 class="text-base font-bold text-[#092D55]">A. Personal &amp; Professional Information</h2>
            <span class="text-xs text-slate-500">Joined {{ $profile->user?->created_at?->timezone('Asia/Kolkata')->format('d/m/Y') ?? '—' }}</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
            <div>
                <p class="text-slate-500">Full Name</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->user?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Phone Number</p>
                <p class="font-semibold font-mono text-slate-900 mt-0.5">{{ $profile->user?->phone ?? '—' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Email Address</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->user?->email ?? '—' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Date of Birth</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->dob?->format('d/m/Y') ?? '—' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Gender</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->gender ? ucfirst($profile->gender) : '—' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Experience</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ (int) $profile->experience_years }} years</p>
            </div>
            <div>
                <p class="text-slate-500">Preferred Language</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->preferred_language ? ucfirst($profile->preferred_language) : '—' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Headline</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->headline ?: '—' }}</p>
            </div>
            <div class="sm:col-span-2 lg:col-span-2">
                <p class="text-slate-500">Address</p>
                <p class="font-semibold text-slate-900 mt-0.5">{{ $profile->address_line ?: '—' }}</p>
            </div>
            <div class="sm:col-span-2 lg:col-span-2">
                <p class="text-slate-500">Bio / Work History</p>
                <p class="font-medium text-slate-800 mt-0.5">{{ $profile->bio ?: '—' }}</p>
            </div>
        </div>
    </div>

    {{-- Section B & C: Categories, Skills & Service Pricing --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-base font-bold text-[#092D55] border-b border-slate-100 pb-3">B. Categories &amp; Skills</h2>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Submitted Categories ({{ $profile->categories->count() }})</p>
                @if ($profile->categories->isEmpty())
                    <p class="text-xs text-slate-500">No categories selected.</p>
                @else
                    <div class="flex flex-wrap gap-2">
                        @foreach ($profile->categories as $category)
                            <span class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold {{ $category->pivot?->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                {{ $category->name }}
                                <span class="text-[10px] opacity-80">({{ $category->pivot?->is_active ? 'Active' : 'Pending Activation' }})</span>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Skills ({{ $profile->skills->count() }})</p>
                @if ($profile->skills->isEmpty())
                    <p class="text-xs text-slate-500">No skills selected.</p>
                @else
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($profile->skills as $skill)
                            <span class="rounded-md bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">{{ $skill->name }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="lg:col-span-2 rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <h2 class="text-base font-bold text-[#092D55]">C. Service Pricing ({{ $profile->servicePrices->count() }})</h2>
                <span class="text-xs text-slate-500">Partner-submitted rates activated upon approval</span>
            </div>
            @if ($profile->servicePrices->isEmpty())
                <p class="text-xs text-slate-500">No service prices submitted yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-200 text-slate-500 uppercase">
                            <tr>
                                <th class="py-2 pr-3">Service</th>
                                <th class="py-2 pr-3">Category</th>
                                <th class="py-2 pr-3">Pricing Type</th>
                                <th class="py-2 pr-3">Submitted Price</th>
                                <th class="py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($profile->servicePrices as $sp)
                                <tr>
                                    <td class="py-2.5 pr-3 font-semibold text-slate-900">{{ $sp->service?->name ?? 'Service #' . $sp->service_id }}</td>
                                    <td class="py-2.5 pr-3 text-slate-600">{{ $sp->service?->category?->name ?? '—' }}</td>
                                    <td class="py-2.5 pr-3 text-slate-700">{{ ucfirst($sp->pricing_type ?? $sp->service?->pricing_type ?? 'fixed') }}</td>
                                    <td class="py-2.5 pr-3 font-mono font-semibold text-[#092D55]">
                                        @if (($sp->pricing_type ?? $sp->service?->pricing_type) === 'quote')
                                            Quote Based
                                        @else
                                            ₹{{ number_format((float) $sp->price, 2) }}
                                        @endif
                                    </td>
                                    <td class="py-2.5">
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $sp->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                            {{ $sp->is_active ? 'Active' : 'Pending Activation' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Section D & E: Service Areas & Weekly Availability --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] border-b border-slate-100 pb-3 mb-4">D. Service Areas ({{ $profile->serviceAreas->count() }})</h2>
            @if ($profile->serviceAreas->isEmpty())
                <p class="text-xs text-slate-500">No service areas configured.</p>
            @else
                <div class="space-y-2">
                    @foreach ($profile->serviceAreas as $area)
                        <div class="flex items-center justify-between rounded-xl bg-[#F4F7FB] border border-slate-200 px-3.5 py-2.5 text-xs">
                            <div>
                                <p class="font-semibold text-[#092D55]">
                                    {{ $area->name }}
                                    @if ($area->pivot?->is_primary)
                                        <span class="ml-1.5 rounded-full bg-[#FFF4E8] text-[#FF7900] px-2 py-0.5 text-[10px] font-bold">Primary</span>
                                    @endif
                                </p>
                                <p class="text-slate-500 mt-0.5">
                                    {{ $area->city?->name ?? '—' }}@if($area->city?->state), {{ $area->city->state }}@endif
                                    &bull; PIN: <span class="font-mono font-semibold text-slate-700">{{ $area->pincode }}</span>
                                </p>
                            </div>
                            <span class="rounded-lg bg-white border border-slate-200 px-2.5 py-1 font-semibold text-slate-700">
                                {{ (int) ($area->pivot?->radius_km ?? 10) }} km radius
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] border-b border-slate-100 pb-3 mb-4">E. Weekly Availability</h2>
            @if ($profile->availabilities->isEmpty())
                <p class="text-xs text-slate-500">No weekly availability slots configured.</p>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                    @foreach ($profile->availabilities->sortBy('day_of_week') as $slot)
                        <div class="flex items-center justify-between rounded-xl border px-3 py-2 {{ $slot->is_active ? 'bg-emerald-50/50 border-emerald-200' : 'bg-slate-50 border-slate-200 opacity-60' }}">
                            <span class="font-semibold text-slate-800">{{ $dayNames[(int) $slot->day_of_week] ?? 'Day ' . $slot->day_of_week }}</span>
                            @if ($slot->is_active)
                                <span class="font-mono text-emerald-700">{{ substr((string) $slot->start_time, 0, 5) }} - {{ substr((string) $slot->end_time, 0, 5) }}</span>
                            @else
                                <span class="text-slate-500">Unavailable</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Section F & G: KYC Verification & Bank Verification --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-4">F. KYC Documents (Private Storage)</h2>

                @if ($profile->documents->count() === 0)
                    <div class="rounded-xl bg-[#F4F7FB] p-6 text-center text-xs text-slate-600">
                        No KYC documents uploaded yet.
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($profile->documents as $doc)
                            <div class="rounded-xl bg-[#F4F7FB] border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-[#092D55]">
                                        {{ strtoupper(str_replace('_', ' ', $doc->document_type)) }}
                                        @if ($doc->document_number_masked)
                                            <span class="font-mono text-xs text-slate-600 ml-2">({{ $doc->document_number_masked }})</span>
                                        @endif
                                    </p>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        {{ $doc->original_name }} &bull; {{ $doc->mime_type }} &bull; {{ number_format($doc->file_size / 1024, 1) }} KB
                                    </p>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        Status: <strong class="{{ $doc->status === 'verified' ? 'text-emerald-700' : ($doc->status === 'rejected' ? 'text-rose-700' : 'text-amber-700') }}">{{ ucfirst($doc->status) }}</strong>
                                        @if ($doc->reviewer)
                                            &bull; Reviewed by {{ $doc->reviewer->name }}
                                        @endif
                                        @if ($doc->reviewed_at)
                                            &bull; {{ $doc->reviewed_at->timezone('Asia/Kolkata')->format('d/m/Y h:i A') }}
                                        @endif
                                    </p>
                                    @if ($doc->rejection_reason)
                                        <p class="text-[11px] text-rose-700 mt-1">Reason: {{ $doc->rejection_reason }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    <a href="{{ route('admin.kyc.document', ['document' => $doc->id, 'preview' => 1]) }}" target="_blank"
                                       class="rounded-lg border border-[#092D55]/30 bg-white px-3 py-1.5 text-xs font-semibold text-[#092D55] hover:bg-slate-50">
                                        Preview
                                    </a>
                                    <a href="{{ route('admin.kyc.document', ['document' => $doc->id, 'download' => 1]) }}"
                                       class="rounded-lg bg-[#092D55] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#072240]">
                                        Download
                                    </a>
                                    <button type="button" wire:click="verifyDocument({{ $doc->id }})"
                                            class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white cursor-pointer">
                                        Verify
                                    </button>
                                    <input type="text" wire:model="docRejectionReasons.{{ $doc->id }}" placeholder="Reject reason" class="w-28 rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs" />
                                    <button type="button" wire:click="rejectDocument({{ $doc->id }})"
                                            class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white cursor-pointer">
                                        Reject
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Upload / Resubmit KYC Document --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-3">Upload / Resubmit KYC Document</h2>
                <form wire:submit="uploadDocument" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Document Type</label>
                        <select wire:model="documentType" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @foreach ($documentTypes as $type)
                                <option value="{{ $type }}">{{ strtoupper(str_replace('_', ' ', $type)) }}</option>
                            @endforeach
                        </select>
                        @error('documentType') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Document Number (Masked)</label>
                        <input type="text" wire:model="documentNumber" placeholder="Optional (stored masked)"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">File (JPG/PNG/PDF, max 5MB)</label>
                        <input type="file" wire:model="documentFile" class="w-full text-xs text-slate-600">
                        @error('documentFile') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-3 flex justify-end">
                        <button type="submit" wire:loading.attr="disabled"
                                class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">
                            Upload Secure Document
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Right Column: Bank Verification, Suspension & Verification History --}}
        <div class="space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-2.5 text-xs">
                <h2 class="text-base font-bold text-[#092D55] border-b border-slate-100 pb-2.5">G. Bank Account Verification</h2>
                @if ($profile->bankAccount)
                    <p><span class="text-slate-500">Account Holder:</span> <strong>{{ $profile->bankAccount->account_holder_name }}</strong></p>
                    <p><span class="text-slate-500">Bank Name:</span> <strong>{{ $profile->bankAccount->bank_name }}</strong></p>
                    <p><span class="text-slate-500">Account (Masked):</span> <strong class="font-mono">{{ $profile->bankAccount->account_number_masked }}</strong></p>
                    <p><span class="text-slate-500">IFSC Code:</span> <strong class="font-mono">{{ $profile->bankAccount->ifsc_code }}</strong></p>
                    @if ($profile->bankAccount->upi_id)
                        <p><span class="text-slate-500">UPI ID:</span> <strong class="font-mono">{{ $profile->bankAccount->upi_id }}</strong></p>
                    @endif
                    <p><span class="text-slate-500">Status:</span> <strong class="{{ $profile->bankAccount->is_verified ? 'text-emerald-700' : 'text-amber-700' }}">{{ $profile->bankAccount->is_verified ? 'Verified' : 'Pending Verification' }}</strong></p>
                    <div class="flex flex-wrap gap-2 pt-2">
                        @if (! $profile->bankAccount->is_verified)
                            <button type="button" wire:click="verifyBankAccount" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white cursor-pointer">Verify Bank</button>
                        @endif
                        <input type="text" wire:model="bankRejectionReason" placeholder="Bank rejection reason" class="flex-1 min-w-[120px] rounded-lg border border-slate-300 px-2 py-1 text-xs" />
                        <button type="button" wire:click="rejectBankAccount" class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white cursor-pointer">Reject Bank</button>
                    </div>
                @else
                    <p class="text-slate-500">No bank account submitted yet.</p>
                @endif
            </div>

            @if ($appStatus !== \App\Enums\PartnerApplicationStatus::Suspended)
                <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-3">
                    <h2 class="text-base font-bold text-[#092D55]">Suspend Partner</h2>
                    <input type="text" wire:model="suspensionReason" placeholder="Suspension reason (required)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
                    <button type="button" wire:click="suspendPartner" class="w-full rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white cursor-pointer">Suspend Partner</button>
                </div>
            @endif

            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-3">Verification History</h2>
                @if ($profile->verificationLogs->count() === 0)
                    <p class="text-xs text-slate-500">No verification transitions recorded yet.</p>
                @else
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($profile->verificationLogs as $log)
                            <li class="py-2.5">
                                <p class="font-semibold text-slate-900">{{ ucfirst($log->from_status ?? 'new') }} &rarr; {{ ucfirst($log->to_status) }}</p>
                                <p class="text-slate-600 mt-0.5">{{ $log->reason ?? '—' }}</p>
                                <p class="text-slate-400 mt-0.5">
                                    {{ $log->actor?->name ?? 'System' }} &bull; {{ $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    {{-- Sticky Bottom Action Bar --}}
    <div class="fixed bottom-0 inset-x-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur px-4 sm:px-8 py-3 shadow-lg">
        <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs text-slate-600">
                <strong class="text-[#092D55]">{{ $profile->user?->name ?? 'Mistri' }}</strong>
                <span class="mx-1.5">&bull;</span>
                Status: <strong>{{ $appStatus->label() }}</strong>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($appStatus !== \App\Enums\PartnerApplicationStatus::Approved)
                    <button type="button" wire:click="approveApplication"
                            class="rounded-xl bg-[#092D55] px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#072240] cursor-pointer">
                        Approve Partner Application
                    </button>
                    <button type="button" wire:click="openChangesModal"
                            class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2 text-xs sm:text-sm font-semibold text-amber-800 hover:bg-amber-100 cursor-pointer">
                        Request Changes
                    </button>
                    @if ($vVal !== 'rejected')
                        <button type="button" wire:click="openRejectModal"
                                class="rounded-xl bg-rose-600 px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                            Reject KYC
                        </button>
                    @endif
                @endif
            </div>
        </div>
    </div>

    {{-- Request Changes Modal --}}
    @if ($showChangesModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Return Application for Correction</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="requestChanges" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Section Requiring Update</label>
                        <select wire:model="correctionSection" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="Personal Profile">Personal Profile</option>
                            <option value="Services & Pricing">Services &amp; Pricing</option>
                            <option value="Service Areas">Service Areas</option>
                            <option value="Availability">Availability</option>
                            <option value="KYC Documents">KYC Documents</option>
                            <option value="Bank Account">Bank Account</option>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Instructions for Partner</label>
                        <textarea wire:model="correctionReason" rows="3" required
                                  placeholder="Explain what the Partner needs to fix before resubmitting..."
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none"></textarea>
                        @error('correctionReason') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end gap-3">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Send Back for Correction</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Reject Modal --}}
    @if ($showRejectModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Reject KYC Application</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="rejectKyc" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Mandatory Rejection Reason</label>
                        <textarea wire:model="rejectionReason" rows="3" required
                                  placeholder="Explain why the KYC documents were rejected..."
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none"></textarea>
                        @error('rejectionReason') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end gap-3">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">Confirm Rejection</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
