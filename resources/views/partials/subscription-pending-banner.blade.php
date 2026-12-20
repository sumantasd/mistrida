@if ($pendingPaymentId)
    <div class="rounded-2xl border border-amber-200 bg-amber-50/90 px-4 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="space-y-0.5">
            <p class="text-xs sm:text-sm font-bold text-[#0A2540]">Payment Verification Pending</p>
            <p class="text-[11px] sm:text-xs text-slate-600">
                Complete your payment in the gateway window or click Verify Payment Status to confirm with the server.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($pendingCheckout && ($pendingCheckout['provider'] ?? null) === 'razorpay' && $pendingSubscriptionId)
                <button type="button"
                    onclick="window.openMistriDaSubscriptionRazorpay({
                        key: @js($pendingCheckout['key_id'] ?? ''),
                        amount: {{ (int) ($pendingCheckout['amount_paise'] ?? 0) }},
                        currency: @js($pendingCheckout['currency'] ?? 'INR'),
                        name: @js($brandName ?? 'Mistri Da'),
                        description: 'Membership Plan',
                        order_id: @js($pendingCheckout['order_id'] ?? ''),
                        subscription_id: {{ (int) $pendingSubscriptionId }},
                        payment_id: {{ (int) $pendingPaymentId }},
                        theme: { color: '#FF6B00' }
                    })"
                    class="px-3.5 py-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-xs font-extrabold transition cursor-pointer">
                    Open Razorpay Checkout &nearr;
                </button>
            @elseif ($pendingCheckout && ($pendingCheckout['provider'] ?? null) === 'cashfree' && ! empty($pendingCheckout['payment_session_id']) && $pendingSubscriptionId)
                <button type="button"
                    onclick="window.openMistriDaSubscriptionCashfree({
                        payment_session_id: @js($pendingCheckout['payment_session_id'] ?? ''),
                        environment: @js($pendingCheckout['environment'] ?? 'sandbox'),
                        subscription_id: {{ (int) $pendingSubscriptionId }},
                        payment_id: {{ (int) $pendingPaymentId }}
                    })"
                    class="px-3.5 py-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-xs font-extrabold transition cursor-pointer">
                    Open Cashfree Checkout &nearr;
                </button>
            @elseif ($pendingCheckout && ! empty($pendingCheckout['checkout_url']))
                <a href="{{ $pendingCheckout['checkout_url'] }}"
                    class="px-3.5 py-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-xs font-extrabold transition">
                    Continue to Gateway &nearr;
                </a>
            @endif
            <button type="button" wire:click="verifyPendingPayment" wire:loading.attr="disabled" wire:target="verifyPendingPayment"
                class="px-3.5 py-2 rounded-xl bg-[#0A2540] hover:bg-[#123B63] text-white text-xs font-bold transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="verifyPendingPayment">Verify Payment Status</span>
                <span wire:loading wire:target="verifyPendingPayment">Verifying...</span>
            </button>
        </div>
    </div>
@endif
