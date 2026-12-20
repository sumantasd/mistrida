<div class="space-y-6">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Historical Payouts (Legacy)</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Customer payments are collected directly by you via Cash/UPI. Platform commission is settled via your Partner Wallet.</p>
        </div>
        <a href="{{ route('partner.wallet') }}" class="self-start sm:self-auto rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2 text-xs font-extrabold text-white transition">
            Go to Wallet &amp; Recharge
        </a>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="rounded-2xl bg-[#F5F8FC] border border-slate-200/80 p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Direct Collection Model</h2>
            <p class="text-xs text-slate-600 leading-relaxed">
                Payout requests are disabled for direct Cash/UPI customer collections because you collect 100% of the service amount directly from the customer.
            </p>
            <p class="text-xs text-slate-600 leading-relaxed">
                Platform commission is automatically deducted from your prepaid Partner Wallet upon booking completion.
            </p>
            <div class="pt-2 flex flex-wrap gap-2">
                <a href="{{ route('partner.wallet') }}" class="rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-3.5 py-2 text-xs font-bold text-white transition">
                    Open Wallet Dashboard
                </a>
                <a href="{{ route('partner.earnings') }}" class="rounded-xl border border-slate-200 bg-white hover:border-[#FF6B00] px-3.5 py-2 text-xs font-bold text-[#0A2540] transition">
                    View Earnings &amp; Commission
                </a>
            </div>
        </div>

        {{-- Payout History (Desktop Table + Mobile Cards) --}}
        <div class="lg:col-span-2 space-y-3">
            <div class="hidden md:block rounded-2xl bg-white border border-slate-200/80 overflow-hidden shadow-xs">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F5F8FC] text-slate-500 uppercase border-b border-slate-200 text-[11px] font-extrabold">
                        <tr>
                            <th class="px-4 py-3">Reference</th>
                            <th class="px-4 py-3">Method &amp; Account</th>
                            <th class="px-4 py-3">Amount</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Settlement / Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($payouts as $payout)
                            <tr>
                                <td class="px-4 py-3.5 font-mono font-extrabold text-[#0A2540]">
                                    {{ $payout->payout_number ?? '#'.$payout->id }}
                                    <div class="text-[11px] font-sans font-normal text-slate-400">{{ $payout->created_at?->format('d M Y') }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-[#0A2540]">{{ strtoupper(str_replace('_', ' ', (string) $payout->payout_method)) }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono">{{ $payout->payout_account_masked }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $payout->amount, 2) }}</td>
                                <td class="px-4 py-3.5">
                                    <span class="rounded-full bg-[#F5F8FC] border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-[#0A2540]">
                                        {{ ucfirst((string) ($payout->status?->value ?? $payout->status)) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-slate-500">
                                    {{ $payout->manual_reference ?: ($payout->rejection_reason ?: '—') }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No payout requests yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="md:hidden space-y-3">
                @forelse ($payouts as $payout)
                    <article class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="font-mono text-xs font-extrabold text-[#FF6B00]">{{ $payout->payout_number ?? '#'.$payout->id }}</span>
                                <p class="text-sm font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $payout->amount, 2) }}</p>
                                <p class="text-[11px] text-slate-500 font-mono">{{ strtoupper(str_replace('_', ' ', (string) $payout->payout_method)) }} &bull; {{ $payout->payout_account_masked }}</p>
                            </div>
                            <span class="rounded-full bg-[#F5F8FC] border border-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-[#0A2540]">
                                {{ ucfirst((string) ($payout->status?->value ?? $payout->status)) }}
                            </span>
                        </div>
                        @if ($payout->manual_reference || $payout->rejection_reason)
                            <p class="text-xs text-slate-600 bg-[#F5F8FC] rounded-xl px-3 py-2">
                                {{ $payout->manual_reference ? 'Ref: '.$payout->manual_reference : 'Reason: '.$payout->rejection_reason }}
                            </p>
                        @endif
                    </article>
                @empty
                    <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-xs text-slate-500">
                        No payout requests yet.
                    </div>
                @endforelse
            </div>

            <div>{{ $payouts->links() }}</div>
        </div>
    </div>
</div>
