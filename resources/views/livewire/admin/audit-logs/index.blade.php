<div class="space-y-6">
    {{-- Header & Tab Switcher --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap gap-2">
            <button type="button"
                    wire:click="switchTab('activity')"
                    class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === 'activity' ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                Admin Activity Logs
            </button>
            <button type="button"
                    wire:click="switchTab('auth')"
                    class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === 'auth' ? 'bg-[#FF7900] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                Authentication &amp; Security Logs
            </button>
        </div>

        <span class="text-xs text-slate-500">
            Read-only &amp; append-only audit trail (Asia/Kolkata)
        </span>
    </div>

    @if ($activeTab === 'activity')
        {{-- Activity Filters --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="activitySearch" placeholder="Summary, action, IP, or actor..."
                       class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Admin / Staff</label>
                <select wire:model.live="activityActorId" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Users</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Module</label>
                <select wire:model.live="activityModule" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Modules</option>
                    @foreach ($modules as $mod)
                        <option value="{{ $mod }}">{{ ucfirst($mod) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Action</label>
                <select wire:model.live="activityAction" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Actions</option>
                    @foreach ($actions as $act)
                        <option value="{{ $act }}">{{ $act }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <input type="date" wire:model.live="activityFromDate" aria-label="From date" class="w-full rounded-lg border-slate-300 text-xs" />
                <input type="date" wire:model.live="activityToDate" aria-label="To date" class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div class="lg:col-span-6 flex justify-end">
                <button type="button" wire:click="resetFilters" class="text-xs font-semibold text-[#FF7900] hover:underline cursor-pointer">
                    Reset Filters
                </button>
            </div>
        </div>

        {{-- Activity Logs Table --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Actor</th>
                            <th class="px-4 py-3 text-left">Module / Action</th>
                            <th class="px-4 py-3 text-left">Description</th>
                            <th class="px-4 py-3 text-left">IP Address</th>
                            <th class="px-4 py-3 text-left">Timestamp</th>
                            <th class="px-4 py-3 text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($activityLogs as $log)
                            @php($row = $service->formatActivityLog($log))
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $row['actor_name'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-800">{{ $row['module'] }}</div>
                                    <div class="font-mono text-[11px] text-slate-500">{{ $row['action'] }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700 max-w-md">{{ $row['summary'] }}</td>
                                <td class="px-4 py-3 font-mono text-slate-500">{{ $row['ip_address'] ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-500 whitespace-nowrap">{{ $row['created_at'] }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button type="button" wire:click="inspectActivity({{ $log->id }})" class="text-[#FF7900] hover:underline font-semibold cursor-pointer">
                                        Inspect
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">No admin activity logs match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200">{{ $activityLogs->links() }}</div>
        </div>
    @else
        {{-- Auth & Security Filters --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="authSearch" placeholder="Event, masked identifier, user..."
                       class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">User</label>
                <select wire:model.live="authUserId" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Users</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Event Type</label>
                <select wire:model.live="authEvent" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Events</option>
                    @foreach ($authEvents as $evt)
                        <option value="{{ $evt }}">{{ $evt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Status</label>
                <select wire:model.live="authStatus" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Statuses</option>
                    <option value="success">Success</option>
                    <option value="failed">Failed</option>
                    <option value="blocked">Blocked</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">IP Address</label>
                <input type="text" wire:model.live.debounce.300ms="authIp" placeholder="e.g. 127.0.0.1" class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div class="flex gap-2 lg:col-span-2">
                <input type="date" wire:model.live="authFromDate" aria-label="From date" class="w-full rounded-lg border-slate-300 text-xs" />
                <input type="date" wire:model.live="authToDate" aria-label="To date" class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div class="lg:col-span-4 flex justify-end">
                <button type="button" wire:click="resetFilters" class="text-xs font-semibold text-[#FF7900] hover:underline cursor-pointer">
                    Reset Filters
                </button>
            </div>
        </div>

        {{-- Auth Logs Table --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Event</th>
                            <th class="px-4 py-3 text-left">User / Identifier</th>
                            <th class="px-4 py-3 text-left">Method</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">IP Address</th>
                            <th class="px-4 py-3 text-left">Timestamp</th>
                            <th class="px-4 py-3 text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($authLogs as $log)
                            @php($row = $service->formatAuthLog($log))
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $row['event'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-800">{{ $row['user_name'] }}</div>
                                    <div class="font-mono text-[11px] text-slate-500">{{ $row['identifier_masked'] }}</div>
                                </td>
                                <td class="px-4 py-3 uppercase text-slate-600">{{ $row['auth_method'] }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $row['status'] === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                        {{ ucfirst($row['status']) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-slate-500">{{ $row['ip_address'] ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-500 whitespace-nowrap">{{ $row['created_at'] }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button type="button" wire:click="inspectAuth({{ $log->id }})" class="text-[#FF7900] hover:underline font-semibold cursor-pointer">
                                        Inspect
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-500">No authentication or security logs match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200">{{ $authLogs->links() }}</div>
        </div>
    @endif

    {{-- Read-only Detail Modal --}}
    @if ($selectedDetail)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-2xl w-full p-6 space-y-4 shadow-xl max-h-[85vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-[#092D55]">
                        {{ $selectedType === 'activity' ? 'Admin Activity Log Detail' : 'Authentication Log Detail' }} #{{ $selectedDetail['id'] }}
                    </h3>
                    <button type="button" wire:click="closeDetail" class="rounded-lg px-2.5 py-1 text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer">
                        Close
                    </button>
                </div>

                @if ($selectedType === 'activity')
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div><span class="text-slate-500">Actor:</span> <span class="font-semibold">{{ $selectedDetail['actor_name'] }}</span></div>
                        <div><span class="text-slate-500">Module:</span> <span class="font-semibold">{{ $selectedDetail['module'] }}</span></div>
                        <div><span class="text-slate-500">Action:</span> <span class="font-mono">{{ $selectedDetail['action'] }}</span></div>
                        <div><span class="text-slate-500">Subject:</span> <span>{{ $selectedDetail['subject_type'] ?? '—' }} #{{ $selectedDetail['subject_id'] ?? '—' }}</span></div>
                        <div><span class="text-slate-500">IP Address:</span> <span class="font-mono">{{ $selectedDetail['ip_address'] ?? '—' }}</span></div>
                        <div><span class="text-slate-500">Timestamp:</span> <span>{{ $selectedDetail['created_at'] }}</span></div>
                    </div>
                    <div class="rounded-xl bg-[#F4F7FB] p-3 text-xs">
                        <div class="font-semibold text-[#092D55] mb-1">Summary</div>
                        <p class="text-slate-700">{{ $selectedDetail['summary'] }}</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <div class="rounded-xl border border-slate-200 p-3">
                            <div class="font-semibold text-slate-700 mb-1">Old Values (Sanitized)</div>
                            <pre class="text-[11px] text-slate-600 whitespace-pre-wrap break-all">{{ json_encode($selectedDetail['old_values'], JSON_PRETTY_PRINT) }}</pre>
                        </div>
                        <div class="rounded-xl border border-slate-200 p-3">
                            <div class="font-semibold text-slate-700 mb-1">New Values (Sanitized)</div>
                            <pre class="text-[11px] text-slate-600 whitespace-pre-wrap break-all">{{ json_encode($selectedDetail['new_values'], JSON_PRETTY_PRINT) }}</pre>
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div><span class="text-slate-500">Event:</span> <span class="font-semibold">{{ $selectedDetail['event'] }}</span></div>
                        <div><span class="text-slate-500">User:</span> <span class="font-semibold">{{ $selectedDetail['user_name'] }}</span></div>
                        <div><span class="text-slate-500">Identifier:</span> <span class="font-mono">{{ $selectedDetail['identifier_masked'] }}</span></div>
                        <div><span class="text-slate-500">Method / Status:</span> <span class="uppercase">{{ $selectedDetail['auth_method'] }} ({{ $selectedDetail['status'] }})</span></div>
                        <div><span class="text-slate-500">IP Address:</span> <span class="font-mono">{{ $selectedDetail['ip_address'] ?? '—' }}</span></div>
                        <div><span class="text-slate-500">Timestamp:</span> <span>{{ $selectedDetail['created_at'] }}</span></div>
                    </div>
                    <div class="rounded-xl border border-slate-200 p-3 text-xs">
                        <div class="font-semibold text-slate-700 mb-1">Metadata (Sanitized)</div>
                        <pre class="text-[11px] text-slate-600 whitespace-pre-wrap break-all">{{ json_encode($selectedDetail['meta'], JSON_PRETTY_PRINT) }}</pre>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
