import React, { useEffect, useState } from 'react';
import { AlertTriangle, Download, RefreshCw, RotateCcw, Search, Truck } from 'lucide-react';
import api, { formatINR, formatIST } from '../../api/client';

export default function VendorReturnsPanel({ notify, onChanged }) {
    const [loading, setLoading] = useState(false);
    const [summary, setSummary] = useState({
        return_requested: 0,
        returned: 0,
        rto: 0,
        total_deductions: 0,
        sac_code: '996511',
        gst_percent: 18,
    });
    const [rows, setRows] = useState([]);
    const [statusFilter, setStatusFilter] = useState('all');
    const [search, setSearch] = useState('');
    const [actionId, setActionId] = useState(null);
    const [selectedIds, setSelectedIds] = useState([]);
    const [bulkBusy, setBulkBusy] = useState(false);

    const loadReturns = async (st = statusFilter, q = search) => {
        setLoading(true);
        try {
            const { data } = await api.get('/vendor/returns', {
                params: {
                    status: st,
                    q: q.trim() || undefined,
                    per_page: 50,
                },
            });
            setSummary(data.summary || {});
            setRows(data.returns?.data || []);
            setSelectedIds([]);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not load returns & RTO orders.', 'error');
        } finally {
            setLoading(false);
        }
    };

    const allVisibleSelected = rows.length > 0 && rows.every((vo) => selectedIds.includes(vo.id));
    const toggleAll = () => setSelectedIds(allVisibleSelected ? [] : rows.map((vo) => vo.id));
    const toggleRow = (id) => setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

    const runBulkReturn = async (targetStatus, restock = true) => {
        if (selectedIds.length === 0) return;
        if (!window.confirm(`Mark ${selectedIds.length} selected order(s) as ${targetStatus.toUpperCase()}? Shipped orders deduct forward + return shipping + GST from payout.`)) {
            return;
        }
        setBulkBusy(true);
        try {
            const { data } = await api.post('/vendor/orders/bulk-action', {
                vendor_order_ids: selectedIds,
                status: targetStatus,
                restock_inventory: restock,
            });
            notify?.(data.message || 'Bulk return update applied!');
            loadReturns(statusFilter, search);
            onChanged?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Bulk return update failed.', 'error');
        } finally {
            setBulkBusy(false);
        }
    };

    useEffect(() => {
        loadReturns(statusFilter, search);
    }, [statusFilter]);

    const handleMarkVendorReturn = async (vo, targetStatus, restock) => {
        setActionId(vo.id);
        try {
            const { data } = await api.patch(`/vendor/orders/${vo.id}/status`, {
                status: targetStatus,
                restock_inventory: restock,
            });
            notify?.(data.message || `Order marked ${targetStatus}!`);
            loadReturns(statusFilter, search);
            onChanged?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not update return status.', 'error');
        } finally {
            setActionId(null);
        }
    };

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Reverse Logistics &amp; Payout Deductions</div>
                    <h2 className="font-serif text-2xl font-bold text-[#10271D] mt-0.5">Returns &amp; RTO Management</h2>
                    <p className="text-xs text-[#6B6259]">
                        Track customer returns and courier RTOs. Shipped orders that return or RTO deduct Forward + Return shipping + {summary.gst_percent || 18}% GST (SAC {summary.sac_code || '996511'}) from your payout balance.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        onClick={async () => {
                            try {
                                const res = await api.get('/vendor/reports/gst-csv', { responseType: 'blob' });
                                const url = URL.createObjectURL(res.data);
                                const a = document.createElement('a');
                                a.href = url;
                                a.download = 'vendor-gst-payout-statement.csv';
                                a.click();
                                URL.revokeObjectURL(url);
                            } catch {
                                notify?.('Could not export GST CSV statement.', 'error');
                            }
                        }}
                        className="px-4 py-2 rounded-xl border border-[#2E4F3E] text-[#2E4F3E] text-xs font-semibold hover:bg-[#FAF6F0] inline-flex items-center gap-1.5"
                    >
                        <Download size={13} /> Export GST / SAC 996511 CSV
                    </button>
                    <button
                        type="button"
                        onClick={() => loadReturns(statusFilter, search)}
                        className="px-4 py-2 rounded-xl border border-[#D9CBB8] text-xs font-semibold hover:bg-[#FCF9F8] inline-flex items-center gap-1.5"
                    >
                        <RefreshCw size={13} className={loading ? 'animate-spin' : ''} /> Refresh
                    </button>
                </div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div className="rounded-2xl border border-amber-200 bg-amber-50 p-4">
                    <div className="text-xs text-amber-900">Return Requests</div>
                    <div className="mt-1 font-serif text-2xl font-bold text-amber-800">{summary.return_requested || 0}</div>
                </div>
                <div className="rounded-2xl border border-rose-200 bg-rose-50 p-4">
                    <div className="text-xs text-rose-900">Completed Returns</div>
                    <div className="mt-1 font-serif text-2xl font-bold text-rose-800">{summary.returned || 0}</div>
                </div>
                <div className="rounded-2xl border border-orange-200 bg-orange-50 p-4">
                    <div className="text-xs text-orange-900">Courier RTOs</div>
                    <div className="mt-1 font-serif text-2xl font-bold text-orange-800">{summary.rto || 0}</div>
                </div>
                <div className="rounded-2xl border border-rose-300 bg-rose-50 p-4">
                    <div className="text-xs text-rose-900">Payout Minus (Ship + GST)</div>
                    <div className="mt-1 font-serif text-2xl font-bold text-rose-700">-{formatINR(summary.total_deductions || 0)}</div>
                </div>
            </div>

            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap gap-2">
                        {[
                            ['all', 'All Returns & RTO'],
                            ['return_requested', 'Return Requested'],
                            ['returned', 'Returned'],
                            ['rto', 'Courier RTO'],
                            ['shipped_eligible', 'Shipped / Delivered Orders'],
                        ].map(([k, lbl]) => (
                            <button
                                key={k}
                                type="button"
                                onClick={() => setStatusFilter(k)}
                                className={`px-3.5 py-1.5 rounded-full text-xs font-semibold border transition ${
                                    statusFilter === k
                                        ? 'bg-[#10271D] text-white border-[#10271D]'
                                        : 'bg-[#FCF9F8] text-[#3F3A35] border-[#E6DDD0] hover:border-[#765438]'
                                }`}
                            >
                                {lbl}
                            </button>
                        ))}
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            loadReturns(statusFilter, search);
                        }}
                        className="flex gap-2"
                    >
                        <div className="relative">
                            <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-[#727974]" />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Sub-order #, AWB, reason..."
                                className="pl-8 pr-3 py-1.5 rounded-xl border border-[#D9CBB8] text-xs"
                            />
                        </div>
                        <button type="submit" className="px-3.5 py-1.5 rounded-xl bg-[#10271D] text-white text-xs font-semibold">
                            Search
                        </button>
                    </form>
                </div>

                {selectedIds.length > 0 && false && <div />}

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="bg-[#FAF6F0] text-[#5C4D40]">
                            <tr>
                                <th className="p-3">Sub-Order / Main #</th>
                                <th className="p-3">Type &amp; Reason</th>
                                <th className="p-3">Forward + Return</th>
                                <th className="p-3">GST (SAC Code)</th>
                                <th className="p-3">Payout Minus</th>
                                <th className="p-3">Status</th>
                                <th className="p-3 text-right">Settlement</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[#F3ECE1]">
                            {rows.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="p-6 text-center text-[#6B6259]">
                                        No return or RTO orders found.
                                    </td>
                                </tr>
                            ) : (
                                rows.map((vo) => (
                                    <tr key={vo.id} className="hover:bg-[#FCF9F8]">
                                        <td className="p-3">
                                            <div className="font-mono font-bold text-[#10271D]">{vo.sub_order_number}</div>
                                            <div className="text-[11px] text-[#6B6259]">Order: {vo.order?.order_number}</div>
                                            {vo.return_awb && <div className="text-[10px] font-mono text-[#765438]">Rev AWB: {vo.return_awb}</div>}
                                        </td>
                                        <td className="p-3">
                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                                                vo.status === 'rto' || vo.return_type === 'rto'
                                                    ? 'bg-orange-100 text-orange-800'
                                                    : 'bg-rose-100 text-rose-800'
                                            }`}>
                                                {vo.return_type === 'rto' || vo.status === 'rto' ? 'Courier RTO' : 'Customer Return'}
                                            </span>
                                            <div className="text-[11px] text-[#424844] mt-1 max-w-[220px] truncate">{vo.return_reason || '—'}</div>
                                        </td>
                                        <td className="p-3 text-[11px]">
                                            <div>Fwd: {formatINR(vo.return_forward_shipping || 0)}</div>
                                            <div>Rev: {formatINR(vo.return_reverse_shipping || 0)}</div>
                                        </td>
                                        <td className="p-3 text-[11px]">
                                            <div>SAC {vo.return_gst_sac_code || summary.sac_code} ({vo.return_gst_percent || 0}%)</div>
                                            <div className="font-semibold">{formatINR(vo.return_gst_amount || 0)}</div>
                                        </td>
                                        <td className="p-3 font-bold text-rose-700">
                                            {Number(vo.return_payout_deduction || 0) > 0 ? `-${formatINR(vo.return_payout_deduction)}` : '₹0.00'}
                                        </td>
                                        <td className="p-3">
                                            <span className="px-2 py-0.5 rounded-full bg-[#FAF6F0] border border-[#D9CBB8] text-[10px] font-bold uppercase">
                                                {vo.status.replace('_', ' ')}
                                            </span>
                                            {vo.returned_at && <div className="text-[10px] text-[#6B6259] mt-0.5">{formatIST(vo.returned_at)}</div>}
                                        </td>
                                        <td className="p-3 text-right whitespace-nowrap">
                                            <span className="text-[11px] text-[#6B6259]">
                                                {vo.restock_inventory ? 'Restocked (Admin)' : 'Admin Managed'}
                                            </span>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
