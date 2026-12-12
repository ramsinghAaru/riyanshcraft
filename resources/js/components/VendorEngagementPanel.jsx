import React, { useEffect, useState } from 'react';
import { Eye, Heart, MessageSquare, Send, Star, Store } from 'lucide-react';
import api, { formatIST } from '../api/client';
import EngagementAnalyticsChart from './EngagementAnalyticsChart';
import PngIcon from './PngIcon';

export default function VendorEngagementPanel({ notify }) {
    const [loading, setLoading] = useState(true);
    const [days, setDays] = useState(14);
    const [liveEnabled, setLiveEnabled] = useState(true);
    const [analytics, setAnalytics] = useState({
        summary: {},
        daily_series: [],
        top_products: [],
        reviews: [],
    });
    const [replyDrafts, setReplyDrafts] = useState({});
    const [replyingId, setReplyingId] = useState(null);

    const loadAnalytics = async (silent = false) => {
        if (!silent) setLoading(true);
        try {
            const { data } = await api.get('/vendor/analytics', { params: { days } });
            setAnalytics(data);
        } catch (err) {
            if (!silent) notify?.(err.response?.data?.message || 'Unable to load engagement analytics', 'error');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        loadAnalytics();
    }, [days]);

    useEffect(() => {
        if (!liveEnabled) return undefined;
        const id = setInterval(() => loadAnalytics(true), 15000);
        return () => clearInterval(id);
    }, [liveEnabled, days]);

    const submitReply = async (reviewId) => {
        const text = String(replyDrafts[reviewId] || '').trim();
        if (!text) return;
        setReplyingId(reviewId);
        try {
            const { data } = await api.post(`/vendor/reviews/${reviewId}/reply`, { vendor_reply: text });
            notify?.(data.message);
            await loadAnalytics(true);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Unable to post reply', 'error');
        } finally {
            setReplyingId(null);
        }
    };

    const s = analytics.summary || {};

    return (
        <div className="space-y-6">
            {/* Live Engagement Metrics Cards */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                {[
                    ['Product Views', s.product_views || 0, 'view', 'text-[#10271D]'],
                    ['Shop Views', s.shop_views || 0, 'shops', 'text-[#10271D]'],
                    ['Total Likes', s.total_likes || 0, 'wishlist-active', 'text-[#BA1A1A]'],
                    ['Customer Reviews', s.total_reviews || 0, 'cms', 'text-[#765438]'],
                    ['Average Rating', `${Number(s.avg_rating || 0).toFixed(2)}`, 'star', 'text-amber-700'],
                ].map(([label, val, pngName, color]) => (
                    <div key={label} className="artisanal-card rounded-xl p-4 bg-white space-y-1.5">
                        <div className="flex items-center justify-between text-[10px] font-semibold uppercase tracking-[0.08em] text-[#765438]">
                            <span>{label}</span>
                            <PngIcon name={pngName} size={18} />
                        </div>
                        <div className={`font-serif text-2xl font-bold ${color}`}>{val}</div>
                    </div>
                ))}
            </div>

            {/* Real-Time Multi-Series Graph + Top Products Bars */}
            <EngagementAnalyticsChart
                series={analytics.daily_series || []}
                topProducts={analytics.top_products || []}
                days={days}
                onDaysChange={(d) => setDays(d)}
                liveEnabled={liveEnabled}
                onToggleLive={() => setLiveEnabled((v) => !v)}
                onRefresh={() => loadAnalytics(false)}
                loading={loading}
                title="Live Storefront & Product Views, Likes & Reviews Graph"
                subtitle="Updates automatically in real time as shoppers view, like, and review your handcrafted catalog."
            />

            {/* Vendor Review List & Artisan Replies */}
            <div className="artisanal-card rounded-2xl p-6 bg-white space-y-4">
                <div>
                    <h3 className="font-serif text-xl font-semibold text-[#1B1C1C]">Patron Reviews &amp; Artisan Replies</h3>
                    <p className="text-xs text-[#424844]">Respond directly to customer feedback on your shop and craft listings.</p>
                </div>

                {(analytics.reviews || []).length === 0 ? (
                    <div className="rounded-xl border border-dashed border-[#E9DFD0] p-8 text-center text-xs text-[#424844]">
                        No customer reviews recorded for your storefront yet.
                    </div>
                ) : (
                    <div className="space-y-4">
                        {analytics.reviews.map((rev) => (
                            <div key={rev.id} className="rounded-xl border border-[#EFE9E1] bg-[#FCF9F8] p-4 space-y-2.5">
                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-bold text-[#1B1C1C]">{rev.user?.name || 'Patron'}</span>
                                        <span className="inline-flex items-center gap-1 font-bold text-amber-700">
                                            <Star className="w-3.5 h-3.5 fill-amber-600 text-amber-600" /> {rev.rating}/5
                                        </span>
                                        <span className="px-2 py-0.5 rounded-full bg-white border border-[#E9DFD0] text-[10px] font-semibold text-[#765438]">
                                            {rev.product ? rev.product.name : 'Atelier Storefront'}
                                        </span>
                                        {!rev.is_approved && (
                                            <span className="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold">
                                                Hidden by Admin
                                            </span>
                                        )}
                                    </div>
                                    <span className="text-[11px] text-[#727974]">
                                        {rev.created_at ? formatIST(rev.created_at) : ''}
                                    </span>
                                </div>
                                {rev.title && <div className="text-xs font-bold text-[#1B1C1C]">{rev.title}</div>}
                                <p className="text-xs text-[#424844]">{rev.comment || 'Rating submitted without comment.'}</p>

                                {rev.vendor_reply && (
                                    <div className="rounded-lg bg-white border border-[#E9DFD0] px-3 py-2 text-xs text-[#10271D]">
                                        <strong>Your Reply:</strong> {rev.vendor_reply}
                                    </div>
                                )}

                                <div className="flex flex-col sm:flex-row gap-2 pt-1">
                                    <input
                                        type="text"
                                        value={replyDrafts[rev.id] ?? rev.vendor_reply ?? ''}
                                        onChange={(e) => setReplyDrafts({ ...replyDrafts, [rev.id]: e.target.value })}
                                        placeholder="Write a warm artisan response..."
                                        className="flex-1 rounded-lg border border-[#E9DFD0] bg-white px-3 py-1.5 text-xs"
                                    />
                                    <button
                                        type="button"
                                        disabled={replyingId === rev.id}
                                        onClick={() => submitReply(rev.id)}
                                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-[#10271D] text-white px-4 py-1.5 text-xs font-semibold hover:bg-[#263D32] disabled:opacity-50"
                                    >
                                        <Send className="w-3.5 h-3.5" />
                                        <span>{rev.vendor_reply ? 'Update Reply' : 'Post Reply'}</span>
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
