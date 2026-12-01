import React, { useEffect, useState } from 'react';
import { Download, RefreshCw, RotateCcw, Search, Truck, XCircle } from 'lucide-react';
import api, { formatINR, formatIST } from '../../api/client';

export default function AdminReturnsRtoPanel({ notify, onChanged }) {
    const [loading, setLoading] = useState(false);
    const [summary, setSummary] = useState({
        pending_requests: 0,
        rto_count: 0,
        returned_count: 0,
        total_payout_deductions: 0,
        total_gst_amount: 0,
        gst_sac_code: '996511',
        gst_percent: 18,
    });
    const [rows, setRows] = useState([]);
    const [scope, setScope] = useState('active_returns');
    const [search, setSearch] = useState('');
    const [selectedIds, setSelectedIds] = useState([]);
    const [bulkBusy, setBulkBusy] = useState(false);

    // Modal state for processing Return / RTO with custom reverse shipping & restock option
    const [targetVo, setTargetVo] = useState(null);
    const [form, setForm] = useState({
        status: 'returned',
        return_type: 'customer_return',
        return_reverse_shipping: '',
        return_courier_name: '',
        return_awb: '',
        reason: '',
        admin_return_notes: '',
        restock_inventory: true,
        refund_to_wallet: true,
    });
    const [busy, setBusy] = useState(false);
    const [reversePickupBusy, setReversePickupBusy] = useState(false);

    const handleBookShadowfaxReversePickup = async () => {
        if (!targetVo) return;
        setReversePickupBusy(true);
        try {
            const { data } = await api.post(`/admin/orders/${targetVo.id}/book-reverse-courier`, {
                return_type: form.status === 'rto' ? 'origin' : 'seller',
                status: form.status,
                reason: form.reason || undefined,
            });
            setForm((prev) => ({
                ...prev,
                return_courier_name: data.courier_name || 'Shadowfax',
                return_awb: data.awb || prev.return_awb,
            }));
            notify?.(data.message || `Shadowfax Reverse Pickup AWB ${data.awb} generated!`);
            loadReturns(scope, search);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not generate Shadowfax Reverse Pickup AWB.', 'error');
        } finally {
            setReversePickupBusy(false);
        }
    };

    const loadReturns = async (curScope = scope, q = search) => {
        setLoading(true);
        try {
            const { data } = await api.get('/admin/returns', {
                params: {
                    scope: curScope,
                    q: q.trim() || undefined,
                    per_page: 50,
                },
            });
            setSummary(data.summary || {});
            setRows(data.returns?.data || []);
            setSelectedIds([]);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not load returns & RTO queue.', 'error');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        loadReturns(scope, search);
    }, [scope]);

    const openProcessModal = (vo, mode = 'returned') => {
        setTargetVo(vo);
        setForm({
            status: mode,
            return_type: mode === 'rto' ? 'rto' : 'customer_return',
            return_reverse_shipping: '',
            return_courier_name: vo.return_courier_name || vo.shipment?.courier_name || '',
            return_awb: vo.return_awb || '',
            reason: vo.return_reason || (mode === 'rto' ? 'Courier RTO — Undelivered Return to Origin' : ''),
            admin_return_notes: vo.admin_return_notes || '',
            restock_inventory: true,
            refund_to_wallet: true,
        });
    };

    const handleSubmitReturnOrRto = async (e) => {
        e.preventDefault();
        if (!targetVo) return;
        setBusy(true);
        try {
            const endpoint = form.status === 'rto'
                ? `/admin/orders/${targetVo.id}/mark-rto`
                : `/admin/orders/${targetVo.id}/mark-returned`;
            const { data } = await api.post(endpoint, {
                status: form.status,
                return_type: form.return_type,
                return_reverse_shipping: form.return_reverse_shipping !== '' ? Number(form.return_reverse_shipping) : null,
                return_courier_name: form.return_courier_name || null,
                return_awb: form.return_awb || null,
                reason: form.reason || null,
                admin_return_notes: form.admin_return_notes || null,
                restock_inventory: Boolean(form.restock_inventory),
                refund_to_wallet: Boolean(form.refund_to_wallet),
            });
            notify?.(data.message || 'Return / RTO processed cleanly!');
            setTargetVo(null);
            loadReturns(scope, search);
            onChanged?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Failed processing return/RTO.', 'error');
        } finally {
            setBusy(false);
        }
    };

    const handleRejectReturn = async (vo) => {
        const note = window.prompt(`Reason for declining return request on ${vo.sub_order_number}:`, 'Item passed quality delivery verification');
        if (!note) return;
        try {
            const { data } = await api.post(`/admin/orders/${vo.id}/reject-return`, {
                admin_return_notes: note,
            });
            notify?.(data.message || 'Return request declined.');
            loadReturns(scope, search);
            onChanged?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not decline return request.', 'error');
        }
    };

    const allVisibleSelected = rows.length > 0 && rows.every((vo) => selectedIds.includes(vo.id));
    const toggleAll = () => setSelectedIds(allVisibleSelected ? [] : rows.map((vo) => vo.id));
    const toggleRow = (id) => setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

    const runBulkAdminReturn = async (action, restock = true) => {
        if (selectedIds.length === 0) return;
        const label = action === 'rto' ? 'Mark RTO' : action === 'returned' ? 'Approve Return' : 'Reject Return';
        if (!window.confirm(`${label} for ${selectedIds.length} selected sub-order(s)?`)) return;
        setBulkBusy(true);
        try {
            const { data } = await api.post('/admin/orders/bulk-action', {
                vendor_order_ids: selectedIds,
                action,
                restock_inventory: restock,
            });
            notify?.(data.message || `${label} completed!`);
            loadReturns(scope, search);
            onChanged?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Bulk return/RTO operation failed.', 'error');
        } finally {
            setBulkBusy(false);
        }
    };

    const previewFwd = targetVo ? Number(targetVo.shipping_amount || targetVo.shipment?.shipping_cost || 0) : 0;
    const previewRev = Number(form.return_reverse_shipping || 0);
    const previewGst = Math.round(((previewFwd + previewRev) * (Number(summary.gst_percent || 18) / 100)) * 100) / 100;
    const previewTotal = Math.round((previewFwd + previewRev + previewGst) * 100) / 100;

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-4 shadow-xs">
                <div>
                    <div className="text-[11px] uppercase tracking-wider font-bold text-slate-500">Marketplace Reverse Logistics</div>
                    <h2 className="text-lg font-bold text-slate-900">Return &amp; RTO Management</h2>
                    <p className="text-xs text-slate-600">
                        Manage customer return requests &amp; courier RTOs. Shipped orders marked Returned/RTO recover Forward + Return/RTO Shipping + GST ({summary.gst_percent}% SAC {summary.gst_sac_code}) from vendor payout.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        onClick={async () => {
                            try {
                                const res = await api.get('/admin/reports/gst-csv', { responseType: 'blob' });
                                const url = URL.createObjectURL(res.data);
                                const a = document.createElement('a');
                                a.href = url;
                                a.download = 'platform-gst-settlement-report.csv';
                                a.click();
                                URL.revokeObjectURL(url);
                            } catch {
                                notify?.('Could not export platform GST CSV report.', 'error');
                            }
                        }}
                        className="px-3.5 py-2 rounded-lg border border-slate-800 text-slate-800 text-xs font-semibold hover:bg-slate-50 inline-flex items-center gap-1.5"
                    >
                        <Download size={13} /> Export GST / SAC 996511 CSV
                    </button>
                    <button
                        type="button"
                        onClick={() => loadReturns(scope, search)}
                        className="px-3.5 py-2 rounded-lg border border-slate-300 text-xs font-semibold hover:bg-slate-50 inline-flex items-center gap-1.5"
                    >
                        <RefreshCw size={13} className={loading ? 'animate-spin' : ''} /> Refresh
                    </button>
                </div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div className="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <div className="text-xs text-amber-900 font-semibold">Pending Return Requests</div>
                    <div className="text-2xl font-bold text-amber-800 mt-1">{summary.pending_requests || 0}</div>
                </div>
                <div className="rounded-xl border border-orange-200 bg-orange-50 p-4">
                    <div className="text-xs text-orange-900 font-semibold">Courier RTO Orders</div>
                    <div className="text-2xl font-bold text-orange-800 mt-1">{summary.rto_count || 0}</div>
                </div>
                <div className="rounded-xl border border-rose-200 bg-rose-50 p-4">
                    <div className="text-xs text-rose-900 font-semibold">Completed Returns</div>
                    <div className="text-2xl font-bold text-rose-800 mt-1">{summary.returned_count || 0}</div>
                </div>
                <div className="rounded-xl border border-slate-200 bg-white p-4">
                    <div className="text-xs text-slate-600 font-semibold">Courier + GST Recovered (SAC {summary.gst_sac_code})</div>
                    <div className="text-2xl font-bold text-slate-900 mt-1">{formatINR(summary.total_payout_deductions || 0)}</div>
                    <div className="text-[10px] text-slate-500">Includes GST: {formatINR(summary.total_gst_amount || 0)}</div>
                </div>
            </div>

            {targetVo && (
                <form onSubmit={handleSubmitReturnOrRto} className="bg-slate-50 border border-slate-300 rounded-xl p-5 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
                        <div className="font-bold text-sm text-slate-900">
                            Process {form.status === 'rto' ? 'Courier RTO' : 'Return'} — {targetVo.sub_order_number} ({targetVo.shop?.name})
                        </div>
                        <div className="text-xs font-bold text-rose-700">
                            Vendor Payout Deduction Preview: -{formatINR(previewTotal)} (Fwd {formatINR(previewFwd)} + Rev {formatINR(previewRev)} + GST {summary.gst_percent}% {formatINR(previewGst)} SAC {summary.gst_sac_code})
                        </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">Action Type *</label>
                            <select
                                value={form.status}
                                onChange={(e) => setForm({ ...form, status: e.target.value, return_type: e.target.value === 'rto' ? 'rto' : 'customer_return' })}
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                            >
                                <option value="returned">Customer Return (Returned)</option>
                                <option value="rto">Courier RTO (Return to Origin)</option>
                            </select>
                        </div>
                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">Custom Return Ship Override (₹, blank = fixed ₹157 deduction)</label>
                            <input
                                type="number"
                                min={0}
                                step="any"
                                placeholder="Leave blank for fixed ₹157 deduction"
                                value={form.return_reverse_shipping}
                                onChange={(e) => setForm({ ...form, return_reverse_shipping: e.target.value })}
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                            />
                        </div>
                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">Return Courier Partner</label>
                            <input
                                value={form.return_courier_name}
                                onChange={(e) => setForm({ ...form, return_courier_name: e.target.value })}
                                placeholder="e.g. Shiprocket / XpressBees"
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                            />
                        </div>
                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">Return / RTO AWB Tracking #</label>
                            <div className="flex gap-1.5">
                                <input
                                    value={form.return_awb}
                                    onChange={(e) => setForm({ ...form, return_awb: e.target.value })}
                                    placeholder="Reverse AWB Number"
                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono"
                                />
                                <button
                                    type="button"
                                    disabled={reversePickupBusy}
                                    onClick={handleBookShadowfaxReversePickup}
                                    title="Generate Reverse Pickup AWB via Shadowfax API (/api/v1/clients/pickup/orders/)"
                                    className="shrink-0 rounded-lg bg-slate-900 text-white px-2.5 py-2 text-[11px] font-semibold hover:bg-slate-800 disabled:opacity-50 inline-flex items-center gap-1"
                                >
                                    <Truck size={12} /> {reversePickupBusy ? 'Booking...' : 'Shadowfax Pickup'}
                                </button>
                            </div>
                        </div>
                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">Return / RTO Reason</label>
                            <input
                                value={form.reason}
                                onChange={(e) => setForm({ ...form, reason: e.target.value })}
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                            />
                        </div>
                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">Admin Notes</label>
                            <input
                                value={form.admin_return_notes}
                                onChange={(e) => setForm({ ...form, admin_return_notes: e.target.value })}
                                placeholder="Internal verification note"
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                            />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap gap-4">
                            <label className="flex items-center gap-2 text-xs font-semibold text-slate-800">
                                <input
                                    type="checkbox"
                                    checked={Boolean(form.restock_inventory)}
                                    onChange={(e) => setForm({ ...form, restock_inventory: e.target.checked })}
                                />
                                Restock product inventory back to vendor stock
                            </label>
                            <label className="flex items-center gap-2 text-xs font-semibold text-emerald-800">
                                <input
                                    type="checkbox"
                                    checked={Boolean(form.refund_to_wallet)}
                                    onChange={(e) => setForm({ ...form, refund_to_wallet: e.target.checked })}
                                />
                                Instant Refund to Customer Store Wallet
                            </label>
                        </div>
                        <div className="flex gap-2">
                            <button type="button" onClick={() => setTargetVo(null)} className="px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold">
                                Cancel
                            </button>
                            <button type="submit" disabled={busy} className="px-5 py-2 rounded-lg bg-rose-700 text-white text-xs font-semibold hover:bg-rose-800 disabled:opacity-60">
                                {busy ? 'Processing...' : `Confirm ${form.status === 'rto' ? 'RTO' : 'Return'} & Deduct Payout`}
                            </button>
                        </div>
                    </div>
                </form>
            )}

            <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap gap-1.5">
                        {[
                            ['active_returns', 'All Returns & RTO'],
                            ['return_requested', 'Pending Requests'],
                            ['rto', 'Courier RTOs'],
                            ['returned', 'Returned'],
                            ['shipped_eligible', 'Shipped / Delivered (Mark RTO/Return)'],
                        ].map(([k, lbl]) => (
                            <button
                                key={k}
                                type="button"
                                onClick={() => setScope(k)}
                                className={`px-3 py-1.5 rounded-lg text-xs font-semibold ${
                                    scope === k ? 'bg-slate-900 text-white' : 'bg-slate-50 border border-slate-200 text-slate-700 hover:bg-slate-100'
                                }`}
                            >
                                {lbl}
                            </button>
                        ))}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            loadReturns(scope, search);
                        }}
                        className="flex gap-2"
                    >
                        <div className="relative">
                            <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Sub-order #, shop, AWB..."
                                className="pl-8 pr-3 py-1.5 rounded-lg border border-slate-300 text-xs"
                            />
                        </div>
                        <button type="submit" className="px-3.5 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">
                            Search
                        </button>
                    </form>
                </div>

                {selectedIds.length > 0 && (
                    <div className="rounded-lg bg-slate-100 border border-slate-200 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span className="font-bold text-slate-800">{selectedIds.length} sub-order(s) selected</span>
                        <div className="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                disabled={bulkBusy}
                                onClick={() => runBulkAdminReturn('returned', true)}
                                className="rounded bg-rose-700 text-white px-2.5 py-1.5 font-semibold hover:bg-rose-800 disabled:opacity-50"
                            >
                                Approve Return &amp; Restock (-GST)
                            </button>
                            <button
                                type="button"
                                disabled={bulkBusy}
                                onClick={() => runBulkAdminReturn('rto', true)}
                                className="rounded bg-orange-600 text-white px-2.5 py-1.5 font-semibold hover:bg-orange-700 disabled:opacity-50"
                            >
                                Mark RTO &amp; Restock (-GST)
                            </button>
                            <button
                                type="button"
                                disabled={bulkBusy}
                                onClick={() => runBulkAdminReturn('reject_return', false)}
                                className="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                            >
                                Reject Pending Returns
                            </button>
                            <button
                                type="button"
                                onClick={() => setSelectedIds([])}
                                className="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-semibold text-slate-600"
                            >
                                Clear
                            </button>
                        </div>
                    </div>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="bg-slate-50 text-slate-600">
                            <tr>
                                <th className="w-10 p-3 text-center">
                                    <input
                                        type="checkbox"
                                        checked={allVisibleSelected}
                                        onChange={toggleAll}
                                        aria-label="Select all visible return orders"
                                        className="h-4 w-4 accent-slate-900 cursor-pointer"
                                    />
                                </th>
                                <th className="p-3">Sub-Order / Shop</th>
                                <th className="p-3">Customer / Reason</th>
                                <th className="p-3">Courier &amp; AWB</th>
                                <th className="p-3">Fwd + Rev + GST</th>
                                <th className="p-3">Status</th>
                                <th className="p-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {rows.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="p-6 text-center text-slate-500">
                                        No return or RTO orders in this queue.
                                    </td>
                                </tr>
                            ) : (
                                rows.map((vo) => {
                                    const checked = selectedIds.includes(vo.id);
                                    return (
                                    <tr key={vo.id} className={`hover:bg-slate-50/70 ${checked ? 'bg-slate-100/80' : ''}`}>
                                        <td className="w-10 p-3 text-center">
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                onChange={() => toggleRow(vo.id)}
                                                aria-label={`Select ${vo.sub_order_number}`}
                                                className="h-4 w-4 accent-slate-900 cursor-pointer"
                                            />
                                        </td>
                                        <td className="p-3">
                                            <div className="font-mono font-bold text-slate-900">{vo.sub_order_number}</div>
                                            <div className="text-[11px] text-slate-600">{vo.shop?.name} • {vo.order?.order_number}</div>
                                        </td>
                                        <td className="p-3">
                                            <div className="font-semibold text-slate-800">{vo.order?.user?.name || 'Customer'}</div>
                                            <div className="text-[11px] text-slate-500 max-w-[220px] truncate">{vo.return_reason || '—'}</div>
                                        </td>
                                        <td className="p-3 text-[11px]">
                                            <div>{vo.return_courier_name || vo.shipment?.courier_name || 'Standard'}</div>
                                            <div className="font-mono text-slate-500">{vo.return_awb || vo.shipment?.tracking_number || '—'}</div>
                                        </td>
                                        <td className="p-3 text-[11px]">
                                            {Number(vo.return_payout_deduction || 0) > 0 ? (
                                                <div>
                                                    <div className="font-bold text-rose-700">-{formatINR(vo.return_payout_deduction)}</div>
                                                    <div className="text-[10px] text-slate-500">
                                                        Fwd {formatINR(vo.return_forward_shipping)} + Rev {formatINR(vo.return_reverse_shipping)} + GST {formatINR(vo.return_gst_amount)} (SAC {vo.return_gst_sac_code})
                                                    </div>
                                                </div>
                                            ) : (
                                                <span className="text-slate-500">Fwd: {formatINR(vo.shipping_amount || 0)}</span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                                                vo.status === 'rto'
                                                    ? 'bg-orange-100 text-orange-800'
                                                    : vo.status === 'returned'
                                                        ? 'bg-rose-100 text-rose-800'
                                                        : vo.status === 'return_requested'
                                                            ? 'bg-amber-100 text-amber-800'
                                                            : 'bg-slate-100 text-slate-700'
                                            }`}>
                                                {vo.status.replace('_', ' ')}
                                            </span>
                                            {vo.returned_at && <div className="text-[10px] text-slate-400 mt-0.5">{formatIST(vo.returned_at)}</div>}
                                        </td>
                                        <td className="p-3 text-right whitespace-nowrap">
                                            <div className="inline-flex items-center gap-1.5">
                                                {['shipped', 'delivered', 'return_requested'].includes(vo.status) && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => openProcessModal(vo, 'returned')}
                                                            className="rounded bg-rose-700 text-white px-2.5 py-1 text-[10px] font-semibold hover:bg-rose-800"
                                                        >
                                                            Approve Return
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => openProcessModal(vo, 'rto')}
                                                            className="rounded bg-orange-600 text-white px-2.5 py-1 text-[10px] font-semibold hover:bg-orange-700"
                                                        >
                                                            Mark RTO
                                                        </button>
                                                    </>
                                                )}
                                                {vo.status === 'return_requested' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRejectReturn(vo)}
                                                        className="rounded border border-slate-300 px-2 py-1 text-[10px] font-semibold text-slate-700 hover:bg-slate-50"
                                                    >
                                                        Reject
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
