<div class="space-y-5" x-data @admin-global-search.window="$wire.set('search', $event.detail)">
    @php
        $kpis = $dashboard['kpis'] ?? [];
        $regTrends = $dashboard['registration_trends'] ?? [];
        $bookingTrends = $dashboard['booking_trends'] ?? [];
        $revenueTrends = $dashboard['revenue_trends'] ?? [];
        $statusDist = $dashboard['booking_status_distribution'] ?? [];
        $recentBookings = $dashboard['recent_bookings'] ?? [];
        $recentPayments = $dashboard['recent_payments'] ?? [];
        $recentCustomers = $dashboard['recent_customers'] ?? [];
        $recentMistris = $dashboard['recent_mistris'] ?? [];
        $pendingMistris = $dashboard['pending_mistris'] ?? [];
        $topMistris = $dashboard['top_mistris'] ?? [];
        $recentAuth = $dashboard['recent_auth_activity'] ?? [];
        $permissions = $dashboard['permissions'] ?? [];
        $days = (int) ($dashboard['days'] ?? 7);
        $currencySymbol = ($kpis['currency'] ?? 'INR') === 'INR' ? '₹' : (($kpis['currency'] ?? 'INR').' ');

        $buildSvgCoords = function (array $series, array $keys, int $w = 460, int $h = 130): array {
            $padX = 12;
            $padY = 14;
            $plotW = $w - ($padX * 2);
            $plotH = $h - ($padY * 2);
            $count = max(1, count($series));
            $maxVal = 1.0;
            foreach ($series as $pt) {
                foreach ($keys as $k) {
                    $maxVal = max($maxVal, (float) ($pt[$k] ?? 0));
                }
            }
            $lines = [];
            $areas = [];
            foreach ($keys as $k) {
                $pts = [];
                foreach ($series as $idx => $pt) {
                    $x = $count > 1 ? $padX + ($idx / ($count - 1)) * $plotW : $padX + $plotW / 2;
                    $y = $padY + $plotH - (((float) ($pt[$k] ?? 0)) / $maxVal) * $plotH;
                    $pts[] = round($x, 1).','.round($y, 1);
                }
                $line = implode(' ', $pts);
                $lines[$k] = $line;
                $areas[$k] = $line !== '' ? "{$line} ".($padX + $plotW).",".($padY + $plotH)." {$padX},".($padY + $plotH) : '';
            }
            return ['lines' => $lines, 'areas' => $areas, 'padX' => $padX, 'padY' => $padY, 'plotW' => $plotW, 'plotH' => $plotH];
        };

        $regSvg = $buildSvgCoords($regTrends, ['customers', 'mistris']);
        $bookSvg = $buildSvgCoords($bookingTrends, ['total', 'completed']);
        $revSvg = $buildSvgCoords($revenueTrends, ['gross', 'net']);

        $totalBookingDist = max(1, array_sum(array_column($statusDist, 'count')));

        $pendingActionsTotal = ($kpis['pending_verifications'] ?? 0)
            + ($kpis['pending_bookings'] ?? 0)
            + ($kpis['pending_payments_count'] ?? 0)
            + ($kpis['pending_refunds'] ?? 0);

        $serviceCategories = [
            ['label' => 'Repair & Maintenance', 'bg' => 'bg-[#EEF5FF]', 'text' => 'text-[#2563EB]', 'icon' => 'M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63'],
            ['label' => 'Electrical Service', 'bg' => 'bg-[#FFF4E8]', 'text' => 'text-[#FF7900]', 'icon' => 'M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z'],
            ['label' => 'Plumbing Service', 'bg' => 'bg-[#EEF5FF]', 'text' => 'text-[#0284C7]', 'icon' => 'M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636'],
            ['label' => 'AC & Appliance Service', 'bg' => 'bg-[#EEF4FC]', 'text' => 'text-[#092D55]', 'icon' => 'M3.75 6A2.25 2.25 0 016 3.75h12A2.25 2.25 0 0120.25 6v3A2.25 2.25 0 0118 11.25H6A2.25 2.25 0 013.75 9V6z'],
            ['label' => 'Cleaning Service', 'bg' => 'bg-[#EAF8F0]', 'text' => 'text-[#16A34A]', 'icon' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z'],
            ['label' => 'Patient Care', 'bg' => 'bg-[#FDEFF4]', 'text' => 'text-[#DB2777]', 'icon' => 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z'],
            ['label' => 'Cooking Service', 'bg' => 'bg-[#FFF4E8]', 'text' => 'text-[#D97706]', 'icon' => 'M15.362 5.214A8.252 8.252 0 0112 21 8.25 8.25 0 016.038 7.048 8.287 8.287 0 009 9.6a8.983 8.983 0 013.361-6.867 8.21 8.21 0 003 2.48z'],
            ['label' => 'Driver & Transport', 'bg' => 'bg-[#EEF5FF]', 'text' => 'text-[#1D4ED8]', 'icon' => 'M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12'],
            ['label' => 'More Services', 'bg' => 'bg-[#F3EEFF]', 'text' => 'text-[#7C3AED]', 'icon' => 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z'],
        ];
    @endphp

    {{-- Welcome Heading & Date Filter Row --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#092D55]">Admin Dashboard</h1>
            <p class="text-sm text-slate-600">
                Welcome back, {{ auth()->user()->name }}! Real-time overview in Asia/Kolkata ({{ $dashboard['generated_at'] ?? '' }}).
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0">
            <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3 py-1.5 shadow-2xs">
                <svg class="h-4 w-4 text-slate-500 mr-2" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                </svg>
                <select wire:model.live="dateRangeDays"
                        aria-label="Date range filter"
                        class="bg-transparent text-xs font-medium text-slate-700 focus:outline-none cursor-pointer">
                    <option value="7">Last 7 Days</option>
                    <option value="30">Last 30 Days</option>
                </select>
            </div>

            <button type="button"
                    wire:click="refreshData"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#092D55] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#072240] disabled:opacity-60 transition-colors cursor-pointer">
                <svg wire:loading.class="animate-spin" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                </svg>
                <span wire:loading.remove wire:target="refreshData">Refresh</span>
                <span wire:loading wire:target="refreshData">Syncing...</span>
            </button>
        </div>
    </div>

    {{-- Primary 6 Pastel KPI Cards --}}
    <section aria-label="Core KPIs" class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-4">
        {{-- 1. Total Customers --}}
        <div class="rounded-2xl bg-[#EEF5FF] border border-[#DCE8FC] p-4 shadow-2xs">
            <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white text-[#2563EB] shadow-2xs">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0z" />
                </svg>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#092D55]">{{ number_format($kpis['total_customers'] ?? 0) }}</p>
            <p class="text-xs font-medium text-slate-700">Total Customers</p>
            <p class="mt-1.5 text-[11px] font-semibold text-emerald-700">+{{ number_format($kpis['new_customers_in_range'] ?? 0) }} in {{ $days }}d</p>
        </div>

        {{-- 2. Total Mistris --}}
        <div class="rounded-2xl bg-[#FFF4E8] border border-[#FDE4C8] p-4 shadow-2xs">
            <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white text-[#FF7900] shadow-2xs">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63" />
                </svg>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#092D55]">{{ number_format($kpis['total_mistris'] ?? 0) }}</p>
            <p class="text-xs font-medium text-slate-700">Total Mistris</p>
            <p class="mt-1.5 text-[11px] font-semibold text-emerald-700">Verified Mistris: {{ number_format($kpis['verified_mistris'] ?? 0) }}</p>
        </div>

        {{-- 3. Total Bookings --}}
        <div class="rounded-2xl bg-[#F3EEFF] border border-[#E5DBFC] p-4 shadow-2xs">
            <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white text-[#7C3AED] shadow-2xs">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                </svg>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#092D55]">{{ number_format($kpis['total_bookings'] ?? 0) }}</p>
            <p class="text-xs font-medium text-slate-700">Total Bookings</p>
            <p class="mt-1.5 text-[11px] font-semibold text-[#7C3AED]">Today: {{ number_format($kpis['todays_bookings'] ?? 0) }}</p>
        </div>

        {{-- 4. Total Revenue (Net & Gross) --}}
        <div class="rounded-2xl bg-[#EAF8F0] border border-[#D1F0DF] p-4 shadow-2xs">
            <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white text-[#16A34A] shadow-2xs">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                </svg>
            </div>
            <p class="mt-3 text-xl font-bold text-[#092D55] truncate">{{ $currencySymbol }}{{ number_format((float) ($kpis['net_revenue'] ?? 0), 2) }}</p>
            <p class="text-xs font-medium text-slate-700">Total Revenue (Net)</p>
            <p class="mt-1.5 text-[11px] font-semibold text-emerald-700 truncate">Gross: {{ $currencySymbol }}{{ number_format((float) ($kpis['gross_revenue'] ?? 0), 2) }}</p>
        </div>

        {{-- 5. Pending Payments --}}
        <div class="rounded-2xl bg-[#FDEFF4] border border-[#FADCE7] p-4 shadow-2xs">
            <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white text-[#DB2777] shadow-2xs">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#092D55]">{{ number_format($kpis['pending_payments_count'] ?? 0) }}</p>
            <p class="text-xs font-medium text-slate-700">Pending Payments</p>
            <p class="mt-1.5 text-[11px] font-semibold text-[#DB2777] truncate">Due: {{ $currencySymbol }}{{ number_format((float) ($kpis['pending_payments_amount'] ?? 0), 2) }}</p>
        </div>

        {{-- 6. Pending Verifications --}}
        <div class="rounded-2xl bg-[#EEF4FC] border border-[#D8E6FA] p-4 shadow-2xs">
            <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white text-[#092D55] shadow-2xs">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#092D55]">{{ number_format($kpis['pending_verifications'] ?? 0) }}</p>
            <p class="text-xs font-medium text-slate-700">Pending Verifications</p>
            <p class="mt-1.5 text-[11px] font-semibold text-[#FF7900]">Mistri KYC Queue</p>
        </div>
    </section>

    {{-- Secondary Booking & Today Revenue Breakdown Strip --}}
    <section aria-label="Booking and Revenue Breakdown" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="rounded-xl bg-white border border-slate-200 px-3.5 py-2.5">
            <p class="text-[11px] text-slate-500">Pending Requests</p>
            <p class="text-base font-bold text-amber-600">{{ number_format($kpis['pending_bookings'] ?? 0) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 px-3.5 py-2.5">
            <p class="text-[11px] text-slate-500">Accepted / Confirmed</p>
            <p class="text-base font-bold text-[#2563EB]">{{ number_format($kpis['accepted_confirmed_bookings'] ?? 0) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 px-3.5 py-2.5">
            <p class="text-[11px] text-slate-500">Ongoing Bookings</p>
            <p class="text-base font-bold text-[#FF7900]">{{ number_format($kpis['ongoing_bookings'] ?? 0) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 px-3.5 py-2.5">
            <p class="text-[11px] text-slate-500">Completed Bookings</p>
            <p class="text-base font-bold text-emerald-700">{{ number_format($kpis['completed_bookings'] ?? 0) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 px-3.5 py-2.5">
            <p class="text-[11px] text-slate-500">Cancelled / Rejected / Expired</p>
            <p class="text-base font-bold text-slate-600">{{ number_format($kpis['cancelled_rejected_expired_bookings'] ?? 0) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 px-3.5 py-2.5">
            <p class="text-[11px] text-slate-500">Today&apos;s Revenue (Net)</p>
            <p class="text-base font-bold text-emerald-700">{{ $currencySymbol }}{{ number_format((float) ($kpis['todays_net_revenue'] ?? 0), 2) }}</p>
        </div>
    </section>

    {{-- Middle Charts Row: Booking Trends, Revenue Trends, Status Distribution, Pending Actions --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Booking Trends Chart --}}
        <div class="lg:col-span-5 rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs flex flex-col justify-between">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-bold text-[#092D55]">Booking Trends</h2>
                    <p class="text-[11px] text-slate-500">Live {{ $days }}-day booking volume (Asia/Kolkata)</p>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-medium text-slate-600">
                    <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-[#2563EB]"></span> Total</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-[#FF7900]"></span> Completed</span>
                </div>
            </div>

            <div class="w-full overflow-hidden">
                <svg viewBox="0 0 460 130" class="w-full h-36">
                    @foreach ([0.25, 0.5, 0.75, 1] as $lineRatio)
                        <line x1="{{ $bookSvg['padX'] }}" y1="{{ $bookSvg['padY'] + $bookSvg['plotH'] * (1 - $lineRatio) }}" x2="{{ $bookSvg['padX'] + $bookSvg['plotW'] }}" y2="{{ $bookSvg['padY'] + $bookSvg['plotH'] * (1 - $lineRatio) }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    @endforeach
                    @if (($bookSvg['lines']['total'] ?? '') !== '')
                        <polyline fill="none" stroke="#2563EB" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $bookSvg['lines']['total'] }}" />
                    @endif
                    @if (($bookSvg['lines']['completed'] ?? '') !== '')
                        <polyline fill="none" stroke="#FF7900" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $bookSvg['lines']['completed'] }}" />
                    @endif
                </svg>
            </div>

            <div class="mt-2 flex items-center justify-between text-[10px] text-slate-400">
                <span>{{ $bookingTrends[0]['label'] ?? '' }}</span>
                <span>{{ $bookingTrends[(int) floor(max(0, count($bookingTrends) - 1) / 2)]['label'] ?? '' }}</span>
                <span>{{ $bookingTrends[max(0, count($bookingTrends) - 1)]['label'] ?? '' }}</span>
            </div>
        </div>

        {{-- Booking Status Distribution --}}
        <div class="lg:col-span-4 rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h2 class="text-sm font-bold text-[#092D55]">Booking Status Distribution</h2>
                <span class="rounded-full bg-[#F4F7FB] px-2 py-0.5 text-[10px] font-semibold text-[#092D55] border border-slate-200">
                    {{ number_format($kpis['total_bookings'] ?? 0) }} Total
                </span>
            </div>

            @if (($kpis['total_bookings'] ?? 0) === 0)
                <div class="rounded-xl bg-[#F4F7FB] p-6 text-center text-xs text-slate-500 my-auto">
                    No bookings recorded yet.
                </div>
            @else
                <ul class="space-y-1.5 text-xs">
                    @foreach ($statusDist as $item)
                        @if ($item['count'] > 0)
                            @php($pct = round(($item['count'] / $totalBookingDist) * 100))
                            <li class="space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-medium text-slate-700">{{ $item['label'] }}</span>
                                    <span class="font-semibold text-[#092D55]">{{ $item['count'] }} ({{ $pct }}%)</span>
                                </div>
                                <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                    <div class="h-full rounded-full" style="width: {{ $pct }}%; background-color: {{ $item['color'] }};"></div>
                                </div>
                            </li>
                        @endif
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Pending Actions Panel --}}
        <div class="lg:col-span-3 rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-[#092D55]">Pending Actions</h2>
                <span class="rounded-full bg-rose-500 px-2 py-0.5 text-[11px] font-bold text-white">
                    {{ number_format($pendingActionsTotal) }}
                </span>
            </div>

            <ul class="space-y-2 text-xs">
                <li class="flex items-center justify-between rounded-xl bg-[#F4F7FB] px-3 py-2">
                    <span class="font-medium text-slate-700">Mistri KYC Verification</span>
                    <span class="rounded-md bg-rose-100 px-2 py-0.5 font-bold text-rose-700">
                        {{ number_format($kpis['pending_verifications'] ?? 0) }}
                    </span>
                </li>
                <li class="flex items-center justify-between rounded-xl bg-[#F4F7FB] px-3 py-2">
                    <span class="font-medium text-slate-700">New Booking Requests</span>
                    <span class="rounded-md bg-amber-100 px-2 py-0.5 font-bold text-amber-800">
                        {{ number_format($kpis['pending_bookings'] ?? 0) }}
                    </span>
                </li>
                <li class="flex items-center justify-between rounded-xl bg-[#F4F7FB] px-3 py-2">
                    <span class="font-medium text-slate-700">Refund Requests</span>
                    <span class="rounded-md bg-blue-100 px-2 py-0.5 font-bold text-blue-800">
                        {{ number_format($kpis['pending_refunds'] ?? 0) }}
                    </span>
                </li>
                <li class="flex items-center justify-between rounded-xl bg-[#F4F7FB] px-3 py-2 text-slate-500">
                    <span>Support Tickets</span>
                    <span class="text-[10px] font-semibold">Coming Soon</span>
                </li>
                <li class="flex items-center justify-between rounded-xl bg-[#F4F7FB] px-3 py-2 text-slate-500">
                    <span>Review Moderation</span>
                    <span class="text-[10px] font-semibold">Coming Soon</span>
                </li>
            </ul>

            <button type="button"
                    wire:click="refreshData"
                    class="mt-3 w-full rounded-xl bg-[#FFF4E8] py-2 text-xs font-semibold text-[#FF7900] hover:bg-[#ffe8cf] transition-colors cursor-pointer">
                Refresh Pending Queue &rarr;
            </button>
        </div>
    </div>

    {{-- Second Charts Row: Revenue Trends + Customer & Mistri Registration Trends --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Revenue Trends --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-bold text-[#092D55]">Revenue Trends</h2>
                    <p class="text-[11px] text-slate-500">Collected Gross vs Net ({{ $days }}d) &bull; Refunded: {{ $currencySymbol }}{{ number_format((float) ($kpis['total_refunded'] ?? 0), 2) }}</p>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-medium text-slate-600">
                    <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-[#16A34A]"></span> Net</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-[#092D55]"></span> Gross</span>
                </div>
            </div>
            <div class="w-full overflow-hidden">
                <svg viewBox="0 0 460 130" class="w-full h-32">
                    @foreach ([0.25, 0.5, 0.75, 1] as $lineRatio)
                        <line x1="{{ $revSvg['padX'] }}" y1="{{ $revSvg['padY'] + $revSvg['plotH'] * (1 - $lineRatio) }}" x2="{{ $revSvg['padX'] + $revSvg['plotW'] }}" y2="{{ $revSvg['padY'] + $revSvg['plotH'] * (1 - $lineRatio) }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    @endforeach
                    @if (($revSvg['lines']['gross'] ?? '') !== '')
                        <polyline fill="none" stroke="#092D55" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" points="{{ $revSvg['lines']['gross'] }}" />
                    @endif
                    @if (($revSvg['lines']['net'] ?? '') !== '')
                        <polyline fill="none" stroke="#16A34A" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $revSvg['lines']['net'] }}" />
                    @endif
                </svg>
            </div>
            <div class="mt-2 flex items-center justify-between text-[10px] text-slate-400">
                <span>{{ $revenueTrends[0]['label'] ?? '' }}</span>
                <span>{{ $revenueTrends[(int) floor(max(0, count($revenueTrends) - 1) / 2)]['label'] ?? '' }}</span>
                <span>{{ $revenueTrends[max(0, count($revenueTrends) - 1)]['label'] ?? '' }}</span>
            </div>
        </div>

        {{-- Customer & Mistri Registration Trends --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-bold text-[#092D55]">Customer &amp; Mistri Registrations</h2>
                    <p class="text-[11px] text-slate-500">Live {{ $days }}-day onboarding trend</p>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-medium text-slate-600">
                    <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-[#2563EB]"></span> Customers</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-[#FF7900]"></span> Mistris</span>
                </div>
            </div>
            <div class="w-full overflow-hidden">
                <svg viewBox="0 0 460 130" class="w-full h-32">
                    @foreach ([0.25, 0.5, 0.75, 1] as $lineRatio)
                        <line x1="{{ $regSvg['padX'] }}" y1="{{ $regSvg['padY'] + $regSvg['plotH'] * (1 - $lineRatio) }}" x2="{{ $regSvg['padX'] + $regSvg['plotW'] }}" y2="{{ $regSvg['padY'] + $regSvg['plotH'] * (1 - $lineRatio) }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    @endforeach
                    @if (($regSvg['lines']['customers'] ?? '') !== '')
                        <polyline fill="none" stroke="#2563EB" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $regSvg['lines']['customers'] }}" />
                    @endif
                    @if (($regSvg['lines']['mistris'] ?? '') !== '')
                        <polyline fill="none" stroke="#FF7900" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $regSvg['lines']['mistris'] }}" />
                    @endif
                </svg>
            </div>
            <div class="mt-2 flex items-center justify-between text-[10px] text-slate-400">
                <span>{{ $regTrends[0]['label'] ?? '' }}</span>
                <span>{{ $regTrends[(int) floor(max(0, count($regTrends) - 1) / 2)]['label'] ?? '' }}</span>
                <span>{{ $regTrends[max(0, count($regTrends) - 1)]['label'] ?? '' }}</span>
            </div>
        </div>
    </div>

    {{-- Bottom Data Row: Recent Bookings, Payments, Customers, Mistris, Security + Top Mistris & Quick Actions --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Left Column --}}
        <div class="lg:col-span-7 space-y-5">
            {{-- Recent Bookings --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold text-[#092D55]">Recent Bookings</h2>
                    @if ($permissions['can_view_bookings'] ?? false)
                        <a href="{{ route('admin.bookings.index') }}" class="text-xs font-semibold text-[#FF7900] hover:underline">View All &rarr;</a>
                    @endif
                </div>

                @if (!($permissions['can_view_bookings'] ?? false))
                    <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-500">
                        Requires <span class="font-mono">bookings.view</span> permission.
                    </div>
                @elseif (count($recentBookings) === 0)
                    <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-600">
                        No bookings recorded yet.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-500">
                                    <th class="pb-2 font-semibold">Booking #</th>
                                    <th class="pb-2 font-semibold">Customer</th>
                                    <th class="pb-2 font-semibold">Service</th>
                                    <th class="pb-2 font-semibold text-right">Amount</th>
                                    <th class="pb-2 font-semibold text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($recentBookings as $booking)
                                    <tr>
                                        <td class="py-2 font-semibold">
                                            <a href="{{ route('admin.bookings.show', $booking['id']) }}" class="text-[#092D55] hover:text-[#FF7900] hover:underline">
                                                {{ $booking['booking_number'] }}
                                            </a>
                                        </td>
                                        <td class="py-2 text-slate-700">{{ $booking['customer_name'] }}</td>
                                        <td class="py-2 text-slate-600">{{ $booking['service_name'] }}</td>
                                        <td class="py-2 text-right font-semibold">{{ $currencySymbol }}{{ $booking['estimated_total'] }}</td>
                                        <td class="py-2 text-right">
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                                                {{ $booking['status_label'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Recent Payments --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold text-[#092D55]">Recent Payments</h2>
                    @if ($permissions['can_view_payments'] ?? false)
                        <a href="{{ route('admin.finance.payments.index') }}" class="text-xs font-semibold text-[#FF7900] hover:underline">View All &rarr;</a>
                    @endif
                </div>

                @if (!($permissions['can_view_payments'] ?? false))
                    <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-500">
                        Requires <span class="font-mono">payments.view</span> permission.
                    </div>
                @elseif (count($recentPayments) === 0)
                    <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-600">
                        No payments recorded yet.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-500">
                                    <th class="pb-2 font-semibold">Payment #</th>
                                    <th class="pb-2 font-semibold">Booking #</th>
                                    <th class="pb-2 font-semibold">Method</th>
                                    <th class="pb-2 font-semibold text-right">Amount</th>
                                    <th class="pb-2 font-semibold text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($recentPayments as $payment)
                                    <tr>
                                        <td class="py-2 font-semibold">
                                            <a href="{{ route('admin.finance.payments.show', $payment['id']) }}" class="text-[#092D55] hover:text-[#FF7900] hover:underline">
                                                {{ $payment['payment_number'] }}
                                            </a>
                                        </td>
                                        <td class="py-2 text-slate-600">{{ $payment['booking_number'] }}</td>
                                        <td class="py-2 text-slate-600">{{ $payment['method_label'] }}</td>
                                        <td class="py-2 text-right font-semibold">{{ $currencySymbol }}{{ $payment['amount'] }}</td>
                                        <td class="py-2 text-right">
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $payment['status'] === 'paid' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700' }}">
                                                {{ $payment['status_label'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Live Customer & Mistri Registrations --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                {{-- Recent Customers --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-[#092D55]">Recent Customers</h3>
                        <span class="text-[11px] text-slate-400">Masked Phone</span>
                    </div>

                    @if (!($permissions['can_view_customers'] ?? false))
                        <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-500">
                            Requires <span class="font-mono">customers.manage</span> permission.
                        </div>
                    @elseif (count($recentCustomers) === 0)
                        <div class="rounded-xl bg-[#F4F7FB] p-4 text-center">
                            <p class="text-xs font-semibold text-slate-700">No customers registered yet</p>
                        </div>
                    @else
                        <ul class="divide-y divide-slate-100 text-xs">
                            @foreach ($recentCustomers as $customer)
                                <li class="py-2 flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.customers.show', $customer['user_id']) }}" class="font-semibold text-slate-900 hover:text-[#FF7900] truncate block">
                                            {{ $customer['name'] }}
                                        </a>
                                        <p class="font-mono text-[11px] text-slate-500">{{ $customer['phone_masked'] }}</p>
                                    </div>
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                        {{ ucfirst($customer['status']) }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                {{-- Recent Mistris & Pending Verification Queue --}}
                <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-[#092D55]">Recent Mistris &amp; KYC</h3>
                        <span class="text-[11px] text-slate-400">Masked Phone</span>
                    </div>

                    @if (!($permissions['can_view_mistris'] ?? false))
                        <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-500">
                            Requires <span class="font-mono">mistris.manage</span> permission.
                        </div>
                    @elseif (count($recentMistris) === 0)
                        <div class="rounded-xl bg-[#F4F7FB] p-4 text-center space-y-1">
                            <p class="text-xs font-semibold text-slate-700">No Mistris registered yet</p>
                            <p class="text-[11px] text-slate-500">No pending verifications</p>
                        </div>
                    @else
                        <ul class="divide-y divide-slate-100 text-xs">
                            @foreach ($recentMistris as $mistri)
                                <li class="py-2 flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.mistris.show', $mistri['user_id']) }}" class="font-semibold text-slate-900 hover:text-[#FF7900] truncate block">
                                            {{ $mistri['name'] }}
                                        </a>
                                        <p class="text-[11px] text-slate-500">{{ $mistri['provider_code'] }} &bull; {{ $mistri['phone_masked'] }}</p>
                                    </div>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $mistri['verification_status'] === 'verified' ? 'bg-emerald-50 text-emerald-700' : 'bg-[#FFF4E8] text-[#FF7900]' }}">
                                        {{ ucfirst($mistri['verification_status']) }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            {{-- Recent Authentication & Security Activity --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-bold text-[#092D55]">Recent Security Activity</h3>
                    <span class="text-[11px] text-slate-400">auth_audit_logs</span>
                </div>

                @if (!($permissions['can_view_audit_logs'] ?? false))
                    <div class="rounded-xl bg-[#F4F7FB] p-4 text-center text-xs text-slate-500">
                        Restricted to Super Admin / Admin / <span class="font-mono">audit_logs.view</span>.
                    </div>
                @elseif (count($recentAuth) === 0)
                    <div class="rounded-xl bg-[#F4F7FB] p-4 text-center">
                        <p class="text-xs font-semibold text-slate-700">No authentication events recorded yet</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-500">
                                    <th class="pb-2 font-semibold">Event</th>
                                    <th class="pb-2 font-semibold">Identifier</th>
                                    <th class="pb-2 font-semibold">Status</th>
                                    <th class="pb-2 font-semibold text-right">Time</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($recentAuth as $event)
                                    <tr>
                                        <td class="py-2 font-medium text-slate-900">{{ $event['event'] }}</td>
                                        <td class="py-2 font-mono text-slate-600">{{ $event['identifier_masked'] }}</td>
                                        <td class="py-2">
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $event['status'] === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                                {{ ucfirst($event['status']) }}
                                            </span>
                                        </td>
                                        <td class="py-2 text-right text-slate-500">{{ $event['created_at'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Right Column: Top Performing Mistris + 2x2 Quick Actions --}}
        <div class="lg:col-span-5 space-y-5">
            {{-- Top Performing Mistris --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold text-[#092D55]">Top Performing Mistris</h2>
                    <span class="text-[11px] font-semibold text-[#FF7900]">Verified: {{ number_format($kpis['verified_mistris'] ?? 0) }}</span>
                </div>

                @if (!($permissions['can_view_mistris'] ?? false))
                    <div class="rounded-xl bg-[#F4F7FB] p-5 text-center text-xs text-slate-500">
                        Requires <span class="font-mono">mistris.manage</span> permission.
                    </div>
                @elseif (count($topMistris) === 0)
                    <div class="rounded-xl bg-[#F4F7FB] p-5 text-center text-xs text-slate-600">
                        No Mistris onboarded yet.
                    </div>
                @else
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($topMistris as $mistri)
                            <li class="py-2.5 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-[#092D55] text-white font-semibold text-[11px] shrink-0">
                                        {{ \Illuminate\Support\Str::substr($mistri['name'], 0, 2) }}
                                    </span>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.mistris.show', $mistri['user_id']) }}" class="font-semibold text-slate-900 hover:text-[#FF7900] truncate block">
                                            {{ $mistri['name'] }}
                                        </a>
                                        <p class="text-[11px] text-slate-500 truncate">{{ $mistri['provider_code'] }} &bull; {{ $mistri['service_area_summary'] }}</p>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="font-bold text-[#FF7900]">&#9733; {{ $mistri['avg_rating'] }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $mistri['total_jobs_completed'] }} jobs</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Quick Actions 2x2 Grid --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-2xs">
                <h2 class="text-sm font-bold text-[#092D55] mb-3">Quick Actions</h2>
                <div class="grid grid-cols-2 gap-3">
                    @if (auth()->user()->can('users.manage') || auth()->user()->hasRole('super_admin'))
                        <a href="{{ route('admin.staff.index') }}"
                           class="rounded-xl bg-[#EAF8F0] border border-[#D1F0DF] p-4 text-center hover:shadow-xs transition-shadow">
                            <span class="block text-xs font-bold text-[#092D55]">Add Staff</span>
                            <span class="block mt-0.5 text-[10px] text-emerald-700">Open Staff Manager</span>
                        </a>
                    @else
                        <div class="rounded-xl bg-[#EAF8F0] border border-[#D1F0DF] p-4 text-center opacity-70">
                            <span class="block text-xs font-bold text-[#092D55]">Add Staff</span>
                            <span class="block mt-0.5 text-[10px] text-slate-500">Restricted</span>
                        </div>
                    @endif

                    @if (auth()->user()->can('roles.manage') || auth()->user()->hasRole('super_admin'))
                        <a href="{{ route('admin.roles.index') }}"
                           class="rounded-xl bg-[#F3EEFF] border border-[#E5DBFC] p-4 text-center hover:shadow-xs transition-shadow">
                            <span class="block text-xs font-bold text-[#092D55]">Roles &amp; RBAC</span>
                            <span class="block mt-0.5 text-[10px] text-[#7C3AED]">Open Matrix</span>
                        </a>
                    @else
                        <div class="rounded-xl bg-[#F3EEFF] border border-[#E5DBFC] p-4 text-center opacity-70">
                            <span class="block text-xs font-bold text-[#092D55]">Roles &amp; RBAC</span>
                            <span class="block mt-0.5 text-[10px] text-slate-500">Restricted</span>
                        </div>
                    @endif

                    @if (auth()->user()->can('services.manage') || auth()->user()->hasAnyRole(['super_admin', 'admin']))
                        <a href="{{ route('admin.services.index', ['create' => 1]) }}"
                           class="rounded-xl bg-[#EEF5FF] border border-[#DCE8FC] p-4 text-center hover:shadow-xs transition-shadow">
                            <span class="block text-xs font-bold text-[#092D55]">Add Service</span>
                            <span class="block mt-0.5 text-[10px] text-[#2563EB]">Open Service Catalog</span>
                        </a>
                    @else
                        <div class="rounded-xl bg-[#EEF5FF] border border-[#DCE8FC] p-4 text-center opacity-70">
                            <span class="block text-xs font-bold text-[#092D55]">Add Service</span>
                            <span class="block mt-0.5 text-[10px] text-slate-500">Restricted</span>
                        </div>
                    @endif

                    @if (auth()->user()->can('offers.manage') || auth()->user()->hasAnyRole(['super_admin', 'admin']))
                        <a href="{{ route('admin.offers.index', ['tab' => 'create']) }}"
                           class="rounded-xl bg-[#FFF4E8] border border-[#FDE4C8] p-4 text-center hover:shadow-xs transition-shadow">
                            <span class="block text-xs font-bold text-[#092D55]">Create Offer</span>
                            <span class="block mt-0.5 text-[10px] text-[#FF7900]">Open Offers Manager</span>
                        </a>
                    @else
                        <div class="rounded-xl bg-[#FFF4E8] border border-[#FDE4C8] p-4 text-center opacity-70">
                            <span class="block text-xs font-bold text-[#092D55]">Create Offer</span>
                            <span class="block mt-0.5 text-[10px] text-slate-500">Restricted</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Bottom Service Categories Shortcut Row --}}
    <section aria-label="Service Categories" class="rounded-2xl bg-white border border-slate-200 p-4 shadow-2xs">
        <div class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-9 gap-3">
            @foreach ($serviceCategories as $category)
                <div class="rounded-xl {{ $category['bg'] }} p-3 flex flex-col items-center justify-center text-center gap-1.5">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-white {{ $category['text'] }} shadow-2xs">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $category['icon'] }}" />
                        </svg>
                    </span>
                    <span class="text-[11px] font-semibold text-[#092D55] leading-tight">{{ $category['label'] }}</span>
                </div>
            @endforeach
        </div>
    </section>
</div>
