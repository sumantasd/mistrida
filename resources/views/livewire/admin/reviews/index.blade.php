<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-2">
        @foreach ([
            'all' => 'All Reviews',
            'pending' => 'Pending Reviews',
            'flagged' => 'Flagged Reviews',
            'analytics' => 'Rating Analytics',
            'history' => 'Moderation History',
        ] as $key => $label)
            <button type="button" wire:click="switchTab('{{ $key }}')"
                    class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === $key ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if (in_array($activeTab, ['all', 'pending', 'flagged'], true))
        <div class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Booking #, customer, Mistri, comment..." class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            @if ($activeTab === 'all')
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 mb-1">Status</label>
                    <select wire:model.live="statusFilter" class="w-full rounded-lg border-slate-300 text-xs">
                        <option value="">All Statuses</option>
                        @foreach (\App\Services\Admin\ReviewManagementService::STATUSES as $st)
                            <option value="{{ $st }}">{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Rating</label>
                <select wire:model.live="ratingFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Ratings</option>
                    @for ($r = 5; $r >= 1; $r--)
                        <option value="{{ $r }}">{{ $r }} Stars</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Service</label>
                <select wire:model.live="serviceFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Services</option>
                    @foreach ($services as $srv)
                        <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <input type="date" wire:model.live="fromDate" aria-label="From date" class="w-full rounded-lg border-slate-300 text-xs" />
                <input type="date" wire:model.live="toDate" aria-label="To date" class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Booking / Service</th>
                            <th class="px-4 py-3 text-left">Customer</th>
                            <th class="px-4 py-3 text-left">Mistri</th>
                            <th class="px-4 py-3 text-left">Rating</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Date</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($reviews as $review)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[#092D55]">{{ $review->booking?->booking_number ?? '—' }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $review->service?->name }}</div>
                                </td>
                                <td class="px-4 py-3">{{ $review->customer?->name ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $review->mistri?->name ?? '—' }}</td>
                                <td class="px-4 py-3 font-bold text-[#FF7900]">&#9733; {{ $review->rating }}/5</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $review->status === 'approved' ? 'bg-emerald-100 text-emerald-700' : ($review->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700') }}">
                                        {{ ucfirst($review->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-500 whitespace-nowrap">{{ $review->created_at?->timezone('Asia/Kolkata')->format('d M Y') }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button type="button" wire:click="inspectReview({{ $review->id }})" class="text-[#FF7900] hover:underline font-semibold cursor-pointer">
                                        Moderate / View
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No reviews match the current filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200">{{ $reviews->links() }}</div>
        </div>
    @elseif ($activeTab === 'analytics')
        <div class="space-y-5">
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Total Reviews</div>
                    <div class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['total_reviews'] }}</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Approved Avg Rating</div>
                    <div class="text-2xl font-bold text-[#FF7900] mt-1">&#9733; {{ number_format($analytics['average_approved_rating'], 2) }}</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Approved</div>
                    <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $analytics['approved'] }}</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Pending</div>
                    <div class="text-2xl font-bold text-amber-600 mt-1">{{ $analytics['pending'] }}</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Flagged / Rejected</div>
                    <div class="text-2xl font-bold text-rose-600 mt-1">{{ $analytics['flagged'] + $analytics['rejected'] }}</div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 max-w-xl space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Approved Star Distribution</h3>
                @php($distTotal = max(1, $analytics['approved']))
                @foreach ($analytics['distribution'] as $stars => $count)
                    @php($pct = round(($count / $distTotal) * 100))
                    <div class="flex items-center gap-3 text-xs">
                        <span class="w-16 font-semibold">{{ $stars }} Stars</span>
                        <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full bg-[#FF7900]" style="width: {{ $pct }}%"></div>
                        </div>
                        <span class="w-16 text-right font-semibold">{{ $count }} ({{ $pct }}%)</span>
                    </div>
                @endforeach
            </div>
        </div>
    @else
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Review / Booking</th>
                        <th class="px-4 py-3 text-left">Transition</th>
                        <th class="px-4 py-3 text-left">Reason</th>
                        <th class="px-4 py-3 text-left">Actor</th>
                        <th class="px-4 py-3 text-left">Timestamp</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($history as $log)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">#{{ $log->review_id }} ({{ $log->review?->booking?->booking_number ?? '—' }})</td>
                            <td class="px-4 py-3 capitalize">{{ $log->from_status ?? 'new' }} &rarr; {{ $log->to_status }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $log->reason ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $log->actor?->name ?? 'System' }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No moderation history recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4 border-t border-slate-200">{{ $history->links() }}</div>
        </div>
    @endif

    @if ($selectedReview)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-xl w-full p-6 space-y-4 shadow-xl text-xs max-h-[85vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="text-sm font-bold text-[#092D55]">Review #{{ $selectedReview->id }} — &#9733; {{ $selectedReview->rating }}/5 ({{ ucfirst($selectedReview->status) }})</h3>
                    <button type="button" wire:click="closeReview" class="rounded px-2.5 py-1 bg-slate-100 text-slate-700 cursor-pointer">Close</button>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div><strong>Booking:</strong> {{ $selectedReview->booking?->booking_number }}</div>
                    <div><strong>Service:</strong> {{ $selectedReview->service?->name }}</div>
                    <div><strong>Customer:</strong> {{ $selectedReview->customer?->name }}</div>
                    <div><strong>Mistri:</strong> {{ $selectedReview->mistri?->name }}</div>
                </div>

                @if ($selectedReview->comment)
                    <div class="rounded-xl bg-[#F4F7FB] p-3 text-slate-700">{{ $selectedReview->comment }}</div>
                @endif

                @if (auth()->user()?->can('reviews.moderate') || auth()->user()?->can('reviews.manage'))
                    <div class="border-t border-slate-100 pt-3 space-y-2">
                        <label class="block font-medium text-slate-600">Moderation Reason (Required for Hide / Reject / Flag)</label>
                        <input type="text" wire:model="moderationReason" placeholder="Enter reason..." class="w-full rounded-lg border-slate-300 text-xs" />
                        <div class="flex flex-wrap gap-2 pt-1">
                            @if ($selectedReview->status !== 'approved')
                                <button type="button" wire:click="moderate({{ $selectedReview->id }}, 'unhide')" class="rounded-lg bg-emerald-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Unhide / Publish</button>
                            @endif
                            @if ($selectedReview->status === 'approved')
                                <button type="button" wire:click="moderate({{ $selectedReview->id }}, 'hide')" class="rounded-lg bg-rose-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Hide Review</button>
                            @else
                                <button type="button" wire:click="moderate({{ $selectedReview->id }}, 'reject')" class="rounded-lg bg-rose-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Reject</button>
                            @endif
                            <button type="button" wire:click="moderate({{ $selectedReview->id }}, 'flag')" class="rounded-lg bg-amber-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Flag</button>
                        </div>
                    </div>
                @endif

                <div class="border-t border-slate-100 pt-3 space-y-1">
                    <div class="font-bold text-[#092D55]">Moderation History</div>
                    @foreach ($selectedReview->moderationLogs as $ml)
                        <div class="flex justify-between text-[11px] text-slate-600">
                            <span>{{ $ml->from_status ?? 'new' }} &rarr; {{ $ml->to_status }} ({{ $ml->reason }})</span>
                            <span>{{ $ml->actor?->name ?? 'System' }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
