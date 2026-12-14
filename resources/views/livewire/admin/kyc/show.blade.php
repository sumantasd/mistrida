<div class="space-y-6">
    @php
        $vVal = $profile->verification_status?->value ?? 'pending';
        $vBadge = match ($vVal) {
            'verified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-[#FFF4E8] text-[#FF7900] border-[#FDE4C8]',
        };
    @endphp

    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <a href="{{ route('admin.kyc.index') }}" class="hover:text-[#092D55]">KYC Verification</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">{{ $profile->provider_code }}</span>
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold text-[#092D55]">{{ $profile->user?->name ?? 'Mistri' }}</h1>
                <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $vBadge }}">{{ ucfirst($vVal) }}</span>
            </div>
            @if ($profile->kyc_rejection_reason)
                <p class="mt-2 text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-1.5 inline-block">
                    Rejection Reason: {{ $profile->kyc_rejection_reason }}
                </p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="approveKyc"
                    class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                Approve KYC
            </button>
            <button type="button" wire:click="openRejectModal"
                    class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                Reject KYC
            </button>
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Documents List & Private Upload --}}
        <div class="lg:col-span-2 space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-4">Submitted KYC Documents (Private Storage)</h2>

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
                                    <p class="text-[11px] text-slate-400 mt-0.5">
                                        Status: {{ ucfirst($doc->status) }}
                                        @if ($doc->reviewer)
                                            &bull; Reviewed by {{ $doc->reviewer->name }}
                                        @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a href="{{ route('admin.kyc.document', ['document' => $doc->id, 'preview' => 1]) }}" target="_blank"
                                       class="rounded-lg border border-[#092D55]/30 bg-white px-3 py-1.5 text-xs font-semibold text-[#092D55] hover:bg-slate-50">
                                        Preview
                                    </a>
                                    <a href="{{ route('admin.kyc.document', ['document' => $doc->id, 'download' => 1]) }}"
                                       class="rounded-lg bg-[#092D55] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#072240]">
                                        Download
                                    </a>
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

        {{-- Verification History --}}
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
