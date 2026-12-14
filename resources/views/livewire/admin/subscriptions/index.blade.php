<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-[#092D55]">Subscriptions Management</h1>
            <p class="text-sm text-slate-500 mt-0.5">Manage customer plans, active memberships, renewals, expiry, and subscription payments.</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="runExpirySweep"
                class="px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 bg-white text-[#092D55] hover:bg-slate-50">
                Run Expiry Sweep
            </button>
            <button type="button" wire:click="setTab('plans')"
                class="px-4 py-2 text-xs font-semibold rounded-lg bg-[#FF7900] text-white hover:bg-[#e56d00]">
                Manage Plans
            </button>
        </div>
    </div>

    @if ($flashMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errorMessage }}</div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Active Plans</p>
            <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['active_plans'] }} <span class="text-xs font-normal text-slate-400">/ {{ $analytics['total_plans'] }}</span></p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Total Subscriptions</p>
            <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['total_subscriptions'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Active Premium</p>
            <p class="text-2xl font-bold text-[#FF7900] mt-1">{{ $analytics['active_premium'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Expiring Soon</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $analytics['expiring_soon'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Expired</p>
            <p class="text-2xl font-bold text-slate-700 mt-1">{{ $analytics['expired_count'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Subscription Revenue</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">₹{{ number_format($analytics['subscription_revenue'], 2) }}</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
        @foreach ([
            'all' => 'All Subscriptions',
            'plans' => 'Subscription Plans',
            'active' => 'Active Subscriptions',
            'expiring' => 'Expiring Soon',
            'expired' => 'Expired Subscriptions',
            'payments' => 'Subscription Payments',
            'settings' => 'Subscription Settings',
        ] as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')"
                class="px-3.5 py-2 text-xs font-semibold rounded-lg transition {{ $activeTab === $key ? 'bg-[#092D55] text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- Subscription Listings (All / Active / Expiring / Expired) -->
    @if (in_array($activeTab, ['all', 'active', 'expiring', 'expired'], true) && $subscriptions)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                <!-- Filters -->
                <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search sub # or customer..."
                        class="rounded-lg border-slate-200 text-xs focus:border-[#092D55] focus:ring-[#092D55]" />
                    <select wire:model.live="planFilter" class="rounded-lg border-slate-200 text-xs">
                        <option value="">All Plans</option>
                        @foreach ($allPlans as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                    @if ($activeTab === 'all')
                        <select wire:model.live="statusFilter" class="rounded-lg border-slate-200 text-xs">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="expired">Expired</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="failed">Failed</option>
                        </select>
                    @endif
                    <input type="date" wire:model.live="dateFrom" class="rounded-lg border-slate-200 text-xs" />
                    <input type="date" wire:model.live="dateTo" class="rounded-lg border-slate-200 text-xs" />
                </div>

                <!-- Table -->
                <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-3">Subscription</th>
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3">Plan</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Validity</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($subscriptions as $sub)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-semibold text-[#092D55]">
                                        {{ $sub->subscription_number }}
                                        <div class="text-[11px] font-normal text-slate-400">{{ $sub->activation_source }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-slate-800">{{ $sub->customer?->name ?? '—' }}</div>
                                        <div class="text-[11px] text-slate-400">{{ $sub->customer?->phone }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-slate-800">{{ $sub->plan?->name ?? '—' }}</div>
                                        <div class="text-[11px] text-slate-400">₹{{ number_format((float) $sub->price_snapshot, 2) }} · {{ $sub->billing_interval_snapshot }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold
                                            {{ $sub->status === 'active' ? 'bg-emerald-100 text-emerald-700' : ($sub->status === 'expired' ? 'bg-slate-100 text-slate-700' : ($sub->status === 'failed' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700')) }}">
                                            {{ ucfirst($sub->status) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">
                                        @if ($sub->ends_at)
                                            Ends {{ $sub->ends_at->timezone('Asia/Kolkata')->format('d M Y') }}
                                        @else
                                            Lifetime Free
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <button type="button" wire:click="selectSubscription({{ $sub->id }})"
                                            class="text-[#092D55] hover:text-[#FF7900] font-semibold">
                                            Details
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-8 text-center text-slate-400">No subscriptions found matching filters.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="p-3 border-t border-slate-100">{{ $subscriptions->links() }}</div>
                </div>
            </div>

            <!-- Right Panel: Manual Activation OR Selected Detail -->
            <div class="space-y-4">
                @if ($selectedSubscription)
                    <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-[#092D55]">{{ $selectedSubscription->subscription_number }}</h3>
                            <button type="button" wire:click="closeDetail" class="text-xs text-slate-400 hover:text-slate-700">Close</button>
                        </div>
                        <div class="text-xs space-y-1 text-slate-600">
                            <p><span class="font-semibold">Customer:</span> {{ $selectedSubscription->customer?->name }} ({{ $selectedSubscription->customer?->phone }})</p>
                            <p><span class="font-semibold">Plan:</span> {{ $selectedSubscription->plan?->name }} (₹{{ number_format((float) $selectedSubscription->price_snapshot, 2) }})</p>
                            <p><span class="font-semibold">Status:</span> {{ ucfirst($selectedSubscription->status) }}</p>
                            <p><span class="font-semibold">Source:</span> {{ $selectedSubscription->activation_source }}</p>
                            @if ($selectedSubscription->manual_reason)
                                <p><span class="font-semibold">Manual Reason:</span> {{ $selectedSubscription->manual_reason }}</p>
                            @endif
                        </div>

                        @if ($selectedSubscription->status === 'active' && $selectedSubscription->billing_interval_snapshot !== 'free')
                            <div class="border-t border-slate-100 pt-3 space-y-2">
                                <label class="block text-xs font-semibold text-slate-700">Manual Deactivation Reason</label>
                                <input type="text" wire:model="deactivateReason" placeholder="Mandatory reason for deactivation..."
                                    class="w-full rounded-lg border-slate-200 text-xs" />
                                <button type="button" wire:click="manualDeactivate"
                                    class="w-full px-3 py-2 rounded-lg bg-red-600 text-white text-xs font-semibold hover:bg-red-700">
                                    Deactivate & Downgrade to Free
                                </button>
                            </div>
                        @endif

                        <div class="border-t border-slate-100 pt-3">
                            <h4 class="text-xs font-bold text-[#092D55] mb-2">History</h4>
                            <div class="space-y-1.5 max-h-48 overflow-y-auto">
                                @foreach ($selectedSubscription->histories as $hist)
                                    <div class="text-[11px] bg-slate-50 rounded p-2">
                                        <div class="font-semibold text-slate-700">{{ $hist->action }} ({{ $hist->to_status }})</div>
                                        @if ($hist->reason)
                                            <div class="text-slate-500">{{ $hist->reason }}</div>
                                        @endif
                                        <div class="text-slate-400">{{ $hist->created_at?->timezone('Asia/Kolkata')->format('d M Y H:i') }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                    <h3 class="text-sm font-bold text-[#092D55]">Manual Admin Activation</h3>
                    <input type="text" wire:model.live.debounce.300ms="manualCustomerQuery" placeholder="Filter customer by name/phone..."
                        class="w-full rounded-lg border-slate-200 text-xs" />
                    <select wire:model="manualCustomerId" class="w-full rounded-lg border-slate-200 text-xs">
                        <option value="">Select Customer</option>
                        @foreach ($customers as $cust)
                            <option value="{{ $cust->id }}">{{ $cust->name }} ({{ $cust->phone }})</option>
                        @endforeach
                    </select>
                    <select wire:model="manualPlanId" class="w-full rounded-lg border-slate-200 text-xs">
                        <option value="">Select Plan</option>
                        @foreach ($allPlans as $p)
                            <option value="{{ $p->id }}">{{ $p->name }} — ₹{{ number_format((float) $p->price, 2) }} ({{ $p->billing_interval }})</option>
                        @endforeach
                    </select>
                    <input type="text" wire:model="manualReason" placeholder="Mandatory audit reason..."
                        class="w-full rounded-lg border-slate-200 text-xs" />
                    <button type="button" wire:click="manualActivate"
                        class="w-full px-3 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold hover:bg-[#072344]">
                        Activate Subscription
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Subscription Plans Tab -->
    @if ($activeTab === 'plans' && $plans)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Interval & Price</th>
                            <th class="px-4 py-3">Benefits</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($plans as $plan)
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[#092D55]">{{ $plan->name }}</div>
                                    <div class="text-[11px] text-slate-400">Slug: {{ $plan->slug }} · Order: {{ $plan->display_order }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold">₹{{ number_format((float) $plan->price, 2) }}</div>
                                    <div class="text-[11px] text-slate-400">{{ ucfirst($plan->billing_interval) }} ({{ $plan->duration_days }}d)</div>
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-600">
                                    {{ $plan->priority_access ? 'Priority Access · ' : '' }}
                                    {{ $plan->booking_priority ? 'Booking Queue · ' : '' }}
                                    {{ $plan->exclusive_offers ? 'Exclusive Offers · ' : '' }}
                                    {{ $plan->special_support ? 'Priority Support' : '' }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $plan->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $plan->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" wire:click="editPlan({{ $plan->id }})" class="text-[#092D55] font-semibold">Edit</button>
                                    <button type="button" wire:click="togglePlan({{ $plan->id }})" class="text-[#FF7900] font-semibold">{{ $plan->is_active ? 'Disable' : 'Enable' }}</button>
                                    @if (! $plan->is_free_default)
                                        <button type="button" wire:click="deletePlan({{ $plan->id }})" class="text-red-600 font-semibold">Delete</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No subscription plans created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="p-3 border-t border-slate-100">{{ $plans->links() }}</div>
            </div>

            <!-- Create / Edit Plan Form -->
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#092D55]">{{ $editingPlanId ? 'Edit Plan' : 'Create Plan' }}</h3>
                    @if ($editingPlanId)
                        <button type="button" wire:click="resetPlanForm" class="text-xs text-slate-500">New Plan</button>
                    @endif
                </div>
                <input type="text" wire:model="planName" placeholder="Plan Name (e.g. Mistri Da Gold Monthly)" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="planSlug" placeholder="Slug (auto if blank)" class="w-full rounded-lg border-slate-200 text-xs" />
                <div class="grid grid-cols-3 gap-2">
                    <select wire:model="planInterval" class="rounded-lg border-slate-200 text-xs">
                        <option value="free">Free</option>
                        <option value="monthly">Monthly</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="yearly">Yearly</option>
                    </select>
                    <input type="number" step="0.01" wire:model="planPrice" placeholder="Price INR" class="rounded-lg border-slate-200 text-xs" />
                    <input type="number" wire:model="planDurationDays" placeholder="Days" class="rounded-lg border-slate-200 text-xs" />
                </div>
                <textarea wire:model="planDescription" rows="2" placeholder="Description" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                <textarea wire:model="planBenefits" rows="2" placeholder="Benefits (one per line)" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                <div class="grid grid-cols-2 gap-2 text-xs text-slate-700">
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="planPriorityAccess" /> Priority Access</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="planBookingPriority" /> Booking Priority</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="planExclusiveOffers" /> Exclusive Offers</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="planSpecialSupport" /> Special Support</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="planIsFreeDefault" /> Free Default</label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="planIsActive" /> Active</label>
                </div>
                <input type="number" wire:model="planDisplayOrder" placeholder="Display Order" class="w-full rounded-lg border-slate-200 text-xs" />
                <button type="button" wire:click="savePlan"
                    class="w-full px-4 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold hover:bg-[#e56d00]">
                    {{ $editingPlanId ? 'Update Plan' : 'Create Plan' }}
                </button>
            </div>
        </div>
    @endif

    <!-- Subscription Payments Tab -->
    @if ($activeTab === 'payments' && $payments)
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Payment #</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3">Subscription</th>
                        <th class="px-4 py-3">Gateway</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $pay)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $pay->payment_number }}</td>
                            <td class="px-4 py-3">{{ $pay->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $pay->customerSubscription?->subscription_number ?? '—' }} ({{ $pay->customerSubscription?->plan?->name ?? '—' }})</td>
                            <td class="px-4 py-3 uppercase">{{ $pay->gateway_key ?? '—' }}</td>
                            <td class="px-4 py-3 font-semibold">₹{{ number_format((float) $pay->amount, 2) }}</td>
                            <td class="px-4 py-3">{{ ucfirst($pay->status->value) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No subscription payments recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3 border-t border-slate-100">{{ $payments->links() }}</div>
        </div>
    @endif

    <!-- Subscription Settings Tab -->
    @if ($activeTab === 'settings')
        <div class="max-w-xl bg-white rounded-xl border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-bold text-[#092D55]">Subscription Settings</h3>
            <label class="flex items-center gap-2 text-xs text-slate-700">
                <input type="checkbox" wire:model="subscriptionsEnabled" /> Enable Customer Subscriptions Module
            </label>
            <label class="flex items-center gap-2 text-xs text-slate-700">
                <input type="checkbox" wire:model="allowCustomerCancellation" /> Allow Customer Self-Cancellation
            </label>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Expiry Reminder Window (Days Before Expiry)</label>
                <input type="number" min="1" max="30" wire:model="expiryReminderDays" class="w-40 rounded-lg border-slate-200 text-xs" />
            </div>
            <button type="button" wire:click="saveSettings"
                class="px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold hover:bg-[#072344]">
                Save Settings
            </button>
        </div>
    @endif
</div>
