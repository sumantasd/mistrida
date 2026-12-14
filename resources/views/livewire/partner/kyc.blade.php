<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">KYC &amp; Verification Documents</h1>
        <p class="text-xs sm:text-sm text-slate-600">Documents are stored privately and visible only to you and authorized administrators.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    @if ($profile->verification_status?->value === 'rejected')
        <div class="rounded-[16px] bg-rose-50 border border-rose-200 p-4 text-xs text-rose-800">
            <strong>Rejection Reason:</strong> {{ $profile->kyc_rejection_reason ?: 'Please upload valid, legible KYC documents.' }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <form wire:submit="uploadDocument" class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Upload KYC Document</h2>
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
                <input type="text" wire:model="documentNumber" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">File (JPG, PNG, PDF up to 5MB) *</label>
                <input type="file" wire:model="documentFile" accept=".jpg,.jpeg,.png,.pdf" class="block w-full text-xs text-slate-600" />
                @error('documentFile') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2.5 text-xs font-bold text-white cursor-pointer">
                Upload Document
            </button>
        </form>

        <div class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Submitted Documents</h2>
            @forelse ($profile->documents as $doc)
                <div class="flex items-center justify-between gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50 text-xs">
                    <div class="min-w-0">
                        <p class="font-bold text-[#0A2540] uppercase">{{ str_replace('_', ' ', $doc->document_type) }}</p>
                        <p class="text-slate-500">Status: {{ ucfirst($doc->status) }} @if($doc->document_number_masked) &middot; {{ $doc->document_number_masked }} @endif</p>
                    </div>
                    <a href="{{ route('partner.kyc.document', $doc->id) }}" target="_blank" class="rounded-lg bg-white border border-slate-200 px-3 py-1.5 font-bold text-[#0A2540] hover:border-[#FF6B00] shrink-0">
                        View
                    </a>
                </div>
            @empty
                <p class="text-xs text-slate-500">No KYC documents uploaded yet.</p>
            @endforelse
        </div>
    </div>
</div>
