<div class="space-y-6">
    @php
        $profile = $mistri->mistriProfile;
    @endphp

    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <a href="{{ route('admin.mistris.archived') }}" class="hover:text-[#092D55]">Archived Mistris</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">{{ $profile?->provider_code ?? $mistri->name }}</span>
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold text-[#092D55]">{{ $mistri->name }}</h1>
                <span class="rounded-full border border-slate-300 bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">Archived</span>
                <span class="text-xs text-slate-500">Archived on {{ $mistri->deleted_at?->timezone('Asia/Kolkata')->format('d/m/Y h:i A') ?? '—' }}</span>
            </div>
            <p class="mt-1.5 text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-1.5 inline-block">
                Archive Reason: {{ $archive_reason }}
            </p>
        </div>

        <button type="button" wire:click="openRestoreModal"
                class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 cursor-pointer shrink-0">
            Restore Mistri
        </button>
    </div>

    @if ($flashError)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $flashError }}</div>
    @endif

    {{-- Personal, Professional & Masked Bank --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2 text-xs">
            <h2 class="text-sm font-bold text-[#092D55] border-b border-slate-100 pb-2">Personal &amp; Professional</h2>
            <p><span class="text-slate-500">Phone:</span> <strong class="font-mono">{{ $mistri->phone }}</strong></p>
            <p><span class="text-slate-500">Email:</span> <strong>{{ $mistri->email ?? '—' }}</strong></p>
            <p><span class="text-slate-500">DOB:</span> <strong>{{ $profile?->dob?->format('d/m/Y') ?? '—' }}</strong></p>
            <p><span class="text-slate-500">Experience:</span> <strong>{{ (int) ($profile?->experience_years ?? 0) }} yrs</strong></p>
            <p><span class="text-slate-500">Previous KYC Status:</span> <strong>{{ ucfirst($profile?->verification_status?->value ?? 'pending') }}</strong></p>
            <p><span class="text-slate-500">Bio:</span> <strong>{{ $profile?->bio ?: '—' }}</strong></p>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2 text-xs">
            <h2 class="text-sm font-bold text-[#092D55] border-b border-slate-100 pb-2">Categories, Skills &amp; Areas</h2>
            <p><span class="text-slate-500">Categories:</span> <strong>{{ $profile?->categories?->pluck('name')->implode(', ') ?: 'None' }}</strong></p>
            <p><span class="text-slate-500">Skills:</span> <strong>{{ $profile?->skills?->pluck('name')->implode(', ') ?: 'None' }}</strong></p>
            <p><span class="text-slate-500">Service Prices:</span> <strong>{{ $profile?->servicePrices?->count() ?? 0 }} configured</strong></p>
            <p><span class="text-slate-500">Service Areas:</span>
                <strong>{{ $profile?->serviceAreas?->map(fn ($a) => $a->name.' ('.$a->city?->name.' '.$a->pincode.')')->implode(', ') ?: 'None' }}</strong>
            </p>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2 text-xs">
            <h2 class="text-sm font-bold text-[#092D55] border-b border-slate-100 pb-2">Bank &amp; KYC Documents</h2>
            @if ($profile?->bankAccount)
                <p><span class="text-slate-500">Bank:</span> <strong>{{ $profile->bankAccount->bank_name }}</strong></p>
                <p><span class="text-slate-500">Account (Masked):</span> <strong class="font-mono">{{ $profile->bankAccount->account_number_masked }}</strong></p>
                <p><span class="text-slate-500">IFSC:</span> <strong class="font-mono">{{ $profile->bankAccount->ifsc_code }}</strong></p>
            @else
                <p class="text-slate-500">No bank account on record.</p>
            @endif
            <div class="pt-2 border-t border-slate-100">
                <p class="font-semibold text-[#092D55] mb-1">KYC Documents ({{ $profile?->documents?->count() ?? 0 }})</p>
                @forelse ($profile?->documents ?? [] as $doc)
                    <div class="flex items-center justify-between py-1">
                        <span>{{ strtoupper(str_replace('_', ' ', $doc->document_type)) }} ({{ ucfirst($doc->status) }})</span>
                        <a href="{{ route('admin.kyc.document', ['document' => $doc->id, 'preview' => 1]) }}" target="_blank" class="text-[#092D55] underline">View</a>
                    </div>
                @empty
                    <p class="text-slate-500">No KYC documents.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Bookings (including soft-deleted) & Financial History --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
            <h2 class="text-sm font-bold text-[#092D55] mb-3">Booking History ({{ $bookings->count() }})</h2>
            @if ($bookings->isEmpty())
                <p class="text-xs text-slate-500">No bookings recorded.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-200 text-slate-500">
                            <tr>
                                <th class="py-2 pr-3">Booking #</th>
                                <th class="py-2 pr-3">Service</th>
                                <th class="py-2 pr-3">Total</th>
                                <th class="py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($bookings as $bk)
                                <tr>
                                    <td class="py-2 pr-3 font-mono font-semibold">{{ $bk->booking_number }}</td>
                                    <td class="py-2 pr-3">{{ $bk->service_name_snapshot }}</td>
                                    <td class="py-2 pr-3 font-mono">₹{{ number_format((float) $bk->estimated_total_snapshot, 2) }}</td>
                                    <td class="py-2">
                                        {{ ucfirst((string) $bk->status) }}
                                        @if ($bk->deleted_at)
                                            <span class="ml-1 text-[10px] text-rose-600">(Soft-Deleted)</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-4">
            <div>
                <h2 class="text-sm font-bold text-[#092D55] mb-2">Earnings &amp; Commission History ({{ $earnings->count() }})</h2>
                @forelse ($earnings as $earn)
                    <div class="flex justify-between text-xs py-1 border-b border-slate-100">
                        <span>Gross ₹{{ number_format((float) $earn->gross_amount, 2) }} &bull; Comm ₹{{ number_format((float) $earn->commission_amount, 2) }}</span>
                        <span class="font-semibold text-emerald-700">Net ₹{{ number_format((float) $earn->net_amount, 2) }} ({{ ucfirst($earn->status) }})</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No earnings recorded.</p>
                @endforelse
            </div>

            <div>
                <h2 class="text-sm font-bold text-[#092D55] mb-2">Payout History ({{ $payouts->count() }})</h2>
                @forelse ($payouts as $po)
                    <div class="flex justify-between text-xs py-1 border-b border-slate-100">
                        <span class="font-mono">{{ $po->payout_number }}</span>
                        <span class="font-semibold">₹{{ number_format((float) $po->amount, 2) }} ({{ ucfirst($po->status) }})</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No payouts recorded.</p>
                @endforelse
            </div>

            <div>
                <h2 class="text-sm font-bold text-[#092D55] mb-2">Archive &amp; Restore Audit History</h2>
                @forelse ($audit_logs as $log)
                    <div class="text-xs py-1 border-b border-slate-100">
                        <p class="font-semibold text-slate-800">{{ $log->summary }}</p>
                        <p class="text-slate-400">{{ $log->actor?->name ?? 'System' }} &bull; {{ $log->created_at?->timezone('Asia/Kolkata')->format('d/m/Y h:i A') }}</p>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No archive audit entries recorded.</p>
                @endforelse
            </div>
        </div>
    </div>

    @if ($showRestoreModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Restore Archived Mistri</h3>
                <p class="text-sm text-slate-600">Restore <strong class="text-slate-900">{{ $mistri->name }}</strong>? The account will remain unavailable and require Admin re-verification before accepting new bookings.</p>
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Restore Note (Optional)</label>
                    <input type="text" wire:model="restoreReason" placeholder="e.g., Re-activated for verification" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeRestore" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 cursor-pointer">Confirm Restore</button>
                </div>
            </div>
        </div>
    @endif
</div>
