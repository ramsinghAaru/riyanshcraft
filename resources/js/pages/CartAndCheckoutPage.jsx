import React, { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Trash2 } from 'lucide-react';
import api, { formatINR } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { launchRazorpayCheckout } from '../components/RazorpayHelper';

export default function CartAndCheckoutPage() {
    const { user, platform, refreshCartCount, notify } = useAuth();
    const navigate = useNavigate();
    const [cart, setCart] = useState({ items: [], subtotal: 0 });
    const [addresses, setAddresses] = useState([]);
    const [selectedAddressId, setSelectedAddressId] = useState('');
    const [newAddr, setNewAddr] = useState({
        recipient_name: '', phone: '', address_line_1: '', city: '', state: '', pincode: '', is_default: true,
    });
    const [showAddrForm, setShowAddrForm] = useState(false);
    const [couponCode, setCouponCode] = useState('');
    const [couponDiscount, setCouponDiscount] = useState(0);
    const [paymentMethod, setPaymentMethod] = useState('razorpay');
    const [shippingMethod, setShippingMethod] = useState('standard');
    const [courierPartner, setCourierPartner] = useState('');
    const [manualCourierPick, setManualCourierPick] = useState(false);
    const [previewPincode, setPreviewPincode] = useState('');
    const [shippingQuote, setShippingQuote] = useState(null);
    const [quoteLoading, setQuoteLoading] = useState(false);
    const [busy, setBusy] = useState(false);

    const loadData = () => {
        if (!user) return;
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
    }, [selectedAddressId, activeAddress?.pincode, previewPincode]);

    useEffect(() => {
        if (!user || cart.items.length === 0) {
            setShippingQuote(null);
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
    }, [user?.id, cart.items.length, cart.subtotal, selectedAddressId, activeAddress?.pincode, previewPincode, paymentMethod]);

    if (!user) {
        return (
            <div className="max-w-xl mx-auto px-4 py-20 text-center space-y-4">
                <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">Your Atelier Bag</h1>
                <p className="text-sm text-[#424844]">Please sign in to view your cart and place multi-vendor orders.</p>
                <Link to="/login" className="inline-block rounded bg-[#10271D] text-white px-7 py-3 text-xs font-semibold uppercase tracking-wider">
                    Sign In →
                </Link>
            </div>
        );
    }

    const updateQty = async (itemId, quantity) => {
        try {
            const { data } = await api.patch(`/customer/cart/items/${itemId}`, { quantity });
            setCart(data);
            refreshCartCount();
        } catch (err) {
            notify(err.response?.data?.message || 'Could not update quantity', 'error');
        }
    };

    const removeItem = async (itemId) => {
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

    const placeOrder = async () => {
        if (!selectedAddressId) {
            notify('Please add or select a delivery address.', 'error');
            return;
        }
        setBusy(true);
        try {
            const effectiveShippingMethod = courierPartner === 'express' ? 'express' : 'standard';
            const { data } = await api.post('/customer/checkout', {
                address_id: Number(selectedAddressId),
                payment_method: paymentMethod,
                shipping_method: effectiveShippingMethod,
                courier_partner: courierPartner || null,
                coupon_code: couponDiscount > 0 ? couponCode : null,
            });

            if (paymentMethod === 'cod') {
                refreshCartCount();
                notify('Order placed successfully with Cash on Delivery!');
                navigate('/account');
                return;
            }

            launchRazorpayCheckout({
                keyId: data.razorpay_key_id,
                order: data.razorpay_order,
                description: `RIYANSH LIVING Order ${data.order.order_number}`,
                prefill: { name: user.name, email: user.email, contact: user.phone },
                onSuccess: async (resp) => {
                    await api.post(`/customer/orders/${data.order.id}/verify-payment`, {
                        razorpay_order_id: resp.razorpay_order_id,
                        razorpay_payment_id: resp.razorpay_payment_id,
                        razorpay_signature: resp.razorpay_signature,
                    });
                    refreshCartCount();
                    notify('Payment verified! Your multi-vendor order is confirmed.');
                    navigate('/account');
                },
                onFailure: (msg) => {
                    notify(msg, 'error');
                    refreshCartCount();
                    navigate('/account');
                },
            });
        } catch (err) {
            notify(err.response?.data?.message || 'Checkout failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    const stdFee = Number(platform?.standard_shipping_fee ?? 60);
    const expFee = Number(platform?.express_shipping_fee ?? 120);
    const vendorCount = Math.max(1, new Set(cart.items.map((i) => i.vendor_profile_id)).size);
    const quoteOptions = shippingQuote?.options || [];
    const selectedCourierOption = quoteOptions.find((o) => o.code === courierPartner) || quoteOptions[0];
    const shipping = cart.items.length === 0
        ? 0
        : selectedCourierOption
            ? Number(selectedCourierOption.shipping_cost || 0)
            : (shippingMethod === 'express' ? vendorCount * expFee : vendorCount * stdFee);

    const onlineDiscountPct = Math.max(0, Math.min(90, Number(platform?.online_payment_discount_percent ?? 5)));
    const onlineDiscountMax = Math.max(0, Number(platform?.online_payment_discount_max ?? 500));
    const eligibleProductTotal = Math.max(0, Number(cart.subtotal || 0) - couponDiscount);
    const rawOnlineDiscount = Math.round(eligibleProductTotal * (onlineDiscountPct / 100) * 100) / 100;
    const potentialOnlineDiscount = cart.items.length > 0 && onlineDiscountPct > 0
        ? Math.min(eligibleProductTotal, onlineDiscountMax > 0 ? Math.min(rawOnlineDiscount, onlineDiscountMax) : rawOnlineDiscount)
        : 0;
    const onlineDiscount = paymentMethod === 'razorpay' ? potentialOnlineDiscount : 0;

    const grandTotal = cart.items.length === 0
        ? 0
        : Math.max(1, Math.round((eligibleProductTotal - onlineDiscount + shipping) * 100) / 100);

    return (
        <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 space-y-8">
            <div className="border-b border-[#E9DFD0] pb-6 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div>
                    <div className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Home / Atelier Bag</div>
                    <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">Shopping Cart &amp; Multi-Vendor Checkout</h1>
                </div>
                <div className="text-xs text-[#424844]">
                    Pan-India Shiprocket &amp; XpressBees Tracked Shipping • Razorpay Protected
                </div>
            </div>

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
                                    <input
                                        type="number"
                                        min={1}
                                        value={item.quantity}
                                        onChange={(e) => updateQty(item.id, Math.max(1, Number(e.target.value)))}
                                        className="w-14 rounded border border-[#E9DFD0] bg-[#FCF9F8] py-1.5 text-center text-sm"
                                    />
                                    <button onClick={() => removeItem(item.id)} className="p-2 text-[#BA1A1A] hover:bg-[#FFDAD6]/40 rounded">
                                        <Trash2 className="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        ))}

                        {/* Delivery Address */}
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
                                    <input required placeholder="Street / House Address" value={newAddr.address_line_1} onChange={(e) => setNewAddr({ ...newAddr, address_line_1: e.target.value })} className="sm:col-span-2 rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm" />
                                    <input required placeholder="City" value={newAddr.city} onChange={(e) => setNewAddr({ ...newAddr, city: e.target.value })} className="rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm" />
                                    <input required placeholder="State" value={newAddr.state} onChange={(e) => setNewAddr({ ...newAddr, state: e.target.value })} className="rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm" />
                                    <input required placeholder="PIN Code" value={newAddr.pincode} onChange={(e) => setNewAddr({ ...newAddr, pincode: e.target.value })} className="rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm" />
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
                                            <div className="text-xs text-[#424844]">{addr.address_line_1}, {addr.city}, {addr.state} - {addr.pincode}</div>
                                        </div>
                                    </label>
                                ))}
                            </div>
                        </div>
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
                                        <span>Online Payment Discount ({onlineDiscountPct}%)</span>
                                        <span>-{formatINR(onlineDiscount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span>
                                        Shipping {selectedCourierOption?.label ? `(${selectedCourierOption.provider === 'shiprocket' ? 'Shiprocket' : selectedCourierOption.provider === 'xpressbees_surface' ? 'XpressBees' : selectedCourierOption.provider})` : ''}
                                    </span>
                                    <span>{formatINR(shipping)}</span>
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
                            </div>

                            <div className="space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="text-[11px] font-semibold uppercase tracking-wider text-[#765438]">
                                        Courier Partner &amp; Lowest Rate by Pincode
                                    </div>
                                    {shippingQuote && (
                                        <span className="text-[10px] font-semibold text-[#424844]">
                                            {shippingQuote.pincode ? `PIN ${shippingQuote.pincode}` : 'Enter PIN below'} • {shippingQuote.total_weight_kg} kg ({shippingQuote.total_weight_grams}g)
                                        </span>
                                    )}
                                </div>

                                {!activeAddress?.pincode && (
                                    <div className="flex gap-2">
                                        <input
                                            type="text"
                                            maxLength={6}
                                            value={previewPincode}
                                            onChange={(e) => setPreviewPincode(e.target.value.replace(/\D/g, ''))}
                                            placeholder="Enter 6-digit pincode to calculate lowest shipping..."
                                            className="flex-1 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-1.5 text-xs font-mono"
                                        />
                                    </div>
                                )}

                                {quoteLoading ? (
                                    <div className="text-xs text-[#727974] py-2">Calculating lowest Shiprocket &amp; XpressBees shipping rate...</div>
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
                                                        <span>{opt.label}</span>
                                                        {opt.is_lowest && (
                                                            <span className="rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[9px] font-bold uppercase">
                                                                Lowest Rate
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span className="text-[10px] text-[#727974] block">
                                                        ETA: {opt.eta} • {opt.billable_weight_kg} kg billable • Zone: {opt.zone}
                                                        {Number(opt.service_charge || 0) > 0 && ` • Base ₹${opt.base_freight} + Service ₹${opt.service_charge}`}
                                                        {opt.mode && opt.mode !== 'flat' && ` • ${opt.mode.toUpperCase()}`}
                                                    </span>
                                                </span>
                                            </span>
                                            <span className="text-xs font-bold text-[#10271D] shrink-0">
                                                {Number(opt.shipping_cost) === 0 ? 'Free / Direct' : formatINR(opt.shipping_cost)}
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

                                {(shippingQuote?.product_notes || []).length > 0 && (
                                    <div className="rounded bg-[#FAF6F0] border border-[#E9DFD0] p-2.5 space-y-1 text-[11px] text-[#765438]">
                                        <div className="font-bold uppercase text-[10px]">Product Courier Notes</div>
                                        {shippingQuote.product_notes.map((n, idx) => (
                                            <div key={idx}>
                                                <strong>{n.product_name}:</strong> {n.note} {!n.courier_enabled && '(Direct Studio Handling)'}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="space-y-2">
                                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#765438]">Payment Method</div>
                                <label className={`flex items-center justify-between gap-2 p-2.5 rounded border text-xs sm:text-sm cursor-pointer ${paymentMethod === 'razorpay' ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0]'}`}>
                                    <span className="flex items-center gap-2">
                                        <input type="radio" checked={paymentMethod === 'razorpay'} onChange={() => setPaymentMethod('razorpay')} className="accent-[#10271D]" />
                                        <span>Online Payment (Razorpay UPI / Cards / NetBanking)</span>
                                    </span>
                                    {potentialOnlineDiscount > 0 && (
                                        <span className="shrink-0 rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-bold">
                                            Save {onlineDiscountPct}% (-{formatINR(potentialOnlineDiscount)})
                                        </span>
                                    )}
                                </label>
                                <label className={`flex items-center justify-between gap-2 p-2.5 rounded border text-xs sm:text-sm cursor-pointer ${paymentMethod === 'cod' ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0]'}`}>
                                    <span className="flex items-center gap-2">
                                        <input type="radio" checked={paymentMethod === 'cod'} onChange={() => setPaymentMethod('cod')} className="accent-[#10271D]" />
                                        <span>Cash on Delivery (COD)</span>
                                    </span>
                                    {potentialOnlineDiscount > 0 && (
                                        <span className="text-[10px] text-[#727974]">No prepaid discount</span>
                                    )}
                                </label>
                                {paymentMethod === 'cod' && potentialOnlineDiscount > 0 && (
                                    <div className="rounded bg-[#CEE9D9]/45 border border-[#10271D]/15 px-3 py-2 text-[11px] text-[#10271D] flex items-center justify-between gap-2">
                                        <span>Switch to Online Payment to save <strong>{formatINR(potentialOnlineDiscount)}</strong> ({onlineDiscountPct}% off product total).</span>
                                        <button type="button" onClick={() => setPaymentMethod('razorpay')} className="shrink-0 font-bold underline">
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
                                {busy ? 'Processing...' : `Place Order (${formatINR(grandTotal)}) →`}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
