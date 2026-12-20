<div class="space-y-6">
    <!-- Top Navy Hero Header -->
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#06213A] via-[#0A2540] to-[#123B63] text-white p-5 sm:p-7 shadow-md">
        <div class="pointer-events-none absolute -top-16 -right-16 w-64 h-64 rounded-full bg-[#FF6B00]/25 blur-3xl"></div>
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
            <div class="space-y-1.5">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-[#FF6B00]/20 border border-[#FF6B00]/40 text-[#FFB347] inline-flex items-center justify-center">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/></svg>
                    </span>
                    <span class="text-xs font-extrabold uppercase tracking-wider text-[#FFB347]">Mistri Da Pro</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">
                    Grow Your Business with <span class="text-[#FF6B00]">Mistri Da Pro</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-200 max-w-xl">
                    Unlock enhanced profile visibility, Featured &amp; Premium Partner badges, and higher ranking eligibility.
                </p>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-[11px] font-bold">
                @foreach ([
                    ['Higher Visibility', 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z'],
                    ['Featured Badge', 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['Priority Ranking', 'M13 10V3L4 14h7v7l9-11h-7z'],
                    ['Insights & Support', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                ] as [$hLabel, $hIcon])
                    <div class="rounded-2xl bg-white/10 border border-white/10 px-3 py-2.5 flex items-center gap-2">
                        <span class="w-7 h-7 rounded-lg bg-[#FF6B00]/20 text-[#FFB347] flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $hIcon }}"/></svg>
                        </span>
                        <span class="leading-tight">{{ $hLabel }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <x-partner.flash-banner :flash-message="$flashMessage" :error-message="$errorMessage" />

    @include('partials.subscription-pending-banner', ['brandName' => 'Mistri Da Pro'])

    <!-- Current Partner Plan Card -->
    <section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Current Pro Plan</span>
                @if ($current && $current->isCurrentlyActive())
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-[#059669] text-[11px] font-bold">Active Member</span>
                    @if ($current->featured_badge_snapshot)
                        <span class="px-2.5 py-0.5 rounded-full bg-orange-100 text-[#FF6B00] text-[11px] font-bold">★ Featured</span>
                    @endif
                    @if ($current->premium_badge_snapshot)
                        <span class="px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-[11px] font-bold">👑 Premium</span>
                    @endif
                @else
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold">Free Plan</span>
                @endif
            </div>
            <h2 class="text-lg sm:text-xl font-extrabold text-[#0A2540]">
                {{ ($current && $current->isCurrentlyActive()) ? ($current->plan?->name ?? 'Mistri Da Pro') : 'Standard Partner (Free)' }}
            </h2>
            @if ($current && $current->isCurrentlyActive())
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600">
                    <span>Price: <strong class="text-[#0A2540]">₹{{ number_format((float) $current->price_snapshot, 0) }}</strong></span>
                    @if ($current->starts_at)
                        <span>Started: <strong class="text-[#0A2540]">{{ $current->starts_at->timezone('Asia/Kolkata')->format('d M Y') }}</strong></span>
                    @endif
                    @if ($current->ends_at)
                        <span>Valid Until: <strong class="text-[#0A2540]">{{ $current->ends_at->timezone('Asia/Kolkata')->format('d M Y') }}</strong></span>
                    @endif
                    <span class="text-[#FF6B00] font-extrabold">{{ $current->remainingDays() }} {{ Str::plural('day', $current->remainingDays()) }} remaining</span>
                </div>
            @else
                <p class="text-xs text-slate-500">Choose a Mistri Da Pro plan below to unlock badges and search priority eligibility.</p>
            @endif
        </div>
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="text-[11px] text-slate-500 bg-[#F8FAFC] border border-slate-200 rounded-xl p-3 max-w-xs">
                <strong class="text-[#0A2540]">Fair Marketplace Rule:</strong> Pro benefits apply only to verified, active Partners with no overdue commission balance.
            </div>
            <a href="{{ route('partner.dashboard') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-bold text-[#0A2540] shrink-0">
                &larr; Dashboard
            </a>
        </div>
    </section>

    <!-- 4-Card Mistri Da Pro Pricing Section -->
    <section class="bg-white rounded-3xl border border-slate-200/80 p-4 sm:p-6 shadow-xs space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-lg sm:text-xl font-extrabold text-[#0A2540]">Mistri Da Pro &mdash; Partner Membership</h3>
                <p class="text-xs text-[#64748B]">Boost profile visibility and earn verified Featured or Premium Partner badges.</p>
            </div>
            @if (! $onlineEnabled)
                <span class="text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-3 py-1 rounded-full">
                    Online subscription payment is currently disabled by Admin
                </span>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5 items-stretch">
            @forelse ($plans as $plan)
                @php
                    $isCurrent = $current && (int) $current->plan_id === (int) $plan->id && $current->isCurrentlyActive();
                    $isPopular = (bool) $plan->is_featured_plan;
                    $canPurchase = $plan->is_free_default || (float) $plan->price <= 0 || $onlineEnabled;
                @endphp
                <article class="relative rounded-2xl p-5 flex flex-col justify-between transition {{ $isPopular ? 'bg-[#0A2540] text-white border-2 border-[#FF6B00] shadow-lg' : 'bg-[#F8FAFC] text-[#0A2540] border border-slate-200 hover:border-[#FF6B00]/60 hover:shadow-sm' }}">
                    @if ($isPopular)
                        <span class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-[#FF6B00] px-3.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-white shadow-xs whitespace-nowrap">
                            Most Popular
                        </span>
                    @endif

                    <div class="space-y-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h4 class="text-base sm:text-lg font-extrabold {{ $isPopular ? 'text-white' : 'text-[#0A2540]' }}">{{ $plan->name }}</h4>
                                <span class="inline-block mt-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $isPopular ? 'bg-white/15 text-[#FFB347]' : 'bg-white border border-slate-200 text-[#64748B]' }}">
                                    {{ $plan->duration_days }} Days
                                </span>
                            </div>
                            <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $isPopular ? 'bg-[#FF6B00]/20 text-[#FFB347]' : 'bg-[#FFF1E6] text-[#FF6B00]' }}">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/></svg>
                            </span>
                        </div>

                        <div>
                            <div class="inline-flex items-baseline gap-1 {{ $isPopular ? 'rounded-2xl bg-[#FF6B00] px-4 py-1.5 text-white' : '' }}">
                                <span class="text-3xl font-extrabold">₹{{ number_format((float) $plan->price, 0) }}</span>
                                <span class="text-xs font-semibold {{ $isPopular ? 'text-white/90' : 'text-[#64748B]' }}">/ {{ $plan->duration_days }}d</span>
                            </div>
                        </div>

                        <ul class="space-y-2 pt-1 text-xs {{ $isPopular ? 'text-slate-200' : 'text-slate-700' }}">
                            @foreach (($plan->benefits ?? []) as $benefit)
                                <li class="flex items-start gap-2">
                                    <span class="w-4 h-4 rounded-full bg-[#FF6B00]/20 text-[#FF6B00] inline-flex items-center justify-center text-[10px] font-extrabold shrink-0 mt-0.5">✓</span>
                                    <span>{{ $benefit }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="pt-5 mt-5 border-t {{ $isPopular ? 'border-white/15' : 'border-slate-200' }}">
                        @if ($isCurrent)
                            <span class="block w-full text-center py-2.5 rounded-xl text-xs font-extrabold {{ $isPopular ? 'bg-emerald-500/20 text-emerald-200 border border-emerald-400/40' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                Current Active Plan
                            </span>
                        @else
                            <button type="button" wire:click="subscribe({{ $plan->id }})"
                                wire:loading.attr="disabled" wire:target="subscribe"
                                @disabled(! $canPurchase)
                                class="w-full py-2.5 rounded-xl text-xs font-extrabold transition disabled:opacity-60 {{ $canPurchase ? ($isPopular ? 'bg-[#FF6B00] hover:bg-[#e55f00] text-white cursor-pointer' : 'bg-white hover:bg-[#0A2540] text-[#0A2540] hover:text-white border border-[#0A2540]/20 cursor-pointer') : 'bg-slate-200 text-slate-500 cursor-not-allowed' }}">
                                <span wire:loading.remove wire:target="subscribe({{ $plan->id }})">
                                    {{ $canPurchase ? ($current && $current->isCurrentlyActive() ? 'Upgrade / Choose Plan →' : 'Choose Plan →') : 'Online Checkout Disabled' }}
                                </span>
                                <span wire:loading wire:target="subscribe({{ $plan->id }})">Initiating Payment...</span>
                            </button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="col-span-full rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
                    No partner membership plans are currently available.
                </div>
            @endforelse
        </div>
    </section>

    <!-- History -->
    @if ($history->isNotEmpty())
        <section class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
            <div class="px-5 py-4 border-b border-slate-100">
                <h3 class="text-sm font-bold text-[#0A2540]">Pro Membership History</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">Reference</th>
                            <th class="px-4 py-3 text-left font-semibold">Plan</th>
                            <th class="px-4 py-3 text-left font-semibold">Price</th>
                            <th class="px-4 py-3 text-left font-semibold">Duration</th>
                            <th class="px-4 py-3 text-left font-semibold">Status</th>
                            <th class="px-4 py-3 text-left font-semibold">Valid Till</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($history as $item)
                            <tr>
                                <td class="px-4 py-3 font-mono font-semibold text-[#0A2540]">{{ $item->subscription_number }}</td>
                                <td class="px-4 py-3 font-semibold">{{ $item->plan?->name }}</td>
                                <td class="px-4 py-3">₹{{ number_format((float) $item->price_snapshot, 0) }}</td>
                                <td class="px-4 py-3">{{ $item->duration_days_snapshot }} days</td>
                                <td class="px-4 py-3 capitalize">{{ $item->status }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $item->ends_at ? $item->ends_at->timezone('Asia/Kolkata')->format('d M Y') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @include('partials.subscription-checkout-scripts')
</div>
