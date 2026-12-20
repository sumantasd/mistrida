<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">Mistris (Service Providers)</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold tracking-tight text-[#092D55]">Mistri Management</h1>
            <p class="mt-1 text-sm text-slate-600">Inspect Mistri partners, verification statuses, and account status.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('admin.mistris.archived') }}"
               class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-[#092D55] hover:bg-slate-50 transition-colors">
                Archived Mistris
            </a>
            @if (auth()->user()->can('mistris.verify'))
                <a href="{{ route('admin.kyc.index') }}"
                   class="inline-flex items-center justify-center rounded-xl bg-[#FF7900] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e56d00] transition-colors">
                    KYC Verification Queue
                </a>
            @endif
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between">
            <span>{{ $flashSuccess }}</span>
            <button type="button" wire:click="$set('flashSuccess', null)" class="text-xs font-semibold text-emerald-700 cursor-pointer">Dismiss</button>
        </div>
    @endif
    @if ($flashError ?? null)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $flashError }}</div>
    @endif

    {{-- Search & Filters --}}
    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 sm:p-5">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div class="sm:col-span-2">
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search by name, phone, email, or Mistri ID..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
            </div>
            <div>
                <select wire:model.live="verificationFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                    <option value="">All Verification</option>
                    @foreach ($verificationStatuses as $vStatus)
                        <option value="{{ $vStatus->value }}">{{ ucfirst($vStatus->value) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <select wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                    <option value="">All Account Status</option>
                    @foreach ($accountStatuses as $aStatus)
                        <option value="{{ $aStatus->value }}">{{ ucfirst($aStatus->value) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div wire:loading.flex wire:target="search,verificationFilter,statusFilter,gotoPage,nextPage,previousPage"
             class="px-5 py-2 bg-[#092D55]/5 border-b border-slate-200 text-xs font-medium text-[#092D55]">
            Loading Mistris...
        </div>

        @if ($mistris->count() === 0)
            <div class="p-10 text-center">
                <p class="text-base font-semibold text-[#092D55]">No Mistris found</p>
                <p class="mt-1 text-sm text-slate-500">Adjust your search or filters.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Mistri / ID</th>
                            <th class="px-5 py-3 font-semibold">Phone</th>
                            <th class="px-5 py-3 font-semibold">Verification</th>
                            <th class="px-5 py-3 font-semibold">Account</th>
                            <th class="px-5 py-3 font-semibold">Area</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($mistris as $mistri)
                            @php
                                $profile = $mistri->mistriProfile;
                                $vVal = $profile?->verification_status?->value ?? 'pending';
                                $aVal = $mistri->status?->value ?? 'inactive';
                                $vBadge = match ($vVal) {
                                    'verified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'suspended' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-[#FFF4E8] text-[#FF7900] border-[#FDE4C8]',
                                };
                                $aBadge = match ($aVal) {
                                    'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'suspended' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-slate-100 text-slate-600 border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $mistri->name }}</p>
                                    <p class="font-mono text-xs text-[#092D55]">{{ $profile?->provider_code ?? '—' }}</p>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-700">{{ $mistri->phone }}</td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $vBadge }}">
                                        {{ ucfirst($vVal) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $aBadge }}">
                                        {{ ucfirst($aVal) }}
                                    </span>
                                </td>
                                @php
                                    $primaryArea = $profile?->serviceAreas?->firstWhere('pivot.is_primary', true) ?? $profile?->serviceAreas?->first();
                                    $areaDisplay = $primaryArea
                                        ? trim(implode(', ', array_filter([
                                            $primaryArea->name,
                                            $primaryArea->city?->name,
                                            $primaryArea->city?->district,
                                            $primaryArea->city?->state,
                                            $primaryArea->pincode ? 'PIN ' . $primaryArea->pincode : null,
                                        ])))
                                        : ($profile?->service_area_summary ?: trim(implode(', ', array_filter([$profile?->city, $profile?->state]))) ?: '—');
                                @endphp
                                <td class="px-5 py-3.5 text-xs text-slate-600">{{ $areaDisplay }}</td>
                                <td class="px-5 py-3.5 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('admin.mistris.show', $mistri->id) }}"
                                       class="inline-flex rounded-lg border border-[#092D55]/25 px-2.5 py-1 text-xs font-medium text-[#092D55] hover:bg-[#092D55]/5">
                                        View
                                    </a>
                                    @if ($profile && auth()->user()->can('mistris.verify'))
                                        <a href="{{ route('admin.kyc.show', $profile->id) }}"
                                           class="inline-flex rounded-lg border border-[#FF7900]/40 px-2.5 py-1 text-xs font-medium text-[#FF7900] hover:bg-[#FFF4E8]">
                                            KYC
                                        </a>
                                    @endif
                                    @if ($aVal !== 'active')
                                        <button type="button" wire:click="confirmStatusChange({{ $mistri->id }}, 'active')"
                                                class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700 cursor-pointer">
                                            Activate
                                        </button>
                                    @else
                                        <button type="button" wire:click="confirmStatusChange({{ $mistri->id }}, 'suspended')"
                                                class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-700 cursor-pointer">
                                            Suspend
                                        </button>
                                    @endif
                                    <button type="button" wire:click="confirmDeleteMistri({{ $mistri->id }})"
                                            class="rounded-lg border border-rose-300 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100 cursor-pointer">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($mistris->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">
                    {{ $mistris->links() }}
                </div>
            @endif
        @endif
    </div>

    @if ($showStatusConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Confirm Mistri Status Change</h3>
                <p class="text-sm text-slate-600">
                    Change <span class="font-semibold text-slate-900">{{ $statusTargetName }}</span> to
                    <span class="font-semibold text-slate-900">{{ ucfirst($statusTargetValue) }}</span>?
                </p>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeStatusChange" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Confirm</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showDeleteConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-rose-700">
                    {{ ($deleteDependencies['has_history'] ?? false) ? 'Archive Mistri Account' : 'Delete Demo / Clean Mistri' }}
                </h3>
                <p class="text-sm text-slate-600">
                    Target: <strong class="text-slate-900">{{ $deleteTargetName }}</strong>
                </p>
                @if ($deleteDependencies['has_history'] ?? false)
                    <div class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900 space-y-1">
                        <p class="font-bold">Historical records detected:</p>
                        <p>Bookings: {{ $deleteDependencies['bookings'] ?? 0 }} &bull; Earnings: {{ $deleteDependencies['earnings'] ?? 0 }} &bull; Payouts: {{ $deleteDependencies['payouts'] ?? 0 }} &bull; KYC Docs: {{ $deleteDependencies['documents'] ?? 0 }}@if(($deleteDependencies['other_refs'] ?? 0) > 0) &bull; Other Protected Records: {{ $deleteDependencies['other_refs'] }}@endif</p>
                        <p>This account will be safely <strong>archived</strong> instead of permanently deleted so financial and audit history remain intact.</p>
                    </div>
                @else
                    <div class="rounded-xl bg-rose-50 border border-rose-200 p-3 text-xs text-rose-900">
                        No historical bookings, payouts, or KYC records exist. Confirming will permanently delete this demo/test Mistri account.
                    </div>
                @endif
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Mandatory Reason</label>
                    <input type="text" wire:model="deleteReason" placeholder="e.g., Demo test account cleanup" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @error('deleteReason') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeDeleteMistri" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                        {{ ($deleteDependencies['has_history'] ?? false) ? 'Confirm Archive' : 'Confirm Permanent Delete' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
