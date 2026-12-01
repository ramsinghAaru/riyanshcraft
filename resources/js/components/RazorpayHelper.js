export function launchRazorpayCheckout({ keyId, order, prefill, description, onSuccess, onFailure }) {
    if (order?.mode === 'test_keys_unset' || !window.Razorpay || !keyId || keyId === 'rzp_test_local_key') {
        onFailure?.('Online payment gateway is currently unavailable on this environment. Please choose Cash on Delivery or contact support.');
        return;
    }

    const rzp = new window.Razorpay({
        key: keyId,
        amount: order.amount,
        currency: order.currency || 'INR',
        name: 'RIYANSH LIVING',
        description: description || 'RIYANSH TECH SOLUTIONS Checkout',
        order_id: order.id,
        prefill: prefill || {},
        theme: { color: '#2E4F3E' },
        handler: function (response) {
            onSuccess?.(response);
        },
        modal: {
            ondismiss: function () {
                onFailure?.('Payment window closed before completion.');
            },
        },
    });

    rzp.on('payment.failed', function (response) {
        onFailure?.(response.error?.description || 'Online payment failed or was cancelled.');
    });

    rzp.open();
}
