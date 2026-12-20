<div class="space-y-6">
    {{-- Separated Marketplace & Wallet Financial Summary --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3.5">
        @foreach ([
            ['Completed Service Value', $summary['completed_service_value'], 'text-[#092D55]'],
            ['Customer Direct Collection', $summary['customer_direct_collection'], 'text-emerald-700'],
            ['Platform Commission Generated', $summary['commission_generated'], 'text-[#092D55]'],
            ['Platform Commission Collected', $summary['commission_collected'], 'text-emerald-700'],
            ['Outstanding Commission', $summary['outstanding_commission'], 'text-rose-700'],
            ['Partner Wallet Balances', $summary['partner_wallet_balances'], 'text-[#092D55]'],
            ['Wallet Recharges', $summary['wallet_recharges'], 'text-[#092D55]'],
            ['Admin Wallet Adjustments', $summary['admin_wallet_adjustments'], 'text-indigo-700'],
            ['Legacy Historical Payouts', $summary['legacy_historical_payouts'], 'text-slate-600'],
        ] as [$label, $amount, $color])
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">{{ $label }}</p>
                <p class="mt-1 text-lg font-extrabold {{ $color }}">₹{{ number_format((float) $amount, 2) }}</p>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by Mistri name or Booking #..."
            class="w-72 rounded-lg border-slate-300 text-sm" />
        <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer">
            <input type="checkbox" wire:model.live="showReversed" class="rounded border-slate-300 text-[#092D55]" />
            Show reversed / incomplete legacy records
        </label>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Booking #</th>
                        <th class="px-4 py-3 text-left">Mistri</th>
                        <th class="px-4 py-3 text-right">Gross</th>
                        <th class="px-4 py-3 text-right">Commission</th>
                        <th class="px-4 py-3 text-right">Mistri Net</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Calculated At</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($earnings as $earning)
                        <tr class="{{ $earning->status === 'reversed' ? 'bg-rose-50/50 opacity-75' : '' }}">
                            <td class="px-4 py-3 font-medium text-[#092D55]">{{ $earning->booking?->booking_number ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $earning->mistri?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">₹{{ number_format((float) $earning->gross_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right text-amber-700">
                                ₹{{ number_format((float) $earning->commission_amount, 2) }}
                                <span class="text-xs text-slate-400">({{ $earning->commission_type_snapshot }}: {{ $earning->commission_rate_snapshot }})</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700">₹{{ number_format((float) $earning->net_amount, 2) }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $earning->status === 'reversed' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }}">
                                    {{ ucfirst((string) $earning->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $earning->calculated_at?->format('d M Y, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">No Mistri earnings recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $earnings->links() }}</div>
    </div>
</div>
