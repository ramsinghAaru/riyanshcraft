export async function launchCashfreeCheckout({
    paymentSessionId,
    environment = 'sandbox',
    mode,
    redirectTarget = '_modal',
}) {
    if (mode === 'test_keys_unset' || !paymentSessionId) {
        return {
            error: {
                message: 'Online payment gateway is currently unavailable on this environment. Please choose Cash on Delivery or contact support.',
            },
        };
    }

    if (typeof window === 'undefined' || typeof window.Cashfree !== 'function') {
        return {
            error: {
                message: 'Unable to load Cashfree Checkout SDK. Please refresh the page or check your internet connection.',
            },
        };
    }

    const cashfree = window.Cashfree({
        mode: environment === 'production' ? 'production' : 'sandbox',
    });

    return cashfree.checkout({
        paymentSessionId,
        redirectTarget,
    });
}
