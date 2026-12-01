import React, { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
    CheckCircle2,
    Clock,
    ExternalLink,
    MapPin,
    Package,
    RotateCcw,
    Search,
    ShieldCheck,
    Truck,
    XCircle,
} from 'lucide-react';
import api, { formatINR, formatIST } from '../api/client';
import { applySeoMeta } from '../utils/seo';

const PROGRESS_STEPS = [
    { key: 'pending', label: 'Order Placed' },
    { key: 'confirmed', label: 'Order Accepted' },
    { key: 'processing', label: 'Ready to Pick' },
    { key: 'shipped', label: 'Picked Up & Shipped' },
    { key: 'out_for_delivery', label: 'Out for Delivery' },
    { key: 'delivered', label: 'Delivered' },
];

function resolveStepIndex(vo) {
    const shStatus = String(vo?.shipment_status || '').toLowerCase();
    const st = String(vo?.status || '').toLowerCase();
    if (st === 'delivered' || shStatus === 'delivered') return 5;
    if (shStatus === 'out_for_delivery') return 4;
    if (st === 'shipped' || ['picked_up', 'in_transit'].includes(shStatus)) return 3;
    if (st === 'processing' || shStatus === 'packed') return 2;
    if (st === 'confirmed') return 1;
    return 0;
}

export default function TrackOrderPage() {
    const [searchParams] = useSearchParams();
    const [orderNumber, setOrderNumber] = useState(searchParams.get('order') || '');
    const [verify, setVerify] = useState(searchParams.get('verify') || '');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [result, setResult] = useState(null);

    const lookupOrder = async (ord = orderNumber, ver = verify) => {
        if (!ord.trim() || !ver.trim()) return;
        setLoading(true);
        setError('');
        try {
            const { data } = await api.post('/marketplace/track-order', {
                order_number: ord.trim(),
                verify: ver.trim(),
            });
            setResult(data.order || null);
        } catch (err) {
            setResult(null);
            setError(err.response?.data?.message || 'Unable to locate shipment with those details.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        applySeoMeta({
            title: 'Track Your Order Live (AWB & Delivery Steps) — RIYANSH LIVING',
            description: 'Enter your RIYANSH LIVING order number to check live courier AWB tracking updates from studio packing to doorstep delivery.',
            keywords: 'track order, courier AWB tracking, doorstep delivery tracking, sub-order status, Riyansh Living',
            canonicalPath: '/track-order',
        });
    }, []);

    useEffect(() => {
        const qOrder = searchParams.get('order');
        const qVerify = searchParams.get('verify');
        if (qOrder && qVerify) {
            lookupOrder(qOrder, qVerify);
        }
    }, []);

    const handleSubmit = (e) => {
        e.preventDefault();
        lookupOrder();
    };

    return (
        <div className="max-w-4xl mx-auto px-4 lg:px-8 py-12 space-y-8">
            <div className="text-center space-y-2.5">
                <div className="text-[11px] uppercase tracking-[0.16em] text-[#765438] font-semibold">
                    Live Dispatch &amp; Return Tracker
                </div>
                <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C]">
                    Track Your Handcrafted Order
                </h1>
                <p className="text-sm text-[#424844] max-w-xl mx-auto">
                    Enter your Order Number, Sub-Order Number, or Courier AWB alongside your delivery pincode, mobile number, or email to view real-time shipment status.
                </p>
            </div>

            <form onSubmit={handleSubmit} className="artisanal-card rounded-2xl p-6 sm:p-8 space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                            Order # / Sub-Order # / AWB *
                        </label>
                        <input
                            type="text"
                            required
                            value={orderNumber}
                            onChange={(e) => setOrderNumber(e.target.value)}
                            placeholder="e.g. ORD-2026... or AWB-12345"
                            className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm font-mono focus:outline-none focus:border-[#263D32]"
                        />
                    </div>
                    <div>
                        <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                            Delivery Pincode, Mobile or Email *
                        </label>
                        <input
                            type="text"
                            required
                            value={verify}
                            onChange={(e) => setVerify(e.target.value)}
                            placeholder="e.g. 452001 or 9826011223"
                            className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]"
                        />
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <div className="inline-flex items-center gap-1.5 text-xs text-[#6B5B4D]">
                        <ShieldCheck className="w-4 h-4 text-[#2E4F3E]" />
                        <span>Verified via delivery pincode/contact for customer privacy</span>
                    </div>
                    <button
                        type="submit"
                        disabled={loading}
                        className="inline-flex items-center gap-2 rounded bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] disabled:opacity-60 transition"
                    >
                        <Search className="w-3.5 h-3.5" />
                        {loading ? 'Tracking...' : 'Track Shipment →'}
                    </button>
                </div>

                {error && (
                    <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
                        {error}
                    </div>
                )}
            </form>

            {result && (
                <div className="space-y-5">
                    {/* Summary Header */}
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 sm:p-6 flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <div className="text-[11px] uppercase tracking-wider text-[#765438] font-semibold">Order Summary</div>
                            <div className="font-mono text-lg font-bold text-[#10271D]">{result.order_number}</div>
                            <div className="text-xs text-[#6B5B4D] mt-0.5">
                                Placed {result.placed_at ? formatIST(result.placed_at) : '—'} • Payment:{' '}
                                <span className="uppercase font-semibold text-[#1B1C1C]">
                                    {result.payment_method} ({result.payment_status})
                                </span>
                            </div>
                        </div>
                        <div className="text-right">
                            <div className="text-xs text-[#6B5B4D]">
                                Destination: <strong>{result.destination?.recipient_first_name}</strong> ({result.destination?.city},{' '}
                                {result.destination?.state} - {result.destination?.pincode})
                            </div>
                            <div className="font-serif text-xl font-bold text-[#2E4F3E] mt-1">
                                {formatINR(result.grand_total)}
                            </div>
                        </div>
                    </div>

                    {/* Each Vendor Sub-Order Shipment Timeline */}
                    {(result.shipments || []).map((vo) => {
                        const isCancelled = vo.status === 'cancelled' || vo.status === 'refunded';
                        const isReturnOrRto = ['return_requested', 'returned', 'rto'].includes(vo.status);
                        const activeStep = resolveStepIndex(vo);

                        return (
                            <div key={vo.id} className="bg-white rounded-2xl border border-[#E6DDD0] p-5 sm:p-6 space-y-5">
                                <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[#F3ECE1] pb-4">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-mono text-sm font-bold text-[#10271D]">{vo.sub_order_number}</span>
                                            <span className="px-2.5 py-0.5 rounded-full bg-[#FAF6F0] border border-[#D9CBB8] text-[10px] font-bold uppercase text-[#765438]">
                                                {vo.status === 'processing'
                                                    ? 'Ready to Pick'
                                                    : vo.status === 'confirmed'
                                                        ? 'Accepted by Seller'
                                                        : vo.status.replace('_', ' ')}
                                            </span>
                                        </div>
                                        <div className="text-xs text-[#5C4D40] mt-1">
                                            Artisan Studio:{' '}
                                            {vo.shop_slug ? (
                                                <Link to={`/shop/${vo.shop_slug}`} className="font-semibold text-[#10271D] underline">
                                                    {vo.shop_name}
                                                </Link>
                                            ) : (
                                                <strong>{vo.shop_name}</strong>
                                            )}
                                        </div>
                                    </div>

                                    <div className="text-right text-xs space-y-1">
                                        {vo.courier_name ? (
                                            <div className="font-semibold text-[#10271D] inline-flex items-center gap-1.5">
                                                <Truck className="w-3.5 h-3.5 text-[#765438]" />
                                                <span>
                                                    {vo.courier_name}
                                                    {vo.tracking_number ? ` • ${vo.tracking_number}` : ''}
                                                </span>
                                            </div>
                                        ) : (
                                            <span className="text-[#6B5B4D]">Preparing atelier dispatch</span>
                                        )}
                                        {vo.tracking_url && (
                                            <div>
                                                <a
                                                    href={vo.tracking_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 text-[#2E4F3E] font-semibold underline"
                                                >
                                                    Live Courier Link <ExternalLink className="w-3 h-3" />
                                                </a>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {isCancelled ? (
                                    <div className="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 flex items-center gap-2.5 text-xs text-rose-800 font-semibold">
                                        <XCircle className="w-4 h-4 shrink-0" />
                                        <span>This shipment was marked {vo.status.replace('_', ' ')}.</span>
                                    </div>
                                ) : isReturnOrRto ? (
                                    <div className="rounded-xl bg-orange-50 border border-orange-200 px-4 py-3 space-y-1 text-xs text-orange-900">
                                        <div className="flex items-center gap-2 font-bold">
                                            <RotateCcw className="w-4 h-4 shrink-0" />
                                            <span>
                                                {vo.status === 'rto'
                                                    ? 'Courier Return-to-Origin (RTO)'
                                                    : vo.status === 'returned'
                                                        ? 'Returned to Artisan Studio'
                                                        : 'Return Request Under Review'}
                                            </span>
                                        </div>
                                        {(vo.return_courier_name || vo.return_awb) && (
                                            <div className="text-[11px]">
                                                Reverse Logistics: {vo.return_courier_name || 'Courier'} • AWB:{' '}
                                                <span className="font-mono font-semibold">{vo.return_awb || 'Pending'}</span>
                                            </div>
                                        )}
                                    </div>
                                ) : (
                                    <div className="grid grid-cols-2 sm:grid-cols-6 gap-2">
                                        {PROGRESS_STEPS.map((step, idx) => {
                                            const done = idx <= activeStep;
                                            return (
                                                <div key={step.key} className="text-center space-y-1.5">
                                                    <div
                                                        className={`h-2 rounded-full transition-colors ${
                                                            done ? 'bg-[#2E4F3E]' : 'bg-[#E9DFD0]'
                                                        }`}
                                                    />
                                                    <div className={`text-[11px] font-semibold inline-flex items-center gap-1 ${done ? 'text-[#10271D]' : 'text-[#8C837A]'}`}>
                                                        {done ? <CheckCircle2 className="w-3 h-3 text-[#2E4F3E]" /> : <Clock className="w-3 h-3" />}
                                                        <span>{step.label}</span>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-[#FCF9F8] rounded-xl p-3.5 border border-[#E9DFD0]">
                                    <div className="flex items-center gap-2 text-[#424844]">
                                        <MapPin className="w-3.5 h-3.5 text-[#765438] shrink-0" />
                                        <span>
                                            Current Hub: <strong className="text-[#1B1C1C]">{vo.current_location || 'Seller Atelier / Dispatch Hub'}</strong>
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-2 text-[#424844]">
                                        <Package className="w-3.5 h-3.5 text-[#2E4F3E] shrink-0" />
                                        <span>
                                            {vo.delivered_at
                                                ? `Delivered on ${formatIST(vo.delivered_at)}`
                                                : vo.estimated_delivery_at
                                                    ? `Estimated Delivery: ${formatIST(vo.estimated_delivery_at)}`
                                                    : 'Delivery ETA updates upon courier scan'}
                                        </span>
                                    </div>
                                </div>

                                <div className="space-y-1.5 text-xs">
                                    <div className="font-semibold text-[#5C4D40] uppercase tracking-wider text-[10px]">Items in Parcel</div>
                                    <div className="divide-y divide-[#F3ECE1] rounded-xl border border-[#E9DFD0] bg-white">
                                        {(vo.items || []).map((item, idx) => (
                                            <div key={idx} className="px-3.5 py-2 flex items-center justify-between gap-2">
                                                <div>
                                                    <span className="font-semibold text-[#1B1C1C]">{item.product_name}</span>
                                                    {item.variant_name && <span className="text-[#765438]"> • {item.variant_name}</span>}
                                                </div>
                                                <span className="font-mono font-bold text-[#2E4F3E]">×{item.quantity}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                {Array.isArray(vo.shipping_timeline) && vo.shipping_timeline.length > 0 && (
                                    <div className="space-y-1.5 bg-[#FCF9F8] rounded-xl p-3.5 border border-[#E9DFD0] text-xs">
                                        <div className="font-semibold text-[#765438] uppercase tracking-wider text-[10px]">Live Tracking Milestones</div>
                                        {vo.shipping_timeline.slice().reverse().map((ev, eIdx) => (
                                            <div key={eIdx} className="flex flex-wrap justify-between gap-2 text-[11px] text-[#424844]">
                                                <span className="font-medium text-[#1B1C1C]">
                                                    • {ev.label} {ev.location ? `(${ev.location})` : ''}
                                                </span>
                                                <span className="text-[#727974]">{ev.timestamp ? formatIST(ev.timestamp) : ''}</span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        );
                    })}

                    <div className="text-center text-xs text-[#5C4D40]">
                        Need GST invoices, order cancellation, or return request?{' '}
                        <Link to="/account" className="text-[#10271D] font-semibold underline">
                            Open Customer Account Portal →
                        </Link>
                    </div>
                </div>
            )}
        </div>
    );
}
