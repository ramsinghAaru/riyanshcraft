import React, { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { ExternalLink, Eye, Heart, LogOut, Menu, MessageSquare, Send, Star, X } from 'lucide-react';
import api, { calcPlatformAddon, formatINR, formatIST, getWebsitePrices } from '../api/client';
import { sanitizeRichHtml } from '../components/RichTextEditor';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta, generateProductSeoFromFields, mergeAutoSeoFields } from '../utils/seo';
import CrmPanel from '../components/CrmPanel';
import CmsPanel from '../components/CmsPanel';
import ServerDataTable from '../components/ServerDataTable';
import RichTextEditor from '../components/RichTextEditor';
import SocialMarketingHub from '../components/social/SocialMarketingHub';
import PromoteProductModal from '../components/social/PromoteProductModal';
import AdminReturnsRtoPanel from '../components/operations/AdminReturnsRtoPanel';
import AdminCategoriesPanel from '../components/AdminCategoriesPanel';
import AdminReviewsPanel from '../components/AdminReviewsPanel';
import EngagementAnalyticsChart from '../components/EngagementAnalyticsChart';
import SellerOutreachHub from '../components/outreach/SellerOutreachHub';
import AdminSocialLinksPanel from '../components/AdminSocialLinksPanel';
import FirebasePushSettings from '../components/FirebasePushSettings';

const NAV_GROUPS = [
    {
        group: 'Dashboard',
        items: [
            ['overview', 'Overview', '/images/icons/overview.png'],
            ['crm', 'CRM & Leads', '/images/icons/crm.png'],
            ['support', 'Help Desk', '/images/icons/support.png'],
            ['page_builder', 'Page Builder', '/images/icons/cms.png'],
            ['cms', 'CMS & Pages', '/images/icons/cms.png'],
        ],
    },
    {
        group: 'Commerce & Sellers',
        items: [
            ['vendors', 'Vendors & KYC', '/images/icons/vendors.png'],
            ['shops', 'Shops', '/images/icons/shops.png'],
            ['products', 'Products Approval', '/images/icons/plans.png'],
            ['reviews', 'Reviews & Engagement', '/images/icons/wishlist-active.png'],
            ['orders', 'Orders & Shipping', '/images/icons/orders.png'],
            ['returns', 'Returns & RTO Management', '/images/icons/orders.png'],
            ['categories', 'Categories', '/images/icons/categories.png'],
            ['coupons', 'Coupons', '/images/icons/coupons.png'],
            ['events', 'Events & Sale Campaigns', '/images/icons/cms.png'],
            ['social_marketing', 'Social Media & Gemini AI', '/images/icons/cms.png'],
            ['seller_outreach', 'AI Seller Discovery & Email', '/images/icons/vendors.png'],
        ],
    },
    {
        group: 'Platform & System',
        items: [
            ['payments', 'Revenue & Payments', '/images/icons/payments.png'],
            ['integrations', 'Cashfree & SMTP Settings', '/images/icons/settings.png'],
            ['firebase_push', 'Firebase Push', '/images/icons/settings.png'],
            ['settings', 'Site Content & Settings', '/images/icons/settings.png'],
            ['courier', 'Courier APIs (Shiprocket & XpressBees)', '/images/icons/orders.png'],
            ['storage', 'Cloud Storage (S3)', '/images/icons/settings.png'],
            ['logs', 'Audit Logs', '/images/icons/logs.png'],
        ],
    },
];

const ALL_ITEMS = NAV_GROUPS.flatMap((g) => g.items);
const VALID_ADMIN_TABS = new Set(ALL_ITEMS.map(([key]) => key));

function resolveAdminTabFromLocation(pathname, search = '') {
    const rawSegment = String(pathname || '')
        .replace(/^\/admin\/?/, '')
        .split('/')[0]
        .trim()
        .replace(/-/g, '_');
    if (rawSegment === 'dashboard') {
        return 'overview';
    }
    if (rawSegment && VALID_ADMIN_TABS.has(rawSegment)) {
        return rawSegment;
    }

    const queryTab = new URLSearchParams(search || '').get('tab')?.trim().replace(/-/g, '_');
    if (queryTab === 'dashboard') {
        return 'overview';
    }
    if (queryTab && VALID_ADMIN_TABS.has(queryTab)) {
        return queryTab;
    }

    return 'overview';
}

export default function AdminDashboard() {
    const { user, loading: authLoading, logout, logoutAll, notify, platform, refreshPlatform } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();
    const [tab, setTabState] = useState(() => resolveAdminTabFromLocation(location.pathname, location.search));
    const [sidebarOpen, setSidebarOpen] = useState(false);

    const setTab = (nextKey, replace = false) => {
        const safeKey = VALID_ADMIN_TABS.has(nextKey) ? nextKey : 'overview';
        setTabState(safeKey);
        const targetPath = safeKey === 'overview' ? '/admin' : `/admin/${safeKey}`;
        if (location.pathname !== targetPath || location.search) {
            navigate(targetPath, { replace });
        }
    };

    useEffect(() => {
        const resolved = resolveAdminTabFromLocation(location.pathname, location.search);
        setTabState((prev) => (prev === resolved ? prev : resolved));
    }, [location.pathname, location.search]);

    useEffect(() => {
        const item = ALL_ITEMS.find(([k]) => k === tab) || ALL_ITEMS[0];
        const label = item?.[1] || 'Overview';
        applySeoMeta({
            title: `${label} — Admin Console | RIYANSH LIVING`,
            description: `Manage ${label.toLowerCase()} operations in the RIYANSH LIVING Super Admin Console.`,
            keywords: `${label}, admin console, Riyansh Living`,
            canonicalPath: tab === 'overview' ? '/admin' : `/admin/${tab}`,
            noindex: true,
        });
    }, [tab]);

    const [dash, setDash] = useState(null);
    const [vendors, setVendors] = useState([]);
    const [categories, setCategories] = useState([]);
    const [categoryTree, setCategoryTree] = useState([]);
    const [prodFilter, setProdFilter] = useState('');
    const [selectedProdIds, setSelectedProdIds] = useState([]);
    const [selectedOrderIds, setSelectedOrderIds] = useState([]);
    const [bulkActionBusy, setBulkActionBusy] = useState(false);
    const [editingProd, setEditingProd] = useState(null);
    const [adminSeoTouched, setAdminSeoTouched] = useState({ meta_title: false, meta_description: false, meta_keywords: false });
    const [coupons, setCoupons] = useState([]);
    const [events, setEvents] = useState([]);
    const [eventForm, setEventForm] = useState({
        id: null,
        title: '',
        badge_label: '',
        discount_percent: '15',
        starts_at: '',
        ends_at: '',
        description: '',
        banner_image_url: '',
        poster_image_url: '',
        is_active: true,
        notify_vendors: true,
    });
    const [eventBannerFile, setEventBannerFile] = useState(null);
    const [eventPosterFile, setEventPosterFile] = useState(null);
    const [eventSaving, setEventSaving] = useState(false);
    const [settings, setSettings] = useState([]);
    const [storageConfig, setStorageConfig] = useState({
        storage_driver: 'public',
        aws_access_key_id: '',
        aws_secret_access_key: '',
        has_secret: false,
        secret_preview: '',
        aws_default_region: 'ap-south-1',
        aws_bucket: '',
        aws_url: '',
        aws_endpoint: '',
        aws_use_path_style_endpoint: false,
    });
    const [storageTestResult, setStorageTestResult] = useState(null);
    const [storageTesting, setStorageTesting] = useState(false);
    const [integrationConfig, setIntegrationConfig] = useState({
        cashfree: {
            env: 'sandbox',
            app_id: '',
            secret_key: '',
            webhook_secret: '',
            has_secret_key: false,
            secret_key_preview: '',
            has_webhook_secret: false,
            webhook_secret_preview: '',
            api_version: '2025-01-01',
            webhook_url: '',
            configured: false,
        },
        smtp: {
            mailer: 'smtp',
            host: '',
            port: 587,
            username: '',
            password: '',
            has_password: false,
            password_preview: '',
            encryption: 'tls',
            from_address: 'no-reply@riyanshliving.in',
            from_name: 'RIYANSH LIVING',
            configured: false,
        },
    });
    const [integrationSaving, setIntegrationSaving] = useState(false);
    const [cashfreeTesting, setCashfreeTesting] = useState(false);
    const [cashfreeTestResult, setCashfreeTestResult] = useState(null);
    const [smtpTesting, setSmtpTesting] = useState(false);
    const [smtpTestEmail, setSmtpTestEmail] = useState('');
    const [smtpTestResult, setSmtpTestResult] = useState(null);
    const [courierConfig, setCourierConfig] = useState({
        shiprocket: {
            enabled: true, mode: 'testing', email: '', password: '', api_token: '',
            has_password: false, password_preview: '', has_api_token: false, api_token_preview: '',
            pickup_location: 'Primary', pickup_pincode: '452001',
            testing_url: 'https://apiv2.shiprocket.in', live_url: 'https://apiv2.shiprocket.in',
        },
        xpressbees_surface: {
            enabled: true, mode: 'testing', email: '', password: '', api_token: '',
            has_password: false, password_preview: '', has_api_token: false, api_token_preview: '',
            pickup_pincode: '452001', service_type: 'surface',
            testing_url: 'https://shipment.xpressbees.com/api', live_url: 'https://shipment.xpressbees.com/api',
        },
        shadowfax: {
            enabled: false, mode: 'testing', testing_token: '', live_token: '', api_token: '',
            has_testing_token: false, testing_token_preview: '', has_live_token: false, live_token_preview: '',
            has_api_token: false, api_token_preview: '',
            pickup_pincode: '452001', service_type: 'Regular',
            testing_url: 'https://dale.staging.shadowfax.in', live_url: 'https://dale.shadowfax.in',
        },
        service_charge: { flat_fee: 0, percent: 0 },
        courier_rules: {
            include_shipping_in_website_price: true,
            fixed_courier_charge_enabled: false,
            standard_shipping_fee: 70,
            express_shipping_fee: 120,
            return_fixed_payout_deduction: 157,
            max_vendor_product_weight_kg: 6,
        },
    });
    const [courierTestResult, setCourierTestResult] = useState(null);
    const [courierTesting, setCourierTesting] = useState('');
    const [courierSaving, setCourierSaving] = useState(false);

    const saveCourierSettings = async (nextConfig = courierConfig, customMessage = null) => {
        setCourierSaving(true);
        try {
            const { data } = await api.put('/admin/courier-settings', nextConfig);
            if (data.couriers) {
                setCourierConfig({
                    shiprocket: { ...nextConfig.shiprocket, ...data.couriers.shiprocket, password: '', api_token: '' },
                    xpressbees_surface: { ...nextConfig.xpressbees_surface, ...data.couriers.xpressbees_surface, password: '', api_token: '' },
                    shadowfax: { ...nextConfig.shadowfax, ...data.couriers.shadowfax, testing_token: '', live_token: '', api_token: '' },
                    service_charge: { ...nextConfig.service_charge, ...(data.couriers.service_charge || {}) },
                    courier_rules: { ...nextConfig.courier_rules, ...(data.couriers.courier_rules || {}) },
                });
            }
            await refreshPlatform();
            const msg = customMessage || data.message || 'Courier API settings saved cleanly.';
            notify(msg);
            setCourierTestResult({ ok: true, message: msg });
            return true;
        } catch (err) {
            const msg = err.response?.data?.message || 'Unable to save courier settings';
            notify(msg, 'error');
            setCourierTestResult({ ok: false, message: msg });
            return false;
        } finally {
            setCourierSaving(false);
        }
    };

    const toggleCourierEnabled = async (providerKey, providerLabel, checked) => {
        const previousConfig = courierConfig;
        const nextConfig = {
            ...courierConfig,
            [providerKey]: { ...courierConfig[providerKey], enabled: checked },
        };
        setCourierConfig(nextConfig);
        const ok = await saveCourierSettings(nextConfig, `${providerLabel} ${checked ? 'enabled' : 'disabled'} & saved!`);
        if (! ok) {
            setCourierConfig(previousConfig);
        }
    };
    const [rateCalcInput, setRateCalcInput] = useState({
        origin_pincode: '452001', destination_pincode: '110001', weight_grams: '1000', payment_method: 'cashfree',
    });
    const [rateCalcResult, setRateCalcResult] = useState(null);
    const [adminShipTarget, setAdminShipTarget] = useState(null);
    const [adminShipForm, setAdminShipForm] = useState({
        courier_name: 'Shiprocket', tracking_number: '', tracking_url: '', status: 'packed', location: 'Indore Hub', notes: '',
    });
    const [supportTickets, setSupportTickets] = useState([]);
    const [supportRoleFilter, setSupportRoleFilter] = useState('all');
    const [ticketReplyDrafts, setTicketReplyDrafts] = useState({});
    const [tableRefresh, setTableRefresh] = useState(0);

    const [newCoupon, setNewCoupon] = useState({ code: '', title: '', discount_type: 'percentage', discount_value: '10', min_order_amount: '500' });
    const [broadcast, setBroadcast] = useState({ target_role: 'all', title: '', message: '' });
    const [promoteTarget, setPromoteTarget] = useState(null);
    const [socialSubTab, setSocialSubTab] = useState('promote');
    const [socialFocusProduct, setSocialFocusProduct] = useState(null);
    const [brandSaving, setBrandSaving] = useState(false);

    const applyBrandThemeAction = async ({ file = null, brandLogoUrl = null, presetKey = null, headerStyle = null }) => {
        setBrandSaving(true);
        try {
            const fd = new FormData();
            if (file) fd.append('image', file);
            if (brandLogoUrl) fd.append('brand_logo_url', brandLogoUrl);
            if (presetKey) fd.append('design_preset', presetKey);
            if (headerStyle) fd.append('theme_header_style', headerStyle);

            const { data } = await api.post('/admin/brand-logo', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            if (Array.isArray(data?.settings)) {
                setSettings(data.settings);
            }
            await refreshPlatform();
            notify(data?.message || 'Website logo & design updated!');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to update logo & theme.', 'error');
        } finally {
            setBrandSaving(false);
        }
    };

    const loadOverview = async () => {
        try {
            const { data } = await api.get('/admin/dashboard');
            setDash(data);
        } catch {
            // handled
        }
    };

    const loadTabResources = async (activeTab) => {
        try {
            if (activeTab === 'vendors') {
                const vRes = await api.get('/admin/vendors', { params: { per_page: 100 } });
                setVendors(vRes.data.data || []);
            } else if (activeTab === 'products') {
                if (categories.length === 0) {
                    const cRes = await api.get('/admin/categories');
                    setCategories(cRes.data.categories || []);
                    setCategoryTree(cRes.data.tree || []);
                }
            } else if (activeTab === 'categories') {
                const cRes = await api.get('/admin/categories');
                setCategories(cRes.data.categories || []);
                setCategoryTree(cRes.data.tree || []);
            } else if (activeTab === 'coupons') {
                const cpRes = await api.get('/admin/coupons');
                setCoupons(cpRes.data.coupons || []);
            } else if (activeTab === 'events') {
                const evRes = await api.get('/admin/events');
                setEvents(evRes.data.events || []);
            } else if (activeTab === 'settings') {
                const stRes = await api.get('/admin/settings');
                setSettings(stRes.data.settings || []);
            } else if (activeTab === 'storage') {
                const sgRes = await api.get('/admin/storage-settings');
                if (sgRes.data.storage) {
                    setStorageConfig((prev) => ({
                        ...prev,
                        ...sgRes.data.storage,
                        aws_secret_access_key: '',
                    }));
                }
            } else if (activeTab === 'integrations') {
                const igRes = await api.get('/admin/integration-settings');
                if (igRes.data.integrations) {
                    setIntegrationConfig({
                        cashfree: { ...igRes.data.integrations.cashfree, secret_key: '', webhook_secret: '' },
                        smtp: { ...igRes.data.integrations.smtp, password: '' },
                    });
                }
            } else if (activeTab === 'courier') {
                const crRes = await api.get('/admin/courier-settings');
                if (crRes.data.couriers) {
                    setCourierConfig((prev) => ({
                        shiprocket: { ...prev.shiprocket, ...crRes.data.couriers.shiprocket, password: '', api_token: '' },
                        xpressbees_surface: { ...prev.xpressbees_surface, ...crRes.data.couriers.xpressbees_surface, password: '', api_token: '' },
                        shadowfax: { ...prev.shadowfax, ...crRes.data.couriers.shadowfax, testing_token: '', live_token: '', api_token: '' },
                        service_charge: { ...prev.service_charge, ...(crRes.data.couriers.service_charge || {}) },
                        courier_rules: { ...prev.courier_rules, ...(crRes.data.couriers.courier_rules || {}) },
                    }));
                }
            } else if (activeTab === 'support') {
                const spRes = await api.get('/admin/support');
                setSupportTickets(spRes.data.tickets || []);
            }
        } catch {
            // handled
        }
    };

    const bumpRefresh = () => {
        setTableRefresh((prev) => prev + 1);
        loadOverview();
        loadTabResources(tab);
    };

    useEffect(() => {
        if (user?.primary_role === 'super_admin') {
            loadOverview();
        }
    }, [user?.id]);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const params = new URLSearchParams(location.search);
        const connected = params.get('social_connected');
        const err = params.get('social_error');
        if (connected) {
            setSocialSubTab('accounts');
            setTab('social_marketing', true);
            notify(`Connected ${connected} social account successfully!`);
        } else if (err) {
            setSocialSubTab('accounts');
            setTab('social_marketing', true);
            notify(err, 'error');
        }
    }, [location.search]);

    useEffect(() => {
        if (user?.primary_role === 'super_admin') {
            loadTabResources(tab);
        }
    }, [user?.id, tab]);

    if (authLoading) {
        return (
            <div className="min-h-screen bg-[#F8F5EF] flex items-center justify-center p-4">
                <div className="text-sm font-medium text-[#424844]">Loading Super Admin Console...</div>
            </div>
        );
    }

    if (!user || user.primary_role !== 'super_admin') {
        return (
            <div className="min-h-screen bg-[#F8F5EF] flex items-center justify-center p-4">
                <div className="artisanal-card rounded-lg max-w-md w-full p-8 text-center space-y-4">
                    <img src={platform?.brand_logo_url || '/images/riyansh-logo.png'} alt={platform?.marketplace_name || 'RIYANSH LIVING'} className="h-14 mx-auto object-contain" />
                    <div className="text-[10px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Central Governance</div>
                    <h1 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Super Admin Console</h1>
                    <p className="text-sm text-[#424844]">
                        Restricted to RIYANSH TECH SOLUTIONS Super Admin (Praveen Singh).
                    </p>
                    <div className="flex gap-3 justify-center pt-2">
                        <Link to="/login" className="rounded bg-[#10271D] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]">
                            Sign In
                        </Link>
                        <Link to="/" className="rounded border border-[#E9DFD0] bg-white text-[#1B1C1C] px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:border-[#765438]">
                            Storefront
                        </Link>
                    </div>
                </div>
            </div>
        );
    }

    const stats = dash?.stats || {};
    const adminProfile = dash?.admin_profile || {};
    const activeItem = ALL_ITEMS.find(([k]) => k === tab) || ALL_ITEMS[0];

    const handleLogout = async () => {
        await logout();
        navigate('/login');
    };

    const SidebarContent = () => (
        <div className="flex flex-col h-full bg-[#FAF6F0] text-[#1B1C1C] border-r border-[#E9DFD0] select-none">
            <div className="px-4 py-4 border-b border-[#E9DFD0] flex items-center justify-between shrink-0 bg-[#FCF9F8]">
                <div className="flex items-center gap-3 min-w-0">
                    <img
                        src="/images/icons/studio-avatar.png"
                        alt="Riyansh Craft Studio"
                        loading="eager"
                        decoding="sync"
                        className="h-9 w-9 rounded object-contain bg-white p-0.5 shrink-0 border border-[#E9DFD0]"
                    />
                    <div className="min-w-0">
                        <div className="font-serif text-sm font-bold text-[#10271D] tracking-wide truncate">RIYANSH LIVING</div>
                        <div className="text-[10px] text-[#765438] font-semibold uppercase tracking-[0.08em] truncate">
                            Super Admin Console
                        </div>
                    </div>
                </div>
                <button onClick={() => setSidebarOpen(false)} className="lg:hidden text-[#424844] hover:text-[#10271D]">
                    <X className="w-5 h-5" />
                </button>
            </div>

            <nav className="flex-1 overflow-y-auto admin-sidebar-scroll px-3 py-3.5 space-y-4">
                {NAV_GROUPS.map((grp) => (
                    <div key={grp.group}>
                        <div className="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-[0.1em] text-[#765438]">
                            {grp.group}
                        </div>
                        <div className="space-y-0.5">
                            {grp.items.map(([key, label, iconPng]) => {
                                const active = tab === key;
                                return (
                                    <button
                                        key={key}
                                        onClick={() => {
                                            setTab(key);
                                            setSidebarOpen(false);
                                        }}
                                        className={`w-full flex items-center gap-2.5 px-2.5 py-2 rounded text-xs font-semibold transition ${
                                            active
                                                ? 'bg-[#10271D] text-white shadow-xs'
                                                : 'text-[#424844] hover:bg-[#E9DFD0]/45 hover:text-[#10271D]'
                                        }`}
                                    >
                                        <img
                                            src={iconPng}
                                            alt=""
                                            loading="eager"
                                            decoding="sync"
                                            className="w-5 h-5 rounded object-contain shrink-0 bg-white/90 p-0.5"
                                        />
                                        <span className="truncate">{label}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </nav>

            <div className="p-3.5 border-t border-[#E9DFD0] bg-[#FCF9F8] space-y-2.5 shrink-0">
                <div className="text-xs leading-snug">
                    <div className="font-semibold text-[#1B1C1C]">{adminProfile.admin_name || 'Praveen Singh'}</div>
                    <div className="text-[11px] text-[#424844] truncate">{adminProfile.address || '14 Ahirkhedi, Hawabangla, Indore'}</div>
                    <div className="text-[11px] font-semibold text-[#10271D]">Ph: {adminProfile.phone || '9203861341'}</div>
                </div>
                <button
                    onClick={handleLogout}
                    className="w-full flex items-center justify-center gap-2 rounded border border-[#E9DFD0] bg-white hover:bg-[#BA1A1A] text-[#424844] hover:text-white py-1.5 text-xs font-semibold transition"
                >
                    <LogOut className="w-3.5 h-3.5" />
                    <span>Sign Out</span>
                </button>
            </div>
        </div>
    );

    return (
        <div className="min-h-screen bg-[#F8F5EF] text-[#1B1C1C] flex font-sans overflow-x-hidden">
            {/* Desktop Fixed Sidebar */}
            <aside className="hidden lg:block w-64 shrink-0 sticky top-0 h-screen">
                <SidebarContent />
            </aside>

            {/* Mobile Sidebar Drawer */}
            {sidebarOpen && (
                <div className="fixed inset-0 z-50 lg:hidden flex">
                    <div className="w-64 h-full shadow-2xl">
                        <SidebarContent />
                    </div>
                    <div className="flex-1 bg-black/50" onClick={() => setSidebarOpen(false)} />
                </div>
            )}

            {/* Main Content Column */}
            <div className="flex-1 flex flex-col min-w-0">
                {/* Top Admin Bar */}
                <header className="sticky top-0 z-30 bg-[#FCF9F8]/95 backdrop-blur border-b border-[#E9DFD0] px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
                    <div className="flex items-center gap-3 min-w-0">
                        <button
                            onClick={() => setSidebarOpen(true)}
                            className="lg:hidden p-2 rounded border border-[#E9DFD0] bg-white text-[#1B1C1C]"
                            aria-label="Open Admin Menu"
                        >
                            <Menu className="w-5 h-5" />
                        </button>
                        <img src={activeItem[2]} alt="" className="w-7 h-7 rounded object-contain hidden sm:block shrink-0" />
                        <div className="min-w-0">
                            <div className="text-[10px] uppercase tracking-[0.1em] text-[#765438] font-semibold truncate">
                                Central Governance / {adminProfile.shop_name || 'Riyansh Craft Studio'}
                            </div>
                            <h1 className="font-serif text-lg sm:text-xl font-semibold text-[#1B1C1C] leading-tight truncate">{activeItem[1]}</h1>
                        </div>
                    </div>

                    <div className="flex items-center gap-2 sm:gap-3 shrink-0">
                        <Link
                            to="/shop/riyansh-craft-studio"
                            className="hidden sm:inline-flex items-center gap-1.5 rounded border border-[#E9DFD0] bg-white px-3 py-1.5 text-xs font-semibold text-[#1B1C1C] hover:border-[#765438]"
                        >
                            <img src="/images/icons/shops.png" alt="" className="w-4 h-4 rounded object-contain" />
                            <span>View Shop</span>
                        </Link>
                        <Link
                            to="/"
                            className="inline-flex items-center gap-1.5 rounded bg-[#10271D] text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-[#263D32]"
                        >
                            <ExternalLink className="w-3.5 h-3.5" />
                            <span>Storefront</span>
                        </Link>
                    </div>
                </header>

                {/* Admin Workspace Body */}
                <main className="flex-1 p-4 sm:p-6 space-y-6 max-w-[1440px] w-full mx-auto min-w-0">
                    {tab === 'overview' && (
                        <div className="space-y-6">
                            {/* Admin Details Banner */}
                            <div className="artisanal-card rounded-lg p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                                <div className="flex items-center gap-4 min-w-0">
                                    <img
                                        src={platform?.brand_logo_url || '/images/riyansh-logo.png'}
                                        alt={platform?.marketplace_name || 'RIYANSH LIVING'}
                                        className="h-12 w-auto object-contain shrink-0"
                                    />
                                    <div className="border-l border-[#E9DFD0] pl-4 min-w-0">
                                        <div className="text-[11px] font-semibold text-[#765438] uppercase tracking-[0.1em]">
                                            {adminProfile.owner_company || 'RIYANSH TECH SOLUTIONS'}
                                        </div>
                                        <div className="font-serif text-lg font-semibold text-[#1B1C1C] truncate">
                                            Super Admin Command Center — {adminProfile.admin_name || 'Praveen Singh'}
                                        </div>
                                        <div className="text-xs text-[#424844]">
                                            {adminProfile.address || '14 Ahirkhedi, Hawabangla, Indore'} • Mobile: +91 {adminProfile.phone || '9203861341'}
                                        </div>
                                    </div>
                                </div>
                                <div className="flex flex-wrap gap-2 shrink-0">
                                    <button onClick={() => setTab('settings')} className="rounded border border-[#E9DFD0] bg-[#FCF9F8] text-[#1B1C1C] px-3 py-2 text-xs font-semibold hover:border-[#765438]">
                                        Edit Admin Details
                                    </button>
                                    <button onClick={() => setTab('crm')} className="rounded bg-[#765438] text-white px-3.5 py-2 text-xs font-semibold hover:bg-[#5F4026]">
                                        Open CRM
                                    </button>
                                    <button onClick={() => setTab('cms')} className="rounded bg-[#10271D] text-white px-3.5 py-2 text-xs font-semibold hover:bg-[#263D32]">
                                        Open CMS
                                    </button>
                                    <button
                                        type="button"
                                        onClick={async () => {
                                            await logoutAll();
                                            navigate('/login');
                                        }}
                                        className="rounded border border-rose-300 bg-rose-50 text-rose-700 px-3 py-2 text-xs font-semibold hover:bg-rose-100"
                                    >
                                        Sign Out All Devices
                                    </button>
                                </div>
                            </div>

                            {/* 12 Standard PNG KPI Cards */}
                            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 gap-4">
                                {[
                                    ['Total Vendors', stats.total_vendors, '/images/icons/vendors.png'],
                                    ['Approved Vendors', stats.approved_vendors, '/images/icons/vendors.png'],
                                    ['Pending Vendors', stats.pending_vendors, '/images/icons/crm.png'],
                                    ['Active Shops', stats.active_shops, '/images/icons/shops.png'],
                                    ['Disabled Shops', stats.disabled_shops, '/images/icons/shops.png'],
                                    ['Platform Fees', formatINR(stats.total_platform_fees), '/images/icons/payments.png'],
                                    ['Monthly Platform', formatINR(stats.monthly_platform_fees), '/images/icons/payments.png'],
                                    ['Product Sales', formatINR(stats.total_product_sales), '/images/icons/orders.png'],
                                    ['Live Events', stats.active_events, '/images/icons/cms.png'],
                                    ['Total Customers', stats.total_customers, '/images/icons/crm.png'],
                                    ['Total Products', stats.total_products, '/images/icons/categories.png'],
                                    ['Total Orders', stats.total_orders, '/images/icons/orders.png'],
                                    ['Product Views', stats.total_product_views, '/images/icons/overview.png'],
                                    ['Shop Views', stats.total_shop_views, '/images/icons/shops.png'],
                                    ['Total Likes', stats.total_likes, '/images/icons/cms.png'],
                                    ['Total Reviews', stats.total_reviews, '/images/icons/cms.png'],
                                ].map(([label, val, iconPng]) => (
                                    <div key={label} className="artisanal-card rounded-lg p-4 flex flex-col justify-between gap-2">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-[10px] uppercase tracking-[0.06em] font-semibold text-[#765438]">{label}</span>
                                            <img src={iconPng} alt="" className="w-6 h-6 rounded object-contain shrink-0" />
                                        </div>
                                        <div className="font-serif text-lg sm:text-xl font-semibold text-[#1B1C1C] truncate">{val ?? 0}</div>
                                    </div>
                                ))}
                            </div>

                            {/* Broadcast Notification Card */}
                            <div className="artisanal-card rounded-lg p-5 space-y-3">
                                <div className="flex items-center gap-2 font-serif font-semibold text-base text-[#1B1C1C]">
                                    <Send className="w-4 h-4 text-[#10271D]" />
                                    <span>Broadcast Platform Notification</span>
                                </div>
                                <form
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        const { data } = await api.post('/admin/notifications/broadcast', broadcast);
                                        notify(data.message);
                                        setBroadcast({ target_role: 'all', title: '', message: '' });
                                    }}
                                    className="grid grid-cols-1 md:grid-cols-12 gap-3"
                                >
                                    <select value={broadcast.target_role} onChange={(e) => setBroadcast({ ...broadcast, target_role: e.target.value })} className="md:col-span-2 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm">
                                        <option value="all">All Users</option>
                                        <option value="vendor">Vendors</option>
                                        <option value="customer">Customers</option>
                                    </select>
                                    <input required placeholder="Notification Title" value={broadcast.title} onChange={(e) => setBroadcast({ ...broadcast, title: e.target.value })} className="md:col-span-3 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm" />
                                    <input required placeholder="Message body..." value={broadcast.message} onChange={(e) => setBroadcast({ ...broadcast, message: e.target.value })} className="md:col-span-5 rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm" />
                                    <button type="submit" className="md:col-span-2 rounded bg-[#10271D] text-white text-xs font-semibold uppercase tracking-wider py-2 hover:bg-[#263D32]">
                                        Dispatch
                                    </button>
                                </form>
                            </div>

                            {/* Real-Time Marketplace Engagement Graph */}
                            <EngagementAnalyticsChart
                                series={dash?.engagement_series || []}
                                onRefresh={loadOverview}
                                title="Platform Real-Time Views, Likes & Reviews"
                                subtitle="Click 'Reviews & Engagement' in the sidebar to moderate product/vendor reviews and view leaderboards."
                            />
                        </div>
                    )}

                    {tab === 'reviews' && (
                        <AdminReviewsPanel notify={notify} onModerationChange={loadOverview} />
                    )}

                    {tab === 'crm' && (
                        <CrmPanel basePath="/admin/crm" title="Super Admin CRM — Vendor Onboarding, B2B & VIP Customers" />
                    )}

                    {tab === 'page_builder' && <CmsPanel initialFilter="page" builderFocused />}

                    {tab === 'cms' && <CmsPanel />}

                    {tab === 'vendors' && (
                        <div className="space-y-6">
                            <ServerDataTable
                                endpoint="/admin/vendors"
                                refreshKey={tableRefresh}
                                searchPlaceholder="Search vendor, code, email, phone, city..."
                                emptyText="No vendors found."
                                columns={[
                                    {
                                        key: 'business_name',
                                        label: 'Vendor / Business',
                                        sortKey: 'business_name',
                                        render: (v) => (
                                            <div>
                                                <div className="font-bold text-slate-900 text-sm">{v.business_name}</div>
                                                <div className="text-slate-500 font-mono text-xs">{v.vendor_code}</div>
                                            </div>
                                        ),
                                    },
                                    {
                                        key: 'contact',
                                        label: 'Contact',
                                        sortKey: 'city',
                                        render: (v) => (
                                            <div className="text-xs text-slate-600">
                                                <div>{v.full_name} • {v.mobile_number}</div>
                                                <div>{v.email} • {v.city}</div>
                                            </div>
                                        ),
                                    },
                                    {
                                        key: 'approval_status',
                                        label: 'Status',
                                        sortKey: 'approval_status',
                                        render: (v) => (
                                            <div className="text-xs">
                                                <span className={`px-2 py-0.5 rounded-full font-semibold uppercase ${v.approval_status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                                                    {v.approval_status}
                                                </span>
                                                <span className="ml-1.5 px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-semibold uppercase">
                                                    KYC: {v.kyc_status}
                                                </span>
                                            </div>
                                        ),
                                    },
                                    {
                                        key: 'shop_status',
                                        label: 'Shop Status',
                                        render: (v) => (
                                            <span className={`px-2 py-0.5 rounded-full text-xs font-semibold uppercase ${v.shop?.status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'}`}>
                                                {v.shop?.status || 'pending'}
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'actions',
                                        label: 'Actions',
                                        headerClassName: 'text-right',
                                        cellClassName: 'text-right whitespace-nowrap space-x-2',
                                        render: (v) => (
                                            <>
                                                {v.approval_status !== 'approved' && (
                                                    <button onClick={() => api.post(`/admin/vendors/${v.id}/approve`).then(() => { notify('Vendor approved & shop live!'); bumpRefresh(); })} className="rounded-lg bg-emerald-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-emerald-700">
                                                        Approve
                                                    </button>
                                                )}
                                                {v.approval_status === 'pending' && (
                                                    <button onClick={() => api.post(`/admin/vendors/${v.id}/reject`, { reason: 'Incomplete KYC details' }).then(() => { notify('Vendor rejected'); bumpRefresh(); })} className="rounded-lg bg-rose-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-rose-700">
                                                        Reject
                                                    </button>
                                                )}
                                            </>
                                        ),
                                    },
                                ]}
                            />
                        </div>
                    )}

                    {tab === 'shops' && (
                        <ServerDataTable
                            endpoint="/admin/shops"
                            refreshKey={tableRefresh}
                            searchPlaceholder="Search shop name or slug..."
                            emptyText="No storefronts found."
                            columns={[
                                {
                                    key: 'name',
                                    label: 'Shop',
                                    sortKey: 'name',
                                    render: (s) => (
                                        <div className="flex items-center gap-2.5">
                                            <img src={s.logo_path || '/images/riyansh-craft-studio-logo.png'} alt="" className="w-8 h-8 rounded-lg object-contain border border-slate-200 bg-white" />
                                            <Link to={`/shop/${s.slug}`} className="font-bold text-sm text-slate-900 hover:text-emerald-700">{s.name}</Link>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'slug',
                                    label: 'Slug',
                                    sortKey: 'slug',
                                    cellClassName: 'font-mono text-xs text-slate-600',
                                    render: (s) => `/shop/${s.slug}`,
                                },
                                {
                                    key: 'products_count',
                                    label: 'Products & Engagement',
                                    render: (s) => (
                                        <div className="text-xs space-y-0.5">
                                            <div className="font-semibold text-slate-800">{s.products_count ?? 0} Products</div>
                                            <div className="flex items-center gap-2 text-[11px] font-semibold">
                                                <span className="text-[#10271D] inline-flex items-center gap-0.5"><Eye className="w-3 h-3" /> {s.views_count || 0}</span>
                                                <span className="text-[#BA1A1A] inline-flex items-center gap-0.5"><Heart className="w-3 h-3" /> {s.likes_count || 0}</span>
                                                <span className="text-amber-700 inline-flex items-center gap-0.5"><Star className="w-3 h-3 fill-amber-600" /> {Number(s.rating_avg || 0).toFixed(1)} ({s.rating_count || 0})</span>
                                            </div>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'status',
                                    label: 'Status',
                                    sortKey: 'status',
                                    render: (s) => (
                                        <span className={`px-2 py-0.5 rounded-full text-xs font-semibold uppercase ${s.status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}`}>
                                            {s.status}
                                        </span>
                                    ),
                                },
                                {
                                    key: 'actions',
                                    label: 'Action',
                                    headerClassName: 'text-right',
                                    cellClassName: 'text-right whitespace-nowrap',
                                    render: (s) =>
                                        s.status !== 'suspended' ? (
                                            <button onClick={() => api.post(`/admin/shops/${s.id}/suspend`, { reason: 'Admin compliance review' }).then(() => { notify('Shop suspended'); bumpRefresh(); })} className="rounded-lg bg-rose-600 text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-rose-700">
                                                Suspend
                                            </button>
                                        ) : (
                                            <button onClick={() => api.post(`/admin/shops/${s.id}/reactivate`).then(() => { notify('Shop reactivated'); bumpRefresh(); })} className="rounded-lg bg-emerald-600 text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-emerald-700">
                                                Reactivate
                                            </button>
                                        ),
                                },
                            ]}
                        />
                    )}

                    {tab === 'products' && (
                        <div className="space-y-5">
                            {editingProd && (
                                <form
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        const mrp = Number(editingProd.regular_price);
                                        if (!String(editingProd.name || '').trim() || String(editingProd.name || '').trim().length < 3) {
                                            notify('Product title must be at least 3 characters.', 'error');
                                            return;
                                        }
                                        if (!Number.isFinite(mrp) || mrp < 1) {
                                            notify('Regular MRP must be at least ₹1.', 'error');
                                            return;
                                        }
                                        if (editingProd.sale_price !== '' && editingProd.sale_price !== null) {
                                            const sale = Number(editingProd.sale_price);
                                            if (!Number.isFinite(sale) || sale <= 0 || sale >= mrp) {
                                                notify('Sale price must be > 0 and strictly less than Regular MRP.', 'error');
                                                return;
                                            }
                                        }
                                        try {
                                            await api.post(`/admin/products/${editingProd.id}`, {
                                                name: editingProd.name,
                                                short_description: editingProd.short_description || null,
                                                description: editingProd.description || null,
                                                meta_title: editingProd.meta_title || null,
                                                meta_description: editingProd.meta_description || null,
                                                meta_keywords: editingProd.meta_keywords || null,
                                                category_id: Number(editingProd.category_id),
                                                regular_price: mrp,
                                                sale_price: editingProd.sale_price ? Number(editingProd.sale_price) : null,
                                                platform_price: editingProd.platform_price !== '' && editingProd.platform_price !== null && editingProd.platform_price !== undefined ? Number(editingProd.platform_price) : null,
                                                stock_quantity: Number(editingProd.stock_quantity),
                                                weight_grams: editingProd.weight_grams ? Number(editingProd.weight_grams) : null,
                                                length_cm: editingProd.length_cm ? Number(editingProd.length_cm) : null,
                                                breadth_cm: editingProd.breadth_cm ? Number(editingProd.breadth_cm) : null,
                                                height_cm: editingProd.height_cm ? Number(editingProd.height_cm) : null,
                                                hsn_code: editingProd.hsn_code || null,
                                                estimated_dispatch_days: editingProd.estimated_dispatch_days ? Number(editingProd.estimated_dispatch_days) : 3,
                                                shipping_info: editingProd.shipping_info || null,
                                                courier_enabled: Boolean(editingProd.courier_enabled),
                                                courier_note: editingProd.courier_note || null,
                                                status: editingProd.status,
                                            });
                                            notify('Product updated by Admin!');
                                            setEditingProd(null);
                                            bumpRefresh();
                                        } catch (err) {
                                            notify(err.response?.data?.message || 'Failed to save product', 'error');
                                        }
                                    }}
                                    className="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-3 gap-3 shadow-xs"
                                >
                                    <div className="sm:col-span-3 flex justify-between items-center font-bold text-sm border-b border-slate-100 pb-2">
                                        <span>Edit Product Details ({editingProd.sku})</span>
                                        <button type="button" onClick={() => setEditingProd(null)} className="text-xs underline text-slate-500">Cancel</button>
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Product Title *</label>
                                        <input
                                            required
                                            minLength={3}
                                            value={editingProd.name}
                                            onChange={(e) => setEditingProd((prev) => mergeAutoSeoFields({ ...prev, name: e.target.value }, adminSeoTouched, categories))}
                                            placeholder="Product Name"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Category *</label>
                                        <select
                                            required
                                            value={editingProd.category_id}
                                            onChange={(e) => setEditingProd((prev) => mergeAutoSeoFields({ ...prev, category_id: e.target.value }, adminSeoTouched, categories))}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white"
                                        >
                                            {categoryTree.length > 0 ? categoryTree.map((parent) => (
                                                <optgroup key={parent.id} label={parent.name}>
                                                    <option value={parent.id}>{parent.name} (Parent)</option>
                                                    {(parent.children || []).map((child) => (
                                                        <option key={child.id} value={child.id}>↳ {child.name}</option>
                                                    ))}
                                                </optgroup>
                                            )) : categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Regular Price / MRP (₹) *</label>
                                        <input required type="number" min={1} step="any" value={editingProd.regular_price} onChange={(e) => setEditingProd({ ...editingProd, regular_price: e.target.value })} placeholder="MRP ₹" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Sale Price (₹ optional, &lt; MRP)</label>
                                        <input type="number" min={1} step="any" value={editingProd.sale_price} onChange={(e) => setEditingProd({ ...editingProd, sale_price: e.target.value })} placeholder="Sale ₹" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Platform Price Override (₹, blank = global rule)</label>
                                        <input type="number" min={0} step="any" value={editingProd.platform_price ?? ''} onChange={(e) => setEditingProd({ ...editingProd, platform_price: e.target.value })} placeholder="Auto from Global Platform Settings" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    {(() => {
                                        const mrpVal = Number(editingProd.regular_price || 0);
                                        const saleVal = editingProd.sale_price && Number(editingProd.sale_price) > 0 && Number(editingProd.sale_price) < mrpVal
                                            ? Number(editingProd.sale_price)
                                            : mrpVal;
                                        const deduction = calcPlatformAddon(saleVal, platform, editingProd.platform_price);
                                        const bankTransfer = Math.max(0, Math.round((saleVal - deduction) * 100) / 100);
                                        const freeCheckout = platform?.include_shipping_in_website_price !== false;
                                        const fixedRet = Number(platform?.return_fixed_payout_deduction ?? 157);
                                        return (
                                            <div className="sm:col-span-3 rounded-lg bg-emerald-50 border border-emerald-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                <span className="font-semibold text-emerald-900">
                                                    Platform Sale Price: <strong className="text-sm">{formatINR(saleVal)}</strong> (MRP {formatINR(mrpVal)}){' '}
                                                    • {freeCheckout ? 'Free Shipping (₹0) Checkout' : `+ ${formatINR(platform?.standard_shipping_fee ?? 70)} Checkout Shipping`}
                                                </span>
                                                <span className="text-emerald-700">
                                                    Less Shipping/Commission: -{formatINR(deduction)} • Est. Bank Transfer: <strong>{formatINR(bankTransfer)}</strong> • Return Deduct: -{formatINR(fixedRet)}
                                                </span>
                                            </div>
                                        );
                                    })()}
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Stock Quantity *</label>
                                        <input required type="number" min={0} value={editingProd.stock_quantity} onChange={(e) => setEditingProd({ ...editingProd, stock_quantity: e.target.value })} placeholder="Stock" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Product Weight (grams)</label>
                                        <input type="number" min={0} value={editingProd.weight_grams} onChange={(e) => setEditingProd({ ...editingProd, weight_grams: e.target.value })} placeholder="Weight in grams (e.g. 500)" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">HSN Code (GST)</label>
                                        <input value={editingProd.hsn_code} onChange={(e) => setEditingProd({ ...editingProd, hsn_code: e.target.value })} placeholder="e.g. 4420" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Dispatch Ready (Days)</label>
                                        <input type="number" min={1} max={30} value={editingProd.estimated_dispatch_days} onChange={(e) => setEditingProd({ ...editingProd, estimated_dispatch_days: e.target.value })} placeholder="3" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Package Length (cm)</label>
                                        <input type="number" min={0} step="any" value={editingProd.length_cm} onChange={(e) => setEditingProd({ ...editingProd, length_cm: e.target.value })} placeholder="Length (cm)" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Package Breadth (cm)</label>
                                        <input type="number" min={0} step="any" value={editingProd.breadth_cm} onChange={(e) => setEditingProd({ ...editingProd, breadth_cm: e.target.value })} placeholder="Breadth (cm)" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Package Height (cm)</label>
                                        <input type="number" min={0} step="any" value={editingProd.height_cm} onChange={(e) => setEditingProd({ ...editingProd, height_cm: e.target.value })} placeholder="Height (cm)" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Listing Status</label>
                                        <select value={editingProd.status} onChange={(e) => setEditingProd({ ...editingProd, status: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                                            <option value="active">Active (Published)</option>
                                            <option value="paused">Paused (Pause Selling)</option>
                                            <option value="out_of_stock">Out of Stock</option>
                                            <option value="pending_approval">Pending Approval</option>
                                            <option value="rejected">Rejected</option>
                                            <option value="draft">Draft</option>
                                            <option value="suspended">Suspended</option>
                                        </select>
                                    </div>
                                    <div className="flex flex-col justify-end">
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Shipping Mode</label>
                                        <label className="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 bg-slate-50">
                                            <input
                                                type="checkbox"
                                                checked={Boolean(editingProd.courier_enabled)}
                                                onChange={(e) => setEditingProd({ ...editingProd, courier_enabled: e.target.checked })}
                                            />
                                            <span>Standard Shipping Eligible</span>
                                        </label>
                                    </div>
                                    <div className="sm:col-span-3">
                                        <RichTextEditor
                                            compact
                                            label="Short Summary"
                                            minHeight="75px"
                                            placeholder="Product short summary..."
                                            value={editingProd.short_description}
                                            onChange={(val) => setEditingProd((prev) => mergeAutoSeoFields({ ...prev, short_description: val }, adminSeoTouched, categories))}
                                        />
                                    </div>
                                    <div className="sm:col-span-3 rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-xs font-bold text-slate-800">SEO Title, Meta Description &amp; Keywords (Auto-Filled)</span>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const catObj = categories.find((c) => String(c.id) === String(editingProd.category_id || ''));
                                                    const gen = generateProductSeoFromFields({
                                                        name: editingProd.name,
                                                        short_description: editingProd.short_description,
                                                        brand_name: editingProd.brand_name,
                                                        category_name: catObj?.name || '',
                                                    });
                                                    setAdminSeoTouched({ meta_title: false, meta_description: false, meta_keywords: false });
                                                    setEditingProd({ ...editingProd, ...gen });
                                                }}
                                                className="rounded border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-800 hover:bg-slate-100"
                                            >
                                                Auto-Fill SEO from Title &amp; Summary
                                            </button>
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">SEO Meta Title</label>
                                                <input
                                                    value={editingProd.meta_title || ''}
                                                    onChange={(e) => {
                                                        setAdminSeoTouched((t) => ({ ...t, meta_title: true }));
                                                        setEditingProd({ ...editingProd, meta_title: e.target.value });
                                                    }}
                                                    placeholder="Auto-filled from Product Title"
                                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">SEO Keywords</label>
                                                <input
                                                    value={editingProd.meta_keywords || ''}
                                                    onChange={(e) => {
                                                        setAdminSeoTouched((t) => ({ ...t, meta_keywords: true }));
                                                        setEditingProd({ ...editingProd, meta_keywords: e.target.value });
                                                    }}
                                                    placeholder="Auto-filled keywords"
                                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5"
                                                />
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className="block font-semibold text-slate-600 mb-1">SEO Meta Description</label>
                                                <input
                                                    value={editingProd.meta_description || ''}
                                                    onChange={(e) => {
                                                        setAdminSeoTouched((t) => ({ ...t, meta_description: true }));
                                                        setEditingProd({ ...editingProd, meta_description: e.target.value });
                                                    }}
                                                    placeholder="Auto-filled from Short Summary"
                                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                    <div className="sm:col-span-3">
                                        <RichTextEditor
                                            label="Full Product Description"
                                            minHeight="140px"
                                            placeholder="Formatted artisan product description..."
                                            value={editingProd.description}
                                            onChange={(val) => setEditingProd({ ...editingProd, description: val })}
                                        />
                                    </div>
                                    <button type="submit" className="sm:col-span-3 rounded-lg bg-slate-900 text-white py-2.5 text-xs font-semibold">Save Product</button>
                                </form>
                            )}

                            <ServerDataTable
                                endpoint="/admin/products"
                                extraParams={prodFilter ? { status: prodFilter } : {}}
                                refreshKey={tableRefresh}
                                searchPlaceholder="Search product name, SKU, shop, category..."
                                emptyText="No products match the filter."
                                toolbarLeft={
                                    <div className="flex flex-wrap gap-1.5">
                                        {[
                                            ['', 'All Products'],
                                            ['pending_approval', 'Pending Approval'],
                                            ['active', 'Published'],
                                            ['paused', 'Paused Sale'],
                                            ['out_of_stock', 'Out of Stock'],
                                            ['rejected', 'Rejected'],
                                            ['draft', 'Draft'],
                                        ].map(([st, lbl]) => (
                                            <button
                                                key={st}
                                                type="button"
                                                onClick={() => setProdFilter(st)}
                                                className={`px-2.5 py-1.5 rounded-lg text-xs font-semibold ${
                                                    prodFilter === st ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'
                                                }`}
                                            >
                                                {lbl}
                                            </button>
                                        ))}
                                    </div>
                                }
                                toolbarRight={
                                    selectedProdIds.length > 0 ? (
                                        <span className="text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg">
                                            {selectedProdIds.length} selected
                                        </span>
                                    ) : null
                                }
                                selectable
                                selectedIds={selectedProdIds}
                                onSelectionChange={setSelectedProdIds}
                                bulkBar={
                                    <div className="flex flex-wrap items-center justify-between gap-2 w-full">
                                        <div className="text-xs font-bold text-slate-800">
                                            {selectedProdIds.length} product(s) selected
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {[
                                                ['approve', 'Approve Live', 'bg-emerald-600 text-white hover:bg-emerald-700'],
                                                ['pause', 'Pause Sale', 'bg-amber-600 text-white hover:bg-amber-700'],
                                                ['resume', 'Resume Sale', 'bg-teal-700 text-white hover:bg-teal-800'],
                                                ['out_of_stock', 'Out of Stock', 'bg-orange-600 text-white hover:bg-orange-700'],
                                                ['reject', 'Reject', 'bg-rose-600 text-white hover:bg-rose-700'],
                                                ['delete', 'Delete', 'bg-rose-800 text-white hover:bg-rose-900'],
                                            ].map(([act, lbl, cls]) => (
                                                <button
                                                    key={act}
                                                    type="button"
                                                    disabled={bulkActionBusy}
                                                    onClick={async () => {
                                                        if ((act === 'delete' || act === 'reject') && !window.confirm(`${lbl} ${selectedProdIds.length} selected product(s)?`)) {
                                                            return;
                                                        }
                                                        setBulkActionBusy(true);
                                                        try {
                                                            const { data } = await api.post('/admin/products/bulk-action', {
                                                                product_ids: selectedProdIds,
                                                                action: act,
                                                            });
                                                            notify(data.message || `${lbl} completed!`);
                                                            setSelectedProdIds([]);
                                                            bumpRefresh();
                                                        } catch (err) {
                                                            notify(err.response?.data?.message || 'Bulk product action failed.', 'error');
                                                        } finally {
                                                            setBulkActionBusy(false);
                                                        }
                                                    }}
                                                    className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold disabled:opacity-50 ${cls}`}
                                                >
                                                    {lbl}
                                                </button>
                                            ))}
                                            <button
                                                type="button"
                                                onClick={() => setSelectedProdIds([])}
                                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                            >
                                                Clear
                                            </button>
                                        </div>
                                    </div>
                                }
                                columns={[
                                    {
                                        key: 'name',
                                        label: 'Product',
                                        sortKey: 'name',
                                        render: (p) => (
                                            <div className="flex items-center gap-2.5">
                                                <img src={p.images?.[0]?.image_path || '/images/craft-placeholder.svg'} alt="" className="w-10 h-10 rounded-lg object-cover border border-slate-200 shrink-0" />
                                                <div>
                                                    <div className="font-bold text-slate-900 text-xs">{p.name}</div>
                                                    <div className="text-slate-500 font-mono text-[11px]">{p.sku}</div>
                                                    <div className="flex items-center gap-2 text-[10px] font-semibold mt-0.5">
                                                        <span className="text-[#10271D] inline-flex items-center gap-0.5"><Eye className="w-3 h-3" /> {p.views_count || 0}</span>
                                                        <span className="text-[#BA1A1A] inline-flex items-center gap-0.5"><Heart className="w-3 h-3" /> {p.likes_count || 0}</span>
                                                        <span className="text-amber-700 inline-flex items-center gap-0.5"><Star className="w-3 h-3 fill-amber-600" /> {Number(p.rating_avg || 0).toFixed(1)} ({p.rating_count || 0})</span>
                                                    </div>
                                                </div>
                                            </div>
                                        ),
                                    },
                                    {
                                        key: 'shop_category',
                                        label: 'Shop & Category',
                                        render: (p) => (
                                            <div className="text-xs text-slate-600">
                                                <div className="font-semibold text-slate-800">{p.shop?.name}</div>
                                                <div>{p.category?.name}</div>
                                            </div>
                                        ),
                                    },
                                    {
                                        key: 'regular_price',
                                        label: 'Price & Stock',
                                        sortKey: 'regular_price',
                                        render: (p) => {
                                            const { websiteSale, platformAddon } = getWebsitePrices(p);
                                            const sellerBase = p.sale_price || p.regular_price;
                                            return (
                                                <div className="text-xs">
                                                    <div className="font-bold text-emerald-700">Website: {formatINR(websiteSale)}</div>
                                                    {platformAddon > 0 && (
                                                        <div className="text-[10px] text-slate-600">
                                                            Seller {formatINR(sellerBase)} + Platform {formatINR(platformAddon)}
                                                        </div>
                                                    )}
                                                    <div className="text-slate-500">Stock: {p.stock_quantity} • {p.weight_grams ? `${p.weight_grams}g` : '500g est.'}</div>
                                                </div>
                                            );
                                        },
                                    },
                                    {
                                        key: 'status',
                                        label: 'Status',
                                        sortKey: 'status',
                                        render: (p) => (
                                            <span className={`px-2 py-0.5 rounded-full font-semibold uppercase text-[10px] ${
                                                p.status === 'active' ? 'bg-emerald-100 text-emerald-800'
                                                    : p.status === 'pending_approval' ? 'bg-amber-100 text-amber-800'
                                                        : p.status === 'paused' ? 'bg-slate-200 text-slate-800'
                                                            : p.status === 'out_of_stock' ? 'bg-rose-100 text-rose-800'
                                                                : p.status === 'rejected' ? 'bg-rose-100 text-rose-800'
                                                                    : 'bg-slate-200 text-slate-700'
                                            }`}>
                                                {p.status === 'paused' ? 'Paused Sale' : p.status.replace('_', ' ')}
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'actions',
                                        label: 'Actions',
                                        headerClassName: 'text-right',
                                        cellClassName: 'text-right space-x-1.5 whitespace-nowrap text-xs',
                                        render: (p) => (
                                            <>
                                                {p.status === 'active' ? (
                                                    <button
                                                        onClick={() => api.patch(`/admin/products/${p.id}/status`, { status: 'paused' }).then(() => { notify('Product sale paused (shows Out of Stock).'); bumpRefresh(); })}
                                                        className="rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-2.5 py-1 font-semibold hover:bg-amber-100"
                                                    >
                                                        Pause Sale
                                                    </button>
                                                ) : (
                                                    <button
                                                        onClick={() => api.post(`/admin/products/${p.id}/approve`).then(() => { notify('Product active & live!'); bumpRefresh(); })}
                                                        className="rounded-lg bg-emerald-600 text-white px-2.5 py-1 font-semibold"
                                                    >
                                                        {['paused', 'out_of_stock'].includes(p.status) ? 'Resume Sale' : 'Approve'}
                                                    </button>
                                                )}
                                                {p.status === 'pending_approval' && (
                                                    <button onClick={() => api.post(`/admin/products/${p.id}/reject`, { reason: 'Catalog quality check' }).then(() => { notify('Product rejected'); bumpRefresh(); })} className="rounded-lg bg-rose-600 text-white px-2.5 py-1 font-semibold">
                                                        Reject
                                                    </button>
                                                )}
                                                <button
                                                    onClick={() => {
                                                        setAdminSeoTouched({
                                                            meta_title: Boolean(p.meta_title),
                                                            meta_description: Boolean(p.meta_description),
                                                            meta_keywords: Boolean(p.meta_keywords),
                                                        });
                                                        const catObj = categories.find((c) => String(c.id) === String(p.category_id || ''));
                                                        const fallbackSeo = generateProductSeoFromFields({
                                                            name: p.name,
                                                            short_description: p.short_description || '',
                                                            brand_name: p.brand_name || 'RIYANSH LIVING',
                                                            category_name: catObj?.name || p.category?.name || '',
                                                        });
                                                        setEditingProd({
                                                            id: p.id,
                                                            sku: p.sku,
                                                            name: p.name,
                                                            brand_name: p.brand_name || 'RIYANSH LIVING',
                                                            short_description: p.short_description || '',
                                                            description: p.description || '',
                                                            meta_title: p.meta_title || fallbackSeo.meta_title,
                                                            meta_description: p.meta_description || fallbackSeo.meta_description,
                                                            meta_keywords: p.meta_keywords || fallbackSeo.meta_keywords,
                                                            category_id: String(p.category_id),
                                                        regular_price: String(p.regular_price),
                                                        sale_price: p.sale_price ? String(p.sale_price) : '',
                                                        platform_price: p.platform_price !== null && p.platform_price !== undefined ? String(p.platform_price) : '',
                                                        stock_quantity: String(p.stock_quantity),
                                                        weight_grams: p.weight_grams ? String(p.weight_grams) : '',
                                                        length_cm: p.dimensions?.length_cm ? String(p.dimensions.length_cm) : '',
                                                        breadth_cm: p.dimensions?.breadth_cm ? String(p.dimensions.breadth_cm) : '',
                                                        height_cm: p.dimensions?.height_cm ? String(p.dimensions.height_cm) : '',
                                                        hsn_code: p.hsn_code || '',
                                                        estimated_dispatch_days: p.estimated_dispatch_days ? String(p.estimated_dispatch_days) : '3',
                                                        shipping_info: p.shipping_info || 'Ships across India',
                                                        courier_enabled: p.courier_enabled ?? true,
                                                        courier_note: p.courier_note || '',
                                                        status: p.status,
                                                    });
                                                }}
                                                className="rounded-lg border border-slate-300 px-2.5 py-1 font-semibold text-slate-700"
                                                >
                                                    Edit
                                                </button>
                                                {p.status === 'active' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => setPromoteTarget(p)}
                                                        className="rounded-lg bg-[#10271D] text-white px-2.5 py-1 font-semibold hover:bg-[#2E4F3E]"
                                                    >
                                                        Promote
                                                    </button>
                                                )}
                                            </>
                                        ),
                                    },
                                ]}
                            />
                        </div>
                    )}

                    {tab === 'payments' && (
                        <ServerDataTable
                            endpoint="/admin/payments"
                            refreshKey={tableRefresh}
                            searchPlaceholder="Search transaction #, scope, gateway, status..."
                            emptyText="No transactions recorded yet."
                            columns={[
                                {
                                    key: 'transaction_number',
                                    label: 'Transaction #',
                                    sortKey: 'transaction_number',
                                    cellClassName: 'font-mono font-semibold text-xs text-slate-800',
                                },
                                {
                                    key: 'transaction_scope',
                                    label: 'Scope',
                                    sortKey: 'transaction_scope',
                                    cellClassName: 'uppercase font-semibold text-xs text-slate-700',
                                },
                                {
                                    key: 'account',
                                    label: 'Account',
                                    render: (t) => (
                                        <span className="text-xs text-slate-600">{t.vendor_profile?.business_name || t.user?.name || '—'}</span>
                                    ),
                                },
                                {
                                    key: 'status',
                                    label: 'Status',
                                    sortKey: 'status',
                                    cellClassName: 'uppercase text-xs',
                                },
                                {
                                    key: 'gross_amount',
                                    label: 'Amount',
                                    sortKey: 'gross_amount',
                                    headerClassName: 'text-right',
                                    cellClassName: 'text-right font-bold text-xs text-emerald-700',
                                    render: (t) => formatINR(t.gross_amount),
                                },
                            ]}
                        />
                    )}

                    {tab === 'categories' && (
                        <AdminCategoriesPanel
                            categories={categories}
                            categoryTree={categoryTree}
                            notify={notify}
                            onRefresh={bumpRefresh}
                        />
                    )}

                    {tab === 'orders' && (
                        <div className="space-y-4">
                            {adminShipTarget && (
                                <form
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        try {
                                            await api.post(`/admin/orders/${adminShipTarget.id}/shipment`, adminShipForm);
                                            notify('Admin shipment & courier note saved!');
                                            setAdminShipTarget(null);
                                            bumpRefresh();
                                        } catch (err) {
                                            notify(err.response?.data?.message || 'Failed to update shipment', 'error');
                                        }
                                    }}
                                    className="bg-white rounded-xl border border-slate-200 p-5 space-y-3 shadow-xs"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                                        <div>
                                            <div className="text-sm font-bold text-slate-900">
                                                Admin Courier Dispatch &amp; AWB — {adminShipTarget.sub_order_number} ({adminShipTarget.shop?.name})
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                Deliver to PIN: <strong>{adminShipTarget._destPincode || '—'}</strong> • Weight: <strong>{adminShipTarget.shipment?.weight_grams || adminShipTarget._parcelWeight || 500}g</strong>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                onClick={async () => {
                                                    try {
                                                        await api.post(`/admin/orders/${adminShipTarget.id}/book-courier`, {
                                                            courier_partner: 'shiprocket',
                                                            status: 'packed',
                                                            notes: adminShipForm.notes || undefined,
                                                            force_courier: true,
                                                        });
                                                        notify('Booked Shiprocket AWB successfully!');
                                                        setAdminShipTarget(null);
                                                        bumpRefresh();
                                                    } catch (err) {
                                                        notify(err.response?.data?.message || 'Shiprocket booking failed', 'error');
                                                    }
                                                }}
                                                className="rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 text-xs font-semibold"
                                            >
                                                Auto-Book Shiprocket AWB
                                            </button>
                                            <button
                                                type="button"
                                                onClick={async () => {
                                                    try {
                                                        await api.post(`/admin/orders/${adminShipTarget.id}/book-courier`, {
                                                            courier_partner: 'xpressbees_surface',
                                                            status: 'packed',
                                                            notes: adminShipForm.notes || undefined,
                                                            force_courier: true,
                                                        });
                                                        notify('Booked XpressBees Surface AWB successfully!');
                                                        setAdminShipTarget(null);
                                                        bumpRefresh();
                                                    } catch (err) {
                                                        notify(err.response?.data?.message || 'XpressBees booking failed', 'error');
                                                    }
                                                }}
                                                className="rounded-lg bg-amber-600 hover:bg-amber-700 text-white px-3 py-1.5 text-xs font-semibold"
                                            >
                                                Auto-Book XpressBees Surface AWB
                                            </button>
                                            <button type="button" onClick={() => setAdminShipTarget(null)} className="text-xs underline text-slate-500 px-2">Close</button>
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        <select value={adminShipForm.courier_name} onChange={(e) => setAdminShipForm({ ...adminShipForm, courier_name: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white">
                                            <option value="Shadowfax">Shadowfax (shadowfax360.in)</option>
                                            <option value="XpressBees Surface">XpressBees Surface</option>
                                            <option value="Delhivery">Delhivery</option>
                                            <option value="BlueDart">BlueDart</option>
                                            <option value="DTDC">DTDC</option>
                                            <option value="Direct Studio Handling">Direct Studio Handling (No Courier)</option>
                                        </select>
                                        <input required placeholder="Tracking / AWB Number" value={adminShipForm.tracking_number} onChange={(e) => setAdminShipForm({ ...adminShipForm, tracking_number: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono" />
                                        <select value={adminShipForm.status} onChange={(e) => setAdminShipForm({ ...adminShipForm, status: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white font-semibold">
                                            <option value="preparing">Preparing</option>
                                            <option value="packed">Packed</option>
                                            <option value="picked_up">Picked Up</option>
                                            <option value="in_transit">In Transit</option>
                                            <option value="out_for_delivery">Out for Delivery</option>
                                            <option value="delivered">Delivered</option>
                                        </select>
                                        <input placeholder="Tracking URL (optional)" value={adminShipForm.tracking_url} onChange={(e) => setAdminShipForm({ ...adminShipForm, tracking_url: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                                        <input placeholder="Hub Location" value={adminShipForm.location} onChange={(e) => setAdminShipForm({ ...adminShipForm, location: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                                        <input placeholder="Admin / Vendor Courier Note" value={adminShipForm.notes} onChange={(e) => setAdminShipForm({ ...adminShipForm, notes: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                                    </div>
                                    <div className="flex justify-end gap-2">
                                        <button type="submit" className="rounded-lg bg-slate-900 text-white px-4 py-2 text-xs font-semibold">Save Manual Courier Update</button>
                                    </div>
                                </form>
                            )}

                        <ServerDataTable
                            endpoint="/admin/orders"
                            refreshKey={tableRefresh}
                            searchPlaceholder="Search order #, customer, email, payment..."
                            emptyText="No orders placed yet."
                            selectable
                            selectedIds={selectedOrderIds}
                            onSelectionChange={setSelectedOrderIds}
                            bulkBar={
                                <div className="flex flex-wrap items-center justify-between gap-2 w-full">
                                    <div className="text-xs font-bold text-slate-800">
                                        {selectedOrderIds.length} order(s) selected
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {[
                                            ['confirmed', 'Confirm', 'bg-slate-800 text-white hover:bg-slate-900'],
                                            ['processing', 'Processing', 'bg-indigo-700 text-white hover:bg-indigo-800'],
                                            ['shipped', 'Mark Shipped', 'bg-sky-700 text-white hover:bg-sky-800'],
                                            ['delivered', 'Mark Delivered', 'bg-emerald-600 text-white hover:bg-emerald-700'],
                                            ['returned', 'Mark Returned (-GST)', 'bg-rose-700 text-white hover:bg-rose-800'],
                                            ['rto', 'Mark RTO (-GST)', 'bg-orange-700 text-white hover:bg-orange-800'],
                                            ['cancelled', 'Cancel', 'bg-slate-500 text-white hover:bg-slate-600'],
                                        ].map(([act, lbl, cls]) => (
                                            <button
                                                key={act}
                                                type="button"
                                                disabled={bulkActionBusy}
                                                onClick={async () => {
                                                    if (['returned', 'rto', 'cancelled'].includes(act) && !window.confirm(`Apply "${lbl}" to all sub-orders inside ${selectedOrderIds.length} selected order(s)?`)) {
                                                        return;
                                                    }
                                                    setBulkActionBusy(true);
                                                    try {
                                                        const { data } = await api.post('/admin/orders/bulk-action', {
                                                            order_ids: selectedOrderIds,
                                                            action: act,
                                                            restock_inventory: act === 'returned' || act === 'rto',
                                                        });
                                                        notify(data.message || 'Bulk order update applied!');
                                                        setSelectedOrderIds([]);
                                                        bumpRefresh();
                                                    } catch (err) {
                                                        notify(err.response?.data?.message || 'Bulk order action failed.', 'error');
                                                    } finally {
                                                        setBulkActionBusy(false);
                                                    }
                                                }}
                                                className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold disabled:opacity-50 ${cls}`}
                                            >
                                                {lbl}
                                            </button>
                                        ))}
                                        <button
                                            type="button"
                                            onClick={() => setSelectedOrderIds([])}
                                            className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                        >
                                            Clear
                                        </button>
                                    </div>
                                </div>
                            }
                            columns={[
                                {
                                    key: 'order_number',
                                    label: 'Order #',
                                    sortKey: 'order_number',
                                    cellClassName: 'font-mono font-bold text-xs text-slate-900',
                                },
                                {
                                    key: 'customer',
                                    label: 'Customer',
                                    render: (o) => (
                                        <div className="text-xs text-slate-700">
                                            <div>{o.user?.name || '—'}</div>
                                            <div className="text-[10px] text-slate-500">
                                                PIN: {o.shipping_address_snapshot?.pincode || '—'} • {o.parcel_weight_grams ? `${o.parcel_weight_grams}g` : ''}
                                            </div>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'shipments',
                                    label: 'Vendor Shipments & Courier Handle',
                                    render: (o) => (
                                        <div className="space-y-1.5">
                                            {(o.vendor_orders || []).map((vo) => (
                                                <div key={vo.id} className="text-[11px] flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-2 py-1 rounded border border-slate-200">
                                                    <div>
                                                        <strong>{vo.shop?.name}:</strong>{' '}
                                                        {vo.status === 'processing' || vo.shipment?.status === 'packed' ? (
                                                            <span className="inline-block rounded-full bg-amber-100 border border-amber-300 px-2 py-0.5 text-[10px] font-bold uppercase text-amber-900">
                                                                READY TO PICK
                                                            </span>
                                                        ) : vo.status === 'confirmed' ? (
                                                            <span className="inline-block rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-bold uppercase text-sky-800">
                                                                ACCEPTED
                                                            </span>
                                                        ) : (
                                                            <span className="uppercase text-indigo-700 font-semibold">
                                                                {vo.status === 'returned' || vo.status === 'rto'
                                                                    ? vo.status.toUpperCase()
                                                                    : String(vo.shipment?.status || vo.status || 'preparing').replace('_', ' ')}
                                                            </span>
                                                        )}
                                                        {vo.shipment?.tracking_number ? ` (${vo.shipment.courier_name} • ${vo.shipment.tracking_number})` : ` (${vo.shipment?.courier_name || o.courier_partner || 'unassigned'})`}
                                                        {vo.shipment?.notes && <div className="text-[10px] text-slate-500">Note: {vo.shipment.notes}</div>}
                                                        {Number(vo.return_payout_deduction || 0) > 0 && (
                                                            <div className="text-[10px] font-semibold text-rose-700">
                                                                Vendor Payout Minus: -{formatINR(vo.return_payout_deduction)} (Fwd {formatINR(vo.return_forward_shipping)} + Ret {formatINR(vo.return_reverse_shipping)} + GST {vo.return_gst_percent}% SAC {vo.return_gst_sac_code})
                                                            </div>
                                                        )}
                                                    </div>
                                                    <div className="flex items-center gap-1.5">
                                                        {['shipped', 'delivered', 'return_requested'].includes(vo.status) && (
                                                            <button
                                                                type="button"
                                                                onClick={async () => {
                                                                    if (!window.confirm(`Mark ${vo.sub_order_number} returned and deduct forward + return shipping with courier GST from vendor payout?`)) return;
                                                                    try {
                                                                        const { data } = await api.post(`/admin/orders/${vo.id}/mark-returned`);
                                                                        notify(data.message || 'Marked returned & deducted from vendor payout!');
                                                                        bumpRefresh();
                                                                    } catch (err) {
                                                                        notify(err.response?.data?.message || 'Failed to mark returned.', 'error');
                                                                    }
                                                                }}
                                                                className="rounded bg-rose-700 text-white px-2 py-0.5 text-[10px] font-semibold hover:bg-rose-800"
                                                            >
                                                                Mark Returned
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                const sh = vo.shipment || {};
                                                                setAdminShipTarget({
                                                                    ...vo,
                                                                    _destPincode: o.shipping_address_snapshot?.pincode,
                                                                    _parcelWeight: o.parcel_weight_grams,
                                                                });
                                                                setAdminShipForm({
                                                                    courier_name: sh.courier_name || 'Shadowfax',
                                                                    tracking_number: sh.tracking_number || `SFX-${vo.id}-${Date.now().toString().slice(-5)}`,
                                                                    tracking_url: sh.tracking_url || '',
                                                                    status: sh.status || 'packed',
                                                                    location: vo.shop?.city || 'Indore Hub',
                                                                    notes: sh.notes || '',
                                                                });
                                                            }}
                                                            className="rounded bg-slate-800 text-white px-2 py-0.5 text-[10px] font-semibold hover:bg-slate-900"
                                                        >
                                                            Manage Courier
                                                        </button>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    ),
                                },
                                {
                                    key: 'payment_status',
                                    label: 'Payment',
                                    sortKey: 'payment_status',
                                    render: (o) => <span className="uppercase text-xs">{o.payment_method} ({o.payment_status})</span>,
                                },
                                {
                                    key: 'grand_total',
                                    label: 'Total',
                                    sortKey: 'grand_total',
                                    headerClassName: 'text-right',
                                    cellClassName: 'text-right font-bold text-xs text-emerald-700',
                                    render: (o) => (
                                        <div>
                                            <div>{formatINR(o.grand_total)}</div>
                                            {Number(o.online_payment_discount || 0) > 0 && (
                                                <div className="text-[10px] font-medium text-emerald-600">
                                                    Prepaid -{formatINR(o.online_payment_discount)}
                                                </div>
                                            )}
                                        </div>
                                    ),
                                },
                            ]}
                        />
                        </div>
                    )}

                    {tab === 'coupons' && (
                        <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-5 shadow-xs">
                            <h2 className="font-bold text-base text-slate-900">Discount Coupons</h2>
                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    await api.post('/admin/coupons', newCoupon);
                                    setNewCoupon({ code: '', title: '', discount_type: 'percentage', discount_value: '10', min_order_amount: '500' });
                                    notify('Coupon created');
                                    bumpRefresh();
                                }}
                                className="grid grid-cols-1 sm:grid-cols-4 gap-3"
                            >
                                <input required placeholder="Code (e.g. FESTIVE15)" value={newCoupon.code} onChange={(e) => setNewCoupon({ ...newCoupon, code: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                <input required placeholder="Title" value={newCoupon.title} onChange={(e) => setNewCoupon({ ...newCoupon, title: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                <input required type="number" placeholder="Discount Value" value={newCoupon.discount_value} onChange={(e) => setNewCoupon({ ...newCoupon, discount_value: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                <button type="submit" className="rounded-lg bg-slate-900 text-white text-sm font-semibold py-2">Add Coupon</button>
                            </form>
                            <div className="space-y-2 text-sm">
                                {coupons.map((cp) => (
                                    <div key={cp.id} className="flex justify-between p-3 rounded-lg bg-slate-50 border border-slate-200">
                                        <span><strong>{cp.code}</strong> — {cp.title} ({cp.discount_value}{cp.discount_type === 'percentage' ? '%' : '₹'})</span>
                                        <button onClick={() => api.delete(`/admin/coupons/${cp.id}`).then(bumpRefresh)} className="text-xs text-rose-600 font-semibold">Delete</button>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {tab === 'events' && (
                        <div className="space-y-6">
                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    if (!eventForm.title.trim()) {
                                        notify('Event title is required.', 'error');
                                        return;
                                    }
                                    setEventSaving(true);
                                    try {
                                        const fd = new FormData();
                                        fd.append('title', eventForm.title.trim());
                                        fd.append('badge_label', eventForm.badge_label || eventForm.title.trim());
                                        fd.append('discount_percent', String(eventForm.discount_percent || 0));
                                        fd.append('description', eventForm.description || '');
                                        if (eventForm.starts_at) fd.append('starts_at', eventForm.starts_at);
                                        if (eventForm.ends_at) fd.append('ends_at', eventForm.ends_at);
                                        fd.append('is_active', eventForm.is_active ? '1' : '0');
                                        fd.append('notify_vendors', eventForm.notify_vendors ? '1' : '0');
                                        if (eventBannerFile) {
                                            fd.append('banner_image', eventBannerFile);
                                        } else if (eventForm.banner_image_url.trim()) {
                                            fd.append('banner_image_url', eventForm.banner_image_url.trim());
                                        }
                                        if (eventPosterFile) {
                                            fd.append('poster_image', eventPosterFile);
                                        } else if (eventForm.poster_image_url.trim()) {
                                            fd.append('poster_image_url', eventForm.poster_image_url.trim());
                                        }
                                        const endpoint = eventForm.id ? `/admin/events/${eventForm.id}` : '/admin/events';
                                        const { data } = await api.post(endpoint, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                                        notify(data.message || 'Event saved!');
                                        setEventForm({
                                            id: null, title: '', badge_label: '', discount_percent: '15',
                                            starts_at: '', ends_at: '', description: '', banner_image_url: '', poster_image_url: '',
                                            is_active: true, notify_vendors: true,
                                        });
                                        setEventBannerFile(null);
                                        setEventPosterFile(null);
                                        bumpRefresh();
                                    } catch (err) {
                                        notify(err.response?.data?.message || 'Failed to save event', 'error');
                                    } finally {
                                        setEventSaving(false);
                                    }
                                }}
                                className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs"
                            >
                                <div className="flex flex-wrap justify-between items-center gap-2 border-b border-slate-100 pb-3">
                                    <div>
                                        <h2 className="font-bold text-base text-slate-900">
                                            {eventForm.id ? `Edit Sale Event: ${eventForm.title}` : 'Create Marketplace Event / Festival Campaign'}
                                        </h2>
                                        <p className="text-xs text-slate-500">
                                            Publish campaigns like Diwali Celebration with banner art, description, and % discount. Approved vendors automatically receive an invitation post to add products!
                                        </p>
                                    </div>
                                    {eventForm.id && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setEventForm({
                                                    id: null, title: '', badge_label: '', discount_percent: '15',
                                                    starts_at: '', ends_at: '', description: '', banner_image_url: '', poster_image_url: '',
                                                    is_active: true, notify_vendors: true,
                                                });
                                                setEventBannerFile(null);
                                                setEventPosterFile(null);
                                            }}
                                            className="text-xs font-semibold text-slate-600 underline"
                                        >
                                            + Create New Instead
                                        </button>
                                    )}
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Event Title *</label>
                                        <input required placeholder="e.g. Diwali Celebration Sale" value={eventForm.title} onChange={(e) => setEventForm({ ...eventForm, title: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Event Discount (%) *</label>
                                        <input required type="number" min={0} max={90} step="any" placeholder="e.g. 20" value={eventForm.discount_percent} onChange={(e) => setEventForm({ ...eventForm, discount_percent: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Promotional Badge Label</label>
                                        <input placeholder="e.g. Festive Special" value={eventForm.badge_label} onChange={(e) => setEventForm({ ...eventForm, badge_label: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Starts At (Optional)</label>
                                        <input type="datetime-local" value={eventForm.starts_at} onChange={(e) => setEventForm({ ...eventForm, starts_at: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Ends At (Optional)</label>
                                        <input type="datetime-local" value={eventForm.ends_at} onChange={(e) => setEventForm({ ...eventForm, ends_at: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Wide Event Banner Image (Website Hero)</label>
                                        <input type="file" accept="image/*" onChange={(e) => setEventBannerFile(e.target.files[0])} className="w-full text-xs border border-slate-300 rounded-lg p-1.5" />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Or Banner Image URL (Optional)</label>
                                        <input placeholder="/images/events/diwali-banner.jpg or https://..." value={eventForm.banner_image_url} onChange={(e) => setEventForm({ ...eventForm, banner_image_url: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Event Poster Image (Festival Post Card)</label>
                                        <input type="file" accept="image/*" onChange={(e) => setEventPosterFile(e.target.files[0])} className="w-full text-xs border border-slate-300 rounded-lg p-1.5" />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold text-slate-700 mb-1">Or Poster Image URL (Optional)</label>
                                        <input placeholder="/images/events/diwali-poster.jpg or https://..." value={eventForm.poster_image_url} onChange={(e) => setEventForm({ ...eventForm, poster_image_url: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                                    </div>
                                </div>

                                <RichTextEditor
                                    label="Event Invitation Post & Storefront Description"
                                    minHeight="130px"
                                    placeholder="Describe festive theme, eligibility guidelines for vendors, and special discounts for shoppers..."
                                    value={eventForm.description}
                                    onChange={(val) => setEventForm({ ...eventForm, description: val })}
                                />

                                <div className="flex flex-wrap items-center gap-6">
                                    <label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
                                        <input type="checkbox" checked={Boolean(eventForm.is_active)} onChange={(e) => setEventForm({ ...eventForm, is_active: e.target.checked })} />
                                        <span>Event Live &amp; Active</span>
                                    </label>
                                    <label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
                                        <input type="checkbox" checked={Boolean(eventForm.notify_vendors)} onChange={(e) => setEventForm({ ...eventForm, notify_vendors: e.target.checked })} />
                                        <span>Send Event Post Notification to All Approved Vendors</span>
                                    </label>
                                </div>

                                <button type="submit" disabled={eventSaving} className="rounded-lg bg-slate-900 text-white px-6 py-2.5 text-xs font-semibold hover:bg-slate-800 disabled:opacity-60">
                                    {eventSaving ? 'Publishing Event...' : eventForm.id ? 'Update Event' : 'Create & Post Event to Vendors'}
                                </button>
                            </form>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {events.map((ev) => (
                                    <div key={ev.id} className="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-xs flex flex-col justify-between">
                                        <div>
                                            {(ev.banner_image || ev.poster_image) && (
                                                <div className="h-44 bg-slate-100 overflow-hidden relative flex">
                                                    <img src={ev.banner_image || ev.poster_image} alt={ev.title} className="w-full h-full object-cover" />
                                                    {ev.poster_image && ev.banner_image && (
                                                        <img src={ev.poster_image} alt={`${ev.title} Poster`} className="w-28 h-full object-cover border-l-2 border-white shrink-0" />
                                                    )}
                                                    <span className="absolute top-3 left-3 rounded-full bg-amber-600 text-white px-3 py-1 text-xs font-bold shadow">
                                                        {ev.discount_percent}% OFF
                                                    </span>
                                                </div>
                                            )}
                                            <div className="p-4 space-y-2">
                                                <div className="flex items-center justify-between gap-2">
                                                    <h3 className="font-bold text-base text-slate-900">{ev.title}</h3>
                                                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${ev.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700'}`}>
                                                        {ev.is_active ? 'Live' : 'Paused'}
                                                    </span>
                                                </div>
                                                <div className="text-xs text-slate-600 flex flex-wrap gap-3">
                                                    <span>Discount: <strong>{ev.discount_percent}%</strong></span>
                                                    <span>Enrolled Products: <strong>{ev.event_products_count ?? ev.products?.length ?? 0}</strong></span>
                                                    <span className="font-mono text-[11px]">/events/{ev.slug}</span>
                                                </div>
                                                {ev.description && (
                                                    <div className="text-xs text-slate-600 line-clamp-3" dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(ev.description) }} />
                                                )}
                                            </div>
                                        </div>
                                        <div className="px-4 py-3 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setEventForm({
                                                            id: ev.id,
                                                            title: ev.title || '',
                                                            badge_label: ev.badge_label || '',
                                                            discount_percent: String(ev.discount_percent ?? 15),
                                                            starts_at: ev.starts_at ? ev.starts_at.slice(0, 16) : '',
                                                            ends_at: ev.ends_at ? ev.ends_at.slice(0, 16) : '',
                                                            description: ev.description || '',
                                                            banner_image_url: ev.banner_image || '',
                                                            poster_image_url: ev.poster_image || '',
                                                            is_active: Boolean(ev.is_active),
                                                            notify_vendors: false,
                                                        });
                                                        window.scrollTo({ top: 0, behavior: 'smooth' });
                                                    }}
                                                    className="rounded border border-slate-300 bg-white px-2.5 py-1 font-semibold text-slate-700"
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={async () => {
                                                        await api.post(`/admin/events/${ev.id}`, { is_active: ev.is_active ? 0 : 1 });
                                                        notify(ev.is_active ? 'Event paused' : 'Event activated');
                                                        bumpRefresh();
                                                    }}
                                                    className="rounded border border-slate-300 bg-white px-2.5 py-1 font-semibold text-slate-700"
                                                >
                                                    {ev.is_active ? 'Pause' : 'Activate'}
                                                </button>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={async () => {
                                                    await api.delete(`/admin/events/${ev.id}`);
                                                    notify('Event deleted');
                                                    bumpRefresh();
                                                }}
                                                className="text-rose-600 font-semibold"
                                            >
                                                Delete
                                            </button>
                                        </div>
                                    </div>
                                ))}
                                {events.length === 0 && (
                                    <div className="md:col-span-2 bg-white rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
                                        No marketplace events yet. Create your first festive sale campaign above!
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {tab === 'settings' && (() => {
                        const groupMeta = [
                            ['brand', 'Brand, Header & Navigation', 'Marketplace name, subtitle, top utility bar tagline, and header search copy'],
                            ['home', 'Home Page Sections & Craft Manifesto', 'Hero headings, showcase captions, department titles, CTA banner, and manifesto copy'],
                            ['footer', 'Footer, Artisanal Gazette & Legal Strip', 'Newsletter signup text, footer brand story, and compliance footer banner'],
                            ['commerce', 'Shipping Rates, Return Deduction, Admin Platform Price & Support Hours', 'Standard (₹70) & Express shipping rates, fixed ₹157 customer return vendor deduction, global website Platform Price (₹ flat & % markup), online discount, and Help Desk hours'],
                            ['finance', 'Admin Order Commission & Vendor Payout Controls', 'Global Admin Order Commission (%) deducted on vendor settlement and vendor payout requests toggle'],
                            ['seo', 'Global SEO Defaults', 'Sitewide default meta title, meta description, and search keywords'],
                            ['compliance', 'Govt Compliance & Grievance Officer', 'E-Commerce Rules 2020 & IT Rules 2021 statutory entity and grievance contact details'],
                        ];

                        return (
                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    const payload = {};
                                    settings.forEach((s) => { payload[s.key] = s.value; });
                                    await api.put('/admin/settings', { settings: payload });
                                    await refreshPlatform();
                                    notify('All website content & settings saved!');
                                    bumpRefresh();
                                }}
                                className="space-y-6"
                            >
                                <div className="bg-white rounded-xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                                    <div>
                                        <h2 className="font-bold text-base text-slate-900">Website Content &amp; Global Settings Manager</h2>
                                        <p className="text-xs text-slate-500">Edit live homepage copy, header/footer text, shipping fees, SEO metadata, and statutory disclosures. Use CMS &amp; Pages for banners, FAQs, and web pages.</p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setTab('cms')}
                                            className="rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                        >
                                            Manage Banners &amp; Pages →
                                        </button>
                                        <button type="submit" className="rounded-lg bg-slate-900 text-white px-5 py-2 text-xs font-semibold hover:bg-slate-800">
                                            Save All Content
                                        </button>
                                    </div>
                                </div>

                                {/* Dynamic Brand Logo & Website Design Theme Customizer */}
                                {(() => {
                                    const presetList = Object.entries(platform?.design_presets || {
                                        emerald_walnut: { label: 'Emerald & Heritage Walnut', theme_primary_color: '#10271D', theme_accent_color: '#765438', theme_header_style: 'ivory' },
                                        obsidian_gold: { label: 'Obsidian Noir & Antique Gold', theme_primary_color: '#18181B', theme_accent_color: '#B45309', theme_header_style: 'dark' },
                                        royal_indigo: { label: 'Royal Indigo & Burnished Brass', theme_primary_color: '#1E1B4B', theme_accent_color: '#9A6B2F', theme_header_style: 'ivory' },
                                        rosewood_linen: { label: 'Rosewood Burgundy & Terracotta', theme_primary_color: '#4A1D24', theme_accent_color: '#8C5338', theme_header_style: 'ivory' },
                                        midnight_emerald: { label: 'Midnight Slate & Jade', theme_primary_color: '#0F172A', theme_accent_color: '#047857', theme_header_style: 'dark' },
                                    });
                                    const activePreset = settings.find((s) => s.key === 'design_preset')?.value || platform?.design_preset || 'emerald_walnut';
                                    const currentLogo = settings.find((s) => s.key === 'brand_logo_url')?.value || platform?.brand_logo_url || '/images/riyansh-logo.png';

                                    return (
                                        <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-5 shadow-xs">
                                            <div className="border-b border-slate-100 pb-3 flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <h3 className="font-bold text-sm text-slate-900">Logo &amp; Dynamic Storefront Design Studio</h3>
                                                    <p className="text-xs text-slate-500">
                                                        Upload a custom website logo and switch theme colors or header contrast immediately — when you change the logo, pick or customize any matching site design below.
                                                    </p>
                                                </div>
                                                {brandSaving && (
                                                    <span className="text-xs font-semibold text-emerald-700">Applying branding &amp; theme...</span>
                                                )}
                                            </div>

                                            <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                                                <div className="lg:col-span-5 rounded-xl border border-slate-200 bg-slate-50 p-4 flex items-center gap-4">
                                                    <img
                                                        src={currentLogo}
                                                        alt="Live Brand Logo"
                                                        className="h-14 w-auto max-w-[140px] object-contain rounded border border-slate-200 bg-white p-1.5"
                                                    />
                                                    <div className="space-y-2 flex-1">
                                                        <label className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-slate-800 cursor-pointer">
                                                            <span>Upload Website Logo</span>
                                                            <input
                                                                type="file"
                                                                accept="image/*"
                                                                className="hidden"
                                                                disabled={brandSaving}
                                                                onChange={(e) => {
                                                                    const f = e.target.files?.[0];
                                                                    if (f) applyBrandThemeAction({ file: f });
                                                                    e.target.value = '';
                                                                }}
                                                            />
                                                        </label>
                                                        <div className="flex flex-wrap gap-1.5">
                                                            <button
                                                                type="button"
                                                                disabled={brandSaving}
                                                                onClick={() => applyBrandThemeAction({ brandLogoUrl: '/images/riyansh-logo.png', presetKey: 'emerald_walnut' })}
                                                                className="rounded border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100"
                                                            >
                                                                Default Crest
                                                            </button>
                                                            <button
                                                                type="button"
                                                                disabled={brandSaving}
                                                                onClick={() => applyBrandThemeAction({ brandLogoUrl: '/images/riyansh-logo-gold.png', presetKey: 'obsidian_gold' })}
                                                                className="rounded border border-amber-300 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-900 hover:bg-amber-100"
                                                            >
                                                                Luxury Gold Logo + Noir Theme
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div className="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                                                    {presetList.map(([pKey, preset]) => {
                                                        const isSelected = activePreset === pKey;
                                                        return (
                                                            <button
                                                                key={pKey}
                                                                type="button"
                                                                disabled={brandSaving}
                                                                onClick={() => applyBrandThemeAction({ presetKey: pKey })}
                                                                className={`text-left rounded-xl border p-3 transition ${
                                                                    isSelected
                                                                        ? 'border-slate-900 bg-slate-50 ring-2 ring-slate-900/15'
                                                                        : 'border-slate-200 bg-white hover:border-slate-400'
                                                                }`}
                                                            >
                                                                <div className="flex items-center gap-1.5 mb-1.5">
                                                                    <span className="w-4 h-4 rounded-full border border-black/15" style={{ backgroundColor: preset.theme_primary_color }} />
                                                                    <span className="w-4 h-4 rounded-full border border-black/15" style={{ backgroundColor: preset.theme_accent_color }} />
                                                                    <span className="ml-auto text-[10px] uppercase font-bold text-slate-500">
                                                                        {preset.theme_header_style} header
                                                                    </span>
                                                                </div>
                                                                <div className="text-xs font-bold text-slate-900">{preset.label}</div>
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })()}

                                <AdminSocialLinksPanel
                                    settings={settings}
                                    setSettings={setSettings}
                                    onQuickSave={async () => {
                                        const payload = {};
                                        settings.forEach((s) => { payload[s.key] = s.value; });
                                        await api.put('/admin/settings', { settings: payload });
                                        await refreshPlatform();
                                        notify('Social media links & website toggles saved!');
                                        bumpRefresh();
                                    }}
                                />

                                {groupMeta.map(([groupKey, title, desc]) => {
                                    const groupItems = settings.filter((s) => (s.group || 'general') === groupKey);
                                    if (groupItems.length === 0) return null;
                                    return (
                                        <div key={groupKey} className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs">
                                            <div className="border-b border-slate-100 pb-3">
                                                <h3 className="font-bold text-sm text-slate-900">{title}</h3>
                                                <p className="text-xs text-slate-500">{desc}</p>
                                            </div>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                {groupItems.map((s) => {
                                                    const idx = settings.findIndex((row) => row.key === s.key);
                                                    const isLong = s.type === 'textarea';
                                                    const isColorKey = s.key === 'theme_primary_color' || s.key === 'theme_accent_color' || s.key === 'theme_canvas_color' || s.key === 'theme_surface_color';
                                                    return (
                                                        <div key={s.key} className={isLong ? 'sm:col-span-2' : ''}>
                                                            <label className="block text-xs font-semibold text-slate-600 mb-1">
                                                                {s.label || s.key} <span className="font-mono text-[10px] text-slate-400">({s.key})</span>
                                                            </label>
                                                            {isLong ? (
                                                                <textarea
                                                                    rows={2}
                                                                    value={s.value ?? ''}
                                                                    onChange={(e) => {
                                                                        const next = [...settings];
                                                                        next[idx] = { ...s, value: e.target.value };
                                                                        setSettings(next);
                                                                    }}
                                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                                                />
                                                            ) : s.key === 'theme_header_style' ? (
                                                                <select
                                                                    value={s.value ?? 'ivory'}
                                                                    onChange={(e) => {
                                                                        const next = [...settings];
                                                                        next[idx] = { ...s, value: e.target.value };
                                                                        setSettings(next);
                                                                    }}
                                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white"
                                                                >
                                                                    <option value="ivory">Ivory / Canvas Header (Best for dark logo)</option>
                                                                    <option value="dark">Dark Luxury Header (Best for gold / white logo)</option>
                                                                    <option value="glass">Frosted White Glass Header</option>
                                                                </select>
                                                            ) : isColorKey ? (
                                                                <div className="flex items-center gap-2">
                                                                    <input
                                                                        type="color"
                                                                        value={/^#[0-9A-Fa-f]{6}$/.test(String(s.value || '')) ? s.value : '#10271D'}
                                                                        onChange={(e) => {
                                                                            const next = [...settings];
                                                                            next[idx] = { ...s, value: e.target.value.toUpperCase() };
                                                                            setSettings(next);
                                                                        }}
                                                                        className="h-9 w-12 rounded border border-slate-300 p-0.5 bg-white"
                                                                    />
                                                                    <input
                                                                        type="text"
                                                                        value={s.value ?? ''}
                                                                        onChange={(e) => {
                                                                            const next = [...settings];
                                                                            next[idx] = { ...s, value: e.target.value };
                                                                            setSettings(next);
                                                                        }}
                                                                        className="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono uppercase"
                                                                    />
                                                                </div>
                                                            ) : s.type === 'boolean' ? (
                                                                <label className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={s.value === true || s.value === 1 || String(s.value).toLowerCase() === 'true' || String(s.value) === '1'}
                                                                        onChange={(e) => {
                                                                            const next = [...settings];
                                                                            next[idx] = { ...s, value: e.target.checked ? '1' : '0' };
                                                                            setSettings(next);
                                                                        }}
                                                                    />
                                                                    <span>{s.value === true || s.value === 1 || String(s.value).toLowerCase() === 'true' || String(s.value) === '1' ? 'Enabled' : 'Disabled'}</span>
                                                                </label>
                                                            ) : (
                                                                <input
                                                                    type={s.type === 'float' || s.type === 'integer' ? 'number' : 'text'}
                                                                    step={s.type === 'float' ? 'any' : undefined}
                                                                    min={s.type === 'float' || s.type === 'integer' ? 0 : undefined}
                                                                    value={s.value ?? ''}
                                                                    onChange={(e) => {
                                                                        const next = [...settings];
                                                                        next[idx] = { ...s, value: e.target.value };
                                                                        setSettings(next);
                                                                    }}
                                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                                                />
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    );
                                })}

                                <div className="flex justify-end">
                                    <button type="submit" className="rounded-lg bg-slate-900 text-white px-6 py-2.5 text-sm font-semibold hover:bg-slate-800">
                                        Save All Website Content &amp; Settings
                                    </button>
                                </div>
                            </form>
                        );
                    })()}

                    {tab === 'storage' && (
                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                setStorageTestResult(null);
                                try {
                                    const { data } = await api.put('/admin/storage-settings', storageConfig);
                                    setStorageConfig((prev) => ({
                                        ...prev,
                                        ...data.storage,
                                        aws_secret_access_key: '',
                                    }));
                                    notify(data.message || 'Storage settings saved!');
                                } catch (err) {
                                    notify(err.response?.data?.message || 'Unable to save storage settings', 'error');
                                }
                            }}
                            className="space-y-6"
                        >
                            <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                    <div>
                                        <h2 className="font-bold text-base text-slate-900">Third-Party Media &amp; Cloud Storage Settings (AWS S3 / S3-Compatible)</h2>
                                        <p className="text-xs text-slate-500">Choose where product images, videos, shop banners, and CMS assets are uploaded. Private vendor KYC documents always stay securely on encrypted local storage.</p>
                                    </div>
                                    <span className={`px-3 py-1 rounded-full text-xs font-bold uppercase ${
                                        storageConfig.storage_driver === 's3' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'
                                    }`}>
                                        Active: {storageConfig.storage_driver === 's3' ? 'Third-Party S3' : 'Local Public'}
                                    </span>
                                </div>

                                {/* Driver Radio Cards */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <label className={`rounded-xl border-2 p-4 cursor-pointer transition ${
                                        storageConfig.storage_driver === 'public'
                                            ? 'border-slate-900 bg-slate-50'
                                            : 'border-slate-200 bg-white hover:border-slate-300'
                                    }`}>
                                        <div className="flex items-center gap-2 font-bold text-sm text-slate-900">
                                            <input
                                                type="radio"
                                                checked={storageConfig.storage_driver === 'public'}
                                                onChange={() => setStorageConfig({ ...storageConfig, storage_driver: 'public' })}
                                            />
                                            <span>Local Public Storage (/storage)</span>
                                        </div>
                                        <p className="text-xs text-slate-500 mt-1">Saves uploaded craft photos &amp; CMS images directly onto your app server disk.</p>
                                    </label>

                                    <label className={`rounded-xl border-2 p-4 cursor-pointer transition ${
                                        storageConfig.storage_driver === 's3'
                                            ? 'border-emerald-700 bg-emerald-50/40'
                                            : 'border-slate-200 bg-white hover:border-slate-300'
                                    }`}>
                                        <div className="flex items-center gap-2 font-bold text-sm text-slate-900">
                                            <input
                                                type="radio"
                                                checked={storageConfig.storage_driver === 's3'}
                                                onChange={() => setStorageConfig({ ...storageConfig, storage_driver: 's3' })}
                                            />
                                            <span>Third-Party S3 Object Storage</span>
                                        </div>
                                        <p className="text-xs text-slate-500 mt-1">AWS S3, Cloudflare R2, DigitalOcean Spaces, MinIO, Wasabi, or Backblaze B2.</p>
                                    </label>
                                </div>

                                {/* Quick S3 Provider Presets */}
                                <div className="space-y-1.5 pt-1">
                                    <div className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Quick Provider Presets</div>
                                    <div className="flex flex-wrap gap-2">
                                        {[
                                            ['AWS S3 (Mumbai ap-south-1)', { aws_default_region: 'ap-south-1', aws_endpoint: '', aws_use_path_style_endpoint: false }],
                                            ['Cloudflare R2', { aws_default_region: 'auto', aws_endpoint: 'https://<ACCOUNT_ID>.r2.cloudflarestorage.com', aws_use_path_style_endpoint: true }],
                                            ['DigitalOcean Spaces', { aws_default_region: 'blr1', aws_endpoint: 'https://blr1.digitaloceanspaces.com', aws_use_path_style_endpoint: false }],
                                            ['MinIO / Custom S3', { aws_default_region: 'us-east-1', aws_endpoint: 'http://127.0.0.1:9000', aws_use_path_style_endpoint: true }],
                                        ].map(([label, preset]) => (
                                            <button
                                                key={label}
                                                type="button"
                                                onClick={() => setStorageConfig((prev) => ({ ...prev, storage_driver: 's3', ...preset }))}
                                                className="rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700"
                                            >
                                                {label}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                {/* Credentials & Bucket Grid */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">AWS / S3 Access Key ID</label>
                                        <input
                                            value={storageConfig.aws_access_key_id}
                                            onChange={(e) => setStorageConfig({ ...storageConfig, aws_access_key_id: e.target.value })}
                                            placeholder="AKIA..."
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">
                                            Secret Access Key {storageConfig.has_secret && <span className="text-emerald-700 font-mono text-[11px]">(Saved: {storageConfig.secret_preview})</span>}
                                        </label>
                                        <input
                                            type="password"
                                            value={storageConfig.aws_secret_access_key}
                                            onChange={(e) => setStorageConfig({ ...storageConfig, aws_secret_access_key: e.target.value })}
                                            placeholder={storageConfig.has_secret ? 'Leave blank to keep existing encrypted key' : 'Enter S3 Secret Access Key'}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">Bucket Name</label>
                                        <input
                                            value={storageConfig.aws_bucket}
                                            onChange={(e) => setStorageConfig({ ...storageConfig, aws_bucket: e.target.value })}
                                            placeholder="riyansh-living-media"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">Region</label>
                                        <input
                                            value={storageConfig.aws_default_region}
                                            onChange={(e) => setStorageConfig({ ...storageConfig, aws_default_region: e.target.value })}
                                            placeholder="ap-south-1"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">Public CDN / Custom Asset Base URL (Optional)</label>
                                        <input
                                            value={storageConfig.aws_url}
                                            onChange={(e) => setStorageConfig({ ...storageConfig, aws_url: e.target.value })}
                                            placeholder="https://cdn.riyanshliving.in"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">Custom S3 Endpoint URL (For R2 / Spaces / MinIO)</label>
                                        <input
                                            value={storageConfig.aws_endpoint}
                                            onChange={(e) => setStorageConfig({ ...storageConfig, aws_endpoint: e.target.value })}
                                            placeholder="https://..."
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                                            <input
                                                type="checkbox"
                                                checked={Boolean(storageConfig.aws_use_path_style_endpoint)}
                                                onChange={(e) => setStorageConfig({ ...storageConfig, aws_use_path_style_endpoint: e.target.checked })}
                                            />
                                            <span>Use Path-Style Endpoint (Required for MinIO &amp; most custom S3 endpoints)</span>
                                        </label>
                                    </div>
                                </div>

                                {storageTestResult && (
                                    <div className={`rounded-lg p-3.5 text-xs font-semibold border ${
                                        storageTestResult.ok
                                            ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                            : 'bg-rose-50 border-rose-200 text-rose-800'
                                    }`}>
                                        {storageTestResult.message}
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                                    <button
                                        type="button"
                                        disabled={storageTesting}
                                        onClick={async () => {
                                            setStorageTesting(true);
                                            setStorageTestResult(null);
                                            try {
                                                const { data } = await api.post('/admin/storage-settings/test', storageConfig);
                                                setStorageTestResult(data);
                                            } catch (err) {
                                                setStorageTestResult({
                                                    ok: false,
                                                    message: err.response?.data?.message || 'Connection test failed',
                                                });
                                            } finally {
                                                setStorageTesting(false);
                                            }
                                        }}
                                        className="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 px-4 py-2 text-xs font-semibold disabled:opacity-60"
                                    >
                                        {storageTesting ? 'Testing S3 Connection...' : 'Test S3 Connection'}
                                    </button>
                                    <button
                                        type="submit"
                                        className="rounded-lg bg-slate-900 hover:bg-slate-800 text-white px-6 py-2.5 text-xs font-semibold"
                                    >
                                        Save Storage Settings
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {tab === 'firebase_push' && <FirebasePushSettings />}

                    {tab === 'integrations' && (
                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                setIntegrationSaving(true);
                                try {
                                    const { data } = await api.put('/admin/integration-settings', integrationConfig);
                                    if (data.integrations) {
                                        setIntegrationConfig({
                                            cashfree: { ...data.integrations.cashfree, secret_key: '', webhook_secret: '' },
                                            smtp: { ...data.integrations.smtp, password: '' },
                                        });
                                    }
                                    notify(data.message || 'Cashfree & SMTP settings saved cleanly!');
                                } catch (err) {
                                    notify(err.response?.data?.message || 'Unable to save Cashfree & SMTP settings', 'error');
                                } finally {
                                    setIntegrationSaving(false);
                                }
                            }}
                            className="space-y-6"
                        >
                            {/* Cashfree PG Card */}
                            <div className="bg-white rounded-xl border border-slate-200 p-6 shadow-xs space-y-5">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                    <div>
                                        <h2 className="font-bold text-base text-slate-900">Cashfree Payment Gateway Credentials</h2>
                                        <p className="text-xs text-slate-500">
                                            Configure Cashfree Sandbox/Production App ID, Secret Key, Webhook verification, and API version (`2025-01-01`).
                                        </p>
                                    </div>
                                    <span className={`rounded-full px-3 py-1 text-[11px] font-bold uppercase ${
                                        integrationConfig.cashfree.configured ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                                    }`}>
                                        {integrationConfig.cashfree.configured ? `${integrationConfig.cashfree.env} Active` : 'Keys Pending'}
                                    </span>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">Environment</label>
                                        <select
                                            value={integrationConfig.cashfree.env}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                cashfree: { ...integrationConfig.cashfree, env: e.target.value },
                                            })}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 bg-white"
                                        >
                                            <option value="sandbox">Sandbox (Testing / UAT)</option>
                                            <option value="production">Production (Live Payments)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">Cashfree API Version</label>
                                        <input
                                            type="text"
                                            value={integrationConfig.cashfree.api_version}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                cashfree: { ...integrationConfig.cashfree, api_version: e.target.value },
                                            })}
                                            placeholder="2025-01-01"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">App ID (`x-client-id`)</label>
                                        <input
                                            type="text"
                                            value={integrationConfig.cashfree.app_id}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                cashfree: { ...integrationConfig.cashfree, app_id: e.target.value },
                                            })}
                                            placeholder="TEST... / CF_LIVE_..."
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">
                                            Secret Key (`x-client-secret`) {integrationConfig.cashfree.has_secret_key && (
                                                <span className="text-emerald-700 font-normal">({integrationConfig.cashfree.secret_key_preview} saved)</span>
                                            )}
                                        </label>
                                        <input
                                            type="password"
                                            value={integrationConfig.cashfree.secret_key}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                cashfree: { ...integrationConfig.cashfree, secret_key: e.target.value },
                                            })}
                                            placeholder={integrationConfig.cashfree.has_secret_key ? 'Leave blank to keep stored secret key' : 'cfsk_ma_...'}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">
                                            Webhook Secret (Optional) {integrationConfig.cashfree.has_webhook_secret && (
                                                <span className="text-emerald-700 font-normal">({integrationConfig.cashfree.webhook_secret_preview} saved)</span>
                                            )}
                                        </label>
                                        <input
                                            type="password"
                                            value={integrationConfig.cashfree.webhook_secret}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                cashfree: { ...integrationConfig.cashfree, webhook_secret: e.target.value },
                                            })}
                                            placeholder="Defaults to Cashfree Secret Key if blank"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                        />
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">Cashfree Webhook URL</label>
                                        <input
                                            type="text"
                                            readOnly
                                            value={integrationConfig.cashfree.webhook_url || 'https://riyanshliving.in/api/v1/webhooks/cashfree'}
                                            className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-slate-600"
                                        />
                                    </div>
                                </div>

                                {cashfreeTestResult && (
                                    <div className={`rounded-lg p-3 text-xs font-semibold border ${
                                        cashfreeTestResult.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'
                                    }`}>
                                        {cashfreeTestResult.message}
                                    </div>
                                )}

                                <div className="flex justify-end">
                                    <button
                                        type="button"
                                        disabled={cashfreeTesting}
                                        onClick={async () => {
                                            setCashfreeTesting(true);
                                            setCashfreeTestResult(null);
                                            try {
                                                const { data } = await api.post('/admin/integration-settings/test-cashfree', integrationConfig.cashfree);
                                                setCashfreeTestResult(data);
                                            } catch (err) {
                                                setCashfreeTestResult({
                                                    ok: false,
                                                    message: err.response?.data?.message || 'Cashfree API check failed',
                                                });
                                            } finally {
                                                setCashfreeTesting(false);
                                            }
                                        }}
                                        className="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 px-4 py-2 text-xs font-semibold disabled:opacity-60"
                                    >
                                        {cashfreeTesting ? 'Testing Cashfree...' : 'Test Cashfree API Credentials'}
                                    </button>
                                </div>
                            </div>

                            {/* SMTP Email Card */}
                            <div className="bg-white rounded-xl border border-slate-200 p-6 shadow-xs space-y-5">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                    <div>
                                        <h2 className="font-bold text-base text-slate-900">SMTP Email Delivery Credentials</h2>
                                        <p className="text-xs text-slate-500">
                                            Used for order confirmations, GST invoice alerts, vendor new-order notices, and shipping tracking emails.
                                        </p>
                                    </div>
                                    <span className={`rounded-full px-3 py-1 text-[11px] font-bold uppercase ${
                                        integrationConfig.smtp.configured ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                                    }`}>
                                        {integrationConfig.smtp.configured ? `${integrationConfig.smtp.mailer} Ready` : 'Unconfigured'}
                                    </span>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">Mail Driver</label>
                                        <select
                                            value={integrationConfig.smtp.mailer}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                smtp: { ...integrationConfig.smtp, mailer: e.target.value },
                                            })}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 bg-white"
                                        >
                                            <option value="smtp">SMTP Server</option>
                                            <option value="log">Local Log (Testing)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">SMTP Host</label>
                                        <input
                                            type="text"
                                            value={integrationConfig.smtp.host}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                smtp: { ...integrationConfig.smtp, host: e.target.value },
                                            })}
                                            placeholder="mail.riyanshliving.in / smtp.gmail.com"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                        />
                                    </div>
                                    <div className="grid grid-cols-2 gap-2">
                                        <div>
                                            <label className="block font-semibold text-slate-700 mb-1">Port</label>
                                            <input
                                                type="number"
                                                value={integrationConfig.smtp.port}
                                                onChange={(e) => setIntegrationConfig({
                                                    ...integrationConfig,
                                                    smtp: { ...integrationConfig.smtp, port: Number(e.target.value) || 587 },
                                                })}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                            />
                                        </div>
                                        <div>
                                            <label className="block font-semibold text-slate-700 mb-1">Encryption</label>
                                            <select
                                                value={integrationConfig.smtp.encryption}
                                                onChange={(e) => setIntegrationConfig({
                                                    ...integrationConfig,
                                                    smtp: { ...integrationConfig.smtp, encryption: e.target.value },
                                                })}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2 bg-white"
                                            >
                                                <option value="tls">TLS (587)</option>
                                                <option value="ssl">SSL (465)</option>
                                                <option value="none">None (25/2525)</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">SMTP Username</label>
                                        <input
                                            type="text"
                                            value={integrationConfig.smtp.username}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                smtp: { ...integrationConfig.smtp, username: e.target.value },
                                            })}
                                            placeholder="no-reply@riyanshliving.in"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">
                                            SMTP Password {integrationConfig.smtp.has_password && (
                                                <span className="text-emerald-700 font-normal">({integrationConfig.smtp.password_preview} saved)</span>
                                            )}
                                        </label>
                                        <input
                                            type="password"
                                            value={integrationConfig.smtp.password}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                smtp: { ...integrationConfig.smtp, password: e.target.value },
                                            })}
                                            placeholder={integrationConfig.smtp.has_password ? 'Leave blank to keep stored password' : 'SMTP Password / App Password'}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                    </div>
                                    <div>
                                        <label className="block font-semibold text-slate-700 mb-1">From Email Address</label>
                                        <input
                                            type="email"
                                            value={integrationConfig.smtp.from_address}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                smtp: { ...integrationConfig.smtp, from_address: e.target.value },
                                            })}
                                            placeholder="no-reply@riyanshliving.in"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                    </div>
                                    <div className="md:col-span-3">
                                        <label className="block font-semibold text-slate-700 mb-1">From Display Name</label>
                                        <input
                                            type="text"
                                            value={integrationConfig.smtp.from_name}
                                            onChange={(e) => setIntegrationConfig({
                                                ...integrationConfig,
                                                smtp: { ...integrationConfig.smtp, from_name: e.target.value },
                                            })}
                                            placeholder="RIYANSH LIVING"
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                    </div>
                                </div>

                                {smtpTestResult && (
                                    <div className={`rounded-lg p-3 text-xs font-semibold border ${
                                        smtpTestResult.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'
                                    }`}>
                                        {smtpTestResult.message}
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <input
                                            type="email"
                                            value={smtpTestEmail}
                                            onChange={(e) => setSmtpTestEmail(e.target.value)}
                                            placeholder="Test recipient email..."
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs w-56"
                                        />
                                        <button
                                            type="button"
                                            disabled={smtpTesting || !smtpTestEmail.trim()}
                                            onClick={async () => {
                                                setSmtpTesting(true);
                                                setSmtpTestResult(null);
                                                try {
                                                    const { data } = await api.post('/admin/integration-settings/test-smtp', {
                                                        ...integrationConfig.smtp,
                                                        to_email: smtpTestEmail.trim(),
                                                    });
                                                    setSmtpTestResult(data);
                                                } catch (err) {
                                                    setSmtpTestResult({
                                                        ok: false,
                                                        message: err.response?.data?.message || 'SMTP test dispatch failed',
                                                    });
                                                } finally {
                                                    setSmtpTesting(false);
                                                }
                                            }}
                                            className="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 px-4 py-2 text-xs font-semibold disabled:opacity-60"
                                        >
                                            {smtpTesting ? 'Sending Test Email...' : 'Send Test SMTP Email'}
                                        </button>
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={integrationSaving}
                                        className="rounded-lg bg-slate-900 hover:bg-slate-800 text-white px-6 py-2.5 text-xs font-semibold disabled:opacity-60"
                                    >
                                        {integrationSaving ? 'Saving...' : 'Save Cashfree & SMTP Settings'}
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {tab === 'courier' && (
                        <div className="space-y-6">
                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    await saveCourierSettings(courierConfig);
                                }}
                                className="space-y-5"
                            >
                                <div className="bg-white rounded-xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                                    <div>
                                        <h2 className="font-bold text-base text-slate-900">Third-Party Courier API Integration — Shiprocket, Shadowfax &amp; XpressBees</h2>
                                        <p className="text-xs text-slate-500">Enable/disable couriers (auto-saves immediately), enter Testing/Live credentials, set optional platform Service Charge, and save.</p>
                                    </div>
                                    <button type="submit" disabled={courierSaving} className="rounded-lg bg-slate-900 hover:bg-slate-800 text-white px-5 py-2 text-xs font-semibold disabled:opacity-60">
                                        {courierSaving ? 'Saving...' : 'Save Courier API Settings'}
                                    </button>
                                </div>

                                {/* Fixed Courier Mode, Fixed Return Deduction & Vendor 6kg Weight Limit */}
                                <div className="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                                        <div>
                                            <h3 className="font-bold text-sm text-slate-900">
                                                Fixed Courier Charge, Return Charge &amp; Vendor Weight Limit
                                            </h3>
                                            <p className="text-[11px] text-slate-500">
                                                Control fixed courier shipping charge (no free shipping), fixed return payout deduction, and max kg limit allowed for vendor products.
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <label className="inline-flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-900 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={Boolean(courierConfig.courier_rules?.include_shipping_in_website_price ?? true)}
                                                    onChange={(e) => {
                                                        const nextConfig = {
                                                            ...courierConfig,
                                                            courier_rules: {
                                                                ...courierConfig.courier_rules,
                                                                include_shipping_in_website_price: e.target.checked,
                                                            },
                                                        };
                                                        setCourierConfig(nextConfig);
                                                        saveCourierSettings(
                                                            nextConfig,
                                                            e.target.checked
                                                                ? 'Shipping + Commission included in Website Sale Price & FREE (₹0) Checkout Shipping enabled!'
                                                                : 'Separate Checkout Shipping mode enabled!'
                                                        );
                                                    }}
                                                />
                                                <span>Free Checkout Shipping (Add Shipping + Comm to Sale Price)</span>
                                            </label>
                                            <label className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-800 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={Boolean(courierConfig.courier_rules?.fixed_courier_charge_enabled)}
                                                    onChange={(e) => {
                                                        const nextConfig = {
                                                            ...courierConfig,
                                                            courier_rules: {
                                                                ...courierConfig.courier_rules,
                                                                fixed_courier_charge_enabled: e.target.checked,
                                                            },
                                                        };
                                                        setCourierConfig(nextConfig);
                                                        saveCourierSettings(
                                                            nextConfig,
                                                            e.target.checked
                                                                ? 'Fixed Courier Shipping Mode enabled & saved!'
                                                                : 'Dynamic Courier Quote Mode enabled & saved!'
                                                        );
                                                    }}
                                                />
                                                <span>Use Fixed Courier Shipping Charge</span>
                                            </label>
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                                        <div>
                                            <label className="block font-semibold text-slate-600 mb-1">Fixed Standard Courier Charge (₹)</label>
                                            <input
                                                type="number"
                                                min={0}
                                                step="any"
                                                value={courierConfig.courier_rules?.standard_shipping_fee ?? 70}
                                                onChange={(e) => setCourierConfig({
                                                    ...courierConfig,
                                                    courier_rules: { ...courierConfig.courier_rules, standard_shipping_fee: e.target.value },
                                                })}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                            />
                                        </div>
                                        <div>
                                            <label className="block font-semibold text-slate-600 mb-1">Express Courier Charge (₹)</label>
                                            <input
                                                type="number"
                                                min={0}
                                                step="any"
                                                value={courierConfig.courier_rules?.express_shipping_fee ?? 120}
                                                onChange={(e) => setCourierConfig({
                                                    ...courierConfig,
                                                    courier_rules: { ...courierConfig.courier_rules, express_shipping_fee: e.target.value },
                                                })}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                            />
                                        </div>
                                        <div>
                                            <label className="block font-semibold text-slate-600 mb-1">Fixed Customer Return Deduction (₹)</label>
                                            <input
                                                type="number"
                                                min={0}
                                                step="any"
                                                value={courierConfig.courier_rules?.return_fixed_payout_deduction ?? 157}
                                                onChange={(e) => setCourierConfig({
                                                    ...courierConfig,
                                                    courier_rules: { ...courierConfig.courier_rules, return_fixed_payout_deduction: e.target.value },
                                                })}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                            />
                                        </div>
                                        <div>
                                            <label className="block font-semibold text-slate-600 mb-1">Vendor Max Product Weight Limit (kg)</label>
                                            <input
                                                type="number"
                                                min={0.5}
                                                max={100}
                                                step="any"
                                                value={courierConfig.courier_rules?.max_vendor_product_weight_kg ?? 6}
                                                onChange={(e) => setCourierConfig({
                                                    ...courierConfig,
                                                    courier_rules: { ...courierConfig.courier_rules, max_vendor_product_weight_kg: e.target.value },
                                                })}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                            />
                                            <span className="text-[10px] text-slate-500">
                                                = {Math.round(Number(courierConfig.courier_rules?.max_vendor_product_weight_kg ?? 6) * 1000)} grams max
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                {/* Platform Shipping Service Charge Box */}
                                <div className="bg-white rounded-xl border border-slate-200 p-5 shadow-xs grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                                    <div>
                                        <h3 className="font-bold text-sm text-slate-900">Shipping Service Charge</h3>
                                        <p className="text-[11px] text-slate-500">Added on top of lowest courier quote at checkout (e.g. packaging/handling service charge).</p>
                                    </div>
                                    <div className="text-xs">
                                        <label className="block font-semibold text-slate-600 mb-1">Flat Service Charge (₹ per studio order)</label>
                                        <input
                                            type="number"
                                            min={0}
                                            step="any"
                                            value={courierConfig.service_charge?.flat_fee ?? 0}
                                            onChange={(e) => setCourierConfig({
                                                ...courierConfig,
                                                service_charge: { ...courierConfig.service_charge, flat_fee: e.target.value },
                                            })}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                    </div>
                                    <div className="text-xs">
                                        <label className="block font-semibold text-slate-600 mb-1">Service Charge (% on freight)</label>
                                        <input
                                            type="number"
                                            min={0}
                                            max={50}
                                            step="any"
                                            value={courierConfig.service_charge?.percent ?? 0}
                                            onChange={(e) => setCourierConfig({
                                                ...courierConfig,
                                                service_charge: { ...courierConfig.service_charge, percent: e.target.value },
                                            })}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                        />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                                    {/* Shiprocket Card */}
                                    <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs">
                                        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                                            <div>
                                                <h3 className="font-bold text-sm text-slate-900">Shiprocket API (apiv2.shiprocket.in)</h3>
                                                <p className="text-[11px] text-slate-500">Multi-Carrier Serviceability, Lowest Rate Fetch &amp; Adhoc AWB API</p>
                                            </div>
                                            <label className="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    disabled={courierSaving}
                                                    checked={Boolean(courierConfig.shiprocket?.enabled)}
                                                    onChange={(e) => toggleCourierEnabled('shiprocket', 'Shiprocket', e.target.checked)}
                                                />
                                                <span className={courierConfig.shiprocket?.enabled ? 'text-emerald-700' : 'text-slate-400'}>
                                                    {courierConfig.shiprocket?.enabled ? 'Enabled' : 'Disabled'}
                                                </span>
                                            </label>
                                        </div>

                                        <div className="grid grid-cols-2 gap-2">
                                            {['testing', 'live'].map((m) => (
                                                <button
                                                    key={m}
                                                    type="button"
                                                    onClick={() => setCourierConfig({
                                                        ...courierConfig,
                                                        shiprocket: { ...courierConfig.shiprocket, mode: m },
                                                    })}
                                                    className={`rounded-lg border px-3 py-2 text-xs font-bold uppercase ${
                                                        courierConfig.shiprocket?.mode === m
                                                            ? (m === 'live' ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-amber-500 bg-amber-50 text-amber-800')
                                                            : 'border-slate-200 bg-white text-slate-600'
                                                    }`}
                                                >
                                                    {m === 'testing' ? 'Testing / Sandbox' : 'Live / Production'}
                                                </button>
                                            ))}
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Shiprocket API Email</label>
                                                <input
                                                    value={courierConfig.shiprocket?.email || ''}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, email: e.target.value } })}
                                                    placeholder="api@riyanshliving.com"
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">
                                                    API Password {courierConfig.shiprocket?.has_password && <span className="text-emerald-700 font-mono">(Saved: {courierConfig.shiprocket.password_preview})</span>}
                                                </label>
                                                <input
                                                    type="password"
                                                    value={courierConfig.shiprocket?.password || ''}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, password: e.target.value } })}
                                                    placeholder={courierConfig.shiprocket?.has_password ? 'Keep saved password' : 'Enter API User Password'}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className="block font-semibold text-slate-600 mb-1">
                                                    Bearer Token (Optional Override) {courierConfig.shiprocket?.has_api_token && <span className="text-emerald-700 font-mono">(Saved: {courierConfig.shiprocket.api_token_preview})</span>}
                                                </label>
                                                <input
                                                    type="password"
                                                    value={courierConfig.shiprocket?.api_token || ''}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, api_token: e.target.value } })}
                                                    placeholder="Leave blank to authenticate via Email/Password"
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Pickup Location Name</label>
                                                <input
                                                    value={courierConfig.shiprocket?.pickup_location || 'Primary'}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, pickup_location: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Default Pickup Pincode</label>
                                                <input
                                                    maxLength={6}
                                                    value={courierConfig.shiprocket?.pickup_pincode || '452001'}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, pickup_pincode: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Testing API URL</label>
                                                <input
                                                    value={courierConfig.shiprocket?.testing_url || ''}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, testing_url: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Live API URL</label>
                                                <input
                                                    value={courierConfig.shiprocket?.live_url || ''}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shiprocket: { ...courierConfig.shiprocket, live_url: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <button
                                                type="submit"
                                                disabled={courierSaving}
                                                className="w-full rounded-lg bg-slate-900 hover:bg-slate-800 py-2 text-xs font-semibold text-white disabled:opacity-60"
                                            >
                                                {courierSaving ? 'Saving...' : 'Save Shiprocket Settings'}
                                            </button>
                                            <button
                                                type="button"
                                                disabled={courierTesting === 'shiprocket'}
                                                onClick={async () => {
                                                    setCourierTesting('shiprocket');
                                                    setCourierTestResult(null);
                                                    try {
                                                        const { data } = await api.post('/admin/courier-settings/test', {
                                                            provider: 'shiprocket',
                                                            overrides: courierConfig.shiprocket,
                                                        });
                                                        setCourierTestResult(data);
                                                    } catch (err) {
                                                        setCourierTestResult({ ok: false, message: err.response?.data?.message || 'Shiprocket test failed' });
                                                    } finally {
                                                        setCourierTesting('');
                                                    }
                                                }}
                                                className="w-full rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 py-2 text-xs font-semibold text-slate-800"
                                            >
                                                {courierTesting === 'shiprocket' ? 'Testing Shiprocket...' : 'Test Shiprocket Connection'}
                                            </button>
                                        </div>
                                    </div>
                                    {/* Shadowfax Card */}
                                    <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs">
                                        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                                            <div>
                                                <h3 className="font-bold text-sm text-slate-900">Shadowfax 360 (Forward + Reverse Pickup)</h3>
                                                <p className="text-[11px] text-slate-500">Token-only auth (<code className="font-mono">Authorization: Token ...</code>) • Forward v3 Orders &amp; Reverse v1 Pickups</p>
                                            </div>
                                            <label className="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    disabled={courierSaving}
                                                    checked={Boolean(courierConfig.shadowfax?.enabled)}
                                                    onChange={(e) => toggleCourierEnabled('shadowfax', 'Shadowfax', e.target.checked)}
                                                />
                                                <span className={courierConfig.shadowfax?.enabled ? 'text-emerald-700' : 'text-slate-400'}>
                                                    {courierConfig.shadowfax?.enabled ? 'Enabled' : 'Disabled'}
                                                </span>
                                            </label>
                                        </div>

                                        <div className="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-[11px] text-sky-900 leading-relaxed">
                                            <strong>No Client ID or Secret Key required:</strong> Shadowfax 360 manages API access strictly via Testing &amp; Production Tokens. Generate both tokens at{' '}
                                            <a
                                                href="https://shadowfax360.in/integrations/api"
                                                target="_blank"
                                                rel="noreferrer"
                                                className="font-bold underline text-sky-700 hover:text-sky-900"
                                            >
                                                shadowfax360.in/integrations/api
                                            </a>.
                                        </div>

                                        <div className="grid grid-cols-2 gap-2">
                                            {['testing', 'live'].map((m) => (
                                                <button
                                                    key={m}
                                                    type="button"
                                                    onClick={() => setCourierConfig({
                                                        ...courierConfig,
                                                        shadowfax: { ...courierConfig.shadowfax, mode: m },
                                                    })}
                                                    className={`rounded-lg border px-3 py-2 text-xs font-bold uppercase ${
                                                        courierConfig.shadowfax.mode === m
                                                            ? (m === 'live' ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-amber-500 bg-amber-50 text-amber-800')
                                                            : 'border-slate-200 bg-white text-slate-600'
                                                    }`}
                                                >
                                                    {m === 'testing' ? 'Testing / Staging' : 'Live / Production'}
                                                </button>
                                            ))}
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Default Pickup Pincode</label>
                                                <input
                                                    maxLength={6}
                                                    value={courierConfig.shadowfax.pickup_pincode}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shadowfax: { ...courierConfig.shadowfax, pickup_pincode: e.target.value } })}
                                                    placeholder="452001"
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Order Service Level</label>
                                                <select
                                                    value={courierConfig.shadowfax.service_type || 'Regular'}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shadowfax: { ...courierConfig.shadowfax, service_type: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                                                >
                                                    <option value="Regular">Regular (Standard E-Commerce)</option>
                                                    <option value="Express">Express</option>
                                                </select>
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className="block font-semibold text-slate-600 mb-1">
                                                    Testing Token (Staging) {courierConfig.shadowfax.has_testing_token && <span className="text-amber-700 font-mono">(Saved: {courierConfig.shadowfax.testing_token_preview})</span>}
                                                </label>
                                                <input
                                                    type="password"
                                                    value={courierConfig.shadowfax.testing_token}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shadowfax: { ...courierConfig.shadowfax, testing_token: e.target.value } })}
                                                    placeholder={courierConfig.shadowfax.has_testing_token ? 'Leave blank to keep saved Testing Token' : 'Paste Testing Token from shadowfax360.in/integrations/api'}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className="block font-semibold text-slate-600 mb-1">
                                                    Production Token (Live) {courierConfig.shadowfax.has_live_token && <span className="text-emerald-700 font-mono">(Saved: {courierConfig.shadowfax.live_token_preview})</span>}
                                                </label>
                                                <input
                                                    type="password"
                                                    value={courierConfig.shadowfax.live_token}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shadowfax: { ...courierConfig.shadowfax, live_token: e.target.value } })}
                                                    placeholder={courierConfig.shadowfax.has_live_token ? 'Leave blank to keep saved Production Token' : 'Paste Production Token from shadowfax360.in/integrations/api'}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Staging Base URL</label>
                                                <input
                                                    value={courierConfig.shadowfax.testing_url}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shadowfax: { ...courierConfig.shadowfax, testing_url: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Production Base URL</label>
                                                <input
                                                    value={courierConfig.shadowfax.live_url}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, shadowfax: { ...courierConfig.shadowfax, live_url: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <button
                                                type="submit"
                                                disabled={courierSaving}
                                                className="w-full rounded-lg bg-slate-900 hover:bg-slate-800 py-2 text-xs font-semibold text-white disabled:opacity-60"
                                            >
                                                {courierSaving ? 'Saving...' : 'Save Shadowfax Settings'}
                                            </button>
                                            <button
                                                type="button"
                                                disabled={courierTesting === 'shadowfax'}
                                                onClick={async () => {
                                                    setCourierTesting('shadowfax');
                                                    setCourierTestResult(null);
                                                    try {
                                                        const { data } = await api.post('/admin/courier-settings/test', {
                                                            provider: 'shadowfax',
                                                            overrides: courierConfig.shadowfax,
                                                        });
                                                        setCourierTestResult(data);
                                                    } catch (err) {
                                                        setCourierTestResult({ ok: false, message: err.response?.data?.message || 'Shadowfax test failed' });
                                                    } finally {
                                                        setCourierTesting('');
                                                    }
                                                }}
                                                className="w-full rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 py-2 text-xs font-semibold text-slate-800"
                                            >
                                                {courierTesting === 'shadowfax' ? 'Testing Shadowfax...' : 'Test Shadowfax Connection'}
                                            </button>
                                        </div>
                                    </div>

                                    {/* XpressBees Surface Card */}
                                    <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs">
                                        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                                            <div>
                                                <h3 className="font-bold text-sm text-slate-900">XpressBees Surface API</h3>
                                                <p className="text-[11px] text-slate-500">Pan-India Heavy/Handicraft Surface Freight Rate Calculator &amp; AWB API</p>
                                            </div>
                                            <label className="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    disabled={courierSaving}
                                                    checked={Boolean(courierConfig.xpressbees_surface?.enabled)}
                                                    onChange={(e) => toggleCourierEnabled('xpressbees_surface', 'XpressBees Surface', e.target.checked)}
                                                />
                                                <span className={courierConfig.xpressbees_surface?.enabled ? 'text-emerald-700' : 'text-slate-400'}>
                                                    {courierConfig.xpressbees_surface?.enabled ? 'Enabled' : 'Disabled'}
                                                </span>
                                            </label>
                                        </div>

                                        <div className="grid grid-cols-2 gap-2">
                                            {['testing', 'live'].map((m) => (
                                                <button
                                                    key={m}
                                                    type="button"
                                                    onClick={() => setCourierConfig({
                                                        ...courierConfig,
                                                        xpressbees_surface: { ...courierConfig.xpressbees_surface, mode: m },
                                                    })}
                                                    className={`rounded-lg border px-3 py-2 text-xs font-bold uppercase ${
                                                        courierConfig.xpressbees_surface.mode === m
                                                            ? (m === 'live' ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-amber-500 bg-amber-50 text-amber-800')
                                                            : 'border-slate-200 bg-white text-slate-600'
                                                    }`}
                                                >
                                                    {m === 'testing' ? 'Testing / Sandbox' : 'Live / Production'}
                                                </button>
                                            ))}
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">XpressBees Email / Username</label>
                                                <input
                                                    value={courierConfig.xpressbees_surface.email}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, xpressbees_surface: { ...courierConfig.xpressbees_surface, email: e.target.value } })}
                                                    placeholder="dispatch@riyanshliving.com"
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Default Pickup Pincode</label>
                                                <input
                                                    maxLength={6}
                                                    value={courierConfig.xpressbees_surface.pickup_pincode}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, xpressbees_surface: { ...courierConfig.xpressbees_surface, pickup_pincode: e.target.value } })}
                                                    placeholder="452001"
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">
                                                    Password {courierConfig.xpressbees_surface.has_password && <span className="text-emerald-700 font-mono">(Saved: {courierConfig.xpressbees_surface.password_preview})</span>}
                                                </label>
                                                <input
                                                    type="password"
                                                    value={courierConfig.xpressbees_surface.password}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, xpressbees_surface: { ...courierConfig.xpressbees_surface, password: e.target.value } })}
                                                    placeholder={courierConfig.xpressbees_surface.has_password ? 'Keep saved password' : 'Enter Password'}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">
                                                    Static Token {courierConfig.xpressbees_surface.has_api_token && <span className="text-emerald-700 font-mono">(Saved: {courierConfig.xpressbees_surface.api_token_preview})</span>}
                                                </label>
                                                <input
                                                    type="password"
                                                    value={courierConfig.xpressbees_surface.api_token}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, xpressbees_surface: { ...courierConfig.xpressbees_surface, api_token: e.target.value } })}
                                                    placeholder="Optional Bearer Token"
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Testing API URL</label>
                                                <input
                                                    value={courierConfig.xpressbees_surface.testing_url}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, xpressbees_surface: { ...courierConfig.xpressbees_surface, testing_url: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="block font-semibold text-slate-600 mb-1">Live API URL</label>
                                                <input
                                                    value={courierConfig.xpressbees_surface.live_url}
                                                    onChange={(e) => setCourierConfig({ ...courierConfig, xpressbees_surface: { ...courierConfig.xpressbees_surface, live_url: e.target.value } })}
                                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                                                />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <button
                                                type="submit"
                                                disabled={courierSaving}
                                                className="w-full rounded-lg bg-slate-900 hover:bg-slate-800 py-2 text-xs font-semibold text-white disabled:opacity-60"
                                            >
                                                {courierSaving ? 'Saving...' : 'Save XpressBees Settings'}
                                            </button>
                                            <button
                                                type="button"
                                                disabled={courierTesting === 'xpressbees_surface'}
                                                onClick={async () => {
                                                    setCourierTesting('xpressbees_surface');
                                                    setCourierTestResult(null);
                                                    try {
                                                        const { data } = await api.post('/admin/courier-settings/test', {
                                                            provider: 'xpressbees_surface',
                                                            overrides: courierConfig.xpressbees_surface,
                                                        });
                                                        setCourierTestResult(data);
                                                    } catch (err) {
                                                        setCourierTestResult({ ok: false, message: err.response?.data?.message || 'XpressBees test failed' });
                                                    } finally {
                                                        setCourierTesting('');
                                                    }
                                                }}
                                                className="w-full rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 py-2 text-xs font-semibold text-slate-800"
                                            >
                                                {courierTesting === 'xpressbees_surface' ? 'Testing XpressBees...' : 'Test XpressBees Connection'}
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                {courierTestResult && (
                                    <div className={`rounded-xl p-4 text-xs font-semibold border ${
                                        courierTestResult.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'
                                    }`}>
                                        {courierTestResult.message}
                                    </div>
                                )}
                            </form>

                            {/* Pincode & Weight Courier Rate Calculator Preview */}
                            <form
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    try {
                                        const { data } = await api.post('/admin/courier-settings/quote', rateCalcInput);
                                        setRateCalcResult(data);
                                    } catch (err) {
                                        notify(err.response?.data?.message || 'Enter valid 6-digit origin/destination pincodes', 'error');
                                    }
                                }}
                                className="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-xs"
                            >
                                <div>
                                    <h3 className="font-bold text-sm text-slate-900">Pincode &amp; Parcel Weight Courier Rate Simulator</h3>
                                    <p className="text-xs text-slate-500">Preview exact Shadowfax &amp; XpressBees Surface pricing shown to customers at checkout.</p>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-5 gap-3 text-xs">
                                    <input maxLength={6} required value={rateCalcInput.origin_pincode} onChange={(e) => setRateCalcInput({ ...rateCalcInput, origin_pincode: e.target.value })} placeholder="Origin PIN (452001)" className="rounded-lg border border-slate-300 px-3 py-2 font-mono" />
                                    <input maxLength={6} required value={rateCalcInput.destination_pincode} onChange={(e) => setRateCalcInput({ ...rateCalcInput, destination_pincode: e.target.value })} placeholder="Customer PIN (110001)" className="rounded-lg border border-slate-300 px-3 py-2 font-mono" />
                                    <input type="number" min={100} required value={rateCalcInput.weight_grams} onChange={(e) => setRateCalcInput({ ...rateCalcInput, weight_grams: e.target.value })} placeholder="Weight (grams)" className="rounded-lg border border-slate-300 px-3 py-2" />
                                    <select value={rateCalcInput.payment_method} onChange={(e) => setRateCalcInput({ ...rateCalcInput, payment_method: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 bg-white">
                                        <option value="cashfree">Online Prepaid (Cashfree)</option>
                                        <option value="cod">Cash on Delivery (COD)</option>
                                    </select>
                                    <button type="submit" className="rounded-lg bg-slate-900 text-white py-2 px-4 font-semibold">Calculate Rate</button>
                                </div>
                                {rateCalcResult && (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                                        {(rateCalcResult.rates || []).map((r) => (
                                            <div key={r.provider} className="rounded-lg border border-slate-200 bg-slate-50 p-3 flex items-center justify-between text-xs">
                                                <div>
                                                    <div className="font-bold text-slate-900 flex items-center gap-1.5">
                                                        <span>{r.label}</span>
                                                        {r.is_lowest && <span className="rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[9px] font-bold uppercase">LOWEST CHARGE</span>}
                                                    </div>
                                                    <div className="text-slate-500">Zone: {r.zone} • Billable: {r.billable_weight_kg} kg • ETA: {r.eta} • Base ₹{r.base_freight} + Service ₹{r.service_charge}</div>
                                                </div>
                                                <div className="text-right">
                                                    <div className="font-bold text-sm text-emerald-700">{formatINR(r.cost)}</div>
                                                    <div className={`text-[10px] font-bold ${r.enabled ? 'text-emerald-600' : 'text-rose-600'}`}>
                                                        {r.enabled ? 'ACTIVE' : 'DISABLED'}
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </form>
                        </div>
                    )}

                    {tab === 'support' && (
                        <div className="space-y-5">
                            <div className="bg-white rounded-xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                                <div>
                                    <h2 className="font-bold text-base text-slate-900">Unified Help Desk — Vendor, User &amp; Web Tickets</h2>
                                    <p className="text-xs text-slate-500">Reply to inquiries submitted from Vendor Studio, Customer Portal, and the Public Web Help Desk.</p>
                                </div>
                                <div className="flex flex-wrap gap-1.5">
                                    {[
                                        ['all', `All (${supportTickets.length})`],
                                        ['vendor', 'Vendors'],
                                        ['customer', 'Customers'],
                                        ['web_guest', 'Web Visitors'],
                                    ].map(([rKey, rLbl]) => (
                                        <button
                                            key={rKey}
                                            type="button"
                                            onClick={() => setSupportRoleFilter(rKey)}
                                            className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                                                supportRoleFilter === rKey
                                                    ? 'bg-slate-900 text-white'
                                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                            }`}
                                        >
                                            {rLbl}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {supportTickets
                                .filter((t) => supportRoleFilter === 'all' || t.role_context === supportRoleFilter)
                                .map((t) => {
                                    const draft = ticketReplyDrafts[t.id] || {
                                        admin_reply: t.admin_reply || '',
                                        status: ['in_progress', 'resolved', 'closed'].includes(t.status) ? t.status : 'resolved',
                                    };
                                    return (
                                        <div key={t.id} className="bg-white rounded-xl border border-slate-200 p-5 space-y-3 shadow-xs">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono text-xs font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-800">{t.ticket_number}</span>
                                                    <span className="font-semibold text-sm text-slate-900">{t.subject}</span>
                                                    <span className="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 text-[10px] font-bold uppercase">{t.role_context}</span>
                                                    <span className="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-semibold">{t.category}</span>
                                                </div>
                                                <div className="flex items-center gap-2 text-xs">
                                                    <span className="uppercase font-bold text-slate-600">{t.priority}</span>
                                                    <span className="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 text-[10px] font-bold uppercase">{t.status}</span>
                                                </div>
                                            </div>

                                            <div className="text-xs text-slate-500">
                                                From: <strong className="text-slate-700">{t.user?.name || t.guest_name || 'Guest'}</strong> ({t.user?.email || t.guest_email || '—'}{(t.user?.phone || t.guest_phone) ? ` • ${t.user?.phone || t.guest_phone}` : ''}) • {formatIST(t.created_at)}
                                            </div>

                                            <p className="text-xs text-slate-700 bg-slate-50 rounded-lg p-3 whitespace-pre-line">{t.message}</p>

                                            <form
                                                onSubmit={async (e) => {
                                                    e.preventDefault();
                                                    try {
                                                        const { data } = await api.post(`/admin/support/${t.id}/reply`, draft);
                                                        setSupportTickets((prev) => prev.map((row) => (row.id === t.id ? { ...row, ...data.ticket } : row)));
                                                        notify(`Reply saved for ${t.ticket_number}`);
                                                    } catch (err) {
                                                        notify(err.response?.data?.message || 'Failed to reply', 'error');
                                                    }
                                                }}
                                                className="flex flex-col sm:flex-row gap-2.5 pt-1"
                                            >
                                                <input
                                                    required
                                                    placeholder="Write official concierge reply..."
                                                    value={draft.admin_reply}
                                                    onChange={(e) => setTicketReplyDrafts((prev) => ({ ...prev, [t.id]: { ...draft, admin_reply: e.target.value } }))}
                                                    className="flex-1 rounded-lg border border-slate-200 px-3.5 py-2 text-xs"
                                                />
                                                <select
                                                    value={draft.status}
                                                    onChange={(e) => setTicketReplyDrafts((prev) => ({ ...prev, [t.id]: { ...draft, status: e.target.value } }))}
                                                    className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold"
                                                >
                                                    <option value="in_progress">In Progress</option>
                                                    <option value="resolved">Resolved</option>
                                                    <option value="closed">Closed</option>
                                                </select>
                                                <button type="submit" className="rounded-lg bg-slate-900 text-white px-4 py-2 text-xs font-semibold hover:bg-slate-800 shrink-0">
                                                    Send Reply
                                                </button>
                                            </form>
                                        </div>
                                    );
                                })}
                        </div>
                    )}

                    {tab === 'logs' && (
                        <ServerDataTable
                            endpoint="/admin/audit-logs"
                            refreshKey={tableRefresh}
                            searchPlaceholder="Search action or description..."
                            emptyText="No audit logs recorded yet."
                            columns={[
                                {
                                    key: 'action',
                                    label: 'Action',
                                    sortKey: 'action',
                                    cellClassName: 'font-mono font-semibold text-xs text-slate-900',
                                },
                                {
                                    key: 'description',
                                    label: 'Description',
                                    cellClassName: 'text-xs text-slate-600',
                                },
                                {
                                    key: 'created_at',
                                    label: 'Time (IST)',
                                    sortKey: 'created_at',
                                    headerClassName: 'text-right',
                                    cellClassName: 'text-right text-xs text-slate-500 whitespace-nowrap',
                                    render: (l) => formatIST(l.created_at),
                                },
                            ]}
                        />
                    )}

                    {tab === 'social_marketing' && (
                        <SocialMarketingHub
                            initialSubTab={socialSubTab}
                            initialProduct={socialFocusProduct}
                            notify={notify}
                            onPromoteProductModal={(prod) => setPromoteTarget(prod)}
                        />
                    )}

                    {tab === 'returns' && (
                        <AdminReturnsRtoPanel notify={notify} onChanged={bumpRefresh} />
                    )}

                    {tab === 'seller_outreach' && (
                        <SellerOutreachHub />
                    )}
                </main>
            </div>

            <PromoteProductModal
                product={promoteTarget}
                isOpen={Boolean(promoteTarget)}
                onClose={() => setPromoteTarget(null)}
                notify={notify}
                onOpenHubTab={(sub, prod) => {
                    setSocialSubTab(sub || 'promote');
                    setSocialFocusProduct(prod || null);
                    setTab('social_marketing');
                }}
            />
        </div>
    );
}
