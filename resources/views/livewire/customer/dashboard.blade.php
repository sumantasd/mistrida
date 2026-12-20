<div class="space-y-5 sm:space-y-6">
    {{-- 1. Premium Mistri Da Care Membership Banner (Top Priority) --}}
    <section class="mistri-fade-up relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-[#06213A] via-[#0A2540] to-[#123B63] text-white p-3.5 sm:p-6 lg:p-8 shadow-md">
        {{-- Subtle Glowing Orange Accent --}}
        <div class="mistri-glow-pulse pointer-events-none absolute -top-20 -right-16 w-72 h-72 rounded-full bg-[#FF6B00]/30 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 right-1/4 w-64 h-64 rounded-full bg-[#FF6B00]/15 blur-3xl"></div>

        <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-3 sm:gap-5 lg:gap-6 items-center">
            {{-- Left Section --}}
            <div class="lg:col-span-6 space-y-2.5 sm:space-y-3.5 lg:space-y-4">
                <div class="flex items-center justify-between gap-2.5">
                    <span class="inline-flex items-center gap-1.5 sm:gap-2 rounded-full bg-[#FF6B00] px-2.5 py-1 sm:px-3.5 sm:py-1.5 text-[10px] sm:text-[11px] font-extrabold uppercase tracking-wider text-white shadow-xs">
                        <svg class="w-3 h-3 sm:w-3.5 sm:h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/>
                        </svg>
                        <span>MISTRI DA CARE</span>
                    </span>

                    {{-- Mobile Crown Accent --}}
                    <div class="lg:hidden mistri-crown-float w-9 h-9 sm:w-11 sm:h-11 rounded-xl sm:rounded-2xl bg-white/10 border border-[#FF6B00]/40 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6 text-[#FFB347]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/>
                        </svg>
                    </div>
                </div>

                @if ($membership['state'] === 'active')
                    <div class="space-y-1 sm:space-y-1.5">
                        <h2 class="text-lg sm:text-2xl lg:text-[28px] font-extrabold tracking-tight leading-snug sm:leading-tight">Your Membership is Active!</h2>
                        <p class="text-[11px] sm:text-sm text-slate-200 leading-snug sm:leading-relaxed max-w-xl">
                            Enjoy your exclusive Mistri Da membership benefits.
                        </p>
                    </div>

                    <div class="rounded-xl sm:rounded-2xl bg-white text-[#0A2540] p-2.5 sm:p-4 shadow-xs space-y-1 sm:space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs sm:text-sm">
                                <span class="text-slate-500 font-medium">Current Plan:</span>
                                <strong class="font-extrabold text-[#0A2540] ml-1">{{ $membership['plan_name'] }}</strong>
                            </div>
                            <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2 py-0.5 sm:px-2.5 text-[10px] sm:text-[11px] font-extrabold text-[#059669]">
                                {{ $membership['status_label'] }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-3 sm:gap-x-4 gap-y-0.5 text-[10px] sm:text-xs text-slate-600 pt-1 border-t border-slate-100">
                            @if ($membership['starts_at'])
                                <span>Started: <strong class="text-[#0A2540]">{{ $membership['starts_at'] }}</strong></span>
                            @endif
                            @if ($membership['expires_at'])
                                <span>Valid Until: <strong class="text-[#0A2540]">{{ $membership['expires_at'] }}</strong></span>
                            @endif
                            @if ($membership['duration_days'])
                                <span>Duration: <strong class="text-[#0A2540]">{{ $membership['duration_days'] }} Days</strong></span>
                            @endif
                            @if ($membership['remaining_days'] !== null)
                                <span class="font-extrabold text-[#FF6B00]">{{ $membership['remaining_days'] }} {{ Str::plural('day', $membership['remaining_days']) }} remaining</span>
                            @endif
                        </div>
                    </div>

                    <a href="{{ route('customer.subscriptions') }}"
                       class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2.5 sm:px-6 sm:py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition transform hover:-translate-y-0.5">
                        <span>Upgrade / Renew Membership</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                @elseif ($membership['state'] === 'expired')
                    <div class="space-y-1 sm:space-y-1.5">
                        <h2 class="text-lg sm:text-2xl lg:text-[28px] font-extrabold tracking-tight leading-snug sm:leading-tight">Membership Expired</h2>
                        <p class="text-[11px] sm:text-sm text-slate-200 leading-snug sm:leading-relaxed max-w-xl">
                            Your previous plan is no longer active. Renew to restore priority Mistri assignment and exclusive benefits.
                        </p>
                    </div>

                    <div class="rounded-xl sm:rounded-2xl bg-white text-[#0A2540] px-3 py-2 sm:px-4 sm:py-3 flex flex-wrap items-center justify-between gap-2 shadow-xs">
                        <div class="text-xs sm:text-sm">
                            <span class="text-slate-500 font-medium">Previous Plan:</span>
                            <strong class="font-extrabold text-[#0A2540] ml-1">{{ $membership['plan_name'] }}</strong>
                            @if ($membership['expires_at'])
                                <span class="text-[11px] sm:text-xs text-slate-500 ml-1">(Expired {{ $membership['expires_at'] }})</span>
                            @endif
                        </div>
                        <span class="rounded-full bg-rose-50 border border-rose-200 px-2 py-0.5 sm:px-2.5 text-[10px] sm:text-[11px] font-extrabold text-rose-700">
                            Expired
                        </span>
                    </div>

                    <a href="{{ route('customer.subscriptions') }}"
                       class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2.5 sm:px-6 sm:py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition transform hover:-translate-y-0.5">
                        <span>Renew Membership</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                @else
                    <div class="space-y-1 sm:space-y-1.5">
                        <h2 class="text-lg sm:text-2xl lg:text-[28px] font-extrabold tracking-tight leading-snug sm:leading-tight">Upgrade Your Everyday Experience</h2>
                        <p class="text-[11px] sm:text-sm text-slate-200 leading-snug sm:leading-relaxed max-w-xl">
                            Enjoy priority booking, exclusive membership benefits and a better service experience.
                        </p>
                    </div>

                    <div class="rounded-xl sm:rounded-2xl bg-white text-[#0A2540] px-3 py-2 sm:px-4 sm:py-3 flex flex-wrap items-center justify-between gap-2 shadow-xs max-w-md">
                        <div class="text-xs sm:text-sm">
                            <span class="text-slate-500 font-medium">Your Plan:</span>
                            <strong class="font-extrabold text-[#0A2540] ml-1">Standard Customer (Free)</strong>
                        </div>
                        <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2 py-0.5 sm:px-2.5 text-[10px] sm:text-[11px] font-extrabold text-[#059669]">
                            Free Plan
                        </span>
                    </div>

                    <a href="{{ route('customer.subscriptions') }}"
                       class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2.5 sm:px-6 sm:py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition transform hover:-translate-y-0.5">
                        <span>Explore Membership Plans</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                @endif
            </div>

            {{-- Center Floating Crown Illustration (Desktop) --}}
            <div class="hidden lg:flex lg:col-span-2 items-center justify-center">
                <div class="mistri-crown-float relative w-28 h-28 rounded-full bg-gradient-to-b from-[#FF6B00]/25 to-[#FF6B00]/5 border border-[#FF6B00]/40 flex items-center justify-center shadow-lg">
                    <svg class="w-16 h-16 text-[#FFB347] drop-shadow" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/>
                    </svg>
                </div>
            </div>

            {{-- Right Section: Benefit Cards --}}
            <div class="lg:col-span-4 space-y-1.5 sm:space-y-2.5">
                @if ($membership['state'] === 'active' && ! empty($membership['benefits']))
                    @foreach ($membership['benefits'] as $benefitText)
                        <div class="group rounded-xl sm:rounded-2xl bg-white/10 hover:bg-white/15 border border-white/10 px-3 py-2 sm:px-4 sm:py-3 flex items-center gap-2.5 sm:gap-3 transition">
                            <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-[#FF6B00]/20 text-[#FFB347] flex items-center justify-center shrink-0 transition group-hover:scale-105">
                                <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-[11px] sm:text-sm font-bold text-white leading-tight sm:leading-snug">{{ $benefitText }}</p>
                                <p class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">Included in {{ $membership['plan_name'] }}</p>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="group rounded-xl sm:rounded-2xl bg-white/10 hover:bg-white/15 border border-white/10 px-3 py-2 sm:px-4 sm:py-3 flex items-center gap-2.5 sm:gap-3 transition">
                        <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-[#FF6B00]/20 text-[#FFB347] flex items-center justify-center shrink-0 transition group-hover:scale-105">
                            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[11px] sm:text-sm font-bold text-white leading-tight">Priority Booking</p>
                            <p class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">Get faster Mistri assignment</p>
                        </div>
                    </div>

                    <div class="group rounded-xl sm:rounded-2xl bg-white/10 hover:bg-white/15 border border-white/10 px-3 py-2 sm:px-4 sm:py-3 flex items-center gap-2.5 sm:gap-3 transition">
                        <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-[#FF6B00]/20 text-[#FFB347] flex items-center justify-center shrink-0 transition group-hover:scale-105">
                            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2"/>
                                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[11px] sm:text-sm font-bold text-white leading-tight">Enhanced Booking Visibility</p>
                            <p class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">Track and manage bookings easily</p>
                        </div>
                    </div>

                    <div class="group rounded-xl sm:rounded-2xl bg-white/10 hover:bg-white/15 border border-white/10 px-3 py-2 sm:px-4 sm:py-3 flex items-center gap-2.5 sm:gap-3 transition">
                        <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-[#FF6B00]/20 text-[#FFB347] flex items-center justify-center shrink-0 transition group-hover:scale-105">
                            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[11px] sm:text-sm font-bold text-white leading-tight">Exclusive Member Benefits</p>
                            <p class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">Access special offers and plans</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- 2. Customer My Bookings Header --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 lg:p-7 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="min-w-0">
            @if (! empty($customerName))
                <p class="inline-flex items-center gap-1.5 text-xs font-bold text-[#FF6B00] mb-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    <span>Welcome back, {{ $customerName }}</span>
                </p>
            @endif
            <h1 class="text-2xl sm:text-[28px] font-extrabold text-[#0A2540] tracking-tight leading-tight">My Bookings</h1>
            <p class="text-xs sm:text-sm text-[#64748B] mt-1 leading-relaxed">
                Track your selected Mistri, booking status, pricing, and schedule updates.
            </p>
        </div>

        <a href="{{ route('website.services') }}"
           class="w-full sm:w-auto shrink-0 inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Book New Service</span>
        </a>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800 flex items-center justify-between gap-3">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="text-emerald-700 hover:text-emerald-900 text-xs font-bold cursor-pointer">&times;</button>
        </div>
    @endif

    {{-- B. Booking Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-[#0A2540]/5 text-[#0A2540] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="8" y="2" width="8" height="4" rx="1"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 4h2a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2"/>
                    <path stroke-linecap="round" d="M9 12h6M9 16h4"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Total Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['total'] }}</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Active Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['active'] }}</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12.5l2.5 2.5 4.5-5"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Completed Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['completed'] }}</p>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex items-center gap-3.5">
            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 9l-6 6M9 9l6 6"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-[11px] sm:text-xs font-semibold text-[#64748B] truncate">Cancelled Bookings</p>
                <p class="text-xl sm:text-2xl font-extrabold text-[#0A2540] leading-tight mt-0.5">{{ $summary['cancelled'] }}</p>
            </div>
        </div>
    </div>

    {{-- 4. Booking Filter Section --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 sm:p-4 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0">
            @foreach (['all' => 'All', 'active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $tabKey => $tabLabel)
                <button type="button"
                        wire:click="setTab('{{ $tabKey }}')"
                        class="shrink-0 rounded-xl px-4 py-2 text-xs font-bold transition cursor-pointer {{ $tab === $tabKey && $statusFilter === '' ? 'bg-[#0A2540] text-white shadow-xs' : 'bg-[#F5F8FC] text-[#172B45] hover:bg-slate-100' }}">
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>
        <select wire:model.live="statusFilter"
                aria-label="Filter by booking status"
                class="w-full sm:w-52 rounded-xl border border-slate-200 bg-[#F5F8FC] px-3.5 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:bg-white focus:outline-none">
            <option value="">All Statuses</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->value }}">{{ $st->label() }}</option>
            @endforeach
        </select>
    </div>

    {{-- D. Booking List / Cards --}}
    <div class="space-y-4">
        @forelse ($bookings as $bk)
            @php
                $latestPayment = $bk->payments->sortByDesc('id')->first();
                $mistriAvatar = $bk->mistri?->mistriProfile?->avatarUrl() ?? \App\Support\MistriAvatar::url(null);

                $statusClasses = match ($bk->status) {
                    \App\Enums\BookingStatus::Pending => 'bg-amber-50 text-amber-700 border-amber-200',
                    \App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed => 'bg-blue-50 text-blue-700 border-blue-200',
                    \App\Enums\BookingStatus::OnTheWay, \App\Enums\BookingStatus::Arrived => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                    \App\Enums\BookingStatus::InProgress => 'bg-[#FFF1E6] text-[#FF6B00] border-[#FDE4C8]',
                    \App\Enums\BookingStatus::Completed => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    \App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::Rejected => 'bg-rose-50 text-rose-700 border-rose-200',
                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                };
            @endphp
            <article class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 lg:p-6 shadow-xs hover:shadow-md transition space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3.5">
                    <div class="flex items-start gap-3.5 min-w-0">
                        <img src="{{ $mistriAvatar }}"
                             alt="{{ $bk->mistri?->name ?? 'Mistri' }}"
                             class="w-12 h-12 sm:w-14 sm:h-14 rounded-xl object-contain border border-slate-200 bg-[#F5F8FC] p-1 shrink-0">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-extrabold text-[#FF6B00]">{{ $bk->booking_number }}</span>
                                <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold {{ $statusClasses }}">
                                    {{ $bk->status?->customerLabel() }}
                                </span>
                            </div>
                            <h2 class="mt-1 text-base sm:text-lg font-extrabold text-[#0A2540] leading-snug">
                                {{ $bk->service_name_snapshot }}
                            </h2>
                            <p class="text-xs text-[#64748B] mt-0.5">
                                Selected Mistri:
                                <span class="font-bold text-[#172B45]">{{ $bk->mistri?->name ?? 'Selected Mistri' }}</span>
                                @if ($bk->mistri?->mistriProfile?->provider_code)
                                    <span class="mx-1 text-slate-300">&bull;</span>
                                    <a href="{{ route('website.mistris.show', $bk->mistri->mistriProfile->provider_code) }}"
                                       class="font-bold text-[#FF6B00] hover:underline">
                                        View Profile
                                    </a>
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex sm:flex-col items-center sm:items-end justify-between sm:justify-start gap-2 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100 shrink-0">
                        <p class="text-base sm:text-lg font-extrabold text-[#0A2540]">
                            &#8377;{{ number_format((float) $bk->estimated_total_snapshot, 2) }}
                        </p>
                        @if ($latestPayment)
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $latestPayment->status === \App\Enums\PaymentStatus::Paid ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                                {{ $latestPayment->payment_method?->label() }}: {{ $latestPayment->status?->label() }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-slate-100 text-slate-600 px-2.5 py-0.5 text-[11px] font-semibold">
                                Pay on Service
                            </span>
                        @endif
                    </div>
                </div>

                @if ($bk->status === \App\Enums\BookingStatus::Rejected && $bk->rejection_reason)
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs text-rose-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span>Mistri could not accept: {{ $bk->rejection_reason }}</span>
                        @if ($bk->service)
                            <a href="{{ route('website.services.mistris', $bk->service->slug) }}" class="font-bold text-[#FF6B00] hover:underline shrink-0">
                                Choose Another Mistri &rarr;
                            </a>
                        @endif
                    </div>
                @endif

                @if ($bk->status === \App\Enums\BookingStatus::Completed)
                    @php $bookingReview = $bk->review; @endphp
                    <div class="rounded-xl bg-[#F8FAFC] border border-slate-200/80 px-3.5 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
                        @if ($bookingReview)
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-[#0A2540]">Your Rating</span>
                                    <span class="inline-flex items-center gap-0.5 text-sm leading-none" aria-label="{{ $bookingReview->rating }} out of 5 stars">
                                        @for ($i = 1; $i <= 5; $i++)
                                            <span class="{{ $i <= $bookingReview->rating ? 'text-[#FF6B00]' : 'text-slate-300' }}">{{ $i <= $bookingReview->rating ? '★' : '☆' }}</span>
                                        @endfor
                                    </span>
                                    <span class="font-extrabold text-[#0A2540]">{{ $bookingReview->rating }}/5</span>
                                    @if ($bookingReview->status === 'approved')
                                        <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Published</span>
                                    @elseif (in_array($bookingReview->status, ['rejected', 'flagged'], true))
                                        <span class="rounded-full bg-rose-50 border border-rose-200 px-2 py-0.5 text-[10px] font-bold text-rose-700">Hidden</span>
                                    @endif
                                </div>
                                @if ($bookingReview->comment && $bookingReview->status === 'approved')
                                    <p class="text-[11px] text-[#64748B] truncate">{{ \Illuminate\Support\Str::limit($bookingReview->comment, 90) }}</p>
                                @endif
                            </div>
                        @else
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-[#0A2540]">Your Rating</span>
                                <span class="inline-flex items-center gap-0.5 text-sm leading-none text-slate-300" aria-label="Not rated yet">☆ ☆ ☆ ☆ ☆</span>
                                <span class="text-[#64748B] font-medium">Not rated yet</span>
                            </div>
                            <a href="{{ route('customer.bookings.show', $bk->id) }}#review-section"
                               class="inline-flex items-center justify-center rounded-xl bg-[#FFF1E6] hover:bg-[#FFE3CC] border border-[#FDE4C8] px-3.5 py-1.5 text-xs font-extrabold text-[#FF6B00] transition shrink-0">
                                Rate &amp; Review
                            </a>
                        @endif
                    </div>
                @endif

                <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-[#64748B]">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 min-w-0">
                        <span class="inline-flex items-center gap-1.5 font-medium text-[#172B45]">
                            <svg class="w-3.5 h-3.5 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2"/>
                                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                            </svg>
                            <span>{{ $bk->scheduled_date?->format('d M Y') }} at {{ $bk->scheduled_time }}</span>
                        </span>

                        @php
                            $addrSnapshot = $bk->address_snapshot;
                            $formattedAddress = is_array($addrSnapshot)
                                ? implode(', ', array_filter([
                                    $addrSnapshot['address_line'] ?? null,
                                    $addrSnapshot['landmark'] ?? null,
                                    $addrSnapshot['city'] ?? null,
                                    $addrSnapshot['pincode'] ?? null,
                                ]))
                                : (string) ($addrSnapshot ?? '');
                        @endphp
                        @if ($formattedAddress !== '')
                            <span class="inline-flex items-center gap-1.5 min-w-0 truncate max-w-full sm:max-w-xs">
                                <svg class="w-3.5 h-3.5 text-[#0A2540]/60 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/>
                                </svg>
                                <span class="truncate">{{ $formattedAddress }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        @if (in_array($bk->status, [\App\Enums\BookingStatus::Pending, \App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true))
                            <button type="button"
                                    wire:click="openCancel({{ $bk->id }})"
                                    class="rounded-xl border border-rose-200 bg-rose-50/60 hover:bg-rose-100 px-3.5 py-2 text-xs font-bold text-rose-700 transition cursor-pointer">
                                Cancel
                            </button>
                        @endif
                        <a href="{{ route('customer.bookings.show', $bk->id) }}"
                           class="rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2 text-xs font-bold text-white transition">
                            View Details
                        </a>
                    </div>
                </div>
            </article>
        @empty
            {{-- E. Premium Empty State --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 p-7 sm:p-10 lg:p-12 shadow-xs text-center">
                <div class="mx-auto w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-8 h-8 sm:w-10 sm:h-10" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="3"/>
                        <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 15.5l2 2 3.5-4"/>
                    </svg>
                </div>

                @if ($summary['total'] > 0)
                    <h2 class="mt-4 text-lg sm:text-xl font-extrabold text-[#0A2540]">No Matching Bookings</h2>
                    <p class="mt-1.5 text-xs sm:text-sm text-[#64748B] max-w-md mx-auto">
                        No bookings match the selected status filter right now.
                    </p>
                    <button type="button"
                            wire:click="setTab('all')"
                            class="mt-5 inline-flex items-center justify-center rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-5 py-2.5 text-xs sm:text-sm font-bold text-white transition cursor-pointer">
                        Show All Bookings
                    </button>
                @else
                    <h2 class="mt-4 text-lg sm:text-xl font-extrabold text-[#0A2540]">No Bookings Yet</h2>
                    <p class="mt-1.5 text-xs sm:text-sm text-[#64748B] max-w-md mx-auto leading-relaxed">
                        Your home service journey starts here. Find a trusted professional and book your first service.
                    </p>
                    <p class="mt-1 text-[11px] text-slate-400">Your upcoming bookings will appear here.</p>
                    <a href="{{ route('website.services') }}"
                       class="mt-5 inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-6 py-3 text-sm font-extrabold text-white shadow-sm transition">
                        <span>Explore Services</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                        </svg>
                    </a>
                @endif
            </div>
        @endforelse
    </div>

    @if ($bookings->hasPages())
        <div>{{ $bookings->links() }}</div>
    @endif

    @if ($cancellingBookingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 space-y-4 shadow-xl border border-slate-200">
                <h3 class="text-base font-extrabold text-[#0A2540]">Cancel Booking</h3>
                <textarea wire:model="cancellationReason" rows="3" placeholder="Reason for cancellation..." class="w-full rounded-xl border border-slate-300 p-3 text-sm focus:border-[#FF6B00] focus:outline-none"></textarea>
                @error('cancellationReason') <p class="text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('cancellingBookingId', null)" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-[#0A2540] cursor-pointer">Close</button>
                    <button type="button" wire:click="cancelBooking" class="rounded-xl bg-rose-600 hover:bg-rose-700 px-4 py-2 text-xs font-bold text-white cursor-pointer">Confirm Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>
