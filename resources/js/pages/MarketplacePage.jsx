import React, { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
    ArrowRight,
    Award,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Layers,
    LayoutGrid,
    List,
    PackageCheck,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    Store,
    Truck,
} from 'lucide-react';
import api, { formatINR, getWebsitePrices } from '../api/client';
import ProductCard from '../components/ProductCard';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta } from '../utils/seo';

export default function MarketplacePage() {
    const [searchParams, setSearchParams] = useSearchParams();
    const { user, refreshCartCount, notify } = useAuth();
    const [products, setProducts] = useState([]);
    const [events, setEvents] = useState([]);
    const [categories, setCategories] = useState([]);
    const [categoryTree, setCategoryTree] = useState([]);
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0, from: 0, to: 0 });
    const [viewMode, setViewMode] = useState('grid');
    const [loading, setLoading] = useState(true);

    const q = searchParams.get('q') || '';
    const category = searchParams.get('category') || '';
    const eventSlug = searchParams.get('event') || '';
    const sort = searchParams.get('sort') || 'latest';
    const priceBand = searchParams.get('price') || '';
    const page = searchParams.get('page') || '1';

    useEffect(() => {
        Promise.all([
            api.get('/marketplace/categories'),
            api.get('/marketplace/events'),
        ]).then(([catRes, evRes]) => {
            setCategories(catRes.data.categories || []);
            setCategoryTree(catRes.data.tree || []);
            setEvents(evRes.data.events || []);
        });
    }, []);

    useEffect(() => {
        const cleanCat = category ? category.replace(/-/g, ' ') : '';
        const catObj = categories.find((c) => c.slug === category);
        const catLabel = catObj?.name || cleanCat;
        const pageTitle = catLabel
            ? `${catLabel} — Handcrafted Collection | RIYANSH LIVING`
            : q
                ? `Search '${q}' — Handcrafted Marketplace | RIYANSH LIVING`
                : 'Shop Handcrafted Wooden & Macrame Collection — RIYANSH LIVING';
        const pageDesc = catLabel
            ? `Browse handmade ${catLabel} crafts, decor pieces, and artisan creations directly from verified Indian studios on RIYANSH LIVING.`
            : 'Browse handmade Sheesham wood decor, laptop stands, and 4mm cotton macrame wall hangings from verified Indian artisans.';
        const pageKeywords = [
            catLabel,
            q,
            'handmade craft catalog',
            'wooden decor India',
            'artisan marketplace',
            'Riyansh Living',
        ].filter(Boolean).join(', ');

        applySeoMeta({
            title: pageTitle,
            description: pageDesc,
            keywords: pageKeywords,
            canonicalPath: category ? `/marketplace?category=${encodeURIComponent(category)}` : '/marketplace',
            image: `/og/render.png?${new URLSearchParams({
                type: 'page',
                badge: catLabel ? catLabel.toUpperCase() : 'HANDCRAFTED CATALOG',
                title: pageTitle.slice(0, 90),
                subtitle: pageDesc.slice(0, 120),
            }).toString()}`,
        });
    }, [category, q, categories]);

    useEffect(() => {
        setLoading(true);
        const params = { q, category, event: eventSlug, sort, page };
        if (priceBand === 'under_999') {
            params.max_price = 999;
        } else if (priceBand === '1000_2499') {
            params.min_price = 1000;
            params.max_price = 2499;
        } else if (priceBand === '2500_plus') {
            params.min_price = 2500;
        }

        api.get('/marketplace/products', { params })
            .then(({ data }) => {
                setProducts(data.data || []);
                setMeta({
                    current_page: Number(data.current_page || 1),
                    last_page: Math.max(1, Number(data.last_page || 1)),
                    total: Number(data.total || 0),
                    from: Number(data.from || 0),
                    to: Number(data.to || 0),
                });
            })
            .finally(() => setLoading(false));
    }, [q, category, eventSlug, sort, priceBand, page]);

    const updateParam = (key, value) => {
        const next = new URLSearchParams(searchParams);
        if (value) next.set(key, value);
        else next.delete(key);
        if (key !== 'page') next.set('page', '1');
        setSearchParams(next);
    };

    const handleQuickAdd = async (product) => {
        if (!user) {
            notify('Please sign in to add handcrafted pieces to your atelier bag.', 'error');
            return;
        }
        try {
            await api.post('/customer/cart', { product_id: product.id, quantity: 1 });
            refreshCartCount();
            notify(`Added "${product.name}" to your atelier bag.`);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to add item', 'error');
        }
    };

    const topParents = categoryTree.slice(0, 6);

    return (
        <div className="flex flex-col w-full bg-[#FCF9F8]">
            {/* Top Curated Intro & Multi-tier Filter Section */}
            <section className="w-full bg-[#F6F3F2] border-b border-[#E9DFD0] py-10">
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10">
                    {events.length > 0 && (
                        <div className="mb-7 grid grid-cols-1 md:grid-cols-2 gap-4">
                            {events.map((ev) => (
                                <Link
                                    key={ev.id}
                                    to={`/events/${ev.slug}`}
                                    className="group rounded-xl overflow-hidden bg-white border border-[#765438]/30 shadow-xs hover:shadow-md transition flex items-center gap-4 p-3"
                                >
                                    <img
                                        src={ev.poster_image || ev.banner_image || '/images/craft-placeholder.svg'}
                                        alt={ev.title}
                                        className="w-24 h-24 rounded-lg object-cover bg-[#F0EDED] shrink-0 border border-[#E9DFD0]"
                                    />
                                    <div className="min-w-0 flex-1">
                                        <span className="inline-block rounded-full bg-[#765438] text-white px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider">
                                            {ev.discount_percent}% Event Off
                                        </span>
                                        <div className="font-serif text-lg font-bold text-[#1B1C1C] group-hover:text-[#10271D] truncate mt-1">{ev.title}</div>
                                        <div className="text-[11px] text-[#424844]">
                                            {ev.products_count || 0} items featured • Shop Event Deals →
                                        </div>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}
                    {/* Breadcrumb */}
                    <div className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-[0.14em] text-[#765438] mb-2">
                        <Link to="/" className="hover:text-[#10271D] transition">Marketplace</Link>
                        <span>/</span>
                        <span className="text-[#10271D] font-bold">Product Catalog</span>
                    </div>

                    <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-6 mb-8">
                        <div className="max-w-2xl">
                            <h1 className="font-serif text-3xl sm:text-4xl lg:text-[40px] font-semibold text-[#10271D] leading-tight tracking-tight">
                                Handcrafted Creations &amp; Craft Drops
                            </h1>
                            <p className="text-sm sm:text-base text-[#424844] mt-2 leading-relaxed">
                                Explore original woodwork, 4mm cotton macrame wall decor, and artisan lifestyle pieces curated directly from verified Indian studios.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3 shrink-0">
                            <div className="bg-white border border-[#E9DFD0] px-4 py-2.5 rounded-lg shadow-xs flex items-center gap-3">
                                <ShieldCheck className="w-5 h-5 text-[#765438]" />
                                <div>
                                    <p className="text-[10px] uppercase tracking-wider font-semibold text-[#424844]">Catalog Items</p>
                                    <p className="text-sm font-bold text-[#10271D]">{meta.total} Active Works</p>
                                </div>
                            </div>
                            <div className="bg-white border border-[#E9DFD0] px-4 py-2.5 rounded-lg shadow-xs flex items-center gap-3">
                                <Truck className="w-5 h-5 text-[#10271D]" />
                                <div>
                                    <p className="text-[10px] uppercase tracking-wider font-semibold text-[#424844]">Shipping</p>
                                    <p className="text-sm font-bold text-[#10271D]">Free Delivery</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Multi-tier Search & Filter Card */}
                    <div className="bg-white border border-[#E9DFD0] p-4 lg:p-6 rounded-xl shadow-sm">
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-4 items-end">
                            {/* Text Search */}
                            <div className="lg:col-span-4">
                                <label className="block text-[10px] font-semibold uppercase tracking-[0.08em] text-[#424844] mb-1.5">
                                    Search Piece, SKU or Craft
                                </label>
                                <div className="relative flex items-center">
                                    <Search className="w-4 h-4 text-[#424844] absolute left-3.5 pointer-events-none" />
                                    <input
                                        type="text"
                                        value={q}
                                        onChange={(e) => updateParam('q', e.target.value)}
                                        placeholder="e.g. Macrame Wall Hanging, Sheesham Stand..."
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-10 pr-4 py-2.5 rounded-lg focus:outline-none focus:border-[#10271D]"
                                    />
                                </div>
                            </div>

                            {/* Hierarchical Category Select */}
                            <div className="lg:col-span-3">
                                <label className="block text-[10px] font-semibold uppercase tracking-[0.08em] text-[#424844] mb-1.5">
                                    Craft Category
                                </label>
                                <div className="relative flex items-center">
                                    <Layers className="w-4 h-4 text-[#424844] absolute left-3.5 pointer-events-none" />
                                    <select
                                        value={category}
                                        onChange={(e) => updateParam('category', e.target.value)}
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-10 pr-8 py-2.5 rounded-lg appearance-none cursor-pointer focus:outline-none focus:border-[#10271D]"
                                    >
                                        <option value="">All Craft Categories</option>
                                        {categoryTree.length > 0 ? categoryTree.map((parent) => (
                                            <optgroup key={parent.id} label={parent.name}>
                                                <option value={parent.slug}>All {parent.name}</option>
                                                {(parent.children || []).map((child) => (
                                                    <option key={child.id} value={child.slug}>↳ {child.name}</option>
                                                ))}
                                            </optgroup>
                                        )) : categories.map((c) => (
                                            <option key={c.id} value={c.slug}>{c.name}</option>
                                        ))}
                                    </select>
                                    <ChevronDown className="w-4 h-4 text-[#424844] absolute right-3 pointer-events-none" />
                                </div>
                            </div>

                            {/* Price Tier Filter */}
                            <div className="lg:col-span-3">
                                <label className="block text-[10px] font-semibold uppercase tracking-[0.08em] text-[#424844] mb-1.5">
                                    Valuation Tier
                                </label>
                                <div className="relative flex items-center">
                                    <Sparkles className="w-4 h-4 text-[#424844] absolute left-3.5 pointer-events-none" />
                                    <select
                                        value={priceBand}
                                        onChange={(e) => updateParam('price', e.target.value)}
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-10 pr-8 py-2.5 rounded-lg appearance-none cursor-pointer focus:outline-none focus:border-[#10271D]"
                                    >
                                        <option value="">All Price Ranges</option>
                                        <option value="under_999">Under ₹999</option>
                                        <option value="1000_2499">₹1,000 – ₹2,499</option>
                                        <option value="2500_plus">Heirloom ₹2,500+</option>
                                    </select>
                                    <ChevronDown className="w-4 h-4 text-[#424844] absolute right-3 pointer-events-none" />
                                </div>
                            </div>

                            {/* Sort Selector */}
                            <div className="lg:col-span-2">
                                <label className="block text-[10px] font-semibold uppercase tracking-[0.08em] text-[#424844] mb-1.5">
                                    Sort Catalog
                                </label>
                                <div className="relative flex items-center">
                                    <select
                                        value={sort}
                                        onChange={(e) => updateParam('sort', e.target.value)}
                                        className="w-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] text-xs sm:text-sm pl-3.5 pr-8 py-2.5 rounded-lg appearance-none cursor-pointer focus:outline-none focus:border-[#10271D]"
                                    >
                                        <option value="latest">Featured &amp; Newest</option>
                                        <option value="price_asc">Price: Low to High</option>
                                        <option value="price_desc">Price: High to Low</option>
                                        <option value="rating">Top Rated</option>
                                    </select>
                                    <SlidersHorizontal className="w-3.5 h-3.5 text-[#424844] absolute right-3 pointer-events-none" />
                                </div>
                            </div>
                        </div>

                        {/* Quick Category Chips + View Switcher */}
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mt-4 pt-3.5 border-t border-[#F0EDED]">
                            <div className="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                                <span className="text-[10px] font-semibold uppercase tracking-wider text-[#765438] shrink-0">Popular:</span>
                                <button
                                    type="button"
                                    onClick={() => updateParam('category', '')}
                                    className={`px-3 py-1 rounded-full text-[11px] font-semibold whitespace-nowrap transition ${
                                        !category ? 'bg-[#10271D] text-white' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                                    }`}
                                >
                                    All Creations
                                </button>
                                {topParents.map((parent) => (
                                    <button
                                        key={parent.id}
                                        type="button"
                                        onClick={() => updateParam('category', parent.slug)}
                                        className={`px-3 py-1 rounded-full text-[11px] font-semibold whitespace-nowrap transition ${
                                            category === parent.slug ? 'bg-[#10271D] text-white' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                                        }`}
                                    >
                                        {parent.name}
                                    </button>
                                ))}
                            </div>

                            <div className="hidden sm:flex items-center gap-1 bg-[#F0EDED] p-1 rounded-lg shrink-0 self-end">
                                <button
                                    type="button"
                                    onClick={() => setViewMode('grid')}
                                    title="Grid View"
                                    className={`p-1.5 rounded ${viewMode === 'grid' ? 'bg-white text-[#10271D] shadow-xs' : 'text-[#424844]'}`}
                                >
                                    <LayoutGrid className="w-4 h-4" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setViewMode('list')}
                                    title="List View"
                                    className={`p-1.5 rounded ${viewMode === 'list' ? 'bg-white text-[#10271D] shadow-xs' : 'text-[#424844]'}`}
                                >
                                    <List className="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Product Directory Grid */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 w-full">
                <div className="flex flex-col sm:flex-row sm:items-end justify-between mb-6 gap-2">
                    <div>
                        <span className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-bold">Craft Registry</span>
                        <h2 className="font-serif text-2xl sm:text-3xl font-medium text-[#10271D] mt-0.5">
                            Available Handmade Works ({meta.total})
                        </h2>
                    </div>
                    <div className="flex items-center gap-2 text-xs text-[#424844]">
                        <span className="inline-block w-2 h-2 rounded-full bg-emerald-600" />
                        <span>All listings verified under the RIYANSH Craft Charter</span>
                    </div>
                </div>

                {loading ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        {[1, 2, 3, 4, 5, 6, 7, 8].map((i) => (
                            <div key={i} className="h-80 rounded-xl bg-[#F0EDED] animate-pulse" />
                        ))}
                    </div>
                ) : products.length === 0 ? (
                    <div className="artisanal-card rounded-xl p-14 text-center space-y-4">
                        <Store className="w-10 h-10 text-[#765438] mx-auto" />
                        <p className="font-serif text-2xl font-medium text-[#1B1C1C]">No active craft listings matched your selection.</p>
                        <p className="text-xs sm:text-sm text-[#424844] max-w-md mx-auto">
                            Reset active category/price filters, or visit our Vendor Atelier Portal to add products and bulk category catalogs.
                        </p>
                        <div className="flex flex-wrap justify-center gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setSearchParams({})}
                                className="rounded-lg bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]"
                            >
                                Reset All Filters
                            </button>
                            <Link
                                to="/shops"
                                className="rounded-lg border border-[#765438] text-[#765438] px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#765438]/5"
                            >
                                Explore Artisan Shops
                            </Link>
                        </div>
                    </div>
                ) : (
                    <>
                        {viewMode === 'grid' ? (
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                                {products.map((product) => (
                                    <ProductCard key={product.id} product={product} />
                                ))}
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {products.map((product) => {
                                    const img = product.images?.[0]?.image_path || product.category?.image_path || '/images/craft-placeholder.svg';
                                    const { hasSale, websiteSale: activePrice, websiteMrp } = getWebsitePrices(product);
                                    return (
                                        <div key={product.id} className="bg-white rounded-xl border border-[#E9DFD0] p-4 flex flex-col sm:flex-row sm:items-center gap-5 shadow-xs hover:shadow-md transition">
                                            <Link to={`/products/${product.slug}`} className="w-full sm:w-44 aspect-[4/3] rounded-lg overflow-hidden bg-[#F0EDED] shrink-0">
                                                <img src={img} alt={product.name} className="w-full h-full object-cover" />
                                            </Link>
                                            <div className="flex-1 min-w-0 space-y-1">
                                                <div className="text-[11px] uppercase tracking-wider font-semibold text-[#765438]">
                                                    {product.category?.name || 'Handcrafted'} • SKU {product.sku}
                                                </div>
                                                <Link to={`/products/${product.slug}`} className="font-serif text-xl font-medium text-[#10271D] hover:underline block">
                                                    {product.name}
                                                </Link>
                                                <p className="text-xs text-[#424844] line-clamp-2">{product.short_description || product.description}</p>
                                                {product.shop && (
                                                    <Link to={`/shop/${product.shop.slug}`} className="inline-flex items-center gap-1.5 text-xs text-[#765438] font-medium pt-1">
                                                        <Store className="w-3.5 h-3.5" /> {product.shop.name}
                                                    </Link>
                                                )}
                                            </div>
                                            <div className="flex sm:flex-col items-center sm:items-end justify-between gap-3 shrink-0">
                                                <div className="text-right">
                                                    <span className="font-bold text-lg text-[#765438]">{formatINR(activePrice)}</span>
                                                    {hasSale && <span className="ml-1.5 text-xs line-through text-[#727974]">{formatINR(websiteMrp)}</span>}
                                                </div>
                                                {product.status === 'paused' || product.status === 'out_of_stock' || Number(product.stock_quantity || 0) < 1 ? (
                                                    <span className="inline-flex items-center justify-center rounded-lg bg-[#F0EDED] border border-[#E9DFD0] text-[#727974] px-4 py-2 text-xs font-semibold uppercase tracking-wider">
                                                        Out of Stock
                                                    </span>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        onClick={() => handleQuickAdd(product)}
                                                        className="inline-flex items-center gap-1.5 bg-[#10271D] text-white px-4 py-2 rounded-lg text-xs font-semibold hover:bg-[#263D32]"
                                                    >
                                                        Add to Cart
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {/* Pagination Bar */}
                        <div className="mt-10 flex flex-col sm:flex-row items-center justify-between gap-4 bg-[#F6F3F2] border border-[#E9DFD0] px-6 py-4 rounded-xl text-xs text-[#424844]">
                            <p>
                                Showing <strong className="text-[#10271D]">{meta.from}–{meta.to}</strong> of <strong className="text-[#10271D]">{meta.total}</strong> handcrafted pieces
                            </p>
                            {meta.last_page > 1 && (
                                <div className="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        disabled={meta.current_page <= 1}
                                        onClick={() => updateParam('page', String(Math.max(1, meta.current_page - 1)))}
                                        className="px-3 py-1.5 rounded bg-white border border-[#E9DFD0] text-[#10271D] hover:bg-[#F0EDED] disabled:opacity-40 flex items-center gap-1"
                                    >
                                        <ChevronLeft className="w-3.5 h-3.5" /> Prev
                                    </button>
                                    {Array.from({ length: meta.last_page }, (_, i) => i + 1).map((p) => (
                                        <button
                                            key={p}
                                            type="button"
                                            onClick={() => updateParam('page', String(p))}
                                            className={`w-8 h-8 rounded text-xs font-semibold transition ${
                                                Number(page) === p
                                                    ? 'bg-[#10271D] text-white'
                                                    : 'bg-white border border-[#E9DFD0] text-[#1B1C1C] hover:bg-[#F0EDED]'
                                            }`}
                                        >
                                            {p}
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        disabled={meta.current_page >= meta.last_page}
                                        onClick={() => updateParam('page', String(Math.min(meta.last_page, meta.current_page + 1)))}
                                        className="px-3 py-1.5 rounded bg-white border border-[#E9DFD0] text-[#10271D] hover:bg-[#F0EDED] disabled:opacity-40 flex items-center gap-1"
                                    >
                                        Next <ChevronRight className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            )}
                        </div>
                    </>
                )}
            </section>

            {/* Ethical Artisan Standards Strip */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6 w-full">
                <div className="bg-[#F0EDED] border border-[#E9DFD0] p-6 lg:p-8 rounded-xl grid grid-cols-1 md:grid-cols-4 gap-6 items-start">
                    <div className="flex items-start gap-3">
                        <Award className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">Direct Studio Pricing</h4>
                            <p className="text-xs text-[#424844] mt-1">Authentic handmade pricing directly from verified craft workshops across India.</p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <ShieldCheck className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">Quality Inspected</h4>
                            <p className="text-xs text-[#424844] mt-1">Every listing undergoes admin review before publishing to the marketplace.</p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <Truck className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">Free Doorstep Delivery</h4>
                            <p className="text-xs text-[#424844] mt-1">Safe doorstep delivery directly from verified craft workshops with live order updates.</p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <PackageCheck className="w-6 h-6 text-[#765438] shrink-0" />
                        <div>
                            <h4 className="font-semibold text-sm text-[#10271D]">7-Day Replacement</h4>
                            <p className="text-xs text-[#424844] mt-1">Protected against transit stress or craftsmanship issues within 7 days of delivery.</p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Become a Seller Recruitment Banner */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 pb-6 w-full">
                <div className="relative bg-[#10271D] text-white rounded-xl overflow-hidden p-8 lg:p-10 shadow-lg">
                    <div className="relative z-10 max-w-2xl space-y-3">
                        <div className="inline-flex items-center gap-2 bg-[#263D32] px-3 py-1 rounded-full text-[11px] font-semibold uppercase tracking-widest text-[#FFDCC2]">
                            <Store className="w-3.5 h-3.5" />
                            <span>Artisan Guild Recruitment</span>
                        </div>
                        <h2 className="font-serif text-3xl sm:text-4xl font-semibold leading-tight">
                            Are you a handcrafted creator or wood artisan?
                        </h2>
                        <p className="text-sm text-[#CEE9D9] leading-relaxed">
                            Showcase your handmade macrame, wooden desk crafts, and bespoke gifts to mindful buyers nationwide with bulk category uploads and automated tracking.
                        </p>
                        <div className="flex flex-wrap gap-3 pt-2">
                            <Link
                                to="/register/vendor"
                                className="inline-flex items-center gap-2 bg-[#765438] hover:bg-[#5F4026] text-white text-xs font-semibold uppercase tracking-wider px-6 py-3 rounded transition shadow-sm"
                            >
                                <span>Register Free as Vendor</span>
                                <ArrowRight className="w-4 h-4" />
                            </Link>
                            <Link
                                to="/shops"
                                className="inline-flex items-center gap-2 bg-[#263D32] hover:bg-[#344C40] text-white text-xs font-semibold uppercase tracking-wider px-5 py-3 rounded transition"
                            >
                                View Artisan Shops
                            </Link>
                        </div>
                        <div className="flex flex-wrap items-center gap-5 pt-4 border-t border-white/15 text-[11px] text-[#B2CDBD]">
                            <span className="inline-flex items-center gap-1.5"><CheckCircle2 className="w-3.5 h-3.5 text-[#EBBE9B]" /> Independent Storefront URL</span>
                            <span className="inline-flex items-center gap-1.5"><CheckCircle2 className="w-3.5 h-3.5 text-[#EBBE9B]" /> Category Bulk Upload</span>
                            <span className="inline-flex items-center gap-1.5"><CheckCircle2 className="w-3.5 h-3.5 text-[#EBBE9B]" /> Automated Order Dispatch</span>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    );
}
