<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">Archived Mistris</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold tracking-tight text-[#092D55]">Archived Mistris</h1>
            <p class="mt-1 text-sm text-slate-600">Soft-deleted Mistri accounts preserved with full booking, financial, and KYC history.</p>
        </div>

        <a href="{{ route('admin.mistris.index') }}"
           class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-[#092D55] hover:bg-slate-50 transition-colors shrink-0">
            &larr; Active &amp; Suspended Mistris
        </a>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between">
            <span>{{ $flashSuccess }}</span>
            <button type="button" wire:click="$set('flashSuccess', null)" class="text-xs font-semibold text-emerald-700 cursor-pointer">Dismiss</button>
        </div>
    @endif
    @if ($flashError)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $flashError }}</div>
    @endif

    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 sm:p-5">
        <input type="text"
               wire:model.live.debounce.300ms="search"
               placeholder="Search archived Mistris by name, phone, email, or Mistri ID..."
               class="w-full sm:w-96 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($archivedMistris->count() === 0)
            <div class="p-10 text-center">
                <p class="text-base font-semibold text-[#092D55]">No archived Mistris found</p>
                <p class="mt-1 text-sm text-slate-500">Only soft-deleted Mistri accounts appear here.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Mistri / ID</th>
                            <th class="px-5 py-3 font-semibold">Phone</th>
                            <th class="px-5 py-3 font-semibold">Archived Date</th>
                            <th class="px-5 py-3 font-semibold">Archive Reason</th>
                            <th class="px-5 py-3 font-semibold">Previous Status</th>
                            <th class="px-5 py-3 font-semibold">Bookings</th>
                            <th class="px-5 py-3 font-semibold">Earnings / Payouts</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($archivedMistris as $mistri)
                            @php
                                $profile = $mistri->mistriProfile;
                                $prevStatus = $profile?->verification_status?->value ?? 'pending';
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $mistri->name }}</p>
                                    <p class="font-mono text-xs text-[#092D55]">{{ $profile?->provider_code ?? '—' }}</p>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-700">{{ $mistri->phone }}</td>
                                <td class="px-5 py-3.5 text-xs text-slate-600">
                                    {{ $mistri->deleted_at?->timezone('Asia/Kolkata')->format('d/m/Y h:i A') ?? '—' }}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-700 max-w-xs truncate" title="{{ $mistri->archive_reason }}">
                                    {{ $mistri->archive_reason ?? '—' }}
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                        {{ ucfirst($prevStatus) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs font-semibold text-[#092D55]">
                                    {{ (int) ($mistri->booking_count ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-700">
                                    <span class="font-semibold">₹{{ number_format((float) ($mistri->earnings_total ?? 0), 2) }}</span>
                                    <span class="text-slate-400 mx-1">/</span>
                                    <span>₹{{ number_format((float) ($mistri->payouts_total ?? 0), 2) }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('admin.mistris.archived.show', $mistri->id) }}"
                                       class="inline-flex rounded-lg border border-[#092D55]/25 px-2.5 py-1 text-xs font-medium text-[#092D55] hover:bg-[#092D55]/5">
                                        Inspect
                                    </a>
                                    <button type="button" wire:click="confirmRestore({{ $mistri->id }}, @js($mistri->name))"
                                            class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700 cursor-pointer">
                                        Restore
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($archivedMistris->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">
                    {{ $archivedMistris->links() }}
                </div>
            @endif
        @endif
    </div>

    @if ($showRestoreModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Restore Archived Mistri</h3>
                <p class="text-sm text-slate-600">
                    Restore <strong class="text-slate-900">{{ $restoreTargetName }}</strong>?
                </p>
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900">
                    The restored Mistri will remain <strong>unavailable</strong> and <strong>pending Admin verification</strong> until approved through the standard KYC/Application workflow. All booking and financial history will be preserved.
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Restore Note (Optional)</label>
                    <input type="text" wire:model="restoreReason" placeholder="e.g., Re-activated upon Mistri request" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeRestore" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 cursor-pointer">Confirm Restore</button>
                </div>
            </div>
        </div>
    @endif
</div>
