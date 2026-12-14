<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-2">
        @foreach ([
            'offers' => 'All Offers',
            'create' => $editingOfferId ? 'Edit Offer' : 'Create Offer',
            'redemptions' => 'Coupons & Redemptions',
            'campaigns' => 'Marketing Campaigns',
            'banners' => 'Promotional Banners',
            'analytics' => 'Marketing Analytics',
        ] as $key => $label)
            <button type="button" wire:click="switchTab('{{ $key }}')"
                    class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === $key ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'offers')
        <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center justify-between">
            <div class="flex flex-wrap gap-3">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search title or coupon code..." class="w-64 rounded-lg border-slate-300 text-xs" />
                <select wire:model.live="typeFilter" class="rounded-lg border-slate-300 text-xs">
                    <option value="">All Types</option>
                    <option value="percentage">Percentage</option>
                    <option value="fixed">Fixed Amount</option>
                </select>
                <select wire:model.live="statusFilter" class="rounded-lg border-slate-300 text-xs">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                <select wire:model.live="validityFilter" class="rounded-lg border-slate-300 text-xs">
                    <option value="">All Validity</option>
                    <option value="valid">Currently Valid</option>
                    <option value="expired">Expired</option>
                </select>
            </div>
            @can('offers.manage')
                <button type="button" wire:click="switchTab('create')" class="rounded-xl bg-[#FF7900] text-white px-4 py-2 text-xs font-semibold cursor-pointer">+ Create Offer</button>
            @endcan
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Offer / Code</th>
                            <th class="px-4 py-3 text-left">Discount</th>
                            <th class="px-4 py-3 text-right">Min Booking</th>
                            <th class="px-4 py-3 text-center">Redemptions</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($offers as $offer)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[#092D55]">{{ $offer->title }}</div>
                                    <div class="font-mono text-[11px] text-[#FF7900]">{{ $offer->code }}</div>
                                </td>
                                <td class="px-4 py-3 font-semibold">
                                    {{ $offer->offer_type === 'percentage' ? $offer->discount_value.'%' : '₹'.number_format((float) $offer->discount_value, 2) }}
                                    @if ($offer->max_discount_amount)
                                        <span class="text-[11px] text-slate-500">(Cap: ₹{{ $offer->max_discount_amount }})</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">₹{{ number_format((float) $offer->min_booking_amount, 2) }}</td>
                                <td class="px-4 py-3 text-center font-semibold">{{ $offer->redemption_count }} / {{ $offer->usage_limit ?? '∞' }}</td>
                                <td class="px-4 py-3">
                                    <button type="button" wire:click="toggleOffer({{ $offer->id }})" class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold cursor-pointer {{ $offer->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $offer->is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @can('offers.manage')
                                        <button type="button" wire:click="editOffer({{ $offer->id }})" class="text-[#092D55] hover:underline font-semibold cursor-pointer">Edit</button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No offers created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200">{{ $offers->links() }}</div>
        </div>
    @elseif ($activeTab === 'create')
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-3xl space-y-4">
            <h2 class="text-base font-bold text-[#092D55]">{{ $editingOfferId ? 'Edit Offer' : 'Create New Offer & Coupon' }}</h2>
            <form wire:submit="saveOffer" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Offer Title</label>
                        <input type="text" wire:model="title" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Unique Coupon Code</label>
                        <input type="text" wire:model="code" placeholder="WELCOME50" class="w-full rounded-lg border-slate-300 text-sm uppercase font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Offer Type</label>
                        <select wire:model="offerType" class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="percentage">Percentage (%)</option>
                            <option value="fixed">Fixed Amount (₹)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Discount Value</label>
                        <input type="number" step="0.01" wire:model="discountValue" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Min Booking Amount (₹)</label>
                        <input type="number" step="0.01" wire:model="minBookingAmount" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Max Discount Cap (₹, Optional)</label>
                        <input type="number" step="0.01" wire:model="maxDiscountAmount" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Starts At (Optional)</label>
                        <input type="datetime-local" wire:model="startsAt" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Expires At (Optional)</label>
                        <input type="datetime-local" wire:model="expiresAt" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Total Usage Limit (Optional)</label>
                        <input type="number" wire:model="usageLimit" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Per-Customer Limit</label>
                        <input type="number" wire:model="perCustomerLimit" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Description</label>
                    <textarea wire:model="description" rows="2" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="isActive" class="rounded border-slate-300 text-[#FF7900]" />
                    <span>Active</span>
                </label>
                <div>
                    <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-5 py-2 text-sm cursor-pointer">Save Offer</button>
                </div>
            </form>
        </div>
    @elseif ($activeTab === 'redemptions')
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Coupon</th>
                        <th class="px-4 py-3 text-left">Customer</th>
                        <th class="px-4 py-3 text-left">Booking</th>
                        <th class="px-4 py-3 text-right">Original</th>
                        <th class="px-4 py-3 text-right">Discount</th>
                        <th class="px-4 py-3 text-right">Final</th>
                        <th class="px-4 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($redemptions as $red)
                        <tr>
                            <td class="px-4 py-3 font-mono font-semibold text-[#092D55]">{{ $red->coupon_code_snapshot }}</td>
                            <td class="px-4 py-3">{{ $red->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $red->booking?->booking_number ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">₹{{ number_format((float) $red->original_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right text-emerald-700 font-semibold">-₹{{ number_format((float) $red->discount_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right font-bold">₹{{ number_format((float) $red->final_amount, 2) }}</td>
                            <td class="px-4 py-3 capitalize">{{ $red->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No coupon redemptions recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4 border-t border-slate-200">{{ $redemptions->links() }}</div>
        </div>
    @elseif ($activeTab === 'campaigns')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Create Marketing Campaign</h3>
                <form wire:submit="saveCampaign" class="space-y-3">
                    <input type="text" wire:model="campName" placeholder="Campaign Name" class="w-full rounded-lg border-slate-300 text-xs" />
                    <textarea wire:model="campDesc" rows="2" placeholder="Message / Description" class="w-full rounded-lg border-slate-300 text-xs"></textarea>
                    <select wire:model="campOfferId" class="w-full rounded-lg border-slate-300 text-xs">
                        <option value="">No Linked Offer</option>
                        @foreach ($allOffersList as $o)
                            <option value="{{ $o->id }}">{{ $o->code }} — {{ $o->title }}</option>
                        @endforeach
                    </select>
                    <select wire:model="campAudience" class="w-full rounded-lg border-slate-300 text-xs">
                        <option value="all_customers">All Customers</option>
                        <option value="selected_customers">Selected Customers</option>
                    </select>
                    <button type="submit" class="w-full rounded-lg bg-[#FF7900] text-white px-4 py-2 text-xs font-semibold cursor-pointer">Save Campaign</button>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Campaign</th>
                            <th class="px-4 py-3 text-left">Linked Offer</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-center">Sent</th>
                            <th class="px-4 py-3 text-right">Dispatch (In-App)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($campaigns as $camp)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $camp->name }}</td>
                                <td class="px-4 py-3 font-mono">{{ $camp->offer?->code ?? '—' }}</td>
                                <td class="px-4 py-3 capitalize">{{ $camp->status }}</td>
                                <td class="px-4 py-3 text-center">{{ $camp->notifications_sent_count }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($camp->last_dispatched_at === null)
                                        <button type="button" wire:click="dispatchCampaign({{ $camp->id }})" class="rounded bg-[#092D55] text-white px-2.5 py-1 text-[11px] font-semibold cursor-pointer">Send In-App</button>
                                    @else
                                        <span class="text-slate-400">Dispatched</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No campaigns created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'banners')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Add Promotional Banner</h3>
                <form wire:submit="saveBanner" class="space-y-3">
                    <input type="text" wire:model="bannerTitle" placeholder="Banner Title" class="w-full rounded-lg border-slate-300 text-xs" />
                    <input type="text" wire:model="bannerImagePath" placeholder="Image path or URL (e.g. banners/hero.png)" class="w-full rounded-lg border-slate-300 text-xs" />
                    <input type="text" wire:model="bannerTargetUrl" placeholder="Target URL or internal route" class="w-full rounded-lg border-slate-300 text-xs" />
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" wire:model="bannerPosition" placeholder="home_top" class="rounded-lg border-slate-300 text-xs" />
                        <input type="number" wire:model="bannerSortOrder" placeholder="Sort order" class="rounded-lg border-slate-300 text-xs" />
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-[#FF7900] text-white px-4 py-2 text-xs font-semibold cursor-pointer">Save Banner</button>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold">
                        <tr>
                            <th class="px-4 py-3 text-left">Title</th>
                            <th class="px-4 py-3 text-left">Position</th>
                            <th class="px-4 py-3 text-center">Order</th>
                            <th class="px-4 py-3 text-left">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($banners as $b)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $b->title }}</td>
                                <td class="px-4 py-3">{{ $b->display_position }}</td>
                                <td class="px-4 py-3 text-center">{{ $b->sort_order }}</td>
                                <td class="px-4 py-3">{{ $b->is_active ? 'Active' : 'Inactive' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No promotional banners created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-xs text-slate-500">Total Offers</div><div class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['total_offers'] }}</div></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-xs text-slate-500">Active Offers</div><div class="text-2xl font-bold text-emerald-700 mt-1">{{ $analytics['active_offers'] }}</div></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-xs text-slate-500">Applied Redemptions</div><div class="text-2xl font-bold text-[#FF7900] mt-1">{{ $analytics['total_redemptions'] }}</div></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-xs text-slate-500">Discount Given</div><div class="text-2xl font-bold text-[#092D55] mt-1">₹{{ number_format($analytics['total_discount_given'], 2) }}</div></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-xs text-slate-500">Campaigns</div><div class="text-2xl font-bold text-[#092D55] mt-1">{{ $analytics['total_campaigns'] }}</div></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-xs text-slate-500">Active Banners</div><div class="text-2xl font-bold text-emerald-700 mt-1">{{ $analytics['active_banners'] }}</div></div>
        </div>
    @endif
</div>
