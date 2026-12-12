import React, { useEffect, useState } from 'react';
import { CheckCircle2, Eye, EyeOff, Heart, MessageSquare, Search, Star, Store, Trash2 } from 'lucide-react';
import api, { formatIST } from '../api/client';
import EngagementAnalyticsChart from './EngagementAnalyticsChart';
import PngIcon from './PngIcon';

export default function AdminReviewsPanel({ notify, onModerationChange }) {
    const [loading, setLoading] = useState(true);
    const [days, setDays] = useState(14);
    const [liveEnabled, setLiveEnabled] = useState(true);
    const [statusFilter, setStatusFilter] = useState('all'); // 'all' | 'approved' | 'hidden'
    const [typeFilter, setTypeFilter] = useState('all'); // 'all' | 'product' | 'shop'
    const [searchText, setSearchText] = useState('');
    const [page, setPage] = useState(1);

    const [payload, setPayload] = useState({
        reviews: { data: [], current_page: 1, last_page: 1, total: 0 },
        summary: {},
        daily_series: [],
        top_products: [],
        top_shops: [],
    });

    const loadData = async (silent = false) => {
        if (!silent) setLoading(true);
        try {
            const { data } = await api.get('/admin/reviews', {
                params: {
                    days,
                    status: statusFilter,
                    type: typeFilter,
                    page,
                    ...(searchText.trim() ? { q: searchText.trim() } : {}),
                },
            });
            setPayload(data);
        } catch (err) {
            if (!silent) notify?.(err.response?.data?.message || 'Unable to load engagement & reviews', 'error');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        loadData();
    }, [days, statusFilter, typeFilter, page]);

    useEffect(() => {
        if (!liveEnabled) return undefined;
        const id = setInterval(() => loadData(true), 15000);
        return () => clearInterval(id);
    }, [liveEnabled, days, statusFilter, typeFilter, page, searchText]);

    const moderate = async (reviewId, isApproved) => {
        try {
            const { data } = await api.post(`/admin/reviews/${reviewId}/moderate`, { is_approved: isApproved });
            notify?.(data.message);
            await loadData(true);
            onModerationChange?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Moderation failed', 'error');
        }
    };

    const removeReview = async (reviewId) => {
        try {
            const { data } = await api.delete(`/admin/reviews/${reviewId}`);
            notify?.(data.message);
            await loadData(true);
            onModerationChange?.();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Delete failed', 'error');
        }
    };

    const s = payload.summary || {};
    const reviewsList = payload.reviews?.data || [];

    return (
        <div className="space-y-6">
            {/* Summary Engagement KPI Strip */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5">
                {[
                    ['Product Views', s.total_product_views || 0, 'text-[#10271D]', Eye],
                    ['Shop Views', s.total_shop_views || 0, 'text-[#10271D]', Store],
                    ['Product Likes', s.total_product_likes || 0, 'text-[#BA1A1A]', Heart],
                    ['Shop Likes', s.total_shop_likes || 0, 'text-[#BA1A1A]', Heart],
                    ['Total Reviews', s.total_reviews || 0, 'text-[#765438]', MessageSquare],
                    ['Hidden Reviews', s.hidden_reviews || 0, 'text-rose-700', EyeOff],
                ].map(([label, val, color, Icon]) => (
                    <div key={label} className="artisanal-card rounded-xl p-4 bg-white space-y-1.5">
                        <div className="flex items-center justify-between text-[10px] font-semibold uppercase tracking-[0.08em] text-[#765438]">
                            <span>{label}</span>
                            <Icon className={`w-4 h-4 ${color}`} />
                        </div>
                        <div className={`font-serif text-2xl font-bold ${color}`}>{val}</div>
                    </div>
                ))}
            </div>

            {/* Real-Time Platform Graph */}
            <EngagementAnalyticsChart
                series={payload.daily_series || []}
                topProducts={payload.top_products || []}
                days={days}
                onDaysChange={(d) => setDays(d)}
                liveEnabled={liveEnabled}
                onToggleLive={() => setLiveEnabled((v) => !v)}
                onRefresh={() => loadData(false)}
                loading={loading}
                title="Marketplace Real-Time Views, Likes & Reviews"
                subtitle="Live customer engagement flow across all vendor shops and handcrafted products."
            />

            {/* Top Engaged Shops Leaderboard */}
            {(payload.top_shops || []).length > 0 && (
                <div className="artisanal-card rounded-2xl p-5 bg-white space-y-3">
                    <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">Vendor Storefront Engagement Leaderboard</h3>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        {payload.top_shops.map((shop) => (
                            <div key={shop.id} className="rounded-xl border border-[#EFE9E1] bg-[#FCF9F8] p-3.5 space-y-1.5 text-xs">
                                <div className="font-semibold text-[#1B1C1C] truncate">{shop.name}</div>
                                <div className="text-[11px] text-[#765438]">{shop.city || 'India'}</div>
                                <div className="flex items-center justify-between pt-1.5 border-t border-[#EFE9E1] font-semibold">
                                    <span className="text-[#10271D] inline-flex items-center gap-1"><PngIcon name="view" size={14} /> {shop.views_count || 0}</span>
                                    <span className="text-[#BA1A1A] inline-flex items-center gap-1"><PngIcon name="like" size={14} /> {shop.likes_count || 0}</span>
                                    <span className="text-amber-700 inline-flex items-center gap-1"><PngIcon name="star" size={14} /> {Number(shop.rating_avg || 0).toFixed(1)} ({shop.rating_count || 0})</span>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* Admin Review Moderation Queue */}
            <div className="artisanal-card rounded-2xl p-5 bg-white space-y-4">
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div>
                        <h3 className="font-serif text-xl font-semibold text-[#1B1C1C]">Product &amp; Vendor Review Moderation</h3>
                        <p className="text-xs text-[#424844]">Approve, hide, or delete customer reviews. Product &amp; Vendor star ratings update immediately.</p>
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            setPage(1);
                            loadData();
                        }}
                        className="flex flex-wrap items-center gap-2"
                    >
                        <select
                            value={statusFilter}
                            onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }}
                            className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-1.5 text-xs font-semibold"
                        >
                            <option value="all">All Status</option>
                            <option value="approved">Approved Only</option>
                            <option value="hidden">Hidden Only</option>
                        </select>
                        <select
                            value={typeFilter}
                            onChange={(e) => { setTypeFilter(e.target.value); setPage(1); }}
                            className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-1.5 text-xs font-semibold"
                        >
                            <option value="all">Product &amp; Vendor Reviews</option>
                            <option value="product">Product Reviews Only</option>
                            <option value="shop">Vendor Shop Reviews Only</option>
                        </select>
                        <div className="relative">
                            <Search className="w-3.5 h-3.5 text-[#727974] absolute left-2.5 top-2" />
                            <input
                                type="text"
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder="Search user, product, comment..."
                                className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] pl-8 pr-3 py-1.5 text-xs w-52"
                            />
                        </div>
                        <button type="submit" className="rounded-lg bg-[#10271D] text-white px-3 py-1.5 text-xs font-semibold">
                            Filter
                        </button>
                    </form>
                </div>

                {reviewsList.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-[#E9DFD0] p-8 text-center text-xs text-[#424844]">
                        No customer reviews match the current filter.
                    </div>
                ) : (
                    <div className="space-y-3">
                        {reviewsList.map((rev) => (
                            <div key={rev.id} className="rounded-xl border border-[#EFE9E1] bg-[#FCF9F8] p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                                <div className="space-y-1.5 min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2 text-xs">
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${rev.is_approved ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}`}>
                                            {rev.is_approved ? 'Live / Approved' : 'Hidden'}
                                        </span>
                                        <span className="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#EFE9E1] text-[#765438]">
                                            {rev.product ? 'Product Review' : 'Vendor Shop Review'}
                                        </span>
                                        <span className="inline-flex items-center gap-1 font-bold text-amber-700">
                                            <Star className="w-3.5 h-3.5 fill-amber-600 text-amber-600" /> {rev.rating}/5
                                        </span>
                                        {rev.is_verified_purchase && (
                                            <span className="text-[10px] font-semibold text-emerald-700">✓ Verified Order</span>
                                        )}
                                        <span className="text-[11px] text-[#727974]">
                                            {rev.created_at ? formatIST(rev.created_at) : ''}
                                        </span>
                                    </div>
                                    <div className="text-xs font-semibold text-[#1B1C1C]">
                                        {rev.user?.name || 'Customer'} ({rev.user?.email || '—'}) •{' '}
                                        <span className="text-[#10271D]">
                                            {rev.product ? `Product: ${rev.product.name}` : `Shop: ${rev.shop?.name || 'Atelier'}`}
                                        </span>
                                        {rev.shop && rev.product && (
                                            <span className="text-[#765438]"> ({rev.shop.name})</span>
                                        )}
                                    </div>
                                    {rev.title && <div className="text-xs font-bold text-[#1B1C1C]">{rev.title}</div>}
                                    <p className="text-xs text-[#424844]">{rev.comment || 'Rating only (no comment).'}</p>
                                    {rev.vendor_reply && (
                                        <div className="text-[11px] text-[#10271D] bg-white border-l-2 border-[#10271D] pl-2.5 py-1 rounded-r">
                                            <strong>Vendor Reply:</strong> {rev.vendor_reply}
                                        </div>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center gap-2 shrink-0">
                                    {rev.is_approved ? (
                                        <button
                                            type="button"
                                            onClick={() => moderate(rev.id, false)}
                                            className="inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 px-3 py-1.5 text-xs font-semibold hover:bg-amber-100"
                                        >
                                            <EyeOff className="w-3.5 h-3.5" /> Hide
                                        </button>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => moderate(rev.id, true)}
                                            className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-emerald-700"
                                        >
                                            <CheckCircle2 className="w-3.5 h-3.5" /> Approve
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => removeReview(rev.id)}
                                        className="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 text-rose-700 px-3 py-1.5 text-xs font-semibold hover:bg-rose-100"
                                    >
                                        <Trash2 className="w-3.5 h-3.5" /> Delete
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {payload.reviews?.last_page > 1 && (
                    <div className="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            disabled={page <= 1}
                            onClick={() => setPage((p) => Math.max(1, p - 1))}
                            className="rounded border border-[#E9DFD0] px-3 py-1 text-xs font-semibold disabled:opacity-40"
                        >
                            Prev
                        </button>
                        <span className="text-xs text-[#424844]">Page {payload.reviews.current_page} / {payload.reviews.last_page}</span>
                        <button
                            type="button"
                            disabled={page >= payload.reviews.last_page}
                            onClick={() => setPage((p) => p + 1)}
                            className="rounded border border-[#E9DFD0] px-3 py-1 text-xs font-semibold disabled:opacity-40"
                        >
                            Next
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
