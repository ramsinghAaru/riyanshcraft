import React from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Heart, ShoppingBag, Star, Store, Zap } from 'lucide-react';
import api, { formatINR, getWebsitePrices } from '../api/client';
import { useAuth } from '../context/AuthContext';
import PngIcon from './PngIcon';

export default function ProductCard({ product }) {
    const navigate = useNavigate();
    const { user, refreshCartCount, notify, platform, wishlistIds = [], toggleWishlist } = useAuth();
    const isWishlisted = wishlistIds.includes(product.id);
    const image = product.images?.[0]?.image_path || product.category?.image_path || '/images/craft-placeholder.svg';
    const { hasSale, websiteSale: activePrice, websiteMrp, discountPct, activeEvent } = getWebsitePrices(product);
    const includeShippingInPrice = platform?.include_shipping_in_website_price !== false;
    const stdShippingFee = includeShippingInPrice ? 0 : Number(platform?.standard_shipping_fee ?? 70);
    const isUnavailable = product.status === 'paused' || product.status === 'out_of_stock' || Number(product.stock_quantity || 0) < 1;

    const handleAddToCart = async (e) => {
        e.preventDefault();
        if (isUnavailable) return;
        if (!user) {
            notify('Please sign in to add items to your cart.', 'error');
            return;
        }
        try {
            await api.post('/customer/cart', { product_id: product.id, quantity: 1 });
            refreshCartCount();
            notify(`Added "${product.name}" to atelier bag`);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to add to cart', 'error');
        }
    };

    const handleBuyNow = async (e) => {
        e.preventDefault();
        if (isUnavailable) return;
        if (!user) {
            notify('Please sign in to buy this handcrafted piece.', 'error');
            navigate('/login');
            return;
        }
        try {
            await api.post('/customer/cart', { product_id: product.id, quantity: 1 });
            refreshCartCount();
            navigate('/cart');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to proceed to checkout', 'error');
        }
    };

    const handleWishlist = async (e) => {
        e.preventDefault();
        if (!user) {
            notify('Sign in to save favorites to your wishlist.', 'error');
            return;
        }
        await toggleWishlist(product.id);
    };

    return (
        <div className="group artisanal-card rounded-xl overflow-hidden hover:shadow-md hover:border-[#765438]/40 transition h-full flex flex-col">
            <Link to={`/products/${product.slug}`} className="relative aspect-[4/5] bg-[#F0EDED] overflow-hidden shrink-0">
                <img
                    src={image}
                    alt={product.name}
                    loading="lazy"
                    className={`w-full h-full object-cover object-center group-hover:scale-[1.03] transition duration-500 ${isUnavailable ? 'opacity-75 grayscale-[20%]' : ''}`}
                />
                {isUnavailable ? (
                    <span className="absolute top-3 left-3 bg-slate-900/90 text-white text-[10px] font-semibold uppercase tracking-[0.08em] px-2.5 py-1 rounded">
                        Out of Stock
                    </span>
                ) : activeEvent ? (
                    <span className="absolute top-3 left-3 bg-[#765438] text-white text-[10px] font-semibold uppercase tracking-[0.08em] px-2.5 py-1 rounded shadow-xs">
                        {activeEvent.badge_label || activeEvent.title} • {discountPct > 0 ? discountPct : activeEvent.discount_percent}% Off
                    </span>
                ) : hasSale && discountPct > 0 ? (
                    <span className="absolute top-3 left-3 bg-[#765438] text-white text-[10px] font-semibold uppercase tracking-[0.08em] px-2.5 py-1 rounded">
                        {discountPct}% Off
                    </span>
                ) : null}
                {product.sku && (
                    <span className="absolute bottom-2.5 left-3 bg-white/95 text-[#424844] font-mono text-[10px] font-semibold px-2 py-0.5 rounded border border-[#E9DFD0]">
                        {product.sku}
                    </span>
                )}
                <button
                    onClick={handleWishlist}
                    aria-label="Wishlist"
                    className={`absolute top-3 right-3 h-8 w-8 rounded-full border flex items-center justify-center transition ${
                        isWishlisted
                            ? 'bg-[#FFF0EE] border-[#BA1A1A]/30 text-[#BA1A1A]'
                            : 'bg-white/95 text-[#1B1C1C] border-[#E9DFD0] hover:bg-[#10271D] hover:text-white hover:border-[#10271D]'
                    }`}
                >
                    <PngIcon name={isWishlisted ? 'wishlist-active' : 'wishlist'} size={18} />
                </button>
            </Link>

            <div className="p-4 flex-1 flex flex-col justify-between gap-3">
                <div>
                    <div className="flex items-center justify-between text-[10px] text-[#765438] font-semibold uppercase tracking-[0.08em] mb-1.5">
                        <span className="truncate pr-2">{product.category?.name || 'Handcrafted'}</span>
                        <span className="inline-flex items-center gap-2 text-[#10271D] shrink-0">
                            <span className="inline-flex items-center gap-1 text-[#BA1A1A]">
                                <PngIcon name={isWishlisted ? 'wishlist-active' : 'like'} size={14} />
                                {Number(product.likes_count || 0)}
                            </span>
                            <span className="inline-flex items-center gap-1">
                                <PngIcon name="star" size={14} />
                                {Number(product.rating_avg || 0).toFixed(1)}
                            </span>
                        </span>
                    </div>
                    <Link to={`/products/${product.slug}`} className="font-serif font-medium text-base text-[#1B1C1C] hover:text-[#263D32] line-clamp-2 min-h-[2.75rem] leading-snug block">
                        {product.name}
                    </Link>
                    {product.shop && (
                        <Link
                            to={`/shop/${product.shop.slug}`}
                            className="mt-1.5 inline-flex items-center gap-1.5 text-xs text-[#424844] hover:text-[#10271D]"
                        >
                            <PngIcon name="shops" size={14} />
                            <span className="truncate">{product.shop.name}</span>
                        </Link>
                    )}
                </div>

                <div className="flex items-center justify-between gap-2 pt-3 border-t border-[#F0EDED]">
                    <div className="min-w-0 flex flex-col leading-tight">
                        <span className="text-base font-bold text-[#765438] whitespace-nowrap">{formatINR(activePrice)}</span>
                        {hasSale && (
                            <span className="text-[11px] line-through text-[#727974] whitespace-nowrap mt-0.5">
                                {formatINR(websiteMrp)}
                            </span>
                        )}
                        <span className="text-[10px] font-medium text-[#10271D] whitespace-nowrap mt-0.5">
                            {stdShippingFee === 0 ? 'Free Shipping (₹0)' : `+ ${formatINR(stdShippingFee)} shipping`}
                        </span>
                    </div>
                    {isUnavailable ? (
                        <span className="inline-flex items-center justify-center rounded bg-[#F0EDED] border border-[#E9DFD0] text-[#727974] px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider shrink-0">
                            Out of Stock
                        </span>
                    ) : (
                        <div className="flex items-center gap-1.5 shrink-0">
                            <button
                                onClick={handleAddToCart}
                                className="inline-flex items-center gap-1 rounded bg-[#10271D] text-white px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wider hover:bg-[#263D32] transition"
                                title="Add to Bag"
                            >
                                <PngIcon name="bag" size={14} />
                                <span>Add</span>
                            </button>
                            <button
                                onClick={handleBuyNow}
                                className="inline-flex items-center gap-1 rounded bg-[#765438] text-white px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wider hover:bg-[#5F4026] transition"
                                title="Buy Now"
                            >
                                <PngIcon name="buy" size={14} />
                                <span>Buy</span>
                            </button>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
