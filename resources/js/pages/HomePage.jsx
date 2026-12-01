import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, CheckCircle2, ShieldCheck, Sparkles, Store, Truck, Award, PackageCheck } from 'lucide-react';
import api, { formatINR } from '../api/client';
import ProductCard from '../components/ProductCard';
import RecentlyViewedSection from '../components/RecentlyViewedSection';
import { sanitizeRichHtml } from '../components/RichTextEditor';
import { applySeoMeta } from '../utils/seo';

export default function HomePage() {
    const [data, setData] = useState({
        categories: [],
        featured_shops: [],
        featured_products: [],
        cms_blocks: [],
        events: [],
        platform: {},
    });
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        applySeoMeta({
            title: 'RIYANSH LIVING — Handcrafted Indian Wooden Decor & Macrame Marketplace',
            description: 'Discover authentic solid wood crafts, 4mm cotton macrame decor, and verified independent Indian artisan studios on RIYANSH LIVING.',
            canonicalPath: '/',
        });
        api.get('/marketplace/home')
            .then((homeRes) => {
                setData(homeRes.data);
                const pf = homeRes.data?.platform;
                if (pf) {
                    applySeoMeta({
                        title: pf.seo_default_title || 'RIYANSH LIVING — Handcrafted Indian Wooden Decor & Macrame Marketplace',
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
            title: p.home_hero_heading || 'Handcrafted Warmth for Mindful Homes',
            subtitle: 'ETHICAL INDIAN WOODCRAFT & FIBER ARTS',
            content: 'Elevate your sanctuaries with heirloom teakwood vessels, carved walnut desk fixtures, and tactile bohemian macrame hangings crafted by verified Indian ateliers.',
            cta_label: 'Explore Collection',
            cta_url: '/marketplace',
        };
    const promoCards = (data.cms_blocks || []).filter((b) => b.block_type === 'promo_card');

    const heroShowcaseImage =
        hero.image_path ||
        data.featured_products?.[0]?.images?.[0]?.image_path ||
        data.categories?.[0]?.image_path ||
        '/images/products/macrame-4mm-main.jpg';

    return (
        <div className="bg-[#FCF9F8]">
            {/* Asymmetric Editorial Hero */}
            <section className="relative overflow-hidden border-b border-[#E9DFD0] bg-gradient-to-br from-[#FCF9F8] via-[#F8F5EF] to-[#F0EDED]">
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-14 sm:py-20 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                    <div className="lg:col-span-7 space-y-6">
                        <span className="inline-flex items-center gap-2 rounded-full bg-[#FFDCC2] text-[#765438] px-3.5 py-1.5 text-[11px] font-semibold tracking-[0.08em] uppercase">
                            <Sparkles className="w-3.5 h-3.5" />
                            {hero.subtitle || 'ETHICAL INDIAN WOODCRAFT & FIBER ARTS'}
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
                                className="inline-flex items-center gap-2 rounded bg-[#10271D] text-white px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] transition shadow-xs"
                            >
                                <span>{hero.cta_label || 'Explore Collection'}</span>
                                <ArrowRight className="w-4 h-4" />
                            </Link>
                            <Link
                                to="/shops"
                                className="inline-flex items-center gap-2 rounded border border-[#765438] text-[#765438] bg-white/70 px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#765438]/5 transition"
                            >
                                <Store className="w-4 h-4" />
                                <span>Explore Artisan Shops</span>
                            </Link>
                        </div>

                        <div className="flex items-center gap-4 pt-5 border-t border-[#E9DFD0]">
                            <div className="flex -space-x-2 overflow-hidden">
                                <img src="/images/categories/macrame-products.jpg" alt="" className="inline-block h-9 w-9 rounded-full ring-2 ring-[#FCF9F8] object-cover" />
                                <img src="/images/categories/wooden-desk-organizer.jpg" alt="" className="inline-block h-9 w-9 rounded-full ring-2 ring-[#FCF9F8] object-cover" />
                                <img src="/images/categories/wall-decor-art.jpg" alt="" className="inline-block h-9 w-9 rounded-full ring-2 ring-[#FCF9F8] object-cover" />
                            </div>
                            <div className="text-xs text-[#424844]">
                                <div className="font-semibold text-[#1B1C1C]">Independent Craft Studios Across India</div>
                                <div>Hand-turned woodwork &amp; 4mm cotton macrame decor</div>
                            </div>
                        </div>
                    </div>

                    <div className="lg:col-span-5">
                        <div className="relative artisanal-card rounded-lg p-3.5">
                            <div className="relative rounded overflow-hidden bg-[#F6F3F2] aspect-[4/3]">
                                <img
                                    src={heroShowcaseImage}
                                    alt="RIYANSH LIVING Wooden & Macrame Crafts"
                                    className="w-full h-full object-cover"
                                />
                                <div className="hidden sm:flex items-center gap-2 absolute top-3 left-3 bg-[#FCF9F8]/95 backdrop-blur px-3 py-1.5 rounded border border-[#E9DFD0] text-[10px] font-semibold uppercase tracking-[0.08em] text-[#765438]">
                                    <Award className="w-3.5 h-3.5 text-[#263D32]" />
                                    Natural Cotton &amp; Seasoned Wood
                                </div>
                            </div>
                            <div className="mt-3.5 flex items-center justify-between px-1.5 pb-1">
                                <div>
                                    <div className="text-[10px] font-semibold uppercase tracking-[0.08em] text-[#765438]">{p.home_provenance_label || 'Craft Provenance'}</div>
                                    <div className="font-serif text-base font-medium text-[#1B1C1C]">{p.home_provenance_title || 'Solid Sheesham & 4mm Cotton Cord'}</div>
                                </div>
                                <Link to="/shops" className="text-xs font-semibold text-[#10271D] underline underline-offset-4">
                                    View Shops →
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Forest Green Artisanal Trust Strip */}
            <section className="bg-[#10271D] text-white">
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6 grid grid-cols-2 lg:grid-cols-4 gap-6 text-xs">
                    <div className="flex items-center gap-3">
                        <ShieldCheck className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">Verified Artisans</div>
                            <div className="text-[#B2CDBD] text-[11px]">KYC-checked independent studios</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Award className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">100% Handcrafted</div>
                            <div className="text-[#B2CDBD] text-[11px]">Natural timber &amp; pure cotton cord</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <PackageCheck className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">Safe Eco Packaging</div>
                            <div className="text-[#B2CDBD] text-[11px]">7-day transit replacement cover</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Truck className="w-5 h-5 text-[#CEE9D9] shrink-0" />
                        <div>
                            <div className="font-semibold tracking-wider uppercase text-[11px]">Pan-India Dispatch</div>
                            <div className="text-[#B2CDBD] text-[11px]">Live order &amp; AWB tracking</div>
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

            {/* Curated Craft Categories */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-16">
                <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10">
                    <div>
                        <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">{p.home_categories_eyebrow || 'Material Specialties'}</p>
                        <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] mt-1">{p.home_categories_title || 'Curated Craft Categories'}</h2>
                    </div>
                    <p className="text-xs sm:text-sm text-[#424844] max-w-md">
                        {p.home_categories_desc || 'Explore artisanal lineages classified by raw medium, wood grain character, and traditional macrame knotting techniques.'}
                    </p>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    {data.categories.map((cat) => (
                        <div
                            key={cat.id}
                            className="group artisanal-card rounded-lg overflow-hidden hover:border-[#765438]/40 transition flex flex-col justify-between"
                        >
                            <div>
                                <Link to={`/marketplace?category=${cat.slug}`} className="block aspect-[16/10] bg-[#F6F3F2] overflow-hidden">
                                    <img
                                        src={cat.image_path || '/images/craft-placeholder.svg'}
                                        alt={cat.name}
                                        loading="lazy"
                                        className="w-full h-full object-cover group-hover:scale-[1.03] transition duration-500"
                                    />
                                </Link>
                                <div className="p-5 space-y-2.5">
                                    <div className="flex items-center justify-between text-[10px] font-semibold uppercase tracking-[0.1em] text-[#765438]">
                                        <span>Craft Department</span>
                                        <span>{(cat.children?.length || 0)} Sub-categories</span>
                                    </div>
                                    <Link to={`/marketplace?category=${cat.slug}`} className="block font-serif text-xl font-medium text-[#1B1C1C] group-hover:text-[#10271D]">
                                        {cat.name}
                                    </Link>
                                    {cat.description && (
                                        <p className="text-xs text-[#424844] line-clamp-2 leading-relaxed">{cat.description}</p>
                                    )}
                                    {cat.children?.length > 0 && (
                                        <div className="flex flex-wrap gap-1.5 pt-2">
                                            {cat.children.map((child) => (
                                                <Link
                                                    key={child.id}
                                                    to={`/marketplace?category=${child.slug}`}
                                                    className="text-[11px] px-2.5 py-1 rounded bg-[#FCF9F8] border border-[#E9DFD0] text-[#424844] hover:bg-[#10271D] hover:text-white hover:border-[#10271D] transition"
                                                >
                                                    {child.name}
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </div>
                            <div className="px-5 py-3 border-t border-[#F0EDED] flex items-center justify-between text-xs font-semibold text-[#10271D]">
                                <Link to={`/marketplace?category=${cat.slug}`} className="inline-flex items-center gap-1.5 hover:underline underline-offset-4">
                                    <span>Explore Collection</span>
                                    <ArrowRight className="w-3.5 h-3.5" />
                                </Link>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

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

            {/* Dark Forest Green Atelier CTA Banner */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-6">
                <div className="rounded-lg bg-[#10271D] text-white p-8 sm:p-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                    <div className="space-y-2 max-w-2xl">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#EBBE9B]">
                            {p.home_cta_eyebrow || 'Are you an Indian Artisan or Craft Studio?'}
                        </div>
                        <h3 className="font-serif text-2xl sm:text-3xl font-medium text-white">
                            {p.home_cta_title || 'Open Your Digital Atelier on RIYANSH LIVING'}
                        </h3>
                        <p className="text-xs sm:text-sm text-[#B2CDBD] leading-relaxed">
                            {p.home_cta_desc || 'Access pan-India patrons with an independent shop URL, bulk catalog upload, courier shipment tracking, and zero subscription fee — pay only a transparent Platform Charge per sale.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3 shrink-0">
                        <Link
                            to="/register/vendor"
                            className="rounded bg-[#765438] hover:bg-[#5F4026] text-white px-6 py-3 text-xs font-semibold uppercase tracking-[0.08em] transition"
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

            {/* Editorial Craft Manifesto */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-14 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div className="lg:col-span-6">
                    <div className="artisanal-card rounded-lg p-3">
                        <img
                            src="/images/categories/wall-decor-art.jpg"
                            alt="Hand-turned woodcraft & cotton macrame"
                            className="w-full h-80 object-cover rounded"
                        />
                    </div>
                </div>
                <div className="lg:col-span-6 space-y-5">
                    <p className="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#765438]">{p.home_manifesto_eyebrow || 'Our Living Craft Manifesto'}</p>
                    <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] leading-snug">
                        {p.home_manifesto_title || 'Honoring the Spirit of Hand-Turned Wood & Loom'}
                    </h2>
                    <p className="text-sm text-[#424844] leading-relaxed">
                        {p.home_manifesto_desc || 'In an era of mass-manufactured particle board, RIYANSH LIVING preserves authentic Indian artisanry. Every wood organizer and 4mm cotton macrame piece is crafted cleanly for durable daily living.'}
                    </p>
                    <div className="grid grid-cols-2 gap-4 pt-2 border-t border-[#E9DFD0]">
                        <div>
                            <div className="font-serif text-2xl font-semibold text-[#10271D]">100%</div>
                            <div className="text-xs font-semibold text-[#1B1C1C] mt-0.5">Handcrafted Materials</div>
                            <div className="text-[11px] text-[#727974]">Seasoned timber &amp; pure cotton cord</div>
                        </div>
                        <div>
                            <div className="font-serif text-2xl font-semibold text-[#765438]">7-Day</div>
                            <div className="text-xs font-semibold text-[#1B1C1C] mt-0.5">Replacement Assurance</div>
                            <div className="text-[11px] text-[#727974]">Protected transit &amp; craft guarantee</div>
                        </div>
                    </div>
                </div>
            </section>

        </div>
    );
}
