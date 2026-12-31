<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-[#092D55] text-white rounded-xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="text-xs uppercase tracking-wider text-slate-300">Central Online Payment Gateway Switch</div>
            <div class="mt-1 text-lg font-bold">
                @if ($publicConfig['online_payment_enabled'] ?? false)
                    Active Gateway: <span class="text-[#FF7900] uppercase">{{ $publicConfig['active_online_gateway'] }}</span>
                    <span class="ml-2 text-xs font-normal px-2 py-0.5 rounded bg-white/10 uppercase">{{ $publicConfig['active_environment'] }}</span>
                @else
                    No Online Gateway Active (Cash on Service Only)
                @endif
            </div>
            <p class="mt-1 text-xs text-slate-300">
                Only one online gateway can be active at a time. Existing pending/initiated payments retain their original provider. Cash on Service remains {{ ($publicConfig['cash_on_service_enabled'] ?? true) ? 'Enabled' : 'Disabled' }}.
            </p>
        </div>
        <div class="text-right text-xs text-slate-300">
            <div>Initial Preferred Provider: <strong class="text-white">PhonePe</strong></div>
            <div>Public Config Endpoint: <code class="text-amber-300">/api/v1/payments/config</code></div>
        </div>
    </div>

    {{-- Independent Purpose-Level Payment Controls --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="rounded-xl bg-white border border-slate-200 p-4 flex items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold text-[#092D55]">Customer Online Booking Payment</p>
                <p class="text-[11px] text-slate-500 mt-0.5">Default disabled. Cash / UPI on Service remains available.</p>
            </div>
            <button type="button" wire:click="toggleCustomerBookingOnline"
                class="rounded-lg px-3 py-1.5 text-xs font-bold cursor-pointer {{ ($publicConfig['customer_booking_online_payment_enabled'] ?? false) ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700' }}">
                {{ ($publicConfig['customer_booking_online_payment_enabled'] ?? false) ? 'Enabled' : 'Disabled' }}
            </button>
        </div>

        <div class="rounded-xl bg-white border border-slate-200 p-4 flex items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold text-[#092D55]">Subscription Online Payment</p>
                <p class="text-[11px] text-slate-500 mt-0.5">Independent control for Customer &amp; Partner plans.</p>
            </div>
            <button type="button" wire:click="toggleSubscriptionOnline"
                class="rounded-lg px-3 py-1.5 text-xs font-bold cursor-pointer {{ ($publicConfig['subscription_online_payment_enabled'] ?? false) ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700' }}">
                {{ ($publicConfig['subscription_online_payment_enabled'] ?? false) ? 'Enabled' : 'Disabled' }}
            </button>
        </div>

        <div class="rounded-xl bg-white border border-slate-200 p-4 flex items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold text-[#092D55]">Partner Wallet Recharge</p>
                <p class="text-[11px] text-slate-500 mt-0.5">Uses active gateway independently of booking checkout.</p>
            </div>
            <span class="rounded-lg px-3 py-1.5 text-xs font-bold {{ ($publicConfig['wallet_recharge_online_payment_enabled'] ?? false) ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                {{ ($publicConfig['wallet_recharge_online_payment_enabled'] ?? false) ? 'Active' : 'No Gateway' }}
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        @foreach ($providers as $provider)
            @php($key = $provider['provider_key'])
            <div class="bg-white rounded-xl border {{ $provider['is_active'] ? 'border-[#FF7900] ring-1 ring-[#FF7900]' : 'border-slate-200' }} p-5 flex flex-col justify-between space-y-4">
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-bold text-[#092D55]">{{ $provider['label'] }}</h3>
                                @if ($key === 'phonepe')
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-amber-100 text-amber-800">Preferred</span>
                                @endif
                            </div>
                            <div class="text-xs text-slate-500 mt-0.5">
                                v{{ $provider['version'] }} • {{ strtoupper($provider['environment']) }}
                                @if ($provider['updated_at'])
                                    • Updated {{ \Carbon\Carbon::parse($provider['updated_at'])->diffForHumans() }}
                                @endif
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $provider['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                            {{ $provider['is_active'] ? 'Active' : 'Inactive' }}
                        </span>
                    </div>

                    <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs space-y-1">
                        <div class="font-semibold text-slate-700">Webhook URL</div>
                        <div class="font-mono text-slate-600 break-all">{{ $provider['webhook_url'] }}</div>
                        @if ($provider['last_test_status'])
                            <div class="pt-1 border-t border-slate-200 mt-1">
                                Last Test ({{ $provider['last_test_environment'] }}):
                                <span class="font-semibold {{ $provider['last_test_status'] === 'passed' ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ strtoupper($provider['last_test_status']) }}
                                </span>
                                — {{ $provider['last_test_message'] }}
                            </div>
                        @endif
                    </div>

                    @if ($provider['credentials_unreadable'] ?? false)
                        <div class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs text-rose-800 space-y-1">
                            <p class="font-bold">Reconfiguration Required</p>
                            <p>Stored credentials could not be decrypted with the current application key. Enter replacement credentials below and click Save Credentials.</p>
                        </div>
                    @endif

                    <form wire:submit="saveProvider('{{ $key }}')" class="space-y-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Environment</label>
                            <select wire:model="forms.{{ $key }}.environment" class="w-full rounded-lg border-slate-300 text-sm">
                                <option value="sandbox">Sandbox / Pre-Prod</option>
                                <option value="production">Production (Live)</option>
                            </select>
                        </div>

                        @if ($key === 'phonepe')
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Merchant ID <span class="text-slate-400">{{ $provider['masked_fields']['merchant_id'] ?? 'Not set' }}</span></label>
                                <input type="text" wire:model="forms.phonepe.merchant_id" placeholder="Enter to update" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Client ID <span class="text-slate-400">{{ $provider['masked_fields']['client_id'] ?? '' }}</span></label>
                                    <input type="text" wire:model="forms.phonepe.client_id" placeholder="Client ID" class="w-full rounded-lg border-slate-300 text-sm" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Client Version</label>
                                    <input type="text" wire:model="forms.phonepe.client_version" placeholder="1" class="w-full rounded-lg border-slate-300 text-sm" />
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Client Secret <span class="text-slate-400">{{ $provider['masked_fields']['client_secret'] ?? 'Not set' }}</span></label>
                                <input type="password" wire:model="forms.phonepe.client_secret" placeholder="Enter new client secret" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Webhook User</label>
                                    <input type="text" wire:model="forms.phonepe.webhook_username" placeholder="Optional SHA user" class="w-full rounded-lg border-slate-300 text-sm" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Webhook Pass</label>
                                    <input type="password" wire:model="forms.phonepe.webhook_password" placeholder="Optional SHA pass" class="w-full rounded-lg border-slate-300 text-sm" />
                                </div>
                            </div>
                        @elseif ($key === 'cashfree')
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">App ID / Client ID <span class="text-slate-400">{{ $provider['masked_fields']['client_id'] ?? 'Not set' }}</span></label>
                                <input type="text" wire:model="forms.cashfree.client_id" placeholder="Enter App ID" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Client Secret <span class="text-slate-400">{{ $provider['masked_fields']['client_secret'] ?? 'Not set' }}</span></label>
                                <input type="password" wire:model="forms.cashfree.client_secret" placeholder="Enter Client Secret" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Webhook Secret (Optional) <span class="text-slate-400">{{ $provider['masked_fields']['webhook_secret'] ?? '' }}</span></label>
                                <input type="password" wire:model="forms.cashfree.webhook_secret" placeholder="Defaults to Client Secret" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                        @else
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Key ID <span class="text-slate-400">{{ $provider['masked_fields']['key_id'] ?? 'Not set' }}</span></label>
                                <input type="text" wire:model="forms.razorpay.key_id" placeholder="rzp_test_..." class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Key Secret <span class="text-slate-400">{{ $provider['masked_fields']['key_secret'] ?? 'Not set' }}</span></label>
                                <input type="password" wire:model="forms.razorpay.key_secret" placeholder="Enter Key Secret" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Webhook Secret <span class="text-slate-400">{{ $provider['masked_fields']['webhook_secret'] ?? 'Not set' }}</span></label>
                                <input type="password" wire:model="forms.razorpay.webhook_secret" placeholder="Enter Webhook Secret" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Callback / Return URL</label>
                            <input type="url" wire:model="forms.{{ $key }}.callback_url" placeholder="https://mistrida.in/payments/callback" class="w-full rounded-lg border-slate-300 text-sm" />
                        </div>

                        <div class="flex flex-wrap gap-2 pt-2">
                            @can('payments.gateway.manage')
                                <button type="submit" class="rounded-lg bg-[#092D55] hover:bg-[#061D36] text-white px-3 py-1.5 text-xs font-semibold">
                                    Save Credentials
                                </button>
                            @endcan
                            @can('payments.gateway.test')
                                <button type="button" wire:click="testProvider('{{ $key }}')" class="rounded-lg border border-slate-300 hover:bg-slate-50 text-slate-700 px-3 py-1.5 text-xs font-semibold">
                                    Test Connection
                                </button>
                            @endcan
                            @can('payments.gateway.activate')
                                @if ($provider['is_active'])
                                    <button type="button" wire:click="deactivateProvider('{{ $key }}')" class="rounded-lg bg-rose-600 hover:bg-rose-700 text-white px-3 py-1.5 text-xs font-semibold">
                                        Deactivate
                                    </button>
                                @else
                                    <button type="button" wire:click="activateProvider('{{ $key }}')" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white px-3 py-1.5 text-xs font-semibold">
                                        Set Active
                                    </button>
                                @endif
                            @endcan
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-bold text-[#092D55] mb-3">Configuration History & Rollback</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 text-left">Provider</th>
                            <th class="px-3 py-2 text-left">Action</th>
                            <th class="px-3 py-2 text-left">Env / Ver</th>
                            <th class="px-3 py-2 text-left">Actor</th>
                            <th class="px-3 py-2 text-right">Rollback</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($histories as $hist)
                            <tr>
                                <td class="px-3 py-2 font-semibold uppercase">{{ $hist->provider_key }}</td>
                                <td class="px-3 py-2 capitalize">{{ str_replace('_', ' ', $hist->action) }}</td>
                                <td class="px-3 py-2">{{ $hist->environment }} (v{{ $hist->version }})</td>
                                <td class="px-3 py-2">{{ $hist->updater?->name ?? 'System' }}</td>
                                <td class="px-3 py-2 text-right">
                                    @can('payments.gateway.manage')
                                        <button wire:click="rollback({{ $hist->id }})" class="text-[#FF7900] hover:underline font-semibold">
                                            Restore
                                        </button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">No configuration history yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-bold text-[#092D55] mb-3">Recent Webhook Events</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 text-left">Provider</th>
                            <th class="px-3 py-2 text-left">Event</th>
                            <th class="px-3 py-2 text-left">Order #</th>
                            <th class="px-3 py-2 text-left">Status</th>
                            <th class="px-3 py-2 text-left">Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($webhookLogs as $log)
                            <tr>
                                <td class="px-3 py-2 font-semibold uppercase">{{ $log->provider_key }}</td>
                                <td class="px-3 py-2">{{ $log->event_type }}</td>
                                <td class="px-3 py-2 font-mono">{{ $log->gateway_order_id ?? '—' }}</td>
                                <td class="px-3 py-2 capitalize">{{ $log->processing_status }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ $log->created_at?->format('d M, H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">No webhooks received yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
