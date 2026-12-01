import React, { useEffect, useState } from 'react';
import { AlertTriangle, CheckCircle2, Layers, Package, RefreshCw, Save, Search } from 'lucide-react';
import api, { formatINR } from '../../api/client';

export default function VendorInventoryPanel({ notify }) {
    const [loading, setLoading] = useState(false);
    const [summary, setSummary] = useState({ total_skus: 0, in_stock: 0, low_stock: 0, out_of_stock: 0, total_units: 0 });
    const [rows, setRows] = useState([]);
    const [filter, setFilter] = useState('all');
    const [search, setSearch] = useState('');
    const [draftStocks, setDraftStocks] = useState({});
    const [savingId, setSavingId] = useState(null);
    const [selectedIds, setSelectedIds] = useState([]);
    const [bulkStockInput, setBulkStockInput] = useState('10');
    const [bulkBusy, setBulkBusy] = useState(false);

    const loadInventory = async (stockFilter = filter, q = search) => {
        setLoading(true);
        try {
            const { data } = await api.get('/vendor/inventory', {
                params: {
                    stock_filter: stockFilter,
                    q: q.trim() || undefined,
                    per_page: 50,
                },
            });
            setSummary(data.summary || {});
            const list = data.inventory?.data || [];
            setRows(list);
            setSelectedIds([]);
            const nextDrafts = {};
            list.forEach((p) => {
                nextDrafts[p.id] = String(p.stock_quantity ?? 0);
            });
            setDraftStocks(nextDrafts);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not load inventory.', 'error');
        } finally {
            setLoading(false);
        }
    };

    const allVisibleSelected = rows.length > 0 && rows.every((p) => selectedIds.includes(p.id));
    const toggleAll = () => setSelectedIds(allVisibleSelected ? [] : rows.map((p) => p.id));
    const toggleRow = (id) => setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

    const runBulkInventoryAction = async (action, stockQuantity = null) => {
        if (selectedIds.length === 0) return;
        setBulkBusy(true);
        try {
            const payload = { product_ids: selectedIds, action };
            if (action === 'set_stock') {
                const qty = Number(stockQuantity);
                if (!Number.isInteger(qty) || qty < 0) {
                    notify?.('Bulk stock quantity must be a whole number (0 or greater).', 'error');
                    setBulkBusy(false);
                    return;
                }
                payload.stock_quantity = qty;
            }
            const { data } = await api.post('/vendor/products/bulk-action', payload);
            notify?.(data.message || 'Bulk inventory update applied!');
            loadInventory(filter, search);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Bulk inventory action failed.', 'error');
        } finally {
            setBulkBusy(false);
        }
    };

    useEffect(() => {
        loadInventory(filter, search);
    }, [filter]);

    const handleSaveStock = async (product) => {
        const qty = Number(draftStocks[product.id] ?? product.stock_quantity ?? 0);
        if (!Number.isInteger(qty) || qty < 0) {
            notify?.('Stock quantity must be a whole number (0 or greater).', 'error');
            return;
        }
        setSavingId(product.id);
        try {
            const { data } = await api.patch(`/vendor/inventory/${product.id}`, {
                stock_quantity: qty,
            });
            notify?.(data.message || 'Stock updated!');
            loadInventory(filter, search);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not update stock.', 'error');
        } finally {
            setSavingId(null);
        }
    };

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Studio Stockroom</div>
                    <h2 className="font-serif text-2xl font-bold text-[#10271D] mt-0.5">Inventory Management</h2>
                    <p className="text-xs text-[#6B6259]">
                        Monitor live stock levels across SKUs, spot low-stock items early, and replenish or mark Out of Stock instantly.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => loadInventory(filter, search)}
                    className="px-4 py-2 rounded-xl border border-[#D9CBB8] text-xs font-semibold hover:bg-[#FCF9F8] inline-flex items-center gap-1.5"
                >
                    <RefreshCw size={13} className={loading ? 'animate-spin' : ''} /> Refresh
                </button>
            </div>

            {/* KPI Summary Cards */}
            <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                {[
                    ['Total SKUs', summary.total_skus || 0, Layers, 'bg-white border-[#E6DDD0] text-[#10271D]'],
                    ['Total Units', summary.total_units || 0, Package, 'bg-white border-[#E6DDD0] text-[#765438]'],
                    ['Healthy (>5)', summary.in_stock || 0, CheckCircle2, 'bg-emerald-50 border-emerald-200 text-emerald-800'],
                    ['Low Stock (1–5)', summary.low_stock || 0, AlertTriangle, 'bg-amber-50 border-amber-200 text-amber-800'],
                    ['Out of Stock (0)', summary.out_of_stock || 0, AlertTriangle, 'bg-rose-50 border-rose-200 text-rose-800'],
                ].map(([label, val, Icon, cls]) => (
                    <div key={label} className={`rounded-2xl border p-4 ${cls}`}>
                        <div className="flex items-center justify-between text-xs opacity-80">
                            <span>{label}</span>
                            <Icon size={15} />
                        </div>
                        <div className="mt-1.5 font-serif text-2xl font-bold">{val}</div>
                    </div>
                ))}
            </div>

            {/* Filters & Search */}
            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap gap-2">
                        {[
                            ['all', 'All Products'],
                            ['in_stock', 'In Stock'],
                            ['low_stock', 'Low Stock (1–5)'],
                            ['out_of_stock', 'Out of Stock (0)'],
                        ].map(([k, lbl]) => (
                            <button
                                key={k}
                                type="button"
                                onClick={() => setFilter(k)}
                                className={`px-3.5 py-1.5 rounded-full text-xs font-semibold border transition ${
                                    filter === k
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
                            loadInventory(filter, search);
                        }}
                        className="flex gap-2"
                    >
                        <div className="relative">
                            <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-[#727974]" />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search SKU or title..."
                                className="pl-8 pr-3 py-1.5 rounded-xl border border-[#D9CBB8] text-xs"
                            />
                        </div>
                        <button type="submit" className="px-3.5 py-1.5 rounded-xl bg-[#10271D] text-white text-xs font-semibold">
                            Search
                        </button>
                    </form>
                </div>

                {selectedIds.length > 0 && (
                    <div className="rounded-xl bg-[#F4ECE1] border border-[#E6DDD0] px-4 py-2.5 flex flex-wrap items-center justify-between gap-2.5 text-xs">
                        <span className="font-bold text-[#10271D]">{selectedIds.length} product(s) selected</span>
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="inline-flex items-center gap-1.5">
                                <input
                                    type="number"
                                    min={0}
                                    value={bulkStockInput}
                                    onChange={(e) => setBulkStockInput(e.target.value)}
                                    className="w-20 rounded-lg border border-[#D9CBB8] bg-white px-2.5 py-1 text-xs font-mono font-bold"
                                    aria-label="Bulk stock quantity"
                                />
                                <button
                                    type="button"
                                    disabled={bulkBusy}
                                    onClick={() => runBulkInventoryAction('set_stock', bulkStockInput)}
                                    className="rounded-lg bg-[#10271D] text-white px-3 py-1.5 font-semibold hover:bg-[#2E4F3E] disabled:opacity-50"
                                >
                                    Set Stock
                                </button>
                            </div>
                            <button
                                type="button"
                                disabled={bulkBusy}
                                onClick={() => runBulkInventoryAction('set_stock', 0)}
                                className="rounded-lg bg-rose-700 text-white px-2.5 py-1.5 font-semibold hover:bg-rose-800 disabled:opacity-50"
                            >
                                Set 0 (Out of Stock)
                            </button>
                            <button
                                type="button"
                                disabled={bulkBusy}
                                onClick={() => runBulkInventoryAction('pause')}
                                className="rounded-lg bg-amber-600 text-white px-2.5 py-1.5 font-semibold hover:bg-amber-700 disabled:opacity-50"
                            >
                                Pause Sale
                            </button>
                            <button
                                type="button"
                                disabled={bulkBusy}
                                onClick={() => runBulkInventoryAction('resume')}
                                className="rounded-lg bg-emerald-600 text-white px-2.5 py-1.5 font-semibold hover:bg-emerald-700 disabled:opacity-50"
                            >
                                Resume Sale
                            </button>
                            <button
                                type="button"
                                onClick={() => setSelectedIds([])}
                                className="rounded-lg border border-[#D9CBB8] bg-white px-2.5 py-1.5 font-semibold text-[#5C4D40]"
                            >
                                Clear
                            </button>
                        </div>
                    </div>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="bg-[#FAF6F0] text-[#5C4D40]">
                            <tr>
                                <th className="w-10 p-3 text-center">
                                    <input
                                        type="checkbox"
                                        checked={allVisibleSelected}
                                        onChange={toggleAll}
                                        aria-label="Select all visible inventory products"
                                        className="h-4 w-4 accent-[#10271D] cursor-pointer"
                                    />
                                </th>
                                <th className="p-3">Product &amp; SKU</th>
                                <th className="p-3">Category</th>
                                <th className="p-3">Website Price</th>
                                <th className="p-3">Listing Status</th>
                                <th className="p-3">Stock Quantity</th>
                                <th className="p-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[#F3ECE1]">
                            {rows.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="p-6 text-center text-[#6B6259]">
                                        No products match this inventory filter.
                                    </td>
                                </tr>
                            ) : (
                                rows.map((p) => {
                                    const qty = Number(p.stock_quantity || 0);
                                    const checked = selectedIds.includes(p.id);
                                    return (
                                        <tr key={p.id} className={`hover:bg-[#FCF9F8] ${checked ? 'bg-[#F4ECE1]/60' : ''}`}>
                                            <td className="w-10 p-3 text-center">
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    onChange={() => toggleRow(p.id)}
                                                    aria-label={`Select ${p.name}`}
                                                    className="h-4 w-4 accent-[#10271D] cursor-pointer"
                                                />
                                            </td>
                                            <td className="p-3">
                                                <div className="flex items-center gap-2.5">
                                                    <img
                                                        src={p.images?.[0]?.image_path || '/images/craft-placeholder.svg'}
                                                        alt=""
                                                        className="w-10 h-10 rounded-lg object-cover border border-[#E6DDD0]"
                                                    />
                                                    <div>
                                                        <div className="font-bold text-[#10271D]">{p.name}</div>
                                                        <div className="font-mono text-[11px] text-[#765438]">{p.sku}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="p-3 text-[#5C4D40]">{p.category?.name || '—'}</td>
                                            <td className="p-3 font-semibold text-[#10271D]">
                                                {formatINR(p.website_sale_price ?? p.sale_price ?? p.regular_price)}
                                            </td>
                                            <td className="p-3">
                                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                                                    qty <= 0
                                                        ? 'bg-rose-100 text-rose-800'
                                                        : qty <= 5
                                                            ? 'bg-amber-100 text-amber-800'
                                                            : 'bg-emerald-100 text-emerald-800'
                                                }`}>
                                                    {qty <= 0 ? 'Out of Stock' : qty <= 5 ? `Low (${qty})` : p.status}
                                                </span>
                                            </td>
                                            <td className="p-3">
                                                <input
                                                    type="number"
                                                    min={0}
                                                    value={draftStocks[p.id] ?? ''}
                                                    onChange={(e) => setDraftStocks({ ...draftStocks, [p.id]: e.target.value })}
                                                    className="w-24 rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs font-mono font-bold"
                                                />
                                            </td>
                                            <td className="p-3 text-right">
                                                <button
                                                    type="button"
                                                    disabled={savingId === p.id}
                                                    onClick={() => handleSaveStock(p)}
                                                    className="inline-flex items-center gap-1 rounded-full bg-[#10271D] text-white px-3.5 py-1.5 text-[11px] font-semibold hover:bg-[#2E4F3E] disabled:opacity-60"
                                                >
                                                    <Save size={12} /> {savingId === p.id ? 'Saving...' : 'Save Stock'}
                                                </button>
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
