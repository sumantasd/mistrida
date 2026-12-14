<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a> /
            <span class="text-[#092D55] font-semibold">Performance</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Mistri Performance Overview</h1>
        <p class="mt-1 text-sm text-slate-600">Real database metrics only. Booking &amp; Review breakdown unlocks when Phases 6 &amp; 7 are implemented.</p>
    </div>

    @if (! $availability['bookings_available'] || ! $availability['reviews_available'])
        <div class="rounded-xl border border-[#FDE4C8] bg-[#FFF4E8] px-4 py-3 text-xs text-[#092D55]">
            <span class="font-semibold">Module Dependency Notice:</span>
            Detailed booking counts (total/completed/cancelled/rejected) and review history are
            <span class="font-semibold">Available after Booking/Review module implementation</span>.
        </div>
    @endif

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 bg-[#F4F7FB] border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by Mistri name or ID..." class="sm:col-span-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
            <select wire:model.live="sortBy" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="total_jobs_completed">Sort by Completed Jobs</option>
                <option value="avg_rating">Sort by Rating</option>
                <option value="completion_rate">Sort by Completion Rate</option>
                <option value="total_reviews">Sort by Reviews</option>
            </select>
        </div>

        @if ($mistris->count() === 0)
            <div class="p-8 text-center text-sm text-slate-500">No Mistris registered yet.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Mistri</th>
                            <th class="px-5 py-3 font-semibold">Completed Jobs</th>
                            <th class="px-5 py-3 font-semibold">Avg Rating</th>
                            <th class="px-5 py-3 font-semibold">Reviews</th>
                            <th class="px-5 py-3 font-semibold">Completion Rate</th>
                            <th class="px-5 py-3 font-semibold">Live Bookings</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($mistris as $mp)
                            <tr>
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.mistris.show', $mp->user_id) }}" class="font-semibold text-[#092D55] hover:underline">
                                        {{ $mp->user?->name ?? 'Unknown' }}
                                    </a>
                                    <p class="font-mono text-xs text-slate-500">{{ $mp->provider_code }}</p>
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format($mp->total_jobs_completed) }}</td>
                                <td class="px-5 py-3 font-semibold text-[#FF7900]">{{ number_format((float) $mp->avg_rating, 2) }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format($mp->total_reviews) }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ number_format((float) $mp->completion_rate, 1) }}%</td>
                                <td class="px-5 py-3 text-xs text-slate-500">
                                    {{ $availability['bookings_available'] ? 'Active' : 'Available after Booking/Review module implementation' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($mistris->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">{{ $mistris->links() }}</div>
            @endif
        @endif
    </div>
</div>
