import React, { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { AlertTriangle, ShieldCheck, Trash2 } from 'lucide-react';
import api, { formatINR } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { launchCashfreeCheckout } from '../components/CashfreeHelper';
import IndiaStateCitySelect from '../components/IndiaStateCitySelect';
import AddressLinesInput from '../components/AddressLinesInput';
import PngIcon from '../components/PngIcon';
import QuantityStepper from '../components/QuantityStepper';
import { applySeoMeta } from '../utils/seo';
import {
    buildGuestCartSummary,
    clearGuestCart,
    removeGuestCartItem,
    updateGuestCartItemQty,
} from '../utils/storefrontStorage';

function getMaxAdultDob() {
    const now = new Date();
    const d = new Date(now.getFullYear() - 18, now.getMonth(), now.getDate());
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export default function CartAndCheckoutPage() {
    const { user, platform, refreshMe, refreshCartCount, notify } = useAuth();
    const navigate = useNavigate();
    const maxAdultDob = getMaxAdultDob();

    const [cart, setCart] = useState({ items: [], subtotal: 0 });
    const [addresses, setAddresses] = useState([]);
    const [selectedAddressId, setSelectedAddressId] = useState('');
    const [newAddr, setNewAddr] = useState({
        recipient_name: '', phone: '', address_line_1: '', address_line_2: '', city: '', state: '', pincode: '', is_default: true,
    });
    const [showAddrForm, setShowAddrForm] = useState(false);

    // Quick Guest Checkout fields (used when !user)
    const [guestForm, setGuestForm] = useState({
        name: '', email: '', phone: '', dob: maxAdultDob, accepted_terms: false,
        address_line_1: '', address_line_2: '', city: '', state: '', pincode: '',
    });

    const [couponCode, setCouponCode] = useState('');
    const [couponDiscount, setCouponDiscount] = useState(0);
    const [paymentMethod, setPaymentMethod] = useState('cashfree');
    const [shippingMethod, setShippingMethod] = useState('standard');
    const [courierPartner, setCourierPartner] = useState('');
    const [manualCourierPick, setManualCourierPick] = useState(false);
    const [previewPincode, setPreviewPincode] = useState('');
    const [shippingQuote, setShippingQuote] = useState(null);
    const [quoteLoading, setQuoteLoading] = useState(false);
    const [pendingCfPayment, setPendingCfPayment] = useState(null);

    // COD Risk Guard & OTP states
    const [codRisk, setCodRisk] = useState({ cod_allowed: true, rto_count: 0, requires_otp: false, otp_threshold: 3000, reason: null });

    useEffect(() => {
        applySeoMeta({
            title: 'Shopping Bag & Express Checkout — RIYANSH LIVING',
            description: 'Review handcrafted items, check live pincode courier rates, apply wallet credits or coupons, and checkout securely.',
            keywords: 'shopping cart, checkout, pincode shipping quote, Riyansh Living',
            canonicalPath: '/cart',
            noindex: true,
        });
    }, []);
    const [codOtp, setCodOtp] = useState('');
    const [codOtpSent, setCodOtpSent] = useState(false);
    const [codOtpDevHint, setCodOtpDevHint] = useState('');
    const [codOtpBusy, setCodOtpBusy] = useState(false);
    const [useWallet, setUseWallet] = useState(false);

    const [busy, setBusy] = useState(false);

    const loadData = () => {
        if (!user) {
            setCart(buildGuestCartSummary());
            return;
        }
        api.get('/customer/cart').then(({ data }) => setCart(data));
        api.get('/customer/addresses').then(({ data }) => {
            const list = data.addresses || [];
            setAddresses(list);
            if (list.length > 0 && !selectedAddressId) {
                setSelectedAddressId(String(list[0].id));
            }
        });
    };

    useEffect(() => {
        loadData();
    }, [user]);

    const activeAddress = addresses.find((a) => String(a.id) === String(selectedAddressId));

    useEffect(() => {
        setManualCourierPick(false);
    }, [selectedAddressId, activeAddress?.pincode, previewPincode, guestForm.pincode]);

    useEffect(() => {
        if (cart.items.length === 0) {
            setShippingQuote(null);
            return;
        }

        if (!user) {
            const pin = (guestForm.pincode && guestForm.pincode.length === 6 ? guestForm.pincode : '') || (previewPincode.length === 6 ? previewPincode : '');
            setQuoteLoading(true);
            api.post('/marketplace/guest-shipping-quotes', {
                items: cart.items.map((it) => ({
                    product_id: it.product_id,
                    product_variant_id: it.product_variant_id || null,
                    quantity: it.quantity,
                })),
                pincode: pin || undefined,
                payment_method: paymentMethod,
            })
                .then(({ data }) => {
                    setShippingQuote(data);
                    const opts = data.options || [];
                    if (opts.length > 0) {
                        const stillValid = opts.some((o) => o.code === courierPartner);
                        if (!stillValid || !manualCourierPick) {
                            setCourierPartner(data.recommended_courier || opts[0].code);
                        }
                    }
                })
                .catch(() => setShippingQuote(null))
                .finally(() => setQuoteLoading(false));
            return;
        }

        const pin = activeAddress?.pincode || (previewPincode.length === 6 ? previewPincode : '') || newAddr.pincode || '';
        setQuoteLoading(true);
        api.post('/customer/shipping-quotes', {
            pincode: pin || undefined,
            address_id: selectedAddressId ? Number(selectedAddressId) : undefined,
            payment_method: paymentMethod,
        })
            .then(({ data }) => {
                setShippingQuote(data);
                const opts = data.options || [];
                if (opts.length > 0) {
                    const stillValid = opts.some((o) => o.code === courierPartner);
                    if (!stillValid || !manualCourierPick) {
                        setCourierPartner(data.recommended_courier || opts[0].code);
                    }
                }
            })
            .catch(() => setShippingQuote(null))
            .finally(() => setQuoteLoading(false));
    }, [user?.id, cart.items.length, cart.subtotal, selectedAddressId, activeAddress?.pincode, guestForm.pincode, previewPincode, paymentMethod]);

    const includeShippingInPrice = platform?.include_shipping_in_website_price !== false;
    const stdFee = Number(platform?.standard_shipping_fee ?? 70);
    const expFee = Number(platform?.express_shipping_fee ?? 120);
    const vendorCount = Math.max(1, new Set(cart.items.map((i) => i.vendor_profile_id)).size);
    const quoteOptions = shippingQuote?.options || [];
    const selectedCourierOption = quoteOptions.find((o) => o.code === courierPartner) || quoteOptions[0];
    const shipping = cart.items.length === 0 || includeShippingInPrice
        ? 0
        : selectedCourierOption
            ? Number(selectedCourierOption.shipping_cost > 0 ? selectedCourierOption.shipping_cost : vendorCount * stdFee)
            : (shippingMethod === 'express' ? vendorCount * expFee : vendorCount * stdFee);

    const onlineDiscountMax = Math.max(0, Number(platform?.online_payment_discount_max ?? 500));
    const cartSubtotal = Number(cart.subtotal || 0);
    const eligibleProductTotal = Math.max(0, cartSubtotal - couponDiscount);
    const couponFactor = cartSubtotal > 0 ? Math.max(0, eligibleProductTotal / cartSubtotal) : 1;
    const rawOnlineDiscount = Math.round(
        cart.items.reduce((sum, item) => {
            const fixedAmt = Math.max(
                0,
                Number(
                    item.product?.effective_prepaid_discount_amount ??
                        item.product?.prepaid_discount_amount ??
                        0
                )
            );
            if (fixedAmt <= 0) return sum;
            const qty = Math.max(1, Number(item.quantity || 1));
            const itemEligible = Number(item.line_total || 0) * couponFactor;
            const maxItemDiscount = Math.max(0, Math.round((itemEligible - qty) * 100) / 100);
            return sum + Math.min(Math.round(fixedAmt * qty * 100) / 100, maxItemDiscount);
        }, 0) * 100
    ) / 100;
    const potentialOnlineDiscount = cart.items.length > 0 && rawOnlineDiscount > 0
        ? Math.min(eligibleProductTotal, onlineDiscountMax > 0 ? Math.min(rawOnlineDiscount, onlineDiscountMax) : rawOnlineDiscount)
        : 0;
    const onlineDiscount = paymentMethod === 'cashfree' ? potentialOnlineDiscount : 0;

    const grandTotal = cart.items.length === 0
        ? 0
        : Math.max(1, Math.round((eligibleProductTotal - onlineDiscount + shipping) * 100) / 100);
    const walletBalance = user ? Math.max(0, Number(user.wallet_balance || 0)) : 0;
    const walletApplied = (useWallet && walletBalance > 0) ? Math.min(walletBalance, grandTotal) : 0;
    const payableAmount = Math.max(0, Math.round((grandTotal - walletApplied) * 100) / 100);

    // Real-time COD Risk evaluation
    useEffect(() => {
        if (cart.items.length === 0) return;
        const pin = user ? (activeAddress?.pincode || previewPincode) : (guestForm.pincode || previewPincode);
        const phone = user ? (activeAddress?.phone || user.phone) : guestForm.phone;
        const email = user ? user.email : guestForm.email;
        api.post('/marketplace/cod-risk-check', {
            pincode: pin || undefined,
            phone: phone || undefined,
            email: email || undefined,
            subtotal: grandTotal,
        })
            .then(({ data }) => {
                setCodRisk(data);
                if (data && data.cod_allowed === false && paymentMethod === 'cod') {
                    setPaymentMethod('cashfree');
                }
            })
            .catch(() => {});
    }, [user?.id, activeAddress?.pincode, guestForm.pincode, guestForm.email, guestForm.phone, previewPincode, grandTotal, cart.items.length]);

    const updateQty = async (itemId, quantity) => {
        if (!user) {
            const next = updateGuestCartItemQty(itemId, quantity);
            setCart(next);
            refreshCartCount();
            return;
        }
        try {
            const { data } = await api.patch(`/customer/cart/items/${itemId}`, { quantity });
            setCart(data);
            refreshCartCount();
        } catch (err) {
            notify(err.response?.data?.message || 'Could not update quantity', 'error');
        }
    };

    const removeItem = async (itemId) => {
        if (!user) {
            const next = removeGuestCartItem(itemId);
            setCart(next);
            refreshCartCount();
            return;
        }
        const { data } = await api.delete(`/customer/cart/items/${itemId}`);
        setCart(data);
        refreshCartCount();
    };

    const applyCoupon = async () => {
        try {
            const { data } = await api.post('/coupons/validate', { code: couponCode, subtotal: cart.subtotal });
            setCouponDiscount(data.discount_amount || 0);
            notify(`Coupon applied! Saved ${formatINR(data.discount_amount)}`);
        } catch (err) {
            setCouponDiscount(0);
            notify(err.response?.data?.message || 'Invalid coupon', 'error');
        }
    };

    const saveAddress = async (e) => {
        e.preventDefault();
        try {
            const { data } = await api.post('/customer/addresses', newAddr);
            setAddresses([data.address, ...addresses]);
            setSelectedAddressId(String(data.address.id));
            setShowAddrForm(false);
            notify('Delivery address saved.');
        } catch (err) {
            notify(err.response?.data?.message || 'Invalid address', 'error');
        }
    };

    const requestCodOtp = async () => {
        const identifier = user ? (user.email || user.phone) : (guestForm.email || guestForm.phone);
        if (!identifier) {
            notify('Enter your email or mobile number first to receive your COD OTP.', 'error');
            return;
        }
        setCodOtpBusy(true);
        try {
            const { data } = await api.post('/marketplace/cod-otp', { identifier });
            setCodOtpSent(true);
            setCodOtpDevHint(data.dev_cod_otp || '');
            notify(data.message || '6-digit COD confirmation OTP issued!');
        } catch (err) {
            notify(err.response?.data?.message || 'Could not send COD OTP.', 'error');
        } finally {
            setCodOtpBusy(false);
        }
    };

    const verifyCashfreeOrderAndRedirect = async (orderId, orderNumber, cfOrderId, verifyPin, fallbackErrMsg = '', redirectOnFail = false) => {
        const endpoint = orderId
            ? `/customer/orders/${orderId}/verify-payment`
            : '/customer/orders/verify-cashfree';
        let lastErr = null;
        for (let attempt = 0; attempt < 4; attempt += 1) {
            try {
                const { data } = await api.post(endpoint, {
                    cashfree_order_id: cfOrderId,
                });
                sessionStorage.removeItem('rl_pending_cf_payment');
                setPendingCfPayment(null);
                refreshCartCount();
                refreshMe();
                notify('Payment verified via Cashfree! Your multi-vendor order is confirmed.');
                const resolvedOrderNo = data?.order?.order_number || orderNumber || '';
                navigate(`/track-order?order=${encodeURIComponent(resolvedOrderNo)}&verify=${encodeURIComponent(verifyPin || '')}`);
                return true;
            } catch (err) {
                lastErr = err;
                const msg = String(err.response?.data?.message || '');
                if (attempt < 3 && (msg.toLowerCase().includes('confirmed yet') || err.response?.status === 422)) {
                    await new Promise((r) => setTimeout(r, 1500));
                    continue;
                }
                break;
            }
        }

        const errMsg = fallbackErrMsg || lastErr?.response?.data?.message || 'Cashfree payment was not completed yet.';
        notify(errMsg, 'error');
        refreshCartCount();
        if (orderId) {
            setPendingCfPayment({
                orderId,
                orderNumber,
                cfOrderId,
                verifyPin: verifyPin || '',
                errorMessage: errMsg,
            });
        } else if (redirectOnFail) {
            navigate(user ? '/account' : `/track-order?order=${encodeURIComponent(orderNumber || '')}&verify=${encodeURIComponent(verifyPin || '')}`);
        }
        return false;
    };

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const cfOrderIdParam = params.get('cf_order_id');
        if (!cfOrderIdParam) return;
        let pending = null;
        try {
            pending = JSON.parse(sessionStorage.getItem('rl_pending_cf_payment') || 'null');
        } catch {
            pending = null;
        }
        if (pending?.orderId && pending?.cfOrderId === cfOrderIdParam) {
            verifyCashfreeOrderAndRedirect(pending.orderId, pending.orderNumber, cfOrderIdParam, pending.verifyPin, '', true);
        } else {
            verifyCashfreeOrderAndRedirect(null, '', cfOrderIdParam, '', '', true);
        }
    }, []);

    const handleCashfreeCheckoutAndRedirect = async (orderData, verifyPin) => {
        const cfOrder = orderData.cashfree_order || {};
        const cfOrderId = cfOrder.order_id || orderData.order?.cashfree_order_id || orderData.order?.order_number;
        const sessionId = cfOrder.payment_session_id || orderData.order?.cashfree_payment_session_id;
        const env = orderData.cashfree_env || cfOrder.environment || 'sandbox';

        try {
            sessionStorage.setItem('rl_pending_cf_payment', JSON.stringify({
                orderId: orderData.order.id,
                orderNumber: orderData.order.order_number,
                cfOrderId,
                verifyPin: verifyPin || '',
            }));
        } catch {
            // Storage may be disabled in private browsing
        }

        const result = await launchCashfreeCheckout({
            paymentSessionId: sessionId,
            environment: env,
            mode: cfOrder.mode,
            redirectTarget: '_modal',
        });

        if (result?.redirect) {
            return;
        }

        if (result?.error?.message) {
            const msg = result.error.message;
            notify(msg, 'error');
            refreshCartCount();
            setPendingCfPayment({
                orderId: orderData.order.id,
                orderNumber: orderData.order.order_number,
                cfOrderId,
                verifyPin: verifyPin || '',
                errorMessage: msg,
            });
            return;
        }

        await verifyCashfreeOrderAndRedirect(
            orderData.order.id,
            orderData.order.order_number,
            cfOrderId,
            verifyPin,
            ''
        );
    };

    const retryPendingCashfree = async () => {
        if (!pendingCfPayment?.orderId) return;
        setBusy(true);
        try {
            const { data } = await api.post(`/customer/orders/${pendingCfPayment.orderId}/retry-cashfree`);
            await handleCashfreeCheckoutAndRedirect(data, pendingCfPayment.verifyPin);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to re-open Cashfree checkout', 'error');
        } finally {
            setBusy(false);
        }
    };

    const placeOrder = async () => {
        const effectiveShippingMethod = courierPartner === 'express' ? 'express' : 'standard';

        if (!user) {
            if (!guestForm.name || !guestForm.email || !guestForm.phone || !guestForm.address_line_1 || !guestForm.city || !guestForm.state || !guestForm.pincode) {
                notify('Please fill all guest contact & delivery address fields.', 'error');
                return;
            }
            if (!guestForm.accepted_terms) {
                notify('Please confirm you are 18+ years old and accept Terms & Conditions.', 'error');
                return;
            }
            if (paymentMethod === 'cod' && codRisk.requires_otp && !codOtp.trim()) {
                notify('Please request and enter the 6-digit COD Confirmation OTP.', 'error');
                return;
            }

            setBusy(true);
            try {
                const { data } = await api.post('/marketplace/guest-checkout', {
                    ...guestForm,
                    payment_method: paymentMethod,
                    shipping_method: effectiveShippingMethod,
                    courier_partner: courierPartner || null,
                    coupon_code: couponDiscount > 0 ? couponCode : null,
                    cod_otp: paymentMethod === 'cod' ? codOtp.trim() : null,
                    items: cart.items.map((it) => ({
                        product_id: it.product_id,
                        product_variant_id: it.product_variant_id || null,
                        quantity: it.quantity,
                        custom_note: it.custom_note || null,
                    })),
                });

                if (data.token) {
                    localStorage.setItem('rl_token', data.token);
                }
                clearGuestCart();
                await refreshMe();

                if (paymentMethod === 'cod') {
                    notify('Guest order placed successfully with Cash on Delivery!');
                    navigate(`/track-order?order=${encodeURIComponent(data.order.order_number)}&verify=${encodeURIComponent(guestForm.pincode)}`);
                    return;
                }

                await handleCashfreeCheckoutAndRedirect(data, guestForm.pincode);
            } catch (err) {
                notify(err.response?.data?.message || 'Guest checkout failed', 'error');
            } finally {
                setBusy(false);
            }
            return;
        }

        if (!selectedAddressId) {
            notify('Please add or select a delivery address.', 'error');
            return;
        }
        if (paymentMethod === 'cod' && codRisk.requires_otp && !codOtp.trim()) {
            notify('Please request and enter the 6-digit COD Confirmation OTP.', 'error');
            return;
        }

        setBusy(true);
        try {
            const { data } = await api.post('/customer/checkout', {
                address_id: Number(selectedAddressId),
                payment_method: paymentMethod,
                shipping_method: effectiveShippingMethod,
                courier_partner: courierPartner || null,
                coupon_code: couponDiscount > 0 ? couponCode : null,
                cod_otp: paymentMethod === 'cod' ? codOtp.trim() : null,
                use_wallet: useWallet,
            });

            if (data.order?.payment_status === 'paid' && !data.cashfree_order) {
                refreshCartCount();
                refreshMe();
                notify('Order confirmed & paid completely via Store Wallet!');
                navigate('/account');
                return;
            }

            if (paymentMethod === 'cod') {
                refreshCartCount();
                refreshMe();
                notify('Order placed successfully with Cash on Delivery!');
                navigate('/account');
                return;
            }

            await handleCashfreeCheckoutAndRedirect(data, activeAddress?.pincode);
        } catch (err) {
            notify(err.response?.data?.message || 'Checkout failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 space-y-8">
            <div className="border-b border-[#E9DFD0] pb-6 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div>
                    <div className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Home / Atelier Bag</div>
                    <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">
                        {user ? 'Shopping Cart & Multi-Vendor Checkout' : 'Quick Guest Cart & Instant Checkout'}
                    </h1>
                </div>
                <div className="text-xs text-[#424844]">
                    100% Buyer Protection • Secure Checkout
                </div>
            </div>

            {pendingCfPayment && (
                <div className="rounded-2xl border border-amber-300 bg-amber-50 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="text-xs font-bold uppercase tracking-wider text-amber-900">
                            Pending Cashfree Online Payment — Order {pendingCfPayment.orderNumber}
                        </div>
                        <p className="text-xs text-amber-800">
                            {pendingCfPayment.errorMessage || 'Your order has been created and is awaiting Cashfree payment confirmation.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={retryPendingCashfree}
                            className="rounded-lg bg-[#10271D] text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32] disabled:opacity-50"
                        >
                            {busy ? 'Opening...' : 'Retry Cashfree Payment →'}
                        </button>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => verifyCashfreeOrderAndRedirect(pendingCfPayment.orderId, pendingCfPayment.orderNumber, pendingCfPayment.cfOrderId, pendingCfPayment.verifyPin)}
                            className="rounded-lg border border-[#10271D] bg-white text-[#10271D] px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-[#FAF6F0]"
                        >
                            Verify Payment
                        </button>
                    </div>
                </div>
            )}

            {cart.items.length === 0 ? (
                <div className="artisanal-card rounded-lg p-12 text-center space-y-4">
                    <p className="font-serif text-2xl text-[#1B1C1C]">Your atelier bag is empty.</p>
                    <Link to="/marketplace" className="inline-block rounded bg-[#10271D] text-white px-7 py-3 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]">
                        Browse Handcrafted Products
                    </Link>
                </div>
            ) : (
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-8">
                    <div className="lg:col-span-7 space-y-4">
                        {cart.items.map((item) => (
                            <div key={item.id} className="artisanal-card rounded-lg p-4 flex items-center gap-4">
                                <img
                                    src={item.product?.images?.[0]?.image_path || '/images/craft-placeholder.svg'}
                                    alt={item.product?.name}
                                    className="w-20 h-20 rounded object-cover bg-[#F6F3F2] border border-[#E9DFD0]"
                                />
                                <div className="flex-1 min-w-0">
                                    <div className="text-[10px] uppercase tracking-wider font-semibold text-[#765438]">
                                        Atelier: {item.product?.shop?.name}
                                    </div>
                                    <div className="font-serif font-medium text-base text-[#1B1C1C] truncate">{item.product?.name}</div>
                                    {item.variant && <div className="text-xs text-[#424844]">Finish: {item.variant.name}</div>}
                                    <div className="text-sm font-bold text-[#10271D] mt-1">{formatINR(item.unit_price)}</div>
                                </div>
                                <div className="flex items-center gap-2 shrink-0">
                                    <QuantityStepper
                                        compact
                                        value={item.quantity}
                                        min={1}
                                        max={Math.max(1, Number(item.product?.stock_quantity || 99))}
                                        onChange={(nextQty) => updateQty(item.id, nextQty)}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => removeItem(item.id)}
                                        aria-label="Remove item"
                                        title="Remove from bag"
                                        className="p-1.5 text-[#BA1A1A] hover:bg-[#FFDAD6]/40 rounded"
                                    >
                                        <PngIcon name="trash" size={20} alt="Remove" />
                                    </button>
                                </div>
                            </div>
                        ))}

                        {!user ? (
                            <div className="artisanal-card rounded-lg p-6 space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#F0EDED] pb-3">
                                    <div>
                                        <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Express Guest Contact &amp; Delivery Address</h2>
                                        <p className="text-xs text-[#6B5B4D]">Checkout instantly without creating a password beforehand.</p>
                                    </div>
                                    <Link to="/login?redirect=/cart" className="text-xs font-semibold text-[#10271D] underline">
                                        Already have an account? Sign In →
                                    </Link>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                                    <input
                                        required
                                        placeholder="Full Name *"
                                        value={guestForm.name}
                                        onChange={(e) => setGuestForm({ ...guestForm, name: e.target.value })}
                                        className="rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2"
                                    />
                                    <input
                                        required
                                        type="email"
                                        placeholder="Email Address *"
                                        value={guestForm.email}
                                        onChange={(e) => setGuestForm({ ...guestForm, email: e.target.value })}
                                        className="rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2"
                                    />
                                    <input
                                        required
                                        placeholder="10-Digit Mobile *"
                                        value={guestForm.phone}
                                        onChange={(e) => setGuestForm({ ...guestForm, phone: e.target.value })}
                                        className="rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2"
                                    />
                                    <div>
                                        <input
                                            required
                                            type="date"
                                            max={maxAdultDob}
                                            value={guestForm.dob}
                                            onChange={(e) => setGuestForm({ ...guestForm, dob: e.target.value })}
                                            className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm"
                                            title="Date of Birth (Must be 18+)"
                                        />
                                    </div>
                                    <AddressLinesInput
                                        required
                                        line1Value={guestForm.address_line_1}
                                        line2Value={guestForm.address_line_2}
                                        onChange={({ address_line_1, address_line_2 }) => setGuestForm({ ...guestForm, address_line_1, address_line_2 })}
                                        inputClassName="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm"
                                        containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3"
                                    />
                                    <IndiaStateCitySelect
                                        required
                                        showLabels={false}
                                        compact
                                        stateValue={guestForm.state}
                                        cityValue={guestForm.city}
                                        onBothChange={(st, ct) => setGuestForm({ ...guestForm, state: st, city: ct })}
                                        onStateChange={(st) => setGuestForm({ ...guestForm, state: st })}
                                        onCityChange={(ct) => setGuestForm({ ...guestForm, city: ct })}
                                        inputClassName="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm"
                                        containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3"
                                    />
                                    <input
                                        required
                                        maxLength={6}
                                        placeholder="6-Digit PIN Code *"
                                        value={guestForm.pincode}
                                        onChange={(e) => setGuestForm({ ...guestForm, pincode: e.target.value.replace(/\D/g, '') })}
                                        className="rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 font-mono"
                                    />
                                </div>

                                <label className="flex items-start gap-2 text-xs text-[#424844]">
                                    <input
                                        type="checkbox"
                                        checked={guestForm.accepted_terms}
                                        onChange={(e) => setGuestForm({ ...guestForm, accepted_terms: e.target.checked })}
                                        className="mt-0.5 accent-[#10271D]"
                                    />
                                    <span>
                                        I confirm that I am <strong>18+ years old</strong> and agree to the{' '}
                                        <Link to="/pages/privacy-policy" className="underline text-[#10271D]">DPDP Privacy Policy</Link> and{' '}
                                        <Link to="/pages/grievance-compliance" className="underline text-[#10271D]">Marketplace Guidelines</Link>.
                                    </span>
                                </label>
                            </div>
                        ) : (
                            <div className="artisanal-card rounded-lg p-6 space-y-4">
                                <div className="flex items-center justify-between">
                                    <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Delivery Address</h2>
                                    <button onClick={() => setShowAddrForm(!showAddrForm)} className="text-xs font-semibold text-[#10271D] underline underline-offset-4">
                                        {showAddrForm ? 'Cancel' : '+ Add New Address'}
                                    </button>
                                </div>

                                {showAddrForm && (
                                    <form onSubmit={saveAddress} className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-[#FCF9F8] p-4 rounded border border-[#E9DFD0]">
                                        <input required placeholder="Recipient Name" value={newAddr.recipient_name} onChange={(e) => setNewAddr({ ...newAddr, recipient_name: e.target.value })} className="rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm" />
                                        <input required placeholder="Phone" value={newAddr.phone} onChange={(e) => setNewAddr({ ...newAddr, phone: e.target.value })} className="rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm" />
                                        <AddressLinesInput
                                            required
                                            line1Value={newAddr.address_line_1}
                                            line2Value={newAddr.address_line_2}
                                            onChange={({ address_line_1, address_line_2 }) => setNewAddr({ ...newAddr, address_line_1, address_line_2 })}
                                            inputClassName="w-full rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm"
                                            containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3"
                                        />
                                        <IndiaStateCitySelect
                                            required
                                            showLabels={false}
                                            compact
                                            stateValue={newAddr.state}
                                            cityValue={newAddr.city}
                                            onBothChange={(st, ct) => setNewAddr({ ...newAddr, state: st, city: ct })}
                                            onStateChange={(st) => setNewAddr({ ...newAddr, state: st })}
                                            onCityChange={(ct) => setNewAddr({ ...newAddr, city: ct })}
                                            inputClassName="w-full rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm"
                                            containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3"
                                        />
                                        <input required maxLength={6} placeholder="PIN Code" value={newAddr.pincode} onChange={(e) => setNewAddr({ ...newAddr, pincode: e.target.value.replace(/\D/g, '') })} className="rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm font-mono" />
                                        <button type="submit" className="rounded bg-[#10271D] text-white py-2 text-xs font-semibold uppercase tracking-wider">Save Address</button>
                                    </form>
                                )}

                                <div className="space-y-2">
                                    {addresses.map((addr) => (
                                        <label key={addr.id} className={`flex items-start gap-3 p-3 rounded border cursor-pointer ${selectedAddressId === String(addr.id) ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0]'}`}>
                                            <input
                                                type="radio"
                                                name="addr"
                                                checked={selectedAddressId === String(addr.id)}
                                                onChange={() => setSelectedAddressId(String(addr.id))}
                                                className="mt-1 accent-[#10271D]"
                                            />
                                            <div className="text-sm">
                                                <div className="font-semibold text-[#1B1C1C]">{addr.recipient_name} • {addr.phone}</div>
                                                <div className="text-xs text-[#424844]">
                                                    {[addr.address_line_1, addr.address_line_2, addr.city, addr.state].filter(Boolean).join(', ')} - {addr.pincode}
                                                </div>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="lg:col-span-5">
                        <div className="artisanal-card rounded-lg p-6 space-y-5 sticky top-24">
                            <div className="border-b border-[#F0EDED] pb-3">
                                <div className="text-[10px] uppercase tracking-[0.12em] font-semibold text-[#765438]">Direct Maker Clearing</div>
                                <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Cart Valuation &amp; Summary</h2>
                            </div>

                            <div className="flex gap-2">
                                <input
                                    type="text"
                                    value={couponCode}
                                    onChange={(e) => setCouponCode(e.target.value)}
                                    placeholder="Coupon code (try RIYANSH10)"
                                    className="flex-1 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm"
                                />
                                <button onClick={applyCoupon} className="rounded bg-[#765438] text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider">
                                    Apply
                                </button>
                            </div>

                            <div className="space-y-2 text-sm border-t border-[#F0EDED] pt-4">
                                <div className="flex justify-between"><span>Subtotal</span><span>{formatINR(cart.subtotal)}</span></div>
                                {couponDiscount > 0 && <div className="flex justify-between text-[#10271D] font-medium"><span>Coupon Discount</span><span>-{formatINR(couponDiscount)}</span></div>}
                                {onlineDiscount > 0 && (
                                    <div className="flex justify-between text-emerald-700 font-semibold">
                                        <span>Online Payment Discount</span>
                                        <span>-{formatINR(onlineDiscount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span>Shipping</span>
                                    <span className={shipping === 0 ? 'font-semibold text-emerald-700' : ''}>
                                        {shipping === 0 ? 'Free (₹0.00)' : formatINR(shipping)}
                                    </span>
                                </div>
                                {Number(selectedCourierOption?.service_charge || 0) > 0 && (
                                    <div className="flex justify-between text-[11px] text-[#727974]">
                                        <span>Includes Platform Service Charge (Freight {formatINR(selectedCourierOption.base_freight)})</span>
                                        <span>{formatINR(selectedCourierOption.service_charge)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between font-bold text-base pt-3 border-t border-[#E9DFD0]">
                                    <span>Grand Total</span>
                                    <span className="text-[#10271D] font-serif text-xl">{formatINR(grandTotal)}</span>
                                </div>
                                {user && walletBalance > 0 && (
                                    <div className="pt-2 space-y-1.5">
                                        <label className="flex items-center justify-between gap-2 rounded border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-xs text-emerald-950 cursor-pointer">
                                            <span className="flex items-center gap-2 font-semibold">
                                                <input
                                                    type="checkbox"
                                                    checked={useWallet}
                                                    onChange={(e) => setUseWallet(e.target.checked)}
                                                    className="accent-[#10271D]"
                                                />
                                                <span>Use Store Wallet ({formatINR(walletBalance)} available)</span>
                                            </span>
                                            {walletApplied > 0 && <span className="font-bold text-emerald-800">-{formatINR(walletApplied)}</span>}
                                        </label>
                                        {walletApplied > 0 && (
                                            <div className="flex justify-between text-xs font-bold text-[#10271D]">
                                                <span>Net Payable Now</span>
                                                <span>{formatINR(payableAmount)}</span>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>

                            {!includeShippingInPrice && (
                            <div className="space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="text-[11px] font-semibold uppercase tracking-wider text-[#765438]">
                                        Delivery &amp; Shipping Method
                                    </div>
                                    {shippingQuote && (
                                        <span className="text-[10px] font-semibold text-[#424844]">
                                            {shippingQuote.pincode ? `PIN ${shippingQuote.pincode}` : 'Enter PIN below'} • {shippingQuote.total_weight_kg} kg ({shippingQuote.total_weight_grams}g)
                                        </span>
                                    )}
                                </div>

                                {!(activeAddress?.pincode || (guestForm.pincode && guestForm.pincode.length === 6)) && (
                                    <div className="flex gap-2">
                                        <input
                                            type="text"
                                            maxLength={6}
                                            value={previewPincode}
                                            onChange={(e) => setPreviewPincode(e.target.value.replace(/\D/g, ''))}
                                            placeholder="Enter 6-digit pincode for delivery estimate..."
                                            className="flex-1 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-1.5 text-xs font-mono"
                                        />
                                    </div>
                                )}

                                {quoteLoading ? (
                                    <div className="text-xs text-[#727974] py-2">Checking shipping availability...</div>
                                ) : quoteOptions.length > 0 ? (
                                    quoteOptions.map((opt) => (
                                        <label
                                            key={opt.code}
                                            className={`flex items-center justify-between gap-2 p-2.5 rounded border text-xs sm:text-sm cursor-pointer ${
                                                (selectedCourierOption?.code === opt.code) ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0]'
                                            }`}
                                        >
                                            <span className="flex items-start gap-2">
                                                <input
                                                    type="radio"
                                                    name="courierPartner"
                                                    checked={selectedCourierOption?.code === opt.code}
                                                    onChange={() => {
                                                        setManualCourierPick(true);
                                                        setCourierPartner(opt.code);
                                                        if (opt.code === 'express') setShippingMethod('express');
                                                        else setShippingMethod('standard');
                                                    }}
                                                    className="mt-1 accent-[#10271D]"
                                                />
                                                <span>
                                                    <span className="font-medium text-[#1B1C1C] flex flex-wrap items-center gap-1.5">
                                                        <span>{opt.code === 'express' ? 'Express Priority Delivery' : 'Standard Tracked Delivery'}</span>
                                                    </span>
                                                    <span className="text-[10px] text-[#727974] block">
                                                        ETA: {opt.eta} • {opt.billable_weight_kg} kg billable
                                                    </span>
                                                </span>
                                            </span>
                                            <span className="text-xs font-bold text-emerald-700 shrink-0">
                                                {Number(opt.shipping_cost) <= 0 ? 'Free (₹0.00)' : formatINR(opt.shipping_cost)}
                                            </span>
                                        </label>
                                    ))
                                ) : (
                                    <>
                                        <label className="flex items-center justify-between gap-2 p-2.5 rounded border border-[#E9DFD0] text-xs sm:text-sm cursor-pointer">
                                            <span className="flex items-center gap-2">
                                                <input type="radio" checked={shippingMethod === 'standard'} onChange={() => setShippingMethod('standard')} className="accent-[#10271D]" />
                                                <span>Standard Delivery (3–5 Days)</span>
                                            </span>
                                            <span className="text-xs font-semibold text-[#10271D]">{formatINR(vendorCount * stdFee)}</span>
                                        </label>
                                        <label className="flex items-center justify-between gap-2 p-2.5 rounded border border-[#E9DFD0] text-xs sm:text-sm cursor-pointer">
                                            <span className="flex items-center gap-2">
                                                <input type="radio" checked={shippingMethod === 'express'} onChange={() => setShippingMethod('express')} className="accent-[#10271D]" />
                                                <span>Express Priority (1–2 Days)</span>
                                            </span>
                                            <span className="text-xs font-semibold text-[#765438]">{formatINR(vendorCount * expFee)}</span>
                                        </label>
                                    </>
                                )}
                            </div>
                            )}

                            <div className="space-y-2">
                                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#765438]">Payment Method</div>
                                <label className={`flex items-center justify-between gap-2 p-2.5 rounded border text-xs sm:text-sm cursor-pointer ${paymentMethod === 'cashfree' ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0]'}`}>
                                    <span className="flex items-center gap-2">
                                        <input type="radio" checked={paymentMethod === 'cashfree'} onChange={() => setPaymentMethod('cashfree')} className="accent-[#10271D]" />
                                        <span>Cashfree Online Payment (UPI / Cards / NetBanking)</span>
                                    </span>
                                    {potentialOnlineDiscount > 0 && (
                                        <span className="shrink-0 rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-bold">
                                            Save {formatINR(potentialOnlineDiscount)}
                                        </span>
                                    )}
                                </label>
                                <label
                                    className={`flex items-center justify-between gap-2 p-2.5 rounded border text-xs sm:text-sm ${
                                        codRisk.cod_allowed ? 'cursor-pointer' : 'opacity-60 cursor-not-allowed bg-slate-50'
                                    } ${paymentMethod === 'cod' ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0]'}`}
                                >
                                    <span className="flex items-center gap-2">
                                        <input
                                            type="radio"
                                            disabled={!codRisk.cod_allowed}
                                            checked={paymentMethod === 'cod'}
                                            onChange={() => setPaymentMethod('cod')}
                                            className="accent-[#10271D]"
                                        />
                                        <span>Cash on Delivery (COD)</span>
                                    </span>
                                    {!codRisk.cod_allowed ? (
                                        <span className="text-[10px] font-semibold text-rose-700">COD Disabled (RTO Guard)</span>
                                    ) : codRisk.requires_otp ? (
                                        <span className="text-[10px] font-semibold text-amber-800">OTP Verified COD</span>
                                    ) : potentialOnlineDiscount > 0 ? (
                                        <span className="text-[10px] text-[#727974]">No prepaid discount</span>
                                    ) : null}
                                </label>

                                {!codRisk.cod_allowed && codRisk.reason && (
                                    <div className="rounded border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] text-rose-800 flex items-start gap-2">
                                        <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
                                        <span>{codRisk.reason}</span>
                                    </div>
                                )}

                                {paymentMethod === 'cod' && codRisk.cod_allowed && codRisk.requires_otp && (
                                    <div className="rounded border border-amber-200 bg-amber-50 p-3 space-y-2 text-xs text-amber-950">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold inline-flex items-center gap-1">
                                                <ShieldCheck className="w-3.5 h-3.5 text-amber-800" />
                                                COD OTP Verification (Orders ≥ {formatINR(codRisk.otp_threshold)})
                                            </span>
                                            <button
                                                type="button"
                                                disabled={codOtpBusy}
                                                onClick={requestCodOtp}
                                                className="rounded bg-[#10271D] text-white px-2.5 py-1 text-[11px] font-semibold hover:bg-[#263D32] disabled:opacity-60"
                                            >
                                                {codOtpBusy ? 'Sending...' : codOtpSent ? 'Resend OTP' : 'Send COD OTP'}
                                            </button>
                                        </div>
                                        {codOtpDevHint && (
                                            <div className="text-[11px] text-amber-900">
                                                Local Sandbox COD OTP: <strong className="font-mono">{codOtpDevHint}</strong>
                                            </div>
                                        )}
                                        <input
                                            type="text"
                                            value={codOtp}
                                            onChange={(e) => setCodOtp(e.target.value)}
                                            placeholder="Enter 6-digit COD confirmation code"
                                            className="w-full rounded border border-amber-300 bg-white px-3 py-1.5 text-xs font-mono tracking-widest"
                                        />
                                    </div>
                                )}

                                {paymentMethod === 'cod' && potentialOnlineDiscount > 0 && (
                                    <div className="rounded bg-[#CEE9D9]/45 border border-[#10271D]/15 px-3 py-2 text-[11px] text-[#10271D] flex items-center justify-between gap-2">
                                        <span>Switch to Online Payment to save <strong>{formatINR(potentialOnlineDiscount)}</strong> on product total.</span>
                                        <button type="button" onClick={() => setPaymentMethod('cashfree')} className="shrink-0 font-bold underline">
                                            Apply
                                        </button>
                                    </div>
                                )}
                            </div>

                            <button
                                onClick={placeOrder}
                                disabled={busy}
                                className="w-full rounded bg-[#10271D] text-white py-3.5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] disabled:opacity-60 transition"
                            >
                                {busy ? 'Processing...' : `${user ? 'Place Order' : 'Quick Guest Order'} (${formatINR(payableAmount)}) →`}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
