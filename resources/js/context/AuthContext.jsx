import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import api from '../api/client';
import { buildGuestCartSummary, clearGuestCart, getGuestCart } from '../utils/storefrontStorage';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);
    const [cartCount, setCartCount] = useState(0);
    const [wishlistIds, setWishlistIds] = useState([]);
    const [platform, setPlatform] = useState({
        marketplace_name: 'RIYANSH LIVING',
        tagline: 'HOME DECOR • ARTISAN CRAFTS • PREMIUM LIFESTYLE — MULTI-CATEGORY MARKETPLACE',
        header_brand_subtitle: 'Curated Premium Living & Craft Marketplace',
        brand_logo_url: '/images/riyansh-logo.png',
        design_preset: 'emerald_walnut',
        theme_header_style: 'ivory',
        theme_primary_color: '#10271D',
        theme_accent_color: '#765438',
        theme_canvas_color: '#FCF9F8',
        theme_surface_color: '#FFFFFF',
        android_app_url: '/downloads/riyanshliving-live.apk',
        ios_app_url: '/download-app?os=ios',
        owner_company: 'RIYANSH TECH SOLUTIONS',
        admin_shop_name: 'Riyansh Craft Studio',
        admin_name: 'Praveen Singh',
        admin_address: '14 Ahirkhedi, Hawabangla, Indore',
        admin_phone: '9203861341',
        online_payment_discount_percent: 5,
        online_payment_discount_max: 500,
        standard_shipping_fee: 70,
        express_shipping_fee: 120,
        return_fixed_payout_deduction: 157,
        platform_commission_percent: 0,
        max_vendor_product_weight_kg: 6,
        fixed_courier_charge_enabled: false,
        include_shipping_in_website_price: true,
    });

    useEffect(() => {
        if (typeof document === 'undefined' || !platform) return;
        const root = document.documentElement.style;
        root.setProperty('--brand-primary', platform.theme_primary_color || '#10271D');
        root.setProperty('--brand-accent', platform.theme_accent_color || '#765438');
        root.setProperty('--brand-canvas', platform.theme_canvas_color || '#FCF9F8');
        root.setProperty('--brand-surface', platform.theme_surface_color || '#FFFFFF');
    }, [platform]);
    const [toast, setToast] = useState(null);

    const notify = useCallback((message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4500);
    }, []);

    const refreshCartCount = useCallback(async () => {
        if (!localStorage.getItem('rl_token')) {
            setCartCount(buildGuestCartSummary().item_count);
            return;
        }
        try {
            const { data } = await api.get('/customer/cart');
            setCartCount(data.item_count || 0);
        } catch {
            setCartCount(0);
        }
    }, []);

    const refreshWishlist = useCallback(async () => {
        if (!localStorage.getItem('rl_token')) {
            setWishlistIds([]);
            return;
        }
        try {
            const { data } = await api.get('/customer/wishlist');
            const ids = (data.wishlist || [])
                .map((w) => Number(w.product_id || w.product?.id || 0))
                .filter((id) => id > 0);
            setWishlistIds(ids);
        } catch {
            setWishlistIds([]);
        }
    }, []);

    const toggleWishlist = useCallback(async (productId) => {
        if (!localStorage.getItem('rl_token')) {
            notify('Sign in to save favorites to your wishlist.', 'error');
            return null;
        }
        try {
            const { data } = await api.post('/customer/wishlist/toggle', { product_id: productId });
            const wishlisted = Boolean(data.wishlisted);
            setWishlistIds((prev) => {
                if (wishlisted) {
                    return prev.includes(productId) ? prev : [...prev, productId];
                }
                return prev.filter((id) => id !== productId);
            });
            notify(data.message || (wishlisted ? 'Saved to wishlist.' : 'Removed from wishlist.'));
            return wishlisted;
        } catch {
            notify('Could not update wishlist', 'error');
            return null;
        }
    }, [notify]);

    const refreshMe = useCallback(async () => {
        const token = localStorage.getItem('rl_token');
        if (!token) {
            setUser(null);
            setWishlistIds([]);
            setLoading(false);
            return null;
        }
        try {
            const { data } = await api.get('/auth/me');
            setUser(data.user);
            refreshCartCount();
            refreshWishlist();
            return data.user;
        } catch {
            localStorage.removeItem('rl_token');
            setUser(null);
            setWishlistIds([]);
            return null;
        } finally {
            setLoading(false);
        }
    }, [refreshCartCount, refreshWishlist]);

    const refreshPlatform = useCallback(async () => {
        try {
            const { data } = await api.get('/marketplace/home');
            if (data.platform) setPlatform(data.platform);
        } catch {
            // ignore
        }
    }, []);

    useEffect(() => {
        refreshMe();
        refreshPlatform();
    }, [refreshMe, refreshPlatform]);

    const login = async (email, password) => {
        const { data } = await api.post('/auth/login', { email, password });
        localStorage.setItem('rl_token', data.token);
        setUser(data.user);

        const guestItems = getGuestCart();
        if (guestItems.length > 0 && data.user?.primary_role === 'customer') {
            try {
                await api.post('/customer/cart/bulk', {
                    items: guestItems.map((it) => ({
                        product_id: it.product_id,
                        product_variant_id: it.product_variant_id || null,
                        quantity: it.quantity || 1,
                        custom_note: it.custom_note || null,
                    })),
                });
                clearGuestCart();
            } catch {
                // ignore merge failure if item unavailable
            }
        }

        refreshCartCount();
        refreshWishlist();
        return data.user;
    };

    const logout = async () => {
        try {
            await api.post('/auth/logout');
        } catch {
            // ignore
        }
        localStorage.removeItem('rl_token');
        setUser(null);
        setCartCount(0);
        setWishlistIds([]);
    };

    const logoutAll = async () => {
        try {
            const { data } = await api.post('/auth/logout-all');
            notify(data?.message || 'Signed out from all active devices.');
        } catch {
            // ignore
        }
        localStorage.removeItem('rl_token');
        setUser(null);
        setCartCount(0);
        setWishlistIds([]);
    };

    return (
        <AuthContext.Provider
            value={{
                user,
                setUser,
                loading,
                cartCount,
                refreshCartCount,
                wishlistIds,
                wishlistCount: wishlistIds.length,
                refreshWishlist,
                toggleWishlist,
                refreshMe,
                login,
                logout,
                logoutAll,
                platform,
                refreshPlatform,
                toast,
                notify,
            }}
        >
            {children}
            {toast && (
                <div className="fixed bottom-5 right-5 z-50 max-w-sm rounded-xl border px-4 py-3 shadow-lg text-sm font-medium transition-all bg-white border-[#D9CBB8] text-[#2C241E]">
                    <div className="flex items-center gap-2">
                        <span
                            className={`h-2.5 w-2.5 rounded-full ${
                                toast.type === 'error' ? 'bg-red-600' : 'bg-[#2E4F3E]'
                            }`}
                        />
                        <span>{toast.message}</span>
                    </div>
                </div>
            )}
        </AuthContext.Provider>
    );
}

export const useAuth = () => useContext(AuthContext);
