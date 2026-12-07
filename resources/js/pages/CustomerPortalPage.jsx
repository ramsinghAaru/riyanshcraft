import React, { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import {
    CheckCircle2,
    Heart,
    HelpCircle,
    LogOut,
    MapPin,
    Package,
    PackageCheck,
    Printer,
    RotateCcw,
    Search,
    ShieldCheck,
    ShoppingBag,
    Store,
    Trash2,
    Truck,
    User,
    Wallet,
    X,
} from 'lucide-react';
import api, { formatINR, formatIST, getWebsitePrices } from '../api/client';
import { useAuth } from '../context/AuthContext';
import HelpDeskPanel from '../components/HelpDeskPanel';
import { applySeoMeta } from '../utils/seo';

const CUSTOMER_TABS = new Set(['orders', 'wallet', 'wishlist', 'profile', 'support']);

const CUSTOMER_TAB_SEO = {
    orders: {
        title: 'My Orders & Courier Tracking — My Account | RIYANSH LIVING',
        description: 'View all placed craft orders, courier AWB updates, GST invoices, and return requests on RIYANSH LIVING.',
        keywords: 'my orders, order tracking, courier AWB, GST invoice, Riyansh Living account',
    },
    wallet: {
        title: 'Store Wallet & Referrals — My Account | RIYANSH LIVING',
        description: 'Check your store wallet credits, instant refund history, and referral invite rewards on RIYANSH LIVING.',
        keywords: 'store wallet, referral code, cashback rewards, instant refunds, Riyansh Living',
    },
    wishlist: {
        title: 'Saved Wishlist Collections — My Account | RIYANSH LIVING',
        description: 'Manage your saved handcrafted home decor, ceramics, brassware, woodwork, macrame, and luxury gift favorites.',
        keywords: 'saved wishlist, luxury home decor favorites, Riyansh Living wishlist',
    },
    profile: {
        title: 'Profile, Saved Addresses & Security — My Account | RIYANSH LIVING',
        description: 'Manage delivery addresses, account profile details, and password security for your RIYANSH LIVING account.',
        keywords: 'customer profile, shipping addresses, account security, Riyansh Living',
    },
    support: {
        title: 'Customer Help Desk & Support Tickets — My Account | RIYANSH LIVING',
        description: 'Raise support tickets and view order assistance replies from RIYANSH LIVING.',
        keywords: 'customer support, help desk tickets, order help, Riyansh Living',
    },
};

function resolveCustomerTabFromLocation(pathname, search = '') {
    const seg = String(pathname || '')
        .replace(/^\/account\/?/, '')
        .split('/')[0]
        .trim()
        .replace(/-/g, '_');
    if (seg && CUSTOMER_TABS.has(seg)) {
        return seg;
    }

    const qTab = new URLSearchParams(search || '').get('tab')?.trim().replace(/-/g, '_');
    if (qTab && CUSTOMER_TABS.has(qTab)) {
        return qTab;
    }

    return 'orders';
}

const SHIP_STEPS = [
    ['pending', 'Order Placed'],
    ['confirmed', 'Order Accepted'],
    ['packed', 'Ready to Pick'],
    ['in_transit', 'Picked Up & Shipped'],
    ['out_for_delivery', 'Out for Delivery'],
    ['delivered', 'Delivered'],
];

const stepRank = (voStatus, shStatus) => {
    const sh = String(shStatus || '').toLowerCase();
    const st = String(voStatus || '').toLowerCase();
    if (st === 'delivered' || sh === 'delivered') return 5;
    if (sh === 'out_for_delivery') return 4;
    if (st === 'shipped' || ['picked_up', 'in_transit'].includes(sh)) return 3;
    if (st === 'processing' || sh === 'packed') return 2;
    if (st === 'confirmed') return 1;
    return 0;
};

export default function CustomerPortalPage() {
    const navigate = useNavigate();
    const location = useLocation();
    const { user, loading: authLoading, logout, logoutAll, refreshCartCount, refreshWishlist, refreshMe, notify } = useAuth();
    const [searchParams] = useSearchParams();
    const [tab, setTabState] = useState(() => resolveCustomerTabFromLocation(location.pathname, location.search));

    const setTab = (nextKey, replace = false) => {
        const safeKey = CUSTOMER_TABS.has(nextKey) ? nextKey : 'orders';
        setTabState(safeKey);
        const targetPath = safeKey === 'orders' ? '/account' : `/account/${safeKey}`;
        if (location.pathname !== targetPath || location.search) {
            navigate(targetPath, { replace });
        }
    };

    useEffect(() => {
        const resolved = resolveCustomerTabFromLocation(location.pathname, location.search);
        setTabState((prev) => (prev === resolved ? prev : resolved));
    }, [location.pathname, location.search]);

    useEffect(() => {
        const meta = CUSTOMER_TAB_SEO[tab] || CUSTOMER_TAB_SEO.orders;
        applySeoMeta({
            title: meta.title,
            description: meta.description,
            keywords: meta.keywords,
            canonicalPath: tab === 'orders' ? '/account' : `/account/${tab}`,
            noindex: true,
        });
    }, [tab]);
    const [orderFilter, setOrderFilter] = useState('all');
    const [orderSearch, setOrderSearch] = useState('');
    const [orders, setOrders] = useState([]);
    const [wishlist, setWishlist] = useState([]);
    const [tickets, setTickets] = useState([]);
    const [addresses, setAddresses] = useState([]);
    const [newAddr, setNewAddr] = useState({ label: 'Home', recipient_name: '', phone: '', address_line_1: '', city: '', state: '', pincode: '', is_default: true });
    const [profileForm, setProfileForm] = useState({ name: '', phone: '', city: '', state: '', pincode: '' });
    const [pwdForm, setPwdForm] = useState({ current_password: '', password: '', password_confirmation: '' });
    const [deleteForm, setDeleteForm] = useState({ current_password: '', reason: '' });
    const [deletingAccount, setDeletingAccount] = useState(false);
    const [invoiceModal, setInvoiceModal] = useState(null);
    const [ticketForm, setTicketForm] = useState({ subject: '', message: '' });
    const [returnTargetId, setReturnTargetId] = useState(null);
    const [returnReason, setReturnReason] = useState('');
    const [reorderingKey, setReorderingKey] = useState(null);
    const [walletData, setWalletData] = useState({ wallet_balance: 0, referral_code: '', referral_bonus_amount: 100, transactions: [] });

    const handleReorder = async (orderId, vendorOrderId = null) => {
        const key = vendorOrderId ? `vo-${vendorOrderId}` : `ord-${orderId}`;
        setReorderingKey(key);
        try {
            const { data } = await api.post(
                `/customer/orders/${orderId}/reorder`,
                vendorOrderId ? { vendor_order_id: vendorOrderId } : {}
            );
            refreshCartCount();
            notify(data.message || 'Items added to your bag!');
            navigate('/cart');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to reorder right now.', 'error');
        } finally {
            setReorderingKey(null);
        }
    };

    const loadWallet = () => {
        if (!user) return;
        api.get('/customer/wallet').then(({ data }) => setWalletData(data)).catch(() => {});
    };

    const loadOrders = () => {
        if (!user) return;
        api.get('/customer/orders').then(({ data }) => setOrders(data.data || []));
    };

    const loadWishlist = () => {
        if (!user) return;
        api.get('/customer/wishlist').then(({ data }) => setWishlist(data.wishlist || []));
    };

    const loadAddresses = () => {
        if (!user) return;
        api.get('/customer/addresses').then(({ data }) => setAddresses(data.addresses || []));
    };

    useEffect(() => {
        if (!user) return;
        loadOrders();
        loadWishlist();
        loadAddresses();
        loadWallet();
        api.get('/customer/support').then(({ data }) => setTickets(data.tickets || []));
        setProfileForm({
            name: user.name || '',
            phone: user.phone || '',
            city: user.city || '',
            state: user.state || '',
            pincode: user.pincode || '',
        });
    }, [user?.id]);

    if (authLoading) {
        return (
            <div className="max-w-xl mx-auto px-4 py-20 text-center text-sm text-[#424844]">
                Loading your Sanctuary Archive...
            </div>
        );
    }

    if (!user) {
        return (
            <div className="max-w-xl mx-auto px-4 py-20 text-center space-y-4">
                <div className="artisanal-card rounded-xl p-10 space-y-4">
                    <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">Patron Archive</div>
                    <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">Sign In to Your Sanctuary</h1>
                    <p className="text-sm text-[#424844]">Access your curated craft orders, delivery updates, and saved wishlist pieces.</p>
                    <Link to="/login" className="inline-block rounded-lg bg-[#10271D] text-white px-7 py-3 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]">
                        Sign In to Account
                    </Link>
                </div>
            </div>
        );
    }

    const submitTicket = async (e) => {
        e.preventDefault();
        try {
            const { data } = await api.post('/customer/support', ticketForm);
            setTickets([data.ticket, ...tickets]);
            setTicketForm({ subject: '', message: '' });
            notify('Support ticket raised!');
        } catch {
            notify('Could not submit ticket', 'error');
        }
    };

    const submitReturn = async (e, vendorOrderId) => {
        e.preventDefault();
        try {
            await api.post(`/customer/orders/${vendorOrderId}/return-request`, { reason: returnReason });
            notify('Return request submitted.');
            setReturnTargetId(null);
            setReturnReason('');
            loadOrders();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to request return', 'error');
        }
    };

    const removeWishlistItem = async (productId) => {
        try {
            await api.post('/customer/wishlist/toggle', { product_id: productId });
            setWishlist((prev) => prev.filter((item) => item.product_id !== productId && item.product?.id !== productId));
            refreshWishlist?.();
            notify('Removed from your curated wishlist.');
        } catch {
            notify('Could not update wishlist', 'error');
        }
    };

    const buyWishlistItemNow = async (product) => {
        if (!product?.id) return;
        try {
            await api.post('/customer/cart', { product_id: product.id, quantity: 1 });
            await refreshCartCount();
            navigate('/cart');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to proceed to checkout', 'error');
        }
    };

    const addWishlistToBag = async (product) => {
        if (!product?.id) return;
        try {
            await api.post('/customer/cart', { product_id: product.id, quantity: 1 });
            await refreshCartCount();
            notify(`Added "${product.name}" to your bag.`);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to add item to bag', 'error');
        }
    };

    const activeConsignmentCount = orders.reduce((acc, ord) => {
        const subOrders = ord.vendor_orders || [];
        return acc + subOrders.filter((vo) => !['delivered', 'cancelled', 'refunded'].includes(String(vo.status || '').toLowerCase())).length;
    }, 0);

    const filteredOrders = orders.filter((ord) => {
        const subOrders = ord.vendor_orders || [];
        const allDelivered = subOrders.length > 0 && subOrders.every((vo) => String(vo.status || '').toLowerCase() === 'delivered');
        const hasActive = subOrders.some((vo) => !['delivered', 'cancelled', 'refunded'].includes(String(vo.status || '').toLowerCase()));

        if (orderFilter === 'active' && !hasActive) return false;
        if (orderFilter === 'delivered' && !allDelivered) return false;

        if (orderSearch.trim()) {
            const q = orderSearch.trim().toLowerCase();
            const matchNumber = String(ord.order_number || '').toLowerCase().includes(q);
            const matchSub = subOrders.some(
                (vo) =>
                    String(vo.sub_order_number || '').toLowerCase().includes(q)
                    || String(vo.shop?.name || '').toLowerCase().includes(q)
                    || (vo.items || []).some((it) => String(it.product_name || '').toLowerCase().includes(q)),
            );
            return matchNumber || matchSub;
        }
        return true;
    });

    const tabLabelMap = {
        orders: 'Order History & Tracking',
        wishlist: 'Curated Wishlist',
        wallet: 'Wallet & Referrals',
        support: 'Help Desk',
    };

    return (
        <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-8 space-y-7">
            {/* Breadcrumb */}
            <nav className="flex items-center gap-2 text-[11px] uppercase tracking-[0.14em] text-[#727974]">
                <Link to="/" className="hover:text-[#10271D]">Home</Link>
                <span>/</span>
                <span className="text-[#424844]">My Account</span>
                <span>/</span>
                <span className="text-[#765438] font-semibold">{tabLabelMap[tab] || 'Patron Archive'}</span>
            </nav>

            {/* Editorial Patron Hero */}
            <div className="artisanal-card rounded-2xl p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                <div className="space-y-1.5">
                    <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">Patron Sanctuary &amp; Archive</div>
                    <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C]">Welcome, {user.name}</h1>
                    <p className="text-xs sm:text-sm text-[#424844]">
                        {user.email}{user.phone ? ` • ${user.phone}` : ''} — Track artisan consignments, courier AWB updates, and saved heirlooms.
                    </p>
                </div>

                <div className="flex flex-wrap gap-2.5 shrink-0">
                    <Link
                        to="/shop"
                        className="rounded-lg bg-[#10271D] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32] transition"
                    >
                        Explore Marketplace
                    </Link>
                    <Link
                        to="/cart"
                        className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] text-[#1B1C1C] px-4 py-2.5 text-xs font-semibold hover:bg-[#ECE7E2] transition"
                    >
                        View Shopping Bag
                    </Link>
                </div>
            </div>

            {/* 4 Summary Metrics Bento Grid */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between gap-3">
                    <div>
                        <div className="text-[10px] uppercase tracking-[0.12em] text-[#765438] font-semibold">Active Consignments</div>
                        <div className="font-serif text-2xl font-semibold text-[#10271D] mt-1">{activeConsignmentCount}</div>
                    </div>
                    <div className="w-10 h-10 rounded-lg bg-[#CEE9D9]/55 text-[#10271D] flex items-center justify-center shrink-0">
                        <Truck className="w-5 h-5" />
                    </div>
                </div>

                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between gap-3">
                    <div>
                        <div className="text-[10px] uppercase tracking-[0.12em] text-[#765438] font-semibold">Orders Placed</div>
                        <div className="font-serif text-2xl font-semibold text-[#1B1C1C] mt-1">{orders.length}</div>
                    </div>
                    <div className="w-10 h-10 rounded-lg bg-[#F6F3F2] text-[#765438] flex items-center justify-center shrink-0">
                        <Package className="w-5 h-5" />
                    </div>
                </div>

                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between gap-3">
                    <div>
                        <div className="text-[10px] uppercase tracking-[0.12em] text-[#765438] font-semibold">Saved Wishlist</div>
                        <div className="font-serif text-2xl font-semibold text-[#1B1C1C] mt-1">{wishlist.length}</div>
                    </div>
                    <div className="w-10 h-10 rounded-lg bg-[#FFDCC2]/60 text-[#765438] flex items-center justify-center shrink-0">
                        <Heart className="w-5 h-5" />
                    </div>
                </div>

                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between gap-3">
                    <div>
                        <div className="text-[10px] uppercase tracking-[0.12em] text-[#765438] font-semibold">Support Tickets</div>
                        <div className="font-serif text-2xl font-semibold text-[#1B1C1C] mt-1">{tickets.length}</div>
                    </div>
                    <div className="w-10 h-10 rounded-lg bg-[#F6F3F2] text-[#10271D] flex items-center justify-center shrink-0">
                        <HelpCircle className="w-5 h-5" />
                    </div>
                </div>
            </div>

            {/* 12-Column Portal Body */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-7 items-start">
                {/* Main Workspace (8 Cols) */}
                <div className="lg:col-span-8 space-y-6 min-w-0">
                    {tab === 'orders' && (
                        <div className="space-y-5">
                            {/* Filter Tabs + Order Search */}
                            <div className="artisanal-card rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex flex-wrap gap-1.5">
                                    {[
                                        ['all', `All Orders (${orders.length})`],
                                        ['active', 'Active & In Transit'],
                                        ['delivered', 'Delivered'],
                                    ].map(([fKey, fLabel]) => (
                                        <button
                                            key={fKey}
                                            type="button"
                                            onClick={() => setOrderFilter(fKey)}
                                            className={`px-3.5 py-1.5 rounded-lg text-xs font-semibold transition ${
                                                orderFilter === fKey
                                                    ? 'bg-[#10271D] text-white'
                                                    : 'bg-[#F6F3F2] text-[#424844] hover:text-[#10271D]'
                                            }`}
                                        >
                                            {fLabel}
                                        </button>
                                    ))}
                                </div>

                                <div className="relative sm:w-64">
                                    <Search className="w-3.5 h-3.5 text-[#727974] absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        value={orderSearch}
                                        onChange={(e) => setOrderSearch(e.target.value)}
                                        placeholder="Search order, workshop, craft..."
                                        className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] pl-8 pr-3 py-1.5 text-xs focus:outline-none focus:border-[#10271D]"
                                    />
                                </div>
                            </div>

                            {filteredOrders.length === 0 ? (
                                <div className="artisanal-card rounded-xl p-12 text-center space-y-3">
                                    <Package className="w-8 h-8 text-[#765438] mx-auto opacity-75" />
                                    <div className="font-serif text-xl font-semibold text-[#1B1C1C]">No matching craft orders found</div>
                                    <p className="text-xs text-[#424844] max-w-md mx-auto">
                                        {orders.length === 0
                                            ? 'You have not placed an order yet. Explore authentic Indian woodwork & macrame creations in our catalog.'
                                            : 'Try switching your filter or clearing your search query.'}
                                    </p>
                                    {orders.length === 0 && (
                                        <Link to="/shop" className="inline-block rounded-lg bg-[#10271D] text-white px-5 py-2 text-xs font-semibold">
                                            Browse Handcrafted Catalogue
                                        </Link>
                                    )}
                                </div>
                            ) : filteredOrders.map((order) => (
                                <div key={order.id} className="artisanal-card rounded-2xl p-5 sm:p-6 space-y-5">
                                    <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-[#F0EDED]">
                                        <div>
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <span className="font-serif font-semibold text-xl text-[#1B1C1C]">{order.order_number}</span>
                                                <span className="px-2.5 py-0.5 rounded-full bg-[#CEE9D9]/60 text-[#10271D] text-[10px] font-bold uppercase tracking-wider">
                                                    {order.payment_status}
                                                </span>
                                                <span className="px-2.5 py-0.5 rounded-full bg-[#F6F3F2] border border-[#E9DFD0] text-[#424844] text-[10px] font-bold uppercase tracking-wider">
                                                    {order.order_status}
                                                </span>
                                            </div>
                                            <div className="text-xs text-[#424844] mt-0.5">
                                                Placed {formatIST(order.created_at)} • Shipping: <strong className="uppercase">{Number(order.shipping_total || 0) <= 0 ? 'Free (₹0)' : formatINR(order.shipping_total)}</strong> • Payment: <strong className="uppercase">{order.payment_method}</strong>
                                            </div>
                                        </div>
                                        <div className="text-right space-y-1">
                                            <div className="text-[10px] uppercase tracking-wider text-[#727974] font-semibold">Order Total</div>
                                            <div className="font-serif font-bold text-xl text-[#10271D]">{formatINR(order.grand_total)}</div>
                                            {Number(order.online_payment_discount || 0) > 0 && (
                                                <div className="text-[11px] font-semibold text-emerald-700">
                                                    Online Payment Discount: -{formatINR(order.online_payment_discount)}
                                                </div>
                                            )}
                                            <div className="flex flex-wrap justify-end gap-2 pt-1">
                                                <button
                                                    type="button"
                                                    disabled={reorderingKey === `ord-${order.id}`}
                                                    onClick={() => handleReorder(order.id)}
                                                    className="inline-flex items-center gap-1 rounded border border-[#10271D] bg-[#10271D] px-2.5 py-1 text-[11px] font-semibold text-white hover:opacity-95 disabled:opacity-60"
                                                >
                                                    <RotateCcw className="w-3 h-3" />
                                                    {reorderingKey === `ord-${order.id}` ? 'Adding...' : 'Buy Again'}
                                                </button>
                                                <Link
                                                    to={`/track-order?order=${encodeURIComponent(order.order_number)}`}
                                                    className="inline-flex items-center gap-1 rounded border border-[#E9DFD0] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#10271D] hover:bg-[#FCF9F8]"
                                                >
                                                    <Truck className="w-3 h-3" /> Track
                                                </Link>
                                                {order.invoices?.length > 0 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => setInvoiceModal({ order, invoice: order.invoices[0] })}
                                                        className="inline-flex items-center gap-1 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-2.5 py-1 text-[11px] font-semibold text-[#10271D] hover:bg-white"
                                                    >
                                                        <Printer className="w-3 h-3" /> Tax Invoice
                                                    </button>
                                                )}
                                                {['pending', 'confirmed'].includes(order.order_status) && (
                                                    <button
                                                        type="button"
                                                        onClick={async () => {
                                                            if (!window.confirm(`Cancel order ${order.order_number}?`)) return;
                                                            try {
                                                                await api.post(`/customer/orders/${order.id}/cancel`);
                                                                notify('Order cancelled and stock restored.');
                                                                loadOrders();
                                                            } catch (err) {
                                                                notify(err.response?.data?.message || 'Unable to cancel order', 'error');
                                                            }
                                                        }}
                                                        className="rounded border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-100"
                                                    >
                                                        Cancel Order
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="space-y-4">
                                        {(order.vendor_orders || []).map((vo) => {
                                            const sh = vo.shipment || {};
                                            const currentRank = stepRank(vo.status, sh.status);
                                            const statusLabel = vo.status === 'processing'
                                                ? 'Ready to Pick'
                                                : vo.status === 'confirmed'
                                                    ? 'Accepted by Seller'
                                                    : String(vo.status || '').replace('_', ' ');
                                            return (
                                                <div key={vo.id} className="rounded-xl bg-[#FCF9F8] border border-[#E9DFD0] p-4 sm:p-5 space-y-4 text-xs">
                                                    <div className="flex flex-wrap justify-between items-center gap-2">
                                                        <div className="flex items-center gap-2 font-semibold text-[#1B1C1C]">
                                                            <Store className="w-4 h-4 text-[#765438]" />
                                                            <span>Atelier:</span>
                                                            {vo.shop?.slug ? (
                                                                <Link to={`/shop/${vo.shop.slug}`} className="text-[#10271D] hover:underline font-bold">
                                                                    {vo.shop?.name}
                                                                </Link>
                                                            ) : (
                                                                <span className="font-bold">{vo.shop?.name}</span>
                                                            )}
                                                            <span className="text-[#727974] font-mono font-normal">({vo.sub_order_number})</span>
                                                        </div>
                                                        <span className="uppercase px-2.5 py-0.5 rounded-full bg-white border border-[#E9DFD0] font-semibold text-[10px] text-[#765438]">
                                                            {statusLabel}
                                                        </span>
                                                    </div>

                                                    {/* 6-Step Seller Accept -> Ready to Pick -> Admin Shipping Flow */}
                                                    <div className="grid grid-cols-2 sm:grid-cols-6 gap-2.5 pt-1">
                                                        {SHIP_STEPS.map(([key, label], idx) => {
                                                            const done = idx <= currentRank;
                                                            return (
                                                                <div key={key} className="space-y-1.5">
                                                                    <div className={`h-2 rounded-full transition-all ${done ? 'bg-[#10271D]' : 'bg-[#E9DFD0]'}`} />
                                                                    <div className={`text-[11px] flex items-center gap-1 ${done ? 'text-[#10271D] font-bold' : 'text-[#727974]'}`}>
                                                                        {done && <CheckCircle2 className="w-3 h-3 shrink-0" />}
                                                                        <span className="truncate">{label}</span>
                                                                    </div>
                                                                </div>
                                                            );
                                                        })}
                                                    </div>

                                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 bg-white rounded-lg p-3.5 border border-[#E9DFD0]">
                                                        <div className="space-y-1.5">
                                                            <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold">Craft Items</div>
                                                            {vo.items?.map((it) => (
                                                                <div key={it.id} className="flex justify-between gap-2 text-[#1B1C1C]">
                                                                    {it.product?.slug ? (
                                                                        <Link to={`/products/${it.product.slug}`} className="truncate text-[#10271D] hover:underline font-medium">
                                                                            {it.product_name}{it.variant_name ? ` (${it.variant_name})` : ''} × {it.quantity}
                                                                        </Link>
                                                                    ) : (
                                                                        <span className="truncate">
                                                                            {it.product_name}{it.variant_name ? ` (${it.variant_name})` : ''} × {it.quantity}
                                                                        </span>
                                                                    )}
                                                                    <span className="font-semibold shrink-0">{formatINR(it.line_total)}</span>
                                                                </div>
                                                            ))}
                                                            {(order.vendor_orders || []).length > 1 && (
                                                                <div className="pt-1.5">
                                                                    <button
                                                                        type="button"
                                                                        disabled={reorderingKey === `vo-${vo.id}`}
                                                                        onClick={() => handleReorder(order.id, vo.id)}
                                                                        className="inline-flex items-center gap-1 text-[11px] font-semibold text-[#10271D] hover:underline disabled:opacity-60"
                                                                    >
                                                                        <RotateCcw className="w-3 h-3" />
                                                                        {reorderingKey === `vo-${vo.id}` ? 'Adding...' : 'Reorder this shipment'}
                                                                    </button>
                                                                </div>
                                                            )}
                                                        </div>
                                                        <div className="space-y-1.5 border-t md:border-t-0 md:border-l border-[#F0EDED] md:pl-4 pt-2.5 md:pt-0">
                                                            <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold">Courier Telemetry</div>
                                                            <div><strong className="text-[#1B1C1C]">Courier:</strong> {sh.courier_name || 'Assigning courier partner'}</div>
                                                            <div><strong className="text-[#1B1C1C]">AWB / Tracking:</strong> <span className="font-mono">{sh.tracking_number || 'Pending dispatch'}</span></div>
                                                            {sh.estimated_delivery_at && <div><strong className="text-[#1B1C1C]">Est. Delivery:</strong> {formatIST(sh.estimated_delivery_at)}</div>}
                                                            {sh.tracking_url && (
                                                                <a href={sh.tracking_url} target="_blank" rel="noreferrer" className="text-[#10271D] font-semibold underline inline-block pt-0.5">
                                                                    Track Package Live →
                                                                </a>
                                                            )}
                                                        </div>
                                                    </div>

                                                    {Array.isArray(sh.shipping_timeline) && sh.shipping_timeline.length > 0 && (
                                                        <div className="space-y-2 pt-1 bg-white/70 rounded-lg p-3 border border-[#F0EDED]">
                                                            <div className="font-semibold text-[#765438] uppercase text-[10px] tracking-wider">Shipment Milestones</div>
                                                            {sh.shipping_timeline.slice().reverse().map((ev, eIdx) => (
                                                                <div key={eIdx} className="flex flex-wrap justify-between gap-2 text-[11px] text-[#424844]">
                                                                    <span className="flex items-center gap-1.5">
                                                                        <PackageCheck className="w-3.5 h-3.5 text-[#10271D] shrink-0" />
                                                                        <span>{ev.label} {ev.location ? `(${ev.location})` : ''}</span>
                                                                    </span>
                                                                    <span className="text-[#727974]">{formatIST(ev.timestamp)}</span>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}

                                                    {['shipped', 'delivered'].includes(vo.status) && (
                                                        <div>
                                                            <button
                                                                type="button"
                                                                onClick={() => setReturnTargetId(returnTargetId === vo.id ? null : vo.id)}
                                                                className="text-xs font-semibold text-[#765438] hover:underline"
                                                            >
                                                                Request Return / Replacement
                                                            </button>
                                                            {returnTargetId === vo.id && (
                                                                <form onSubmit={(e) => submitReturn(e, vo.id)} className="mt-2 flex flex-col sm:flex-row gap-2">
                                                                    <input
                                                                        required
                                                                        placeholder="Describe damage or reason for return..."
                                                                        value={returnReason}
                                                                        onChange={(e) => setReturnReason(e.target.value)}
                                                                        className="flex-1 rounded-lg border border-[#E9DFD0] bg-white px-3 py-2 text-xs"
                                                                    />
                                                                    <button type="submit" className="rounded-lg bg-[#765438] text-white px-4 py-2 text-xs font-semibold hover:opacity-95">
                                                                        Submit Request
                                                                    </button>
                                                                </form>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    {tab === 'wishlist' && (
                        <div className="space-y-4">
                            {wishlist.length === 0 ? (
                                <div className="artisanal-card rounded-xl p-12 text-center space-y-3">
                                    <Heart className="w-8 h-8 text-[#765438] mx-auto opacity-75" />
                                    <div className="font-serif text-xl font-semibold text-[#1B1C1C]">Your Curated Wishlist is Empty</div>
                                    <p className="text-xs text-[#424844]">Save your favourite handcrafted wooden &amp; macrame creations while browsing ateliers.</p>
                                    <Link to="/marketplace" className="inline-block rounded-lg bg-[#10271D] text-white px-5 py-2 text-xs font-semibold">
                                        Discover Creations
                                    </Link>
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {wishlist.map((w) => {
                                        const prod = w.product;
                                        if (!prod) return null;
                                        return (
                                            <div key={w.id} className="artisanal-card rounded-xl p-4 flex gap-4 items-center justify-between hover:border-[#765438]/40 transition">
                                                <Link to={`/products/${prod.slug}`} className="flex items-center gap-3.5 min-w-0 flex-1">
                                                    <img
                                                        src={prod.images?.[0]?.image_path || '/images/craft-placeholder.svg'}
                                                        alt={prod.name}
                                                        className="w-20 h-20 rounded-lg object-cover border border-[#E9DFD0] shrink-0"
                                                    />
                                                    <div className="min-w-0">
                                                        {prod.shop?.name && (
                                                            <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold truncate">
                                                                {prod.shop.name}
                                                            </div>
                                                        )}
                                                        <div className="font-serif font-semibold text-base text-[#1B1C1C] truncate mt-0.5">{prod.name}</div>
                                                        <div className="text-sm text-[#10271D] font-bold mt-1">{formatINR(getWebsitePrices(prod).websiteSale)}</div>
                                                    </div>
                                                </Link>
                                                <div className="flex flex-col gap-1.5 shrink-0">
                                                    <button
                                                        type="button"
                                                        onClick={() => addWishlistToBag(prod)}
                                                        title="Add to Bag"
                                                        className="inline-flex items-center justify-center gap-1 rounded-lg bg-[#10271D] text-white px-3 py-1.5 text-[11px] font-semibold hover:bg-[#263D32]"
                                                    >
                                                        <ShoppingBag className="w-3.5 h-3.5" /> Add
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => buyWishlistItemNow(prod)}
                                                        title="Buy Now"
                                                        className="inline-flex items-center justify-center gap-1 rounded-lg bg-[#765438] text-white px-3 py-1.5 text-[11px] font-semibold hover:bg-[#5F4026]"
                                                    >
                                                        Buy Now
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => removeWishlistItem(prod.id)}
                                                        title="Remove from Wishlist"
                                                        className="inline-flex items-center justify-center gap-1 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] text-[#BA1A1A] px-3 py-1.5 text-[11px] font-semibold hover:bg-[#FFDAD6]/40"
                                                    >
                                                        <Trash2 className="w-3.5 h-3.5" /> Remove
                                                    </button>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    )}

                    {tab === 'wallet' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div className="rounded-2xl bg-[#10271D] text-white p-6 space-y-2">
                                    <div className="text-[10px] uppercase tracking-[0.16em] text-[#CEE9D9] font-semibold">Available Store Credit</div>
                                    <div className="font-serif text-3xl font-bold">{formatINR(walletData.wallet_balance)}</div>
                                    <p className="text-xs text-white/80">
                                        Use directly during checkout or receive instant return refunds without waiting 5–7 bank days.
                                    </p>
                                </div>

                                <div className="artisanal-card rounded-2xl p-6 space-y-2.5">
                                    <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">
                                        Refer Friends • Earn {formatINR(walletData.referral_bonus_amount || 100)} Each
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <code className="flex-1 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-xs font-bold font-mono text-[#10271D]">
                                            {walletData.referral_code || user.referral_code || 'RL-INVITE'}
                                        </code>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const code = walletData.referral_code || user.referral_code;
                                                const link = `${window.location.origin}/register/customer?ref=${encodeURIComponent(code || '')}`;
                                                navigator.clipboard?.writeText(link);
                                                notify('Referral signup link copied!');
                                            }}
                                            className="rounded bg-[#765438] text-white px-3.5 py-2 text-xs font-semibold hover:bg-[#5F4026]"
                                        >
                                            Copy Invite Link
                                        </button>
                                    </div>
                                    <p className="text-[11px] text-[#5C4D40]">
                                        Share your code with friends — both get {formatINR(walletData.referral_bonus_amount || 100)} wallet credit upon signup!
                                    </p>
                                </div>
                            </div>

                            <div className="artisanal-card rounded-2xl p-5 sm:p-6 space-y-4">
                                <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Wallet Ledger</h2>
                                {(walletData.transactions || []).length === 0 ? (
                                    <div className="text-xs text-[#6B5B4D] py-6 text-center">No wallet transactions recorded yet.</div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-[#FAF6F0] text-[#5C4D40]">
                                                <tr>
                                                    <th className="p-2.5">Date</th>
                                                    <th className="p-2.5">Description</th>
                                                    <th className="p-2.5">Source</th>
                                                    <th className="p-2.5 text-right">Amount</th>
                                                    <th className="p-2.5 text-right">Balance</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-[#F0EDED]">
                                                {walletData.transactions.map((tx) => (
                                                    <tr key={tx.id}>
                                                        <td className="p-2.5 text-[#5C4D40] whitespace-nowrap">{formatIST(tx.created_at)}</td>
                                                        <td className="p-2.5 text-[#1B1C1C]">{tx.description}</td>
                                                        <td className="p-2.5 uppercase text-[10px] font-semibold text-[#765438]">{String(tx.source || '').replace('_', ' ')}</td>
                                                        <td className={`p-2.5 text-right font-bold ${tx.type === 'credit' ? 'text-emerald-700' : 'text-rose-700'}`}>
                                                            {tx.type === 'credit' ? '+' : '-'}{formatINR(tx.amount)}
                                                        </td>
                                                        <td className="p-2.5 text-right font-mono font-semibold">{formatINR(tx.balance_after)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {tab === 'support' && (
                        <HelpDeskPanel
                            role="customer"
                            endpointBase="/customer/support"
                            tickets={tickets}
                            onTicketsChange={setTickets}
                        />
                    )}

                    {tab === 'profile' && (
                        <div className="space-y-6">
                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    try {
                                        await api.put('/auth/profile', profileForm);
                                        await refreshMe();
                                        notify('Profile updated cleanly.');
                                    } catch (err) {
                                        notify(err.response?.data?.message || 'Unable to update profile', 'error');
                                    }
                                }}
                                className="artisanal-card rounded-2xl p-6 space-y-4"
                            >
                                <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Profile Details</h2>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                                    <input required placeholder="Full Name" value={profileForm.name} onChange={(e) => setProfileForm({ ...profileForm, name: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2" />
                                    <input required placeholder="Mobile Number" value={profileForm.phone} onChange={(e) => setProfileForm({ ...profileForm, phone: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2" />
                                    <input placeholder="City" value={profileForm.city} onChange={(e) => setProfileForm({ ...profileForm, city: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2" />
                                    <input placeholder="State" value={profileForm.state} onChange={(e) => setProfileForm({ ...profileForm, state: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2" />
                                    <input maxLength={6} placeholder="PIN Code" value={profileForm.pincode} onChange={(e) => setProfileForm({ ...profileForm, pincode: e.target.value.replace(/\D/g, '') })} className="sm:col-span-2 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2 font-mono" />
                                </div>
                                <button type="submit" className="rounded-lg bg-[#10271D] text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider">Save Profile</button>
                            </form>

                            <div className="artisanal-card rounded-2xl p-6 space-y-4">
                                <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Saved Delivery Addresses</h2>
                                <div className="space-y-2">
                                    {addresses.length === 0 ? (
                                        <p className="text-xs text-[#727974]">No saved addresses yet.</p>
                                    ) : addresses.map((addr) => (
                                        <div key={addr.id} className="flex items-center justify-between gap-3 p-3 rounded-lg bg-[#FCF9F8] border border-[#E9DFD0] text-xs">
                                            <div>
                                                <div className="font-semibold text-[#1B1C1C]">{addr.recipient_name} • {addr.phone}</div>
                                                <div className="text-[#424844]">{addr.address_line_1}, {addr.city}, {addr.state} - {addr.pincode}</div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={async () => {
                                                    await api.delete(`/customer/addresses/${addr.id}`);
                                                    notify('Address removed.');
                                                    loadAddresses();
                                                }}
                                                className="text-rose-600 font-semibold hover:underline"
                                            >
                                                Delete
                                            </button>
                                        </div>
                                    ))}
                                </div>
                                <form
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        try {
                                            await api.post('/customer/addresses', newAddr);
                                            notify('Delivery address saved.');
                                            setNewAddr({ label: 'Home', recipient_name: '', phone: '', address_line_1: '', city: '', state: '', pincode: '', is_default: true });
                                            loadAddresses();
                                        } catch (err) {
                                            notify(err.response?.data?.message || 'Unable to save address', 'error');
                                        }
                                    }}
                                    className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-[#F0EDED] text-xs"
                                >
                                    <input required placeholder="Recipient Name" value={newAddr.recipient_name} onChange={(e) => setNewAddr({ ...newAddr, recipient_name: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-white px-3 py-2" />
                                    <input required placeholder="Phone" value={newAddr.phone} onChange={(e) => setNewAddr({ ...newAddr, phone: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-white px-3 py-2" />
                                    <input required placeholder="Street / House Address" value={newAddr.address_line_1} onChange={(e) => setNewAddr({ ...newAddr, address_line_1: e.target.value })} className="sm:col-span-2 rounded-lg border border-[#E9DFD0] bg-white px-3 py-2" />
                                    <input required placeholder="City" value={newAddr.city} onChange={(e) => setNewAddr({ ...newAddr, city: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-white px-3 py-2" />
                                    <input required placeholder="State" value={newAddr.state} onChange={(e) => setNewAddr({ ...newAddr, state: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-white px-3 py-2" />
                                    <input required maxLength={6} placeholder="PIN Code" value={newAddr.pincode} onChange={(e) => setNewAddr({ ...newAddr, pincode: e.target.value.replace(/\D/g, '') })} className="rounded-lg border border-[#E9DFD0] bg-white px-3 py-2 font-mono" />
                                    <button type="submit" className="rounded-lg bg-[#765438] text-white py-2 font-semibold uppercase tracking-wider">Add Address</button>
                                </form>
                            </div>

                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    try {
                                        await api.post('/auth/change-password', pwdForm);
                                        setPwdForm({ current_password: '', password: '', password_confirmation: '' });
                                        notify('Password changed cleanly.');
                                    } catch (err) {
                                        notify(err.response?.data?.message || 'Unable to change password', 'error');
                                    }
                                }}
                                className="artisanal-card rounded-2xl p-6 space-y-4"
                            >
                                <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Security &amp; Password</h2>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                                    <input required type="password" placeholder="Current Password" value={pwdForm.current_password} onChange={(e) => setPwdForm({ ...pwdForm, current_password: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2" />
                                    <input required type="password" placeholder="New Password (8+ chars)" value={pwdForm.password} onChange={(e) => setPwdForm({ ...pwdForm, password: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2" />
                                    <input required type="password" placeholder="Confirm New Password" value={pwdForm.password_confirmation} onChange={(e) => setPwdForm({ ...pwdForm, password_confirmation: e.target.value })} className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2" />
                                </div>
                                <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                    <button type="submit" className="rounded-lg bg-[#10271D] text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider">Update Password</button>
                                    <button
                                        type="button"
                                        onClick={async () => {
                                            await logoutAll();
                                            navigate('/login');
                                        }}
                                        className="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                    >
                                        Sign Out All Devices
                                    </button>
                                </div>
                            </form>

                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    if (!deleteForm.current_password) return;
                                    if (!window.confirm('Are you sure you want to permanently delete your account and profile? This action cannot be undone.')) {
                                        return;
                                    }
                                    setDeletingAccount(true);
                                    try {
                                        const res = await api.post('/auth/delete-account', deleteForm);
                                        localStorage.removeItem('rl_token');
                                        await refreshMe();
                                        notify(res.data?.message || 'Your account has been deleted.');
                                        navigate('/login');
                                    } catch (err) {
                                        notify(err.response?.data?.message || 'Unable to delete account.', 'error');
                                    } finally {
                                        setDeletingAccount(false);
                                    }
                                }}
                                className="rounded-2xl border border-rose-200 bg-rose-50/50 p-6 space-y-4"
                            >
                                <div>
                                    <h2 className="font-serif text-xl font-semibold text-rose-900">Delete Account &amp; Profile</h2>
                                    <p className="text-xs text-rose-700 mt-0.5">
                                        Close your customer profile permanently, remove saved wishlist/bag items, and sign out from all devices. Enter your current password to confirm.
                                    </p>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                    <input
                                        required
                                        type="password"
                                        placeholder="Confirm Current Password *"
                                        value={deleteForm.current_password}
                                        onChange={(e) => setDeleteForm({ ...deleteForm, current_password: e.target.value })}
                                        className="rounded-lg border border-rose-200 bg-white px-3 py-2"
                                    />
                                    <input
                                        placeholder="Reason for leaving (optional)"
                                        value={deleteForm.reason}
                                        onChange={(e) => setDeleteForm({ ...deleteForm, reason: e.target.value })}
                                        className="rounded-lg border border-rose-200 bg-white px-3 py-2"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={deletingAccount}
                                    className="rounded-lg bg-rose-700 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-rose-800 disabled:opacity-60"
                                >
                                    {deletingAccount ? 'Deleting Account...' : 'Delete My Account & Profile'}
                                </button>
                            </form>
                        </div>
                    )}
                </div>

                {/* Sticky Right Sidebar (4 Cols) */}
                <aside className="lg:col-span-4 space-y-5 lg:sticky lg:top-24">
                    <div className="artisanal-card rounded-2xl p-5 space-y-4">
                        <div className="flex items-center gap-3 pb-4 border-b border-[#F0EDED]">
                            <div className="w-11 h-11 rounded-full bg-[#10271D] text-white font-serif font-bold text-base flex items-center justify-center shrink-0">
                                {(user.name || 'P')[0]}
                            </div>
                            <div className="min-w-0">
                                <div className="font-serif font-semibold text-base text-[#1B1C1C] truncate">{user.name}</div>
                                <div className="text-xs text-[#727974] truncate">{user.email}</div>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            {[
                                ['orders', 'Order History & Tracking', '/images/icons/orders.png'],
                                ['wallet', `Wallet (${formatINR(walletData.wallet_balance || 0)})`, '/images/icons/wallet.png'],
                                ['wishlist', `Curated Wishlist (${wishlist.length})`, '/images/icons/coupons.png'],
                                ['profile', 'Profile, Addresses & Password', '/images/icons/account.png'],
                                ['support', `Help Desk (${tickets.length})`, '/images/icons/support.png'],
                            ].map(([id, label, iconPng]) => (
                                <button
                                    key={id}
                                    type="button"
                                    onClick={() => setTab(id)}
                                    className={`w-full flex items-center gap-2.5 px-3.5 py-2.5 rounded-lg text-xs font-semibold transition ${
                                        tab === id
                                            ? 'bg-[#10271D] text-white shadow-xs'
                                            : 'text-[#424844] hover:bg-[#F6F3F2] hover:text-[#10271D]'
                                    }`}
                                >
                                    <img src={iconPng} alt="" className="w-4 h-4 rounded shrink-0 object-contain" />
                                    <span>{label}</span>
                                </button>
                            ))}
                        </div>

                        <div className="pt-3 border-t border-[#F0EDED]">
                            <button
                                type="button"
                                onClick={async () => {
                                    await logout();
                                    navigate('/');
                                }}
                                className="w-full flex items-center justify-center gap-2 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] py-2 text-xs font-semibold text-[#BA1A1A] hover:bg-[#FFDAD6]/30 transition"
                            >
                                <LogOut className="w-3.5 h-3.5" /> Sign Out
                            </button>
                        </div>
                    </div>

                    {/* Heirloom Provenance Guarantee Card */}
                    <div className="rounded-2xl bg-[#10271D] text-white p-6 space-y-4 shadow-lg">
                        <div className="flex items-center gap-2 text-[10px] uppercase tracking-[0.16em] text-[#CEE9D9] font-semibold">
                            <ShieldCheck className="w-4 h-4" /> Heirloom Protection
                        </div>
                        <h3 className="font-serif text-xl font-semibold leading-snug">
                            Artisan Provenance &amp; Transit Guarantee
                        </h3>
                        <ul className="space-y-2 text-xs text-white/85">
                            <li className="flex items-start gap-2">
                                <CheckCircle2 className="w-4 h-4 text-[#CEE9D9] shrink-0 mt-0.5" />
                                <span>Seasoned timber &amp; 100% authentic natural cotton fibers verified at workshop dispatch.</span>
                            </li>
                            <li className="flex items-start gap-2">
                                <CheckCircle2 className="w-4 h-4 text-[#CEE9D9] shrink-0 mt-0.5" />
                                <span>Insured doorstep delivery with live order updates and tracking.</span>
                            </li>
                            <li className="flex items-start gap-2">
                                <CheckCircle2 className="w-4 h-4 text-[#CEE9D9] shrink-0 mt-0.5" />
                                <span>Easy inline return &amp; artisan replacement request on delivered consignments.</span>
                            </li>
                        </ul>
                        {tab !== 'support' && (
                            <button
                                type="button"
                                onClick={() => setTab('support')}
                                className="w-full rounded-lg bg-white text-[#10271D] py-2.5 text-xs font-semibold hover:bg-[#FCF9F8] transition"
                            >
                                Need Assistance? Message Concierge
                            </button>
                        )}
                    </div>
                </aside>
            </div>

            {invoiceModal && (
                <div className="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl border border-[#E9DFD0] max-w-xl w-full p-6 space-y-4 shadow-2xl">
                        <div className="flex items-center justify-between border-b border-[#F0EDED] pb-3">
                            <div>
                                <div className="text-[10px] uppercase tracking-wider font-bold text-[#765438]">Tax Invoice</div>
                                <h3 className="font-serif text-xl font-bold text-[#1B1C1C]">{invoiceModal.invoice.invoice_number}</h3>
                            </div>
                            <button type="button" onClick={() => setInvoiceModal(null)} className="p-1.5 rounded-lg hover:bg-slate-100">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-[#FCF9F8] p-3.5 rounded-lg border border-[#E9DFD0]">
                            <div>
                                <div className="font-bold text-[#10271D]">Issued By</div>
                                <div>{invoiceModal.invoice.issuer_name}</div>
                                <div className="text-[#424844]">{invoiceModal.invoice.issuer_address}</div>
                            </div>
                            <div>
                                <div className="font-bold text-[#10271D]">Billed To</div>
                                <div>{invoiceModal.invoice.billing_name}</div>
                                <div className="text-[#424844]">{invoiceModal.invoice.billing_address}</div>
                            </div>
                        </div>
                        <div className="divide-y divide-[#F0EDED] text-xs border border-[#E9DFD0] rounded-lg">
                            {(invoiceModal.invoice.line_items || []).map((li, idx) => (
                                <div key={idx} className="flex justify-between gap-3 p-2.5">
                                    <div>
                                        <div className="font-semibold text-[#1B1C1C]">{li.description} × {li.quantity}</div>
                                        <div className="text-[10px] text-[#6B5B4D]">
                                            {li.hsn_code ? `HSN ${li.hsn_code}` : 'Handicraft HSN'}
                                            {li.vendor_gstin && li.vendor_gstin !== 'UNREGISTERED' ? ` • Seller GSTIN: ${li.vendor_gstin}` : ''}
                                            {li.taxable_value ? ` • Taxable: ${formatINR(li.taxable_value)} + GST (${li.gst_percent || 5}%): ${formatINR(li.gst_amount || 0)}` : ''}
                                        </div>
                                    </div>
                                    <span className="font-semibold shrink-0">{formatINR(li.total)}</span>
                                </div>
                            ))}
                        </div>
                        <div className="space-y-1 text-xs text-right">
                            <div>Subtotal: <strong>{formatINR(invoiceModal.invoice.subtotal)}</strong></div>
                            {Number(invoiceModal.invoice.tax_amount || 0) > 0 && (
                                <div className="text-[#424844]">Included Tax (CGST+SGST/IGST): <strong>{formatINR(invoiceModal.invoice.tax_amount)}</strong></div>
                            )}
                            {Number(invoiceModal.invoice.discount_amount || 0) > 0 && (
                                <div className="text-emerald-700">Total Discount: <strong>-{formatINR(invoiceModal.invoice.discount_amount)}</strong></div>
                            )}
                            {Number(invoiceModal.order?.wallet_amount_used || 0) > 0 && (
                                <div className="text-emerald-700">Wallet Credit Used: <strong>-{formatINR(invoiceModal.order.wallet_amount_used)}</strong></div>
                            )}
                            <div>Shipping: <strong>{formatINR(invoiceModal.order.shipping_total)}</strong></div>
                            <div className="text-base font-bold text-[#10271D]">Grand Total: {formatINR(invoiceModal.invoice.total_amount)}</div>
                        </div>
                        <div className="flex justify-end gap-2 pt-2 border-t border-[#F0EDED]">
                            <button type="button" onClick={() => window.print()} className="inline-flex items-center gap-1.5 rounded-lg bg-[#10271D] text-white px-4 py-2 text-xs font-semibold">
                                <Printer className="w-3.5 h-3.5" /> Print Invoice
                            </button>
                            <button type="button" onClick={() => setInvoiceModal(null)} className="rounded-lg border border-[#E9DFD0] px-4 py-2 text-xs font-semibold">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
