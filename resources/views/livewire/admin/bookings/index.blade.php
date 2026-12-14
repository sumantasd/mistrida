<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <span class="text-[#092D55] font-semibold">Bookings</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Booking Management</h1>
            <p class="mt-1 text-sm text-slate-600">Monitor customer-selected Mistri requests, confirmations, and lifecycle transitions.</p>
        </div>
        @if (auth()->user()->can('bookings.history.view'))
            <a href="{{ route('admin.bookings.assignments') }}" class="rounded-xl bg-[#092D55] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#072240] shrink-0">
                Assignment &amp; History
            </a>
        @endif
    </div>

    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Ref #, Customer, or Mistri..."
               class="sm:col-span-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
        <select wire:model.live="statusFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
            <option value="">All Statuses</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->value }}">{{ $st->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="serviceFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
            <option value="">All Services</option>
            @foreach ($services as $srv)
                <option value="{{ $srv->id }}">{{ $srv->name }}</option>
            @endforeach
        </select>
        <input type="date" wire:model.live="dateFrom" aria-label="Schedule from" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
        <input type="date" wire:model.live="dateTo" aria-label="Schedule to" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($bookings->count() === 0)
            <div class="p-10 text-center text-sm text-slate-500">No bookings match the selected filters.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Ref #</th>
                            <th class="px-5 py-3 font-semibold">Customer</th>
                            <th class="px-5 py-3 font-semibold">Selected Mistri</th>
                            <th class="px-5 py-3 font-semibold">Service &amp; Total</th>
                            <th class="px-5 py-3 font-semibold">Schedule</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($bookings as $bk)
                            @php
                                $st = $bk->status;
                                $badge = match ($st?->value) {
                                    'completed' => 'bg-emerald-50 text-emerald-700',
                                    'confirmed', 'in_progress' => 'bg-sky-50 text-sky-700',
                                    'accepted' => 'bg-[#FFF4E8] text-[#FF7900]',
                                    'rejected', 'cancelled', 'expired' => 'bg-rose-50 text-rose-700',
                                    default => 'bg-amber-50 text-amber-700',
                                };
                            @endphp
                            <tr>
                                <td class="px-5 py-3 font-mono text-xs font-semibold text-[#092D55]">{{ $bk->booking_number }}</td>
                                <td class="px-5 py-3 text-xs">
                                    <p class="font-semibold text-slate-900">{{ $bk->customer?->name }}</p>
                                </td>
                                <td class="px-5 py-3 text-xs">
                                    <p class="font-semibold text-slate-900">{{ $bk->mistri?->name }}</p>
                                    <p class="font-mono text-[11px] text-slate-500">{{ $bk->mistri?->mistriProfile?->provider_code }}</p>
                                </td>
                                <td class="px-5 py-3 text-xs">
                                    <p class="font-medium text-slate-800">{{ $bk->service_name_snapshot }}</p>
                                    <p class="font-semibold text-[#092D55]">&#8377;{{ number_format((float) $bk->estimated_total_snapshot, 2) }}</p>
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-600">
                                    {{ $bk->scheduled_date?->format('d M Y') }} {{ $bk->scheduled_time }}
                                </td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badge }}">{{ $st?->label() }}</span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <a href="{{ route('admin.bookings.show', $bk->id) }}" class="rounded-lg bg-[#092D55] px-3 py-1.5 text-xs font-semibold text-white">Details</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($bookings->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">{{ $bookings->links() }}</div>
            @endif
        @endif
    </div>
</div>
