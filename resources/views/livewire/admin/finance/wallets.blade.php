<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs sm:text-sm font-semibold text-rose-800">{{ $errorMessage }}</div>
    @endif

    {{-- Admin Finance Wallet KPIs --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3.5">
        <div class="rounded-xl bg-[#092D55] text-white p-4">
            <p class="text-[11px] uppercase tracking-wider text-white/75 font-semibold">Total Wallet Balance</p>
            <p class="mt-1 text-xl font-extrabold text-[#FF7900]">&#8377;{{ number_format($totalWalletBalance, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Total Outstanding</p>
            <p class="mt-1 text-xl font-extrabold text-rose-700">&#8377;{{ number_format($totalOutstanding, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Commission Generated / Collected</p>
            <p class="mt-1 text-base font-extrabold text-[#092D55]">&#8377;{{ number_format($totalCommissionGenerated, 2) }} / &#8377;{{ number_format($totalCommissionCollected, 2) }}</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Recharges (Paid / Pending / Failed)</p>
            <p class="mt-1 text-base font-extrabold text-[#092D55]">&#8377;{{ number_format($rechargeStats['total_amount'], 2) }} <span class="text-xs font-semibold text-slate-500">({{ $rechargeStats['paid_count'] }}/{{ $rechargeStats['pending_count'] }}/{{ $rechargeStats['failed_count'] }})</span></p>
        </div>
    </div>

    {{-- Tabs & Search --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach (['wallets' => 'Partner Wallets', 'recharges' => 'Recharges', 'missing_rules' => 'Missing Rule Settlements', 'legacy_reconciliation' => 'Legacy Commission Review'] as $tKey => $tLabel)
                <button type="button" wire:click="setTab('{{ $tKey }}')"
                        class="rounded-xl px-4 py-2 text-xs font-bold cursor-pointer {{ $tab === $tKey ? 'bg-[#092D55] text-white' : 'bg-white border border-slate-200 text-[#092D55]' }}">
                    {{ $tLabel }}
                </button>
            @endforeach
        </div>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search partner name, phone, ID..."
               class="w-full sm:w-64 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs">
    </div>

    {{-- Inspected Partner Drawer / Panel --}}
    @if ($inspectedPartner)
        <div class="rounded-2xl bg-white border-2 border-[#092D55]/20 p-5 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-base font-extrabold text-[#092D55]">{{ $inspectedPartner->partner?->name }} ({{ $inspectedPartner->partner?->phone }})</h3>
                    <p class="text-xs text-slate-500">
                        Wallet: <strong>&#8377;{{ $inspectedPartner->balance }}</strong> &bull;
                        Outstanding: <strong class="{{ (float) $inspectedPartner->outstanding_balance > 0 ? 'text-rose-700' : 'text-emerald-700' }}">&#8377;{{ $inspectedPartner->outstanding_balance }}</strong>
                        @if ((float) $inspectedPartner->outstanding_balance > 0)
                            <span class="ml-2 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Blocked from new bookings</span>
                        @endif
                    </p>
                </div>
                <button type="button" wire:click="closePartner" class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-bold text-slate-600 cursor-pointer">Close</button>
            </div>

            @can('payments.manage')
                <form wire:submit="submitAdjustment" class="rounded-xl bg-[#F8FAFC] border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Adjustment Type</label>
                        <select wire:model="adjustType" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                            <option value="admin_credit">Admin Credit (+)</option>
                            <option value="admin_debit">Admin Debit (-)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Amount (INR)</label>
                        <input type="number" step="0.01" min="1" wire:model="adjustAmount" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Mandatory Reason</label>
                        <input type="text" wire:model="adjustReason" placeholder="Audit reason (min 5 chars)" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                    </div>
                    <button type="submit" wire:confirm="Confirm immutable wallet balance adjustment?" class="rounded-lg bg-[#FF7900] px-4 py-2 text-xs font-extrabold text-white cursor-pointer">
                        Apply Adjustment
                    </button>
                </form>
            @endcan

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                <div class="space-y-2">
                    <h4 class="font-extrabold uppercase tracking-wider text-slate-500 text-[11px]">Recent Transactions</h4>
                    <div class="rounded-xl border border-slate-200 divide-y divide-slate-100 max-h-60 overflow-y-auto">
                        @forelse ($inspectedTransactions as $itx)
                            <div class="px-3 py-2 flex items-center justify-between gap-2">
                                <div>
                                    <p class="font-bold text-[#092D55]">{{ $itx->transaction_type }} ({{ $itx->direction }})</p>
                                    <p class="text-[11px] text-slate-500">{{ $itx->description }}</p>
                                </div>
                                <span class="font-extrabold">&#8377;{{ $itx->amount }}</span>
                            </div>
                        @empty
                            <p class="p-3 text-slate-500">No transactions.</p>
                        @endforelse
                    </div>
                </div>
                <div class="space-y-2">
                    <h4 class="font-extrabold uppercase tracking-wider text-slate-500 text-[11px]">Booking Commission Ledgers</h4>
                    <div class="rounded-xl border border-slate-200 divide-y divide-slate-100 max-h-60 overflow-y-auto">
                        @forelse ($inspectedLedgers as $il)
                            <div class="px-3 py-2 flex items-center justify-between gap-2">
                                <div>
                                    <p class="font-bold text-[#092D55]">{{ $il->booking?->booking_number }}</p>
                                    <p class="text-[11px] text-slate-500">Status: {{ $il->status }} &bull; Outstanding: &#8377;{{ $il->outstanding_amount }}</p>
                                </div>
                                <span class="font-extrabold">&#8377;{{ $il->commission_amount ?? 'N/A' }}</span>
                            </div>
                        @empty
                            <p class="p-3 text-slate-500">No commission ledgers.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($tab === 'wallets')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Partner</th>
                        <th class="px-4 py-3">Wallet Balance</th>
                        <th class="px-4 py-3">Outstanding</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($wallets as $wa)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-bold text-[#092D55]">{{ $wa->partner?->name }}</p>
                                <p class="text-[11px] text-slate-500">{{ $wa->partner?->phone }} &bull; {{ $wa->partner?->mistriProfile?->provider_code }}</p>
                            </td>
                            <td class="px-4 py-3 font-extrabold text-[#092D55]">&#8377;{{ $wa->balance }}</td>
                            <td class="px-4 py-3 font-extrabold {{ (float) $wa->outstanding_balance > 0 ? 'text-rose-700' : 'text-emerald-700' }}">&#8377;{{ $wa->outstanding_balance }}</td>
                            <td class="px-4 py-3">
                                @if ((float) $wa->outstanding_balance > 0)
                                    <span class="rounded-full bg-rose-50 px-2.5 py-0.5 text-[10px] font-bold text-rose-700">Blocked (Outstanding)</span>
                                @else
                                    <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">Eligible</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" wire:click="inspectPartner({{ $wa->partner_id }})" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-[#092D55] hover:border-[#FF7900] cursor-pointer">
                                    Inspect / Adjust
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No partner wallet accounts found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $wallets->links() }}</div>
    @elseif ($tab === 'recharges')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Recharge</th>
                        <th class="px-4 py-3">Partner</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Gateway / Ref</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Reconcile</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($recharges as $rch)
                        <tr>
                            <td class="px-4 py-3 font-mono font-bold">#{{ $rch->id }}</td>
                            <td class="px-4 py-3">{{ $rch->partner?->name }}</td>
                            <td class="px-4 py-3 font-extrabold">&#8377;{{ $rch->amount }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $rch->gateway }} &bull; {{ $rch->gateway_order_id }}</td>
                            <td class="px-4 py-3 font-bold uppercase">{{ $rch->status }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($rch->status === 'pending' && $rch->payment)
                                    <button type="button" wire:click="reconcileRecharge({{ $rch->id }})" class="rounded-lg bg-[#092D55] px-3 py-1 text-xs font-bold text-white cursor-pointer">Sync Gateway</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No recharges found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $recharges->links() }}</div>
    @elseif ($tab === 'missing_rules')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Booking</th>
                        <th class="px-4 py-3">Partner</th>
                        <th class="px-4 py-3">Booking Amount</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($missingRuleLedgers as $ml)
                        <tr>
                            <td class="px-4 py-3 font-bold">{{ $ml->booking?->booking_number }} ({{ $ml->booking?->service_name_snapshot }})</td>
                            <td class="px-4 py-3">{{ $ml->partner?->name }}</td>
                            <td class="px-4 py-3 font-extrabold">&#8377;{{ $ml->booking_amount }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" wire:click="retryMissingRuleSettlement({{ $ml->booking_id }})" class="rounded-lg bg-[#FF7900] px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                                    Retry Settlement
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No bookings pending missing commission rule settlement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $missingRuleLedgers->links() }}</div>
    @else
        <div class="flex flex-wrap items-center gap-3 mb-3">
            <label class="text-xs font-bold text-slate-600">Completion Date:</label>
            <input type="date" wire:model.live="legacyDateFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs" />
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Booking &amp; Partner</th>
                        <th class="px-4 py-3">Amount &amp; Collection</th>
                        <th class="px-4 py-3">OTP &amp; Earning Record</th>
                        <th class="px-4 py-3">Historical Rule Evidence</th>
                        <th class="px-4 py-3 text-right">Reconciliation</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($legacyBookings as $lb)
                        @php
                            $ev = $legacyEvidenceMap[$lb->id] ?? ['has_verified_evidence' => false, 'summary' => 'No evidence'];
                            $legEarning = $legacyEarningsMap[$lb->id] ?? null;
                            $latestPay = $lb->payments->first();
                            $otpConsumed = $lb->otps->whereNotNull('consumed_at')->isNotEmpty();
                            $otpAny = $lb->otps->isNotEmpty();
                        @endphp
                        <tr class="align-top">
                            <td class="px-4 py-3">
                                <div class="font-mono font-extrabold text-[#092D55]">{{ $lb->booking_number }}</div>
                                <div class="font-bold text-slate-800">{{ $lb->service_name_snapshot }}</div>
                                <div class="text-[11px] text-slate-500">{{ $lb->mistri?->name }} ({{ $lb->mistri?->phone }})</div>
                                <div class="text-[11px] text-slate-400">Completed {{ $lb->completed_at?->format('d M Y, h:i A') }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-extrabold text-[#092D55]">&#8377;{{ number_format((float) $lb->estimated_total_snapshot, 2) }}</div>
                                <div class="text-[11px] text-slate-500">
                                    {{ $latestPay?->payment_method?->label() ?? 'Direct Cash/UPI' }}
                                    &bull;
                                    {{ $latestPay?->status?->label() ?? 'Pending' }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-[11px] font-bold {{ $otpConsumed ? 'text-emerald-700' : 'text-slate-600' }}">
                                    {{ $otpConsumed ? 'OTP Verified' : ($otpAny ? 'OTP Unverified' : 'Legacy Pre-OTP') }}
                                </div>
                                @if ($legEarning)
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        Earning #{{ $legEarning->id }}: {{ $legEarning->commission_rate_snapshot }}% (&#8377;{{ $legEarning->commission_amount }}) [{{ $legEarning->status }}]
                                    </div>
                                @else
                                    <div class="text-[11px] text-slate-400 mt-0.5">No MistriEarning record</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 max-w-xs">
                                @if ($ev['has_verified_evidence'])
                                    <span class="inline-block rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-bold">Verified Evidence</span>
                                    <p class="mt-1 text-[11px] text-slate-700">{{ $ev['summary'] }}</p>
                                    <p class="mt-0.5 text-xs font-extrabold text-[#092D55]">Proposed Deduction: &#8377;{{ number_format((float) $ev['commission_amount'], 2) }}</p>
                                @else
                                    <span class="inline-block rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[10px] font-bold">Requires Admin Approval</span>
                                    <p class="mt-1 text-[11px] text-slate-600">{{ $ev['summary'] }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @can('payments.manage')
                                    @if ($ev['has_verified_evidence'])
                                        <button
                                            type="button"
                                            wire:click="reconcileLegacyVerified({{ $lb->id }})"
                                            wire:confirm="Confirm deducting ₹{{ number_format((float) $ev['commission_amount'], 2) }} from partner wallet for {{ $lb->booking_number }}?"
                                            class="rounded-lg bg-[#092D55] hover:bg-[#0d3b6e] px-3 py-1.5 text-xs font-bold text-white cursor-pointer"
                                        >
                                            Reconcile &#8377;{{ number_format((float) $ev['commission_amount'], 2) }}
                                        </button>
                                    @else
                                        <div class="space-y-1.5 text-left bg-slate-50 p-2.5 rounded-lg border border-slate-200 min-w-[220px]">
                                            <div class="flex gap-1.5">
                                                <select wire:model.live="legacyApprovedTypes.{{ $lb->id }}" class="rounded border border-slate-300 px-2 py-1 text-[11px]">
                                                    <option value="percentage">%</option>
                                                    <option value="fixed">₹ Fixed</option>
                                                </select>
                                                <input type="number" step="0.01" wire:model.live="legacyApprovedRates.{{ $lb->id }}" placeholder="Rate" class="w-20 rounded border border-slate-300 px-2 py-1 text-[11px]" />
                                            </div>
                                            @php
                                                $previewRate = is_numeric($legacyApprovedRates[$lb->id] ?? null) ? (float) $legacyApprovedRates[$lb->id] : null;
                                                $previewType = $legacyApprovedTypes[$lb->id] ?? 'percentage';
                                                $previewAmt = $previewRate !== null
                                                    ? ($previewType === 'fixed' ? min((float) $lb->estimated_total_snapshot, $previewRate) : round((float) $lb->estimated_total_snapshot * ($previewRate / 100), 2))
                                                    : null;
                                            @endphp
                                            @if ($previewAmt !== null)
                                                <div class="text-[11px] font-bold text-[#092D55]">Proposed: &#8377;{{ number_format($previewAmt, 2) }}</div>
                                            @endif
                                            <input type="text" wire:model="legacyApprovalReasons.{{ $lb->id }}" placeholder="Approval reason (min 5 chars)" class="w-full rounded border border-slate-300 px-2 py-1 text-[11px]" />
                                            <button
                                                type="button"
                                                wire:click="approveLegacyCommission({{ $lb->id }})"
                                                wire:confirm="Approve and deduct legacy commission for {{ $lb->booking_number }}?"
                                                class="w-full rounded-lg bg-[#FF7900] px-2.5 py-1.5 text-[11px] font-bold text-white cursor-pointer"
                                            >
                                                Approve &amp; Deduct
                                            </button>
                                        </div>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No completed legacy bookings awaiting commission reconciliation.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $legacyBookings->links() }}</div>
    @endif
</div>
