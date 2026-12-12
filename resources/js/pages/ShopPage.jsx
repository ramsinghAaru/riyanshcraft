import React, { useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import {
    AlertCircle,
    Award,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Eye,
    Handshake,
    Heart,
    LayoutGrid,
    List,
    Mail,
    MapPin,
    MessageSquare,
    PenTool,
    Phone,
    Plus,
    Quote,
    RefreshCw,
    Search,
    Share2,
    ShieldCheck,
    ShoppingBag,
    Sparkles,
    Star,
    Store,
    Truck,
} from 'lucide-react';
import api, { formatINR, getWebsitePrices } from '../api/client';
import { useAuth } from '../context/AuthContext';
import SocialShareBar from '../components/SocialShareBar';
import { applySeoMeta } from '../utils/seo';
import PngIcon from '../components/PngIcon';

export default function ShopPage() {
    const { slug } = useParams();
    const { user, refreshCartCount, notify } = useAuth();
    const [shop, setShop] = useState(null);
    const [featuredProducts, setFeaturedProducts] = useState([]);
    const [products, setProducts] = useState([]);
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0, from: 0, to: 0 });
    const [categories, setCategories] = useState([]);

    const [activeTab, setActiveTab] = useState('all'); // 'all' | category slug | 'reviews' | 'policies'
    const [searchText, setSearchText] = useState('');
    const [debouncedSearch, setDebouncedSearch] = useState('');
    const [sortBy, setSortBy] = useState('featured');
    const [viewMode, setViewMode] = useState('grid');
    const [page, setPage] = useState(1);

    const [following, setFollowing] = useState(false);
    const [shopReviewRating, setShopReviewRating] = useState(5);
    const [shopReviewTitle, setShopReviewTitle] = useState('');
    const [shopReviewComment, setShopReviewComment] = useState('');
    const [shopReviewBusy, setShopReviewBusy] = useState(false);
    const [unavailable, setUnavailable] = useState(null);
    const [loading, setLoading] = useState(true);

    const reviewsRef = useRef(null);
    const policiesRef = useRef(null);
    const catalogRef = useRef(null);
    const viewedShopIdRef = useRef(null);

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(searchText.trim());
            setPage(1);
        }, 250);
        return () => clearTimeout(timer);
    }, [searchText]);

    useEffect(() => {
        setLoading(true);
        const categoryParam = activeTab !== 'all' && activeTab !== 'reviews' && activeTab !== 'policies' ? activeTab : '';
        api.get(`/shops/${slug}`, {
            params: {
                ...(categoryParam ? { category: categoryParam } : {}),
                ...(debouncedSearch ? { q: debouncedSearch } : {}),
                sort: sortBy,
                page,
            },
        })
            .then(({ data }) => {
                setShop(data.shop);
                setFollowing(Boolean(data.is_liked));
                setFeaturedProducts(data.featured_products || []);
                setProducts(data.products?.data || []);
                setMeta({
                    current_page: Number(data.products?.current_page || 1),
                    last_page: Math.max(1, Number(data.products?.last_page || 1)),
                    total: Number(data.products?.total || 0),
                    from: Number(data.products?.from || 0),
                    to: Number(data.products?.to || 0),
                });
                setCategories(data.categories || []);
                setUnavailable(null);
                if (data.shop && viewedShopIdRef.current !== data.shop.id) {
                    viewedShopIdRef.current = data.shop.id;
                    api.post(`/marketplace/shops/${data.shop.id}/view`)
                        .then((res) => {
                            const updatedViews = res.data?.views_count;
                            if (typeof updatedViews === 'number') {
                                setShop((curr) => (curr && curr.id === data.shop.id ? { ...curr, views_count: updatedViews } : curr));
                            }
                        })
                        .catch(() => {});
                }
                if (data.shop) {
                    applySeoMeta({
                        title: data.shop.meta_title || `${data.shop.name} — Artisan Atelier on RIYANSH LIVING`,
                        description: data.shop.meta_description || data.shop.tagline || data.shop.description || `Explore handcrafted creations by ${data.shop.name} in ${data.shop.city}, ${data.shop.state}.`,
                        keywords: data.shop.meta_keywords || `${data.shop.name}, ${data.shop.city} craft shop, handmade decor India, Riyansh Living`,
                        canonicalPath: `/shop/${data.shop.slug}`,
                        image: data.shop.og_image || `/og/render.png?type=shop&slug=${encodeURIComponent(data.shop.slug)}`,
                    });
                }
            })
            .catch((err) => {
                setUnavailable({
                    message: err.response?.data?.message || 'This vendor shop is currently unavailable.',
                    shop: err.response?.data?.shop,
                });
            })
            .finally(() => setLoading(false));
    }, [slug, activeTab, debouncedSearch, sortBy, page]);

    const handleAddToCart = async (product) => {
        if (!user) {
            notify('Please sign in to add handcrafted pieces to your atelier bag.', 'error');
            return;
        }
        try {
            await api.post('/customer/cart', { product_id: product.id, quantity: 1 });
            refreshCartCount();
            notify(`Added "${product.name}" to your atelier bag.`);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to add item to bag', 'error');
        }
    };

    const handleWishlist = async (product) => {
        if (!user) {
            notify('Sign in to save favorites to your wishlist.', 'error');
            return;
        }
        try {
            const { data } = await api.post('/customer/wishlist/toggle', { product_id: product.id });
            notify(data.message);
        } catch {
            notify('Could not update wishlist', 'error');
        }
    };

    const handleShareShop = () => {
        if (navigator?.clipboard?.writeText) {
            navigator.clipboard.writeText(window.location.href);
        }
        notify('Storefront link copied to clipboard.');
    };

    const handleFollow = async () => {
        if (!user) {
            notify('Sign in to like and follow this artisan studio.', 'error');
            return;
        }
        if (!shop?.id) return;
        try {
            const { data } = await api.post(`/customer/shops/${shop.id}/like`);
            setFollowing(Boolean(data.liked));
            setShop((curr) => (curr ? { ...curr, likes_count: Number(data.likes_count ?? curr.likes_count ?? 0) } : curr));
            notify(data.message);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to update studio like', 'error');
        }
    };

    const handleShopReviewSubmit = async (e) => {
        e.preventDefault();
        if (!user || !shop?.id) {
            notify('Please sign in to post a review for this atelier.', 'error');
            return;
        }
        setShopReviewBusy(true);
        try {
            const { data } = await api.post(`/customer/shops/${shop.id}/reviews`, {
                rating: shopReviewRating,
                title: shopReviewTitle.trim() || null,
                comment: shopReviewComment.trim() || null,
            });
            setShopReviewTitle('');
            setShopReviewComment('');
            notify(data.message || 'Vendor review saved!');
            setShop((curr) => {
                if (!curr) return curr;
                const existing = Array.isArray(curr.reviews) ? curr.reviews.filter((r) => r.id !== data.review?.id) : [];
                return {
                    ...curr,
                    rating_avg: data.rating_avg ?? curr.rating_avg,
                    rating_count: data.rating_count ?? curr.rating_count,
                    reviews: data.review ? [data.review, ...existing] : existing,
                };
            });
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to save review', 'error');
        } finally {
            setShopReviewBusy(false);
        }
    };

    const scrollToSection = (section) => {
        setActiveTab(section);
        if (section === 'reviews') {
            reviewsRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else if (section === 'policies') {
            policiesRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else {
            setPage(1);
        }
    };

    if (loading && !shop) {
        return (
            <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-16 space-y-6">
                <div className="h-72 rounded-xl bg-[#F0EDED] animate-pulse" />
                <div className="h-32 rounded-xl bg-[#F6F3F2] animate-pulse" />
            </div>
        );
    }

    if (unavailable) {
        return (
            <div className="max-w-2xl mx-auto px-4 py-20 text-center">
                <div className="artisanal-card rounded-xl p-10 space-y-4">
                    <AlertCircle className="w-12 h-12 text-[#765438] mx-auto" />
                    <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">
                        {unavailable.shop?.name || 'Atelier Unavailable'}
                    </h1>
                    <p className="text-sm text-[#424844] leading-relaxed">{unavailable.message}</p>
                    <Link to="/marketplace" className="inline-block rounded bg-[#10271D] text-white px-7 py-3 text-xs font-semibold uppercase tracking-wider">
                        Return to RIYANSH LIVING Marketplace
                    </Link>
                </div>
            </div>
        );
    }

    const accent = shop.settings?.accent_color || '#10271D';
    const vendor = shop.vendor_profile || shop.vendorProfile || {};
    const bannerBg = shop.banner_path || '/images/categories/wall-decor-art.jpg';
    const totalCount = Number(shop.products_count ?? meta.total ?? products.length);
    const reviews = Array.isArray(shop.reviews) ? shop.reviews : [];

    return (
        <div className="bg-[#FCF9F8] pb-16">
            {/* Atelier Hero & Workshop Panorama */}
            <section className="relative w-full">
                <div className="relative h-[300px] sm:h-[360px] md:h-[420px] w-full overflow-hidden bg-[#272319]">
                    <img
                        src={bannerBg}
                        alt={shop.name}
                        className="w-full h-full object-cover opacity-85 scale-[1.02] transition-transform duration-700"
                    />
                    <div
                        className="absolute inset-0"
                        style={{
                            background: `linear-gradient(to top, ${accent}E6 0%, ${accent}66 55%, rgba(16,39,29,0.22) 100%)`,
                        }}
                    />

                    {/* Provenance Micro-Tag on Hero */}
                    <div className="max-w-[1440px] mx-auto relative h-full">
                        <div className="absolute top-6 left-4 lg:left-10 flex items-center gap-2 bg-white/90 backdrop-blur-md px-3.5 py-1.5 rounded-full shadow-sm">
                            <span className="w-2 h-2 rounded-full bg-[#765438] animate-pulse" />
                            <span className="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#765438]">
                                Verified Atelier • {shop.city || 'India'} {vendor.vendor_code ? `#${vendor.vendor_code}` : ''}
                            </span>
                        </div>

                        {shop.settings?.announcement_text && (
                            <div className="hidden md:flex absolute top-6 right-10 items-center gap-2 bg-[#10271D]/85 text-[#CEE9D9] backdrop-blur px-3.5 py-1.5 rounded-full text-[11px] font-semibold tracking-wider uppercase">
                                <Sparkles className="w-3.5 h-3.5 text-[#EBBE9B]" />
                                <span>{shop.settings.announcement_text}</span>
                            </div>
                        )}

                        <div className="hidden md:flex absolute bottom-28 right-10 items-center gap-2 text-white/95 text-[11px] font-semibold uppercase tracking-[0.08em]">
                            <CheckCircle2 className="w-4 h-4 text-[#EBBE9B]" />
                            <span>Handcrafted Verified • Direct Independent Studio</span>
                        </div>
                    </div>
                </div>

                {/* Atelier Master Profile Anchor Card */}
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 -mt-20 md:-mt-24 relative z-10">
                    <div className="bg-white rounded-xl border border-[#E9DFD0] shadow-md p-6 md:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        {/* Left: Avatar, Badges & Titles */}
                        <div className="flex flex-col sm:flex-row items-start sm:items-center gap-5">
                            <div className="relative shrink-0">
                                <div className="w-24 h-24 md:w-28 md:h-28 rounded-full overflow-hidden bg-[#F6F3F2] border-4 border-[#FCF9F8] shadow-inner flex items-center justify-center font-serif text-3xl font-bold text-[#10271D]">
                                    {shop.logo_path ? (
                                        <img src={shop.logo_path} alt={shop.name} className="w-full h-full object-contain bg-white" />
                                    ) : (
                                        shop.name.charAt(0)
                                    )}
                                </div>
                                <div
                                    className="absolute -bottom-1 -right-1 bg-[#10271D] text-white w-8 h-8 rounded-full flex items-center justify-center shadow-sm border-2 border-white"
                                    title="Verified Artisan"
                                >
                                    <Award className="w-4 h-4 text-[#EBBE9B]" />
                                </div>
                            </div>

                            <div className="flex flex-col min-w-0">
                                <div className="flex flex-wrap items-center gap-2 mb-1">
                                    <h1 className="font-serif text-2xl sm:text-3xl font-semibold text-[#10271D] tracking-tight">
                                        {shop.name}
                                    </h1>
                                    <span className="inline-flex items-center gap-1 bg-[#FFDCC2] text-[#5F4026] px-2.5 py-0.5 rounded-full text-[11px] font-bold">
                                        <ShieldCheck className="w-3 h-3" /> Verified Artisan
                                    </span>
                                </div>
                                <p className="text-sm text-[#765438] font-medium">
                                    {shop.tagline || 'Handcrafted Indian Atelier'} • {shop.city}, {shop.state} {shop.pincode ? `- ${shop.pincode}` : ''}
                                </p>

                                {/* Atelier Metrics */}
                                <div className="flex flex-wrap items-center gap-y-1.5 gap-x-4 mt-3 text-xs text-[#424844]">
                                    <div className="flex items-center gap-1.5">
                                        <PngIcon name="star" size={15} />
                                        <span className="font-semibold text-[#1B1C1C]">{Number(shop.rating_avg || 0).toFixed(2)}</span>
                                        <span>({shop.rating_count || reviews.length} Patron Reviews)</span>
                                    </div>
                                    <span className="w-1 h-1 rounded-full bg-[#C2C8C3]" />
                                    <div className="flex items-center gap-1.5">
                                        <PngIcon name="shops" size={15} />
                                        <span className="font-semibold text-[#1B1C1C]">{totalCount}</span> Active Creations
                                    </div>
                                    <span className="w-1 h-1 rounded-full bg-[#C2C8C3]" />
                                    <div className="flex items-center gap-1.5 text-[#10271D]">
                                        <PngIcon name="view" size={15} />
                                        <span className="font-semibold">{Number(shop.views_count || 0)}</span> Views
                                    </div>
                                    <span className="w-1 h-1 rounded-full bg-[#C2C8C3]" />
                                    <div className="flex items-center gap-1.5 text-[#BA1A1A]">
                                        <PngIcon name={following ? 'wishlist-active' : 'like'} size={15} />
                                        <span className="font-semibold">{Number(shop.likes_count || 0)}</span> Likes
                                    </div>
                                    <span className="w-1 h-1 rounded-full bg-[#C2C8C3]" />
                                    <div className="flex items-center gap-1 text-[#10271D]">
                                        <Truck className="w-3.5 h-3.5" />
                                        <span className="font-semibold">Direct Artisan Dispatch</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Right: Actions & Provenance Details */}
                        <div className="flex flex-col sm:flex-row lg:flex-col items-start lg:items-end justify-between gap-4 pt-4 lg:pt-0 border-t lg:border-t-0 border-[#F0EDED]">
                            <div className="flex items-center gap-2.5 w-full sm:w-auto">
                                <button
                                    type="button"
                                    onClick={handleFollow}
                                    className={`flex-1 sm:flex-none flex items-center justify-center gap-1.5 font-semibold text-xs uppercase tracking-wider px-5 py-2.5 rounded-lg transition shadow-xs ${
                                        following
                                            ? 'bg-[#BA1A1A] text-white hover:bg-[#991515]'
                                            : 'bg-[#10271D] text-white hover:bg-[#263D32]'
                                    }`}
                                >
                                    <PngIcon name={following ? 'wishlist-active' : 'wishlist'} size={18} />
                                    <span>{following ? `Liked (${Number(shop.likes_count || 0)})` : `Like Atelier (${Number(shop.likes_count || 0)})`}</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => policiesRef.current?.scrollIntoView({ behavior: 'smooth' })}
                                    className="flex items-center justify-center gap-1.5 bg-[#F6F3F2] text-[#765438] font-semibold text-xs px-4 py-2.5 rounded-lg hover:bg-[#F0EDED] transition border border-[#E9DFD0]"
                                >
                                    <MessageSquare className="w-3.5 h-3.5" />
                                    <span className="hidden sm:inline">Maker Charter</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={handleShareShop}
                                    title="Share Storefront"
                                    className="p-2.5 text-[#424844] hover:text-[#10271D] bg-[#F6F3F2] border border-[#E9DFD0] rounded-lg transition"
                                >
                                    <Share2 className="w-4 h-4" />
                                </button>
                            </div>

                            <div className="flex flex-wrap items-center gap-3 text-[11px] font-semibold tracking-wider text-[#424844]">
                                {shop.settings?.show_contact_info !== false && shop.contact_phone && (
                                    <span className="flex items-center gap-1">
                                        <Phone className="w-3 h-3 text-[#765438]" /> {shop.contact_phone}
                                    </span>
                                )}
                                {vendor.gstin && (
                                    <>
                                        <span className="text-[#C2C8C3]">•</span>
                                        <span>GSTIN: {vendor.gstin}</span>
                                    </>
                                )}
                                <span className="text-[#C2C8C3]">•</span>
                                <span className="text-[#10271D]">RIYANSH Verified Studio</span>
                            </div>

                            <SocialShareBar
                                compact
                                title={`${shop.name} — Artisan Atelier on RIYANSH LIVING`}
                                description={shop.tagline || `Verified Indian artisan workshop in ${shop.city}, ${shop.state}`}
                                image={shop.banner_path || shop.logo_path}
                            />
                        </div>
                    </div>
                </div>
            </section>

            {/* Atelier Storytelling & Maker Philosophy Strip */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 mt-8">
                <div className="bg-[#F6F3F2] border border-[#E9DFD0] rounded-xl p-6 md:p-8 flex flex-col lg:flex-row items-center justify-between gap-8 relative overflow-hidden">
                    <div className="flex-1 flex gap-4 items-start">
                        <Quote className="w-8 h-8 text-[#765438]/40 shrink-0 mt-0.5" />
                        <div>
                            <p className="font-serif text-lg sm:text-xl text-[#272319] italic leading-relaxed">
                                “{shop.settings?.about_story || shop.description || 'Every piece leaves our studio inspected for clean joinery, natural fiber finish, and mindful Indian craft provenance.'}”
                            </p>
                            <div className="mt-3 flex items-center gap-2 text-xs">
                                <span className="font-semibold text-[#10271D] uppercase tracking-wider">
                                    — {vendor.full_name || shop.name}
                                </span>
                                <span className="text-[#424844]">• {shop.city}, {shop.state}</span>
                            </div>
                        </div>
                    </div>

                    {/* Trust Badges Strip */}
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3.5 w-full lg:w-auto shrink-0">
                        <div className="flex flex-col items-center text-center p-3.5 rounded-lg bg-white border border-[#E9DFD0] shadow-xs">
                            <Award className="w-5 h-5 text-[#765438] mb-1.5" />
                            <span className="text-[11px] font-bold text-[#10271D]">100% Handmade</span>
                            <span className="text-[10px] text-[#424844]">Artisan crafted</span>
                        </div>
                        <div className="flex flex-col items-center text-center p-3.5 rounded-lg bg-white border border-[#E9DFD0] shadow-xs">
                            <Sparkles className="w-5 h-5 text-[#765438] mb-1.5" />
                            <span className="text-[11px] font-bold text-[#10271D]">Pure Materials</span>
                            <span className="text-[10px] text-[#424844]">Natural fibers &amp; wood</span>
                        </div>
                        <div className="flex flex-col items-center text-center p-3.5 rounded-lg bg-white border border-[#E9DFD0] shadow-xs">
                            <ShieldCheck className="w-5 h-5 text-[#765438] mb-1.5" />
                            <span className="text-[11px] font-bold text-[#10271D]">KYC Verified</span>
                            <span className="text-[10px] text-[#424844]">Genuine studio</span>
                        </div>
                        <div className="flex flex-col items-center text-center p-3.5 rounded-lg bg-white border border-[#E9DFD0] shadow-xs">
                            <Truck className="w-5 h-5 text-[#765438] mb-1.5" />
                            <span className="text-[11px] font-bold text-[#10271D]">Safe Transit</span>
                            <span className="text-[10px] text-[#424844]">Insured dispatch</span>
                        </div>
                    </div>
                </div>
            </section>

            {/* Curated Signatures / Masterpiece Inventions (when featured products exist) */}
            {featuredProducts.length > 0 && (
                <section className="max-w-[1440px] mx-auto px-4 lg:px-10 mt-12">
                    <div className="flex flex-col md:flex-row md:items-end justify-between mb-6 gap-2">
                        <div>
                            <span className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-bold">Curated Signatures</span>
                            <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#10271D] mt-1">Masterpiece Inventions</h2>
                        </div>
                        <p className="text-xs sm:text-sm text-[#424844] max-w-md">
                            Signature hand-finished works from {shop.name}, individually inspected prior to dispatch.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-7">
                        {featuredProducts.map((fp) => {
                            const fpImg = fp.images?.[0]?.image_path || fp.category?.image_path || '/images/craft-placeholder.svg';
                            const { hasSale: fpSale, websiteSale: fpPrice, websiteMrp: fpMrp } = getWebsitePrices(fp);
                            return (
                                <div key={fp.id} className="group bg-white rounded-xl border border-[#E9DFD0] p-4 shadow-xs hover:shadow-md transition flex flex-col justify-between">
                                    <div>
                                        <Link to={`/products/${fp.slug}`} className="block relative w-full aspect-[4/3] rounded-lg overflow-hidden bg-[#F0EDED]">
                                            <img
                                                src={fpImg}
                                                alt={fp.name}
                                                className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                            />
                                            <span className="absolute top-3 left-3 bg-[#10271D] text-white text-[10px] uppercase tracking-wider font-semibold px-2.5 py-1 rounded">
                                                {fp.is_featured ? 'Atelier Signature' : (fp.category?.name || 'Handmade')}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={(e) => {
                                                    e.preventDefault();
                                                    handleWishlist(fp);
                                                }}
                                                className="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/90 text-[#1B1C1C] hover:text-[#765438] flex items-center justify-center shadow-xs"
                                            >
                                                <PngIcon name="wishlist" size={16} />
                                            </button>
                                        </Link>
                                        <div className="pt-4">
                                            <div className="flex items-center justify-between text-[11px] font-semibold">
                                                <span className="flex items-center gap-1 text-amber-700">
                                                    <PngIcon name="star" size={14} />
                                                    {Number(fp.rating_avg || 0).toFixed(1)} ({fp.rating_count || 0})
                                                </span>
                                                <span className="text-[#765438]">
                                                    {fp.status === 'paused' || fp.status === 'out_of_stock' || fp.stock_quantity < 1 ? 'Out of Stock' : `${fp.stock_quantity} Ready`}
                                                </span>
                                            </div>
                                            <Link to={`/products/${fp.slug}`} className="block font-serif text-xl font-semibold text-[#10271D] mt-1 hover:underline underline-offset-4">
                                                {fp.name}
                                            </Link>
                                            <p className="text-xs text-[#424844] mt-1 line-clamp-2">{fp.short_description || fp.description}</p>
                                            {fp.variants?.length > 0 && (
                                                <div className="flex flex-wrap items-center gap-1.5 mt-3">
                                                    <span className="text-[11px] text-[#424844]">Finish:</span>
                                                    {fp.variants.slice(0, 2).map((v) => (
                                                        <span key={v.id} className="px-2 py-0.5 text-[11px] font-semibold bg-[#F0EDED] text-[#1B1C1C] rounded">
                                                            {v.name}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between gap-2 pt-5 mt-4 border-t border-[#F0EDED]">
                                        <div className="min-w-0 flex flex-col leading-tight">
                                            <span className="text-[11px] text-[#424844] block">Direct Atelier Price</span>
                                            <span className="text-lg font-bold text-[#765438] whitespace-nowrap">{formatINR(fpPrice)}</span>
                                            {fpSale && <span className="text-xs text-[#727974] line-through whitespace-nowrap mt-0.5">{formatINR(fpMrp)}</span>}
                                        </div>
                                        {fp.status === 'paused' || fp.status === 'out_of_stock' || fp.stock_quantity < 1 ? (
                                            <span className="inline-flex items-center justify-center bg-[#F0EDED] border border-[#E9DFD0] text-[#727974] text-xs font-semibold px-4 py-2.5 rounded-lg uppercase tracking-wider">
                                                Out of Stock
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => handleAddToCart(fp)}
                                                className="inline-flex items-center gap-1.5 bg-[#10271D] text-white text-xs font-semibold px-4 py-2.5 rounded-lg hover:bg-[#263D32] transition"
                                            >
                                                <ShoppingBag className="w-3.5 h-3.5" /> Add to Cart
                                            </button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </section>
            )}

            {/* Storefront Navigation Tabs & Catalogue Controls */}
            <section ref={catalogRef} className="max-w-[1440px] mx-auto px-4 lg:px-10 mt-14">
                <div className="flex items-center gap-2 overflow-x-auto pb-2">
                    <button
                        type="button"
                        onClick={() => scrollToSection('all')}
                        className={`px-4 py-2 rounded-full text-xs font-semibold uppercase tracking-wider shrink-0 transition shadow-xs ${
                            activeTab === 'all' ? 'bg-[#10271D] text-white' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                        }`}
                    >
                        All Collections ({totalCount})
                    </button>
                    {categories.map((cat) => (
                        <button
                            key={cat.id}
                            type="button"
                            onClick={() => scrollToSection(cat.slug)}
                            className={`px-4 py-2 rounded-full text-xs font-semibold uppercase tracking-wider shrink-0 transition ${
                                activeTab === cat.slug ? 'bg-[#10271D] text-white shadow-xs' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                            }`}
                        >
                            {cat.name} ({cat.products_count ?? 0})
                        </button>
                    ))}
                    <button
                        type="button"
                        onClick={() => scrollToSection('reviews')}
                        className={`px-4 py-2 rounded-full text-xs font-semibold uppercase tracking-wider shrink-0 transition ${
                            activeTab === 'reviews' ? 'bg-[#10271D] text-white shadow-xs' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                        }`}
                    >
                        Patron Reviews ({shop.rating_count || reviews.length})
                    </button>
                    <button
                        type="button"
                        onClick={() => scrollToSection('policies')}
                        className={`px-4 py-2 rounded-full text-xs font-semibold uppercase tracking-wider shrink-0 transition ${
                            activeTab === 'policies' ? 'bg-[#10271D] text-white shadow-xs' : 'bg-[#F0EDED] text-[#424844] hover:text-[#10271D]'
                        }`}
                    >
                        Provenance &amp; Charter
                    </button>
                </div>

                {/* Search & Sort Ribbon inside shop */}
                <div className="mt-5 flex flex-col md:flex-row items-center justify-between gap-4 bg-[#F6F3F2] border border-[#E9DFD0] p-3.5 rounded-xl">
                    <div className="relative w-full md:w-96">
                        <input
                            type="text"
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                            placeholder={`Search in ${shop.name}...`}
                            className="w-full bg-white text-[#1B1C1C] text-xs sm:text-sm pl-9 pr-4 py-2.5 rounded-lg border border-[#E9DFD0] focus:outline-none focus:border-[#10271D]"
                        />
                        <Search className="w-4 h-4 text-[#424844] absolute left-3 top-3" />
                    </div>
                    <div className="flex items-center gap-3 w-full md:w-auto justify-end">
                        <label className="text-[11px] font-semibold uppercase tracking-wider text-[#424844] shrink-0" htmlFor="shop-sort">
                            Sort By:
                        </label>
                        <select
                            id="shop-sort"
                            value={sortBy}
                            onChange={(e) => {
                                setSortBy(e.target.value);
                                setPage(1);
                            }}
                            className="bg-white text-[#1B1C1C] text-xs font-semibold py-2.5 px-3 rounded-lg border border-[#E9DFD0] focus:outline-none focus:border-[#10271D]"
                        >
                            <option value="featured">Featured Curations</option>
                            <option value="rating">Patron Rating: Highest</option>
                            <option value="price_asc">Price: Low to High</option>
                            <option value="price_desc">Price: High to Low</option>
                        </select>
                        <div className="hidden sm:flex items-center gap-1 bg-[#F0EDED] p-1 rounded-lg">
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
            </section>

            {/* Full Atelier Product Catalog */}
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 mt-8">
                {products.length === 0 ? (
                    <div className="artisanal-card rounded-xl p-12 text-center space-y-3">
                        <Store className="w-10 h-10 text-[#765438] mx-auto" />
                        <p className="font-serif text-xl text-[#1B1C1C]">No active craft creations in this view.</p>
                        <p className="text-xs sm:text-sm text-[#424844] max-w-md mx-auto">
                            {debouncedSearch || (activeTab !== 'all' && activeTab !== 'reviews' && activeTab !== 'policies')
                                ? 'Try clearing the shop search or selecting All Collections.'
                                : `${shop.name} can publish new listings from the Vendor Atelier Dashboard for Super Admin approval.`}
                        </p>
                        {(debouncedSearch || activeTab !== 'all') && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSearchText('');
                                    setActiveTab('all');
                                }}
                                className="rounded bg-[#10271D] text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider"
                            >
                                Reset Shop Filters
                            </button>
                        )}
                    </div>
                ) : (
                    <>
                        <div className={viewMode === 'grid' ? 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6' : 'space-y-4'}>
                            {products.map((product) => {
                                const img = product.images?.[0]?.image_path || product.category?.image_path || '/images/craft-placeholder.svg';
                                const { hasSale, websiteSale: price, websiteMrp } = getWebsitePrices(product);

                                return viewMode === 'list' ? (
                                    <div key={product.id} className="bg-white rounded-xl border border-[#E9DFD0] p-4 flex flex-col sm:flex-row sm:items-center gap-5 shadow-xs">
                                        <Link to={`/products/${product.slug}`} className="w-full sm:w-44 aspect-[4/3] rounded-lg overflow-hidden bg-[#F0EDED] shrink-0">
                                            <img src={img} alt={product.name} className="w-full h-full object-cover" />
                                        </Link>
                                        <div className="flex-1 min-w-0 space-y-1">
                                            <div className="text-[11px] uppercase tracking-wider font-semibold text-[#765438]">
                                                {product.category?.name || 'Handmade'} • SKU {product.sku}
                                            </div>
                                            <Link to={`/products/${product.slug}`} className="font-serif text-xl font-medium text-[#10271D] hover:underline block">
                                                {product.name}
                                            </Link>
                                            <p className="text-xs text-[#424844] line-clamp-2">{product.short_description || product.description}</p>
                                        </div>
                                        <div className="flex sm:flex-col items-center sm:items-end justify-between gap-3 shrink-0">
                                            <div className="text-right">
                                                <span className="font-bold text-lg text-[#765438]">{formatINR(price)}</span>
                                                {hasSale && <span className="ml-1.5 text-xs line-through text-[#727974]">{formatINR(websiteMrp)}</span>}
                                            </div>
                                            {product.status === 'paused' || product.status === 'out_of_stock' || product.stock_quantity < 1 ? (
                                                <span className="inline-flex items-center justify-center bg-[#F0EDED] border border-[#E9DFD0] text-[#727974] px-3.5 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider">
                                                    Out of Stock
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => handleAddToCart(product)}
                                                    className="inline-flex items-center gap-1.5 bg-[#10271D] text-white px-4 py-2 rounded-lg text-xs font-semibold hover:bg-[#263D32]"
                                                >
                                                    <ShoppingBag className="w-3.5 h-3.5" /> Add to Cart
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ) : (
                                    <div key={product.id} className="group bg-white rounded-xl border border-[#E9DFD0] p-3.5 shadow-xs hover:shadow-md transition flex flex-col justify-between">
                                        <div>
                                            <Link to={`/products/${product.slug}`} className="block relative w-full aspect-[4/5] rounded-lg overflow-hidden bg-[#F0EDED]">
                                                <img
                                                    src={img}
                                                    alt={product.name}
                                                    loading="lazy"
                                                    className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                                />
                                                <span className="absolute top-2.5 left-2.5 bg-white/95 backdrop-blur-sm text-[#765438] text-[10px] uppercase tracking-wider px-2 py-0.5 rounded font-bold border border-[#E9DFD0]">
                                                    {product.category?.name || 'Handcrafted'}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.preventDefault();
                                                        handleWishlist(product);
                                                    }}
                                                    className="absolute top-2.5 right-2.5 w-7 h-7 rounded-full bg-white/90 text-[#1B1C1C] hover:text-[#765438] flex items-center justify-center shadow-xs"
                                                >
                                                    <PngIcon name="wishlist" size={16} />
                                                </button>
                                            </Link>
                                            <div className="pt-3">
                                                <div className="flex items-center gap-1.5 text-amber-700 text-xs font-semibold">
                                                    <PngIcon name="star" size={14} />
                                                    <span>{Number(product.rating_avg || 0).toFixed(1)} ({product.rating_count || 0})</span>
                                                </div>
                                                <Link to={`/products/${product.slug}`} className="block font-medium text-sm sm:text-base text-[#10271D] mt-1 truncate hover:underline">
                                                    {product.name}
                                                </Link>
                                                <p className="text-xs text-[#424844] mt-0.5 truncate">{product.short_description || product.sku}</p>
                                            </div>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 pt-3 mt-2 border-t border-[#F0EDED]">
                                            <div className="min-w-0 flex flex-col leading-tight">
                                                <span className="font-bold text-base text-[#765438] whitespace-nowrap">{formatINR(price)}</span>
                                                {hasSale && <span className="text-[11px] text-[#727974] line-through whitespace-nowrap mt-0.5">{formatINR(websiteMrp)}</span>}
                                            </div>
                                            {product.status === 'paused' || product.status === 'out_of_stock' || product.stock_quantity < 1 ? (
                                                <span className="px-2.5 py-1.5 rounded-lg bg-[#F0EDED] border border-[#E9DFD0] text-[10px] font-semibold uppercase tracking-wider text-[#727974]">
                                                    Out of Stock
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => handleAddToCart(product)}
                                                    title="Quick Add"
                                                    className="p-2 bg-[#F6F3F2] hover:bg-[#10271D] hover:text-white rounded-lg text-[#10271D] transition border border-[#E9DFD0]"
                                                >
                                                    <ShoppingBag className="w-4 h-4" />
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Pagination & Catalog Counter */}
                        <div className="mt-10 flex flex-col sm:flex-row items-center justify-between gap-4 py-3.5 bg-[#F6F3F2] border border-[#E9DFD0] px-6 rounded-xl text-xs text-[#424844]">
                            <span>
                                Showing <strong className="text-[#1B1C1C]">{meta.from}–{meta.to}</strong> of <strong className="text-[#1B1C1C]">{meta.total}</strong> handmade creations from {shop.city || 'Atelier'}
                            </span>
                            {meta.last_page > 1 && (
                                <div className="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        disabled={meta.current_page <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                        className="w-8 h-8 rounded bg-white border border-[#E9DFD0] flex items-center justify-center hover:bg-[#10271D] hover:text-white disabled:opacity-40"
                                    >
                                        <ChevronLeft className="w-4 h-4" />
                                    </button>
                                    {Array.from({ length: meta.last_page }, (_, i) => i + 1).map((p) => (
                                        <button
                                            key={p}
                                            type="button"
                                            onClick={() => setPage(p)}
                                            className={`w-8 h-8 rounded text-xs font-semibold ${
                                                p === meta.current_page ? 'bg-[#10271D] text-white' : 'bg-white border border-[#E9DFD0] text-[#1B1C1C]'
                                            }`}
                                        >
                                            {p}
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        disabled={meta.current_page >= meta.last_page}
                                        onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                                        className="w-8 h-8 rounded bg-white border border-[#E9DFD0] flex items-center justify-center hover:bg-[#10271D] hover:text-white disabled:opacity-40"
                                    >
                                        <ChevronRight className="w-4 h-4" />
                                    </button>
                                </div>
                            )}
                        </div>
                    </>
                )}
            </section>

            {/* Patron Reviews & Verified Atelier Endorsements */}
            <section ref={reviewsRef} className="max-w-[1440px] mx-auto px-4 lg:px-10 mt-16">
                <div className="flex flex-col md:flex-row md:items-end justify-between mb-8 gap-4">
                    <div>
                        <span className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-bold">Patron Voices &amp; Provenance</span>
                        <h2 className="font-serif text-3xl sm:text-4xl font-semibold text-[#10271D] mt-1">Acclaimed in Living Sanctuaries</h2>
                    </div>
                    <div className="flex items-center gap-4 bg-white border border-[#E9DFD0] px-4 py-3 rounded-xl shadow-xs">
                        <div className="text-right">
                            <span className="font-serif text-xl font-bold text-[#10271D] block leading-none">
                                {Number(shop.rating_avg || 0).toFixed(2)} / 5.0
                            </span>
                            <span className="text-[11px] text-[#424844]">
                                Based on {shop.rating_count || reviews.length} verified acquisitions
                            </span>
                        </div>
                        <div className="flex text-amber-600">
                            {[1, 2, 3, 4, 5].map((i) => (
                                <Star key={i} className="w-4 h-4 fill-amber-600 text-amber-600" />
                            ))}
                        </div>
                    </div>
                </div>

                {user && (
                    <form onSubmit={handleShopReviewSubmit} className="mb-8 artisanal-card rounded-xl p-4 sm:p-5 bg-white grid grid-cols-1 md:grid-cols-12 gap-3">
                        <select
                            value={shopReviewRating}
                            onChange={(e) => setShopReviewRating(Number(e.target.value))}
                            className="md:col-span-2 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-xs font-semibold"
                        >
                            {[5, 4, 3, 2, 1].map((r) => (
                                <option key={r} value={r}>{r} Stars ★</option>
                            ))}
                        </select>
                        <input
                            type="text"
                            value={shopReviewTitle}
                            onChange={(e) => setShopReviewTitle(e.target.value)}
                            placeholder="Headline (e.g. Authentic Craftsmanship)"
                            className="md:col-span-3 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-xs"
                        />
                        <input
                            type="text"
                            value={shopReviewComment}
                            onChange={(e) => setShopReviewComment(e.target.value)}
                            placeholder={`Share your experience with ${shop.name}...`}
                            className="md:col-span-5 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-xs"
                        />
                        <button
                            type="submit"
                            disabled={shopReviewBusy}
                            className="md:col-span-2 rounded bg-[#10271D] text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32] disabled:opacity-50"
                        >
                            {shopReviewBusy ? 'Saving...' : 'Review Shop'}
                        </button>
                    </form>
                )}

                {reviews.length === 0 ? (
                    <div className="artisanal-card rounded-xl p-8 text-center text-xs sm:text-sm text-[#424844]">
                        No verified buyer reviews published for {shop.name} yet. Reviews from delivered orders appear here automatically.
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-7">
                        {reviews.map((rev) => (
                            <div key={rev.id} className="bg-white rounded-xl border border-[#E9DFD0] p-6 shadow-xs flex flex-col justify-between">
                                <div>
                                    <div className="flex items-center justify-between mb-3">
                                        <div className="flex text-amber-600">
                                            {Array.from({ length: Number(rev.rating || 5) }).map((_, i) => (
                                                <Star key={i} className="w-3.5 h-3.5 fill-amber-600 text-amber-600" />
                                            ))}
                                        </div>
                                        <span className="text-[11px] text-[#727974]">
                                            {rev.is_verified_purchase ? 'Verified Order' : 'Patron Feedback'}
                                        </span>
                                    </div>
                                    {rev.title && <div className="text-xs font-bold text-[#1B1C1C] mb-1">{rev.title}</div>}
                                    <p className="text-xs sm:text-sm text-[#424844] leading-relaxed">“{rev.comment || 'Rated this atelier.'}”</p>
                                    {rev.vendor_reply && (
                                        <div className="mt-3 rounded-lg bg-[#FAF6F0] border-l-2 border-[#10271D] px-3 py-2 text-[11px] text-[#10271D]">
                                            <strong>Artisan Reply:</strong> {rev.vendor_reply}
                                        </div>
                                    )}
                                </div>
                                <div className="pt-4 mt-4 border-t border-[#F0EDED] flex items-center justify-between">
                                    <div className="flex items-center gap-2.5">
                                        <div className="w-8 h-8 rounded-full bg-[#FFDCC2] text-[#2D1602] flex items-center justify-center font-bold text-xs">
                                            {(rev.user?.name || 'P').slice(0, 2).toUpperCase()}
                                        </div>
                                        <span className="text-xs font-semibold text-[#10271D]">{rev.user?.name || 'Patron'}</span>
                                    </div>
                                    <span className="inline-flex items-center gap-1 text-[11px] text-[#765438] font-medium">
                                        <CheckCircle2 className="w-3.5 h-3.5" /> Verified
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            {/* Atelier Policies, Logistics & Direct Maker Support */}
            <section ref={policiesRef} className="max-w-[1440px] mx-auto px-4 lg:px-10 mt-16">
                <div className="bg-[#F0EDED] border border-[#E9DFD0] rounded-xl p-6 sm:p-8 lg:p-10">
                    <div className="mb-8">
                        <span className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-bold">Provenance Charter</span>
                        <h3 className="font-serif text-3xl font-semibold text-[#10271D] mt-1">Atelier Policies &amp; Direct Maker Support</h3>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                        <div className="bg-white p-5 rounded-xl border border-[#E9DFD0] shadow-xs">
                            <div className="w-10 h-10 rounded-lg bg-[#F0EDED] text-[#765438] flex items-center justify-center mb-3">
                                <Truck className="w-5 h-5" />
                            </div>
                            <h4 className="font-semibold text-sm text-[#10271D] mb-1">Shipping &amp; Dispatch</h4>
                            <p className="text-xs text-[#424844] leading-relaxed">
                                {shop.settings?.shipping_policy || 'Insured doorstep dispatch with live shipment tracking within 2–3 business days.'}
                            </p>
                        </div>

                        <div className="bg-white p-5 rounded-xl border border-[#E9DFD0] shadow-xs">
                            <div className="w-10 h-10 rounded-lg bg-[#F0EDED] text-[#765438] flex items-center justify-center mb-3">
                                <RefreshCw className="w-5 h-5" />
                            </div>
                            <h4 className="font-semibold text-sm text-[#10271D] mb-1">Artisanal Replacement</h4>
                            <p className="text-xs text-[#424844] leading-relaxed">
                                {shop.settings?.return_policy || '7-day replacement guarantee for transit damage or verified craftsmanship defects.'}
                            </p>
                        </div>

                        <div className="bg-white p-5 rounded-xl border border-[#E9DFD0] shadow-xs">
                            <div className="w-10 h-10 rounded-lg bg-[#F0EDED] text-[#765438] flex items-center justify-center mb-3">
                                <PenTool className="w-5 h-5" />
                            </div>
                            <h4 className="font-semibold text-sm text-[#10271D] mb-1">Bespoke Customizations</h4>
                            <p className="text-xs text-[#424844] leading-relaxed">
                                Custom cord colors, engraved plaques, and tailored sizing available on eligible listings at checkout.
                            </p>
                        </div>

                        <div className="bg-white p-5 rounded-xl border border-[#E9DFD0] shadow-xs">
                            <div className="w-10 h-10 rounded-lg bg-[#F0EDED] text-[#765438] flex items-center justify-center mb-3">
                                <Handshake className="w-5 h-5" />
                            </div>
                            <h4 className="font-semibold text-sm text-[#10271D] mb-1">Direct Maker Contact</h4>
                            <p className="text-xs text-[#424844] leading-relaxed space-y-1">
                                <span className="flex items-center gap-1"><MapPin className="w-3 h-3 shrink-0" /> {shop.city}, {shop.state}</span>
                                {shop.settings?.show_contact_info !== false && shop.contact_email && (
                                    <span className="flex items-center gap-1 truncate"><Mail className="w-3 h-3 shrink-0" /> {shop.contact_email}</span>
                                )}
                            </p>
                        </div>
                    </div>

                    {/* Maker Concierge CTA Banner */}
                    <div className="mt-8 bg-[#10271D] text-white rounded-xl p-6 flex flex-col md:flex-row items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div className="w-12 h-12 rounded-full bg-[#FFDCC2] text-[#2D1602] flex items-center justify-center shrink-0">
                                <Sparkles className="w-6 h-6" />
                            </div>
                            <div>
                                <h4 className="font-serif text-xl font-semibold">Commission a Bespoke Craft Piece?</h4>
                                <p className="text-xs text-[#B2CDBD] mt-0.5">
                                    Explore verified customizable listings from {shop.name} or connect through customer support for bulk atelier orders.
                                </p>
                            </div>
                        </div>
                        <Link
                            to="/account?tab=support"
                            className="shrink-0 bg-[#FFDCC2] text-[#2D1602] text-xs font-bold uppercase tracking-wider px-6 py-3 rounded-lg hover:bg-[#EBBE9B] transition shadow-xs"
                        >
                            Initiate Atelier Commission →
                        </Link>
                    </div>
                </div>
            </section>
        </div>
    );
}
