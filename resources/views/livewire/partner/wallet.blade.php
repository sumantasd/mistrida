<div class="space-y-6">
    {{-- Header --}}
    <x-partner.page-header title="Partner Wallet & Commission" subtitle="Prepaid platform commission wallet, outstanding settlement, and verified recharge history.">
        <x-slot:actions>
            @if ($activeGatewayLabel)
                <span class="rounded-xl bg-[#F4F7FA] border border-slate-200 px-3.5 py-2 text-xs font-bold text-[#0C2942]">
                    Active Gateway: <span class="text-[#F47716]">{{ $activeGatewayLabel }}</span>
                </span>
            @endif
        </x-slot:actions>
    </x-partner.page-header>

    @if ((float) $account->outstanding_balance > 0)
        <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs sm:text-sm text-rose-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="font-extrabold">Outstanding Commission: &#8377;{{ number_format((float) $account->outstanding_balance, 2) }}</p>
                <p class="mt-0.5 text-rose-800">New booking assignments and acceptance are paused until your outstanding commission is cleared. Recharging your wallet settles outstanding commission first.</p>
            </div>
        </div>
    @endif

    <x-partner.flash-banner :flash-message="$flashMessage" :error-message="$errorMessage" />

    {{-- Wallet KPIs --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
        <x-partner.stat-card label="Available Wallet" :value="'₹'.number_format((float) $account->balance, 2)" :accent="true" class="col-span-2 md:col-span-1" icon-path="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
        <x-partner.stat-card label="Outstanding Commission" :value="'₹'.number_format((float) $account->outstanding_balance, 2)" :value-class="(float) $account->outstanding_balance > 0 ? 'text-[#DC3545]' : 'text-[#079669]'" />
        <x-partner.stat-card label="Total Recharged" :value="'₹'.number_format((float) $totalRecharged, 2)" value-class="text-[#0C2942]" />
        <x-partner.stat-card label="Commission Generated" :value="'₹'.number_format($totalCommissionGenerated, 2)" value-class="text-[#0C2942]" />
        <x-partner.stat-card label="Wallet Deducted" :value="'₹'.number_format($totalCommissionDeducted, 2)" value-class="text-[#0C2942]" />
        <x-partner.stat-card label="Outstanding Paid" :value="'₹'.number_format($totalOutstandingPaid, 2)" value-class="text-[#079669]" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Recharge Form --}}
        <form wire:submit="initiateRecharge" class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Recharge Wallet</h2>
            <p class="text-xs text-slate-500">Select a quick amount or enter a custom amount (&#8377;100 &ndash; &#8377;50,000).</p>

            <div class="grid grid-cols-4 gap-2">
                @foreach ([500, 1000, 2000, 5000] as $preset)
                    <button type="button"
                            wire:click="setQuickAmount({{ $preset }})"
                            class="rounded-xl border py-2 text-xs font-extrabold transition cursor-pointer {{ (string) $rechargeAmount === (string) $preset ? 'bg-[#FFF1E6] border-[#FF6B00] text-[#FF6B00]' : 'bg-[#F5F8FC] border-slate-200 text-[#0A2540]' }}">
                        &#8377;{{ number_format($preset) }}
                    </button>
                @endforeach
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Custom Amount (INR)</label>
                <input type="number" step="0.01" min="100" max="50000" wire:model="rechargeAmount"
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-bold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                @error('rechargeAmount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="initiateRecharge"
                    class="w-full rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-50 px-5 py-3 text-xs sm:text-sm font-extrabold text-white shadow-xs transition cursor-pointer">
                <span wire:loading.remove wire:target="initiateRecharge">Proceed to Recharge</span>
                <span wire:loading wire:target="initiateRecharge">Creating Gateway Order...</span>
            </button>

            @if ($checkoutPayload && ($checkoutPayload['provider'] ?? null) === 'razorpay')
                <div class="rounded-xl bg-[#F5F8FC] border border-slate-200 p-3 text-xs space-y-2">
                    <p class="font-bold text-[#0A2540]">Razorpay Checkout Ready</p>
                    <p class="text-[11px] text-slate-600">Order <span class="font-mono font-bold">{{ $checkoutPayload['order_id'] ?? '' }}</span></p>
                    <button type="button"
                            onclick="window.openMistriDaRazorpay && window.openMistriDaRazorpay({
                                recharge_id: {{ (int) ($activeRechargeId ?? 0) }},
                                key: @js($checkoutPayload['key_id'] ?? ''),
                                amount: {{ (int) ($checkoutPayload['amount_paise'] ?? 0) }},
                                currency: @js($checkoutPayload['currency'] ?? 'INR'),
                                name: 'Mistri Da',
                                description: @js('Partner Wallet Recharge #'.($activeRechargeId ?? '')),
                                order_id: @js($checkoutPayload['order_id'] ?? ''),
                                theme: { color: '#FF6B00' }
                            })"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-[#0A2540] hover:bg-[#173B5A] px-3.5 py-2 text-xs font-bold text-white cursor-pointer transition">
                        Open Razorpay Checkout &nearr;
                    </button>
                </div>
            @elseif ($checkoutPayload && ! empty($checkoutPayload['checkout_url']))
                <div class="rounded-xl bg-[#F5F8FC] border border-slate-200 p-3 text-xs space-y-2">
                    <p class="font-bold text-[#0A2540]">Gateway Checkout Ready</p>
                    <a href="{{ $checkoutPayload['checkout_url'] }}" target="_blank" rel="noopener noreferrer"
                       class="inline-block rounded-lg bg-[#0A2540] px-3.5 py-2 text-xs font-bold text-white">
                        Open Payment Page &nearr;
                    </a>
                </div>
            @endif
        </form>

        {{-- Recent Recharges --}}
        <div class="lg:col-span-2 rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Recent Recharge Requests</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F5F8FC] text-slate-500 uppercase text-[11px] font-extrabold border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2.5">Recharge #</th>
                            <th class="px-3 py-2.5">Amount</th>
                            <th class="px-3 py-2.5">Gateway / Order</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($recentRecharges as $rch)
                            <tr>
                                <td class="px-3 py-2.5 font-mono font-bold text-[#0A2540]">#{{ $rch->id }}</td>
                                <td class="px-3 py-2.5 font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $rch->amount, 2) }}</td>
                                <td class="px-3 py-2.5 text-slate-600">
                                    <span class="uppercase font-semibold">{{ $rch->gateway ?? 'N/A' }}</span>
                                    @if ($rch->gateway_order_id)
                                        <span class="block text-[11px] font-mono text-slate-400">{{ $rch->gateway_order_id }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5">
                                    @php
                                        $rchStatusLabel = match ($rch->status) {
                                            'paid' => 'SUCCESS',
                                            'pending' => 'PENDING',
                                            default => strtoupper((string) $rch->status),
                                        };
                                    @endphp
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase {{ $rch->status === 'paid' ? 'bg-emerald-50 text-emerald-700' : ($rch->status === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700') }}">
                                        {{ $rchStatusLabel }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    @if ($rch->status === 'pending' && $rch->payment)
                                        <button type="button" wire:click="syncRechargeStatus({{ $rch->id }})" class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-[#0A2540] hover:border-[#FF6B00] cursor-pointer">
                                            Verify Status
                                        </button>
                                    @elseif ($rch->verified_at)
                                        <span class="text-[11px] text-slate-400">{{ $rch->verified_at->format('d M, h:i A') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-6 text-center text-slate-500">No wallet recharges yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Transaction Ledger --}}
    <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Wallet Transaction Ledger</h2>
            <div class="flex flex-wrap gap-1.5">
                @foreach ([
                    'all' => 'All',
                    'recharge' => 'Wallet Recharge',
                    'commission' => 'Commission Deduction',
                    'settlement' => 'Outstanding Settlement',
                    'adjustment' => 'Admin Adjustment',
                ] as $fKey => $fLabel)
                    <button type="button" wire:click="$set('txFilter', '{{ $fKey }}')"
                            class="rounded-xl px-3 py-1.5 text-xs font-bold cursor-pointer {{ $txFilter === $fKey ? 'bg-[#0A2540] text-white' : 'bg-[#F5F8FC] text-[#0A2540]' }}">
                        {{ $fLabel }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-[#F5F8FC] text-slate-500 uppercase text-[11px] font-extrabold border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Tx ID &amp; Date</th>
                        <th class="px-3 py-2.5">Type</th>
                        <th class="px-3 py-2.5">Direction</th>
                        <th class="px-3 py-2.5">Amount</th>
                        <th class="px-3 py-2.5">Balance After</th>
                        <th class="px-3 py-2.5">Description</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $tx)
                        <tr>
                            <td class="px-3 py-2.5">
                                <span class="font-mono font-bold text-[#0A2540]">#{{ $tx->id }}</span>
                                <span class="block text-[11px] text-slate-400">{{ $tx->created_at?->format('d M Y, h:i A') }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-semibold text-[#0A2540]">{{ ucfirst(str_replace('_', ' ', $tx->transaction_type)) }}</td>
                            <td class="px-3 py-2.5">
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ $tx->direction === 'credit' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                    {{ $tx->direction }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $tx->amount, 2) }}</td>
                            <td class="px-3 py-2.5 font-semibold text-slate-600">&#8377;{{ number_format((float) $tx->balance_after, 2) }}</td>
                            <td class="px-3 py-2.5 text-slate-600">{{ $tx->description }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-8 text-center text-slate-500">No wallet transactions recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $transactions->links() }}</div>
    </div>

    <script src="https://checkout.razorpay.com/v1/checkout.js" async></script>
</div>

@script
<script>
    const loadRazorpaySdk = () => {
        if (typeof window.Razorpay !== 'undefined') {
            return Promise.resolve();
        }
        return new Promise((resolve, reject) => {
            const existing = document.querySelector('script[src="https://checkout.razorpay.com/v1/checkout.js"]');
            if (existing) {
                existing.addEventListener('load', () => resolve(), { once: true });
                existing.addEventListener('error', () => reject(new Error('Failed to load Razorpay Checkout SDK.')), { once: true });
                return;
            }
            const script = document.createElement('script');
            script.src = 'https://checkout.razorpay.com/v1/checkout.js';
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('Failed to load Razorpay Checkout SDK.'));
            document.head.appendChild(script);
        });
    };

    let isRazorpayOpen = false;

    window.openMistriDaRazorpay = async (payload) => {
        if (!payload || !payload.key || !payload.order_id || isRazorpayOpen) {
            return;
        }
        isRazorpayOpen = true;
        try {
            await loadRazorpaySdk();
        } catch (err) {
            isRazorpayOpen = false;
            $wire.markRazorpayFailed(payload.recharge_id, err?.message || 'Unable to load Razorpay Checkout.');
            return;
        }

        let completedOrFailed = false;
        const options = {
            key: payload.key,
            amount: payload.amount,
            currency: payload.currency || 'INR',
            name: payload.name || 'Mistri Da',
            description: payload.description || 'Partner Wallet Recharge',
            order_id: payload.order_id,
            prefill: payload.prefill || {},
            theme: payload.theme || { color: '#FF6B00' },
            handler: (response) => {
                completedOrFailed = true;
                isRazorpayOpen = false;
                $wire.verifyRazorpayCallback(payload.recharge_id, {
                    razorpay_payment_id: response.razorpay_payment_id || '',
                    razorpay_order_id: response.razorpay_order_id || '',
                    razorpay_signature: response.razorpay_signature || '',
                });
            },
            modal: {
                ondismiss: () => {
                    isRazorpayOpen = false;
                    if (!completedOrFailed) {
                        $wire.handleRazorpayDismissed(payload.recharge_id);
                    }
                },
            },
        };

        const rzp = new window.Razorpay(options);
        rzp.on('payment.failed', (resp) => {
            completedOrFailed = true;
            isRazorpayOpen = false;
            const reason = resp?.error?.description || resp?.error?.reason || 'Payment failed';
            $wire.markRazorpayFailed(payload.recharge_id, reason);
        });
        rzp.open();
    };

    $wire.on('open-razorpay-checkout', (event) => {
        const payload = event?.payload ?? event?.[0]?.payload ?? event;
        window.openMistriDaRazorpay(payload);
    });
</script>
@endscript
