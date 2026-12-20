<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-[#092D55]">Subscriptions Management</h1>
            <p class="text-sm text-slate-500 mt-0.5">Manage separate Customer &amp; Partner plans, custom durations, memberships, renewals, expiry, and subscription payments.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="runExpirySweep"
                class="px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 bg-white text-[#092D55] hover:bg-slate-50">
                Run Expiry Sweep
            </button>
            <button type="button" wire:click="setTab('customer_plans'); resetPlanForm('customer')"
                class="px-3.5 py-2 text-xs font-semibold rounded-lg border border-[#092D55] text-[#092D55] bg-white hover:bg-slate-50">
                Customer Plans
            </button>
            <button type="button" wire:click="setTab('partner_plans'); resetPlanForm('partner')"
                class="px-4 py-2 text-xs font-semibold rounded-lg bg-[#FF7900] text-white hover:bg-[#e56d00]">
                Partner Plans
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
            <p class="text-xs font-medium text-slate-500">Customer Plans</p>
            <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['customer_plans'] }}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">{{ $analytics['active_premium'] }} active premium</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Partner Plans</p>
            <p class="text-2xl font-bold text-[#FF7900] mt-1">{{ $analytics['partner_plans'] }}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">{{ $analytics['active_partner_subscriptions'] }} active partners</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Customer Subs</p>
            <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['total_subscriptions'] }}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">₹{{ number_format($analytics['customer_subscription_revenue'], 2) }} rev</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Expiring Soon</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $analytics['expiring_soon'] + $analytics['partner_expiring_soon'] }}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">{{ $analytics['expiring_soon'] }} cust · {{ $analytics['partner_expiring_soon'] }} partner</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Expired</p>
            <p class="text-2xl font-bold text-slate-700 mt-1">{{ $analytics['expired_count'] + $analytics['partner_expired_count'] }}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">{{ $analytics['expired_count'] }} cust · {{ $analytics['partner_expired_count'] }} partner</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-medium text-slate-500">Total Sub Revenue</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">₹{{ number_format($analytics['subscription_revenue'], 2) }}</p>
            <p class="text-[11px] text-slate-400 mt-0.5">₹{{ number_format($analytics['partner_subscription_revenue'], 2) }} partner</p>
        </div>
    </div>

    <!-- 9 Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
        @foreach ([
            'overview' => 'Overview',
            'customer_plans' => 'Customer Plans',
            'partner_plans' => 'Partner Plans',
            'customer_subscriptions' => 'Customer Subscriptions',
            'partner_subscriptions' => 'Partner Subscriptions',
            'expiring' => 'Expiring Soon',
            'expired' => 'Expired Subscriptions',
            'payments' => 'Subscription Payments',
            'settings' => 'Subscription Settings',
        ] as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')"
                class="px-3.5 py-2 text-xs font-semibold rounded-lg transition {{ $currentTab === $key ? 'bg-[#092D55] text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- OVERVIEW TAB -->
    @if ($currentTab === 'overview')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-[#092D55]">Customer Subscription Summary</h3>
                        <p class="text-xs text-slate-500">Priority booking &amp; customer membership tiers</p>
                    </div>
                    <button type="button" wire:click="setTab('customer_plans'); resetPlanForm('customer')" class="text-xs font-semibold text-[#FF7900] hover:underline">Manage Customer Plans →</button>
                </div>
                <div class="grid grid-cols-3 gap-3 text-center">
                    <div class="rounded-lg bg-slate-50 p-3 border border-slate-100">
                        <p class="text-[11px] text-slate-500">Plans</p>
                        <p class="text-lg font-bold text-[#092D55]">{{ $analytics['customer_plans'] }}</p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 border border-slate-100">
                        <p class="text-[11px] text-slate-500">Active Premium</p>
                        <p class="text-lg font-bold text-[#FF7900]">{{ $analytics['active_premium'] }}</p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 border border-slate-100">
                        <p class="text-[11px] text-slate-500">Revenue</p>
                        <p class="text-lg font-bold text-emerald-600">₹{{ number_format($analytics['customer_subscription_revenue'], 0) }}</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-[#092D55]">Partner Subscription Summary</h3>
                        <p class="text-xs text-slate-500">Featured/Premium badges &amp; search ranking boost plans</p>
                    </div>
                    <button type="button" wire:click="setTab('partner_plans'); resetPlanForm('partner')" class="text-xs font-semibold text-[#FF7900] hover:underline">Manage Partner Plans →</button>
                </div>
                <div class="grid grid-cols-3 gap-3 text-center">
                    <div class="rounded-lg bg-slate-50 p-3 border border-slate-100">
                        <p class="text-[11px] text-slate-500">Plans</p>
                        <p class="text-lg font-bold text-[#092D55]">{{ $analytics['partner_plans'] }}</p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 border border-slate-100">
                        <p class="text-[11px] text-slate-500">Active Partners</p>
                        <p class="text-lg font-bold text-[#FF7900]">{{ $analytics['active_partner_subscriptions'] }}</p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 border border-slate-100">
                        <p class="text-[11px] text-slate-500">Revenue</p>
                        <p class="text-lg font-bold text-emerald-600">₹{{ number_format($analytics['partner_subscription_revenue'], 0) }}</p>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- CUSTOMER / PARTNER PLANS TAB -->
    @if (in_array($currentTab, ['customer_plans', 'partner_plans'], true) && $plans)
        @php $isPartnerPlanTab = $currentTab === 'partner_plans'; @endphp
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#092D55]">
                        {{ $isPartnerPlanTab ? 'Partner Subscription Plans' : 'Customer Subscription Plans' }}
                    </h3>
                    <button type="button" wire:click="resetPlanForm('{{ $isPartnerPlanTab ? 'partner' : 'customer' }}')"
                        class="text-xs font-semibold text-[#FF7900] hover:underline">+ New {{ $isPartnerPlanTab ? 'Partner' : 'Customer' }} Plan</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Plan</th>
                                <th class="px-4 py-3 text-left font-semibold">Duration / Price</th>
                                <th class="px-4 py-3 text-left font-semibold">Benefits</th>
                                <th class="px-4 py-3 text-left font-semibold">Status</th>
                                <th class="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($plans as $plan)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-[#092D55]">{{ $plan->name }}
                                            @if ($plan->is_free_default)
                                                <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px]">Default Free</span>
                                            @endif
                                            @if ($plan->is_featured_plan)
                                                <span class="ml-1 px-1.5 py-0.5 rounded bg-orange-100 text-[#FF7900] text-[10px]">Popular</span>
                                            @endif
                                        </p>
                                        <p class="text-[11px] text-slate-400">slug: {{ $plan->slug }} · order {{ $plan->display_order }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-slate-800">{{ $plan->duration_days }} days</p>
                                        <p class="text-[#FF7900] font-bold">₹{{ number_format((float) $plan->price, 2) }}</p>
                                        <p class="text-[10px] text-slate-400">{{ ucfirst($plan->billing_interval) }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap gap-1">
                                            @if ($isPartnerPlanTab)
                                                @if ($plan->featured_badge)<span class="px-1.5 py-0.5 rounded bg-orange-50 text-[#FF7900] text-[10px]">Featured Badge</span>@endif
                                                @if ($plan->premium_badge)<span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px]">Premium Badge</span>@endif
                                                @if ($plan->profile_visibility_boost)<span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px]">Visibility Boost</span>@endif
                                                @if ($plan->search_priority)<span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px]">Search Priority</span>@endif
                                            @else
                                                @if ($plan->priority_access)<span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px]">Priority Access</span>@endif
                                                @if ($plan->exclusive_offers)<span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px]">Exclusive Offers</span>@endif
                                                @if ($plan->special_support)<span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px]">Special Support</span>@endif
                                                @if ($plan->booking_priority)<span class="px-1.5 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px]">Booking Priority</span>@endif
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $plan->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $plan->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" wire:click="editPlan({{ $plan->id }})" class="font-semibold text-[#092D55] hover:underline">Edit</button>
                                        @if (! $plan->is_free_default)
                                            <button type="button" wire:click="togglePlan({{ $plan->id }})" class="font-semibold text-[#FF7900] hover:underline">
                                                {{ $plan->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                            <button type="button" wire:click="deletePlan({{ $plan->id }})" class="font-semibold text-red-600 hover:underline">Delete</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No {{ $isPartnerPlanTab ? 'partner' : 'customer' }} plans created yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100">{{ $plans->links() }}</div>
            </div>

            <!-- Plan Editor -->
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">
                    {{ $editingPlanId ? 'Edit Plan' : ('Create '.($isPartnerPlanTab ? 'Partner' : 'Customer').' Plan') }}
                </h3>
                <form wire:submit.prevent="savePlan" class="space-y-3 text-xs">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Plan Name *</label>
                        <input type="text" wire:model="planName" placeholder="e.g. {{ $isPartnerPlanTab ? 'Partner Growth 30' : 'Mistri Da Plus 30' }}" class="w-full rounded-lg border-slate-200 text-xs" required />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Slug</label>
                            <input type="text" wire:model="planSlug" placeholder="auto-generated" class="w-full rounded-lg border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Custom Duration (Days) *</label>
                            <input type="number" min="1" wire:model="planDurationDays" class="w-full rounded-lg border-slate-200 text-xs" required />
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Price (₹) *</label>
                            <input type="number" step="0.01" min="0" wire:model="planPrice" class="w-full rounded-lg border-slate-200 text-xs" required />
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Interval Label</label>
                            <select wire:model="planInterval" class="w-full rounded-lg border-slate-200 text-xs">
                                <option value="custom">Custom Days</option>
                                <option value="monthly">Monthly</option>
                                <option value="quarterly">Quarterly</option>
                                <option value="yearly">Yearly</option>
                                <option value="free">Free</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Order</label>
                            <input type="number" min="0" wire:model="planDisplayOrder" class="w-full rounded-lg border-slate-200 text-xs" />
                        </div>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Description</label>
                        <textarea rows="2" wire:model="planDescription" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Benefit Highlights (one per line)</label>
                        <textarea rows="3" wire:model="planBenefits" placeholder="Priority booking dispatch&#10;Verified featured badge" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                    </div>

                    @if ($isPartnerPlanTab)
                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planFeaturedBadge" class="rounded border-slate-300 text-[#FF7900]" /> Featured Badge</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planPremiumBadge" class="rounded border-slate-300 text-[#FF7900]" /> Premium Badge</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planProfileVisibilityBoost" class="rounded border-slate-300 text-[#FF7900]" /> Visibility Boost</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planSearchPriority" class="rounded border-slate-300 text-[#FF7900]" /> Search Priority</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planBookingPriority" class="rounded border-slate-300 text-[#FF7900]" /> Booking Priority</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planIsFeaturedPlan" class="rounded border-slate-300 text-[#FF7900]" /> Highlight Plan</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planIsActive" class="rounded border-slate-300 text-[#FF7900]" /> Active</label>
                        </div>
                    @else
                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planPriorityAccess" class="rounded border-slate-300 text-[#FF7900]" /> Priority Access</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planExclusiveOffers" class="rounded border-slate-300 text-[#FF7900]" /> Exclusive Offers</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planSpecialSupport" class="rounded border-slate-300 text-[#FF7900]" /> Special Support</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planBookingPriority" class="rounded border-slate-300 text-[#FF7900]" /> Booking Priority</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planIsFeaturedPlan" class="rounded border-slate-300 text-[#FF7900]" /> Highlight Plan</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planIsFreeDefault" class="rounded border-slate-300 text-[#FF7900]" /> Free Default</label>
                            <label class="flex items-center gap-2"><input type="checkbox" wire:model="planIsActive" class="rounded border-slate-300 text-[#FF7900]" /> Active</label>
                        </div>
                    @endif

                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="flex-1 py-2.5 rounded-lg bg-[#092D55] text-white font-semibold hover:bg-[#071f3b]">Save Plan</button>
                        @if ($editingPlanId)
                            <button type="button" wire:click="resetPlanForm('{{ $isPartnerPlanTab ? 'partner' : 'customer' }}')" class="px-3 py-2.5 rounded-lg border border-slate-200 text-slate-600">Cancel</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- CUSTOMER SUBSCRIPTIONS / EXPIRING / EXPIRED -->
    @if (in_array($currentTab, ['customer_subscriptions', 'active', 'expiring', 'expired'], true) && $subscriptions)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search sub # or customer..."
                        class="rounded-lg border-slate-200 text-xs focus:border-[#092D55] focus:ring-[#092D55]" />
                    <select wire:model.live="planFilter" class="rounded-lg border-slate-200 text-xs">
                        <option value="">All Customer Plans</option>
                        @foreach ($allPlans->where('user_type', 'customer') as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                    @if ($currentTab === 'customer_subscriptions')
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

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/70">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[#092D55]">Customer Subscriptions</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-slate-600 uppercase">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Sub #</th>
                                    <th class="px-4 py-3 text-left font-semibold">Customer</th>
                                    <th class="px-4 py-3 text-left font-semibold">Plan</th>
                                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                                    <th class="px-4 py-3 text-left font-semibold">Validity</th>
                                    <th class="px-4 py-3 text-right font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($subscriptions as $sub)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-3 font-mono font-semibold text-[#092D55]">{{ $sub->subscription_number }}</td>
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-slate-800">{{ $sub->customer?->name ?? 'Customer #'.$sub->customer_id }}</p>
                                            <p class="text-[11px] text-slate-500">{{ $sub->customer?->phone }}</p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-slate-800">{{ $sub->plan?->name }}</p>
                                            <p class="text-[11px] text-slate-500">{{ $sub->duration_days_snapshot }}d · ₹{{ number_format((float) $sub->price_snapshot, 2) }}</p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ match ($sub->status) {
                                                'active' => 'bg-emerald-100 text-emerald-700',
                                                'pending' => 'bg-amber-100 text-amber-700',
                                                'expired' => 'bg-slate-200 text-slate-700',
                                                'cancelled' => 'bg-rose-100 text-rose-700',
                                                default => 'bg-red-100 text-red-700',
                                            } }}">{{ ucfirst($sub->status) }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-[11px] text-slate-600">
                                            {{ $sub->ends_at ? $sub->ends_at->timezone('Asia/Kolkata')->format('d M Y') : 'Lifetime / Free' }}
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <button type="button" wire:click="selectSubscription({{ $sub->id }})" class="font-semibold text-[#FF7900] hover:underline">View</button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No customer subscriptions found.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t border-slate-100">{{ $subscriptions->links() }}</div>
                </div>
            </div>

            <!-- Manual Customer Activation -->
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4 h-fit">
                <h3 class="text-sm font-bold text-[#092D55]">Manual Customer Activation</h3>
                <form wire:submit.prevent="manualActivate" class="space-y-3 text-xs">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Search Customer</label>
                        <input type="text" wire:model.live.debounce.300ms="manualCustomerQuery" placeholder="Name or phone..." class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Customer *</label>
                        <select wire:model="manualCustomerId" class="w-full rounded-lg border-slate-200 text-xs" required>
                            <option value="">Select customer...</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Customer Plan *</label>
                        <select wire:model="manualPlanId" class="w-full rounded-lg border-slate-200 text-xs" required>
                            <option value="">Select plan...</option>
                            @foreach ($allPlans->where('user_type', 'customer')->where('is_active', true) as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} — {{ $p->duration_days }}d (₹{{ number_format((float) $p->price, 0) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Reason *</label>
                        <textarea rows="2" wire:model="manualReason" placeholder="Support grant / offline payment..." class="w-full rounded-lg border-slate-200 text-xs" required></textarea>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-lg bg-[#FF7900] text-white font-semibold hover:bg-[#e56d00]">Activate Customer Plan</button>
                </form>
            </div>
        </div>
    @endif

    <!-- PARTNER SUBSCRIPTIONS (shown on partner_subscriptions, expiring, expired) -->
    @if (in_array($currentTab, ['partner_subscriptions', 'expiring', 'expired'], true) && $partnerSubscriptions)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                @if ($currentTab === 'partner_subscriptions')
                    <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search psub # or partner..."
                            class="rounded-lg border-slate-200 text-xs focus:border-[#092D55] focus:ring-[#092D55]" />
                        <select wire:model.live="planFilter" class="rounded-lg border-slate-200 text-xs">
                            <option value="">All Partner Plans</option>
                            @foreach ($allPlans->where('user_type', 'partner') as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="statusFilter" class="rounded-lg border-slate-200 text-xs">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="expired">Expired</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="failed">Failed</option>
                        </select>
                        <input type="date" wire:model.live="dateFrom" class="rounded-lg border-slate-200 text-xs" />
                        <input type="date" wire:model.live="dateTo" class="rounded-lg border-slate-200 text-xs" />
                    </div>
                @endif

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/70">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[#092D55]">Partner Subscriptions</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-slate-600 uppercase">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Sub #</th>
                                    <th class="px-4 py-3 text-left font-semibold">Partner</th>
                                    <th class="px-4 py-3 text-left font-semibold">Plan</th>
                                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                                    <th class="px-4 py-3 text-left font-semibold">Expires</th>
                                    <th class="px-4 py-3 text-right font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($partnerSubscriptions as $pSub)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-3 font-mono font-semibold text-[#092D55]">{{ $pSub->subscription_number }}</td>
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-slate-800">{{ $pSub->partner?->name ?? 'Partner #'.$pSub->partner_id }}</p>
                                            <p class="text-[11px] text-slate-500">{{ $pSub->partner?->phone }}</p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-slate-800">{{ $pSub->plan?->name }}</p>
                                            <p class="text-[11px] text-slate-500">{{ $pSub->duration_days_snapshot }}d · ₹{{ number_format((float) $pSub->price_snapshot, 2) }}</p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ match ($pSub->status) {
                                                'active' => 'bg-emerald-100 text-emerald-700',
                                                'pending' => 'bg-amber-100 text-amber-700',
                                                'expired' => 'bg-slate-200 text-slate-700',
                                                'cancelled' => 'bg-rose-100 text-rose-700',
                                                default => 'bg-red-100 text-red-700',
                                            } }}">{{ ucfirst($pSub->status) }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-[11px] text-slate-600">
                                            {{ $pSub->ends_at ? $pSub->ends_at->timezone('Asia/Kolkata')->format('d M Y') : '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <button type="button" wire:click="selectPartnerSubscription({{ $pSub->id }})" class="font-semibold text-[#FF7900] hover:underline">Manage</button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No partner subscriptions found.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t border-slate-100">{{ $partnerSubscriptions->links() }}</div>
                </div>
            </div>

            @if ($currentTab === 'partner_subscriptions')
                <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4 h-fit">
                    <h3 class="text-sm font-bold text-[#092D55]">Manual Partner Activation</h3>
                    <form wire:submit.prevent="manualActivatePartner" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Search Partner</label>
                            <input type="text" wire:model.live.debounce.300ms="manualPartnerQuery" placeholder="Name or phone..." class="w-full rounded-lg border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Partner *</label>
                            <select wire:model="manualPartnerId" class="w-full rounded-lg border-slate-200 text-xs" required>
                                <option value="">Select partner...</option>
                                @foreach ($partners as $pt)
                                    <option value="{{ $pt->id }}">{{ $pt->name }} ({{ $pt->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Partner Plan *</label>
                            <select wire:model="manualPartnerPlanId" class="w-full rounded-lg border-slate-200 text-xs" required>
                                <option value="">Select partner plan...</option>
                                @foreach ($allPlans->where('user_type', 'partner')->where('is_active', true) as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} — {{ $p->duration_days }}d (₹{{ number_format((float) $p->price, 0) }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Reason *</label>
                            <textarea rows="2" wire:model="manualPartnerReason" placeholder="Promotional grant / offline payment..." class="w-full rounded-lg border-slate-200 text-xs" required></textarea>
                        </div>
                        <button type="submit" class="w-full py-2.5 rounded-lg bg-[#FF7900] text-white font-semibold hover:bg-[#e56d00]">Activate Partner Plan</button>
                    </form>
                </div>
            @endif
        </div>
    @endif

    <!-- SUBSCRIPTION PAYMENTS TAB -->
    @if ($currentTab === 'payments' && $payments)
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">Payment #</th>
                            <th class="px-4 py-3 text-left font-semibold">Subscriber</th>
                            <th class="px-4 py-3 text-left font-semibold">Plan</th>
                            <th class="px-4 py-3 text-left font-semibold">Gateway</th>
                            <th class="px-4 py-3 text-left font-semibold">Amount</th>
                            <th class="px-4 py-3 text-left font-semibold">Status</th>
                            <th class="px-4 py-3 text-left font-semibold">Paid At</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($payments as $pay)
                            <tr>
                                <td class="px-4 py-3 font-mono font-semibold text-[#092D55]">{{ $pay->payment_number }}</td>
                                <td class="px-4 py-3">
                                    @if ($pay->partner_subscription_id)
                                        <span class="px-1.5 py-0.5 rounded bg-orange-50 text-[#FF7900] text-[10px] font-semibold mr-1">Partner</span>
                                        {{ $pay->mistri?->name }} ({{ $pay->mistri?->phone }})
                                    @else
                                        <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold mr-1">Customer</span>
                                        {{ $pay->customer?->name }} ({{ $pay->customer?->phone }})
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $pay->partnerSubscription?->plan?->name ?? $pay->customerSubscription?->plan?->name ?? '—' }}</td>
                                <td class="px-4 py-3 uppercase">{{ $pay->gateway_key }}</td>
                                <td class="px-4 py-3 font-semibold">₹{{ number_format((float) $pay->amount, 2) }}</td>
                                <td class="px-4 py-3">{{ ucfirst($pay->status->value) }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $pay->paid_at ? $pay->paid_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No subscription payments recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100">{{ $payments->links() }}</div>
        </div>
    @endif

    <!-- SETTINGS TAB -->
    @if ($currentTab === 'settings')
        <div class="bg-white rounded-xl border border-slate-200 p-6 max-w-xl">
            <h3 class="text-base font-bold text-[#092D55] mb-4">Subscription System Settings</h3>
            <form wire:submit.prevent="saveSettings" class="space-y-4 text-xs">
                <label class="flex items-center gap-2.5">
                    <input type="checkbox" wire:model="subscriptionsEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                    <span class="font-medium text-slate-800">Enable Customer &amp; Partner Subscription Purchases</span>
                </label>
                <label class="flex items-center gap-2.5">
                    <input type="checkbox" wire:model="allowCustomerCancellation" class="rounded border-slate-300 text-[#FF7900]" />
                    <span class="font-medium text-slate-800">Allow Customers to Cancel Subscriptions</span>
                </label>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Expiry Reminder Lead Days (1–30)</label>
                    <input type="number" min="1" max="30" wire:model="expiryReminderDays" class="w-40 rounded-lg border-slate-200 text-xs" />
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-lg bg-[#092D55] text-white font-semibold hover:bg-[#071f3b]">Save Settings</button>
            </form>
        </div>
    @endif

    <!-- CUSTOMER SUBSCRIPTION DETAIL MODAL -->
    @if ($selectedSubscription)
        <div class="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 text-xs">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-[#092D55]">{{ $selectedSubscription->subscription_number }}</h3>
                        <p class="text-slate-500">{{ $selectedSubscription->customer?->name }} · {{ $selectedSubscription->plan?->name }}</p>
                    </div>
                    <button type="button" wire:click="closeDetail" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600">Close</button>
                </div>
                <div class="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl">
                    <div><span class="text-slate-500">Status:</span> <strong>{{ ucfirst($selectedSubscription->status) }}</strong></div>
                    <div><span class="text-slate-500">Source:</span> <strong>{{ $selectedSubscription->activation_source }}</strong></div>
                    <div><span class="text-slate-500">Starts:</span> <strong>{{ $selectedSubscription->starts_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</strong></div>
                    <div><span class="text-slate-500">Ends:</span> <strong>{{ $selectedSubscription->ends_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'Lifetime' }}</strong></div>
                </div>
                @if ($selectedSubscription->status === 'active' && $selectedSubscription->billing_interval_snapshot !== 'free')
                    <form wire:submit.prevent="manualDeactivate" class="border border-rose-200 bg-rose-50 rounded-xl p-3 space-y-2">
                        <p class="font-semibold text-rose-800">Manual Deactivation &amp; Downgrade to Free</p>
                        <input type="text" wire:model="deactivateReason" placeholder="Reason for deactivation..." class="w-full rounded-lg border-rose-200 text-xs" required />
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-rose-600 text-white font-semibold">Deactivate Now</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    <!-- PARTNER SUBSCRIPTION DETAIL MODAL -->
    @if ($selectedPartnerSubscription)
        <div class="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 text-xs">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-[#092D55]">{{ $selectedPartnerSubscription->subscription_number }}</h3>
                        <p class="text-slate-500">{{ $selectedPartnerSubscription->partner?->name }} · {{ $selectedPartnerSubscription->plan?->name }}</p>
                    </div>
                    <button type="button" wire:click="closeDetail" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600">Close</button>
                </div>
                <div class="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl">
                    <div><span class="text-slate-500">Status:</span> <strong>{{ ucfirst($selectedPartnerSubscription->status) }}</strong></div>
                    <div><span class="text-slate-500">Duration:</span> <strong>{{ $selectedPartnerSubscription->duration_days_snapshot }} days</strong></div>
                    <div><span class="text-slate-500">Starts:</span> <strong>{{ $selectedPartnerSubscription->starts_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</strong></div>
                    <div><span class="text-slate-500">Ends:</span> <strong>{{ $selectedPartnerSubscription->ends_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</strong></div>
                </div>
                @if ($selectedPartnerSubscription->status === 'active')
                    <form wire:submit.prevent="manualDeactivatePartner" class="border border-rose-200 bg-rose-50 rounded-xl p-3 space-y-2">
                        <p class="font-semibold text-rose-800">Manual Deactivation</p>
                        <input type="text" wire:model="deactivateReason" placeholder="Reason for deactivation..." class="w-full rounded-lg border-rose-200 text-xs" required />
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-rose-600 text-white font-semibold">Deactivate Partner Subscription</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
