let cashfreeSdkPromise = null;

function ensureCashfreeSdkLoaded() {
    if (typeof window === 'undefined') {
        return Promise.reject(new Error('Cashfree Checkout requires a browser environment.'));
    }
    if (typeof window.Cashfree === 'function') {
        return Promise.resolve(window.Cashfree);
    }
    if (cashfreeSdkPromise) {
        return cashfreeSdkPromise;
    }

    cashfreeSdkPromise = new Promise((resolve, reject) => {
        const existing = document.querySelector('script[src*="sdk.cashfree.com/js/v3/cashfree.js"]');
        const deadline = Date.now() + 10000;

        const pollReady = () => {
            if (typeof window.Cashfree === 'function') {
                resolve(window.Cashfree);
                return;
            }
            if (Date.now() > deadline) {
                cashfreeSdkPromise = null;
                reject(new Error('Cashfree Checkout SDK timed out while loading. Please check your internet connection and retry.'));
                return;
            }
            setTimeout(pollReady, 120);
        };

        if (existing) {
            existing.addEventListener('load', pollReady, { once: true });
            existing.addEventListener('error', () => {
                cashfreeSdkPromise = null;
                reject(new Error('Failed to download Cashfree Checkout SDK. Please check network/firewall rules.'));
            }, { once: true });
            pollReady();
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://sdk.cashfree.com/js/v3/cashfree.js';
        script.async = true;
        script.onload = pollReady;
        script.onerror = () => {
            cashfreeSdkPromise = null;
            reject(new Error('Failed to load Cashfree Checkout SDK. Please check your internet connection.'));
        };
        document.head.appendChild(script);
    });

    return cashfreeSdkPromise;
}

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

    try {
        const CashfreeFactory = await ensureCashfreeSdkLoaded();
        const cashfree = CashfreeFactory({
            mode: environment === 'production' ? 'production' : 'sandbox',
        });

        const res = await cashfree.checkout({
            paymentSessionId,
            redirectTarget,
        });
        return res || {};
    } catch (err) {
        return {
            error: {
                message: err?.message || 'Unable to open Cashfree online payment popup. Please retry or use Cash on Delivery.',
            },
        };
    }
}
