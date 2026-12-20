<script src="https://checkout.razorpay.com/v1/checkout.js" async></script>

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

    const loadCashfreeSdk = () => {
        if (typeof window.Cashfree !== 'undefined') {
            return Promise.resolve();
        }
        return new Promise((resolve, reject) => {
            const existing = document.querySelector('script[src="https://sdk.cashfree.com/js/v3/cashfree.js"]');
            if (existing) {
                existing.addEventListener('load', () => resolve(), { once: true });
                existing.addEventListener('error', () => reject(new Error('Failed to load Cashfree Checkout SDK.')), { once: true });
                return;
            }
            const script = document.createElement('script');
            script.src = 'https://sdk.cashfree.com/js/v3/cashfree.js';
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('Failed to load Cashfree Checkout SDK.'));
            document.head.appendChild(script);
        });
    };

    let isSubscriptionCheckoutOpen = false;

    window.openMistriDaSubscriptionRazorpay = async (payload) => {
        if (!payload || !payload.key || !payload.order_id || isSubscriptionCheckoutOpen) {
            return;
        }
        isSubscriptionCheckoutOpen = true;
        try {
            await loadRazorpaySdk();
        } catch (err) {
            isSubscriptionCheckoutOpen = false;
            $wire.markCheckoutFailed(payload.subscription_id, err?.message || 'Unable to load Razorpay Checkout.');
            return;
        }

        const options = {
            key: payload.key,
            amount: payload.amount,
            currency: payload.currency || 'INR',
            name: payload.name || 'Mistri Da',
            description: payload.description || 'Membership Plan',
            order_id: payload.order_id,
            prefill: payload.prefill || {},
            theme: payload.theme || { color: '#FF6B00' },
            modal: {
                ondismiss: () => {
                    isSubscriptionCheckoutOpen = false;
                    $wire.handleCheckoutDismissed(payload.subscription_id);
                },
            },
            handler: (response) => {
                isSubscriptionCheckoutOpen = false;
                $wire.verifyRazorpayCallback(payload.subscription_id, {
                    razorpay_order_id: response.razorpay_order_id,
                    razorpay_payment_id: response.razorpay_payment_id,
                    razorpay_signature: response.razorpay_signature,
                });
            },
        };

        try {
            const rzp = new window.Razorpay(options);
            rzp.on('payment.failed', (resp) => {
                isSubscriptionCheckoutOpen = false;
                const msg = resp?.error?.description || resp?.error?.reason || 'Payment failed in Razorpay Checkout.';
                $wire.markCheckoutFailed(payload.subscription_id, msg);
            });
            rzp.open();
        } catch (err) {
            isSubscriptionCheckoutOpen = false;
            $wire.markCheckoutFailed(payload.subscription_id, err?.message || 'Failed to open Razorpay Checkout.');
        }
    };

    window.openMistriDaSubscriptionCashfree = async (payload) => {
        if (!payload || !payload.payment_session_id || isSubscriptionCheckoutOpen) {
            return;
        }
        isSubscriptionCheckoutOpen = true;
        try {
            await loadCashfreeSdk();
            const mode = payload.environment === 'production' ? 'production' : 'sandbox';
            const cashfree = window.Cashfree({ mode });
            await cashfree.checkout({
                paymentSessionId: payload.payment_session_id,
                redirectTarget: '_self',
            });
        } catch (err) {
            isSubscriptionCheckoutOpen = false;
            $wire.markCheckoutFailed(payload.subscription_id, err?.message || 'Failed to open Cashfree Checkout.');
        }
    };

    $wire.on('open-razorpay-checkout', (event) => {
        const payload = event?.payload || (Array.isArray(event) ? event[0]?.payload : null);
        window.openMistriDaSubscriptionRazorpay(payload);
    });

    $wire.on('open-cashfree-checkout', (event) => {
        const payload = event?.payload || (Array.isArray(event) ? event[0]?.payload : null);
        window.openMistriDaSubscriptionCashfree(payload);
    });
</script>
@endscript
