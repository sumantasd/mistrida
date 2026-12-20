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
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-3xl space-y-4">
            <h2 class="text-base font-bold text-[#092D55]">Send Notification</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Target Audience</label>
                    <select wire:model.live="recipientGroup" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="selected">Selected Recipients</option>
                        <option value="all_customers">All Customers</option>
                        <option value="all_mistris">All Mistris</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Channel</label>
                    <select wire:model="sendChannel" class="w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($channels as $ch)
                            <option value="{{ $ch['key'] }}">{{ $ch['label'] }} {{ $ch['operational'] ? '' : '(Config Pending)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Type</label>
                    <select wire:model="sendType" class="w-full rounded-lg border-slate-300 text-sm">
                        @foreach (\App\Services\Admin\NotificationManagementService::TYPES as $t)
                            <option value="{{ $t }}">{{ ucwords(str_replace('_', ' ', $t)) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($recipientGroup === 'selected')
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Select Recipients (Customers / Mistris)</label>
                    <select wire:model="selectedRecipientIds" multiple size="5" class="w-full rounded-lg border-slate-300 text-xs">
                        @foreach ($recipients as $r)
                            <option value="{{ $r->id }}">{{ $r->name }} ({{ $r->getRoleNames()->implode(', ') }})</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Load Template (Optional)</label>
                <select wire:model.live="sendTemplateId" class="w-full rounded-lg border-slate-300 text-sm">
                    <option value="">Custom Message</option>
                    @foreach ($templates->where('is_active', true) as $tpl)
                        <option value="{{ $tpl->id }}">{{ $tpl->title }} ({{ $tpl->key }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Title</label>
                <input type="text" wire:model="sendTitle" class="w-full rounded-lg border-slate-300 text-sm" />
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Message</label>
                <textarea wire:model="sendMessage" rows="3" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
            </div>

            <div class="flex gap-3">
                <button type="button" wire:click="previewSend" class="rounded-lg bg-[#092D55] text-white px-4 py-2 text-xs font-semibold cursor-pointer">
                    Preview &amp; Confirm
                </button>
            </div>

            @if ($showPreview)
                <div class="rounded-xl bg-[#F4F7FB] border border-slate-300 p-4 space-y-2">
                    <div class="text-xs font-bold text-[#092D55]">Preview ({{ strtoupper($sendChannel) }})</div>
                    <div class="text-sm font-semibold">{{ $sendTitle }}</div>
                    <div class="text-xs text-slate-700">{{ $sendMessage }}</div>
                    <div class="flex gap-2 pt-2">
                        <button type="button" wire:click="sendNotification" class="rounded-lg bg-[#FF7900] text-white px-4 py-2 text-xs font-semibold cursor-pointer">
                            Confirm &amp; Send Now
                        </button>
                        <button type="button" wire:click="$set('showPreview', false)" class="rounded-lg border border-slate-300 px-3 py-2 text-xs cursor-pointer">
                            Cancel
                        </button>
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
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">{{ $editingTemplateId ? 'Edit Template' : 'Create Template' }}</h3>
                <form wire:submit="saveTemplate" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Template Key</label>
                        <input type="text" wire:model="tplKey" placeholder="booking_confirmed" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Title</label>
                        <input type="text" wire:model="tplTitle" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Channel</label>
                        <select wire:model="tplChannel" class="w-full rounded-lg border-slate-300 text-xs">
                            @foreach (\App\Services\Admin\NotificationManagementService::CHANNELS as $ch)
                                <option value="{{ $ch }}">{{ strtoupper($ch) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Content (Supported: &#123;&#123;customer_name&#125;&#125;, &#123;&#123;booking_number&#125;&#125;, &#123;&#123;amount&#125;&#125;)</label>
                        <textarea wire:model="tplContent" rows="3" class="w-full rounded-lg border-slate-300 text-xs"></textarea>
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
                            <th class="px-4 py-3 text-left">Channel</th>
                            <th class="px-4 py-3 text-left">Variables</th>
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
                                <td class="px-4 py-3 uppercase">{{ $tpl->channel }}</td>
                                <td class="px-4 py-3 font-mono text-[11px]">{{ implode(', ', $tpl->variables ?? []) ?: '—' }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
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
