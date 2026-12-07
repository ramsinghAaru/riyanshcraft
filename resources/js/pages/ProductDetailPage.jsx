import React, { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
    AlertTriangle,
    Award,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Eye,
    Heart,
    MessageSquare,
    PlayCircle,
    RotateCcw,
    ShieldCheck,
    ShoppingBag,
    Star,
    Store,
    Truck,
    X,
    Zap,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import api, { formatINR, getWebsitePrices } from '../api/client';
import { useAuth } from '../context/AuthContext';
import ProductVideoClip from '../components/ProductVideoClip';
import SocialShareBar from '../components/SocialShareBar';
import ProductCard from '../components/ProductCard';
import RecentlyViewedSection from '../components/RecentlyViewedSection';
import { applySeoMeta } from '../utils/seo';
import { sanitizeRichHtml, stripHtmlTags } from '../components/RichTextEditor';
import { addItemsToGuestCart, recordRecentlyViewed } from '../utils/storefrontStorage';

export default function ProductDetailPage() {
    const { slug } = useParams();
    const navigate = useNavigate();
    const { user, platform, refreshCartCount, notify, wishlistIds = [], toggleWishlist } = useAuth();
    const [product, setProduct] = useState(null);
    const [relatedProducts, setRelatedProducts] = useState([]);
    const [bundleItems, setBundleItems] = useState([]);
    const [bundleSelectedIds, setBundleSelectedIds] = useState([]);
    const [bundleBusy, setBundleBusy] = useState(false);
    const [pincode, setPincode] = useState('');
    const [pincodeInfo, setPincodeInfo] = useState(null);
    const [errorState, setErrorState] = useState(null);
    const [selectedVariant, setSelectedVariant] = useState(null);
    const [activeMediaIndex, setActiveMediaIndex] = useState(0);
    const [qty, setQty] = useState(1);
    const [customNote, setCustomNote] = useState('');
    const [reviewRating, setReviewRating] = useState(5);
    const [reviewTitle, setReviewTitle] = useState('');
    const [reviewComment, setReviewComment] = useState('');
    const viewedProductIdRef = useRef(null);

    // Image Zoom states (hover lens + fullscreen lightbox modal)
    const [hoverZoom, setHoverZoom] = useState(false);
    const [zoomOrigin, setZoomOrigin] = useState({ x: 50, y: 50 });
    const [lightboxOpen, setLightboxOpen] = useState(false);
    const [lightboxScale, setLightboxScale] = useState(1.5);

    const loadProduct = () => {
        api.get(`/marketplace/products/${slug}`)
            .then(({ data }) => {
                const p = data.product;
                setProduct(p);
                setRelatedProducts(data.related_products || []);
                const bItems = data.bundle_suggestions?.items || [];
                setBundleItems(bItems);
                setBundleSelectedIds(bItems.map((b) => b.id));
                if (p) {
                    recordRecentlyViewed(p);
                    if (viewedProductIdRef.current !== p.id) {
                        viewedProductIdRef.current = p.id;
                        api.post(`/marketplace/products/${p.id}/view`)
                            .then((res) => {
                                const updatedViews = res.data?.views_count;
                                if (typeof updatedViews === 'number') {
                                    setProduct((curr) => (curr && curr.id === p.id ? { ...curr, views_count: updatedViews } : curr));
                                }
                            })
                            .catch(() => {});
                    }
                }
                const firstActiveVariant = (p.variants || []).find((v) => v.is_active !== false);
                setSelectedVariant(firstActiveVariant?.id || null);
                setActiveMediaIndex(0);
                setErrorState(null);
                if (p) {
                    const pImg = p.images?.[0]?.image_path || p.category?.image_path;
                    const { websiteSale: pPrice } = getWebsitePrices(p);
                    applySeoMeta({
                        title: p.meta_title || `${p.name} — ${p.brand_name || 'RIYANSH LIVING'}`,
                        description: stripHtmlTags(p.meta_description || p.short_description || p.description),
                        keywords: p.meta_keywords || `${p.name}, ${p.category?.name || ''}, handmade India craft`,
                        canonicalPath: `/products/${p.slug}`,
                        image: pImg,
                        type: 'product',
                        priceAmount: pPrice.toFixed(2),
                        jsonLd: {
                            '@context': 'https://schema.org',
                            '@type': 'Product',
                            name: p.name,
                            sku: p.sku,
                            image: pImg ? [pImg.startsWith('http') ? pImg : `${window.location.origin}${pImg}`] : undefined,
                            description: stripHtmlTags(p.short_description || p.description || p.name),
                            brand: { '@type': 'Brand', name: p.brand_name || p.shop?.name || 'RIYANSH LIVING' },
                            countryOfOrigin: { '@type': 'Country', name: p.country_of_origin || 'India' },
                            offers: {
                                '@type': 'Offer',
                                url: `${window.location.origin}/products/${p.slug}`,
                                priceCurrency: 'INR',
                                price: pPrice.toFixed(2),
                                availability: p.stock_quantity > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                            },
                        },
                    });
                }
            })
            .catch((err) => {
                setErrorState(err.response?.data?.message || 'Product unavailable.');
            });
    };

    useEffect(() => {
        loadProduct();
    }, [slug]);

    if (errorState) {
        return (
            <div className="max-w-2xl mx-auto px-4 py-20 text-center">
                <div className="bg-white rounded-3xl border border-[#E6DDD0] p-10 space-y-4">
                    <AlertTriangle className="w-12 h-12 text-[#7A4B2A] mx-auto" />
                    <h1 className="font-serif text-2xl font-bold">Product Temporarily Unavailable</h1>
                    <p className="text-sm text-[#5C4D40]">{errorState}</p>
                    <Link to="/marketplace" className="inline-block rounded-full bg-[#2E4F3E] text-white px-6 py-2.5 text-sm font-semibold">
                        Browse Available Crafts
                    </Link>
                </div>
            </div>
        );
    }

    if (!product) {
        return <div className="max-w-7xl mx-auto px-4 py-16 text-center text-sm">Loading craft details...</div>;
    }

    const images = product.images?.length > 0
        ? product.images
        : [{ id: 0, image_path: product.category?.image_path || '/images/craft-placeholder.svg', alt_text: product.name }];
    const hasVideo = Boolean(product.video_path || product.video_title);

    const { hasSale, websiteSale: basePrice, websiteMrp, discountPct, activeEvent } = getWebsitePrices(product);
    const activeVariantObj = product.variants?.find((v) => v.id === selectedVariant);
    const finalPrice = basePrice + Number(activeVariantObj?.price_adjustment || 0);
    const onlineDiscountPct = Math.max(
        0,
        Math.min(
            90,
            Number(product.effective_prepaid_discount_percent ?? product.prepaid_discount_percent ?? platform?.online_payment_discount_percent ?? 5)
        )
    );
    const onlineDiscountMax = Math.max(0, Number(platform?.online_payment_discount_max ?? 500));
    const rawOnlineSave = Math.round(finalPrice * (onlineDiscountPct / 100) * 100) / 100;
    const onlineSave = onlineDiscountPct > 0
        ? Math.min(finalPrice, onlineDiscountMax > 0 ? Math.min(rawOnlineSave, onlineDiscountMax) : rawOnlineSave)
        : 0;
    const onlineNetPrice = Math.max(1, Math.round((finalPrice - onlineSave) * 100) / 100);

    const handleMouseMove = (e) => {
        const rect = e.currentTarget.getBoundingClientRect();
        const x = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
        const y = Math.max(0, Math.min(100, ((e.clientY - rect.top) / rect.height) * 100));
        setZoomOrigin({ x, y });
    };

    const isUnavailable = product.status === 'paused' || product.status === 'out_of_stock' || Number(product.stock_quantity || 0) < 1;

    const handleAddToCart = async () => {
        if (isUnavailable) return;
        if (!user) {
            addItemsToGuestCart([{ product, variant: activeVariantObj || null, quantity: qty, custom_note: customNote || null }]);
            refreshCartCount();
            notify('Added to bag! Proceed directly to guest checkout anytime.');
            return;
        }
        try {
            await api.post('/customer/cart', {
                product_id: product.id,
                product_variant_id: selectedVariant,
                quantity: qty,
                custom_note: customNote || null,
            });
            refreshCartCount();
            notify('Added to cart!');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to add item', 'error');
        }
    };

    const handleBuyNow = async () => {
        if (isUnavailable) return;
        if (!user) {
            addItemsToGuestCart([{ product, variant: activeVariantObj || null, quantity: qty, custom_note: customNote || null }]);
            refreshCartCount();
            navigate('/cart');
            return;
        }
        try {
            await api.post('/customer/cart', {
                product_id: product.id,
                product_variant_id: selectedVariant,
                quantity: qty,
                custom_note: customNote || null,
            });
            refreshCartCount();
            navigate('/cart');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to proceed to checkout', 'error');
        }
    };

    const handleAddBundleToCart = async () => {
        if (isUnavailable) return;
        const chosenExtras = bundleItems.filter((b) => bundleSelectedIds.includes(b.id));
        const entries = [
            { product, variant: activeVariantObj || null, quantity: 1, custom_note: customNote || null },
            ...chosenExtras.map((b) => ({
                product: b,
                variant: (b.variants || []).find((v) => v.is_active !== false) || null,
                quantity: 1,
                custom_note: null,
            })),
        ];

        if (!user) {
            addItemsToGuestCart(entries);
            refreshCartCount();
            notify(`Added ${entries.length}-piece craft bundle to bag!`);
            navigate('/cart');
            return;
        }

        setBundleBusy(true);
        try {
            await api.post('/customer/cart/bulk', {
                items: entries.map((e) => ({
                    product_id: e.product.id,
                    product_variant_id: e.variant?.id || null,
                    quantity: e.quantity,
                    custom_note: e.custom_note || null,
                })),
            });
            refreshCartCount();
            notify(`Added ${entries.length}-piece craft bundle to cart!`);
            navigate('/cart');
        } catch (err) {
            notify(err.response?.data?.message || 'Could not add bundle to cart.', 'error');
        } finally {
            setBundleBusy(false);
        }
    };

    const handleWishlistToggle = async () => {
        if (!user) {
            notify('Please sign in to save to wishlist.', 'error');
            navigate(`/login?redirect=/products/${slug}`);
            return;
        }
        const wasLiked = wishlistIds.includes(product.id);
        await toggleWishlist(product.id);
        setProduct((curr) =>
            curr
                ? { ...curr, likes_count: Math.max(0, Number(curr.likes_count || 0) + (wasLiked ? -1 : 1)) }
                : curr
        );
    };

    const handleReviewSubmit = async (e) => {
        e.preventDefault();
        try {
            await api.post(`/customer/products/${product.id}/reviews`, {
                rating: reviewRating,
                title: reviewTitle.trim() || null,
                comment: reviewComment,
            });
            notify('Thank you for your review!');
            setReviewTitle('');
            setReviewComment('');
            loadProduct();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to submit review', 'error');
        }
    };

    const specs = product.specifications && typeof product.specifications === 'object'
        ? Object.entries(product.specifications)
        : [];
    const highlights = Array.isArray(product.highlights) ? product.highlights : [];
    const currentImageIdx = typeof activeMediaIndex === 'number' ? activeMediaIndex : 0;

    return (
        <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-8 space-y-10">
            {/* Breadcrumb */}
            <div className="text-[11px] uppercase tracking-[0.08em] text-[#424844] flex flex-wrap items-center gap-2">
                <Link to="/" className="hover:text-[#10271D]">Home</Link>
                <span>/</span>
                <Link to={`/marketplace?category=${product.category?.slug || ''}`} className="hover:text-[#10271D]">
                    {product.category?.name}
                </Link>
                <span>/</span>
                <span className="text-[#1B1C1C] font-semibold truncate max-w-[260px] sm:max-w-none">{product.name}</span>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                {/* Left Gallery Slider + Share / Seller / Origin Trust Cards */}
                <div className="lg:col-span-6 space-y-4">
                    <div className="artisanal-card bg-white rounded-xl overflow-hidden">
                        {activeMediaIndex === 'video' ? (
                            <div className="h-[320px] sm:h-[400px] lg:h-[430px]">
                                <ProductVideoClip product={product} images={images} />
                            </div>
                        ) : (
                            <div
                                className="w-full h-[320px] sm:h-[400px] lg:h-[430px] bg-white p-3 sm:p-5 relative overflow-hidden cursor-zoom-in flex items-center justify-center"
                                onMouseEnter={() => setHoverZoom(true)}
                                onMouseLeave={() => setHoverZoom(false)}
                                onMouseMove={handleMouseMove}
                                onClick={() => {
                                    setHoverZoom(false);
                                    setLightboxScale(1.5);
                                    setLightboxOpen(true);
                                }}
                            >
                                <img
                                    src={images[currentImageIdx]?.image_path || images[0].image_path}
                                    alt={product.name}
                                    style={hoverZoom ? {
                                        transform: 'scale(1.55)',
                                        transformOrigin: `${zoomOrigin.x}% ${zoomOrigin.y}%`,
                                    } : undefined}
                                    className="max-w-full max-h-full w-full h-full object-contain transition-transform duration-150 ease-out"
                                />

                                <button
                                    type="button"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        setHoverZoom(false);
                                        setLightboxScale(1.5);
                                        setLightboxOpen(true);
                                    }}
                                    className="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded bg-white/95 backdrop-blur border border-[#E9DFD0] text-[#1B1C1C] px-3 py-1.5 text-xs font-semibold shadow-xs hover:bg-white"
                                >
                                    <ZoomIn className="w-3.5 h-3.5 text-[#10271D]" />
                                    <span>Zoom</span>
                                </button>

                                {images.length > 1 && (
                                    <>
                                        <span className="absolute top-3 right-3 rounded-full bg-[#FCF9F8]/95 border border-[#E9DFD0] px-2.5 py-1 text-[10px] font-semibold text-[#424844]">
                                            {currentImageIdx + 1} / {images.length}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                setHoverZoom(false);
                                                setActiveMediaIndex((currentImageIdx - 1 + images.length) % images.length);
                                            }}
                                            className="absolute left-3 top-1/2 -translate-y-1/2 p-2 rounded-full bg-white/90 border border-[#E9DFD0] text-[#10271D] shadow-sm hover:bg-white transition"
                                            aria-label="Previous Image"
                                        >
                                            <ChevronLeft className="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                setHoverZoom(false);
                                                setActiveMediaIndex((currentImageIdx + 1) % images.length);
                                            }}
                                            className="absolute right-3 top-1/2 -translate-y-1/2 p-2 rounded-full bg-white/90 border border-[#E9DFD0] text-[#10271D] shadow-sm hover:bg-white transition"
                                            aria-label="Next Image"
                                        >
                                            <ChevronRight className="w-4 h-4" />
                                        </button>
                                    </>
                                )}

                                {hasVideo && (
                                    <button
                                        type="button"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setActiveMediaIndex('video');
                                        }}
                                        className="absolute bottom-3 left-3 inline-flex items-center gap-1.5 rounded bg-[#10271D]/90 text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-[#10271D]"
                                    >
                                        <PlayCircle className="w-4 h-4" />
                                        <span>Watch Product Video</span>
                                    </button>
                                )}
                            </div>
                        )}

                        {/* Compact Bottom Image Slider Strip (Zero Leftover Whitespace) */}
                        {(images.length > 1 || hasVideo) && (
                            <div className="border-t border-[#F0EDED] bg-[#FCF9F8] px-3 py-2.5 flex items-center gap-2.5 overflow-x-auto">
                                {images.map((img, idx) => (
                                    <button
                                        key={img.id || idx}
                                        type="button"
                                        onClick={() => setActiveMediaIndex(idx)}
                                        className={`w-16 h-16 rounded border-2 overflow-hidden bg-white p-1 shrink-0 transition ${
                                            activeMediaIndex === idx ? 'border-[#10271D] shadow-xs' : 'border-[#E9DFD0] opacity-75 hover:opacity-100'
                                        }`}
                                    >
                                        <img src={img.image_path} alt={img.alt_text || product.name} className="w-full h-full object-contain" />
                                    </button>
                                ))}
                                {hasVideo && (
                                    <button
                                        type="button"
                                        onClick={() => setActiveMediaIndex('video')}
                                        className={`w-16 h-16 rounded border-2 flex flex-col items-center justify-center gap-1 bg-[#10271D] text-white shrink-0 transition ${
                                            activeMediaIndex === 'video' ? 'border-[#765438] ring-2 ring-[#765438]/40' : 'border-[#E9DFD0]'
                                        }`}
                                    >
                                        <PlayCircle className="w-5 h-5" />
                                        <span className="text-[9px] font-semibold">VIDEO</span>
                                    </button>
                                )}
                            </div>
                        )}
                    </div>

                    <SocialShareBar
                        title={`${product.name} (${formatINR(finalPrice)})`}
                        description={product.short_description || `Handcrafted by ${product.shop?.name || 'RIYANSH LIVING'}`}
                        image={images[0]?.image_path}
                    />

                    {product.shop && (
                        <div className="artisanal-card rounded-lg p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
                            <div className="flex items-center gap-3">
                                {product.shop.logo_path ? (
                                    <img src={product.shop.logo_path} alt={product.shop.name} className="h-10 w-10 rounded object-contain bg-[#FCF9F8] border border-[#E9DFD0] shrink-0" />
                                ) : (
                                    <Store className="w-4 h-4 text-[#765438]" />
                                )}
                                <div>
                                    <div className="font-semibold text-[#1B1C1C]">Crafted by {product.shop.name}</div>
                                    <div className="text-[#424844]">{product.shop.city}, {product.shop.state}</div>
                                </div>
                            </div>
                            <Link to={`/shop/${product.shop.slug}`} className="rounded border border-[#10271D] text-[#10271D] px-4 py-1.5 text-xs font-semibold hover:bg-[#10271D] hover:text-white transition">
                                Visit Atelier
                            </Link>
                        </div>
                    )}

                    {/* Statutory Consumer Protection (E-Commerce Rules 2020) & Origin Disclosure */}
                    <div className="rounded-lg bg-[#F6F3F2] border border-[#E9DFD0] p-4 text-[11px] text-[#424844] space-y-1.5">
                        <div className="font-semibold uppercase tracking-[0.1em] text-[#765438] text-[10px]">
                            Consumer &amp; Legal Metrology Disclosure
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                            <div><strong className="text-[#1B1C1C]">Country of Origin:</strong> {product.country_of_origin || 'India'}</div>
                            <div><strong className="text-[#1B1C1C]">Tax Status:</strong> MRP inclusive of all GST</div>
                            <div><strong className="text-[#1B1C1C]">Packer / Maker:</strong> {product.shop?.name || product.brand_name || 'RIYANSH LIVING'}</div>
                            <div><strong className="text-[#1B1C1C]">Replacement Window:</strong> {product.return_days ?? 7} Days from delivery</div>
                            <div><strong className="text-[#1B1C1C]">Parcel Weight:</strong> {product.weight_grams ? `${product.weight_grams}g` : '500g est.'}</div>
                            <div><strong className="text-[#1B1C1C]">Delivery:</strong> {platform?.include_shipping_in_website_price !== false ? 'Free Delivery (₹0 Shipping)' : 'Standard Doorstep Delivery'}</div>
                            {product.dimensions?.length_cm && product.dimensions?.breadth_cm && product.dimensions?.height_cm && (
                                <div><strong className="text-[#1B1C1C]">Package Size:</strong> {product.dimensions.length_cm} × {product.dimensions.breadth_cm} × {product.dimensions.height_cm} cm</div>
                            )}
                            {product.hsn_code && (
                                <div><strong className="text-[#1B1C1C]">HSN Code:</strong> {product.hsn_code}</div>
                            )}
                        </div>
                        {product.courier_note && (
                            <div className="text-[11px] font-medium text-[#765438] bg-white/80 rounded px-2.5 py-1 border border-[#E9DFD0]">
                                <strong>Courier Note:</strong> {product.courier_note}
                            </div>
                        )}
                        <div className="pt-0.5 text-[10px]">
                            Need support or grievance redressal? Visit our{' '}
                            <Link to="/help-desk" className="text-[#10271D] font-semibold underline">Help Desk</Link> or{' '}
                            <Link to="/pages/grievance-compliance" className="text-[#10271D] font-semibold underline">E-Commerce Compliance Charter</Link>.
                        </div>
                    </div>
                </div>

                {/* Right Buy Box & Highlights */}
                <div className="lg:col-span-6 space-y-5">
                    <div className="flex flex-wrap items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-[#765438]">
                        <span>Brand: {product.brand_name || 'RIYANSH LIVING'}</span>
                        <span>•</span>
                        <span>{product.category?.name}</span>
                        <span>•</span>
                        <span>SKU: {product.sku}</span>
                    </div>

                    <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C] leading-tight">{product.name}</h1>

                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <span className="inline-flex items-center gap-1 bg-[#10271D] text-white px-2.5 py-0.5 rounded text-xs font-bold">
                            {Number(product.rating_avg || 0).toFixed(1)}
                            <Star className="w-3 h-3 fill-white" />
                        </span>
                        <span className="text-xs text-[#424844]">{product.rating_count} Verified Ratings</span>
                        <span className="inline-flex items-center gap-1 rounded-full bg-[#F6F3F2] border border-[#E9DFD0] px-2.5 py-0.5 text-xs font-semibold text-[#10271D]">
                            <Eye className="w-3.5 h-3.5" /> {Number(product.views_count || 0)} Views
                        </span>
                        <span className="inline-flex items-center gap-1 rounded-full bg-[#FFF0EE] border border-[#BA1A1A]/20 px-2.5 py-0.5 text-xs font-semibold text-[#BA1A1A]">
                            <Heart className="w-3.5 h-3.5 fill-[#BA1A1A]/20" /> {Number(product.likes_count || 0)} Likes
                        </span>
                        <span className={`text-xs font-semibold ${isUnavailable ? 'text-[#BA1A1A]' : 'text-[#10271D]'}`}>
                            {isUnavailable ? 'Out of Stock' : `In Stock (${product.stock_quantity} available)`}
                        </span>
                    </div>

                    <div className="artisanal-card rounded-lg p-5 space-y-1.5">
                        {activeEvent && (
                            <Link
                                to={`/events/${activeEvent.slug}`}
                                className="mb-1.5 inline-flex items-center gap-1.5 rounded-full bg-[#FFDCC2] text-[#765438] px-3 py-1 text-[11px] font-bold uppercase tracking-wider hover:bg-[#765438] hover:text-white transition"
                            >
                                🎉 {activeEvent.title} • Flat {activeEvent.discount_percent}% Event Discount Applied →
                            </Link>
                        )}
                        <div className="flex items-baseline gap-3 flex-wrap">
                            {discountPct > 0 && (
                                <span className="text-sm font-bold bg-[#FFDCC2] text-[#765438] px-2.5 py-0.5 rounded">-{discountPct}%</span>
                            )}
                            <span className="font-serif text-3xl font-semibold text-[#10271D]">{formatINR(finalPrice)}</span>
                            {hasSale && (
                                <span className="text-sm text-[#727974]">
                                    M.R.P.: <span className="line-through">{formatINR(websiteMrp)}</span>
                                </span>
                            )}
                        </div>
                        <div className="text-xs text-[#424844]">
                            Inclusive of all applicable taxes (GST) • {platform?.include_shipping_in_website_price !== false ? 'Free Shipping (₹0)' : `+ ${formatINR(Number(platform?.standard_shipping_fee ?? 70))} Standard Shipping`}
                        </div>
                        {!isUnavailable && onlineSave > 0 && (
                            <div className="mt-2 inline-flex flex-wrap items-center gap-1.5 rounded bg-[#CEE9D9]/60 border border-[#10271D]/15 px-3 py-1.5 text-xs font-medium text-[#10271D]">
                                <span>Pay Online Only &amp; Save {onlineDiscountPct}%:</span>
                                <strong>{formatINR(onlineNetPrice)}</strong>
                                <span className="text-[#424844]">(Save {formatINR(onlineSave)} on UPI / Cards)</span>
                            </div>
                        )}
                    </div>

                    {(product.short_description || product.description) && (
                        /<[a-z][\s\S]*>/i.test(product.short_description || product.description) ? (
                            <div
                                className="text-sm text-[#424844] leading-relaxed [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-5 [&_ol]:pl-5 [&_a]:text-[#10271D] [&_a]:underline"
                                dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(product.short_description || product.description) }}
                            />
                        ) : (
                            <p className="text-sm text-[#424844] leading-relaxed whitespace-pre-line">{product.short_description || product.description}</p>
                        )
                    )}

                    {product.variants?.filter((v) => v.is_active !== false).length > 0 && (
                        <div>
                            <label className="block text-[11px] font-semibold uppercase tracking-[0.08em] text-[#765438] mb-2">Select Finish / Size</label>
                            <div className="flex flex-wrap gap-2">
                                {product.variants.filter((v) => v.is_active !== false).map((v) => (
                                    <button
                                        key={v.id}
                                        type="button"
                                        onClick={() => setSelectedVariant(v.id)}
                                        className={`px-3.5 py-2 rounded text-xs font-semibold border transition ${
                                            selectedVariant === v.id
                                                ? 'bg-[#10271D] text-white border-[#10271D]'
                                                : 'bg-white text-[#1B1C1C] border-[#E9DFD0] hover:border-[#765438]'
                                        }`}
                                    >
                                        {v.name} {Number(v.price_adjustment) !== 0 ? `(${Number(v.price_adjustment) > 0 ? '+' : ''}${formatINR(v.price_adjustment)})` : ''}
                                        {Number(v.stock_quantity) === 0 ? ' • Out' : ''}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {product.is_customizable && (
                        <div>
                            <label className="block text-[11px] font-semibold uppercase tracking-[0.08em] text-[#765438] mb-1">Customization / Engraving Note</label>
                            <input
                                type="text"
                                value={customNote}
                                onChange={(e) => setCustomNote(e.target.value)}
                                placeholder="E.g., Name engraving or preferred cord color"
                                className="w-full rounded border border-[#E9DFD0] bg-white px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]"
                            />
                        </div>
                    )}

                    {isUnavailable ? (
                        <div className="pt-1">
                            <button
                                type="button"
                                disabled
                                className="w-full inline-flex items-center justify-center gap-2 rounded bg-[#ECE7E2] border border-[#E9DFD0] text-[#727974] py-3.5 px-6 text-xs font-semibold uppercase tracking-[0.08em] cursor-not-allowed"
                            >
                                Out of Stock
                            </button>
                        </div>
                    ) : (
                        <div className="flex flex-wrap sm:flex-nowrap items-center gap-3 pt-1">
                            <input
                                type="number"
                                min={1}
                                max={Math.max(1, product.stock_quantity)}
                                value={qty}
                                onChange={(e) => setQty(Math.max(1, Number(e.target.value)))}
                                className="w-16 sm:w-20 rounded border border-[#E9DFD0] bg-white px-3 py-3 text-center text-sm font-semibold"
                            />
                            <button
                                type="button"
                                onClick={handleAddToCart}
                                className="flex-1 inline-flex items-center justify-center gap-2 rounded bg-[#10271D] text-white py-3.5 px-5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] transition"
                            >
                                <ShoppingBag className="w-4 h-4" />
                                <span>Add to Cart</span>
                            </button>
                            <button
                                type="button"
                                onClick={handleBuyNow}
                                className="flex-1 inline-flex items-center justify-center gap-2 rounded bg-[#765438] text-white py-3.5 px-5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#5F4026] transition"
                            >
                                <Zap className="w-4 h-4" />
                                <span>Buy Now</span>
                            </button>
                            <button
                                type="button"
                                onClick={handleWishlistToggle}
                                title={wishlistIds.includes(product.id) ? 'Saved in Wishlist' : 'Save to Wishlist'}
                                aria-label="Save to Wishlist"
                                className={`p-3.5 rounded border transition ${
                                    wishlistIds.includes(product.id)
                                        ? 'border-[#BA1A1A]/30 bg-[#FFF0EE] text-[#BA1A1A]'
                                        : 'border-[#E9DFD0] bg-white text-[#765438] hover:border-[#10271D] hover:text-[#10271D]'
                                }`}
                            >
                                <Heart className={`w-4 h-4 ${wishlistIds.includes(product.id) ? 'fill-[#BA1A1A]' : ''}`} />
                            </button>
                        </div>
                    )}

                    <div className="grid grid-cols-3 gap-2 text-center bg-[#F6F3F2] border border-[#E9DFD0] rounded-lg p-3.5 text-[11px] text-[#424844]">
                        <div className="flex flex-col items-center gap-1">
                            <Truck className="w-4 h-4 text-[#10271D]" />
                            <span>Dispatch in {product.estimated_dispatch_days}d</span>
                        </div>
                        <div className="flex flex-col items-center gap-1">
                            <RotateCcw className="w-4 h-4 text-[#765438]" />
                            <span>{product.return_days ?? 7}-Day Replacement</span>
                        </div>
                        <div className="flex flex-col items-center gap-1">
                            <ShieldCheck className="w-4 h-4 text-[#10271D]" />
                            <span>100% Handmade</span>
                        </div>
                    </div>

                    {/* Amazon / Flipkart-style Pincode Serviceability & Delivery Check */}
                    <div className="artisanal-card rounded-lg p-4 space-y-2">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.1em] text-[#765438]">
                            Delivery Serviceability &amp; Dispatch Estimate
                        </div>
                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                const clean = pincode.trim();
                                if (!/^[1-9][0-9]{5}$/.test(clean)) {
                                    setPincodeInfo({ ok: false, text: 'Enter a valid 6-digit Indian pincode.' });
                                    return;
                                }
                                try {
                                    const { data } = await api.post('/marketplace/shipping-estimate', {
                                        product_id: product.id,
                                        pincode: clean,
                                        quantity: qty,
                                    });
                                    if (data.free_shipping || platform?.include_shipping_in_website_price !== false) {
                                        setPincodeInfo({
                                            ok: true,
                                            text: `Serviceable at ${clean} • Free Shipping (₹0) • Est. Delivery in 3–5 Days`,
                                        });
                                        return;
                                    }
                                    if (!data.courier_enabled) {
                                        setPincodeInfo({ ok: true, text: `Direct Studio Delivery for ${clean} • ${data.message}` });
                                        return;
                                    }
                                    const activeRates = (data.rates || []).filter((r) => r.enabled);
                                    const stdRate = Number(platform?.standard_shipping_fee ?? 70);
                                    const expRate = Number(platform?.express_shipping_fee ?? 120);
                                    const summary = activeRates.length > 0
                                        ? activeRates.map((r) => `Standard Tracked Delivery: ₹${r.cost} (${r.eta})`).slice(0, 1).join(' • ')
                                        : `Dispatched in ${product.estimated_dispatch_days || 2}d (Standard ₹${stdRate} / Express ₹${expRate})`;
                                    setPincodeInfo({
                                        ok: true,
                                        text: `Serviceable at ${clean} (${data.billable_weight_kg} kg billable): ${summary}`,
                                    });
                                } catch {
                                    setPincodeInfo({ ok: false, text: 'Unable to verify pincode rate right now.' });
                                }
                            }}
                            className="flex gap-2"
                        >
                            <input
                                type="text"
                                maxLength={6}
                                value={pincode}
                                onChange={(e) => setPincode(e.target.value.replace(/\D/g, ''))}
                                placeholder="Enter 6-digit Pincode (e.g. 452012)"
                                className="flex-1 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-xs focus:outline-none focus:border-[#10271D]"
                            />
                            <button
                                type="submit"
                                className="rounded bg-[#10271D] text-white px-4 py-2 text-xs font-semibold hover:bg-[#263D32]"
                            >
                                Check
                            </button>
                        </form>
                        {pincodeInfo && (
                            <p className={`text-xs font-medium ${pincodeInfo.ok ? 'text-[#10271D]' : 'text-[#BA1A1A]'}`}>
                                {pincodeInfo.text}
                            </p>
                        )}
                    </div>

                    {highlights.length > 0 && (
                        <div className="artisanal-card rounded-lg p-5 space-y-2.5">
                            <h2 className="font-serif text-lg font-semibold text-[#1B1C1C]">About This Item</h2>
                            <ul className="space-y-2 text-sm text-[#424844]">
                                {highlights.map((item, i) => (
                                    <li key={i} className="flex items-start gap-2">
                                        <CheckCircle2 className="w-4 h-4 text-[#10271D] shrink-0 mt-0.5" />
                                        <span>{item}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </div>

            {/* Product Description & Specifications */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <div className="lg:col-span-6 artisanal-card rounded-lg p-6 sm:p-8 space-y-3">
                    <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Artisan Notes &amp; Description</h2>
                    {/<[a-z][\s\S]*>/i.test(product.description || '') ? (
                        <div
                            className="text-sm text-[#424844] leading-relaxed space-y-2 [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-5 [&_ol]:pl-5 [&_h3]:font-serif [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-[#1B1C1C] [&_blockquote]:border-l-2 [&_blockquote]:border-[#765438] [&_blockquote]:pl-3 [&_a]:text-[#10271D] [&_a]:underline"
                            dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(product.description) }}
                        />
                    ) : (
                        <p className="text-sm text-[#424844] leading-relaxed whitespace-pre-line">{product.description}</p>
                    )}
                </div>

                {specs.length > 0 && (
                    <div className="lg:col-span-6 artisanal-card rounded-lg p-6 sm:p-8 space-y-4">
                        <div className="flex items-center gap-2">
                            <Award className="w-5 h-5 text-[#765438]" />
                            <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Material &amp; Specifications</h2>
                        </div>
                        <div className="divide-y divide-[#F0EDED] border border-[#E9DFD0] rounded overflow-hidden text-xs sm:text-sm">
                            {specs.map(([key, val]) => (
                                <div key={key} className="grid grid-cols-12">
                                    <div className="col-span-5 bg-[#FCF9F8] px-3 sm:px-4 py-2.5 font-semibold text-[#424844]">{key}</div>
                                    <div className="col-span-7 px-3 sm:px-4 py-2.5 text-[#1B1C1C]">{val}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>

            {/* Reviews */}
            <section className="artisanal-card rounded-lg p-6 sm:p-8 space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Patron Reviews ({product.reviews?.length || 0})</h2>
                    <div className="flex items-center gap-3 text-xs font-semibold text-[#424844]">
                        <span className="inline-flex items-center gap-1 text-[#10271D]"><Eye className="w-3.5 h-3.5" /> {Number(product.views_count || 0)} Views</span>
                        <span className="inline-flex items-center gap-1 text-[#BA1A1A]"><Heart className="w-3.5 h-3.5" /> {Number(product.likes_count || 0)} Likes</span>
                    </div>
                </div>
                {user && (
                    <form onSubmit={handleReviewSubmit} className="grid grid-cols-1 md:grid-cols-12 gap-3 bg-[#FCF9F8] border border-[#E9DFD0] p-4 rounded">
                        <select
                            value={reviewRating}
                            onChange={(e) => setReviewRating(Number(e.target.value))}
                            className="md:col-span-2 rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm"
                        >
                            {[5, 4, 3, 2, 1].map((r) => (
                                <option key={r} value={r}>{r} Stars</option>
                            ))}
                        </select>
                        <input
                            type="text"
                            value={reviewTitle}
                            onChange={(e) => setReviewTitle(e.target.value)}
                            placeholder="Review headline (optional)"
                            className="md:col-span-3 rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm"
                        />
                        <input
                            type="text"
                            value={reviewComment}
                            onChange={(e) => setReviewComment(e.target.value)}
                            placeholder="Share your experience with this handcrafted piece..."
                            className="md:col-span-5 rounded border border-[#E9DFD0] bg-white px-4 py-2 text-sm"
                        />
                        <button type="submit" className="md:col-span-2 rounded bg-[#765438] text-white px-4 py-2 text-xs font-semibold uppercase tracking-wider">
                            Post Review
                        </button>
                    </form>
                )}
                <div className="space-y-4">
                    {(product.reviews || []).map((rev) => (
                        <div key={rev.id} className="border-b border-[#F0EDED] pb-4 last:border-0 space-y-1.5">
                            <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div className="flex items-center gap-2">
                                    <span className="font-semibold text-[#1B1C1C]">{rev.user?.name || 'Patron'}</span>
                                    {rev.is_verified_purchase && (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                            <CheckCircle2 className="w-3 h-3" /> Verified Purchase
                                        </span>
                                    )}
                                </div>
                                <span className="text-[#10271D] font-semibold">{rev.rating} / 5 ★</span>
                            </div>
                            {rev.title && <div className="text-xs font-bold text-[#1B1C1C]">{rev.title}</div>}
                            <p className="text-sm text-[#424844]">{rev.comment}</p>
                            {rev.vendor_reply && (
                                <div className="mt-2 rounded-lg border-l-2 border-[#10271D] bg-[#FAF6F0] px-3.5 py-2 text-xs text-[#10271D]">
                                    <span className="font-bold">Artisan Reply ({product.shop?.name || 'Atelier'}):</span> {rev.vendor_reply}
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            </section>

            {/* Frequently Bought Together / Curated Craft Pair */}
            {bundleItems.length > 0 && !isUnavailable && (
                <section className="artisanal-card rounded-2xl p-5 sm:p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#E9DFD0] pb-3">
                        <div>
                            <div className="text-[10px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Curated Craft Combo</div>
                            <h2 className="font-serif text-xl sm:text-2xl font-semibold text-[#1B1C1C]">Frequently Bought Together</h2>
                        </div>
                        <span className="rounded-full bg-[#CEE9D9]/60 px-3 py-1 text-[11px] font-semibold text-[#10271D]">
                            Combine shipping &amp; unlock prepaid online discount
                        </span>
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                        <div className="lg:col-span-8 grid grid-cols-1 sm:grid-cols-3 gap-3">
                            {/* Current Product (locked checked) */}
                            <div className="rounded-xl border border-[#10271D] bg-[#FCF9F8] p-3 flex items-center gap-3">
                                <input type="checkbox" checked readOnly className="accent-[#10271D]" />
                                <img src={images[0]?.image_path} alt={product.name} className="w-12 h-12 rounded object-cover border border-[#E9DFD0] shrink-0" />
                                <div className="min-w-0 text-xs">
                                    <div className="font-semibold text-[#1B1C1C] truncate">{product.name}</div>
                                    <div className="font-bold text-[#10271D]">{formatINR(finalPrice)}</div>
                                </div>
                            </div>

                            {bundleItems.map((b) => {
                                const bPrice = getWebsitePrices(b).websiteSale;
                                const isChecked = bundleSelectedIds.includes(b.id);
                                return (
                                    <label
                                        key={b.id}
                                        className={`rounded-xl border p-3 flex items-center gap-3 cursor-pointer transition ${
                                            isChecked ? 'border-[#10271D] bg-[#FCF9F8]' : 'border-[#E9DFD0] bg-white opacity-75'
                                        }`}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={isChecked}
                                            onChange={(e) => setBundleSelectedIds(
                                                e.target.checked
                                                    ? [...bundleSelectedIds, b.id]
                                                    : bundleSelectedIds.filter((id) => id !== b.id)
                                            )}
                                            className="accent-[#10271D]"
                                        />
                                        <img
                                            src={b.images?.[0]?.image_path || '/images/craft-placeholder.svg'}
                                            alt={b.name}
                                            className="w-12 h-12 rounded object-cover border border-[#E9DFD0] shrink-0"
                                        />
                                        <div className="min-w-0 text-xs">
                                            <Link to={`/products/${b.slug}`} className="font-semibold text-[#1B1C1C] hover:underline truncate block">
                                                {b.name}
                                            </Link>
                                            <div className="font-bold text-[#10271D]">{formatINR(bPrice)}</div>
                                        </div>
                                    </label>
                                );
                            })}
                        </div>

                        <div className="lg:col-span-4 rounded-xl bg-[#FAF6F0] border border-[#E9DFD0] p-4 space-y-2.5 text-center sm:text-left">
                            {(() => {
                                const extraSum = bundleItems
                                    .filter((b) => bundleSelectedIds.includes(b.id))
                                    .reduce((s, b) => s + Number(getWebsitePrices(b).websiteSale || 0), 0);
                                const comboTotal = Math.round((finalPrice + extraSum) * 100) / 100;
                                return (
                                    <>
                                        <div className="text-xs text-[#5C4D40]">
                                            Combo Total ({1 + bundleSelectedIds.length} item{bundleSelectedIds.length === 0 ? '' : 's'}):{' '}
                                            <strong className="font-serif text-xl text-[#10271D]">{formatINR(comboTotal)}</strong>
                                        </div>
                                        <button
                                            type="button"
                                            disabled={bundleBusy}
                                            onClick={handleAddBundleToCart}
                                            className="w-full rounded bg-[#10271D] text-white py-2.5 px-4 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32] disabled:opacity-60"
                                        >
                                            {bundleBusy ? 'Adding Bundle...' : 'Add Bundle to Cart →'}
                                        </button>
                                    </>
                                );
                            })()}
                        </div>
                    </div>
                </section>
            )}

            {/* Related Crafts in Category */}
            {relatedProducts.length > 0 && (
                <section className="space-y-4">
                    <div className="flex items-center justify-between">
                        <div>
                            <div className="text-[10px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Explore Similar Creations</div>
                            <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">
                                More in {product.category?.name || product.shop?.name}
                            </h2>
                        </div>
                        {product.category?.slug && (
                            <Link to={`/marketplace?category=${product.category.slug}`} className="text-xs font-semibold text-[#10271D] underline">
                                View Category →
                            </Link>
                        )}
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                        {relatedProducts.map((rp) => (
                            <ProductCard key={rp.id} product={rp} />
                        ))}
                    </div>
                </section>
            )}

            <RecentlyViewedSection excludeProductId={product.id} />

            {/* Fullscreen Lightbox Image Zoom Modal */}
            {lightboxOpen && (
                <div className="fixed inset-0 z-50 bg-black/90 flex flex-col">
                    <div className="flex items-center justify-between px-4 sm:px-6 py-4 text-white border-b border-white/10">
                        <div className="text-xs sm:text-sm font-semibold truncate max-w-[60vw]">
                            {product.name} ({currentImageIdx + 1} / {images.length})
                        </div>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setLightboxScale((s) => Math.max(1, Number((s - 0.5).toFixed(1))))}
                                className="p-2 rounded-lg bg-white/10 hover:bg-white/20"
                                aria-label="Zoom Out"
                            >
                                <ZoomOut className="w-4 h-4" />
                            </button>
                            <span className="text-xs font-mono w-10 text-center">{lightboxScale}x</span>
                            <button
                                type="button"
                                onClick={() => setLightboxScale((s) => Math.min(3, Number((s + 0.5).toFixed(1))))}
                                className="p-2 rounded-lg bg-white/10 hover:bg-white/20"
                                aria-label="Zoom In"
                            >
                                <ZoomIn className="w-4 h-4" />
                            </button>
                            <button
                                type="button"
                                onClick={() => setLightboxOpen(false)}
                                className="p-2 rounded-lg bg-white/10 hover:bg-rose-600 ml-2"
                                aria-label="Close Zoom"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <div className="flex-1 relative overflow-auto flex items-center justify-center p-4">
                        {images.length > 1 && (
                            <button
                                type="button"
                                onClick={() => setActiveMediaIndex((currentImageIdx - 1 + images.length) % images.length)}
                                className="fixed left-3 sm:left-6 top-1/2 -translate-y-1/2 z-10 p-3 rounded-full bg-black/60 text-white hover:bg-black"
                                aria-label="Previous Image"
                            >
                                <ChevronLeft className="w-5 h-5" />
                            </button>
                        )}
                        <img
                            src={images[currentImageIdx]?.image_path}
                            alt={product.name}
                            style={{ transform: `scale(${lightboxScale})`, transition: 'transform 150ms ease' }}
                            className="max-h-[75vh] max-w-full object-contain rounded-xl select-none"
                        />
                        {images.length > 1 && (
                            <button
                                type="button"
                                onClick={() => setActiveMediaIndex((currentImageIdx + 1) % images.length)}
                                className="fixed right-3 sm:right-6 top-1/2 -translate-y-1/2 z-10 p-3 rounded-full bg-black/60 text-white hover:bg-black"
                                aria-label="Next Image"
                            >
                                <ChevronRight className="w-5 h-5" />
                            </button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
