import React, { useMemo, useState } from 'react';
import { Activity, Eye, Heart, RefreshCw, Star } from 'lucide-react';
import PngIcon from './PngIcon';

/**
 * Interactive real-time SVG chart & product engagement bars for Views, Likes, and Reviews.
 */
export default function EngagementAnalyticsChart({
    series = [],
    topProducts = [],
    days = 14,
    onDaysChange,
    liveEnabled = true,
    onToggleLive,
    onRefresh,
    loading = false,
    title = 'Real-Time Views, Likes & Reviews Analytics',
    subtitle = 'Live customer interaction stream across views, wishlist likes, and verified ratings.',
}) {
    const [chartType, setChartType] = useState('line'); // 'line' | 'bar'
    const [hoverIdx, setHoverIdx] = useState(null);
    const [visibleSeries, setVisibleSeries] = useState({
        views: true,
        likes: true,
        reviews: true,
    });

    const toggleSeries = (key) => {
        setVisibleSeries((prev) => {
            const next = { ...prev, [key]: !prev[key] };
            if (!next.views && !next.likes && !next.reviews) return prev;
            return next;
        });
    };

    const safeSeries = Array.isArray(series) ? series : [];

    const maxVal = useMemo(() => {
        let m = 4;
        for (const pt of safeSeries) {
            if (visibleSeries.views) m = Math.max(m, Number(pt.views || 0));
            if (visibleSeries.likes) m = Math.max(m, Number(pt.likes || 0));
            if (visibleSeries.reviews) m = Math.max(m, Number(pt.reviews || 0));
        }
        return m;
    }, [safeSeries, visibleSeries]);

    const totals = useMemo(() => {
        return safeSeries.reduce(
            (acc, pt) => ({
                views: acc.views + Number(pt.views || 0),
                likes: acc.likes + Number(pt.likes || 0),
                reviews: acc.reviews + Number(pt.reviews || 0),
            }),
            { views: 0, likes: 0, reviews: 0 }
        );
    }, [safeSeries]);

    const W = 720;
    const H = 220;
    const padL = 38;
    const padR = 16;
    const padT = 18;
    const padB = 34;
    const innerW = W - padL - padR;
    const innerH = H - padT - padB;

    const xFor = (i) => {
        if (safeSeries.length <= 1) return padL + innerW / 2;
        return padL + (i / (safeSeries.length - 1)) * innerW;
    };
    const yFor = (val) => padT + innerH - (Math.min(val, maxVal) / maxVal) * innerH;

    const buildPath = (key) =>
        safeSeries
            .map((pt, i) => `${i === 0 ? 'M' : 'L'} ${xFor(i).toFixed(1)} ${yFor(Number(pt[key] || 0)).toFixed(1)}`)
            .join(' ');

    const buildAreaPath = (key) => {
        if (safeSeries.length === 0) return '';
        const line = buildPath(key);
        const lastX = xFor(safeSeries.length - 1).toFixed(1);
        const firstX = xFor(0).toFixed(1);
        const baseY = (padT + innerH).toFixed(1);
        return `${line} L ${lastX} ${baseY} L ${firstX} ${baseY} Z`;
    };

    const hovered = hoverIdx !== null && safeSeries[hoverIdx] ? safeSeries[hoverIdx] : null;
    const maxProductMetric = useMemo(() => {
        let m = 1;
        for (const p of topProducts) {
            m = Math.max(m, Number(p.views_count || 0), Number(p.likes_count || 0), Number(p.rating_count || 0));
        }
        return m;
    }, [topProducts]);

    return (
        <div className="artisanal-card rounded-2xl p-5 sm:p-6 bg-white space-y-5">
            {/* Top Header & Live Stream Controls */}
            <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <div className="flex items-center gap-2">
                        <h3 className="font-serif text-xl font-semibold text-[#1B1C1C]">{title}</h3>
                        {liveEnabled && (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 text-emerald-800 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider">
                                <span className="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-ping" />
                                Live 15s
                            </span>
                        )}
                    </div>
                    <p className="text-xs text-[#424844] mt-0.5">{subtitle}</p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {onDaysChange && (
                        <div className="inline-flex rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] p-0.5 text-xs">
                            {[7, 14, 30].map((d) => (
                                <button
                                    key={d}
                                    type="button"
                                    onClick={() => onDaysChange(d)}
                                    className={`px-2.5 py-1 rounded font-semibold transition ${
                                        days === d ? 'bg-[#10271D] text-white' : 'text-[#424844] hover:text-[#10271D]'
                                    }`}
                                >
                                    {d}D
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="inline-flex rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] p-0.5 text-xs">
                        {[
                            ['line', 'Line'],
                            ['bar', 'Bar'],
                        ].map(([mode, label]) => (
                            <button
                                key={mode}
                                type="button"
                                onClick={() => setChartType(mode)}
                                className={`px-2.5 py-1 rounded font-semibold transition ${
                                    chartType === mode ? 'bg-[#765438] text-white' : 'text-[#424844] hover:text-[#10271D]'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    {onToggleLive && (
                        <button
                            type="button"
                            onClick={onToggleLive}
                            className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition ${
                                liveEnabled
                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                    : 'border-[#E9DFD0] bg-white text-[#424844]'
                            }`}
                        >
                            <Activity className="w-3.5 h-3.5" />
                            <span>{liveEnabled ? 'Auto-Sync On' : 'Auto-Sync Off'}</span>
                        </button>
                    )}

                    {onRefresh && (
                        <button
                            type="button"
                            onClick={onRefresh}
                            disabled={loading}
                            className="inline-flex items-center gap-1 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-2.5 py-1.5 text-xs font-semibold text-[#10271D] hover:bg-[#EFE9E1] disabled:opacity-50"
                        >
                            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
                            <span>Refresh</span>
                        </button>
                    )}
                </div>
            </div>

            {/* Interactive Series Toggles + Window Totals */}
            <div className="flex flex-wrap items-center justify-between gap-3 border-y border-[#F0EDED] py-2.5 text-xs">
                <div className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={() => toggleSeries('views')}
                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-semibold border transition ${
                            visibleSeries.views
                                ? 'bg-[#10271D] text-white border-[#10271D]'
                                : 'bg-white text-[#727974] border-[#E9DFD0]'
                        }`}
                    >
                        <PngIcon name="view" size={14} />
                        <span>Views ({totals.views})</span>
                    </button>
                    <button
                        type="button"
                        onClick={() => toggleSeries('likes')}
                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-semibold border transition ${
                            visibleSeries.likes
                                ? 'bg-[#BA1A1A] text-white border-[#BA1A1A]'
                                : 'bg-white text-[#727974] border-[#E9DFD0]'
                        }`}
                    >
                        <PngIcon name="wishlist-active" size={14} />
                        <span>Likes ({totals.likes})</span>
                    </button>
                    <button
                        type="button"
                        onClick={() => toggleSeries('reviews')}
                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-semibold border transition ${
                            visibleSeries.reviews
                                ? 'bg-[#D97706] text-white border-[#D97706]'
                                : 'bg-white text-[#727974] border-[#E9DFD0]'
                        }`}
                    >
                        <PngIcon name="star" size={14} />
                        <span>Reviews ({totals.reviews})</span>
                    </button>
                </div>

                {hovered && (
                    <div className="flex items-center gap-3 font-semibold text-[#1B1C1C] bg-[#FAF6F0] px-3 py-1 rounded-lg border border-[#E9DFD0]">
                        <span className="text-[#765438]">{hovered.label}:</span>
                        <span className="text-[#10271D]">{hovered.views} Views</span>
                        <span className="text-[#BA1A1A]">{hovered.likes} Likes</span>
                        <span className="text-[#D97706]">{hovered.reviews} Reviews</span>
                    </div>
                )}
            </div>

            {/* Responsive Multi-Series SVG Graph */}
            <div className="w-full overflow-x-auto">
                <div className="min-w-[520px]">
                    <svg
                        viewBox={`0 0 ${W} ${H}`}
                        className="w-full h-56 select-none"
                        onMouseLeave={() => setHoverIdx(null)}
                    >
                        <defs>
                            <linearGradient id="rlViewsGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor="#10271D" stopOpacity="0.22" />
                                <stop offset="100%" stopColor="#10271D" stopOpacity="0.01" />
                            </linearGradient>
                            <linearGradient id="rlLikesGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor="#BA1A1A" stopOpacity="0.18" />
                                <stop offset="100%" stopColor="#BA1A1A" stopOpacity="0.01" />
                            </linearGradient>
                        </defs>

                        {/* Horizontal Grid Lines + Y-Axis Labels */}
                        {[0, 0.25, 0.5, 0.75, 1].map((t) => {
                            const y = padT + innerH * (1 - t);
                            const v = Math.round(maxVal * t);
                            return (
                                <g key={t}>
                                    <line x1={padL} y1={y} x2={W - padR} y2={y} stroke="#EFE9E1" strokeWidth="1" />
                                    <text x={padL - 8} y={y + 3.5} textAnchor="end" fontSize="10" fill="#727974">
                                        {v}
                                    </text>
                                </g>
                            );
                        })}

                        {chartType === 'line' && safeSeries.length > 0 && (
                            <>
                                {visibleSeries.views && (
                                    <>
                                        <path d={buildAreaPath('views')} fill="url(#rlViewsGrad)" />
                                        <path d={buildPath('views')} fill="none" stroke="#10271D" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
                                    </>
                                )}
                                {visibleSeries.likes && (
                                    <>
                                        <path d={buildAreaPath('likes')} fill="url(#rlLikesGrad)" />
                                        <path d={buildPath('likes')} fill="none" stroke="#BA1A1A" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" />
                                    </>
                                )}
                                {visibleSeries.reviews && (
                                    <path d={buildPath('reviews')} fill="none" stroke="#D97706" strokeWidth="2.2" strokeDasharray="4 2" strokeLinecap="round" strokeLinejoin="round" />
                                )}
                            </>
                        )}

                        {chartType === 'bar' && safeSeries.length > 0 && safeSeries.map((pt, i) => {
                            const slotW = innerW / Math.max(1, safeSeries.length);
                            const barW = Math.max(4, Math.min(12, slotW / 4.2));
                            const cx = xFor(i);
                            const base = padT + innerH;
                            const bars = [
                                visibleSeries.views ? { val: pt.views || 0, color: '#10271D', dx: -barW * 1.1 } : null,
                                visibleSeries.likes ? { val: pt.likes || 0, color: '#BA1A1A', dx: 0 } : null,
                                visibleSeries.reviews ? { val: pt.reviews || 0, color: '#D97706', dx: barW * 1.1 } : null,
                            ].filter(Boolean);

                            return (
                                <g key={pt.date || i}>
                                    {bars.map((b, bi) => {
                                        const top = yFor(b.val);
                                        const bh = Math.max(1, base - top);
                                        return (
                                            <rect
                                                key={bi}
                                                x={cx + b.dx - barW / 2}
                                                y={top}
                                                width={barW}
                                                height={bh}
                                                rx="2"
                                                fill={b.color}
                                                opacity={hoverIdx === null || hoverIdx === i ? 0.92 : 0.45}
                                            />
                                        );
                                    })}
                                </g>
                            );
                        })}

                        {/* Interactive Columns + Data Points + X Labels */}
                        {safeSeries.map((pt, i) => {
                            const cx = xFor(i);
                            const step = safeSeries.length > 18 ? 3 : safeSeries.length > 10 ? 2 : 1;
                            const slotW = innerW / Math.max(1, safeSeries.length);

                            return (
                                <g key={`pt-${pt.date || i}`}>
                                    {hoverIdx === i && (
                                        <line x1={cx} y1={padT} x2={cx} y2={padT + innerH} stroke="#765438" strokeWidth="1" strokeDasharray="3 3" />
                                    )}
                                    {chartType === 'line' && visibleSeries.views && (
                                        <circle cx={cx} cy={yFor(pt.views || 0)} r={hoverIdx === i ? 4.5 : 3} fill="#10271D" stroke="#fff" strokeWidth="1.2" />
                                    )}
                                    {chartType === 'line' && visibleSeries.likes && (
                                        <circle cx={cx} cy={yFor(pt.likes || 0)} r={hoverIdx === i ? 4.5 : 3} fill="#BA1A1A" stroke="#fff" strokeWidth="1.2" />
                                    )}
                                    {chartType === 'line' && visibleSeries.reviews && (
                                        <circle cx={cx} cy={yFor(pt.reviews || 0)} r={hoverIdx === i ? 4.5 : 3} fill="#D97706" stroke="#fff" strokeWidth="1.2" />
                                    )}
                                    {(i % step === 0 || i === safeSeries.length - 1) && (
                                        <text x={cx} y={H - 10} textAnchor="middle" fontSize="10" fill="#727974">
                                            {pt.label}
                                        </text>
                                    )}
                                    <rect
                                        x={cx - slotW / 2}
                                        y={padT}
                                        width={Math.max(12, slotW)}
                                        height={innerH + 14}
                                        fill="transparent"
                                        onMouseEnter={() => setHoverIdx(i)}
                                    />
                                </g>
                            );
                        })}
                    </svg>
                </div>
            </div>

            {/* Product-Wise Views / Likes / Reviews Comparison Bars */}
            {topProducts.length > 0 && (
                <div className="pt-3 border-t border-[#F0EDED] space-y-3">
                    <div className="text-[11px] font-bold uppercase tracking-[0.1em] text-[#765438]">
                        Product-Wise Views, Likes &amp; Reviews Breakdown
                    </div>
                    <div className="space-y-2.5">
                        {topProducts.slice(0, 6).map((prod) => {
                            const vPct = Math.round(((prod.views_count || 0) / maxProductMetric) * 100);
                            const lPct = Math.round(((prod.likes_count || 0) / maxProductMetric) * 100);
                            const rPct = Math.round(((prod.rating_count || 0) / maxProductMetric) * 100);
                            return (
                                <div key={prod.id} className="rounded-xl border border-[#EFE9E1] bg-[#FCF9F8] p-3 space-y-1.5">
                                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <span className="font-semibold text-[#1B1C1C] truncate max-w-[320px]">{prod.name}</span>
                                        <div className="flex items-center gap-3 font-semibold text-[11px]">
                                            <span className="inline-flex items-center gap-1 text-[#10271D]">
                                                <PngIcon name="view" size={14} /> {prod.views_count || 0}
                                            </span>
                                            <span className="inline-flex items-center gap-1 text-[#BA1A1A]">
                                                <PngIcon name="like" size={14} /> {prod.likes_count || 0}
                                            </span>
                                            <span className="inline-flex items-center gap-1 text-[#D97706]">
                                                <PngIcon name="star" size={14} /> {Number(prod.rating_avg || 0).toFixed(1)} ({prod.rating_count || 0})
                                            </span>
                                        </div>
                                    </div>
                                    <div className="space-y-1">
                                        <div className="h-1.5 rounded-full bg-[#EAE3D9] overflow-hidden">
                                            <div className="h-full bg-[#10271D] rounded-full transition-all duration-500" style={{ width: `${Math.max(vPct, (prod.views_count || 0) > 0 ? 4 : 0)}%` }} />
                                        </div>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            <div className="h-1.5 rounded-full bg-[#F5E1E1] overflow-hidden">
                                                <div className="h-full bg-[#BA1A1A] rounded-full transition-all duration-500" style={{ width: `${Math.max(lPct, (prod.likes_count || 0) > 0 ? 6 : 0)}%` }} />
                                            </div>
                                            <div className="h-1.5 rounded-full bg-[#FDF0D5] overflow-hidden">
                                                <div className="h-full bg-[#D97706] rounded-full transition-all duration-500" style={{ width: `${Math.max(rPct, (prod.rating_count || 0) > 0 ? 6 : 0)}%` }} />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );
}
