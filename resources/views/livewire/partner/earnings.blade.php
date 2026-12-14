<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Earnings &amp; Commissions</h1>
            <p class="text-xs sm:text-sm text-slate-600">Recorded booking amounts, platform commissions, and net earnings.</p>
        </div>
        <a href="{{ route('partner.payouts') }}" class="rounded-[12px] bg-[#FF6B00] px-4 py-2 text-xs font-bold text-white">Payouts &rarr;</a>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            ['Gross Earnings', '₹'.number_format((float) ($balance['total_gross_earned'] ?? 0), 2)],
            ['Commission Deducted', '₹'.number_format((float) ($balance['total_commission'] ?? 0), 2)],
            ['Net Earned', '₹'.number_format((float) ($balance['total_net_earned'] ?? 0), 2)],
            ['Available Balance', '₹'.number_format((float) ($balance['available_balance'] ?? 0), 2)],
        ] as [$label, $val])
            <div class="rounded-[16px] bg-white border border-slate-200 p-4 shadow-xs">
                <p class="text-[11px] font-semibold text-slate-500 uppercase">{{ $label }}</p>
                <p class="mt-1 text-lg sm:text-xl font-extrabold text-[#0A2540]">{{ $val }}</p>
            </div>
        @endforeach
    </div>

    <div class="rounded-[16px] bg-white border border-slate-200 overflow-x-auto shadow-xs">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Booking</th>
                    <th class="px-4 py-3">Gross</th>
                    <th class="px-4 py-3">Commission</th>
                    <th class="px-4 py-3">Net</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($earnings as $row)
                    <tr>
                        <td class="px-4 py-3 font-bold text-[#0A2540]">{{ $row->booking?->booking_number ?? '#'.$row->booking_id }} <div class="text-[11px] font-normal text-slate-500">{{ $row->booking?->service_name_snapshot }}</div></td>
                        <td class="px-4 py-3">&#8377;{{ number_format((float) $row->gross_amount, 2) }}</td>
                        <td class="px-4 py-3 text-rose-700">&#8377;{{ number_format((float) $row->commission_amount, 2) }}</td>
                        <td class="px-4 py-3 font-bold text-emerald-700">&#8377;{{ number_format((float) $row->net_amount, 2) }}</td>
                        <td class="px-4 py-3">{{ ucfirst($row->status?->value ?? $row->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No earnings recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4 border-t border-slate-100">{{ $earnings->links() }}</div>
    </div>
</div>
