import { getWebsitePrices } from '../api/client';

const GUEST_CART_KEY = 'rl_guest_cart_v1';
const RECENT_VIEWED_KEY = 'rl_recently_viewed_v1';

export function getGuestCart() {
    try {
        const raw = localStorage.getItem(GUEST_CART_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function saveGuestCart(items) {
    try {
        localStorage.setItem(GUEST_CART_KEY, JSON.stringify(items));
    } catch {
        // ignore storage quota failures
    }
}

export function buildGuestCartSummary(items = getGuestCart()) {
    const normalized = items.map((item) => {
        const unitPrice = Number(item.unit_price || 0);
        const quantity = Math.max(1, Number(item.quantity || 1));
        return {
            ...item,
            quantity,
            unit_price: unitPrice,
            line_total: Math.round(unitPrice * quantity * 100) / 100,
        };
    });
    const subtotal = Math.round(normalized.reduce((acc, it) => acc + it.line_total, 0) * 100) / 100;
    const item_count = normalized.reduce((acc, it) => acc + it.quantity, 0);

    return { items: normalized, subtotal, item_count };
}

export function addItemsToGuestCart(entries = []) {
    const current = getGuestCart();

    entries.forEach(({ product, variant = null, quantity = 1, custom_note = null }) => {
        if (!product?.id) return;
        const { websiteSale } = getWebsitePrices(product);
        const unitPrice = Math.round((websiteSale + Number(variant?.price_adjustment || 0)) * 100) / 100;
        const variantId = variant?.id || null;
        const key = `${product.id}:${variantId || 'base'}`;

        const idx = current.findIndex((c) => c.id === key);
        const qty = Math.max(1, Number(quantity || 1));

        if (idx >= 0) {
            current[idx] = {
                ...current[idx],
                quantity: current[idx].quantity + qty,
                custom_note: custom_note || current[idx].custom_note || null,
            };
        } else {
            current.push({
                id: key,
                product_id: product.id,
                product_variant_id: variantId,
                vendor_profile_id: product.vendor_profile_id,
                quantity: qty,
                custom_note: custom_note || null,
                unit_price: unitPrice,
                variant: variant ? { id: variant.id, name: variant.name, price_adjustment: variant.price_adjustment } : null,
                product: {
                    id: product.id,
                    slug: product.slug,
                    name: product.name,
                    vendor_profile_id: product.vendor_profile_id,
                    prepaid_discount_percent: product.prepaid_discount_percent,
                    effective_prepaid_discount_percent: product.effective_prepaid_discount_percent,
                    images: product.images?.slice(0, 1) || [],
                    shop: product.shop ? { id: product.shop.id, name: product.shop.name, slug: product.shop.slug } : null,
                },
            });
        }
    });

    saveGuestCart(current);
    return buildGuestCartSummary(current);
}

export function updateGuestCartItemQty(itemKey, quantity) {
    const current = getGuestCart().map((item) =>
        item.id === itemKey ? { ...item, quantity: Math.max(1, Number(quantity || 1)) } : item
    );
    saveGuestCart(current);
    return buildGuestCartSummary(current);
}

export function removeGuestCartItem(itemKey) {
    const next = getGuestCart().filter((item) => item.id !== itemKey);
    saveGuestCart(next);
    return buildGuestCartSummary(next);
}

export function clearGuestCart() {
    saveGuestCart([]);
}

export function recordRecentlyViewed(product) {
    if (!product?.id || !product?.slug) return;
    try {
        const current = getRecentlyViewed().filter((item) => item.id !== product.id);
        const { websiteSale } = getWebsitePrices(product);
        const entry = {
            id: product.id,
            slug: product.slug,
            name: product.name,
            shop_name: product.shop?.name || '',
            category_name: product.category?.name || '',
            image_path: product.images?.[0]?.image_path || product.category?.image_path || '/images/craft-placeholder.svg',
            price: websiteSale,
        };
        const next = [entry, ...current].slice(0, 8);
        localStorage.setItem(RECENT_VIEWED_KEY, JSON.stringify(next));
    } catch {
        // ignore storage errors
    }
}

export function getRecentlyViewed(excludeProductId = null) {
    try {
        const raw = localStorage.getItem(RECENT_VIEWED_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        if (!Array.isArray(parsed)) return [];
        return excludeProductId ? parsed.filter((p) => Number(p.id) !== Number(excludeProductId)) : parsed;
    } catch {
        return [];
    }
}
