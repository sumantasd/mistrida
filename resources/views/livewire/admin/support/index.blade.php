<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Total Tickets</div>
            <div class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['total_tickets'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Open Tickets</div>
            <div class="text-2xl font-bold text-[#FF7900] mt-1">{{ $analytics['open_tickets'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Unassigned</div>
            <div class="text-2xl font-bold text-amber-600 mt-1">{{ $analytics['unassigned_tickets'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Urgent</div>
            <div class="text-2xl font-bold text-rose-600 mt-1">{{ $analytics['urgent_tickets'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Resolved</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $analytics['resolved_tickets'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Avg Resolution</div>
            <div class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['avg_resolution_hours'] !== null ? $analytics['avg_resolution_hours'].'h' : '—' }}</div>
        </div>
    </div>

    {{-- Tabs & Create Button --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach ([
                'all' => 'All Tickets',
                'safety' => 'Safety & Complaints',
                'open' => 'Open Tickets',
                'assigned_to_me' => 'Assigned to Me',
                'escalated' => 'Escalated',
                'resolved' => 'Resolved',
                'categories' => 'Categories',
                'analytics' => 'Analytics',
            ] as $key => $label)
                <button type="button" wire:click="switchTab('{{ $key }}')"
                        class="rounded-xl px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === $key ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @can('support.manage')
            <button type="button" wire:click="$set('showCreateModal', true)" class="rounded-xl bg-[#FF7900] hover:bg-[#e56c00] text-white px-4 py-2 text-xs font-semibold cursor-pointer">
                + Create Ticket
            </button>
        @endcan
    </div>

    @if ($tickets !== null)
        <div class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Ticket / Complaint #, subject, user, phone, booking..." class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Priority</label>
                <select wire:model.live="priorityFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Priorities</option>
                    @foreach (\App\Services\Admin\SupportManagementService::PRIORITIES as $p)
                        <option value="{{ $p }}">{{ ucfirst($p) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Category</label>
                <select wire:model.live="categoryFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Categories</option>
                    @foreach (\App\Services\Admin\SupportManagementService::CATEGORIES as $ck => $cl)
                        <option value="{{ $ck }}">{{ $cl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">User Type</label>
                <select wire:model.live="userTypeFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All</option>
                    <option value="customer">Customer</option>
                    <option value="mistri">Mistri</option>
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
                            <th class="px-4 py-3 text-left">Ticket #</th>
                            <th class="px-4 py-3 text-left">Subject &amp; Category</th>
                            <th class="px-4 py-3 text-left">User</th>
                            <th class="px-4 py-3 text-left">Priority</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Assignee</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($tickets as $ticket)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-semibold text-[#092D55]">
                                    {{ $ticket->ticket_number }}
                                    @if ($ticket->is_escalated)
                                        <span class="ml-1 rounded bg-rose-100 text-rose-700 px-1.5 py-0.5 text-[10px]">Escalated</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-800">{{ $ticket->subject }}</div>
                                    <div class="text-[11px] text-slate-500">{{ \App\Services\Admin\SupportManagementService::CATEGORIES[$ticket->category] ?? $ticket->category }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div>{{ $ticket->user?->name ?? '—' }}</div>
                                    <div class="text-[11px] text-slate-500 uppercase">{{ $ticket->user_type }}</div>
                                </td>
                                <td class="px-4 py-3 uppercase font-semibold">{{ $ticket->priority }}</td>
                                <td class="px-4 py-3 capitalize">{{ str_replace('_', ' ', $ticket->status) }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $ticket->assignee?->name ?? 'Unassigned' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.support.show', $ticket) }}" class="text-[#FF7900] hover:underline font-semibold">Manage</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No support tickets found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200">{{ $tickets->links() }}</div>
        </div>
    @else
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-2xl space-y-3">
            <h3 class="text-sm font-bold text-[#092D55]">Support Categories Breakdown</h3>
            <ul class="divide-y divide-slate-100 text-xs">
                @foreach (\App\Services\Admin\SupportManagementService::CATEGORIES as $ck => $cl)
                    <li class="py-2 flex justify-between">
                        <span class="font-medium text-slate-700">{{ $cl }}</span>
                        <span class="font-bold text-[#092D55]">{{ $analytics['by_category'][$ck] ?? 0 }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-xl">
                <h3 class="text-base font-bold text-[#092D55]">Create Support Ticket</h3>
                <form wire:submit="createTicket" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">User (Customer / Mistri)</label>
                        <select wire:model="newUserId" class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Select User</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Category</label>
                        <select wire:model="newCategory" class="w-full rounded-lg border-slate-300 text-sm">
                            @foreach (\App\Services\Admin\SupportManagementService::CATEGORIES as $ck => $cl)
                                <option value="{{ $ck }}">{{ $cl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Subject</label>
                        <input type="text" wire:model="newSubject" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Description</label>
                        <textarea wire:model="newDescription" rows="3" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-lg bg-[#FF7900] text-white px-4 py-2 text-xs font-semibold cursor-pointer">Create Ticket</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
