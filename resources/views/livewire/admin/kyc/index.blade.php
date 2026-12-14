<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">KYC Verification</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold tracking-tight text-[#092D55]">Mistri KYC Verification</h1>
            <p class="mt-1 text-sm text-slate-600">Review private KYC documents, approve verified Mistris, or reject with reason.</p>
        </div>
    </div>

    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 sm:p-5">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search by Mistri name, Mistri ID, or phone..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
            </div>
            <div>
                <select wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                    <option value="">All KYC Statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}">{{ ucfirst($st->value) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($applications->count() === 0)
            <div class="p-10 text-center">
                <p class="text-base font-semibold text-[#092D55]">No KYC applications found</p>
                <p class="mt-1 text-sm text-slate-500">Adjust your search or status filter.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Mistri / ID</th>
                            <th class="px-5 py-3 font-semibold">Phone</th>
                            <th class="px-5 py-3 font-semibold">Documents</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold">Reviewed By</th>
                            <th class="px-5 py-3 font-semibold text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($applications as $app)
                            @php
                                $vVal = $app->verification_status?->value ?? 'pending';
                                $vBadge = match ($vVal) {
                                    'verified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-[#FFF4E8] text-[#FF7900] border-[#FDE4C8]',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $app->user?->name ?? 'Unknown' }}</p>
                                    <p class="font-mono text-xs text-[#092D55]">{{ $app->provider_code }}</p>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-700">{{ $app->user?->phone ?? '—' }}</td>
                                <td class="px-5 py-3.5 text-xs text-slate-700">{{ $app->documents_count }} file(s)</td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $vBadge }}">
                                        {{ ucfirst($vVal) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-500">{{ $app->verifiedBy?->name ?? '—' }}</td>
                                <td class="px-5 py-3.5 text-right">
                                    <a href="{{ route('admin.kyc.show', $app->id) }}"
                                       class="inline-flex rounded-lg bg-[#092D55] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#072240]">
                                        Review
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($applications->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">
                    {{ $applications->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
