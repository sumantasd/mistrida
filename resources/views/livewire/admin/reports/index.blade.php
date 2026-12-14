<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-[#092D55]">Reports & Analytics</h1>
            <p class="text-sm text-slate-500 mt-0.5">
                Real-time operational, financial, and performance analytics ({{ $range['from_ist']->format('d M Y') }} – {{ $range['to_ist']->format('d M Y') }} IST).
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['today' => 'Today', '7d' => '7D', '30d' => '30D', 'this_month' => 'This Month', '90d' => '90D'] as $pKey => $pLabel)
                <button type="button" wire:click="setPreset('{{ $pKey }}')"
                    class="px-3 py-1.5 text-xs font-semibold rounded-lg {{ $preset === $pKey ? 'bg-[#092D55] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                    {{ $pLabel }}
                </button>
            @endforeach
            <input type="date" wire:model.live="dateFrom" class="rounded-lg border-slate-200 text-xs" />
            <input type="date" wire:model.live="dateTo" class="rounded-lg border-slate-200 text-xs" />
            @if ($activeTab !== 'overview' && $activeTab !== 'export')
                <a href="{{ $exportUrl }}" class="px-3.5 py-1.5 text-xs font-semibold rounded-lg bg-[#FF7900] text-white hover:bg-[#e56d00]">
                    Export CSV
                </a>
            @endif
        </div>
    </div>

    <!-- 11 Submenu Tabs -->
    <div class="flex flex-wrap gap-1.5 border-b border-slate-200 pb-2">
        @foreach ([
            'overview' => 'Overview',
            'bookings' => 'Booking Reports',
            'revenue' => 'Revenue Reports',
            'customers' => 'Customer Reports',
            'mistris' => 'Mistri Performance',
            'services' => 'Service & Category',
            'payments' => 'Payment Reports',
            'subscriptions' => 'Subscriptions',
            'offers' => 'Offers & Coupons',
            'support_reviews' => 'Support & Reviews',
            'export' => 'Export Center',
        ] as $tKey => $tLabel)
            <button type="button" wire:click="setTab('{{ $tKey }}')"
                class="px-3 py-1.5 text-xs font-semibold rounded-lg transition {{ $activeTab === $tKey ? 'bg-[#092D55] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                {{ $tLabel }}
            </button>
        @endforeach
    </div>

    <!-- 1. Overview -->
    @if ($activeTab === 'overview')
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Total Bookings</p>
                <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $reportData['total_bookings'] }}</p>
                <p class="text-[11px] text-slate-400 mt-1">Completion {{ $reportData['completion_rate'] }}% · Cancel {{ $reportData['cancellation_rate'] }}%</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Gross / Net Revenue</p>
                <p class="text-2xl font-bold text-emerald-600 mt-1">₹{{ number_format($reportData['net_revenue'], 2) }}</p>
                <p class="text-[11px] text-slate-400 mt-1">Gross ₹{{ number_format($reportData['gross_revenue'], 2) }} · Refunds ₹{{ number_format($reportData['refunds_total'], 2) }}</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Customers & Premium</p>
                <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $reportData['total_customers'] }}</p>
                <p class="text-[11px] text-[#FF7900] mt-1">+{{ $reportData['new_customers'] }} new · {{ $reportData['active_premium_subscriptions'] }} Premium</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Verified Active Mistris</p>
                <p class="text-2xl font-bold text-[#092D55] mt-1">{{ $reportData['verified_active_mistris'] }}</p>
                <p class="text-[11px] text-slate-400 mt-1">Pending Bookings: {{ $reportData['pending_workload']['pending_bookings'] }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Popular Services</h3>
                @forelse ($reportData['popular_services'] as $srv)
                    <div class="flex justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                        <span class="text-slate-700">{{ $srv['name'] }}</span>
                        <span class="font-semibold text-[#092D55]">{{ $srv['booking_count'] }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No bookings in selected range.</p>
                @endforelse
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Popular Categories</h3>
                @forelse ($reportData['popular_categories'] as $cat)
                    <div class="flex justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                        <span class="text-slate-700">{{ $cat['name'] }}</span>
                        <span class="font-semibold text-[#092D55]">{{ $cat['booking_count'] }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No category bookings in selected range.</p>
                @endforelse
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Pending Operational Workload</h3>
                @foreach ($reportData['pending_workload'] as $wKey => $wVal)
                    <div class="flex justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                        <span class="text-slate-600">{{ ucwords(str_replace('_', ' ', $wKey)) }}</span>
                        <span class="font-bold text-[#FF7900]">{{ $wVal }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- 2. Bookings -->
    @if ($activeTab === 'bookings')
        <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
            <select wire:model.live="statusFilter" class="rounded-lg border-slate-200 text-xs">
                <option value="">All Statuses</option>
                @foreach (['pending', 'accepted', 'confirmed', 'in_progress', 'completed', 'cancelled', 'rejected', 'expired'] as $st)
                    <option value="{{ $st }}">{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                @endforeach
            </select>
            <select wire:model.live="serviceFilter" class="rounded-lg border-slate-200 text-xs">
                <option value="">All Services</option>
                @foreach ($servicesList as $srv)
                    <option value="{{ $srv->id }}">{{ $srv->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="categoryFilter" class="rounded-lg border-slate-200 text-xs">
                <option value="">All Categories</option>
                @foreach ($categoriesList as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="mistriFilter" class="rounded-lg border-slate-200 text-xs">
                <option value="">All Mistris</option>
                @foreach ($mistrisList as $m)
                    <option value="{{ $m->id }}">{{ $m->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Total</p><p class="text-xl font-bold text-[#092D55]">{{ $reportData['summary']['total'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Completed</p><p class="text-xl font-bold text-emerald-600">{{ $reportData['summary']['completed'] }} ({{ $reportData['summary']['completion_rate'] }}%)</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Cancelled / Rejected / Expired</p><p class="text-xl font-bold text-red-600">{{ $reportData['summary']['cancelled'] }} / {{ $reportData['summary']['rejected'] }} / {{ $reportData['summary']['expired'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Conversion Rate</p><p class="text-xl font-bold text-[#FF7900]">{{ $reportData['summary']['conversion_rate'] }}%</p></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                    <tr><th class="px-4 py-3">Booking #</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Mistri</th><th class="px-4 py-3">Service</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Est. Value</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($reportData['rows'] as $row)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $row->booking_number }}</td>
                            <td class="px-4 py-3">{{ $row->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $row->mistri?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $row->service?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ ucfirst(str_replace('_', ' ', $row->status->value)) }}</td>
                            <td class="px-4 py-3 font-semibold">₹{{ number_format((float) $row->estimated_total_snapshot, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No bookings match filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3 border-t border-slate-100">{{ $reportData['rows']->links() }}</div>
        </div>
    @endif

    <!-- 3. Revenue -->
    @if ($activeTab === 'revenue')
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-slate-600">Trend Granularity:</span>
            <select wire:model.live="granularity" class="rounded-lg border-slate-200 text-xs">
                <option value="daily">Daily</option>
                <option value="weekly">Weekly</option>
                <option value="monthly">Monthly</option>
                <option value="yearly">Yearly</option>
            </select>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Booking Value (Active)</p><p class="text-xl font-bold text-[#092D55]">₹{{ number_format($reportData['summary']['booking_value_total'], 2) }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Gross Paid Collections</p><p class="text-xl font-bold text-emerald-600">₹{{ number_format($reportData['summary']['gross_collections'], 2) }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Completed Refunds</p><p class="text-xl font-bold text-red-600">₹{{ number_format($reportData['summary']['refunds_total'], 2) }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Net Collections</p><p class="text-xl font-bold text-[#FF7900]">₹{{ number_format($reportData['summary']['net_collections'], 2) }}</p></div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">By Payment Method</h3>
                @forelse ($reportData['by_method'] as $m)
                    <div class="flex justify-between text-xs py-2 border-b border-slate-100">
                        <span>{{ ucfirst(str_replace('_', ' ', $m['method'])) }} ({{ $m['count'] }})</span>
                        <span class="font-semibold">Gross ₹{{ number_format($m['gross'], 2) }} · Net ₹{{ number_format($m['net'], 2) }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No collected payments in selected range.</p>
                @endforelse
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Commission & Payouts</h3>
                <div class="space-y-2 text-xs">
                    <div class="flex justify-between"><span>Platform Commission:</span><span class="font-bold">₹{{ number_format($reportData['summary']['commission_total'], 2) }}</span></div>
                    <div class="flex justify-between"><span>Mistri Net Earnings:</span><span class="font-bold">₹{{ number_format($reportData['summary']['mistri_earnings_net'], 2) }}</span></div>
                    <div class="flex justify-between"><span>Mistri Payouts Paid:</span><span class="font-bold">₹{{ number_format($reportData['summary']['payouts_paid'], 2) }}</span></div>
                </div>
            </div>
        </div>
    @endif

    <!-- 4. Customers -->
    @if ($activeTab === 'customers')
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Total / Active</p><p class="text-xl font-bold text-[#092D55]">{{ $reportData['summary']['total_customers'] }} / {{ $reportData['summary']['active_customers'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">New in Range</p><p class="text-xl font-bold text-emerald-600">{{ $reportData['summary']['new_registrations'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Free / Premium</p><p class="text-xl font-bold text-[#FF7900]">{{ $reportData['summary']['free_customers'] }} / {{ $reportData['summary']['premium_customers'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Repeat Customers (2+)</p><p class="text-xl font-bold text-[#092D55]">{{ $reportData['summary']['repeat_customers'] }}</p></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Bookings</th><th class="px-4 py-3">Collected Spend</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($reportData['rows'] as $row)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $row->name }}</td>
                            <td class="px-4 py-3">{{ ucfirst($row->status->value) }}</td>
                            <td class="px-4 py-3">{{ $row->bookings_count }}</td>
                            <td class="px-4 py-3 font-semibold">₹{{ number_format((float) ($row->spent_total ?? 0), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">No customers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3 border-t border-slate-100">{{ $reportData['rows']->links() }}</div>
        </div>
    @endif

    <!-- 5. Mistri Performance -->
    @if ($activeTab === 'mistris')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                    <tr><th class="px-4 py-3">Mistri</th><th class="px-4 py-3">Verification</th><th class="px-4 py-3">Bookings / Completed</th><th class="px-4 py-3">Accept / Reject %</th><th class="px-4 py-3">Rating</th><th class="px-4 py-3">Net Earnings / Payouts</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($reportData['rows'] as $row)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $row['name'] }} <span class="text-slate-400">({{ $row['provider_code'] }})</span></td>
                            <td class="px-4 py-3">{{ ucfirst($row['verification_status']) }}</td>
                            <td class="px-4 py-3">{{ $row['total_bookings'] }} / {{ $row['completed_bookings'] }}</td>
                            <td class="px-4 py-3">{{ $row['acceptance_rate'] }}% / {{ $row['rejection_rate'] }}%</td>
                            <td class="px-4 py-3">{{ number_format($row['avg_rating'], 1) }} ({{ $row['approved_reviews'] }})</td>
                            <td class="px-4 py-3">₹{{ number_format($row['net_earnings'], 2) }} / ₹{{ number_format($row['payouts_paid'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No Mistris found.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3 border-t border-slate-100">{{ $reportData['rows']->links() }}</div>
        </div>
    @endif

    <!-- 6. Services & Categories -->
    @if ($activeTab === 'services')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Services ({{ $reportData['summary']['active_services'] }} Active / {{ $reportData['summary']['inactive_services'] }} Inactive)</h3>
                @forelse ($reportData['services'] as $s)
                    <div class="flex justify-between text-xs py-2 border-b border-slate-100">
                        <span>{{ $s['name'] }} <span class="text-slate-400">({{ $s['category_name'] }})</span></span>
                        <span class="font-semibold">{{ $s['booking_count'] }} bookings · ₹{{ number_format($s['collected_revenue'], 2) }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No services found.</p>
                @endforelse
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Categories & Add-ons</h3>
                @foreach ($reportData['categories'] as $c)
                    <div class="flex justify-between text-xs py-2 border-b border-slate-100">
                        <span>{{ $c['name'] }}</span>
                        <span class="font-semibold">{{ $c['booking_count'] }} bookings · ₹{{ number_format($c['collected_revenue'], 2) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- 7. Payments -->
    @if ($activeTab === 'payments')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                    <tr><th class="px-4 py-3">Payment #</th><th class="px-4 py-3">Purpose</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Gateway</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Amount / Refunded</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($reportData['rows'] as $p)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $p->payment_number }}</td>
                            <td class="px-4 py-3">{{ ucfirst($p->payment_purpose ?? 'booking') }}</td>
                            <td class="px-4 py-3">{{ $p->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-3 uppercase">{{ $p->gateway_key ?? 'cash' }}</td>
                            <td class="px-4 py-3">{{ ucfirst($p->status->value) }}</td>
                            <td class="px-4 py-3">₹{{ number_format((float) $p->amount, 2) }} / ₹{{ number_format((float) $p->refunded_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No payments in selected range.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3 border-t border-slate-100">{{ $reportData['rows']->links() }}</div>
        </div>
    @endif

    <!-- 8. Subscriptions -->
    @if ($activeTab === 'subscriptions')
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Active Premium / Free</p><p class="text-xl font-bold text-[#092D55]">{{ $reportData['summary']['active_premium'] }} / {{ $reportData['summary']['free_customers'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Renewals in Range</p><p class="text-xl font-bold text-emerald-600">{{ $reportData['summary']['renewals_in_range'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Expired in Range</p><p class="text-xl font-bold text-slate-700">{{ $reportData['summary']['expired_in_range'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Collections</p><p class="text-xl font-bold text-[#FF7900]">₹{{ number_format($reportData['summary']['subscription_collections'], 2) }}</p></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Plan</th><th class="px-4 py-3">Interval</th><th class="px-4 py-3">Price</th><th class="px-4 py-3">Subscriptions</th><th class="px-4 py-3">Collected</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($reportData['plans'] as $pl)
                        <tr><td class="px-4 py-3 font-semibold text-[#092D55]">{{ $pl['name'] }}</td><td class="px-4 py-3">{{ ucfirst($pl['billing_interval']) }}</td><td class="px-4 py-3">₹{{ number_format($pl['price'], 2) }}</td><td class="px-4 py-3">{{ $pl['subscriptions_in_range'] }}</td><td class="px-4 py-3 font-semibold">₹{{ number_format($pl['collected_revenue'], 2) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <!-- 9. Offers & Coupons -->
    @if ($activeTab === 'offers')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Offer / Code</th><th class="px-4 py-3">Premium Only</th><th class="px-4 py-3">Redemptions</th><th class="px-4 py-3">Discount Total</th><th class="px-4 py-3">Final Booking Total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($reportData['offers'] as $of)
                        <tr><td class="px-4 py-3 font-semibold text-[#092D55]">{{ $of['title'] }} ({{ $of['code'] }})</td><td class="px-4 py-3">{{ $of['is_premium_only'] ? 'Yes' : 'No' }}</td><td class="px-4 py-3">{{ $of['redemption_count'] }}</td><td class="px-4 py-3">₹{{ number_format($of['total_discount'], 2) }}</td><td class="px-4 py-3">₹{{ number_format($of['booking_total_after_discount'], 2) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No offers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <!-- 10. Support & Reviews -->
    @if ($activeTab === 'support_reviews')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2 text-xs">
                <h3 class="text-sm font-bold text-[#092D55]">Support Tickets</h3>
                <p>Total Tickets: <strong>{{ $reportData['support']['total_tickets'] }}</strong></p>
                <p>Resolved Tickets: <strong>{{ $reportData['support']['resolved_count'] }}</strong></p>
                <p>Avg Resolution Time: <strong>{{ $reportData['support']['avg_resolution_minutes'] !== null ? $reportData['support']['avg_resolution_minutes'].' mins' : 'Unavailable' }}</strong></p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2 text-xs">
                <h3 class="text-sm font-bold text-[#092D55]">Reviews & Ratings</h3>
                <p>Total Reviews: <strong>{{ $reportData['reviews']['total_reviews'] }}</strong></p>
                @foreach ($reportData['reviews']['by_status'] as $st => $cnt)
                    <div class="flex justify-between"><span>{{ ucfirst($st) }}</span><strong>{{ $cnt }}</strong></div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- 11. Export Center -->
    @if ($activeTab === 'export')
        <div class="max-w-xl bg-white rounded-xl border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-bold text-[#092D55]">CSV Export Center</h3>
            <p class="text-xs text-slate-500">Exports use the active date range ({{ $range['from_ist']->format('d M Y') }} – {{ $range['to_ist']->format('d M Y') }} IST), stream safely, and sanitize spreadsheet formulas.</p>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Report Dataset</label>
                <select wire:model.live="exportType" class="w-full rounded-lg border-slate-200 text-xs">
                    @foreach ($reportData['export_types'] as $et)
                        <option value="{{ $et }}">{{ ucwords(str_replace('_', ' ', $et)) }}</option>
                    @endforeach
                </select>
            </div>
            <a href="{{ $exportUrl }}" class="inline-block px-4 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold hover:bg-[#e56d00]">
                Download CSV Export
            </a>
        </div>
    @endif
</div>
