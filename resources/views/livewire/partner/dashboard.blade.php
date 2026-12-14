<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Welcome, {{ $user->name }}</h1>
            <p class="text-xs sm:text-sm text-slate-600">Partner Code: <span class="font-bold text-[#0A2540]">{{ $profile->provider_code }}</span></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('partner.bookings') }}" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2.5 text-xs font-bold text-white shadow-xs transition">
                Manage Bookings
            </a>
            <a href="{{ route('partner.availability') }}" class="rounded-[12px] border border-slate-200 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-bold text-[#0A2540] transition">
                {{ $profile->is_available ? 'Available Today' : 'Availability Paused' }}
            </a>
        </div>
    </div>

    @if ($profile->verification_status->value === 'rejected')
        <div class="rounded-[16px] bg-rose-50 border border-rose-200 p-4 sm:p-5 space-y-1.5">
            <h2 class="text-sm font-extrabold text-rose-900">KYC / Verification Action Required</h2>
            <p class="text-xs text-rose-800">{{ $profile->kyc_rejection_reason ?: 'Please review and re-upload your KYC documents.' }}</p>
            <a href="{{ route('partner.kyc') }}" class="inline-block mt-1 text-xs font-bold text-rose-900 underline">Update KYC Documents &rarr;</a>
        </div>
    @elseif ($profile->verification_status->value === 'pending')
        <div class="rounded-[16px] bg-amber-50 border border-amber-200 p-4 sm:p-5">
            <h2 class="text-sm font-extrabold text-amber-900">Account Under Review</h2>
            <p class="text-xs text-amber-800 mt-1">Your partner profile and KYC documents are pending admin verification. Once approved, customers can book you directly.</p>
        </div>
    @endif

    {{-- Profile Completion & Required Actions --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0A2540]">Profile Completion</h2>
                <span class="text-sm font-extrabold text-[#FF6B00]">{{ $profileCompletion }}%</span>
            </div>
            <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                <div class="bg-[#FF6B00] h-2.5 rounded-full" style="width: {{ $profileCompletion }}%"></div>
            </div>
            @if ($requiredActions !== [])
                <ul class="space-y-1.5 pt-1">
                    @foreach ($requiredActions as $action)
                        <li>
                            <a href="{{ route($action['route']) }}" class="text-xs font-semibold text-[#0A2540] hover:text-[#FF6B00] flex items-center justify-between gap-2">
                                <span>&bull; {{ $action['label'] }}</span>
                                <span class="text-[#FF6B00]">&rarr;</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-xs text-emerald-700 font-semibold">All core partner profile sections completed.</p>
            @endif
        </div>

        {{-- Booking KPIs --}}
        <div class="lg:col-span-2 grid grid-cols-2 sm:grid-cols-3 gap-3.5">
            @foreach ([
                ['New Requests', $pendingCount, 'text-[#FF6B00]'],
                ['Accepted', $acceptedCount, 'text-[#0A2540]'],
                ['Upcoming', $upcomingCount, 'text-sky-700'],
                ['Completed', $completedCount, 'text-emerald-700'],
                ['Rejected / Cancelled', $rejectedCancelledCount, 'text-slate-600'],
                ['Net Earnings', '₹'.number_format((float) ($balance['total_net_earned'] ?? 0), 0), 'text-[#0A2540]'],
            ] as [$label, $val, $color])
                <div class="rounded-[16px] bg-white border border-slate-200 p-4 shadow-xs">
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">{{ $label }}</p>
                    <p class="mt-1.5 text-xl sm:text-2xl font-extrabold {{ $color }}">{{ $val }}</p>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Earnings Summary + Recent Reviews + Notifications --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0A2540]">Payout &amp; Balance</h2>
                <a href="{{ route('partner.earnings') }}" class="text-xs font-bold text-[#FF6B00] hover:underline">Details</a>
            </div>
            <div class="space-y-2 text-xs">
                <div class="flex justify-between"><span class="text-slate-500">Available for Payout</span><span class="font-bold text-[#0A2540]">&#8377;{{ number_format((float) ($balance['available_balance'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Pending / Requested Payout</span><span class="font-bold text-amber-700">&#8377;{{ number_format((float) ($balance['pending_payouts'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Total Paid Out</span><span class="font-bold text-emerald-700">&#8377;{{ number_format((float) ($balance['total_paid_out'] ?? 0), 2) }}</span></div>
            </div>
        </div>

        <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0A2540]">Recent Reviews</h2>
                <a href="{{ route('partner.reviews') }}" class="text-xs font-bold text-[#FF6B00] hover:underline">View All</a>
            </div>
            @forelse ($recentReviews as $review)
                <div class="border-b border-slate-100 last:border-b-0 pb-2.5 last:pb-0 text-xs space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-[#0A2540]">{{ $review->customer?->name ?? 'Customer' }}</span>
                        <span class="font-bold text-[#FF6B00]">{{ $review->rating }}/5</span>
                    </div>
                    <p class="text-slate-600 line-clamp-2">{{ $review->comment }}</p>
                </div>
            @empty
                <p class="text-xs text-slate-500">No approved customer reviews yet.</p>
            @endforelse
        </div>

        <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Notifications</h2>
            @forelse ($notifications as $note)
                <div class="border-b border-slate-100 last:border-b-0 pb-2 last:pb-0 text-xs">
                    <p class="font-semibold text-[#0A2540]">{{ $note->data['title'] ?? 'Update' }}</p>
                    <p class="text-slate-500">{{ $note->data['message'] ?? '' }}</p>
                </div>
            @empty
                <p class="text-xs text-slate-500">No recent notifications.</p>
            @endforelse
        </div>
    </div>
</div>
