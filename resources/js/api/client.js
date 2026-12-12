import axios from 'axios';

const api = axios.create({
    baseURL: '/api/v1',
    headers: {
        Accept: 'application/json',
    },
});

api.interceptors.request.use((config) => {
    const token = localStorage.getItem('rl_token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

api.interceptors.response.use(
    (res) => res,
    (err) => {
        if (err.response?.status === 401) {
            localStorage.removeItem('rl_token');
        }
        if (err.response?.status === 429) {
            const retryAfter = err.response.data?.retry_after || err.response.headers?.['retry-after'] || 60;
            if (!err.response.data || typeof err.response.data !== 'object') {
                err.response.data = {};
            }
            if (!err.response.data.message) {
                err.response.data.message = `Too many requests. Please wait ${retryAfter} seconds before trying again.`;
            }
        }
        return Promise.reject(err);
    }
);

export const formatINR = (amount) => {
    const num = Number(amount || 0);
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 2,
    }).format(num);
};

export const calcPlatformDeductionBreakdown = (platformSalePrice, platform, customPlatformPrice = null) => {
    const sale = Math.round(Math.max(0, Number(platformSalePrice || 0)) * 100) / 100;
    if (!Number.isFinite(sale) || sale <= 0) {
        return { sale: 0, commission: 0, shipping: 0, deduction: 0, bankTransfer: 0 };
    }
    if (customPlatformPrice !== null && customPlatformPrice !== undefined && customPlatformPrice !== '') {
        const deduction = Math.round(Math.max(0, Number(customPlatformPrice)) * 100) / 100;
        return {
            sale,
            commission: deduction,
            shipping: 0,
            deduction,
            bankTransfer: Math.round(Math.max(0, sale - deduction) * 100) / 100,
        };
    }
    const includeShipping = platform?.include_shipping_in_website_price !== false;
    const shipping = includeShipping
        ? Math.round(Math.max(0, Number(platform?.standard_shipping_fee ?? 70)) * 100) / 100
        : 0;
    const flat = Math.max(0, Number(platform?.platform_price_flat || 0));
    const pct = Math.max(0, Math.min(200, Number(platform?.platform_price_percent || 0)))
        + Math.max(0, Math.min(90, Number(platform?.platform_commission_percent || 0)));
    const commission = Math.round(((sale * (pct / 100)) + flat) * 100) / 100;
    const deduction = Math.round((commission + shipping) * 100) / 100;
    const bankTransfer = Math.round(Math.max(0, sale - deduction) * 100) / 100;
    return { sale, commission, shipping, deduction, bankTransfer };
};

export const calcPlatformAddon = (basePrice, platform, customPlatformPrice = null) =>
    calcPlatformDeductionBreakdown(basePrice, platform, customPlatformPrice).deduction;

export const getWebsitePrices = (product) => {
    const mrpRaw = Number(product?.regular_price || 0);
    const saleRaw = Number(product?.sale_price || 0);
    const hasBaseSale = saleRaw > 0 && saleRaw < mrpRaw;
    const websiteSale = product?.website_sale_price !== undefined && product?.website_sale_price !== null
        ? Number(product.website_sale_price)
        : (hasBaseSale ? saleRaw : mrpRaw);
    const websiteMrp = product?.website_regular_price !== undefined && product?.website_regular_price !== null
        ? Number(product.website_regular_price)
        : mrpRaw;
    const platformAddon = Number(product?.platform_price_amount || 0);
    const activeEvent = product?.active_event || null;
    const hasSale = websiteSale > 0 && websiteMrp > websiteSale;
    const discountPct = hasSale && websiteMrp > 0
        ? Math.round(((websiteMrp - websiteSale) / websiteMrp) * 100)
        : 0;
    return { hasSale, websiteSale, websiteMrp, platformAddon, discountPct, activeEvent };
};

export const formatIST = (isoDate) => {
    if (!isoDate) return '—';
    return new Date(isoDate).toLocaleString('en-IN', {
        timeZone: 'Asia/Kolkata',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }) + ' IST';
};

export default api;
