import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    ArrowRight,
    Award,
    Bookmark,
    CheckCircle2,
    ChevronDown,
    MapPin,
    PackageCheck,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    Star,
    Store,
    Truck,
} from 'lucide-react';
import api, { formatINR } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta } from '../utils/seo';
import PngIcon from '../components/PngIcon';

export default function ShopsDirectoryPage() {
    const { notify } = useAuth();
    const [shops, setShops] = useState([]);
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
    const [categoryTree, setCategoryTree] = useState([]);
    const [q, setQ] = useState('');
    const [debouncedQ, setDebouncedQ] = useState('');
    const [category, setCategory] = useState('');
    const [stateFilter, setStateFilter] = useState('');
    const [sort, setSort] = useState('rating');
    const [page, setPage] = useState(1);
    const [followedIds, setFollowedIds] = useState([]);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        applySeoMeta({
            title: 'Verified Independent Indian Artisan Shops — RIYANSH LIVING',
            description: 'Explore verified independent Indian craft studios specializing in heritage woodwork, brass accents, and cotton macrame.',
            keywords: 'artisan studios India, verified craft shops, wooden home decor makers, Riyansh Living',
            canonicalPath: '/shops',
        });
        api.get('/marketplace/categories')
            .then(({ data }) => setCategoryTree(data.tree || []))
            .catch(() => {});
    }, []);

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedQ(q.trim());
            setPage(1);
        }, 250);
        return () => clearTimeout(timer);
    }, [q]);

    useEffect(() => {
        setLoading(true);
        api.get('/marketplace/shops', {
            params: {
                ...(debouncedQ ? { q: debouncedQ } : {}),
                ...(category ? { category } : {}),
                ...(stateFilter ? { state: stateFilter } : {}),
                sort,
                page,
            },
        })
            .then(({ data }) => {
                setShops(data.data || []);
                setMeta({
                    current_page: Number(data.current_page || 1),
                    last_page: Math.max(1, Number(data.last_page || 1)),
                    total: Number(data.total || 0),
                });
            })
            .finally(() => setLoading(false));
    }, [debouncedQ, category, stateFilter, sort, page]);

    const toggleFollow = (shop) => {
        const exists = followedIds.includes(shop.id);
        setFollowedIds((prev) => (exists ? prev.filter((id) => id !== shop.id) : [...prev, shop.id]));
        notify(exists ? `Unfollowed ${shop.name}.` : `Following ${shop.name} updates.`);
    };

    const spotlightShops = shops.slice(0, 3);
    const topCategories = categoryTree.slice(0, 4);

    return (
        <div className="flex flex-col w-full bg-[#FCF9F8]">
            {/* Top Curated Intro & Multi-tier Filter Header */}
            <section className="w-full bg-[#F6F3F2] border-b border-[#E9DFD0] py-10">
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10">
                    <div className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.14em] text-[#765438] mb-2">
                        <Link to="/" className="hover:text-[#10271D]">Marketplace</Link>
                        <span>/</span>
                        <span className="text-[#10271D] font-bold">Artisan Directory</span>
                    </div>

                    <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-6 mb-8">
                        <div className="max-w-2xl">
                            <h1 className="font-serif text-3xl sm:text-4xl lg:text-[40px] font-semibold text-[#10271D] tracking-tight mb-2">
                                Discover Independent Artisan Shops
                            </h1>
                            <p className="text-sm sm:text-base text-[#424844]">
                                Explore handcrafted homeware, heirloom woodwork, and macramé fiber art directly from verified independent makers across India.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <div className="bg-white border border-[#E9DFD0] px-4 py-2.5 rounded-lg shadow-xs flex items-center gap-3">
                                <ShieldCheck className="w-5 h-5 text-[#765438]" />
                                <div>
                                    <p className="text-[10px] uppercase tracking-wider font-semibold text-[#424844]">Verified Ateliers</p>
                                    <p className="text-sm font-bold text-[#10271D]">{meta.total} Active Studios</p>
                                </div>
                            </div>
                            <div className="bg-white border border-[#E9DFD0] px-4 py-2.5 rounded-lg shadow-xs flex items-center gap-3">
                                <Truck className="w-5 h-5 text-[#10271D]" />
                                <div>
                                    <p className="text-[10px] uppercase tracking-wider font-semibold text-[#424844]">Fulfillment</p>
                                    <p className="text-sm font-bold text-[#10271D]">Direct Studio Dispatch</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Live Search & Filter Card */}
                    <div className="bg-white border border-[#E9DFD0] p-4 lg:p-6 rounded-xl shadow-sm">
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-4 items-end">
                            <div className="lg:col-span-4">
                                <label className="block text-[10px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                    Search Atelier or City
                                </label>
                                <div className="relative flex items-center">
                                    <Store className="w-4 h-4 text-[#424844] absolute left-3.5 pointer-events-none" />
                                    <input
                                        type="text"
                                        value={q}
                                        onChange={(e) => setQ(e.target.value)}
                                        placeholder="e.g. Riyansh Craft Studio, Indore, Macramé..."
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-10 pr-4 py-2.5 rounded-lg focus:outline-none focus:border-[#10271D]"
                                    />
                                </div>
                            </div>

                            <div className="lg:col-span-3">
                                <label className="block text-[10px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                    Craft Category
                                </label>
                                <div className="relative flex items-center">
                                    <Sparkles className="w-4 h-4 text-[#424844] absolute left-3.5 pointer-events-none" />
                                    <select
                                        value={category}
                                        onChange={(e) => {
                                            setCategory(e.target.value);
                                            setPage(1);
                                        }}
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-10 pr-8 py-2.5 rounded-lg appearance-none cursor-pointer focus:outline-none focus:border-[#10271D]"
                                    >
                                        <option value="">All Craft Specialties</option>
                                        {categoryTree.map((p) => (
                                            <option key={p.id} value={p.slug}>{p.name}</option>
                                        ))}
                                    </select>
                                    <ChevronDown className="w-4 h-4 text-[#424844] absolute right-3 pointer-events-none" />
                                </div>
                            </div>

                            <div className="lg:col-span-3">
                                <label className="block text-[10px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                    Artisan Provenance
                                </label>
                                <div className="relative flex items-center">
                                    <MapPin className="w-4 h-4 text-[#424844] absolute left-3.5 pointer-events-none" />
                                    <select
                                        value={stateFilter}
                                        onChange={(e) => {
                                            setStateFilter(e.target.value);
                                            setPage(1);
                                        }}
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-10 pr-8 py-2.5 rounded-lg appearance-none cursor-pointer focus:outline-none focus:border-[#10271D]"
                                    >
                                        <option value="">All Regions &amp; States</option>
                                        <option value="Madhya Pradesh">Madhya Pradesh</option>
                                        <option value="Rajasthan">Rajasthan</option>
                                        <option value="Uttar Pradesh">Uttar Pradesh</option>
                                        <option value="Maharashtra">Maharashtra</option>
                                        <option value="Karnataka">Karnataka</option>
                                        <option value="Gujarat">Gujarat</option>
                                    </select>
                                    <ChevronDown className="w-4 h-4 text-[#424844] absolute right-3 pointer-events-none" />
                                </div>
                            </div>

                            <div className="lg:col-span-2">
                                <label className="block text-[10px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                    Sort Registry
                                </label>
                                <div className="relative flex items-center">
                                    <select
                                        value={sort}
                                        onChange={(e) => {
                                            setSort(e.target.value);
                                            setPage(1);
                                        }}
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-3.5 pr-8 py-2.5 rounded-lg appearance-none cursor-pointer focus:outline-none focus:border-[#10271D]"
                                    >
                                        <option value="rating">Top Rated Makers</option>
                                        <option value="inventory">Highest Inventory</option>
                                        <option value="newest">Newly Registered</option>
                                    </select>
                                    <SlidersHorizontal className="w-3.5 h-3.5 text-[#424844] absolute right-3 pointer-events-none" />
                                </div>
                            </div>
                        </div>

                        {/* Quick Chips */}
                        <div className="flex items-center gap-2 mt-4 pt-3.5 border-t border-[#F0EDED] overflow-x-auto">
                            <span className="text-[10px] font-semibold uppercase tracking-wider text-[#765438] shrink-0">Popular:</span>
                            <button
                                type="button"
                                onClick={() => {
                                    setCategory('');
                                    setPage(1);
                                }}
                                className={`px-3 py-1 rounded-full text-[11px] font-semibold whitespace-nowrap ${
                                    !category ? 'bg-[#10271D] text-white' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                                }`}
                            >
                                All Studios
                            </button>
                            {topCategories.map((cat) => (
                                <button
                                    key={cat.id}
                                    type="button"
                                    onClick={() => {
                                        setCategory(cat.slug);
                                        setPage(1);
                                    }}
                                    className={`px-3 py-1 rounded-full text-[11px] font-semibold whitespace-nowrap ${
                                        category === cat.slug ? 'bg-[#10271D] text-white' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                                    }`}
                                >
                                    {cat.name}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            {/* Curated Spotlight Trio (if active studios exist) */}
            {spotlightShops.length > 0 && (
                <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 w-full">
                    <div className="flex flex-col md:flex-row md:items-end justify-between mb-6">
                        <div>
                            <span className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-bold">Curated Spotlight</span>
                            <h2 className="font-serif text-2xl sm:text-3xl font-medium text-[#10271D] mt-1">Exemplary Indian Ateliers</h2>
                        </div>
                        <p className="text-xs sm:text-sm text-[#424844] max-w-md mt-1 md:mt-0">
                            Verified studios preserving traditional handmade woodworking and 4mm cotton macrame knotting techniques.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-7">
                        {spotlightShops.map((shop, idx) => (
                            <Link
                                key={shop.id}
                                to={`/shop/${shop.slug}`}
                                className="group bg-white rounded-xl border border-[#E9DFD0] overflow-hidden shadow-sm hover:shadow-md transition flex flex-col"
                            >
                                <div className="relative h-56 w-full overflow-hidden bg-[#272319]">
                                    <img
                                        src={shop.banner_path || (idx === 0 ? '/images/categories/macrame-products.jpg' : '/images/categories/wall-decor-art.jpg')}
                                        alt={shop.name}
                                        className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700 opacity-90"
                                    />
                                    <div className="absolute inset-0 bg-gradient-to-t from-[#10271D]/85 via-[#10271D]/20 to-transparent" />
                                    <div className="absolute top-3.5 left-3.5 bg-[#765438] text-white text-[10px] font-semibold uppercase tracking-widest px-2.5 py-1 rounded shadow-xs inline-flex items-center gap-1">
                                        <Award className="w-3 h-3" />
                                        <span>{idx === 0 ? 'Featured Studio' : 'Verified Craft Guild'}</span>
                                    </div>
                                    <div className="absolute bottom-3.5 left-4 right-4 text-white">
                                        <p className="text-[10px] uppercase tracking-wider text-[#FDCEAB] font-semibold">{shop.city}, {shop.state}</p>
                                        <h3 className="font-serif text-xl font-medium">{shop.name}</h3>
                                    </div>
                                </div>
                                <div className="p-5 flex-1 flex flex-col justify-between">
                                    <p className="text-xs text-[#424844] line-clamp-2 mb-4 leading-relaxed">
                                        {shop.tagline || shop.description || 'Verified independent craft studio on RIYANSH LIVING.'}
                                    </p>
                                    <div className="flex items-center justify-between bg-[#F6F3F2] px-4 py-2.5 rounded-lg">
                                        <div>
                                            <span className="text-[10px] uppercase text-[#424844] block">Catalog</span>
                                            <span className="text-sm font-bold text-[#10271D]">{shop.products_count || 0} Pieces</span>
                                        </div>
                                        <div className="text-right">
                                            <span className="text-[10px] uppercase text-[#424844] block">Patron Rating</span>
                                            <span className="text-sm font-bold text-[#765438] inline-flex items-center gap-1">
                                                <PngIcon name="star" size={14} /> {Number(shop.rating_avg || 0).toFixed(2)}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {/* Complete Artisan Workshops Grid */}
            <section className="w-full bg-[#F6F3F2] border-y border-[#E9DFD0] py-12">
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10">
                    <div className="flex flex-col md:flex-row md:items-center justify-between mb-8 gap-2">
                        <div>
                            <span className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-bold">Artisan Registry</span>
                            <h2 className="font-serif text-2xl sm:text-3xl font-medium text-[#10271D] mt-1">
                                All Verified Workshops ({meta.total} Registered Ateliers)
                            </h2>
                        </div>
                        <div className="flex items-center gap-2 text-xs text-[#424844]">
                            <span className="inline-block w-2.5 h-2.5 rounded-full bg-emerald-600" />
                            <span>All makers verified under the RIYANSH Handcraft Authenticity Charter</span>
                        </div>
                    </div>

                    {loading ? (
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-7">
                            {[1, 2, 3].map((i) => (
                                <div key={i} className="h-96 rounded-xl bg-white/80 animate-pulse" />
                            ))}
                        </div>
                    ) : shops.length === 0 ? (
                        <div className="bg-white rounded-xl border border-[#E9DFD0] p-12 text-center space-y-3">
                            <Store className="w-10 h-10 text-[#765438] mx-auto" />
                            <p className="font-serif text-xl text-[#1B1C1C]">No artisan workshops match the selected filters.</p>
                            <button
                                type="button"
                                onClick={() => {
                                    setQ('');
                                    setCategory('');
                                    setStateFilter('');
                                }}
                                className="rounded bg-[#10271D] text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider"
                            >
                                Reset Filters
                            </button>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-7">
                            {shops.map((shop) => {
                                const isFollowed = followedIds.includes(shop.id);
                                const previews = shop.products || [];
                                return (
                                    <article
                                        key={shop.id}
                                        className="bg-white rounded-xl border border-[#E9DFD0] overflow-hidden shadow-sm hover:shadow-lg transition-shadow flex flex-col justify-between"
                                    >
                                        <div>
                                            {/* Banner */}
                                            <div className="relative h-40 w-full overflow-hidden bg-[#10271D]">
                                                <img
                                                    src={shop.banner_path || '/images/categories/home-furnishing.jpg'}
                                                    alt={shop.name}
                                                    className="w-full h-full object-cover opacity-85"
                                                />
                                                <div className="absolute inset-0 bg-[#10271D]/25" />
                                                <span className="absolute top-3 right-3 bg-white/95 text-[#10271D] text-[10px] font-semibold px-2.5 py-1 rounded shadow-xs">
                                                    Verified Studio
                                                </span>
                                            </div>

                                            {/* Header & Overlap Logo */}
                                            <div className="px-6 pt-0 pb-4 relative">
                                                <div className="flex items-end justify-between -mt-8 mb-3">
                                                    <div className="w-16 h-16 rounded-full bg-white p-1 shadow-md border border-[#E9DFD0] overflow-hidden flex items-center justify-center font-serif text-xl font-bold text-[#10271D]">
                                                        {shop.logo_path ? (
                                                            <img src={shop.logo_path} alt={shop.name} className="w-full h-full object-contain rounded-full" />
                                                        ) : (
                                                            shop.name.charAt(0)
                                                        )}
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => toggleFollow(shop)}
                                                        className={`text-[11px] font-semibold uppercase tracking-wider px-3 py-1.5 rounded flex items-center gap-1 transition ${
                                                            isFollowed
                                                                ? 'bg-[#765438] text-white'
                                                                : 'border border-[#765438]/30 text-[#765438] hover:bg-[#765438]/10'
                                                        }`}
                                                    >
                                                        <Bookmark className="w-3.5 h-3.5" />
                                                        <span>{isFollowed ? 'Following' : 'Follow'}</span>
                                                    </button>
                                                </div>

                                                <div className="flex items-center gap-1.5">
                                                    <h3 className="font-serif text-xl font-semibold text-[#10271D]">{shop.name}</h3>
                                                    <CheckCircle2 className="w-4 h-4 text-[#765438] shrink-0" />
                                                </div>
                                                <p className="text-[11px] uppercase tracking-wider text-[#765438] font-semibold mt-0.5">
                                                    {shop.city}, {shop.state}
                                                </p>
                                                <p className="text-xs text-[#424844] mt-2.5 line-clamp-2 leading-relaxed">
                                                    {shop.tagline || shop.description}
                                                </p>

                                                {/* Metrics Strip */}
                                                <div className="grid grid-cols-3 gap-1.5 bg-[#F6F3F2] p-2.5 rounded-lg mt-4 text-center">
                                                    <div>
                                                        <span className="text-[10px] uppercase text-[#424844] block">Works</span>
                                                        <span className="text-sm font-bold text-[#10271D]">{shop.products_count || 0} Items</span>
                                                    </div>
                                                    <div>
                                                        <span className="text-[10px] uppercase text-[#424844] block">Patrons</span>
                                                        <span className="text-sm font-bold text-[#10271D]">★ {Number(shop.rating_avg || 0).toFixed(1)}</span>
                                                    </div>
                                                    <div>
                                                        <span className="text-[10px] uppercase text-[#424844] block">Dispatch</span>
                                                        <span className="text-sm font-bold text-[#10271D]">48 Hrs</span>
                                                    </div>
                                                </div>

                                                {/* Signature Masterpieces Preview */}
                                                {previews.length > 0 && (
                                                    <div className="mt-4">
                                                        <span className="text-[10px] font-semibold uppercase tracking-wider text-[#424844] block mb-1.5">
                                                            Signature Masterpieces
                                                        </span>
                                                        <div className="grid grid-cols-3 gap-1.5">
                                                            {previews.map((pr) => (
                                                                <Link
                                                                    key={pr.id}
                                                                    to={`/products/${pr.slug}`}
                                                                    className="group/item relative rounded overflow-hidden aspect-square bg-[#F0EDED]"
                                                                >
                                                                    <img
                                                                        src={pr.images?.[0]?.image_path || '/images/craft-placeholder.svg'}
                                                                        alt={pr.name}
                                                                        className="w-full h-full object-cover"
                                                                    />
                                                                    <span className="absolute bottom-0 inset-x-0 bg-[#10271D]/85 text-white text-[10px] font-semibold text-center py-0.5 opacity-0 group-hover/item:opacity-100 transition-opacity">
                                                                        {formatINR(pr.sale_price || pr.regular_price)}
                                                                    </span>
                                                                </Link>
                                                            ))}
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        </div>

                                        <div className="p-6 pt-0">
                                            <Link
                                                to={`/shop/${shop.slug}`}
                                                className="w-full bg-[#10271D] text-white hover:bg-[#263D32] text-xs font-semibold uppercase tracking-wider py-2.5 rounded transition flex items-center justify-center gap-1.5 shadow-xs"
                                            >
                                                <span>Enter Atelier Shop</span>
                                                <ArrowRight className="w-4 h-4" />
                                            </Link>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}

                    {/* Pagination Bar */}
                    {meta.total > 0 && (
                        <div className="mt-8 flex flex-col sm:flex-row items-center justify-between gap-4 bg-white border border-[#E9DFD0] px-6 py-4 rounded-xl text-xs text-[#424844]">
                            <p>Showing <strong className="text-[#10271D]">{shops.length}</strong> of <strong className="text-[#10271D]">{meta.total}</strong> registered studios</p>
                            {meta.last_page > 1 && (
                                <div className="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        disabled={meta.current_page <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                        className="px-3 py-1 rounded border border-[#E9DFD0] disabled:opacity-40"
                                    >
                                        Previous
                                    </button>
                                    {Array.from({ length: meta.last_page }, (_, i) => i + 1).map((p) => (
                                        <button
                                            key={p}
                                            type="button"
                                            onClick={() => setPage(p)}
                                            className={`w-8 h-8 rounded font-semibold ${p === meta.current_page ? 'bg-[#10271D] text-white' : 'border border-[#E9DFD0]'}`}
                                        >
                                            {p}
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        disabled={meta.current_page >= meta.last_page}
                                        onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                                        className="px-3 py-1 rounded border border-[#E9DFD0] disabled:opacity-40"
                                    >
                                        Next
                                    </button>
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </section>

            {/* Provenance Guarantee Strip */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 w-full">
                <div className="bg-[#F0EDED] border border-[#E9DFD0] p-6 lg:p-8 rounded-xl grid grid-cols-1 md:grid-cols-4 gap-6 items-start">
                    <div className="flex items-start gap-3">
                        <Award className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">Fair Atelier Remittance</h4>
                            <p className="text-xs text-[#424844] mt-1">Direct independent storefronts connecting craft studios straight to patrons.</p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <ShieldCheck className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">KYC &amp; Guild Audited</h4>
                            <p className="text-xs text-[#424844] mt-1">Every vendor undergoes identity and product approval verification before listing.</p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <Truck className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">Insured Doorstep Transit</h4>
                            <p className="text-xs text-[#424844] mt-1">Protected delivery workflows with live order updates per sub-order.</p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <PackageCheck className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">Craft Provenance</h4>
                            <p className="text-xs text-[#424844] mt-1">Authentic 4mm cotton macrame &amp; hardwood items inspected for heirloom finish.</p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Bottom Guild Recruitment CTA Banner */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 pb-8 w-full">
                <div className="rounded-xl bg-[#10271D] text-white p-8 sm:p-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                    <div className="space-y-2 max-w-xl">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#EBBE9B]">Artisan Guild Recruitment</div>
                        <h2 className="font-serif text-2xl sm:text-3xl font-medium">Are you a handcrafted creator or wood artisan?</h2>
                        <p className="text-xs sm:text-sm text-[#B2CDBD]">
                            Showcase your creations nationwide with an independent storefront, category bulk upload, and automated pickup tracking.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3 shrink-0">
                        <Link to="/register/vendor" className="rounded bg-[#765438] hover:bg-[#5F4026] text-white px-6 py-3 text-xs font-semibold uppercase tracking-[0.08em]">
                            Register Free as Vendor →
                        </Link>
                        <Link to="/marketplace" className="rounded border border-white/30 text-white px-6 py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-white/10">
                            Browse Catalog
                        </Link>
                    </div>
                </div>
            </section>
        </div>
    );
}
