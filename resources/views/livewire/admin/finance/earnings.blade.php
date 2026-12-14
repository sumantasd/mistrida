<div class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by Mistri name or Booking #..."
            class="w-72 rounded-lg border-slate-300 text-sm" />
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
                        <th class="px-4 py-3 text-left">Calculated At</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($earnings as $earning)
                        <tr>
                            <td class="px-4 py-3 font-medium text-[#092D55]">{{ $earning->booking?->booking_number ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $earning->mistri?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">₹{{ number_format((float) $earning->gross_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right text-amber-700">
                                ₹{{ number_format((float) $earning->commission_amount, 2) }}
                                <span class="text-xs text-slate-400">({{ $earning->commission_type_snapshot }}: {{ $earning->commission_rate_snapshot }})</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700">₹{{ number_format((float) $earning->net_amount, 2) }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $earning->calculated_at?->format('d M Y, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">No Mistri earnings recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $earnings->links() }}</div>
    </div>
</div>
