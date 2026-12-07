import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, CheckCircle2, ChevronLeft, ChevronRight, Download, Flame, ShieldCheck, Smartphone, Sparkles, Store, Truck, Award, PackageCheck } from 'lucide-react';
import api, { formatINR } from '../api/client';
import ProductCard from '../components/ProductCard';
import RecentlyViewedSection from '../components/RecentlyViewedSection';
import { sanitizeRichHtml } from '../components/RichTextEditor';
import { applySeoMeta } from '../utils/seo';

function CategoryProductSlider({ section }) {
    const trackRef = useRef(null);
    const { category, products = [] } = section || {};
    if (!category || products.length === 0) return null;

    const slide = (dir) => {
        if (!trackRef.current) return;
        trackRef.current.scrollBy({ left: dir * 600, behavior: 'smooth' });
    };

    return (
        <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-8">
            <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-5">
                <div className="flex items-center gap-3.5">
                    <Link
                        to={`/marketplace?category=${category.slug}`}
                        className="h-12 w-12 rounded-xl overflow-hidden border border-[#E9DFD0] bg-[#F6F3F2] shrink-0"
                    >
                        <img
                            src={category.image_path || '/images/craft-placeholder.svg'}
                            alt={category.name}
                            className="w-full h-full object-cover"
                        />
                    </Link>
                    <div>
                        <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">
                            Category Collection
                        </p>
                        <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">
                            {category.name}
                        </h2>
                    </div>
                </div>
                <div className="flex items-center gap-2 self-start sm:self-auto">
                    <button
                        type="button"
                        onClick={() => slide(-1)}
                        aria-label={`Scroll ${category.name} left`}
                        className="h-9 w-9 rounded-full border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:border-[#765438] hover:text-[#10271D] flex items-center justify-center transition"
                    >
                        <ChevronLeft className="w-4 h-4" />
                    </button>
                    <button
                        type="button"
                        onClick={() => slide(1)}
                        aria-label={`Scroll ${category.name} right`}
                        className="h-9 w-9 rounded-full border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:border-[#765438] hover:text-[#10271D] flex items-center justify-center transition"
                    >
                        <ChevronRight className="w-4 h-4" />
                    </button>
                    <Link
                        to={`/marketplace?category=${category.slug}`}
                        className="ml-1 text-xs font-semibold uppercase tracking-[0.08em] text-[#10271D] hover:underline underline-offset-4"
                    >
                        View All →
                    </Link>
                </div>
            </div>

            {category.children?.length > 0 && (
                <div className="flex flex-wrap gap-1.5 mb-4">
                    {category.children.map((child) => (
                        <Link
                            key={child.id}
                            to={`/marketplace?category=${child.slug}`}
                            className="text-[11px] px-3 py-1 rounded-full bg-white border border-[#E9DFD0] text-[#424844] hover:bg-[#10271D] hover:text-white hover:border-[#10271D] transition"
                        >
                            {child.name}
                        </Link>
                    ))}
                </div>
            )}

            <div className="relative group/slider">
                <button
                    type="button"
                    onClick={() => slide(-1)}
                    aria-label={`Previous ${category.name} products`}
                    className="hidden sm:flex absolute left-2 top-1/2 -translate-y-1/2 z-10 h-10 w-10 rounded-full border border-[#E9DFD0] bg-white/95 text-[#10271D] shadow-md hover:bg-[#10271D] hover:text-white items-center justify-center transition"
                >
                    <ChevronLeft className="w-5 h-5" />
                </button>
                <div
                    ref={trackRef}
                    className="flex gap-5 overflow-x-auto scroll-smooth snap-x pb-3 px-1"
                    style={{ scrollbarWidth: 'none' }}
                >
                    {products.map((product) => (
                        <div key={product.id} className="w-[260px] sm:w-[276px] shrink-0 snap-start">
                            <ProductCard product={product} />
                        </div>
                    ))}
                </div>
                <button
                    type="button"
                    onClick={() => slide(1)}
                    aria-label={`Next ${category.name} products`}
                    className="hidden sm:flex absolute right-2 top-1/2 -translate-y-1/2 z-10 h-10 w-10 rounded-full border border-[#E9DFD0] bg-white/95 text-[#10271D] shadow-md hover:bg-[#10271D] hover:text-white items-center justify-center transition"
                >
                    <ChevronRight className="w-5 h-5" />
                </button>
            </div>
        </section>
    );
}

export default function HomePage() {
    const categoryTrackRef = useRef(null);
    const [data, setData] = useState({
        categories: [],
        all_categories: [],
        featured_shops: [],
        featured_products: [],
        best_sellers: [],
        category_sections: [],
        cms_blocks: [],
        events: [],
        platform: {},
    });
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        applySeoMeta({
            title: 'RIYANSH LIVING — Premium Home Decor, Crafts & Multi-Category Marketplace',
            description: 'Discover luxury home decor, solid wood crafts, hammered brassware, ceramics, woven textiles, and curated multi-category sellers across India on RIYANSH LIVING.',
            canonicalPath: '/',
        });
        api.get('/marketplace/home')
            .then((homeRes) => {
                setData(homeRes.data);
                const pf = homeRes.data?.platform;
                if (pf) {
                    applySeoMeta({
                        title: pf.seo_default_title || 'RIYANSH LIVING — Premium Home Decor, Crafts & Multi-Category Marketplace',
                        description: pf.seo_default_description,
                        keywords: pf.seo_default_keywords,
                        canonicalPath: '/',
                    });
                }
            })
            .finally(() => setLoading(false));
    }, []);

    const p = data.platform || {};
    const hero = (data.cms_blocks || []).find((b) => b.block_type === 'banner' && b.placement === 'home_hero')
        || (data.cms_blocks || []).find((b) => b.block_type === 'banner')
        || {
            title: p.home_hero_heading || 'Curated Luxury for Mindful Modern Living',
            subtitle: 'HOME DECOR • ARTISAN CRAFTS • MULTI-CATEGORY MARKETPLACE',
            content: 'Explore premium decor, handcrafted wood, hammered brassware, ceramic pieces, cotton macrame, and boutique lifestyle collections created by independent Indian sellers.',
            cta_label: 'Explore Collection',
            cta_url: '/marketplace',
        };
    const promoCards = (data.cms_blocks || []).filter((b) => b.block_type === 'promo_card');
    const sliderCategories = (data.all_categories && data.all_categories.length > 0)
        ? data.all_categories
        : (data.categories || []);
    const bestSellers = (data.best_sellers && data.best_sellers.length > 0)
        ? data.best_sellers
        : (data.featured_products || []).slice(0, 8);
    const categorySections = data.category_sections || [];

    const slideCategories = (dir) => {
        if (!categoryTrackRef.current) return;
        categoryTrackRef.current.scrollBy({ left: dir * 640, behavior: 'smooth' });
    };

    const heroShowcaseImage =
        hero.image_path ||
        data.featured_products?.[0]?.images?.[0]?.image_path ||
        data.categories?.[0]?.image_path ||
        '/images/products/macrame-4mm-main.jpg';

    return (
        <div style={{ backgroundColor: 'var(--brand-canvas, #FCF9F8)' }}>
            {/* Asymmetric Editorial Hero */}
            <section className="relative overflow-hidden border-b border-[#E9DFD0]" style={{ background: 'linear-gradient(135deg, var(--brand-canvas, #FCF9F8) 0%, #F8F5EF 55%, #F0EDED 100%)' }}>
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-14 sm:py-20 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                    <div className="lg:col-span-7 space-y-6">
                        <span className="inline-flex items-center gap-2 rounded-full bg-[#FFDCC2] theme-text-accent px-3.5 py-1.5 text-[11px] font-semibold tracking-[0.08em] uppercase">
                            <Sparkles className="w-3.5 h-3.5" />
                            {hero.subtitle || 'HOME DECOR • ARTISAN CRAFTS • MULTI-CATEGORY MARKETPLACE'}
                        </span>

                        <h1 className="font-serif text-4xl sm:text-5xl lg:text-[56px] font-semibold text-[#1B1C1C] leading-[1.14] tracking-[-0.02em]">
                            {p.home_hero_heading || hero.title}
                        </h1>

                        <p className="text-base sm:text-lg text-[#424844] max-w-2xl leading-relaxed">
                            {hero.content}
                        </p>

                        <div className="flex flex-wrap gap-3.5 pt-2">
                            <Link
                                to={hero.cta_url || '/marketplace'}
                                style={{ backgroundColor: 'var(--brand-primary, #10271D)' }}
                                className="inline-flex items-center gap-2 rounded text-white px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.08em] hover:opacity-90 transition shadow-xs"
                            >
                                <span>{hero.cta_label || 'Explore Collection'}</span>
                                <ArrowRight className="w-4 h-4" />
                            </Link>
                            <Link
                                to="/shops"
                                style={{ borderColor: 'var(--brand-accent, #765438)', color: 'var(--brand-accent, #765438)' }}
                                className="inline-flex items-center gap-2 rounded border bg-white/80 px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-white transition"
                            >
                                <Store className="w-4 h-4" />
                                <span>Explore Verified Sellers</span>
                            </Link>
                        </div>

                        <div className="flex items-center gap-4 pt-5 border-t border-[#E9DFD0]">
                            <div className="flex -space-x-2 overflow-hidden">
                                <img src="/images/categories/macrame-products.jpg" alt="" className="inline-block h-9 w-9 rounded-full ring-2 ring-[#FCF9F8] object-cover" />
                                <img src="/images/categories/wooden-desk-organizer.jpg" alt="" className="inline-block h-9 w-9 rounded-full ring-2 ring-[#FCF9F8] object-cover" />
                                <img src="/images/categories/wall-decor-art.jpg" alt="" className="inline-block h-9 w-9 rounded-full ring-2 ring-[#FCF9F8] object-cover" />
                            </div>
                            <div className="text-xs text-[#424844]">
                                <div className="font-semibold text-[#1B1C1C]">Verified Multi-Category Brands &amp; Makers Across India</div>
                                <div>Woodcraft, Brassware, Ceramics, Cotton Textiles, Gifting &amp; Future Lifestyle Lines</div>
                            </div>
                        </div>
                    </div>

                    <div className="lg:col-span-5">
                        <div className="relative artisanal-card rounded-lg p-3.5">
                            <div className="relative rounded overflow-hidden bg-[#F6F3F2] aspect-[4/3]">
                                <img
                                    src={heroShowcaseImage}
                                    alt={`${p.marketplace_name || 'RIYANSH LIVING'} Curated Premium Collection`}
                                    className="w-full h-full object-cover"
                                />
                                <div className="hidden sm:flex items-center gap-2 absolute top-3 left-3 bg-[#FCF9F8]/95 backdrop-blur px-3 py-1.5 rounded border border-[#E9DFD0] text-[10px] font-semibold uppercase tracking-[0.08em] theme-text-accent">
                                    <Award className="w-3.5 h-3.5 theme-text-primary" />
                                    Curated Multi-Category Quality
                                </div>
                            </div>
                            <div className="mt-3.5 flex items-center justify-between px-1.5 pb-1">
                                <div>
                                    <div className="text-[10px] font-semibold uppercase tracking-[0.08em] theme-text-accent">{p.home_provenance_label || 'Multi-Category Provenance'}</div>
                                    <div className="font-serif text-base font-medium text-[#1B1C1C]">{p.home_provenance_title || 'Woodcraft, Brassware, Ceramics, Textiles & Signature Decor'}</div>
                                </div>
                                <Link to="/shops" className="text-xs font-semibold theme-text-primary underline underline-offset-4">
                                    View Shops →
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Primary Brand Trust Strip */}
            <section className="text-white" style={{ backgroundColor: 'var(--brand-primary, #10271D)' }}>
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6 grid grid-cols-2 lg:grid-cols-4 gap-6 text-xs">
                    <div className="flex items-center gap-3">
                        <ShieldCheck className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">Verified Sellers &amp; Brands</div>
                            <div className="text-[#B2CDBD] text-[11px]">KYC-checked independent studios</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Award className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">Multi-Category Curation</div>
                            <div className="text-[#B2CDBD] text-[11px]">Decor, wood, brass, ceramics, gifting &amp; more</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <PackageCheck className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">All-Inclusive Free Shipping</div>
                            <div className="text-[#B2CDBD] text-[11px]">Zero hidden fees + 7-day replacement cover</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Truck className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">Pan-India Dispatch</div>
                            <div className="text-[#B2CDBD] text-[11px]">Live 6-stage order tracking &amp; GST invoices</div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Live Marketplace Sale Events & Celebrations */}
            {(data.events || []).length > 0 && (
                <section className="max-w-[1440px] mx-auto px-4 lg:px-10 pt-12">
                    <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-3 mb-6">
                        <div>
                            <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Limited-Time Festival Offers</p>
                            <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">Celebration Sale Events</h2>
                        </div>
                        <Link to="/marketplace" className="text-xs font-semibold uppercase tracking-[0.08em] text-[#10271D] hover:underline underline-offset-4">
                            Explore Full Catalog →
                        </Link>
                    </div>
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        {(data.events || []).map((ev) => (
                            <Link
                                key={ev.id}
                                to={`/events/${ev.slug}`}
                                className="group artisanal-card rounded-2xl overflow-hidden bg-white hover:shadow-lg transition flex flex-col sm:flex-row"
                            >
                                <div className="sm:w-2/5 aspect-[16/10] sm:aspect-auto bg-[#F6F3F2] relative overflow-hidden shrink-0 flex">
                                    <img
                                        src={ev.poster_image || ev.banner_image || '/images/craft-placeholder.svg'}
                                        alt={ev.title}
                                        className="w-full h-full object-cover group-hover:scale-105 transition duration-500"
                                    />
                                    <span className="absolute top-3 left-3 rounded-full bg-[#765438] text-white px-3 py-1 text-[11px] font-bold shadow">
                                        {ev.discount_percent}% OFF
                                    </span>
                                </div>
                                <div className="p-5 sm:p-6 flex-1 flex flex-col justify-between gap-3">
                                    <div className="space-y-1.5">
                                        <div className="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-[#765438]">
                                            <Sparkles className="w-3.5 h-3.5" /> {ev.badge_label || 'Sale Campaign'}
                                        </div>
                                        <h3 className="font-serif text-2xl font-bold text-[#1B1C1C] group-hover:text-[#10271D]">{ev.title}</h3>
                                        {ev.description && (
                                            <div className="text-xs text-[#424844] line-clamp-2" dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(ev.description) }} />
                                        )}
                                    </div>
                                    <div className="flex items-center justify-between pt-3 border-t border-[#F0EDED] text-xs font-semibold text-[#10271D]">
                                        <span>{ev.products_count || 0} Handcrafted Deals</span>
                                        <span className="inline-flex items-center gap-1">Shop Event <ArrowRight className="w-3.5 h-3.5" /></span>
                                    </div>
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {/* All Categories Slider */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-14">
                <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8">
                    <div>
                        <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">{p.home_categories_eyebrow || 'All Material & Craft Departments'}</p>
                        <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">{p.home_categories_title || 'Explore All Categories'}</h2>
                    </div>
                    <div className="flex items-center gap-2.5 self-start md:self-auto">
                        <button
                            type="button"
                            onClick={() => slideCategories(-1)}
                            aria-label="Scroll categories left"
                            className="h-9 w-9 rounded-full border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:border-[#765438] hover:text-[#10271D] flex items-center justify-center transition"
                        >
                            <ChevronLeft className="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => slideCategories(1)}
                            aria-label="Scroll categories right"
                            className="h-9 w-9 rounded-full border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:border-[#765438] hover:text-[#10271D] flex items-center justify-center transition"
                        >
                            <ChevronRight className="w-4 h-4" />
                        </button>
                        <Link to="/marketplace" className="ml-1 text-xs font-semibold uppercase tracking-[0.08em] text-[#10271D] hover:underline underline-offset-4">
                            All Catalog →
                        </Link>
                    </div>
                </div>

                <div className="relative group/cats">
                    <button
                        type="button"
                        onClick={() => slideCategories(-1)}
                        aria-label="Previous categories"
                        className="hidden sm:flex absolute left-2 top-1/2 -translate-y-1/2 z-10 h-10 w-10 rounded-full border border-[#E9DFD0] bg-white/95 text-[#10271D] shadow-md hover:bg-[#10271D] hover:text-white items-center justify-center transition"
                    >
                        <ChevronLeft className="w-5 h-5" />
                    </button>
                    <div
                        ref={categoryTrackRef}
                        className="flex gap-5 overflow-x-auto scroll-smooth snap-x pb-3 px-1"
                        style={{ scrollbarWidth: 'none' }}
                    >
                        {sliderCategories.map((cat) => (
                            <div
                                key={cat.id}
                                className="group w-[250px] sm:w-[280px] shrink-0 snap-start artisanal-card rounded-xl overflow-hidden hover:border-[#765438]/40 transition flex flex-col justify-between bg-white"
                            >
                                <div>
                                    <Link to={`/marketplace?category=${cat.slug}`} className="block aspect-[16/10] bg-[#F6F3F2] overflow-hidden relative">
                                        <img
                                            src={cat.image_path || '/images/craft-placeholder.svg'}
                                            alt={cat.name}
                                            loading="lazy"
                                            className="w-full h-full object-cover group-hover:scale-[1.04] transition duration-500"
                                        />
                                        {cat.parent?.name && (
                                            <span className="absolute top-2.5 left-2.5 rounded-full bg-[#FCF9F8]/95 border border-[#E9DFD0] px-2.5 py-0.5 text-[10px] font-semibold text-[#765438]">
                                                {cat.parent.name}
                                            </span>
                                        )}
                                    </Link>
                                    <div className="p-4 space-y-1.5">
                                        <div className="flex items-center justify-between text-[10px] font-semibold uppercase tracking-[0.1em] text-[#765438]">
                                            <span>{cat.parent ? 'Sub-category' : 'Department'}</span>
                                            {cat.children?.length > 0 && <span>{cat.children.length} Sub</span>}
                                        </div>
                                        <Link to={`/marketplace?category=${cat.slug}`} className="block font-serif text-lg font-medium text-[#1B1C1C] group-hover:text-[#10271D] truncate">
                                            {cat.name}
                                        </Link>
                                        {cat.description && (
                                            <p className="text-xs text-[#424844] line-clamp-2 leading-relaxed">{cat.description}</p>
                                        )}
                                    </div>
                                </div>
                                <div className="px-4 py-2.5 border-t border-[#F0EDED] flex items-center justify-between text-xs font-semibold text-[#10271D]">
                                    <Link to={`/marketplace?category=${cat.slug}`} className="inline-flex items-center gap-1.5 hover:underline underline-offset-4">
                                        <span>Explore</span>
                                        <ArrowRight className="w-3.5 h-3.5" />
                                    </Link>
                                </div>
                            </div>
                        ))}
                    </div>
                    <button
                        type="button"
                        onClick={() => slideCategories(1)}
                        aria-label="Next categories"
                        className="hidden sm:flex absolute right-2 top-1/2 -translate-y-1/2 z-10 h-10 w-10 rounded-full border border-[#E9DFD0] bg-white/95 text-[#10271D] shadow-md hover:bg-[#10271D] hover:text-white items-center justify-center transition"
                    >
                        <ChevronRight className="w-5 h-5" />
                    </button>
                </div>
            </section>

            {/* Best Seller Products — 4-Column Banner Showcase */}
            {(loading || bestSellers.length > 0) && (
                <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6">
                    <div className="rounded-2xl overflow-hidden border border-[#E9DFD0] bg-white shadow-xs">
                        <div
                            className="px-6 py-6 sm:px-8 sm:py-7 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                            style={{ background: 'linear-gradient(120deg, var(--brand-primary, #10271D) 0%, #263D32 60%, #765438 100%)' }}
                        >
                            <div className="space-y-1.5">
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-[#FFDCC2] text-[#3D2210] px-3 py-0.5 text-[10px] font-bold uppercase tracking-[0.1em]">
                                    <Flame className="w-3.5 h-3.5" /> Most Loved Best Sellers
                                </span>
                                <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-white">
                                    Best Seller Creations — Customer Favorites
                                </h2>
                                <p className="text-xs sm:text-sm text-[#CEE9D9]">
                                    Top-ordered heirloom wooden crafts, brassware &amp; artisanal decor pieces shipped free across India.
                                </p>
                            </div>
                            <Link
                                to="/marketplace?sort=rating"
                                className="inline-flex items-center gap-2 rounded-lg bg-[#FCF9F8] text-[#10271D] px-5 py-2.5 text-xs font-bold uppercase tracking-[0.08em] hover:bg-[#FFDCC2] transition shrink-0 self-start sm:self-auto"
                            >
                                <span>Shop All Best Sellers</span>
                                <ArrowRight className="w-3.5 h-3.5" />
                            </Link>
                        </div>
                        <div className="p-5 sm:p-7 bg-[#FAF7F3]">
                            {loading ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                                    {[1, 2, 3, 4].map((n) => (
                                        <div key={n} className="h-72 rounded-xl bg-[#F0EDED] animate-pulse" />
                                    ))}
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                                    {bestSellers.slice(0, 8).map((product) => (
                                        <ProductCard key={`bs-${product.id}`} product={product} />
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                </section>
            )}

            {/* Category-Wise Product Sliders (All Categories) */}
            {categorySections.map((section) => (
                <CategoryProductSlider key={`cat-sec-${section.category?.id}`} section={section} />
            ))}

            {/* Connoisseur Collections / Featured Products */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10">
                <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
                    <div>
                        <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">{p.home_products_eyebrow || 'Handcrafted Catalogue'}</p>
                        <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">{p.home_products_title || 'Connoisseur Collections'}</h2>
                    </div>
                    <Link to="/marketplace" className="text-xs font-semibold uppercase tracking-[0.08em] text-[#10271D] hover:underline underline-offset-4">
                        View All Catalog →
                    </Link>
                </div>

                {loading ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        {[1, 2, 3, 4].map((n) => (
                            <div key={n} className="h-72 rounded-lg bg-[#F0EDED] animate-pulse" />
                        ))}
                    </div>
                ) : data.featured_products.length === 0 ? (
                    <div className="artisanal-card rounded-lg p-12 text-center space-y-4">
                        <p className="font-serif text-2xl font-medium text-[#1B1C1C]">
                            Curating Fresh Atelier Creations
                        </p>
                        <p className="text-sm text-[#424844] max-w-lg mx-auto">
                            No products are published yet. Registered craft vendors can add individual listings or category-wise bulk catalogs from the Vendor Atelier Dashboard for Super Admin approval.
                        </p>
                        <div className="flex flex-wrap justify-center gap-3 pt-2">
                            <Link to="/marketplace" className="rounded bg-[#10271D] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]">
                                Browse Categories
                            </Link>
                            <Link to="/vendor/dashboard" className="rounded border border-[#765438] text-[#765438] px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#765438]/5">
                                Open Vendor Panel
                            </Link>
                        </div>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        {data.featured_products.map((product) => (
                            <ProductCard key={product.id} product={product} />
                        ))}
                    </div>
                )}
            </section>

            {/* Independent Vendor Storefronts */}
            <section className="bg-[#F6F3F2] border-y border-[#E9DFD0] py-16 my-8">
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10">
                    <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10">
                        <div>
                            <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">{p.home_shops_eyebrow || 'Independent Creator Ateliers'}</p>
                            <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">{p.home_shops_title || "Directly from India's Master Artisans"}</h2>
                        </div>
                        <Link to="/shops" className="text-xs font-semibold uppercase tracking-[0.08em] text-[#10271D] hover:underline underline-offset-4">
                            Browse All Ateliers →
                        </Link>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        {data.featured_shops.map((shop) => (
                            <Link
                                key={shop.id}
                                to={`/shop/${shop.slug}`}
                                className="artisanal-card rounded-lg p-6 hover:border-[#765438]/40 transition flex flex-col justify-between"
                            >
                                <div>
                                    <div className="flex items-center justify-between mb-4">
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-[#CEE9D9]/60 text-[#10271D] px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider">
                                            Verified Atelier
                                        </span>
                                        <span className="text-xs font-semibold text-[#765438]">
                                            ★ {Number(shop.rating_avg || 0).toFixed(1)}
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-4">
                                        <div className="h-14 w-14 rounded-lg bg-[#FCF9F8] border border-[#E9DFD0] text-[#10271D] flex items-center justify-center font-serif text-xl font-bold shrink-0 overflow-hidden">
                                            {shop.logo_path ? (
                                                <img src={shop.logo_path} alt={shop.name} className="w-full h-full object-contain" />
                                            ) : (
                                                shop.name.charAt(0)
                                            )}
                                        </div>
                                        <div>
                                            <h3 className="font-serif text-xl font-medium text-[#1B1C1C]">{shop.name}</h3>
                                            <p className="text-xs text-[#765438] mt-0.5">{shop.city}, {shop.state}</p>
                                        </div>
                                    </div>
                                    <p className="text-xs text-[#424844] mt-4 line-clamp-2 leading-relaxed">{shop.tagline || shop.description}</p>
                                </div>
                                <div className="mt-5 pt-3.5 border-t border-[#F0EDED] flex items-center justify-between text-xs font-semibold text-[#10271D]">
                                    <span className="font-mono text-[11px] text-[#727974]">/shop/{shop.slug}</span>
                                    <span className="uppercase tracking-wider">Visit Storefront →</span>
                                </div>
                            </Link>
                        ))}
                    </div>
                </div>
            </section>

            {/* Dynamic Admin Promo Cards (if published via CMS Panel) */}
            {promoCards.length > 0 && (
                <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6">
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        {promoCards.map((card) => (
                            <div key={card.id} className="artisanal-card rounded-xl overflow-hidden flex flex-col justify-between">
                                {card.image_path && (
                                    <img src={card.image_path} alt={card.title} className="w-full h-44 object-cover" />
                                )}
                                <div className="p-6 space-y-2 flex-1">
                                    {card.subtitle && (
                                        <div className="text-[10px] uppercase tracking-[0.14em] text-[#765438] font-semibold">{card.subtitle}</div>
                                    )}
                                    <h3 className="font-serif text-xl font-semibold text-[#1B1C1C]">{card.title}</h3>
                                    <p className="text-xs text-[#424844] leading-relaxed">{card.content}</p>
                                </div>
                                {card.cta_label && card.cta_url && (
                                    <div className="px-6 pb-5">
                                        <Link to={card.cta_url} className="inline-block rounded bg-[#10271D] text-white px-4 py-2 text-xs font-semibold">
                                            {card.cta_label} →
                                        </Link>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </section>
            )}

            {/* Recently Viewed Crafts */}
            <RecentlyViewedSection />

            {/* Multi-Category Future-Ready Seller & Premium Collections Showcase */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6">
                <div className="artisanal-card rounded-2xl p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6 border-[#E9DFD0]">
                    <div className="space-y-2 max-w-2xl">
                        <span className="text-[10px] font-bold uppercase tracking-[0.14em] theme-text-accent">
                            Built For Expanding Premium Product Lines
                        </span>
                        <h3 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">
                            One Curated Marketplace For Every Craft &amp; Lifestyle Discipline
                        </h3>
                        <p className="text-xs sm:text-sm text-[#424844] leading-relaxed">
                            Beyond signature woodcraft and cotton macrame, sellers can launch premium ceramics, hammered brassware, handloom table linens, lighting accents, organic wellness gifts, and future categories seamlessly.
                        </p>
                    </div>
                    <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-[11px] font-semibold text-[#1B1C1C] shrink-0">
                        {[
                            'Wooden & Heritage Decor',
                            'Macrame & Woven Textiles',
                            'Brass & Metal Artifacts',
                            'Studio Ceramics & Pottery',
                            'Festive & Spiritual Accents',
                            'Luxury Gifting & Lifestyle',
                        ].map((tag) => (
                            <div key={tag} className="rounded-lg border border-[#E9DFD0] bg-[#FAF7F3] px-3 py-2 flex items-center gap-1.5">
                                <CheckCircle2 className="w-3.5 h-3.5 theme-text-primary shrink-0" />
                                <span className="truncate">{tag}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* Primary Seller CTA Banner */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6">
                <div className="rounded-lg text-white p-8 sm:p-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6" style={{ backgroundColor: 'var(--brand-primary, #10271D)' }}>
                    <div className="space-y-2 max-w-2xl">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#EBBE9B]">
                            {p.home_cta_eyebrow || 'Grow Your Brand Across Multiple Product Categories'}
                        </div>
                        <h3 className="font-serif text-2xl sm:text-3xl font-medium text-white">
                            {p.home_cta_title || 'Launch Your Store & Sell Premium Products on RIYANSH LIVING'}
                        </h3>
                        <p className="text-xs sm:text-sm text-[#B2CDBD] leading-relaxed">
                            {p.home_cta_desc || 'Sell home decor, wooden crafts, ceramics, brassware, textiles, gifting, or new lifestyle categories nationwide — with ₹0 subscription fee, instant Excel bulk QC upload, 4×6 courier labels, and direct Bank Transfer settlements.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3 shrink-0">
                        <Link
                            to="/register/vendor"
                            style={{ backgroundColor: 'var(--brand-accent, #765438)' }}
                            className="rounded hover:opacity-90 text-white px-6 py-3 text-xs font-semibold uppercase tracking-[0.08em] transition"
                        >
                            Become a Seller / Open Free Shop
                        </Link>
                        <Link
                            to="/shops"
                            className="rounded border border-white/30 text-white px-6 py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-white/10 transition"
                        >
                            Browse Ateliers
                        </Link>
                    </div>
                </div>
            </section>

            {/* Mobile App Download Section (Android APK & iOS) */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6">
                <div className="artisanal-card rounded-2xl p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6 border-[#E9DFD0] bg-white">
                    <div className="space-y-2 max-w-2xl">
                        <div className="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.14em] theme-text-accent">
                            <Smartphone className="w-3.5 h-3.5" /> Official Android &amp; iOS Apps
                        </div>
                        <h3 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">
                            Shop &amp; Track Orders Faster on the {p.marketplace_name || 'RIYANSH LIVING'} App
                        </h3>
                        <p className="text-xs sm:text-sm text-[#424844] leading-relaxed">
                            Download our Android `.apk` installer directly or access our iOS App experience for live order tracking, GST invoices, Cashfree UPI checkout, and seller dispatch controls.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3 shrink-0">
                        <a
                            href={p.android_app_url || '/downloads/riyanshliving-live.apk'}
                            download="riyanshliving-live.apk"
                            style={{ backgroundColor: 'var(--brand-primary, #10271D)' }}
                            className="inline-flex items-center gap-2 rounded-xl text-white px-5 py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:opacity-90 transition shadow-xs"
                        >
                            <Download className="w-4 h-4" />
                            <span>Android APK Download</span>
                        </a>
                        {p.ios_app_url && p.ios_app_url.startsWith('http') ? (
                            <a
                                href={p.ios_app_url}
                                target="_blank"
                                rel="noreferrer"
                                style={{ borderColor: 'var(--brand-accent, #765438)', color: 'var(--brand-accent, #765438)' }}
                                className="inline-flex items-center gap-2 rounded-xl border bg-white px-5 py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#FAF6F0] transition"
                            >
                                <Smartphone className="w-4 h-4" />
                                <span>iOS App Download</span>
                            </a>
                        ) : (
                            <Link
                                to={p.ios_app_url || '/download-app?os=ios'}
                                style={{ borderColor: 'var(--brand-accent, #765438)', color: 'var(--brand-accent, #765438)' }}
                                className="inline-flex items-center gap-2 rounded-xl border bg-white px-5 py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#FAF6F0] transition"
                            >
                                <Smartphone className="w-4 h-4" />
                                <span>iOS App Download</span>
                            </Link>
                        )}
                    </div>
                </div>
            </section>

            {/* Editorial Quality & Luxury Living Manifesto */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-14 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div className="lg:col-span-6">
                    <div className="artisanal-card rounded-lg p-3">
                        <img
                            src="/images/categories/wall-decor-art.jpg"
                            alt="Premium Multi-Category Home Decor & Craftsmanship"
                            className="w-full h-80 object-cover rounded"
                        />
                    </div>
                </div>
                <div className="lg:col-span-6 space-y-5">
                    <p className="text-[11px] font-semibold uppercase tracking-[0.14em] theme-text-accent">{p.home_manifesto_eyebrow || 'Our Multi-Category Quality Charter'}</p>
                    <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] leading-snug">
                        {p.home_manifesto_title || 'Elevated Everyday Living Across Craft & Modern Categories'}
                    </h2>
                    <p className="text-sm text-[#424844] leading-relaxed">
                        {p.home_manifesto_desc || 'RIYANSH LIVING brings verified sellers from diverse craft, decor, wellness, and boutique lifestyle disciplines under one roof — pairing museum-grade finish with all-inclusive customer pricing.'}
                    </p>
                    <div className="grid grid-cols-2 gap-4 pt-2 border-t border-[#E9DFD0]">
                        <div>
                            <div className="font-serif text-2xl font-semibold theme-text-primary">Multi-Category</div>
                            <div className="text-xs font-semibold text-[#1B1C1C] mt-0.5">Curated Luxury &amp; Artisanal Range</div>
                            <div className="text-[11px] text-[#727974]">Wood, brass, ceramics, textiles, wellness &amp; gifting</div>
                        </div>
                        <div>
                            <div className="font-serif text-2xl font-semibold theme-text-accent">7-Day</div>
                            <div className="text-xs font-semibold text-[#1B1C1C] mt-0.5">Replacement Assurance</div>
                            <div className="text-[11px] text-[#727974]">Protected transit &amp; quality guarantee</div>
                        </div>
                    </div>
                </div>
            </section>

        </div>
    );
}
