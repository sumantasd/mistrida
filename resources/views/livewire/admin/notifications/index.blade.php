<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-2">
        @foreach ([
            'all' => 'All Notifications',
            'send' => 'Send Notification',
            'templates' => 'Templates',
            'logs' => 'Delivery Logs',
            'settings' => 'Notification Settings',
            'fcm' => 'Firebase Cloud Messaging',
        ] as $key => $label)
            <button type="button" wire:click="switchTab('{{ $key }}')"
                    class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === $key ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if (in_array($activeTab, ['all', 'logs'], true))
        @if ($batchSummaries instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $batchSummaries->total() > 0)
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#092D55]">Broadcast Delivery Summary</h3>
                    <span class="text-[11px] text-slate-500">Grouped by broadcast batch</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-2.5 text-left">Notification Title</th>
                                <th class="px-4 py-2.5 text-left">Target Audience</th>
                                <th class="px-4 py-2.5 text-left">Channel</th>
                                <th class="px-4 py-2.5 text-center">Total</th>
                                <th class="px-4 py-2.5 text-center">Sent</th>
                                <th class="px-4 py-2.5 text-center">Failed</th>
                                <th class="px-4 py-2.5 text-left">Status</th>
                                <th class="px-4 py-2.5 text-left">Date &amp; Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($batchSummaries as $batch)
                                @php
                                    $batchStatus = (int) $batch->failed_count === 0
                                        ? 'Completed'
                                        : ((int) $batch->success_count > 0 ? 'Partial' : 'Failed');
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-2.5 font-semibold text-[#092D55]">{{ $batch->title }}</td>
                                    <td class="px-4 py-2.5 text-slate-600">
                                        {{ \App\Services\Admin\NotificationManagementService::TARGET_AUDIENCES[$batch->target_audience] ?? ucwords(str_replace('_', ' ', (string) ($batch->target_audience ?? 'Custom'))) }}
                                        @if (! empty($batch->target_app))
                                            <span class="ml-1 text-[10px] uppercase text-slate-400">({{ $batch->target_app }})</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 uppercase text-slate-600">{{ $batch->channel }}</td>
                                    <td class="px-4 py-2.5 text-center font-semibold">{{ $batch->total_recipients }}</td>
                                    <td class="px-4 py-2.5 text-center font-bold text-emerald-700">{{ $batch->success_count }}</td>
                                    <td class="px-4 py-2.5 text-center font-bold {{ (int) $batch->failed_count > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ $batch->failed_count }}</td>
                                    <td class="px-4 py-2.5">
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $batchStatus === 'Completed' ? 'bg-emerald-100 text-emerald-700' : ($batchStatus === 'Partial' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700') }}">
                                            {{ $batchStatus }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-500 whitespace-nowrap">{{ \Carbon\Carbon::parse($batch->sent_at_ts)->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Title, message, or recipient..." class="w-full rounded-lg border-slate-300 text-xs" />
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Channel</label>
                <select wire:model.live="channelFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Channels</option>
                    @foreach (\App\Services\Admin\NotificationManagementService::CHANNELS as $ch)
                        <option value="{{ $ch }}">{{ strtoupper($ch) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Status</label>
                <select wire:model.live="statusFilter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="">All Statuses</option>
                    @foreach (['queued', 'sent', 'accepted_by_fcm', 'delivered', 'read', 'failed', 'device_token_invalid'] as $st)
                        <option value="{{ $st }}">{{ ucwords(str_replace('_', ' ', $st)) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Recipient Type</label>
                <select wire:model.live="recipientTypeFilter" class="w-full rounded-lg border-slate-300 text-xs">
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
                            <th class="px-4 py-3 text-left">Recipient</th>
                            <th class="px-4 py-3 text-left">Title &amp; Type</th>
                            <th class="px-4 py-3 text-left">Channel</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Timestamp</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($logs as $log)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[#092D55]">{{ $log->recipient?->name ?? 'Unknown' }}</div>
                                    <div class="text-[11px] text-slate-500 uppercase">{{ $log->recipient_type }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-800">{{ $log->title }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $log->notification_type }}</div>
                                </td>
                                <td class="px-4 py-3 uppercase text-slate-600">{{ $log->channel }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ in_array($log->status, ['delivered', 'read'], true) ? 'bg-emerald-100 text-emerald-700' : ($log->status === 'failed' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-700') }}">
                                        {{ ucfirst($log->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-500 whitespace-nowrap">{{ $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" wire:click="inspectLog({{ $log->id }})" class="text-[#092D55] hover:underline font-semibold cursor-pointer">View</button>
                                    @if ($log->status === 'failed')
                                        @can('notifications.send')
                                            <button type="button" wire:click="retryLog({{ $log->id }})" class="text-[#FF7900] hover:underline font-semibold cursor-pointer">Retry</button>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">No notifications recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200">{{ $logs->links() }}</div>
        </div>
    @elseif ($activeTab === 'fcm')
        <div class="space-y-6">
            <!-- FCM Status & Toggle -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-bold text-[#092D55]">Firebase Cloud Messaging (FCM HTTP v1)</h3>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $fcmStatus['is_configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                            {{ $fcmStatus['is_configured'] ? 'Configured' : 'Not Configured' }}
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $fcmStatus['is_enabled'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                            {{ $fcmStatus['is_enabled'] ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">
                        @if ($fcmStatus['client_email_masked'])
                            Service Account: <span class="font-mono">{{ $fcmStatus['client_email_masked'] }}</span>
                        @else
                            Upload your Firebase Service Account JSON to enable Android/Flutter push notifications.
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="testFcmConnection" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-[#092D55] hover:bg-slate-50 cursor-pointer">
                        Test Firebase Connection
                    </button>
                    <button type="button" wire:click="toggleFcm" class="rounded-xl px-4 py-2 text-xs font-bold text-white cursor-pointer {{ $fcmStatus['is_enabled'] ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700' }}">
                        {{ $fcmStatus['is_enabled'] ? 'Disable FCM' : 'Enable FCM' }}
                    </button>
                </div>
            </div>

            <!-- Device Token Overview KPIs -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-slate-500 font-medium">Registered Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-[#092D55]">{{ $deviceStats['total_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-emerald-700 font-medium">Active Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-emerald-700">{{ $deviceStats['active_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-amber-700 font-medium">Anonymous Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-amber-700">{{ $deviceStats['anonymous_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-blue-700 font-medium">Authenticated Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-blue-700">{{ $deviceStats['authenticated_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-rose-700 font-medium">Invalid / Expired</p>
                    <p class="mt-1 text-xl font-extrabold text-rose-700">{{ $deviceStats['invalid_devices'] ?? 0 }}</p>
                </div>
            </div>

            <!-- Last Success / Failure KPIs -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-1">
                    <p class="font-bold text-emerald-700">Last Successful FCM Notification</p>
                    @if ($fcmStatus['last_successful'])
                        <p class="font-semibold text-[#092D55]">{{ $fcmStatus['last_successful']['title'] }}</p>
                        <p class="text-slate-500">{{ $fcmStatus['last_successful']['at'] }}</p>
                    @else
                        <p class="text-slate-400">No successful FCM deliveries recorded yet.</p>
                    @endif
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-1">
                    <p class="font-bold text-rose-700">Last Failed FCM Notification</p>
                    @if ($fcmStatus['last_failed'])
                        <p class="font-semibold text-[#092D55]">{{ $fcmStatus['last_failed']['title'] }}</p>
                        <p class="text-rose-600">{{ $fcmStatus['last_failed']['error'] ?? 'Delivery failed' }}</p>
                        <p class="text-slate-500">{{ $fcmStatus['last_failed']['at'] }}</p>
                    @else
                        <p class="text-slate-400">No failed FCM deliveries recorded.</p>
                    @endif
                </div>
            </div>

            <!-- Credentials & Test Notification -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <h4 class="text-sm font-bold text-[#092D55]">Firebase Project &amp; Service Account Credentials</h4>
                    <form wire:submit.prevent="saveFcmConfig" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Firebase Project ID *</label>
                            <input type="text" wire:model="fcmProjectId" placeholder="e.g. mistrida-prod" class="w-full rounded-lg border-slate-300 text-xs" required />
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Upload Service Account JSON</label>
                            <input type="file" wire:model="fcmServiceAccountFile" accept=".json,application/json" class="w-full text-xs text-slate-600" />
                            <p class="text-[11px] text-slate-400 mt-1">Credentials are encrypted at rest and never displayed after saving.</p>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Or Paste Service Account JSON</label>
                            <textarea rows="3" wire:model="fcmServiceAccountJson" placeholder='{"type":"service_account",...}' class="w-full rounded-lg border-slate-300 text-xs font-mono"></textarea>
                        </div>
                        @if ($fcmStatus['has_credentials'])
                            <label class="flex items-center gap-2 text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2.5">
                                <input type="checkbox" wire:model="fcmConfirmReplace" class="rounded border-amber-400 text-[#FF7900]" />
                                <span>Confirm replacing existing stored Firebase Service Account credentials</span>
                            </label>
                        @endif
                        <button type="submit" class="rounded-xl bg-[#092D55] text-white px-5 py-2.5 font-bold hover:bg-[#071f3b] cursor-pointer">Save Firebase Settings</button>
                    </form>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 h-fit">
                    <h4 class="text-sm font-bold text-[#092D55]">Send Test Push Notification</h4>
                    <form wire:submit.prevent="sendFcmTestNotification" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Select Partner *</label>
                            <select wire:model="fcmTestPartnerId" class="w-full rounded-lg border-slate-300 text-xs" required>
                                <option value="">Choose a partner...</option>
                                @foreach ($partnersList as $pt)
                                    <option value="{{ $pt->id }}">{{ $pt->name }} ({{ $pt->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="rounded-xl bg-[#FF7900] text-white px-5 py-2.5 font-bold hover:bg-[#e56d00] cursor-pointer">Send Test Notification</button>
                    </form>
                </div>
            </div>

            <!-- Registered Customer Devices -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-[#092D55]">Registered Customer Devices</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Customer</th>
                                <th class="px-4 py-3 text-left">Platform / Device</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Last Notified</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($customerDevices as $dev)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $dev->user?->name }} ({{ $dev->user?->phone }})</td>
                                    <td class="px-4 py-3">{{ strtoupper($dev->platform?->value ?? 'android') }} &middot; {{ $dev->device_name ?? $dev->device_id ?? 'Device #'.$dev->id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $dev->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $dev->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500">{{ $dev->last_notified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="toggleDeviceStatus({{ $dev->id }})" class="font-semibold text-[#092D55] hover:underline cursor-pointer">
                                            {{ $dev->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" wire:click="removeDeviceToken({{ $dev->id }})" class="font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No customer devices registered yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Registered Partner Devices -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-[#092D55]">Registered Partner Devices</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Partner</th>
                                <th class="px-4 py-3 text-left">Platform / Device</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Last Notified</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($partnerDevices as $dev)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $dev->user?->name }} ({{ $dev->user?->phone }})</td>
                                    <td class="px-4 py-3">{{ strtoupper($dev->platform?->value ?? 'android') }} &middot; {{ $dev->device_name ?? $dev->device_id ?? 'Device #'.$dev->id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $dev->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $dev->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500">{{ $dev->last_notified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="toggleDeviceStatus({{ $dev->id }})" class="font-semibold text-[#092D55] hover:underline cursor-pointer">
                                            {{ $dev->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" wire:click="removeDeviceToken({{ $dev->id }})" class="font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No partner devices registered yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif ($activeTab === 'send')
        @php
            $previewImageUrl = $sendImage
                ? $sendImage->temporaryUrl()
                : ($sendExistingImagePath ? asset('storage/'.ltrim($sendExistingImagePath, '/')) : null);
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-4xl space-y-5">
            <h2 class="text-base font-bold text-[#092D55]">Send Notification</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Target Audience *</label>
                    <select wire:model.live="recipientGroup" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        @foreach (\App\Services\Admin\NotificationManagementService::TARGET_AUDIENCES as $audKey => $audLabel)
                            <option value="{{ $audKey }}">{{ $audLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Target App *</label>
                    <select wire:model="sendTargetApp" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        <option value="customer">Customer App</option>
                        <option value="partner">Partner App</option>
                        <option value="both">Both Customer &amp; Partner</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Delivery Channel *</label>
                    <select wire:model="sendChannel" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        @foreach (\App\Services\Admin\NotificationManagementService::ADMIN_SEND_CHANNELS as $chKey => $chLabel)
                            <option value="{{ $chKey }}">{{ $chLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Notification Type *</label>
                    <select wire:model="sendType" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        @foreach (\App\Services\Admin\NotificationManagementService::ADMIN_SEND_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if (in_array($recipientGroup, ['selected_customers', 'selected_mistris'], true))
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        {{ $recipientGroup === 'selected_customers' ? 'Select Customers (Hold Ctrl/Cmd to select multiple)' : 'Select Partners / Mistris (Hold Ctrl/Cmd to select multiple)' }}
                    </label>
                    <select wire:model="selectedRecipientIds" multiple size="5" class="w-full rounded-lg border-slate-300 text-xs">
                        @foreach ($recipientGroup === 'selected_customers' ? $customersList : $mistrisList as $r)
                            <option value="{{ $r->id }}">{{ $r->name }} ({{ $r->phone }})</option>
                        @endforeach
                    </select>
                </div>
            @elseif (in_array($recipientGroup, ['individual_customer', 'individual_mistri'], true))
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        {{ $recipientGroup === 'individual_customer' ? 'Select Individual Customer' : 'Select Individual Partner' }}
                    </label>
                    <select wire:model="individualRecipientId" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        <option value="">Choose recipient...</option>
                        @foreach ($recipientGroup === 'individual_customer' ? $customersList : $mistrisList as $r)
                            <option value="{{ $r->id }}">{{ $r->name }} ({{ $r->phone }})</option>
                        @endforeach
                    </select>
                </div>
            @elseif ($recipientGroup === 'specific_device')
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Select Specific Active Device</label>
                    <select wire:model="selectedDeviceId" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        <option value="">Choose device...</option>
                        @foreach ($allDevicesList as $dev)
                            <option value="{{ $dev->id }}">
                                #{{ $dev->id }} — {{ strtoupper($dev->app_type ?? 'customer') }} ({{ $dev->user?->name ?? 'Anonymous Device' }}) — {{ $dev->device_name ?? $dev->device_id ?? 'Android' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-xl border border-slate-200 bg-[#F8FAFC] p-4">
                <div>
                    <label class="block text-xs font-bold text-[#092D55] mb-1">Delivery Timing</label>
                    <select wire:model.live="scheduleMode" class="w-full rounded-lg border-slate-300 bg-white text-xs sm:text-sm">
                        <option value="now">Send Now</option>
                        <option value="later">Schedule for Later</option>
                    </select>
                </div>
                @if ($scheduleMode === 'later')
                    <div>
                        <label class="block text-xs font-bold text-[#092D55] mb-1">Schedule Date &amp; Time (IST) *</label>
                        <input type="datetime-local" wire:model="scheduledFor" class="w-full rounded-lg border-slate-300 bg-white text-xs sm:text-sm" />
                        @error('scheduledFor') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Load Template (Optional)</label>
                    <select wire:model.live="sendTemplateId" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm">
                        <option value="">Custom Message</option>
                        @foreach ($templates->where('is_active', true) as $tpl)
                            <option value="{{ $tpl->id }}">{{ $tpl->title }} ({{ $tpl->key }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Click Action / Deep Link (Optional)</label>
                    <input type="text" wire:model="sendActionUrl" placeholder="https://mistrida.com/offers or /customer/dashboard" class="w-full rounded-lg border-slate-300 text-xs sm:text-sm" />
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Title *</label>
                <input type="text" wire:model="sendTitle" class="w-full rounded-lg border-slate-300 text-sm" />
                @error('sendTitle') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Message *</label>
                <textarea wire:model="sendMessage" rows="3" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
                @error('sendMessage') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
            </div>

            {{-- Image & Banner Upload --}}
            <div class="rounded-xl border border-dashed border-slate-300 bg-[#F8FAFC] p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <label class="block text-xs font-bold text-[#092D55]">Promotional Image / Banner (Optional)</label>
                        <p class="text-[11px] text-slate-500">JPG, JPEG, PNG, or WEBP up to 5 MB. Included in In-App &amp; Firebase Big Picture Push.</p>
                    </div>
                    @if ($previewImageUrl)
                        <button type="button" wire:click="removeSendImage" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">Remove Image</button>
                    @endif
                </div>
                <input type="file" wire:model="sendImage" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600" />
                @error('sendImage') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                @if ($previewImageUrl)
                    <div class="pt-1">
                        <img src="{{ $previewImageUrl }}" alt="Notification Banner Preview" class="max-h-44 rounded-xl border border-slate-200 object-cover shadow-xs" />
                    </div>
                @endif
            </div>

            <div class="flex gap-3">
                <button type="button" wire:click="previewSend" class="rounded-lg bg-[#092D55] text-white px-5 py-2.5 text-xs font-semibold cursor-pointer">
                    Preview &amp; Confirm
                </button>
            </div>

            @if ($showPreview)
                <div class="rounded-2xl bg-[#F4F7FB] border border-slate-300 p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                        <div class="text-xs font-extrabold text-[#092D55]">Confirm Notification Broadcast</div>
                        <div class="flex flex-wrap gap-1.5 text-[10px] font-bold uppercase">
                            <span class="rounded-full bg-white px-2.5 py-0.5 border border-slate-200 text-[#092D55]">Audience: {{ \App\Services\Admin\NotificationManagementService::TARGET_AUDIENCES[$recipientGroup] ?? $recipientGroup }}</span>
                            <span class="rounded-full bg-white px-2.5 py-0.5 border border-slate-200 text-[#092D55]">App: {{ $sendTargetApp }}</span>
                            <span class="rounded-full bg-[#FFF1E6] px-2.5 py-0.5 text-[#FF6B00]">Channel: {{ \App\Services\Admin\NotificationManagementService::ADMIN_SEND_CHANNELS[$sendChannel] ?? $sendChannel }}</span>
                        </div>
                    </div>
                    <div class="text-sm font-bold text-[#092D55]">{{ $sendTitle }}</div>
                    <div class="text-xs text-slate-700 whitespace-pre-line">{{ $sendMessage }}</div>
                    @if ($previewImageUrl)
                        <img src="{{ $previewImageUrl }}" alt="Preview Banner" class="max-h-44 rounded-xl border border-slate-200 object-cover" />
                    @endif
                    @if ($sendActionUrl !== '')
                        <div class="text-[11px] text-slate-500">Click Action: <span class="font-mono text-[#092D55]">{{ $sendActionUrl }}</span></div>
                    @endif
                    <div class="flex gap-2 pt-2">
                        <button type="button" wire:click="sendNotification" class="rounded-lg bg-[#FF7900] hover:bg-[#e56d00] text-white px-5 py-2 text-xs font-bold cursor-pointer">
                            {{ $scheduleMode === 'later' ? 'Confirm & Schedule' : 'Confirm & Send Now' }}
                        </button>
                        <button type="button" wire:click="$set('showPreview', false)" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold cursor-pointer">
                            Cancel
                        </button>
                    </div>
                </div>
            @endif

            @if ($scheduledNotifications->isNotEmpty())
                <div class="pt-4 border-t border-slate-200 space-y-3">
                    <h3 class="text-sm font-bold text-[#092D55]">Scheduled Notifications Queue</h3>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-slate-600 font-semibold">
                                <tr>
                                    <th class="px-3 py-2 text-left">Title</th>
                                    <th class="px-3 py-2 text-left">Audience</th>
                                    <th class="px-3 py-2 text-left">Scheduled For (IST)</th>
                                    <th class="px-3 py-2 text-left">Status</th>
                                    <th class="px-3 py-2 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($scheduledNotifications as $sn)
                                    <tr>
                                        <td class="px-3 py-2 font-semibold text-[#092D55]">{{ $sn->title }}</td>
                                        <td class="px-3 py-2">{{ \App\Services\Admin\NotificationManagementService::TARGET_AUDIENCES[$sn->target_audience] ?? $sn->target_audience }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ $sn->scheduled_for?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                                        <td class="px-3 py-2 uppercase font-bold">{{ $sn->status }}</td>
                                        <td class="px-3 py-2 text-right">
                                            @if ($sn->status === 'pending')
                                                <button type="button" wire:click="cancelScheduled({{ $sn->id }})" class="text-rose-600 font-semibold hover:underline cursor-pointer">Cancel</button>
                                            @else
                                                <span class="text-slate-400">{{ $sn->sent_count }} sent / {{ $sn->failed_count }} failed</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @elseif ($activeTab === 'fcm')
        <div class="space-y-6">
            <!-- FCM Status & Toggle -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-bold text-[#092D55]">Firebase Cloud Messaging (FCM HTTP v1)</h3>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $fcmStatus['is_configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                            {{ $fcmStatus['is_configured'] ? 'Configured' : 'Not Configured' }}
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $fcmStatus['is_enabled'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                            {{ $fcmStatus['is_enabled'] ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">
                        @if ($fcmStatus['client_email_masked'])
                            Service Account: <span class="font-mono">{{ $fcmStatus['client_email_masked'] }}</span>
                        @else
                            Upload your Firebase Service Account JSON to enable Android/Flutter push notifications.
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="testFcmConnection" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-[#092D55] hover:bg-slate-50 cursor-pointer">
                        Test Firebase Connection
                    </button>
                    <button type="button" wire:click="toggleFcm" class="rounded-xl px-4 py-2 text-xs font-bold text-white cursor-pointer {{ $fcmStatus['is_enabled'] ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700' }}">
                        {{ $fcmStatus['is_enabled'] ? 'Disable FCM' : 'Enable FCM' }}
                    </button>
                </div>
            </div>

            <!-- Device Token Overview KPIs -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-slate-500 font-medium">Registered Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-[#092D55]">{{ $deviceStats['total_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-emerald-700 font-medium">Active Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-emerald-700">{{ $deviceStats['active_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-amber-700 font-medium">Anonymous Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-amber-700">{{ $deviceStats['anonymous_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-blue-700 font-medium">Authenticated Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-blue-700">{{ $deviceStats['authenticated_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-rose-700 font-medium">Invalid / Expired</p>
                    <p class="mt-1 text-xl font-extrabold text-rose-700">{{ $deviceStats['invalid_devices'] ?? 0 }}</p>
                </div>
            </div>

            <!-- Last Success / Failure KPIs -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-1">
                    <p class="font-bold text-emerald-700">Last Successful FCM Notification</p>
                    @if ($fcmStatus['last_successful'])
                        <p class="font-semibold text-[#092D55]">{{ $fcmStatus['last_successful']['title'] }}</p>
                        <p class="text-slate-500">{{ $fcmStatus['last_successful']['at'] }}</p>
                    @else
                        <p class="text-slate-400">No successful FCM deliveries recorded yet.</p>
                    @endif
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-1">
                    <p class="font-bold text-rose-700">Last Failed FCM Notification</p>
                    @if ($fcmStatus['last_failed'])
                        <p class="font-semibold text-[#092D55]">{{ $fcmStatus['last_failed']['title'] }}</p>
                        <p class="text-rose-600">{{ $fcmStatus['last_failed']['error'] ?? 'Delivery failed' }}</p>
                        <p class="text-slate-500">{{ $fcmStatus['last_failed']['at'] }}</p>
                    @else
                        <p class="text-slate-400">No failed FCM deliveries recorded.</p>
                    @endif
                </div>
            </div>

            <!-- Credentials & Test Notification -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <h4 class="text-sm font-bold text-[#092D55]">Firebase Project &amp; Service Account Credentials</h4>
                    <form wire:submit.prevent="saveFcmConfig" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Firebase Project ID *</label>
                            <input type="text" wire:model="fcmProjectId" placeholder="e.g. mistrida-prod" class="w-full rounded-lg border-slate-300 text-xs" required />
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Upload Service Account JSON</label>
                            <input type="file" wire:model="fcmServiceAccountFile" accept=".json,application/json" class="w-full text-xs text-slate-600" />
                            <p class="text-[11px] text-slate-400 mt-1">Credentials are encrypted at rest and never displayed after saving.</p>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Or Paste Service Account JSON</label>
                            <textarea rows="3" wire:model="fcmServiceAccountJson" placeholder='{"type":"service_account",...}' class="w-full rounded-lg border-slate-300 text-xs font-mono"></textarea>
                        </div>
                        @if ($fcmStatus['has_credentials'])
                            <label class="flex items-center gap-2 text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2.5">
                                <input type="checkbox" wire:model="fcmConfirmReplace" class="rounded border-amber-400 text-[#FF7900]" />
                                <span>Confirm replacing existing stored Firebase Service Account credentials</span>
                            </label>
                        @endif
                        <button type="submit" class="rounded-xl bg-[#092D55] text-white px-5 py-2.5 font-bold hover:bg-[#071f3b] cursor-pointer">Save Firebase Settings</button>
                    </form>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 h-fit">
                    <h4 class="text-sm font-bold text-[#092D55]">Send Test Push Notification</h4>
                    <form wire:submit.prevent="sendFcmTestNotification" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Select Partner *</label>
                            <select wire:model="fcmTestPartnerId" class="w-full rounded-lg border-slate-300 text-xs" required>
                                <option value="">Choose a partner...</option>
                                @foreach ($partnersList as $pt)
                                    <option value="{{ $pt->id }}">{{ $pt->name }} ({{ $pt->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="rounded-xl bg-[#FF7900] text-white px-5 py-2.5 font-bold hover:bg-[#e56d00] cursor-pointer">Send Test Notification</button>
                    </form>
                </div>
            </div>

            <!-- Registered Customer Devices -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-[#092D55]">Registered Customer Devices</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Customer</th>
                                <th class="px-4 py-3 text-left">Platform / Device</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Last Notified</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($customerDevices as $dev)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $dev->user?->name }} ({{ $dev->user?->phone }})</td>
                                    <td class="px-4 py-3">{{ strtoupper($dev->platform?->value ?? 'android') }} &middot; {{ $dev->device_name ?? $dev->device_id ?? 'Device #'.$dev->id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $dev->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $dev->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500">{{ $dev->last_notified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="toggleDeviceStatus({{ $dev->id }})" class="font-semibold text-[#092D55] hover:underline cursor-pointer">
                                            {{ $dev->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" wire:click="removeDeviceToken({{ $dev->id }})" class="font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No customer devices registered yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Registered Partner Devices -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-[#092D55]">Registered Partner Devices</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Partner</th>
                                <th class="px-4 py-3 text-left">Platform / Device</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Last Notified</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($partnerDevices as $dev)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $dev->user?->name }} ({{ $dev->user?->phone }})</td>
                                    <td class="px-4 py-3">{{ strtoupper($dev->platform?->value ?? 'android') }} &middot; {{ $dev->device_name ?? $dev->device_id ?? 'Device #'.$dev->id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $dev->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $dev->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500">{{ $dev->last_notified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="toggleDeviceStatus({{ $dev->id }})" class="font-semibold text-[#092D55] hover:underline cursor-pointer">
                                            {{ $dev->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" wire:click="removeDeviceToken({{ $dev->id }})" class="font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No partner devices registered yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif ($activeTab === 'templates')
        @php
            $tplPreviewUrl = $tplImage
                ? $tplImage->temporaryUrl()
                : ($tplExistingImagePath ? asset('storage/'.ltrim($tplExistingImagePath, '/')) : null);
        @endphp
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">{{ $editingTemplateId ? 'Edit Template' : 'Create Template' }}</h3>
                <form wire:submit="saveTemplate" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Template Key</label>
                        <input type="text" wire:model="tplKey" placeholder="promo_diwali_offer" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Title</label>
                        <input type="text" wire:model="tplTitle" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Channel</label>
                            <select wire:model="tplChannel" class="w-full rounded-lg border-slate-300 text-xs">
                                @foreach (\App\Services\Admin\NotificationManagementService::ADMIN_SEND_CHANNELS as $chKey => $chLabel)
                                    <option value="{{ $chKey }}">{{ $chLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Type</label>
                            <select wire:model="tplNotificationType" class="w-full rounded-lg border-slate-300 text-xs">
                                @foreach (\App\Services\Admin\NotificationManagementService::ADMIN_SEND_TYPES as $tKey => $tLabel)
                                    <option value="{{ $tKey }}">{{ $tLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Target App</label>
                            <select wire:model="tplTargetApp" class="w-full rounded-lg border-slate-300 text-xs">
                                <option value="customer">Customer App</option>
                                <option value="partner">Partner App</option>
                                <option value="both">Both</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Click Action / Deep Link</label>
                            <input type="text" wire:model="tplActionUrl" placeholder="/offers" class="w-full rounded-lg border-slate-300 text-xs" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Content (Supported: &#123;&#123;customer_name&#125;&#125;, &#123;&#123;booking_number&#125;&#125;, &#123;&#123;amount&#125;&#125;)</label>
                        <textarea wire:model="tplContent" rows="3" class="w-full rounded-lg border-slate-300 text-xs"></textarea>
                    </div>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-medium text-slate-600">Banner Image (Optional)</label>
                            @if ($tplPreviewUrl)
                                <button type="button" wire:click="removeTemplateImage" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Remove</button>
                            @endif
                        </div>
                        <input type="file" wire:model="tplImage" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600" />
                        @if ($tplPreviewUrl)
                            <img src="{{ $tplPreviewUrl }}" alt="Template Banner" class="max-h-28 rounded-lg border border-slate-200 object-cover" />
                        @endif
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs">
                        <input type="checkbox" wire:model="tplActive" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Active</span>
                    </label>
                    <button type="submit" class="w-full rounded-lg bg-[#FF7900] text-white px-4 py-2 text-xs font-semibold cursor-pointer">Save Template</button>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Key / Title</th>
                            <th class="px-4 py-3 text-left">Channel / Type</th>
                            <th class="px-4 py-3 text-left">Banner</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($templates as $tpl)
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[#092D55]">{{ $tpl->title }}</div>
                                    <div class="font-mono text-[11px] text-slate-500">{{ $tpl->key }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="uppercase font-semibold">{{ $tpl->channel }}</div>
                                    <div class="text-[11px] text-slate-500">{{ ucwords(str_replace('_', ' ', $tpl->notification_type ?? 'general')) }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($tpl->imageUrl())
                                        <img src="{{ $tpl->imageUrl() }}" alt="{{ $tpl->title }}" class="h-10 w-16 rounded object-cover border border-slate-200" />
                                    @else
                                        <span class="text-slate-400">Text only</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" wire:click="useTemplate({{ $tpl->id }})" class="text-[#FF7900] hover:underline font-bold cursor-pointer">Use</button>
                                    <button type="button" wire:click="editTemplate({{ $tpl->id }})" class="text-[#092D55] hover:underline font-semibold cursor-pointer">Edit</button>
                                    <button type="button" wire:click="deleteTemplate({{ $tpl->id }})" class="text-rose-600 hover:underline font-semibold cursor-pointer">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No notification templates created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'fcm')
        <div class="space-y-6">
            <!-- FCM Status & Toggle -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-bold text-[#092D55]">Firebase Cloud Messaging (FCM HTTP v1)</h3>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $fcmStatus['is_configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                            {{ $fcmStatus['is_configured'] ? 'Configured' : 'Not Configured' }}
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $fcmStatus['is_enabled'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                            {{ $fcmStatus['is_enabled'] ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">
                        @if ($fcmStatus['client_email_masked'])
                            Service Account: <span class="font-mono">{{ $fcmStatus['client_email_masked'] }}</span>
                        @else
                            Upload your Firebase Service Account JSON to enable Android/Flutter push notifications.
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="testFcmConnection" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-[#092D55] hover:bg-slate-50 cursor-pointer">
                        Test Firebase Connection
                    </button>
                    <button type="button" wire:click="toggleFcm" class="rounded-xl px-4 py-2 text-xs font-bold text-white cursor-pointer {{ $fcmStatus['is_enabled'] ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700' }}">
                        {{ $fcmStatus['is_enabled'] ? 'Disable FCM' : 'Enable FCM' }}
                    </button>
                </div>
            </div>

            <!-- Device Token Overview KPIs -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-slate-500 font-medium">Registered Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-[#092D55]">{{ $deviceStats['total_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-emerald-700 font-medium">Active Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-emerald-700">{{ $deviceStats['active_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-amber-700 font-medium">Anonymous Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-amber-700">{{ $deviceStats['anonymous_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-blue-700 font-medium">Authenticated Devices</p>
                    <p class="mt-1 text-xl font-extrabold text-blue-700">{{ $deviceStats['authenticated_devices'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4">
                    <p class="text-rose-700 font-medium">Invalid / Expired</p>
                    <p class="mt-1 text-xl font-extrabold text-rose-700">{{ $deviceStats['invalid_devices'] ?? 0 }}</p>
                </div>
            </div>

            <!-- Last Success / Failure KPIs -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-1">
                    <p class="font-bold text-emerald-700">Last Successful FCM Notification</p>
                    @if ($fcmStatus['last_successful'])
                        <p class="font-semibold text-[#092D55]">{{ $fcmStatus['last_successful']['title'] }}</p>
                        <p class="text-slate-500">{{ $fcmStatus['last_successful']['at'] }}</p>
                    @else
                        <p class="text-slate-400">No successful FCM deliveries recorded yet.</p>
                    @endif
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-1">
                    <p class="font-bold text-rose-700">Last Failed FCM Notification</p>
                    @if ($fcmStatus['last_failed'])
                        <p class="font-semibold text-[#092D55]">{{ $fcmStatus['last_failed']['title'] }}</p>
                        <p class="text-rose-600">{{ $fcmStatus['last_failed']['error'] ?? 'Delivery failed' }}</p>
                        <p class="text-slate-500">{{ $fcmStatus['last_failed']['at'] }}</p>
                    @else
                        <p class="text-slate-400">No failed FCM deliveries recorded.</p>
                    @endif
                </div>
            </div>

            <!-- Credentials & Test Notification -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <h4 class="text-sm font-bold text-[#092D55]">Firebase Project &amp; Service Account Credentials</h4>
                    <form wire:submit.prevent="saveFcmConfig" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Firebase Project ID *</label>
                            <input type="text" wire:model="fcmProjectId" placeholder="e.g. mistrida-prod" class="w-full rounded-lg border-slate-300 text-xs" required />
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Upload Service Account JSON</label>
                            <input type="file" wire:model="fcmServiceAccountFile" accept=".json,application/json" class="w-full text-xs text-slate-600" />
                            <p class="text-[11px] text-slate-400 mt-1">Credentials are encrypted at rest and never displayed after saving.</p>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Or Paste Service Account JSON</label>
                            <textarea rows="3" wire:model="fcmServiceAccountJson" placeholder='{"type":"service_account",...}' class="w-full rounded-lg border-slate-300 text-xs font-mono"></textarea>
                        </div>
                        @if ($fcmStatus['has_credentials'])
                            <label class="flex items-center gap-2 text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2.5">
                                <input type="checkbox" wire:model="fcmConfirmReplace" class="rounded border-amber-400 text-[#FF7900]" />
                                <span>Confirm replacing existing stored Firebase Service Account credentials</span>
                            </label>
                        @endif
                        <button type="submit" class="rounded-xl bg-[#092D55] text-white px-5 py-2.5 font-bold hover:bg-[#071f3b] cursor-pointer">Save Firebase Settings</button>
                    </form>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 h-fit">
                    <h4 class="text-sm font-bold text-[#092D55]">Send Test Push Notification</h4>
                    <form wire:submit.prevent="sendFcmTestNotification" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Select Partner *</label>
                            <select wire:model="fcmTestPartnerId" class="w-full rounded-lg border-slate-300 text-xs" required>
                                <option value="">Choose a partner...</option>
                                @foreach ($partnersList as $pt)
                                    <option value="{{ $pt->id }}">{{ $pt->name }} ({{ $pt->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="rounded-xl bg-[#FF7900] text-white px-5 py-2.5 font-bold hover:bg-[#e56d00] cursor-pointer">Send Test Notification</button>
                    </form>
                </div>
            </div>

            <!-- Registered Customer Devices -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-[#092D55]">Registered Customer Devices</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Customer</th>
                                <th class="px-4 py-3 text-left">Platform / Device</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Last Notified</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($customerDevices as $dev)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $dev->user?->name }} ({{ $dev->user?->phone }})</td>
                                    <td class="px-4 py-3">{{ strtoupper($dev->platform?->value ?? 'android') }} &middot; {{ $dev->device_name ?? $dev->device_id ?? 'Device #'.$dev->id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $dev->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $dev->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500">{{ $dev->last_notified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="toggleDeviceStatus({{ $dev->id }})" class="font-semibold text-[#092D55] hover:underline cursor-pointer">
                                            {{ $dev->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" wire:click="removeDeviceToken({{ $dev->id }})" class="font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No customer devices registered yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Registered Partner Devices -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-[#092D55]">Registered Partner Devices</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Partner</th>
                                <th class="px-4 py-3 text-left">Platform / Device</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Last Notified</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($partnerDevices as $dev)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $dev->user?->name }} ({{ $dev->user?->phone }})</td>
                                    <td class="px-4 py-3">{{ strtoupper($dev->platform?->value ?? 'android') }} &middot; {{ $dev->device_name ?? $dev->device_id ?? 'Device #'.$dev->id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $dev->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $dev->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500">{{ $dev->last_notified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="toggleDeviceStatus({{ $dev->id }})" class="font-semibold text-[#092D55] hover:underline cursor-pointer">
                                            {{ $dev->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" wire:click="removeDeviceToken({{ $dev->id }})" class="font-semibold text-rose-600 hover:underline cursor-pointer">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No partner devices registered yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Channel Availability (Read-Only from Integrations)</h3>
                <ul class="space-y-2 text-xs">
                    @foreach ($channels as $ch)
                        <li class="rounded-xl bg-[#F4F7FB] p-3 flex items-center justify-between gap-2">
                            <div>
                                <div class="font-semibold text-[#092D55]">{{ $ch['label'] }}</div>
                                <div class="text-[11px] text-slate-500">{{ $ch['note'] }}</div>
                            </div>
                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $ch['operational'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                {{ $ch['operational'] ? 'Operational' : ($ch['enabled'] ? 'Enabled (Config Only)' : 'Disabled') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <h3 class="text-sm font-bold text-[#092D55]">In-App Notification Event Settings</h3>
                <form wire:submit="saveSettings" class="space-y-3 text-xs">
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="bookingCreatedInApp" class="rounded border-slate-300 text-[#FF7900]" /><span>Booking Created (In-App)</span></label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="bookingStatusInApp" class="rounded border-slate-300 text-[#FF7900]" /><span>Booking Status Changed (In-App)</span></label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="paymentConfirmedInApp" class="rounded border-slate-300 text-[#FF7900]" /><span>Payment Confirmed (In-App)</span></label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="kycStatusInApp" class="rounded border-slate-300 text-[#FF7900]" /><span>Mistri KYC Status Updated (In-App)</span></label>
                    <button type="submit" class="rounded-lg bg-[#FF7900] text-white px-4 py-2 font-semibold cursor-pointer">Save Event Settings</button>
                </form>
            </div>
        </div>
    @endif

    @if ($selectedLog)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 space-y-3 shadow-xl text-xs">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="text-sm font-bold text-[#092D55]">Notification #{{ $selectedLog->id }}</h3>
                    <button type="button" wire:click="closeLog" class="rounded px-2 py-1 bg-slate-100 text-slate-700 cursor-pointer">Close</button>
                </div>
                <div><strong>Recipient:</strong> {{ $selectedLog->recipient?->name }} ({{ $selectedLog->recipient_type }})</div>
                <div><strong>Channel / Status:</strong> {{ strtoupper($selectedLog->channel) }} / {{ ucfirst($selectedLog->status) }}</div>
                <div><strong>Title:</strong> {{ $selectedLog->title }}</div>
                <div class="rounded-lg bg-[#F4F7FB] p-3">{{ $selectedLog->message }}</div>
                <div><strong>Provider Response:</strong> {{ $selectedLog->provider_response ?? '—' }}</div>
                @if ($selectedLog->error_message)
                    <div class="text-rose-700"><strong>Error:</strong> {{ $selectedLog->error_message }}</div>
                @endif
            </div>
        </div>
    @endif
</div>
