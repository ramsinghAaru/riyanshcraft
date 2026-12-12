import React, { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Ban,
    Bell,
    CheckCircle2,
    ChevronRight,
    Clock,
    Copy,
    CreditCard,
    Download,
    Edit3,
    ExternalLink,
    Eye,
    FileText,
    Heart,
    HelpCircle,
    Image as ImageIcon,
    Layers,
    LayoutDashboard,
    Link2,
    LogOut,
    MapPin,
    Menu,
    MessageSquare,
    Package,
    Plus,
    PlusCircle,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    ShoppingCart,
    Sparkles,
    Star,
    Store,
    Tag,
    Trash2,
    TrendingUp,
    Truck,
    Upload,
    User,
    Users,
    X,
} from 'lucide-react';
import api, { calcPlatformAddon, calcPlatformDeductionBreakdown, formatINR, formatIST, getWebsitePrices } from '../api/client';
import { useAuth } from '../context/AuthContext';
import BrowserPushToggle from '../components/BrowserPushToggle';
import CrmPanel from '../components/CrmPanel';
import ServerDataTable from '../components/ServerDataTable';
import HelpDeskPanel from '../components/HelpDeskPanel';
import RichTextEditor, { sanitizeRichHtml } from '../components/RichTextEditor';
import VendorInventoryPanel from '../components/operations/VendorInventoryPanel';
import IndiaStateCitySelect from '../components/IndiaStateCitySelect';
import VendorReturnsPanel from '../components/operations/VendorReturnsPanel';
import VendorEngagementPanel from '../components/VendorEngagementPanel';
import EngagementAnalyticsChart from '../components/EngagementAnalyticsChart';
import { applySeoMeta, generateProductSeoFromFields, generateVendorSeoFromFields, mergeAutoSeoFields } from '../utils/seo';

const MENU_ICON_PNG = {
    overview: '/images/icons/overview.png',
    reviews: '/images/icons/cms.png',
    crm: '/images/icons/crm.png',
    events: '/images/icons/coupons.png',
    shop: '/images/icons/shops.png',
    customize: '/images/icons/cms.png',
    products: '/images/icons/plans.png',
    inventory: '/images/icons/categories.png',
    add_product: '/images/icons/plans.png',
    bulk_upload: '/images/icons/categories.png',
    categories: '/images/icons/categories.png',
    orders: '/images/icons/orders.png',
    returns: '/images/icons/orders.png',
    customers: '/images/icons/vendors.png',
    reports: '/images/icons/payments.png',
    notifications: '/images/icons/cms.png',
    profile: '/images/icons/account.png',
    kyc: '/images/icons/logs.png',
    support: '/images/icons/support.png',
};

const MENU = [
    ['overview', 'Atelier Overview', LayoutDashboard],
    ['reviews', 'Engagement & Reviews', MessageSquare],
    ['crm', 'Customer CRM', Users],
    ['events', 'Events & Campaigns', Sparkles],
    ['shop', 'My Shop', Store],
    ['customize', 'Shop Storytelling', Sparkles],
    ['products', 'Craft Catalogue', Package],
    ['inventory', 'Inventory Stockroom', Layers],
    ['add_product', 'Add Product', PlusCircle],
    ['bulk_upload', 'Category Bulk Upload', Upload],
    ['categories', 'Categories', Tag],
    ['orders', 'Orders & Shipping', ShoppingCart],
    ['returns', 'Returns & RTO', RotateCcw],
    ['customers', 'Customers', Users],
    ['reports', 'Sales Reports', TrendingUp],
    ['notifications', 'Notifications', Bell],
    ['profile', 'Profile', User],
    ['kyc', 'KYC Verification', ShieldCheck],
    ['support', 'Help Desk', HelpCircle],
];

function AwbBarcodeSvg({ code = '', height = 44 }) {
    const text = String(code || '').trim() || 'PENDING-AWB';
    const bars = [];
    let x = 2;
    // Start guard bars
    [2, 1, 1, 2].forEach((w, idx) => {
        if (idx % 2 === 0) bars.push([x, w]);
        x += w + 1;
    });
    for (let i = 0; i < text.length; i += 1) {
        const c = text.charCodeAt(i);
        const widths = [1 + (c % 3), 1 + ((c >> 2) % 2), 1 + ((c >> 4) % 3), 1 + ((c >> 6) % 2)];
        widths.forEach((w, idx) => {
            if (idx % 2 === 0) bars.push([x, w]);
            x += w + 1;
        });
    }
    // Stop guard bars
    [2, 1, 2].forEach((w, idx) => {
        if (idx % 2 === 0) bars.push([x, w]);
        x += w + 1;
    });

    return (
        <svg viewBox={`0 0 ${x + 2} ${height}`} className="w-full max-w-[290px] h-11 mx-auto block" preserveAspectRatio="none" aria-label={`Barcode ${text}`}>
            <rect width={x + 2} height={height} fill="#ffffff" />
            {bars.map(([bx, bw], idx) => (
                <rect key={idx} x={bx} y={2} width={bw} height={height - 4} fill="#111827" />
            ))}
        </svg>
    );
}

function QrMatrixSvg({ seed = 'RIYANSH', size = 64 }) {
    const modules = 9;
    const cell = size / modules;
    const text = String(seed || 'RIYANSH');
    let hash = 2166136261;
    for (let i = 0; i < text.length; i += 1) {
        hash ^= text.charCodeAt(i);
        hash = Math.imul(hash, 16777619);
    }
    const rects = [];
    for (let r = 0; r < modules; r += 1) {
        for (let c = 0; c < modules; c += 1) {
            const inTL = r < 3 && c < 3;
            const inTR = r < 3 && c >= modules - 3;
            const inBL = r >= modules - 3 && c < 3;
            let fill = false;
            if (inTL || inTR || inBL) {
                const lr = inBL ? r - (modules - 3) : r;
                const lc = inTR ? c - (modules - 3) : c;
                fill = !(lr === 1 && lc === 1);
            } else {
                const bit = ((hash >>> ((r * modules + c) % 24)) ^ (r * 7 + c * 13)) & 1;
                fill = bit === 0;
            }
            if (fill) {
                rects.push(<rect key={`${r}-${c}`} x={c * cell} y={r * cell} width={cell} height={cell} fill="#111827" />);
            }
        }
    }
    return (
        <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} className="block shrink-0 border border-slate-300 bg-white">
            <rect width={size} height={size} fill="#ffffff" />
            {rects}
        </svg>
    );
}

function RealShippingLabelCard({ lbl, id }) {
    const items = lbl.items || [];
    const compact = items.length > 4;

    return (
        <div id={id} className="label-page mx-auto max-w-md">
            <div className="label-wrap border-2 border-slate-900 bg-white text-slate-900 text-[10px] leading-tight shadow-xs">
                {/* TOP 2-COLUMN SHIPPING BLOCK */}
                <div className="grid grid-cols-12 border-b-2 border-slate-900">
                    {/* Left: Customer Address + Return Address */}
                    <div className="col-span-5 border-r-2 border-slate-900 flex flex-col justify-between">
                        <div className="p-2 border-b border-slate-400 space-y-0.5">
                            <div className="text-[9px] font-bold text-slate-500 uppercase">Customer Address</div>
                            <div className="font-black text-[11px] text-slate-900">{lbl.ship_to?.name}</div>
                            <div className="text-[10px] break-words">
                                {lbl.ship_to?.address_line_1}{lbl.ship_to?.address_line_2 ? `, ${lbl.ship_to.address_line_2}` : ''}
                            </div>
                            <div className="font-semibold text-[10px]">{lbl.ship_to?.city}, {lbl.ship_to?.state}, {lbl.ship_to?.pincode}</div>
                            <div className="font-mono text-[9px]">Mob: {lbl.ship_to?.phone}</div>
                        </div>
                        <div className="p-2 space-y-0.5 bg-slate-50/70">
                            <div className="text-[9px] font-bold text-slate-500">If undelivered, return to:</div>
                            <div className="font-bold text-[10px]">{lbl.ship_from?.name}</div>
                            <div className="text-[9px] break-words">{lbl.ship_from?.address}</div>
                            <div className="text-[9px]">{lbl.ship_from?.city}, {lbl.ship_from?.state}, {lbl.ship_from?.pincode}</div>
                            <div className="text-[9px] font-mono">Ph: {lbl.ship_from?.phone}</div>
                        </div>
                    </div>

                    {/* Right: Payment Banner + Courier + Routing + QR + Barcode */}
                    <div className="col-span-7 flex flex-col justify-between">
                        <div className="bg-slate-900 text-white px-2.5 py-1.5 text-[11px] font-black">
                            {lbl.payment_mode === 'COD'
                                ? `COD: Collect ₹${Number(lbl.cod_amount || 0).toFixed(2)}`
                                : 'Prepaid: Do not collect cash'}
                        </div>
                        <div className="p-2 flex items-start justify-between gap-2">
                            <div className="space-y-1 min-w-0">
                                <div className="text-sm font-black text-slate-900 truncate">{lbl.courier_name}</div>
                                <span className="inline-block bg-slate-900 text-white px-1.5 py-0.5 text-[9px] font-bold uppercase">
                                    Pickup
                                </span>
                                <div className="pt-0.5">
                                    <div className="text-[8px] text-slate-500 uppercase font-semibold">Destination Code</div>
                                    <div className="text-sm font-black font-mono leading-none">{lbl.ship_to?.pincode || '------'}</div>
                                </div>
                                <div>
                                    <div className="text-[8px] text-slate-500 uppercase font-semibold">Return / Wt</div>
                                    <div className="text-[9px] font-bold font-mono">{lbl.ship_from?.pincode || '452001'} • {lbl.billable_weight_kg} kg</div>
                                </div>
                            </div>
                            <QrMatrixSvg seed={`${lbl.awb_number || lbl.sub_order_number}|${lbl.ship_to?.pincode || ''}`} size={66} />
                        </div>
                        <div className="px-2 pb-2 pt-0.5 text-center space-y-0.5">
                            <div className="font-mono font-bold text-[11px] tracking-wide">
                                {lbl.awb_number || lbl.sub_order_number}
                            </div>
                            <AwbBarcodeSvg code={lbl.awb_number || lbl.sub_order_number} height={32} />
                        </div>
                    </div>
                </div>

                {/* MIDDLE: PRODUCT DETAILS */}
                <div className="border-b-2 border-slate-900 p-2 space-y-1">
                    <div className="font-bold text-[10px]">Product Details</div>
                    <table className="w-full text-[9px] border-collapse">
                        <thead>
                            <tr className="text-left text-slate-600">
                                <th className="py-0.5 pr-1 font-bold">SKU</th>
                                <th className="py-0.5 pr-1 font-bold">Size / Var</th>
                                <th className="py-0.5 pr-1 font-bold text-center">Qty</th>
                                <th className="py-0.5 font-bold text-right">Order No.</th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((it, idx) => (
                                <tr key={idx} className="border-t border-slate-200">
                                    <td className="py-0.5 pr-1 font-mono font-semibold">{it.sku}</td>
                                    <td className="py-0.5 pr-1">{it.variant_label || 'Free Size'}</td>
                                    <td className="py-0.5 pr-1 text-center font-bold">{it.quantity}</td>
                                    <td className="py-0.5 font-mono text-right">{lbl.sub_order_number}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {/* BOTTOM: BILL OF SUPPLY / COMMERCIAL INVOICE */}
                <div className={compact ? 'p-1.5 space-y-1 text-[9px]' : 'p-2 space-y-1.5 text-[9.5px]'}>
                    <div className="flex items-center justify-between border-b border-slate-400 pb-0.5">
                        <span className="font-black text-[10px] uppercase mx-auto">BILL OF SUPPLY / COMMERCIAL INVOICE</span>
                        <span className="text-[8.5px] font-semibold text-slate-600 shrink-0">Original For Recipient</span>
                    </div>

                    <div className="grid grid-cols-2 gap-2 border-b border-slate-300 pb-1 text-[8.5px]">
                        <div>
                            <div className="font-bold uppercase">BILL TO / SHIP TO</div>
                            <div>{lbl.ship_to?.name} - {lbl.ship_to?.address_line_1}, {lbl.ship_to?.city}, {lbl.ship_to?.state}, {lbl.ship_to?.pincode}</div>
                            <div className="font-semibold">Place of Supply: {lbl.ship_to?.state || 'India'}</div>
                        </div>
                        <div className="space-y-0.5">
                            <div><strong>Sold by:</strong> {lbl.ship_from?.seller_name || lbl.ship_from?.name}</div>
                            <div>{lbl.ship_from?.name}, {lbl.ship_from?.address}, {lbl.ship_from?.pincode}</div>
                            {lbl.ship_from?.gstin && <div className="font-bold">GSTIN / Enrolment - {lbl.ship_from.gstin}</div>}
                            <div className="grid grid-cols-2 gap-x-2 pt-0.5 text-[8px]">
                                <div><strong>Order No:</strong> {lbl.order_number || lbl.sub_order_number}</div>
                                <div><strong>Invoice No:</strong> {lbl.invoice_number || lbl.sub_order_number}</div>
                                <div><strong>Order Date:</strong> {lbl.order_date || '—'}</div>
                                <div><strong>Invoice Date:</strong> {lbl.invoice_date || lbl.order_date || '—'}</div>
                            </div>
                        </div>
                    </div>

                    <table className="w-full text-[8.5px] border-collapse">
                        <thead>
                            <tr className="border-b border-slate-400 text-left">
                                <th className="py-0.5 pr-1 font-bold">Description (HSN)</th>
                                <th className="py-0.5 pr-1 font-bold text-center">Qty</th>
                                <th className="py-0.5 pr-1 font-bold text-right">Rate</th>
                                <th className="py-0.5 font-bold text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((it, idx) => (
                                <tr key={idx} className="border-b border-slate-100">
                                    <td className="py-0.5 pr-1">{it.name} <span className="font-mono text-slate-500">[{it.hsn_code || '4420'}]</span></td>
                                    <td className="py-0.5 pr-1 text-center font-semibold">{it.quantity}</td>
                                    <td className="py-0.5 pr-1 text-right">Rs.{Number(it.unit_price || 0).toFixed(2)}</td>
                                    <td className="py-0.5 text-right font-semibold">Rs.{Number(it.line_total || 0).toFixed(2)}</td>
                                </tr>
                            ))}
                            <tr className="border-b border-slate-300 text-slate-600">
                                <td className="py-0.5 pr-1">Shipping &amp; Discount Adjustment</td>
                                <td className="py-0.5 pr-1 text-center">—</td>
                                <td className="py-0.5 pr-1 text-right">-Rs.{Number(lbl.discount_amount || 0).toFixed(2)}</td>
                                <td className="py-0.5 text-right">+Rs.{Number(lbl.shipping_amount || 0).toFixed(2)}</td>
                            </tr>
                            <tr className="font-black text-[9.5px]">
                                <td className="pt-1" colSpan={3}>Total</td>
                                <td className="pt-1 text-right">Rs.{Number(lbl.grand_total || 0).toFixed(2)}</td>
                            </tr>
                        </tbody>
                    </table>

                    <div className="border-t border-slate-300 pt-1 text-[7.5px] text-slate-600 leading-snug">
                        This is a computer generated invoice and does not require signature. Includes platform shipping &amp; applicable discounts.
                    </div>
                </div>
            </div>
        </div>
    );
}

const VALID_VENDOR_TABS = new Set(MENU.map(([key]) => key));

function resolveVendorTabFromLocation(pathname, search = '') {
    const rawSegment = String(pathname || '')
        .replace(/^\/vendor\/?/, '')
        .split('/')[0]
        .trim()
        .replace(/-/g, '_');
    if (rawSegment === 'dashboard') {
        return 'overview';
    }
    if (rawSegment && VALID_VENDOR_TABS.has(rawSegment)) {
        return rawSegment;
    }

    const queryTab = new URLSearchParams(search || '').get('tab')?.trim().replace(/-/g, '_');
    if (queryTab === 'dashboard') {
        return 'overview';
    }
    if (queryTab && VALID_VENDOR_TABS.has(queryTab)) {
        return queryTab;
    }

    return 'overview';
}

export default function VendorDashboard() {
    const navigate = useNavigate();
    const location = useLocation();
    const { user, loading: authLoading, platform, refreshMe, logout, notify } = useAuth();
    const [tab, setTabState] = useState(() => resolveVendorTabFromLocation(location.pathname, location.search));
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    const setTab = (nextKey, replace = false) => {
        if (nextKey === 'edit_product') {
            setTabState('edit_product');
            return;
        }
        const safeKey = VALID_VENDOR_TABS.has(nextKey) ? nextKey : 'overview';
        setTabState(safeKey);
        const targetPath = safeKey === 'overview' ? '/vendor' : `/vendor/${safeKey}`;
        if (location.pathname !== targetPath || location.search) {
            navigate(targetPath, { replace });
        }
    };

    useEffect(() => {
        const resolved = resolveVendorTabFromLocation(location.pathname, location.search);
        setTabState((prev) => (prev === 'edit_product' && resolved === 'products' ? prev : (prev === resolved ? prev : resolved)));
    }, [location.pathname, location.search]);

    useEffect(() => {
        const matched = MENU.find(([k]) => k === tab);
        const label = tab === 'edit_product' ? 'Edit Product' : (matched?.[1] || 'Atelier Overview');
        applySeoMeta({
            title: `${label} — Vendor Studio | RIYANSH LIVING`,
            description: `Manage ${label.toLowerCase()} for your artisan workshop on RIYANSH LIVING Vendor Studio.`,
            keywords: `${label}, vendor studio, artisan seller portal, Riyansh Living`,
            canonicalPath: tab === 'overview' ? '/vendor' : `/vendor/${tab === 'edit_product' ? 'products' : tab}`,
            noindex: true,
        });
    }, [tab]);
    const [overview, setOverview] = useState(null);
    const [overviewLive, setOverviewLive] = useState(true);

    const refreshOverviewLive = async () => {
        try {
            const { data } = await api.get('/vendor/dashboard');
            setOverview(data);
        } catch {
            // handled
        }
    };

    useEffect(() => {
        if (tab !== 'overview' || !overviewLive) return undefined;
        const id = setInterval(refreshOverviewLive, 15000);
        return () => clearInterval(id);
    }, [tab, overviewLive]);
    const [categories, setCategories] = useState([]);
    const [categoryTree, setCategoryTree] = useState([]);
    const [customers, setCustomers] = useState([]);
    const [report, setReport] = useState(null);
    const [payoutData, setPayoutData] = useState(null);
    const [payoutForm, setPayoutForm] = useState({ amount: '', payout_method: 'bank_transfer', vendor_notes: '' });
    const [notifications, setNotifications] = useState([]);
    const [events, setEvents] = useState([]);
    const [eventProducts, setEventProducts] = useState([]);
    const [eventSelections, setEventSelections] = useState({});
    const [savingEventId, setSavingEventId] = useState(null);
    const [kycDocs, setKycDocs] = useState([]);
    const [tickets, setTickets] = useState([]);
    const [tableRefresh, setTableRefresh] = useState(0);
    const [orderStatusFilter, setOrderStatusFilter] = useState('');
    const [selectedProdIds, setSelectedProdIds] = useState([]);
    const [selectedOrderIds, setSelectedOrderIds] = useState([]);
    const [bulkActionBusy, setBulkActionBusy] = useState(false);
    const [verifyCode, setVerifyCode] = useState('');

    const [shopForm, setShopForm] = useState({ name: '', slug: '', tagline: '', description: '', city: '', state: '', pincode: '', contact_phone: '', contact_email: '' });
    const [settingsForm, setSettingsForm] = useState({ theme_key: 'earthy-craft', accent_color: '#2E4F3E', secondary_color: '#7A4B2A', announcement_text: '', return_policy: '', shipping_policy: '', about_story: '' });
    const [prodForm, setProdForm] = useState({
        category_id: '', name: '', brand_name: 'RIYANSH LIVING', country_of_origin: 'India', hsn_code: '', sku: '', short_description: '', description: '',
        meta_title: '', meta_description: '', meta_keywords: '',
        highlights_text: '', specs_text: '', video_title: '',
        regular_price: '', sale_price: '', prepaid_discount_amount: '', stock_quantity: '10', weight_grams: '500', length_cm: '25', breadth_cm: '20', height_cm: '12', shipping_info: 'Ships across India', courier_enabled: true, courier_note: '', estimated_dispatch_days: '3', return_days: '7', is_customizable: false, variants: [],
    });
    const [prodImages, setProdImages] = useState([]);
    const [prodImageUrls, setProdImageUrls] = useState([]);
    const [prodImageUrlDraft, setProdImageUrlDraft] = useState('');
    const [prodVideo, setProdVideo] = useState(null);
    const [editingProduct, setEditingProduct] = useState(null);
    const [addSeoTouched, setAddSeoTouched] = useState({ meta_title: false, meta_description: false, meta_keywords: false });
    const [editSeoTouched, setEditSeoTouched] = useState({ meta_title: false, meta_description: false, meta_keywords: false });
    const [editImages, setEditImages] = useState([]);
    const [editVideo, setEditVideo] = useState(null);
    const [bulkCatId, setBulkCatId] = useState('');
    const [bulkCsvFile, setBulkCsvFile] = useState(null);
    const [bulkQcResult, setBulkQcResult] = useState(null);
    const [bulkUploading, setBulkUploading] = useState(false);
    const [catSearch, setCatSearch] = useState('');
    const [selectedParentCatId, setSelectedParentCatId] = useState('');
    const [selectedSubCatId, setSelectedSubCatId] = useState('');
    const [frontImageModalMode, setFrontImageModalMode] = useState(null);
    const [frontModalTab, setFrontModalTab] = useState('files');
    const [stagedFrontFiles, setStagedFrontFiles] = useState([]);
    const [stagedImageLinksText, setStagedImageLinksText] = useState('');
    const [stagingBusy, setStagingBusy] = useState(false);
    const [stagedMediaLibrary, setStagedMediaLibrary] = useState([]);
    const [copiedUrl, setCopiedUrl] = useState('');
    const [singleStep, setSingleStep] = useState('pick');
    const catSearchInputRef = useRef(null);
    const [kycFile, setKycFile] = useState(null);
    const [kycType, setKycType] = useState('PAN Card');
    const [ticketForm, setTicketForm] = useState({ subject: '', message: '' });
    const [shipTarget, setShipTarget] = useState(null);
    const [shipForm, setShipForm] = useState({
        courier_name: 'Delhivery',
        tracking_number: '',
        tracking_url: '',
        status: 'packed',
        estimated_delivery_at: '',
        location: 'Indore Hub',
        notes: '',
    });
    const [labelOrder, setLabelOrder] = useState(null);
    const [labelData, setLabelData] = useState(null);
    const [labelLoading, setLabelLoading] = useState(false);
    const [bulkLabels, setBulkLabels] = useState([]);
    const [bulkLabelBusy, setBulkLabelBusy] = useState(false);
    const [vendorProfileForm, setVendorProfileForm] = useState({
        full_name: '', business_name: '', business_address: '', city: '', state: '', pincode: '',
        gstin: '', pan_number: '', bank_account_name: '', bank_account_number: '', bank_ifsc: '', upi_id: '',
    });
    const [vendorPwdForm, setVendorPwdForm] = useState({ current_password: '', password: '', password_confirmation: '' });
    const [vendorDeleteForm, setVendorDeleteForm] = useState({ current_password: '', reason: '' });
    const [vendorDeletingAccount, setVendorDeletingAccount] = useState(false);

    const openVendorShippingLabel = async (orderRow) => {
        setLabelOrder(orderRow);
        setLabelData(null);
        setLabelLoading(true);
        try {
            const { data } = await api.get(`/vendor/orders/${orderRow.id}/shipping-label`);
            setLabelData(data.label || null);
        } catch (err) {
            notify(err.response?.data?.message || 'Could not load official shipping label.', 'error');
        } finally {
            setLabelLoading(false);
        }
    };

    const openVendorBulkShippingLabels = async () => {
        if (selectedOrderIds.length === 0) return;
        setBulkLabelBusy(true);
        try {
            const { data } = await api.post('/vendor/orders/bulk-shipping-labels', {
                vendor_order_ids: selectedOrderIds,
            });
            setBulkLabels(data.labels || []);
        } catch (err) {
            notify(err.response?.data?.message || 'Could not load bulk shipping labels.', 'error');
        } finally {
            setBulkLabelBusy(false);
        }
    };

    const triggerPdfBlobDownload = (blobData, filename) => {
        const blob = new Blob([blobData], { type: 'application/pdf' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    };

    const downloadSingleLabelPdf = async (vendorOrderId, subOrderNo) => {
        try {
            const res = await api.get(`/vendor/orders/${vendorOrderId}/shipping-label`, {
                params: { format: 'pdf' },
                responseType: 'blob',
            });
            triggerPdfBlobDownload(res.data, `label-${subOrderNo || vendorOrderId}.pdf`);
            notify('4×6 Shipping Label PDF downloaded!');
        } catch (err) {
            notify(err.response?.data?.message || 'Could not download shipping label PDF.', 'error');
        }
    };

    const downloadVendorBulkLabelsPdf = async (ids = selectedOrderIds) => {
        if (!ids || ids.length === 0) return;
        setBulkLabelBusy(true);
        try {
            const res = await api.post(
                '/vendor/orders/bulk-shipping-labels-pdf',
                { vendor_order_ids: ids },
                { responseType: 'blob' },
            );
            triggerPdfBlobDownload(res.data, `shipping-labels-bulk-${ids.length}.pdf`);
            notify(`Downloaded multi-page PDF (${ids.length} label${ids.length > 1 ? 's' : ''})!`);
        } catch (err) {
            notify(err.response?.data?.message || 'Bulk label PDF download failed.', 'error');
        } finally {
            setBulkLabelBusy(false);
        }
    };

    const printLabelElement = (elementId, docTitle) => {
        const sheet = document.getElementById(elementId);
        if (!sheet) {
            window.print();
            return;
        }
        const win = window.open('', '_blank', 'width=560,height=800');
        if (!win) {
            window.print();
            return;
        }
        win.document.write(`<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8" />
<title>${docTitle}</title>
<style>
  @page { size: 4in 6in; margin: 0.08in; }
  * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; color: #111827; }
  html, body { margin: 0; padding: 0; background: #fff; }
  .label-page { width: 3.84in; height: 5.84in; overflow: hidden; margin: 0 auto; page-break-after: always; break-after: page; position: relative; }
  .label-page:last-child { page-break-after: auto; break-after: auto; }
  .label-wrap { width: 100%; border: 2px solid #111827; background: #fff; font-size: 9.5px; line-height: 1.2; }
  .font-mono { font-family: "Courier New", Courier, monospace; }
  table { width: 100%; border-collapse: collapse; }
  th, td { padding: 2px 3px; font-size: 8.5px; text-align: left; }
  .text-right { text-align: right; }
  .text-center { text-align: center; }
  .flex { display: flex; }
  .flex-col { flex-direction: column; }
  .justify-between { justify-content: space-between; }
  .items-start { align-items: flex-start; }
  .items-center { align-items: center; }
  .grid { display: grid; }
  .grid-cols-12 { grid-template-columns: repeat(12, minmax(0, 1fr)); }
  .grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .col-span-5 { grid-column: span 5 / span 5; }
  .col-span-7 { grid-column: span 7 / span 7; }
  .gap-2 { gap: 6px; }
  .gap-x-2 { column-gap: 6px; }
  .p-2, .p-1\\.5 { padding: 5px; }
  .px-2, .px-2\\.5 { padding-left: 6px; padding-right: 6px; }
  .py-1\\.5, .py-0\\.5 { padding-top: 3px; padding-bottom: 3px; }
  .pb-1, .pb-0\\.5, .pb-2 { padding-bottom: 4px; }
  .pt-1, .pt-0\\.5 { padding-top: 3px; }
  .pr-1 { padding-right: 4px; }
  .border-b, .border-b-2 { border-bottom: 1.5px solid #111827; }
  .border-t { border-top: 1px solid #cbd5e1; }
  .border-r, .border-r-2 { border-right: 1.5px solid #111827; }
  .bg-slate-900 { background: #111827; color: #ffffff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .bg-slate-900 * { color: #ffffff; }
  .font-bold, .font-semibold, .font-black { font-weight: 700; }
  .uppercase { text-transform: uppercase; }
  .text-sm { font-size: 12px; }
  .leading-none { line-height: 1; }
  .space-y-0\\.5 > * + * { margin-top: 2px; }
  .space-y-1 > * + * { margin-top: 3px; }
  .mx-auto { margin-left: auto; margin-right: auto; }
  .inline-block { display: inline-block; }
  .break-words { word-break: break-word; }
</style>
</head>
<body>${sheet.innerHTML}
<script>
  (function () {
    document.querySelectorAll('.label-page').forEach(function (page) {
      var card = page.querySelector('.label-wrap');
      if (!card) return;
      var maxH = page.clientHeight;
      var realH = card.scrollHeight;
      if (realH > maxH && maxH > 0) {
        var ratio = Math.max(0.32, (maxH - 2) / realH);
        card.style.transformOrigin = 'top left';
        card.style.transform = 'scale(' + ratio + ')';
        card.style.width = (100 / ratio) + '%';
      }
    });
  })();
</script>
</body>
</html>`);
        win.document.close();
        win.focus();
        setTimeout(() => {
            win.print();
        }, 250);
    };

    const handlePrintRealLabel = () => {
        const sheet = document.getElementById('vendor-real-label-sheet');
        if (!sheet) {
            window.print();
            return;
        }
        const wrapper = document.createElement('div');
        wrapper.appendChild(sheet.cloneNode(true));
        wrapper.id = 'vendor-single-print-tmp';
        wrapper.style.display = 'none';
        document.body.appendChild(wrapper);
        printLabelElement('vendor-single-print-tmp', `Shipping Label — ${labelData?.sub_order_number || labelOrder?.sub_order_number || 'Order'}`);
        wrapper.remove();
    };

    const loadOverview = async () => {
        try {
            const ovRes = await api.get('/vendor/dashboard');
            setOverview(ovRes.data);
            if (ovRes.data.vendor) {
                const v = ovRes.data.vendor;
                setVendorProfileForm({
                    full_name: v.full_name || '',
                    business_name: v.business_name || '',
                    business_address: v.business_address || '',
                    city: v.city || '',
                    state: v.state || '',
                    pincode: v.pincode || '',
                    gstin: v.gstin || '',
                    pan_number: v.pan_number || '',
                    bank_account_name: v.bank_account_name || '',
                    bank_account_number: v.bank_account_number || '',
                    bank_ifsc: v.bank_ifsc || '',
                    upi_id: v.upi_id || '',
                });
            }
            if (ovRes.data.shop) {
                const s = ovRes.data.shop;
                setShopForm({
                    name: s.name || '', slug: s.slug || '', tagline: s.tagline || '', description: s.description || '',
                    city: s.city || '', state: s.state || '', pincode: s.pincode || '', contact_phone: s.contact_phone || '', contact_email: s.contact_email || '',
                    meta_title: s.meta_title || '', meta_description: s.meta_description || '', meta_keywords: s.meta_keywords || '', og_image: s.og_image || '',
                });
                if (s.settings) {
                    setSettingsForm({
                        theme_key: s.settings.theme_key || 'earthy-craft',
                        accent_color: s.settings.accent_color || '#2E4F3E',
                        secondary_color: s.settings.secondary_color || '#7A4B2A',
                        announcement_text: s.settings.announcement_text || '',
                        return_policy: s.settings.return_policy || '',
                        shipping_policy: s.settings.shipping_policy || '',
                        about_story: s.settings.about_story || '',
                    });
                }
            }
        } catch {
            // handled per section
        }
    };

    const loadEvents = async () => {
        try {
            const res = await api.get('/vendor/events');
            const evList = res.data.events || [];
            setEvents(evList);
            setEventProducts(res.data.products || []);
            const selMap = {};
            evList.forEach((ev) => {
                selMap[ev.id] = ev.my_product_ids || [];
            });
            setEventSelections(selMap);
        } catch {
            // skipped if vendor not yet approved
        }
    };

    const loadTabResources = async (activeTab) => {
        try {
            if (activeTab === 'notifications') {
                const res = await api.get('/vendor/notifications');
                setNotifications(res.data.notifications || []);
            } else if (activeTab === 'events') {
                await loadEvents();
            } else if (activeTab === 'kyc') {
                const res = await api.get('/vendor/kyc');
                setKycDocs(res.data.documents || []);
            } else if (activeTab === 'support') {
                const res = await api.get('/vendor/support');
                setTickets(res.data.tickets || []);
            } else if (['categories', 'add_product', 'edit_product', 'bulk_upload', 'products'].includes(activeTab)) {
                if (categories.length === 0) {
                    const catRes = await api.get('/vendor/categories');
                    const cats = catRes.data.categories || [];
                    const tree = catRes.data.tree || [];
                    setCategories(cats);
                    setCategoryTree(tree);
                    if (tree[0] && !selectedParentCatId) {
                        setSelectedParentCatId(String(tree[0].id));
                        if (tree[0].children?.[0]) {
                            setSelectedSubCatId(String(tree[0].children[0].id));
                        }
                    }
                    if (!prodForm.category_id && cats[0]) {
                        const firstLeaf = tree[0]?.children?.[0]?.children?.[0] || tree[0]?.children?.[0] || cats[0];
                        setProdForm((p) => ({ ...p, category_id: String(firstLeaf.id) }));
                        setBulkCatId(String(firstLeaf.id));
                    }
                }
                if (['add_product', 'bulk_upload'].includes(activeTab)) {
                    const stagedRes = await api.get('/vendor/products/staged-images');
                    setStagedMediaLibrary(stagedRes.data?.images || []);
                }
            } else if (activeTab === 'customers') {
                const res = await api.get('/vendor/customers');
                setCustomers(res.data.customers || []);
            } else if (activeTab === 'reports') {
                const [repRes, payRes] = await Promise.all([
                    api.get('/vendor/reports/sales'),
                    api.get('/vendor/payouts'),
                ]);
                setReport(repRes.data);
                setPayoutData(payRes.data);
            }
        } catch {
            // handled per section
        }
    };

    const loadAll = () => {
        setTableRefresh((prev) => prev + 1);
        loadOverview();
        loadTabResources(tab);
    };

    useEffect(() => {
        if (user?.primary_role === 'vendor') {
            loadOverview();
            loadEvents();
        }
    }, [user?.id]);

    useEffect(() => {
        if (user?.primary_role === 'vendor') {
            loadTabResources(tab);
        }
    }, [user?.id, tab]);

    if (authLoading) {
        return (
            <div className="min-h-screen bg-[#FCF9F8] flex items-center justify-center px-4 py-16">
                <div className="text-sm font-medium text-[#424844]">Loading Vendor Operational Studio...</div>
            </div>
        );
    }

    if (!user || user.primary_role !== 'vendor') {
        return (
            <div className="min-h-screen bg-[#FCF9F8] flex items-center justify-center px-4 py-16">
                <div className="artisanal-card max-w-md w-full rounded-xl p-8 text-center space-y-4">
                    <div className="w-12 h-12 mx-auto rounded-lg bg-[#10271D] text-white flex items-center justify-center font-serif font-bold text-lg">R</div>
                    <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">Atelier &amp; Vendor Portal</div>
                    <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">Vendor Operational Studio</h1>
                    <p className="text-sm text-[#424844]">Sign in with a verified Vendor account to manage your handcrafted catalogue, 4×6 courier label dispatches, and Bank Transfer payouts.</p>
                    <div className="flex flex-col sm:flex-row gap-2.5 justify-center pt-2">
                        <Link to="/login" className="rounded bg-[#10271D] text-white px-7 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]">
                            Sign In to Studio
                        </Link>
                        <Link to="/" className="rounded border border-[#E9DFD0] bg-white text-[#424844] px-5 py-2.5 text-xs font-semibold hover:bg-[#F6F3F2]">
                            Back to Marketplace
                        </Link>
                    </div>
                </div>
            </div>
        );
    }

    const vendor = overview?.vendor;
    const stats = overview?.stats || {};

    const handleVerifyContact = async (e) => {
        e.preventDefault();
        try {
            await api.post('/auth/verify-contact', { code: verifyCode });
            notify('Contact verified successfully!');
            await refreshMe();
            loadAll();
        } catch (err) {
            notify(err.response?.data?.message || 'Verification failed', 'error');
        }
    };

    const handleSaveShop = async (e) => {
        e.preventDefault();
        try {
            await api.post('/vendor/shop', shopForm);
            notify('Shop profile updated!');
            loadAll();
        } catch (err) {
            notify(err.response?.data?.message || 'Update failed', 'error');
        }
    };

    const handleSaveSettings = async (e) => {
        e.preventDefault();
        try {
            await api.put('/vendor/shop/settings', settingsForm);
            notify('Shop customization saved!');
            loadAll();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to save theme', 'error');
        }
    };

    const renderWebsitePricePreview = (form) => {
        const mrp = Number(form.regular_price || 0);
        if (!Number.isFinite(mrp) || mrp <= 0) return null;
        const sale = Number(form.sale_price || 0);
        const hasSale = form.sale_price !== '' && form.sale_price !== null && form.sale_price !== undefined;
        const platformSale = hasSale && sale > 0 && sale < mrp ? sale : mrp;
        const customPlat = form.platform_price !== undefined && form.platform_price !== null && form.platform_price !== '' ? Number(form.platform_price) : null;
        const breakdown = calcPlatformDeductionBreakdown(platformSale, platform, customPlat);
        const exceedsMrp = hasSale && sale >= mrp;
        const insufficientSale = breakdown.deduction >= platformSale;
        const hasError = exceedsMrp || insufficientSale;
        const fixedRetDed = Number(platform?.return_fixed_payout_deduction ?? 157);
        return (
            <div className={`sm:col-span-2 rounded-xl border px-4 py-2.5 flex flex-col gap-1 text-xs ${
                hasError ? 'bg-rose-50 border-rose-300' : 'bg-emerald-50/90 border-emerald-200'
            }`}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className={`font-semibold ${hasError ? 'text-rose-900' : 'text-emerald-900'}`}>
                        Platform Sale Price: <strong className="text-sm">{formatINR(platformSale)}</strong>{' '}
                        <span className="text-xs opacity-80">(MRP: {formatINR(mrp)})</span>
                    </span>
                    <span className={`font-bold ${hasError ? 'text-rose-800' : 'text-emerald-800'}`}>
                        Bank Transfer Amount: {formatINR(breakdown.bankTransfer)}
                    </span>
                </div>
                {exceedsMrp ? (
                    <div className="text-[11px] font-semibold text-rose-700">
                        Sale price ({formatINR(sale)}) must be strictly less than MRP ({formatINR(mrp)}). Increase MRP or reduce Sale Price.
                    </div>
                ) : insufficientSale ? (
                    <div className="text-[11px] font-semibold text-rose-700">
                        Platform Sale Price ({formatINR(platformSale)}) must be greater than Commission + Shipping deduction ({formatINR(breakdown.deduction)}) so Bank Transfer Amount is positive.
                    </div>
                ) : (
                    <div className="text-[11px] text-amber-800 font-medium">
                        Deductions: Commission {formatINR(breakdown.commission)} + Shipping {formatINR(breakdown.shipping)} = <strong>-{formatINR(breakdown.deduction)}</strong> (Bank Transfer: <strong>{formatINR(breakdown.bankTransfer)}</strong>) • Customer return after dispatch deducts fixed <strong>{formatINR(fixedRetDed)}</strong>.
                    </div>
                )}
            </div>
        );
    };

    const maxWeightKg = Math.max(0.5, Number(platform?.max_vendor_product_weight_kg ?? 6));
    const maxWeightGrams = Math.round(maxWeightKg * 1000);

    const validateProductFields = (form) => {
        if (!form.category_id) return 'Please select a product category.';
        if (String(form.name || '').trim().length < 3) return 'Product title must be at least 3 characters.';
        const mrp = Number(form.regular_price);
        if (!Number.isFinite(mrp) || mrp < 1) return 'Regular MRP must be at least ₹1.';
        let platformSale = mrp;
        if (form.sale_price !== '' && form.sale_price !== null && form.sale_price !== undefined) {
            const sale = Number(form.sale_price);
            if (!Number.isFinite(sale) || sale <= 0) return 'Sale price must be greater than ₹0.';
            if (sale >= mrp) return 'Sale price must be strictly less than Regular MRP.';
            platformSale = sale;
        }
        const breakdown = calcPlatformDeductionBreakdown(platformSale, platform, form.platform_price);
        if (breakdown.deduction >= platformSale) {
            return `Platform Sale Price (${formatINR(platformSale)}) must be greater than Commission & Shipping deductions (${formatINR(breakdown.deduction)}) so Bank Transfer Amount is positive.`;
        }
        if (form.prepaid_discount_amount !== '' && form.prepaid_discount_amount !== null && form.prepaid_discount_amount !== undefined) {
            const pp = Number(form.prepaid_discount_amount);
            const sellingBase = (form.sale_price !== '' && form.sale_price !== null && Number(form.sale_price) > 0)
                ? Number(form.sale_price)
                : mrp;
            if (!Number.isFinite(pp) || pp < 0) return 'Online payment fixed discount (₹) must be ₹0 or greater.';
            if (pp > 0 && pp >= sellingBase) return 'Online payment fixed discount (₹) must be less than the product selling price.';
        }
        const stock = Number(form.stock_quantity);
        if (!Number.isInteger(stock) || stock < 0) return 'Stock quantity must be 0 or greater.';
        const weight = Number(form.weight_grams);
        if (!Number.isFinite(weight) || weight < 50) return 'Product weight must be at least 50 grams.';
        if (weight > maxWeightGrams) return `Product weight cannot exceed ${maxWeightKg} kg (${maxWeightGrams}g).`;
        for (const [k, lbl] of [['length_cm', 'Length'], ['breadth_cm', 'Breadth'], ['height_cm', 'Height']]) {
            const dim = Number(form[k]);
            if (!Number.isFinite(dim) || dim < 1) return `Package ${lbl} (cm) must be at least 1 cm.`;
        }
        const dispatch = Number(form.estimated_dispatch_days || 3);
        if (!Number.isInteger(dispatch) || dispatch < 1 || dispatch > 30) return 'Dispatch ready days must be between 1 and 30.';
        return null;
    };

    const handleAddProduct = async (e) => {
        e.preventDefault();
        const errMsg = validateProductFields(prodForm);
        if (errMsg) {
            notify(errMsg, 'error');
            return;
        }
        const fd = new FormData();
        Object.entries(prodForm).forEach(([k, v]) => {
            if (k === 'highlights_text' || k === 'specs_text' || k === 'variants') return;
            if (v !== '' && v !== null) {
                fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v);
            }
        });
        (prodForm.variants || []).filter((v) => String(v.name || '').trim()).forEach((v, i) => {
            fd.append(`variants[${i}][name]`, String(v.name).trim());
            if (v.sku_suffix) fd.append(`variants[${i}][sku_suffix]`, String(v.sku_suffix).trim());
            fd.append(`variants[${i}][price_adjustment]`, String(Number(v.price_adjustment || 0)));
            fd.append(`variants[${i}][stock_quantity]`, String(Math.max(0, Number(v.stock_quantity ?? prodForm.stock_quantity ?? 0))));
            fd.append(`variants[${i}][is_active]`, v.is_active === false ? '0' : '1');
        });
        if (prodForm.highlights_text.trim()) {
            prodForm.highlights_text.split('\n').map((s) => s.trim()).filter(Boolean).forEach((line, i) => {
                fd.append(`highlights[${i}]`, line);
            });
        }
        if (prodForm.specs_text.trim()) {
            prodForm.specs_text.split('\n').map((s) => s.trim()).filter((s) => s.includes(':')).forEach((line) => {
                const [key, ...rest] = line.split(':');
                if (key.trim() && rest.join(':').trim()) {
                    fd.append(`specifications[${key.trim()}]`, rest.join(':').trim());
                }
            });
        }
        Array.from(prodImages).forEach((f) => fd.append('images[]', f));
        prodImageUrls.filter((u) => String(u || '').trim()).forEach((u) => fd.append('image_urls[]', String(u).trim()));
        if (prodVideo) fd.append('video', prodVideo);
        try {
            const { data } = await api.post('/vendor/products', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
            notify(data.message || 'QC passed! Product is now live in the marketplace.');
            setProdForm({ ...prodForm, name: '', sku: '', short_description: '', description: '', meta_title: '', meta_description: '', meta_keywords: '', highlights_text: '', specs_text: '', video_title: '', regular_price: '', sale_price: '', prepaid_discount_amount: '', variants: [] });
            setAddSeoTouched({ meta_title: false, meta_description: false, meta_keywords: false });
            setProdImages([]);
            setProdImageUrls([]);
            setProdImageUrlDraft('');
            setProdVideo(null);
            setSingleStep('pick');
            setTab('products');
            loadAll();
        } catch (err) {
            notify(err.response?.data?.message || 'Could not add product', 'error');
        }
    };

    const startEditProduct = (p) => {
        const dims = p.dimensions || {};
        setEditSeoTouched({
            meta_title: Boolean(p.meta_title),
            meta_description: Boolean(p.meta_description),
            meta_keywords: Boolean(p.meta_keywords),
        });
        const catObj = categories.find((c) => String(c.id) === String(p.category_id || ''));
        const autoSeo = generateProductSeoFromFields({
            name: p.name || '',
            short_description: p.short_description || '',
            brand_name: p.brand_name || 'RIYANSH LIVING',
            category_name: catObj?.name || p.category?.name || '',
        });
        setEditingProduct({
            id: p.id,
            existingImages: p.images || [],
            category_id: String(p.category_id || ''),
            name: p.name || '',
            brand_name: p.brand_name || 'RIYANSH LIVING',
            country_of_origin: p.country_of_origin || 'India',
            hsn_code: p.hsn_code || '',
            sku: p.sku || '',
            client_sku: p.client_sku || p.sku || '',
            short_description: p.short_description || '',
            description: p.description || '',
            meta_title: p.meta_title || autoSeo.meta_title,
            meta_description: p.meta_description || autoSeo.meta_description,
            meta_keywords: p.meta_keywords || autoSeo.meta_keywords,
            highlights_text: Array.isArray(p.highlights) ? p.highlights.join('\n') : '',
            specs_text: p.specifications ? Object.entries(p.specifications).map(([k, v]) => `${k}: ${v}`).join('\n') : '',
            regular_price: String(p.regular_price ?? ''),
            sale_price: p.sale_price ? String(p.sale_price) : '',
            prepaid_discount_amount: p.prepaid_discount_amount !== null && p.prepaid_discount_amount !== undefined && Number(p.prepaid_discount_amount) > 0 ? String(p.prepaid_discount_amount) : '',
            platform_price: p.platform_price !== null && p.platform_price !== undefined ? String(p.platform_price) : '',
            stock_quantity: String(p.stock_quantity ?? 0),
            weight_grams: p.weight_grams ? String(p.weight_grams) : '',
            length_cm: dims.length_cm ? String(dims.length_cm) : '',
            breadth_cm: dims.breadth_cm ? String(dims.breadth_cm) : '',
            height_cm: dims.height_cm ? String(dims.height_cm) : '',
            shipping_info: p.shipping_info || 'Ships across India',
            estimated_dispatch_days: String(p.estimated_dispatch_days ?? 3),
            courier_enabled: p.courier_enabled ?? true,
            courier_note: p.courier_note || '',
            return_days: String(p.return_days ?? 7),
            status: p.status || 'pending_approval',
            variants: Array.isArray(p.variants)
                ? p.variants.map((v) => ({
                    id: v.id,
                    name: v.name || '',
                    sku_suffix: v.sku_suffix || '',
                    price_adjustment: String(v.price_adjustment ?? 0),
                    stock_quantity: String(v.stock_quantity ?? 0),
                    is_active: v.is_active !== false,
                }))
                : [],
        });
        setEditImages([]);
        setEditVideo(null);
        setTab('edit_product');
    };

    const handleUpdateProduct = async (e) => {
        e.preventDefault();
        if (!editingProduct) return;
        const errMsg = validateProductFields(editingProduct);
        if (errMsg) {
            notify(errMsg, 'error');
            return;
        }
        const fd = new FormData();
        ['category_id', 'name', 'brand_name', 'country_of_origin', 'hsn_code', 'client_sku', 'sku', 'short_description', 'description', 'meta_title', 'meta_description', 'meta_keywords', 'regular_price', 'sale_price', 'stock_quantity', 'weight_grams', 'length_cm', 'breadth_cm', 'height_cm', 'shipping_info', 'estimated_dispatch_days', 'courier_enabled', 'courier_note', 'return_days', 'status'].forEach((k) => {
            const val = editingProduct[k];
            if (val !== '' && val !== null && val !== undefined) {
                fd.append(k, typeof val === 'boolean' ? (val ? '1' : '0') : val);
            }
        });
        fd.append('prepaid_discount_amount', editingProduct.prepaid_discount_amount ?? '');
        fd.append('sync_variants', '1');
        (editingProduct.variants || []).filter((v) => String(v.name || '').trim()).forEach((v, i) => {
            if (v.id) fd.append(`variants[${i}][id]`, String(v.id));
            fd.append(`variants[${i}][name]`, String(v.name).trim());
            if (v.sku_suffix) fd.append(`variants[${i}][sku_suffix]`, String(v.sku_suffix).trim());
            fd.append(`variants[${i}][price_adjustment]`, String(Number(v.price_adjustment || 0)));
            fd.append(`variants[${i}][stock_quantity]`, String(Math.max(0, Number(v.stock_quantity ?? editingProduct.stock_quantity ?? 0))));
            fd.append(`variants[${i}][is_active]`, v.is_active === false ? '0' : '1');
        });
        if (editingProduct.highlights_text.trim()) {
            editingProduct.highlights_text.split('\n').map((s) => s.trim()).filter(Boolean).forEach((line, i) => {
                fd.append(`highlights[${i}]`, line);
            });
        }
        if (editingProduct.specs_text.trim()) {
            editingProduct.specs_text.split('\n').map((s) => s.trim()).filter((s) => s.includes(':')).forEach((line) => {
                const [key, ...rest] = line.split(':');
                if (key.trim() && rest.join(':').trim()) {
                    fd.append(`specifications[${key.trim()}]`, rest.join(':').trim());
                }
            });
        }
        Array.from(editImages).forEach((f) => fd.append('images[]', f));
        if (editVideo) fd.append('video', editVideo);
        try {
            await api.post(`/vendor/products/${editingProduct.id}`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
            notify('Product updated successfully!');
            setEditingProduct(null);
            setTab('products');
            loadAll();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to update product', 'error');
        }
    };

    const downloadQcErrorExcel = (filename, base64Content) => {
        if (!base64Content) return;
        const raw = window.atob(base64Content);
        const bytes = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) {
            bytes[i] = raw.charCodeAt(i);
        }
        const blob = new Blob([bytes], {
            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', filename || 'riyansh-qc-errors.xlsx');
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
    };

    const handleSelectExcelTemplate = (file) => {
        if (!file) {
            setBulkCsvFile(null);
            return;
        }
        const ext = String(file.name || '').split('.').pop()?.toLowerCase() || '';
        if (ext !== 'xlsx') {
            notify(`Invalid file "${file.name}". Only Excel (.xlsx) template files are allowed.`, 'error');
            return;
        }
        setBulkCsvFile(file);
        setBulkQcResult(null);
    };

    const handleBulkUpload = async (e, options = {}) => {
        if (e?.preventDefault) e.preventDefault();
        const qcOnly = Boolean(options?.qcOnly);
        if (!bulkCatId) {
            notify('Please select a target category.', 'error');
            return;
        }
        if (!bulkCsvFile) {
            notify('Please upload a filled Excel (.xlsx) template file to run QC Check and publish.', 'error');
            return;
        }
        const ext = String(bulkCsvFile.name || '').split('.').pop()?.toLowerCase() || '';
        if (ext !== 'xlsx') {
            notify('Only Excel (.xlsx) template files are allowed.', 'error');
            return;
        }
        setBulkUploading(true);
        setBulkQcResult(null);
        try {
            const fd = new FormData();
            fd.append('category_id', bulkCatId);
            fd.append('template_file', bulkCsvFile);
            if (qcOnly) fd.append('qc_only', '1');
            const res = await api.post('/vendor/products/bulk', fd, { headers: { 'Content-Type': 'multipart/form-data' } });

            if (qcOnly) {
                setBulkQcResult({
                    passed: true,
                    message: res.data?.message || 'QC Check passed! All rows are valid and ready to publish live.',
                    report: res.data?.qc_report || null,
                });
                notify(res.data?.message || 'QC Check passed! Click "Publish Live Now" to go live.');
                return;
            }

            notify(res.data?.message || 'QC Check passed! Products are now LIVE.');
            setBulkCsvFile(null);
            setBulkQcResult(null);
            setTab('products');
            loadAll();
        } catch (err) {
            const errData = err.response?.data;
            if (errData?.qc_report) {
                setBulkQcResult({
                    passed: false,
                    message: errData.message || 'QC Check found errors in your uploaded Excel template.',
                    report: errData.qc_report,
                    errorFileFilename: errData.error_file_filename || 'riyansh-qc-errors.xlsx',
                    errorXlsxBase64: errData.error_xlsx_base64 || '',
                });
                if (errData.error_xlsx_base64) {
                    downloadQcErrorExcel(errData.error_file_filename, errData.error_xlsx_base64);
                }
            }
            notify(errData?.message || 'QC Check failed — please review errors.', 'error');
        } finally {
            setBulkUploading(false);
        }
    };

    const downloadBulkTemplate = async (targetCatId = bulkCatId) => {
        try {
            const catQuery = targetCatId ? `?category_id=${targetCatId}` : '';
            const res = await api.get(`/vendor/products/bulk-template${catQuery}`, { responseType: 'blob' });
            const catObj = categories.find((c) => String(c.id) === String(targetCatId || ''));
            const slugPart = catObj?.slug || 'category';
            const url = window.URL.createObjectURL(
                new Blob([res.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
            );
            const link = document.createElement('a');
            link.href = url;
            link.setAttribute('download', `riyansh-${slugPart}-empty-template.xlsx`);
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(url);
        } catch {
            notify('Could not download Excel template', 'error');
        }
    };

    const handleDeleteProduct = async (id) => {
        await api.delete(`/vendor/products/${id}`);
        notify('Product deleted.');
        loadAll();
    };

    const handleOrderStatus = async (vendorOrderId, status) => {
        try {
            const { data } = await api.patch(`/vendor/orders/${vendorOrderId}/status`, { status });
            notify(data.message || `Order updated to ${status}`);
            loadAll();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to update order status.', 'error');
        }
    };

    const handleUploadKyc = async (e) => {
        e.preventDefault();
        if (!kycFile) return;
        const fd = new FormData();
        fd.append('document_type', kycType);
        fd.append('file', kycFile);
        try {
            await api.post('/vendor/kyc', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
            notify('KYC document uploaded securely.');
            setKycFile(null);
            loadAll();
        } catch {
            notify('Failed to upload KYC', 'error');
        }
    };

    const activeMenuLabel = MENU.find(([k]) => k === tab)?.[1] || 'Overview';

    const renderCategoryOptions = () =>
        categoryTree.length > 0
            ? categoryTree.map((parent) => (
                  <optgroup key={parent.id} label={parent.name}>
                      <option value={parent.id}>{parent.name} (Parent)</option>
                      {(parent.children || []).map((child) => (
                          <React.Fragment key={child.id}>
                              <option value={child.id}>↳ {child.name}</option>
                              {(child.children || []).map((grand) => (
                                  <option key={grand.id} value={grand.id}>↳↳ {grand.name}</option>
                              ))}
                          </React.Fragment>
                      ))}
                  </optgroup>
              ))
            : categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>);

    const DISALLOWED_IMAGE_RULES = [
        { title: 'Watermarked photo', desc: 'Keep shots logo-free', badge: 'NO MARK' },
        { title: '1st copy / replica', desc: 'Original craft only', badge: 'ORIGINAL' },
        { title: 'Price tag in frame', desc: 'Exclude ₹ labels', badge: 'NO PRICE' },
        { title: 'Pixelated / low-res', desc: 'Use clear HD photo', badge: 'HD ONLY' },
        { title: 'Upside-down angle', desc: 'Frame upright front', badge: 'UPRIGHT' },
        { title: 'Blurry / dark shot', desc: 'Natural daylight best', badge: 'SHARP' },
    ];

    const findCategoryTrail = (catId) => {
        const target = String(catId || '');
        if (!target) return [];
        for (const parent of categoryTree) {
            if (String(parent.id) === target) return [parent];
            for (const sub of parent.children || []) {
                if (String(sub.id) === target) return [parent, sub];
                for (const leaf of sub.children || []) {
                    if (String(leaf.id) === target) return [parent, sub, leaf];
                }
            }
        }
        const fallback = categories.find((c) => String(c.id) === target);
        return fallback ? [fallback] : [];
    };

    const selectCategoryForUpload = (catObj, mode) => {
        if (!catObj) return;
        const idStr = String(catObj.id);
        const trail = findCategoryTrail(idStr);
        if (trail[0]) setSelectedParentCatId(String(trail[0].id));
        if (trail[1]) setSelectedSubCatId(String(trail[1].id));
        else if (trail[0]?.children?.[0]) setSelectedSubCatId(String(trail[0].children[0].id));
        else setSelectedSubCatId('');

        if (mode === 'bulk') {
            setBulkCatId(idStr);
        } else {
            setProdForm((prev) => mergeAutoSeoFields({ ...prev, category_id: idStr }, addSeoTouched, categories));
        }
    };

    const parseStagedImageLinks = (rawText) =>
        String(rawText || '')
            .split(/[\n,|]+/)
            .map((line) => line.trim())
            .filter((u) => /^(https?:\/\/|\/storage\/)/i.test(u));

    const openFrontImageModal = (mode) => {
        const activeCatId = mode === 'bulk' ? bulkCatId : prodForm.category_id;
        if (!activeCatId) {
            notify('Please select a category first.', 'error');
            return;
        }
        setFrontModalTab('files');
        setFrontImageModalMode(mode);
    };

    const closeFrontImageModal = () => {
        stagedFrontFiles.forEach((item) => {
            if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
        });
        setStagedFrontFiles([]);
        setStagedImageLinksText('');
        setFrontImageModalMode(null);
    };

    const formatByteSize = (bytes) => {
        const b = Number(bytes || 0);
        if (!Number.isFinite(b) || b <= 0) return '0 KB';
        if (b >= 1024 * 1024) return `${(b / (1024 * 1024)).toFixed(1)} MB`;
        return `${Math.max(1, Math.round(b / 1024))} KB`;
    };

    const copyStagedUrl = async (url) => {
        if (!url) return;
        try {
            await navigator.clipboard.writeText(url);
            setCopiedUrl(url);
            notify('Temporary image URL copied to clipboard!');
            setTimeout(() => setCopiedUrl((cur) => (cur === url ? '' : cur)), 2000);
        } catch {
            notify('Copied link: ' + url);
        }
    };

    const handleDeleteStagedLibraryItem = async (id) => {
        if (!id) return;
        try {
            await api.delete(`/vendor/products/staged-images/${id}`);
            setStagedMediaLibrary((prev) => prev.filter((item) => item.id !== id));
            setStagedFrontFiles((prev) => prev.filter((item) => item.id !== id));
            notify('Unused temporary image deleted from storage.');
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to delete temporary image.', 'error');
        }
    };

    const handleAddFrontFiles = async (fileList) => {
        const picked = Array.from(fileList || []).filter((f) => f.type.startsWith('image/'));
        if (picked.length === 0) return;

        setStagingBusy(true);
        for (const file of picked) {
            const clientKey = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
            const previewUrl = URL.createObjectURL(file);
            setStagedFrontFiles((prev) => [
                ...prev,
                {
                    clientKey,
                    file,
                    name: file.name,
                    previewUrl,
                    status: 'uploading',
                    url: '',
                    id: null,
                    original_size_bytes: file.size || 0,
                    compressed_size_bytes: null,
                    storage_driver: 'public',
                    error: '',
                },
            ].slice(0, 50));

            const fd = new FormData();
            fd.append('image', file);
            try {
                const res = await api.post('/vendor/products/stage-image', fd, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                });
                const staged = res.data?.image || res.data?.images?.[0];
                if (staged) {
                    setStagedFrontFiles((prev) =>
                        prev.map((row) =>
                            row.clientKey === clientKey
                                ? {
                                      ...row,
                                      status: 'ready',
                                      id: staged.id,
                                      url: staged.url,
                                      compressed_size_bytes: staged.compressed_size_bytes,
                                      original_size_bytes: staged.original_size_bytes || row.original_size_bytes,
                                      storage_driver: staged.storage_driver || 'public',
                                  }
                                : row
                        )
                    );
                    setStagedMediaLibrary((prev) => [staged, ...prev.filter((m) => m.id !== staged.id)].slice(0, 60));
                }
            } catch (err) {
                const msg = err.response?.data?.message || 'Upload failed';
                setStagedFrontFiles((prev) =>
                    prev.map((row) =>
                        row.clientKey === clientKey ? { ...row, status: 'error', error: msg } : row
                    )
                );
            }
        }
        setStagingBusy(false);
    };

    const handleRemoveStagedFile = async (idx) => {
        const target = stagedFrontFiles[idx];
        if (target?.id) {
            await handleDeleteStagedLibraryItem(target.id);
        }
        setStagedFrontFiles((prev) => {
            const item = prev[idx];
            if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
            return prev.filter((_, i) => i !== idx);
        });
    };

    const handleFrontImagesConfirm = async () => {
        const mode = frontImageModalMode;
        const activeCatId = mode === 'bulk' ? bulkCatId : prodForm.category_id;
        const parsedUrls = parseStagedImageLinks(stagedImageLinksText);
        const alreadyStagedUrls = stagedFrontFiles
            .filter((item) => item.status === 'ready' && item.url)
            .map((item) => item.url);
        const pendingFiles = stagedFrontFiles.filter((item) => !item.url && item.file && item.status !== 'error');

        if (!activeCatId) {
            notify('Please select a category first.', 'error');
            return;
        }
        if (alreadyStagedUrls.length === 0 && pendingFiles.length === 0 && parsedUrls.length === 0) {
            notify('Add at least one front product image or image link.', 'error');
            return;
        }

        setStagingBusy(true);
        try {
            let extraUploadedUrls = [];
            for (const item of pendingFiles) {
                const fd = new FormData();
                fd.append('image', item.file);
                const stageRes = await api.post('/vendor/products/stage-image', fd, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                });
                const staged = stageRes.data?.image || stageRes.data?.images?.[0];
                if (staged?.url) extraUploadedUrls.push(staged.url);
            }

            const combinedUrls = Array.from(new Set([...alreadyStagedUrls, ...extraUploadedUrls, ...parsedUrls]));

            if (mode === 'bulk') {
                const tplRes = await api.post(
                    '/vendor/products/prefilled-template',
                    {
                        category_id: Number(activeCatId),
                        image_urls: combinedUrls,
                    },
                    { responseType: 'blob' }
                );
                const catObj = categories.find((c) => String(c.id) === String(activeCatId));
                const slugPart = catObj?.slug || 'category';
                const blobUrl = window.URL.createObjectURL(
                    new Blob([tplRes.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
                );
                const link = document.createElement('a');
                link.href = blobUrl;
                link.setAttribute('download', `riyansh-${slugPart}-prefilled-template.xlsx`);
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(blobUrl);

                setBulkCsvFile(null);
                notify(`Prefilled Excel (.xlsx) template downloaded for ${combinedUrls.length} product(s)! Fill details & upload above for QC Check.`);
                closeFrontImageModal();
            } else {
                setProdImageUrls((prev) => Array.from(new Set([...prev, ...combinedUrls])));
                setSingleStep('form');
                notify(`${combinedUrls.length} compressed front image(s) attached! Complete product details.`);
                closeFrontImageModal();
            }
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to process product front images.', 'error');
        } finally {
            setStagingBusy(false);
        }
    };

    const renderCategoryUploadBrowser = (mode) => {
        const isBulk = mode === 'bulk';
        const activeCatId = isBulk ? bulkCatId : prodForm.category_id;
        const trail = findCategoryTrail(activeCatId);
        const activeCatObj = trail[trail.length - 1] || categories.find((c) => String(c.id) === String(activeCatId)) || null;
        const activeParent = categoryTree.find((p) => String(p.id) === String(selectedParentCatId)) || trail[0] || categoryTree[0] || null;
        const subCategories = activeParent?.children || [];
        const activeSub = subCategories.find((s) => String(s.id) === String(selectedSubCatId)) || trail[1] || subCategories[0] || null;
        const leafCategories = activeSub?.children || [];

        const searchTerm = catSearch.trim().toLowerCase();
        const searchMatches = searchTerm
            ? categories
                  .filter((c) => c.name.toLowerCase().includes(searchTerm))
                  .slice(0, 12)
            : [];

        return (
            <div className="rounded-3xl border border-[#E6DDD0] bg-[#FAF6F0]/75 p-4 sm:p-6 space-y-5">
                {/* Unique Artisan Studio Stepper Ribbon */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#E6DDD0] pb-4">
                    <div className="space-y-0.5">
                        <div className="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-widest text-[#7A4B2A]">
                            <Sparkles className="w-3.5 h-3.5" />
                            {isBulk ? 'Artisan Bulk Studio • 3-Step Flow' : 'Single Craft Studio • 2-Step Flow'}
                        </div>
                        <h3 className="font-serif text-lg sm:text-xl font-bold text-[#2C241E]">
                            Find Craft Category &amp; Stage Front Photos
                        </h3>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="inline-flex rounded-full bg-white border border-[#E6DDD0] p-1 text-[11px] font-semibold shadow-xs">
                            <span className="rounded-full bg-[#2E4F3E] text-white px-2.5 py-1">1. Taxonomy</span>
                            <span className="px-2.5 py-1 text-[#7A4B2A]">2. Front Images</span>
                            <span className="px-2.5 py-1 text-[#6B5B4D]">{isBulk ? '3. Excel (.xlsx) QC' : '3. Craft Form'}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setTab('support')}
                            className="inline-flex items-center gap-1 rounded-full border border-[#D9CBB8] bg-white px-3 py-1.5 text-xs font-semibold text-[#7A4B2A] hover:bg-[#F3ECE1]"
                        >
                            <HelpCircle className="w-3.5 h-3.5" /> Craft Guide
                        </button>
                    </div>
                </div>

                {/* Search + Parent Craft Category Pill Bar */}
                <div className="space-y-3">
                    <div className="relative max-w-lg">
                        <Search className="w-4 h-4 text-[#7A4B2A] absolute left-4 top-1/2 -translate-y-1/2" />
                        <input
                            ref={catSearchInputRef}
                            type="text"
                            value={catSearch}
                            onChange={(e) => setCatSearch(e.target.value)}
                            placeholder="Search craft category (e.g. Wall Hanging, Brass Diya, Terracotta, Jute...)"
                            className="w-full rounded-full border border-[#D9CBB8] bg-white pl-11 pr-9 py-2.5 text-sm text-[#2C241E] shadow-xs focus:outline-none focus:border-[#2E4F3E]"
                        />
                        {catSearch && (
                            <button
                                type="button"
                                onClick={() => setCatSearch('')}
                                className="absolute right-3 top-1/2 -translate-y-1/2 text-[#6B5B4D] hover:text-[#2C241E]"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        )}
                        {searchMatches.length > 0 && (
                            <div className="absolute left-0 right-0 top-full mt-1.5 z-20 rounded-2xl border border-[#D9CBB8] bg-white shadow-xl max-h-60 overflow-y-auto divide-y divide-[#F3ECE1]">
                                {searchMatches.map((m) => {
                                    const mTrail = findCategoryTrail(m.id);
                                    return (
                                        <button
                                            key={m.id}
                                            type="button"
                                            onClick={() => {
                                                selectCategoryForUpload(m, mode);
                                                setCatSearch('');
                                            }}
                                            className="w-full text-left px-4 py-2.5 hover:bg-[#FAF6F0] flex items-center justify-between gap-2 text-xs"
                                        >
                                            <span className="font-bold text-[#2E4F3E]">{m.name}</span>
                                            <span className="text-[11px] text-[#7A4B2A] truncate">
                                                {mTrail.map((t) => t.name).join(' › ')}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* Horizontal Craft Parent Collection Pills */}
                    <div className="flex flex-wrap gap-2 items-center">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#6B5B4D] mr-1">
                            Collections:
                        </span>
                        {categoryTree.map((parent) => {
                            const active = String(activeParent?.id) === String(parent.id);
                            return (
                                <button
                                    key={parent.id}
                                    type="button"
                                    onClick={() => {
                                        setSelectedParentCatId(String(parent.id));
                                        const firstChild = parent.children?.[0];
                                        setSelectedSubCatId(firstChild ? String(firstChild.id) : '');
                                        const target = firstChild?.children?.[0] || firstChild || parent;
                                        selectCategoryForUpload(target, mode);
                                    }}
                                    className={`rounded-full px-3.5 py-1.5 text-xs font-semibold transition border ${
                                        active
                                            ? 'bg-[#2E4F3E] text-white border-[#2E4F3E] shadow-xs'
                                            : 'bg-white text-[#2C241E] border-[#D9CBB8] hover:border-[#7A4B2A] hover:text-[#7A4B2A]'
                                    }`}
                                >
                                    {parent.name}
                                </button>
                            );
                        })}
                        <button
                            type="button"
                            onClick={() => catSearchInputRef.current?.focus()}
                            className="text-[11px] font-semibold text-[#7A4B2A] underline ml-1"
                        >
                            Quick Find?
                        </button>
                    </div>
                </div>

                {/* Asymmetric Two-Zone Workspace: Drilldown Cards (Left) + Studio Launchpad (Right) */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
                    <div className="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        {/* Sub-Collections */}
                        <div className="rounded-2xl border border-[#E6DDD0] bg-white overflow-hidden flex flex-col max-h-[330px]">
                            <div className="px-4 py-2.5 text-xs font-bold text-[#7A4B2A] border-b border-[#E6DDD0] bg-[#FAF6F0] flex items-center justify-between">
                                <span className="truncate">{activeParent?.name || 'Sub-Collections'}</span>
                                <span className="text-[10px] font-normal text-[#6B5B4D]">{subCategories.length} items</span>
                            </div>
                            <div className="p-2 overflow-y-auto space-y-1 flex-1">
                                {subCategories.length === 0 ? (
                                    <div className="p-4 text-xs text-[#6B5B4D]">
                                        Root collection ready on launchpad →
                                    </div>
                                ) : (
                                    subCategories.map((sub) => {
                                        const isSubSelected = String(activeSub?.id) === String(sub.id);
                                        const isLeafActive = String(activeCatId) === String(sub.id);
                                        return (
                                            <button
                                                key={sub.id}
                                                type="button"
                                                onClick={() => {
                                                    setSelectedSubCatId(String(sub.id));
                                                    const leaf = sub.children?.[0] || sub;
                                                    selectCategoryForUpload(leaf, mode);
                                                }}
                                                className={`w-full text-left px-3 py-2.5 rounded-xl text-xs flex items-center justify-between gap-2 transition ${
                                                    isLeafActive
                                                        ? 'bg-[#2E4F3E] text-white font-semibold'
                                                        : isSubSelected
                                                        ? 'bg-[#F3ECE1] text-[#7A4B2A] font-semibold border border-[#D9CBB8]'
                                                        : 'text-[#2C241E] hover:bg-[#FAF6F0]'
                                                }`}
                                            >
                                                <span className="truncate">{sub.name}</span>
                                                {(sub.children || []).length > 0 && (
                                                    <ChevronRight className="w-3.5 h-3.5 shrink-0 opacity-75" />
                                                )}
                                            </button>
                                        );
                                    })
                                )}
                            </div>
                        </div>

                        {/* Craft Types Grid */}
                        <div className="rounded-2xl border border-[#E6DDD0] bg-white overflow-hidden flex flex-col max-h-[330px]">
                            <div className="px-4 py-2.5 text-xs font-bold text-[#2E4F3E] border-b border-[#E6DDD0] bg-[#FAF6F0] truncate">
                                {leafCategories.length > 0 ? activeSub?.name : 'Selected Craft Category'}
                            </div>
                            <div className="p-2.5 overflow-y-auto flex-1">
                                {leafCategories.length > 0 ? (
                                    <div className="grid grid-cols-1 gap-1.5">
                                        {leafCategories.map((leaf) => {
                                            const isSelected = String(activeCatId) === String(leaf.id);
                                            return (
                                                <button
                                                    key={leaf.id}
                                                    type="button"
                                                    onClick={() => selectCategoryForUpload(leaf, mode)}
                                                    className={`w-full text-left px-3 py-2.5 rounded-xl text-xs flex items-center justify-between transition border ${
                                                        isSelected
                                                            ? 'bg-[#2E4F3E] text-white border-[#2E4F3E] font-semibold shadow-xs'
                                                            : 'bg-[#FAF6F0]/50 text-[#2C241E] border-[#E6DDD0] hover:border-[#7A4B2A]'
                                                    }`}
                                                >
                                                    <span className="truncate">{leaf.name}</span>
                                                    {isSelected && <CheckCircle2 className="w-3.5 h-3.5 shrink-0" />}
                                                </button>
                                            );
                                        })}
                                    </div>
                                ) : activeCatObj ? (
                                    <div className="rounded-2xl border border-[#D9CBB8] bg-[#FAF6F0] p-3.5 space-y-2">
                                        <div className="flex items-center gap-2 text-xs font-bold text-[#2E4F3E]">
                                            <CheckCircle2 className="w-4 h-4 shrink-0" />
                                            <span>{activeCatObj.name}</span>
                                        </div>
                                        <p className="text-[11px] text-[#5C4D40] leading-relaxed">
                                            Selected craft taxonomy is locked in. Use the Studio Launchpad on the right to attach front images or import CSVs.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="p-4 text-xs text-[#6B5B4D]">Choose a craft collection above.</div>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Right Column: RIYANSH LIVING Artisan Launchpad */}
                    <div className="lg:col-span-5 rounded-2xl border-2 border-[#D9CBB8] bg-white flex flex-col overflow-hidden shadow-xs">
                        <div className="bg-[#F3ECE1] px-4 py-2.5 flex items-center justify-between gap-2 border-b border-[#E6DDD0]">
                            <span className="text-[11px] font-bold text-[#7A4B2A] truncate">
                                {trail.length > 0 ? trail.map((t) => t.name).join(' › ') : 'Select Craft Category'}
                            </span>
                            <span className="text-[10px] font-mono px-2 py-0.5 rounded-full bg-white text-[#6B5B4D] border border-[#D9CBB8] shrink-0">
                                #{activeCatObj?.id || '0'}
                            </span>
                        </div>

                        <div className="p-4 sm:p-5 flex-1 flex flex-col justify-between gap-4">
                            <div className="flex items-center gap-3.5 bg-[#FAF6F0] rounded-2xl p-3 border border-[#E6DDD0]">
                                <img
                                    src={activeCatObj?.image_path || '/images/craft-placeholder.svg'}
                                    alt={activeCatObj?.name || 'Category preview'}
                                    className="w-16 h-16 rounded-xl object-cover border border-[#D9CBB8] bg-white shrink-0"
                                />
                                <div className="min-w-0">
                                    <div className="font-serif font-bold text-base text-[#2C241E] truncate">
                                        {activeCatObj?.name || 'Pick a Category'}
                                    </div>
                                    <div className="text-[11px] text-[#6B5B4D]">
                                        {isBulk
                                            ? 'Pre-populate image_url rows or import filled CSV'
                                            : 'Stage front image(s) before filling craft specs'}
                                    </div>
                                </div>
                            </div>

                            {isBulk ? (
                                <div className="space-y-3">
                                    <button
                                        type="button"
                                        onClick={() => openFrontImageModal('bulk')}
                                        className="w-full text-left rounded-2xl bg-gradient-to-br from-[#2E4F3E] to-[#1D3729] text-white p-4 shadow-sm hover:opacity-95 transition space-y-1.5"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-xs sm:text-sm font-bold flex items-center gap-1.5">
                                                <ImageIcon className="w-4 h-4 text-[#F5D67B]" /> Stage Front Photos → Excel (.xlsx)
                                            </span>
                                            <span className="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide bg-[#F5D67B] text-[#2C241E]">
                                                Recommended
                                            </span>
                                        </div>
                                        <p className="text-[11px] text-white/80">
                                            Upload product front images or paste image links to auto-generate a ready-to-fill Excel (.xlsx) template.
                                        </p>
                                    </button>

                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                        <label className="flex flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-[#7A4B2A]/50 bg-[#FAF6F0] hover:bg-[#F3ECE1] px-3 py-3 cursor-pointer text-center transition">
                                            <Upload className="w-4 h-4 text-[#7A4B2A]" />
                                            <span className="text-[11px] font-bold text-[#7A4B2A] truncate max-w-full">
                                                {bulkCsvFile ? bulkCsvFile.name : 'Import Filled Excel (.xlsx)'}
                                            </span>
                                            <input
                                                type="file"
                                                accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                                className="sr-only"
                                                onChange={(e) => handleSelectExcelTemplate(e.target.files?.[0] || null)}
                                            />
                                        </label>

                                        <button
                                            type="button"
                                            onClick={() => downloadBulkTemplate(activeCatId)}
                                            className="flex flex-col items-center justify-center gap-1 rounded-xl border border-[#D9CBB8] bg-white hover:border-[#2E4F3E] px-3 py-3 text-center transition"
                                        >
                                            <Download className="w-4 h-4 text-[#2E4F3E]" />
                                            <span className="text-[11px] font-bold text-[#2C241E]">
                                                Blank Excel (.xlsx)
                                            </span>
                                        </button>
                                    </div>
                                    {bulkCsvFile && (
                                        <div className="text-center">
                                            <button
                                                type="button"
                                                onClick={() => setBulkCsvFile(null)}
                                                className="text-[11px] font-semibold text-rose-600 hover:underline"
                                            >
                                                Remove Excel ({bulkCsvFile.name})
                                            </button>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    <button
                                        type="button"
                                        onClick={() => openFrontImageModal('single')}
                                        className="w-full text-left rounded-2xl border-2 border-dashed border-[#7A4B2A]/45 bg-[#FAF6F0] hover:bg-[#F3ECE1] p-4 transition space-y-1.5"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-xs sm:text-sm font-bold text-[#2C241E] flex items-center gap-1.5">
                                                <ImageIcon className="w-4 h-4 text-[#7A4B2A]" /> Add Front Craft Photo(s) / URL
                                            </span>
                                            <span className="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide bg-[#7A4B2A] text-white">
                                                Step 1
                                            </span>
                                        </div>
                                        <p className="text-[11px] text-[#5C4D40]">
                                            Stage crisp front product images or links first, then complete craft details &amp; pricing.
                                        </p>
                                    </button>

                                    {prodImageUrls.length > 0 && (
                                        <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-2.5 space-y-1.5">
                                            <div className="text-[11px] font-bold text-emerald-900">
                                                {prodImageUrls.length} front photo(s) staged &amp; attached
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                {prodImageUrls.slice(0, 5).map((u, idx) => (
                                                    <img key={idx} src={u} alt="Staged front" className="w-10 h-10 rounded-lg object-cover border border-emerald-300 bg-white" />
                                                ))}
                                            </div>
                                        </div>
                                    )}

                                    <button
                                        type="button"
                                        onClick={() => {
                                            if (!prodForm.category_id) {
                                                notify('Select a category first.', 'error');
                                                return;
                                            }
                                            setSingleStep('form');
                                        }}
                                        className="w-full rounded-full bg-[#2E4F3E] text-white px-5 py-3 text-xs font-semibold hover:bg-[#1D3729] inline-flex items-center justify-center gap-1.5 shadow-xs"
                                    >
                                        Open Add Product Form <ArrowRight className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {stagedMediaLibrary.length > 0 && (
                    <div className="rounded-2xl border border-[#D9CBB8] bg-white p-4 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div className="text-xs font-bold text-[#2E4F3E] flex items-center gap-1.5">
                                    <Clock className="w-3.5 h-3.5 text-[#7A4B2A]" />
                                    Temporary Image URLs ({stagedMediaLibrary.length} unused • auto-compressed • deletes after 24h if unused)
                                </div>
                                <p className="text-[11px] text-[#6B5B4D]">
                                    {isBulk
                                        ? 'Copy any URL into your Excel (.xlsx) template before uploading for QC.'
                                        : 'Copy any URL or click "+ Use" to attach directly into the Add Product Form.'}
                                </p>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 max-h-48 overflow-y-auto pr-1">
                            {stagedMediaLibrary.map((item) => (
                                <div key={item.id} className="rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/60 p-2 flex items-center gap-2.5">
                                    <img
                                        src={item.url}
                                        alt={item.filename}
                                        className="w-12 h-12 rounded-lg object-cover border border-[#D9CBB8] bg-white shrink-0"
                                    />
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="text-[11px] font-semibold text-[#2C241E] truncate">{item.filename}</div>
                                        <div className="text-[10px] text-[#6B5B4D] flex items-center gap-1.5">
                                            <span>{formatByteSize(item.original_size_bytes)} → {formatByteSize(item.compressed_size_bytes)}</span>
                                            <span className="uppercase px-1.5 py-0.2 rounded bg-white border border-[#D9CBB8] text-[9px] font-bold">
                                                {item.storage_driver === 's3' ? 'Cloud' : 'Server'}
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() => copyStagedUrl(item.url)}
                                                className="inline-flex items-center gap-1 rounded bg-white border border-[#D9CBB8] px-2 py-0.5 text-[10px] font-semibold text-[#2E4F3E] hover:bg-[#F3ECE1]"
                                            >
                                                <Copy className="w-2.5 h-2.5" /> {copiedUrl === item.url ? 'Copied' : 'Copy URL'}
                                            </button>
                                            {!isBulk && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setProdImageUrls((prev) => Array.from(new Set([...prev, item.url])));
                                                        notify('Attached temporary URL to Single Product!');
                                                    }}
                                                    className="rounded bg-[#2E4F3E] text-white px-2 py-0.5 text-[10px] font-semibold hover:bg-[#1D3729]"
                                                >
                                                    + Use
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => handleDeleteStagedLibraryItem(item.id)}
                                                className="text-rose-600 hover:text-rose-800 p-0.5"
                                                title="Delete unused temporary file"
                                            >
                                                <Trash2 className="w-3 h-3" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        );
    };

    const renderFrontImageUploadModal = () => {
        if (!frontImageModalMode) return null;
        const isBulk = frontImageModalMode === 'bulk';
        const parsedUrls = parseStagedImageLinks(stagedImageLinksText);
        const totalReady = stagedFrontFiles.length + parsedUrls.length;

        return (
            <div className="fixed inset-0 z-50 bg-[#1B1C1C]/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5">
                <div className="w-full max-w-4xl bg-[#FAF6F0] rounded-3xl shadow-2xl border border-[#D9CBB8] overflow-hidden flex flex-col max-h-[92vh]">
                    <div className="flex items-center justify-between px-6 py-4 bg-[#2E4F3E] text-white">
                        <div>
                            <div className="text-[10px] font-bold uppercase tracking-widest text-[#F5D67B]">
                                RIYANSH LIVING • Craft Photo Studio
                            </div>
                            <h3 className="font-serif text-lg sm:text-xl font-bold">
                                {isBulk ? 'Stage Front Images for Prefilled Excel (.xlsx)' : 'Stage Front Photo(s) Before Product Form'}
                            </h3>
                        </div>
                        <button
                            type="button"
                            onClick={closeFrontImageModal}
                            className="p-1.5 rounded-full bg-white/10 text-white hover:bg-white/20"
                        >
                            <X className="w-5 h-5" />
                        </button>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 px-6 py-3 bg-white border-b border-[#E6DDD0]">
                        <div className="inline-flex rounded-full bg-[#FAF6F0] p-1 border border-[#E6DDD0]">
                            <button
                                type="button"
                                onClick={() => setFrontModalTab('files')}
                                className={`px-4 py-1.5 rounded-full text-xs font-semibold transition ${
                                    frontModalTab === 'files'
                                        ? 'bg-[#2E4F3E] text-white shadow-xs'
                                        : 'text-[#5C4D40] hover:text-[#2C241E]'
                                }`}
                            >
                                Upload Image Files
                            </button>
                            <button
                                type="button"
                                onClick={() => setFrontModalTab('links')}
                                className={`px-4 py-1.5 rounded-full text-xs font-semibold transition inline-flex items-center gap-1.5 ${
                                    frontModalTab === 'links'
                                        ? 'bg-[#2E4F3E] text-white shadow-xs'
                                        : 'text-[#5C4D40] hover:text-[#2C241E]'
                                }`}
                            >
                                <Link2 className="w-3.5 h-3.5" /> Paste Image URLs
                            </button>
                        </div>
                        <span className="text-[11px] font-semibold text-[#7A4B2A]">
                            Front shot first • Extra angles go in {isBulk ? 'Excel gallery column' : 'Step 2 form'}
                        </span>
                    </div>

                    <div className="flex-1 overflow-y-auto p-5 sm:p-6 space-y-5 bg-white">
                        {frontModalTab === 'files' ? (
                            <div className="space-y-3">
                                <div className="flex flex-wrap gap-3">
                                    <label className="w-32 h-32 rounded-2xl border-2 border-dashed border-[#7A4B2A]/45 bg-[#FAF6F0] hover:bg-[#F3ECE1] flex flex-col items-center justify-center text-center p-3 cursor-pointer transition">
                                        <PlusCircle className="w-6 h-6 text-[#7A4B2A] mb-1.5" />
                                        <span className="text-xs font-bold text-[#7A4B2A] leading-tight">
                                            + Select Front Photos
                                        </span>
                                        <input
                                            type="file"
                                            multiple
                                            accept="image/*"
                                            className="sr-only"
                                            onChange={(e) => handleAddFrontFiles(e.target.files)}
                                        />
                                    </label>

                                    {stagedFrontFiles.map((item, idx) => (
                                        <div key={item.clientKey || idx} className="relative w-36 rounded-2xl border border-[#D9CBB8] overflow-hidden bg-[#FAF6F0] flex flex-col">
                                            <div className="relative h-24 w-full bg-white">
                                                <img src={item.url || item.previewUrl} alt={item.name} className="w-full h-full object-cover" />
                                                <button
                                                    type="button"
                                                    onClick={() => handleRemoveStagedFile(idx)}
                                                    className="absolute top-1.5 right-1.5 rounded-full bg-black/75 text-white p-1 hover:bg-rose-600"
                                                    title="Delete staged image"
                                                >
                                                    <X className="w-3 h-3" />
                                                </button>
                                                <span
                                                    className={`absolute top-1.5 left-1.5 rounded-full px-2 py-0.5 text-[9px] font-bold ${
                                                        item.status === 'ready'
                                                            ? 'bg-emerald-700 text-white'
                                                            : item.status === 'error'
                                                            ? 'bg-rose-700 text-white'
                                                            : 'bg-amber-600 text-white'
                                                    }`}
                                                >
                                                    {item.status === 'ready'
                                                        ? `${formatByteSize(item.original_size_bytes)} → ${formatByteSize(item.compressed_size_bytes)}`
                                                        : item.status === 'error'
                                                        ? 'Failed'
                                                        : 'Compressing...'}
                                                </span>
                                            </div>
                                            <div className="p-1.5 space-y-1 bg-white border-t border-[#E6DDD0]">
                                                <div className="text-[10px] font-semibold text-[#2C241E] truncate">{item.name}</div>
                                                {item.url ? (
                                                    <button
                                                        type="button"
                                                        onClick={() => copyStagedUrl(item.url)}
                                                        className="w-full rounded bg-[#FAF6F0] border border-[#D9CBB8] py-0.5 text-[10px] font-semibold text-[#2E4F3E] inline-flex items-center justify-center gap-1 hover:bg-[#F3ECE1]"
                                                    >
                                                        <Copy className="w-2.5 h-2.5" /> {copiedUrl === item.url ? 'Copied URL!' : 'Copy URL'}
                                                    </button>
                                                ) : item.error ? (
                                                    <div className="text-[9px] text-rose-600 truncate">{item.error}</div>
                                                ) : null}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <p className="text-xs text-[#6B5B4D]">
                                    Images upload &amp; compress one-by-one into temporary storage ({stagedFrontFiles.filter((f) => f.status === 'ready').length} ready). Any unused temporary image automatically deletes after 24 hours.
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                <label className="block text-xs font-bold text-[#2C241E]">
                                    Paste Front Image Links (one per line — HTTPS or /storage/...)
                                </label>
                                <textarea
                                    rows={5}
                                    value={stagedImageLinksText}
                                    onChange={(e) => setStagedImageLinksText(e.target.value)}
                                    placeholder={'https://example.com/crafts/terracotta-lamp.jpg\nhttps://example.com/crafts/carved-tray.jpg'}
                                    className="w-full rounded-2xl border border-[#D9CBB8] bg-[#FAF6F0]/40 px-4 py-3 text-xs font-mono focus:outline-none focus:border-[#2E4F3E]"
                                />
                                {parsedUrls.length > 0 && (
                                    <div className="space-y-1.5">
                                        <div className="text-xs font-bold text-[#2E4F3E]">
                                            {parsedUrls.length} valid craft photo link(s) detected:
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {parsedUrls.slice(0, 8).map((u, idx) => (
                                                <img key={idx} src={u} alt="Link preview" className="w-16 h-16 rounded-xl object-cover border border-[#D9CBB8] bg-[#FAF6F0]" />
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        {/* Compact Studio Quality Guardrails Strip */}
                        <div className="rounded-2xl border border-[#E6DDD0] bg-[#FAF6F0] p-4 space-y-2.5">
                            <div className="flex items-center gap-2 text-xs font-bold text-[#7A4B2A]">
                                <Ban className="w-4 h-4 text-rose-600" /> Artisan Photo Quality Standards (Disallowed Types):
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                                {DISALLOWED_IMAGE_RULES.map((rule) => (
                                    <div key={rule.title} className="rounded-xl border border-[#E6DDD0] bg-white px-3 py-2 flex items-center gap-2.5">
                                        <span className="rounded-lg bg-rose-50 border border-rose-200 px-2 py-1 text-[9px] font-black text-rose-700 shrink-0">
                                            {rule.badge}
                                        </span>
                                        <div className="min-w-0">
                                            <div className="text-[11px] font-bold text-[#2C241E] truncate">{rule.title}</div>
                                            <div className="text-[10px] text-[#6B5B4D] truncate">{rule.desc}</div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="px-6 py-4 border-t border-[#E6DDD0] bg-[#FAF6F0] flex flex-wrap items-center justify-between gap-3">
                        <div className="text-xs font-semibold text-[#5C4D40]">
                            {totalReady > 0
                                ? `${stagedFrontFiles.length} file(s) + ${parsedUrls.length} URL(s) staged`
                                : 'Add at least 1 front photo file or URL to continue'}
                        </div>
                        <div className="flex items-center gap-2.5">
                            <button
                                type="button"
                                onClick={closeFrontImageModal}
                                className="rounded-full border border-[#D9CBB8] bg-white px-5 py-2 text-xs font-semibold text-[#5C4D40] hover:bg-[#F3ECE1]"
                            >
                                Discard
                            </button>
                            <button
                                type="button"
                                disabled={stagingBusy || totalReady === 0}
                                onClick={handleFrontImagesConfirm}
                                className="rounded-full bg-[#2E4F3E] disabled:bg-[#D9CBB8] disabled:text-[#6B5B4D] text-white px-6 py-2 text-xs font-semibold hover:bg-[#1D3729] transition"
                            >
                                {stagingBusy
                                    ? 'Staging Photos...'
                                    : isBulk
                                    ? 'Generate Prefilled Excel (.xlsx)'
                                    : 'Continue to Add Product Form →'}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        );
    };

    const renderVariantBuilder = (variantsList, onChangeList, basePrice) => (
        <div className="sm:col-span-2 rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/70 p-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div className="text-xs font-bold uppercase tracking-wider text-[#7A4B2A]">
                        Product Variants — Size / Color / Pack (Optional)
                    </div>
                    <p className="text-[11px] text-[#6B5B4D]">
                        Add variants (e.g. &quot;12-inch Natural&quot;, &quot;18-inch Walnut&quot;, &quot;Pack of 2&quot;) with optional price difference (+/- ₹) and variant stock.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => onChangeList([...(variantsList || []), { name: '', sku_suffix: '', price_adjustment: '0', stock_quantity: '10', is_active: true }])}
                    className="inline-flex items-center gap-1.5 rounded-full bg-[#2E4F3E] text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-[#243d30]"
                >
                    <PlusCircle className="w-3.5 h-3.5" /> Add Variant
                </button>
            </div>

            {(!variantsList || variantsList.length === 0) ? (
                <div className="text-xs text-[#727974] italic">No variants added. Product will sell with a single standard listing.</div>
            ) : (
                <div className="space-y-2">
                    {variantsList.map((v, idx) => {
                        const delta = Number(v.price_adjustment || 0);
                        const preview = Math.max(0, Number(basePrice || 0) + delta);
                        return (
                            <div key={v.id || idx} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center rounded-lg border border-[#E6DDD0] bg-white p-2.5 text-xs">
                                <input
                                    placeholder="Variant Name (e.g. 18-inch Olive)*"
                                    value={v.name}
                                    onChange={(e) => {
                                        const next = [...variantsList];
                                        next[idx] = { ...v, name: e.target.value };
                                        onChangeList(next);
                                    }}
                                    className="sm:col-span-4 rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs"
                                />
                                <input
                                    placeholder="SKU Suffix (e.g. -18OLV)"
                                    value={v.sku_suffix || ''}
                                    onChange={(e) => {
                                        const next = [...variantsList];
                                        next[idx] = { ...v, sku_suffix: e.target.value };
                                        onChangeList(next);
                                    }}
                                    className="sm:col-span-2 rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs font-mono"
                                />
                                <div className="sm:col-span-2">
                                    <input
                                        type="number"
                                        step="any"
                                        placeholder="Price +/- ₹"
                                        value={v.price_adjustment}
                                        onChange={(e) => {
                                            const next = [...variantsList];
                                            next[idx] = { ...v, price_adjustment: e.target.value };
                                            onChangeList(next);
                                        }}
                                        className="w-full rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs"
                                    />
                                    {basePrice > 0 && (
                                        <div className="text-[10px] text-[#2E4F3E] mt-0.5 font-semibold">≈ {formatINR(preview)}</div>
                                    )}
                                </div>
                                <input
                                    type="number"
                                    min={0}
                                    placeholder="Stock"
                                    value={v.stock_quantity}
                                    onChange={(e) => {
                                        const next = [...variantsList];
                                        next[idx] = { ...v, stock_quantity: e.target.value };
                                        onChangeList(next);
                                    }}
                                    className="sm:col-span-2 rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs"
                                />
                                <div className="sm:col-span-2 flex items-center justify-end gap-2">
                                    <label className="inline-flex items-center gap-1 text-[11px] text-[#424844]">
                                        <input
                                            type="checkbox"
                                            checked={v.is_active !== false}
                                            onChange={(e) => {
                                                const next = [...variantsList];
                                                next[idx] = { ...v, is_active: e.target.checked };
                                                onChangeList(next);
                                            }}
                                            className="accent-[#2E4F3E]"
                                        />
                                        Active
                                    </label>
                                    <button
                                        type="button"
                                        onClick={() => onChangeList(variantsList.filter((_, i) => i !== idx))}
                                        className="rounded p-1 text-rose-700 hover:bg-rose-50"
                                        aria-label="Remove variant"
                                    >
                                        <Trash2 className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );

    const unreadNotifCount = notifications.filter((n) => !n.read_at).length;

    const renderSidebarNav = () => (
        <div className="flex flex-col h-full">
            {/* Brand Header */}
            <div className="px-5 py-5 border-b border-[#E9DFD0] flex items-center gap-3 shrink-0">
                <img
                    src="/images/icons/app-icon.png"
                    alt="RIYANSH"
                    className="w-9 h-9 rounded-lg object-cover border border-[#E9DFD0] shrink-0"
                    onError={(e) => {
                        e.currentTarget.style.display = 'none';
                    }}
                />
                <div className="min-w-0">
                    <div className="font-serif font-bold text-base tracking-wide text-[#1B1C1C] leading-none">RIYANSH</div>
                    <div className="text-[9px] uppercase tracking-[0.14em] text-[#765438] font-semibold mt-1 truncate">
                        Atelier &amp; Vendor Portal
                    </div>
                </div>
            </div>

            {/* Scrollable Nav */}
            <nav className="flex-1 overflow-y-auto admin-sidebar-scroll px-3 py-4 space-y-1">
                {MENU.map(([key, label, Icon]) => {
                    const active = tab === key;
                    return (
                        <button
                            key={key}
                            type="button"
                            onClick={() => {
                                setTab(key);
                                setMobileMenuOpen(false);
                            }}
                            className={`w-full flex items-center justify-between gap-2.5 px-3 py-2.5 rounded-lg text-xs font-semibold transition ${
                                active
                                    ? 'bg-[#263D32] text-white shadow-xs'
                                    : 'text-[#424844] hover:bg-[#ECE7E2] hover:text-[#10271D]'
                            }`}
                        >
                            <span className="flex items-center gap-2.5 min-w-0">
                                {MENU_ICON_PNG[key] ? (
                                    <img src={MENU_ICON_PNG[key]} alt="" className="w-4 h-4 rounded shrink-0 object-contain" />
                                ) : (
                                    <Icon className="w-4 h-4 shrink-0" />
                                )}
                                <span className="truncate">{label}</span>
                            </span>
                            {key === 'notifications' && unreadNotifCount > 0 && (
                                <span className={`px-1.5 py-0.5 rounded-full text-[10px] font-bold ${active ? 'bg-white text-[#10271D]' : 'bg-[#765438] text-white'}`}>
                                    {unreadNotifCount}
                                </span>
                            )}
                        </button>
                    );
                })}
            </nav>

            {/* Footer Actions + Artisan Profile Card */}
            <div className="p-3 border-t border-[#E9DFD0] space-y-2.5 shrink-0 bg-[#F6F3F2]">
                <Link
                    to="/"
                    className="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold text-[#424844] hover:bg-[#ECE7E2] hover:text-[#10271D] transition"
                >
                    <ArrowLeft className="w-4 h-4 shrink-0" />
                    <span>Back to Marketplace</span>
                </Link>

                <div className="rounded-xl bg-[#ECE7E2]/90 border border-[#E9DFD0] p-3 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5 min-w-0">
                        <div className="w-8 h-8 rounded-lg bg-[#10271D] text-white flex items-center justify-center font-serif font-bold text-xs shrink-0">
                            {(overview?.shop?.name || vendor?.business_name || user.name || 'A')[0]}
                        </div>
                        <div className="min-w-0">
                            <div className="text-xs font-semibold text-[#1B1C1C] truncate">
                                {overview?.shop?.name || vendor?.business_name || user.name}
                            </div>
                            <div className="text-[10px] text-[#765438] font-medium truncate">
                                {vendor?.approval_status === 'approved' ? 'Verified Atelier' : `${vendor?.approval_status || 'Pending'} Atelier`}
                            </div>
                        </div>
                    </div>
                    <button
                        type="button"
                        title="Sign Out"
                        onClick={async () => {
                            await logout();
                            navigate('/login');
                        }}
                        className="p-1.5 rounded-lg text-[#424844] hover:bg-white hover:text-[#BA1A1A] transition shrink-0"
                    >
                        <LogOut className="w-4 h-4" />
                    </button>
                </div>
            </div>
        </div>
    );

    return (
        <div className="min-h-screen bg-[#FCF9F8] text-[#1B1C1C]">
            {/* Fixed Desktop Left Sidebar */}
            <aside className="hidden lg:block fixed left-0 top-0 bottom-0 w-64 bg-[#F6F3F2] border-r border-[#E9DFD0] z-40">
                {renderSidebarNav()}
            </aside>

            {/* Mobile Drawer */}
            {mobileMenuOpen && (
                <div className="fixed inset-0 z-50 lg:hidden flex">
                    <div className="w-72 max-w-[85vw] bg-[#F6F3F2] border-r border-[#E9DFD0] h-full shadow-2xl relative">
                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen(false)}
                            className="absolute top-4 right-3 p-1.5 rounded-lg bg-white border border-[#E9DFD0] text-[#424844] z-10"
                        >
                            <X className="w-4 h-4" />
                        </button>
                        {renderSidebarNav()}
                    </div>
                    <div className="flex-1 bg-black/50" onClick={() => setMobileMenuOpen(false)} />
                </div>
            )}

            {/* Fixed Top Studio Header */}
            <header className="fixed top-0 left-0 lg:left-64 right-0 h-16 bg-[#FCF9F8]/95 backdrop-blur-md border-b border-[#E9DFD0] z-30 flex items-center justify-between px-4 sm:px-6 lg:px-8 gap-3">
                <div className="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        onClick={() => setMobileMenuOpen(true)}
                        className="lg:hidden p-2 rounded-lg bg-[#F6F3F2] border border-[#E9DFD0] text-[#10271D]"
                    >
                        <Menu className="w-4 h-4" />
                    </button>
                    <div className="flex items-center gap-2 min-w-0">
                        <span className="font-serif font-semibold text-base sm:text-lg text-[#1B1C1C] truncate">
                            Vendor Operational Studio
                        </span>
                        <span className="hidden sm:inline-block px-2.5 py-0.5 rounded-full bg-[#F6F3F2] border border-[#E9DFD0] text-[10px] font-semibold uppercase tracking-wider text-[#765438]">
                            {activeMenuLabel}
                        </span>
                    </div>
                </div>

                <div className="flex items-center gap-2 sm:gap-3 shrink-0">
                    {overview?.shop?.slug && (
                        <Link
                            to={`/shop/${overview.shop.slug}`}
                            className="hidden md:inline-flex items-center gap-1.5 rounded-lg border border-[#E9DFD0] bg-white px-3 py-1.5 text-xs font-semibold text-[#10271D] hover:bg-[#F6F3F2] transition"
                        >
                            <ExternalLink className="w-3.5 h-3.5" /> Live Storefront
                        </Link>
                    )}
                    <div className="hidden lg:block">
                        <BrowserPushToggle />
                    </div>
                    <button
                        type="button"
                        onClick={() => setTab('notifications')}
                        className="relative p-2 rounded-lg bg-white border border-[#E9DFD0] text-[#424844] hover:text-[#10271D] transition"
                        title="Notifications"
                    >
                        <Bell className="w-4 h-4" />
                        {unreadNotifCount > 0 && (
                            <span className="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-[#765438] text-white text-[9px] font-bold flex items-center justify-center">
                                {unreadNotifCount}
                            </span>
                        )}
                    </button>
                    <button
                        type="button"
                        onClick={() => setTab('support')}
                        className="p-2 rounded-lg bg-white border border-[#E9DFD0] text-[#424844] hover:text-[#10271D] transition"
                        title="Atelier Concierge"
                    >
                        <HelpCircle className="w-4 h-4" />
                    </button>
                    <button
                        type="button"
                        onClick={() => setTab('profile')}
                        className="hidden sm:flex items-center gap-2 pl-2 pr-3 py-1 rounded-full bg-[#F6F3F2] border border-[#E9DFD0] hover:border-[#765438]/50 transition"
                    >
                        <span className="w-6 h-6 rounded-full bg-[#263D32] text-white text-[10px] font-bold flex items-center justify-center">
                            {(vendor?.business_name || user.name || 'V')[0]}
                        </span>
                        <span className="text-xs font-semibold text-[#1B1C1C] max-w-[140px] truncate">
                            {vendor?.business_name || user.name}
                        </span>
                    </button>
                </div>
            </header>

            {/* Main Studio Workspace */}
            <main className="lg:pl-64 pt-16 min-h-screen">
                <div className="max-w-[1320px] mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">
                    {/* Atelier Context Header */}
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div className="flex items-start gap-3.5 min-w-0">
                            <div className="w-12 h-12 rounded-xl bg-[#FFDCC2]/70 border border-[#765438]/20 text-[#765438] flex items-center justify-center shrink-0">
                                <Store className="w-6 h-6" />
                            </div>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C] truncate">
                                        {overview?.shop?.name || vendor?.business_name || user.name}
                                    </h1>
                                    <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold uppercase tracking-wider ${
                                        vendor?.approval_status === 'approved'
                                            ? 'bg-[#CEE9D9] text-[#10271D]'
                                            : 'bg-[#FFDCC2] text-[#765438]'
                                    }`}>
                                        <CheckCircle2 className="w-3 h-3" />
                                        {vendor?.approval_status === 'approved' ? 'Verified Maker' : (vendor?.approval_status || 'Pending')}
                                    </span>
                                </div>
                                <p className="text-xs text-[#424844] mt-1">
                                    Owner: <strong className="text-[#1B1C1C]">{vendor?.full_name || user.name}</strong>
                                    {overview?.shop?.city && ` • Origin: ${overview.shop.city}${overview?.shop?.state ? `, ${overview.shop.state}` : ''}`}
                                    {vendor?.gstin && ` • GSTIN: ${vendor.gstin}`}
                                    {vendor?.vendor_code && ` • Code: ${vendor.vendor_code}`}
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            <button
                                type="button"
                                onClick={() => setTab('add_product')}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-[#10271D] text-white px-4 py-2.5 text-xs font-semibold hover:bg-[#263D32] transition shadow-xs"
                            >
                                <PlusCircle className="w-4 h-4" /> Add New Product
                            </button>
                            {overview?.shop?.slug && (
                                <Link
                                    to={`/shop/${overview.shop.slug}`}
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-[#E9DFD0] bg-white text-[#1B1C1C] px-4 py-2.5 text-xs font-semibold hover:bg-[#F6F3F2] transition"
                                >
                                    <ExternalLink className="w-3.5 h-3.5" /> Shop Preview
                                </Link>
                            )}
                        </div>
                    </div>

                    {/* Prominent Approval / Platform Charge Status Banner */}
                    {vendor?.approval_status !== 'approved' ? (
                        <div className="bg-[#FFDCC2]/45 border border-[#765438]/30 rounded-xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3">
                                <AlertTriangle className="w-6 h-6 text-[#765438] shrink-0 mt-0.5" />
                                <div>
                                    <div className="font-semibold text-sm text-[#1B1C1C]">Application Status: {vendor?.approval_status?.toUpperCase()}</div>
                                    <p className="text-xs text-[#424844]">
                                        Your shop will unlock product uploads and storefront selling once Super Admin approves your KYC registration (email verified via OTP; ₹0 monthly subscription fee).
                                    </p>
                                </div>
                            </div>
                        </div>
                    ) : (
                        <div className="rounded-xl p-5 border bg-white border-[#E9DFD0] shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3.5 min-w-0">
                                <div className="w-10 h-10 rounded-lg bg-[#10271D] text-white flex items-center justify-center shrink-0">
                                    <Store className="w-5 h-5" />
                                </div>
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-serif font-semibold text-base text-[#1B1C1C]">
                                            {overview?.shop?.name || vendor?.business_name}
                                        </span>
                                        <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#CEE9D9] text-[#10271D]">
                                            Zero Subscription • Platform Charge Model
                                        </span>
                                    </div>
                                    <p className="text-xs text-[#424844]">
                                        Your atelier is approved with unlimited product listings (max {maxWeightKg} kg per product). Delivered orders credit your bank transfer payout balance cleanly.
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setTab('add_product')}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-[#10271D] text-white px-4 py-2 text-xs font-semibold hover:bg-[#263D32] shrink-0"
                            >
                                <PlusCircle className="w-3.5 h-3.5" /> Add Product
                            </button>
                        </div>
                    )}

                    {tab === 'overview' && (
                        <div className="space-y-6">
                            {/* 5-Column Key Metrics Bento Grid */}
                            <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4">
                                <div className="artisanal-card rounded-xl p-4 flex flex-col justify-between gap-2">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Total Products</span>
                                        <Package className="w-4 h-4 text-[#765438]" />
                                    </div>
                                    <div className="text-2xl font-serif font-semibold text-[#1B1C1C]">
                                        {stats.product_count || 0} <span className="text-sm font-sans text-[#727974] font-normal">/ Unlimited</span>
                                    </div>
                                    <div className="text-[11px] text-[#424844]">Active marketplace listings</div>
                                </div>

                                <div className="artisanal-card rounded-xl p-4 flex flex-col justify-between gap-2">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Total Orders</span>
                                        <ShoppingCart className="w-4 h-4 text-[#765438]" />
                                    </div>
                                    <div className="text-2xl font-serif font-semibold text-[#1B1C1C]">{stats.orders_count || 0}</div>
                                    <div className="text-[11px] text-[#765438] font-medium">{stats.pending_orders_count || 0} pending dispatch</div>
                                </div>

                                <div className="artisanal-card rounded-xl p-4 flex flex-col justify-between gap-2">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Net Earnings</span>
                                        <TrendingUp className="w-4 h-4 text-[#10271D]" />
                                    </div>
                                    <div className="text-2xl font-serif font-semibold text-[#10271D]">{formatINR(stats.total_sales)}</div>
                                    <div className="text-[11px] text-[#424844]">Total recorded studio sales</div>
                                </div>

                                <div className="artisanal-card rounded-xl p-4 flex flex-col justify-between gap-2">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">KYC Status</span>
                                        <ShieldCheck className="w-4 h-4 text-[#10271D]" />
                                    </div>
                                    <div className="text-xl font-serif font-semibold uppercase text-[#1B1C1C]">
                                        {vendor?.kyc_status || 'Pending'}
                                    </div>
                                    <button type="button" onClick={() => setTab('kyc')} className="text-left text-[11px] font-semibold text-[#10271D] hover:underline">
                                        Manage documents →
                                    </button>
                                </div>

                                <div className="artisanal-card rounded-xl p-4 flex flex-col justify-between gap-2 col-span-2 md:col-span-1">
                                    <div className="flex items-center justify-between">
                                        <span className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Shipping Hub</span>
                                        <Truck className="w-4 h-4 text-[#765438]" />
                                    </div>
                                    <div className="text-xl font-serif font-semibold text-[#1B1C1C] truncate">
                                        {overview?.shop?.city || 'Courier Hub'}
                                    </div>
                                    <button type="button" onClick={() => setTab('orders')} className="text-left text-[11px] font-semibold text-[#765438] hover:underline">
                                        Open dispatch board →
                                    </button>
                                </div>
                            </div>

                            {overview?.scorecard && (
                                <div className="artisanal-card rounded-xl p-5 flex flex-wrap items-center justify-between gap-4 bg-gradient-to-r from-[#FAF6F0] to-white">
                                    <div className="flex flex-wrap items-center gap-4 text-xs">
                                        <span className="px-3 py-1 rounded-full bg-[#10271D] text-white font-bold uppercase tracking-wider text-[11px]">
                                            {overview.scorecard.tier_badge}
                                        </span>
                                        <div>Dispatch SLA: <strong className="text-[#10271D]">{overview.scorecard.dispatch_sla_percent}%</strong></div>
                                        <div>Return / RTO Rate: <strong className={overview.scorecard.return_rate_percent > 10 ? 'text-rose-700' : 'text-emerald-700'}>{overview.scorecard.return_rate_percent}%</strong></div>
                                        <div>Delivered Orders: <strong>{overview.scorecard.delivered_count}</strong></div>
                                    </div>
                                    {overview.scorecard.low_stock_skus > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => setTab('inventory')}
                                            className="inline-flex items-center gap-1.5 rounded-full bg-amber-100 border border-amber-300 px-3.5 py-1.5 text-xs font-bold text-amber-900 hover:bg-amber-200"
                                        >
                                            <AlertTriangle className="w-3.5 h-3.5" />
                                            {overview.scorecard.low_stock_skus} Low/Out-of-Stock SKU(s) — Replenish Now →
                                        </button>
                                    )}
                                </div>
                            )}

                            {/* Live Engagement Summary Strip + Real-Time Views, Likes & Reviews Graph */}
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between bg-white">
                                    <div>
                                        <div className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Total Views (Shop + Products)</div>
                                        <div className="text-2xl font-serif font-bold text-[#10271D] mt-0.5">{stats.total_views || 0}</div>
                                        <div className="text-[11px] text-[#424844]">Products: {stats.product_views || 0} • Shop: {stats.shop_views || 0}</div>
                                    </div>
                                    <Eye className="w-6 h-6 text-[#10271D]/75 shrink-0" />
                                </div>
                                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between bg-white">
                                    <div>
                                        <div className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Customer Likes</div>
                                        <div className="text-2xl font-serif font-bold text-[#BA1A1A] mt-0.5">{stats.total_likes || 0}</div>
                                        <div className="text-[11px] text-[#424844]">Products: {stats.product_likes || 0} • Shop: {stats.shop_likes || 0}</div>
                                    </div>
                                    <Heart className="w-6 h-6 text-[#BA1A1A]/75 shrink-0" />
                                </div>
                                <div className="artisanal-card rounded-xl p-4 flex items-center justify-between bg-white">
                                    <div>
                                        <div className="text-[10px] uppercase tracking-[0.1em] font-semibold text-[#765438]">Reviews &amp; Rating</div>
                                        <div className="text-2xl font-serif font-bold text-[#765438] mt-0.5">
                                            {Number(stats.avg_rating || 0).toFixed(1)} ★ <span className="text-sm font-sans font-normal text-[#424844]">({stats.total_reviews || 0})</span>
                                        </div>
                                        <button type="button" onClick={() => setTab('reviews')} className="text-[11px] font-semibold text-[#10271D] hover:underline">
                                            Manage &amp; Reply →
                                        </button>
                                    </div>
                                    <Star className="w-6 h-6 text-amber-600 shrink-0" />
                                </div>
                            </div>

                            <EngagementAnalyticsChart
                                series={overview?.engagement_series || []}
                                liveEnabled={overviewLive}
                                onToggleLive={() => setOverviewLive((v) => !v)}
                                onRefresh={refreshOverviewLive}
                                title="Real-Time Storefront Views, Likes & Reviews"
                                subtitle="14-day live customer engagement trend — open 'Engagement & Reviews' for 30D filter, product bars & replies."
                            />

                            {/* Split Main Grid: Recent Orders + Settlement (8 cols) | Quick Actions + Studio Info (4 cols) */}
                            <div className="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
                                <div className="xl:col-span-8 space-y-6">
                                    <div className="artisanal-card rounded-xl p-6 space-y-4">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Recent Orders &amp; Fulfillment</h2>
                                                <p className="text-xs text-[#424844]">Manage incoming craft commissions, dispatch timestamps, and sub-order statuses.</p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setTab('orders')}
                                                className="inline-flex items-center gap-1 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-1.5 text-xs font-semibold text-[#10271D] hover:bg-[#ECE7E2]"
                                            >
                                                View All Orders <ArrowRight className="w-3.5 h-3.5" />
                                            </button>
                                        </div>

                                        {(overview?.recent_orders || []).length === 0 ? (
                                            <div className="rounded-lg bg-[#FCF9F8] border border-dashed border-[#E9DFD0] p-8 text-center space-y-2">
                                                <p className="text-xs text-[#424844]">No sub-orders recorded for your atelier yet.</p>
                                                <button type="button" onClick={() => setTab('add_product')} className="text-xs font-semibold text-[#10271D] underline">
                                                    Add handcrafted pieces to start receiving orders →
                                                </button>
                                            </div>
                                        ) : (
                                            <div className="overflow-x-auto">
                                                <table className="w-full text-left border-collapse text-xs">
                                                    <thead>
                                                        <tr className="border-b border-[#E9DFD0] text-[10px] uppercase tracking-[0.1em] text-[#765438]">
                                                            <th className="py-2.5 pr-3">Sub-Order ID</th>
                                                            <th className="py-2.5 px-3">Placed On</th>
                                                            <th className="py-2.5 px-3">Amount</th>
                                                            <th className="py-2.5 px-3">Status</th>
                                                            <th className="py-2.5 pl-3 text-right">Action</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-[#F0EDED]">
                                                        {(overview?.recent_orders || []).map((o) => (
                                                            <tr key={o.id} className="hover:bg-[#FCF9F8]">
                                                                <td className="py-3 pr-3 font-mono font-semibold text-[#1B1C1C]">{o.sub_order_number}</td>
                                                                <td className="py-3 px-3 text-[#424844]">{o.created_at ? formatIST(o.created_at) : '—'}</td>
                                                                <td className="py-3 px-3 font-bold text-[#10271D]">{formatINR(o.grand_total)}</td>
                                                                <td className="py-3 px-3">
                                                                    <span className="inline-block px-2.5 py-0.5 rounded-full bg-[#FCF9F8] border border-[#E9DFD0] text-[10px] font-semibold uppercase text-[#765438]">
                                                                        {o.status}
                                                                    </span>
                                                                </td>
                                                                <td className="py-3 pl-3 text-right">
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => setTab('orders')}
                                                                        className="text-[#10271D] font-semibold hover:underline"
                                                                    >
                                                                        Dispatch
                                                                    </button>
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </div>

                                    {events.length > 0 && (
                                        <div className="artisanal-card rounded-xl p-4 sm:p-5 border-2 border-[#765438]/30 bg-gradient-to-r from-[#FFF8F1] to-[#FCF9F8] space-y-3">
                                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                                <div className="flex items-start gap-4 min-w-0">
                                                    {(events[0].poster_image || events[0].banner_image) && (
                                                        <img
                                                            src={events[0].poster_image || events[0].banner_image}
                                                            alt={events[0].title}
                                                            className="w-20 h-24 rounded-xl object-cover border border-[#E9DFD0] shadow-xs shrink-0"
                                                        />
                                                    )}
                                                    <div className="min-w-0 space-y-1">
                                                        <div className="text-[10px] uppercase tracking-[0.12em] font-bold text-[#765438]">
                                                            🎉 Live Admin Sale Event Poster — Join &amp; Add Products
                                                        </div>
                                                        <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">
                                                            {events[0].title} ({events[0].discount_percent}% Off Storefront Campaign)
                                                        </h3>
                                                        {events[0].description && (
                                                            <div className="text-xs text-[#424844] line-clamp-2" dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(events[0].description) }} />
                                                        )}
                                                    </div>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => setTab('events')}
                                                    className="rounded-lg bg-[#765438] text-white px-4 py-2 text-xs font-semibold hover:bg-[#5F4026] shrink-0"
                                                >
                                                    Join Event &amp; Add Products →
                                                </button>
                                            </div>
                                            {events.length > 1 && (
                                                <div className="text-xs text-[#424844]">
                                                    +{events.length - 1} more active marketplace event(s) available to join.
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    {/* Commission & Payout Split Summary */}
                                    <div className="artisanal-card rounded-xl p-6 space-y-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">Revenue &amp; Plan Overview</h3>
                                                <p className="text-xs text-[#424844]">Summary of cumulative studio sales and active listing capacity</p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setTab('reports')}
                                                className="text-xs font-semibold text-[#10271D] underline"
                                            >
                                                Open Sales Reports →
                                            </button>
                                        </div>
                                        <div className="h-3 rounded-full bg-[#ECE7E2] overflow-hidden flex">
                                            <div className="bg-[#10271D] h-full" style={{ width: '90%' }} />
                                            <div className="bg-[#765438] h-full" style={{ width: '10%' }} />
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs pt-1">
                                            <div className="rounded-lg bg-[#FCF9F8] border border-[#E9DFD0] p-3">
                                                <div className="text-[10px] uppercase tracking-wider text-[#727974] font-semibold">Gross Studio Sales</div>
                                                <div className="font-serif font-bold text-base text-[#10271D] mt-0.5">{formatINR(stats.total_sales)}</div>
                                            </div>
                                            <div className="rounded-lg bg-[#FCF9F8] border border-[#E9DFD0] p-3">
                                                <div className="text-[10px] uppercase tracking-wider text-[#727974] font-semibold">Catalog Utilization</div>
                                                <div className="font-serif font-bold text-base text-[#1B1C1C] mt-0.5">{stats.product_count || 0} of {stats.product_limit ?? 'Unlimited'}</div>
                                            </div>
                                            <div className="rounded-lg bg-[#FCF9F8] border border-[#E9DFD0] p-3">
                                                <div className="text-[10px] uppercase tracking-wider text-[#727974] font-semibold">Pending Sub-Orders</div>
                                                <div className="font-serif font-bold text-base text-[#765438] mt-0.5">{stats.pending_orders_count || 0} Orders</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {/* Right Column: Atelier Quick Actions & Pickup Logistics */}
                                <div className="xl:col-span-4 space-y-6">
                                    <div className="artisanal-card rounded-xl p-5 space-y-3">
                                        <div>
                                            <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">Atelier Quick Actions</h3>
                                            <p className="text-xs text-[#424844]">Daily shortcuts for catalogue and studio curation</p>
                                        </div>
                                        <div className="space-y-2">
                                            {[
                                                ['add_product', 'Add New Craft Piece', 'Photos, dimensions & pricing', PlusCircle],
                                                ['bulk_upload', 'Category Bulk Upload', 'Import spreadsheet catalogue', Upload],
                                                ['shop', 'Workshop Address & Profile', 'Update GSTIN, contact & city', MapPin],
                                                ['customize', 'Storefront Storytelling', 'Edit craft philosophy & policies', Sparkles],
                                            ].map(([target, title, desc, Icon]) => (
                                                <button
                                                    key={target}
                                                    type="button"
                                                    onClick={() => setTab(target)}
                                                    className="w-full text-left rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] hover:bg-[#ECE7E2]/60 p-3 flex items-center justify-between gap-3 transition"
                                                >
                                                    <div className="flex items-center gap-3 min-w-0">
                                                        <div className="w-8 h-8 rounded-lg bg-white border border-[#E9DFD0] text-[#10271D] flex items-center justify-center shrink-0">
                                                            <Icon className="w-4 h-4" />
                                                        </div>
                                                        <div className="min-w-0">
                                                            <div className="text-xs font-semibold text-[#1B1C1C] truncate">{title}</div>
                                                            <div className="text-[11px] text-[#424844] truncate">{desc}</div>
                                                        </div>
                                                    </div>
                                                    <ArrowRight className="w-3.5 h-3.5 text-[#765438] shrink-0" />
                                                </button>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="artisanal-card rounded-xl p-5 space-y-3">
                                        <div className="flex items-center justify-between">
                                            <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">Logistics &amp; Pickup</h3>
                                            <span className="px-2 py-0.5 rounded-full bg-[#CEE9D9] text-[#10271D] text-[10px] font-bold uppercase">Ready</span>
                                        </div>
                                        <div className="space-y-2 text-xs text-[#424844]">
                                            <div className="flex justify-between gap-2">
                                                <span className="text-[#727974]">Workshop Origin</span>
                                                <span className="font-semibold text-[#1B1C1C] text-right">
                                                    {overview?.shop?.city ? `${overview.shop.city}, ${overview.shop.state}` : 'Update in My Shop'}
                                                </span>
                                            </div>
                                            <div className="flex justify-between gap-2">
                                                <span className="text-[#727974]">Pincode</span>
                                                <span className="font-semibold text-[#1B1C1C]">{overview?.shop?.pincode || '—'}</span>
                                            </div>
                                            <div className="flex justify-between gap-2">
                                                <span className="text-[#727974]">Dispatch Workflow</span>
                                                <span className="font-semibold text-[#10271D]">Platform Managed Logistics (4×6 Labels)</span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => setTab('orders')}
                                            className="w-full rounded-lg border border-[#10271D] text-[#10271D] py-2 text-xs font-semibold hover:bg-[#10271D] hover:text-white transition"
                                        >
                                            Manage Order Shipments
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}

                {tab === 'events' && (
                    <div className="space-y-6">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 sm:p-6 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div className="text-[11px] uppercase tracking-[0.12em] font-bold text-[#765438]">Marketplace Sale Campaigns</div>
                                <h2 className="font-serif text-2xl font-bold text-[#1B1C1C]">Admin Events &amp; Festival Celebrations</h2>
                                <p className="text-xs text-[#6B5B4D] mt-0.5">
                                    Join active marketplace events (like Diwali Celebration) by selecting which products to feature with the event discount banner on the website.
                                </p>
                            </div>
                            <button type="button" onClick={loadEvents} className="rounded-lg border border-[#D9CBB8] px-3.5 py-2 text-xs font-semibold text-[#2E4F3E]">
                                Refresh Events
                            </button>
                        </div>

                        {events.length === 0 ? (
                            <div className="bg-white rounded-2xl border border-dashed border-[#D9CBB8] p-12 text-center space-y-2">
                                <p className="font-serif text-xl font-semibold text-[#2C241E]">No Active Marketplace Events Right Now</p>
                                <p className="text-xs text-[#6B5B4D]">When Super Admin publishes a sale campaign (such as Diwali Celebration), you will receive an event invitation notification post here to add your products.</p>
                            </div>
                        ) : (
                            events.map((ev) => {
                                const selectedIds = eventSelections[ev.id] || [];
                                return (
                                    <div key={ev.id} className="bg-white rounded-2xl border border-[#E6DDD0] overflow-hidden shadow-xs">
                                        {(ev.banner_image || ev.poster_image) && (
                                            <div className="relative h-52 sm:h-60 bg-[#F6F3F2] overflow-hidden flex">
                                                <img src={ev.banner_image || ev.poster_image} alt={ev.title} className="w-full h-full object-cover" />
                                                {ev.poster_image && ev.banner_image && (
                                                    <div className="w-40 sm:w-48 h-full p-2 bg-black/40 backdrop-blur-xs shrink-0 flex items-center justify-center">
                                                        <img src={ev.poster_image} alt={`${ev.title} Poster`} className="w-full h-full object-cover rounded-lg border-2 border-white shadow" />
                                                    </div>
                                                )}
                                                <span className="absolute top-3 left-3 rounded-full bg-[#765438] text-white px-3.5 py-1 text-xs font-bold shadow">
                                                    {ev.discount_percent}% Event Discount
                                                </span>
                                            </div>
                                        )}
                                        <div className="p-5 sm:p-6 space-y-4">
                                            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[#F3ECE1] pb-4">
                                                <div className="space-y-1 max-w-2xl">
                                                    <div className="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-[#765438]">
                                                        <span>{ev.badge_label || 'Festival Event'}</span>
                                                        <span>•</span>
                                                        <span>Flat {ev.discount_percent}% Off on Enrolled Items</span>
                                                    </div>
                                                    <h3 className="font-serif text-2xl font-bold text-[#1B1C1C]">{ev.title}</h3>
                                                    {ev.description && (
                                                        <div className="text-xs sm:text-sm text-[#424844] leading-relaxed" dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(ev.description) }} />
                                                    )}
                                                </div>
                                                <div className="text-right text-xs text-[#6B5B4D] space-y-1">
                                                    <div className="font-semibold text-[#2E4F3E]">{selectedIds.length} of your products selected</div>
                                                    {ev.ends_at && <div>Ends: {formatIST(ev.ends_at)}</div>}
                                                </div>
                                            </div>

                                            <div className="space-y-2.5">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div className="text-xs font-bold uppercase tracking-wider text-[#2C241E]">
                                                        Select Your Active Products to Include in {ev.title}
                                                    </div>
                                                    <div className="flex gap-2 text-xs">
                                                        <button
                                                            type="button"
                                                            onClick={() => setEventSelections({ ...eventSelections, [ev.id]: eventProducts.map((p) => p.id) })}
                                                            className="underline font-semibold text-[#2E4F3E]"
                                                        >
                                                            Select All
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => setEventSelections({ ...eventSelections, [ev.id]: [] })}
                                                            className="underline text-[#6B5B4D]"
                                                        >
                                                            Clear
                                                        </button>
                                                    </div>
                                                </div>

                                                {eventProducts.length === 0 ? (
                                                    <div className="rounded-xl bg-[#FAF6F0] border border-[#E6DDD0] p-4 text-xs text-[#6B5B4D]">
                                                        You do not have any approved active products yet. Add &amp; get products approved first to join events.
                                                    </div>
                                                ) : (
                                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 max-h-80 overflow-y-auto pr-1">
                                                        {eventProducts.map((prod) => {
                                                            const checked = selectedIds.includes(prod.id);
                                                            const preEventPrice = Number(prod.sale_price && prod.sale_price > 0 && prod.sale_price < prod.regular_price ? prod.sale_price : prod.regular_price);
                                                            const discountedEst = Math.max(1, Math.round(preEventPrice * (1 - Number(ev.discount_percent || 0) / 100) * 100) / 100);
                                                            return (
                                                                <label
                                                                    key={prod.id}
                                                                    className={`flex items-center gap-3 p-2.5 rounded-xl border text-xs cursor-pointer transition ${
                                                                        checked ? 'border-[#2E4F3E] bg-[#CEE9D9]/35' : 'border-[#E6DDD0] bg-[#FAF6F0]/60 hover:bg-white'
                                                                    }`}
                                                                >
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={checked}
                                                                        onChange={() => {
                                                                            const next = checked
                                                                                ? selectedIds.filter((x) => x !== prod.id)
                                                                                : [...selectedIds, prod.id];
                                                                            setEventSelections({ ...eventSelections, [ev.id]: next });
                                                                        }}
                                                                    />
                                                                    <img
                                                                        src={prod.images?.[0]?.image_path || '/images/craft-placeholder.svg'}
                                                                        alt={prod.name}
                                                                        className="w-10 h-10 rounded-lg object-cover border border-[#E6DDD0] shrink-0"
                                                                    />
                                                                    <div className="min-w-0 flex-1">
                                                                        <div className="font-semibold text-[#1B1C1C] truncate">{prod.name}</div>
                                                                        <div className="text-[11px] text-[#6B5B4D] font-mono">{prod.sku}</div>
                                                                        <div className="text-[11px] mt-0.5">
                                                                            <span className="font-bold text-[#2E4F3E]">{formatINR(discountedEst)}</span>
                                                                            <span className="line-through text-[#727974] ml-1">{formatINR(preEventPrice)}</span>
                                                                        </div>
                                                                    </div>
                                                                </label>
                                                            );
                                                        })}
                                                    </div>
                                                )}
                                            </div>

                                            <div className="pt-2 flex justify-end">
                                                <button
                                                    type="button"
                                                    disabled={savingEventId === ev.id}
                                                    onClick={async () => {
                                                        setSavingEventId(ev.id);
                                                        try {
                                                            const { data } = await api.post(`/vendor/events/${ev.id}/join`, {
                                                                product_ids: selectedIds,
                                                            });
                                                            notify(data.message || 'Event products updated!');
                                                            await loadEvents();
                                                        } catch (err) {
                                                            notify(err.response?.data?.message || 'Could not update event products', 'error');
                                                        } finally {
                                                            setSavingEventId(null);
                                                        }
                                                    }}
                                                    className="rounded-full bg-[#2E4F3E] text-white px-6 py-2.5 text-xs font-semibold hover:bg-[#10271D] disabled:opacity-60"
                                                >
                                                    {savingEventId === ev.id ? 'Saving...' : `Save Products for ${ev.title}`}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                )}

                {tab === 'reviews' && (
                    <VendorEngagementPanel notify={notify} />
                )}

                {tab === 'crm' && (
                    <CrmPanel basePath="/vendor/crm" title="Shop Customer & Bulk Inquiry CRM" />
                )}

                {tab === 'shop' && (
                    <form onSubmit={handleSaveShop} className="bg-white rounded-2xl border border-[#E6DDD0] p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <h2 className="sm:col-span-2 font-serif text-2xl font-bold">My Shop Information</h2>
                        <input value={shopForm.name} onChange={(e) => setShopForm({ ...shopForm, name: e.target.value })} placeholder="Shop Name" className="rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        <input value={shopForm.slug} onChange={(e) => setShopForm({ ...shopForm, slug: e.target.value })} placeholder="Shop URL Slug" className="rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        <input value={shopForm.tagline} onChange={(e) => setShopForm({ ...shopForm, tagline: e.target.value })} placeholder="Tagline" className="sm:col-span-2 rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        <textarea rows={3} value={shopForm.description} onChange={(e) => setShopForm({ ...shopForm, description: e.target.value })} placeholder="Shop Description" className="sm:col-span-2 rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        <input value={shopForm.contact_email} onChange={(e) => setShopForm({ ...shopForm, contact_email: e.target.value })} placeholder="Contact Email" className="rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        <input value={shopForm.contact_phone} onChange={(e) => setShopForm({ ...shopForm, contact_phone: e.target.value })} placeholder="Contact Phone" className="rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        <IndiaStateCitySelect
                            showLabels={false}
                            stateValue={shopForm.state}
                            cityValue={shopForm.city}
                            onBothChange={(st, ct) => setShopForm({ ...shopForm, state: st, city: ct })}
                            onStateChange={(st) => setShopForm({ ...shopForm, state: st })}
                            onCityChange={(ct) => setShopForm({ ...shopForm, city: ct })}
                            inputClassName="w-full rounded-xl border border-[#D9CBB8] bg-white px-4 py-2.5 text-sm"
                            containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4"
                        />
                        <div className="sm:col-span-2 rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/70 p-4 space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 className="text-xs font-bold text-[#2C241E]">Auto-Generated Shop SEO Metadata &amp; OG Card</h3>
                                    <p className="text-[11px] text-[#6B5B4D]">Search-friendly Title, Description, Keywords &amp; 1200×630 OG preview image auto-populate from your shop details.</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const seo = generateVendorSeoFromFields(shopForm);
                                        setShopForm({ ...shopForm, ...seo });
                                    }}
                                    className="rounded-lg border border-[#D9CBB8] bg-white px-3 py-1.5 text-[11px] font-semibold text-[#2E4F3E] hover:bg-[#FAF6F0]"
                                >
                                    Auto-Generate Shop SEO
                                </button>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <input value={shopForm.meta_title || ''} onChange={(e) => setShopForm({ ...shopForm, meta_title: e.target.value })} placeholder="Shop SEO Meta Title" className="rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                <input value={shopForm.meta_keywords || ''} onChange={(e) => setShopForm({ ...shopForm, meta_keywords: e.target.value })} placeholder="Shop SEO Keywords (comma-separated)" className="rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                <textarea rows={2} value={shopForm.meta_description || ''} onChange={(e) => setShopForm({ ...shopForm, meta_description: e.target.value })} placeholder="Shop SEO Meta Description" className="sm:col-span-2 rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                <input value={shopForm.og_image || ''} onChange={(e) => setShopForm({ ...shopForm, og_image: e.target.value })} placeholder="Shop OG Image URL (auto /og/render.png)" className="sm:col-span-2 rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                            </div>
                        </div>
                        <button type="submit" className="sm:col-span-2 rounded-full bg-[#2E4F3E] text-white py-3 text-sm font-semibold">Save Shop Details</button>
                    </form>
                )}

                {tab === 'customize' && (
                    <form onSubmit={handleSaveSettings} className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4">
                        <h2 className="font-serif text-2xl font-bold">Storefront Theme & Policies</h2>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <select value={settingsForm.theme_key} onChange={(e) => setSettingsForm({ ...settingsForm, theme_key: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-3 py-2 text-sm">
                                <option value="earthy-craft">Earthy Craft</option>
                                <option value="forest-atelier">Forest Atelier</option>
                                <option value="sandstone-studio">Sandstone Studio</option>
                            </select>
                            <input type="color" value={settingsForm.accent_color} onChange={(e) => setSettingsForm({ ...settingsForm, accent_color: e.target.value })} className="h-10 w-full rounded-xl border border-[#D9CBB8]" />
                            <input value={settingsForm.announcement_text} onChange={(e) => setSettingsForm({ ...settingsForm, announcement_text: e.target.value })} placeholder="Shop Announcement Banner" className="rounded-xl border border-[#D9CBB8] px-3 py-2 text-sm" />
                        </div>
                        <textarea rows={2} value={settingsForm.about_story} onChange={(e) => setSettingsForm({ ...settingsForm, about_story: e.target.value })} placeholder="Brand Story" className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2 text-sm" />
                        <textarea rows={2} value={settingsForm.shipping_policy} onChange={(e) => setSettingsForm({ ...settingsForm, shipping_policy: e.target.value })} placeholder="Shipping Policy" className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2 text-sm" />
                        <textarea rows={2} value={settingsForm.return_policy} onChange={(e) => setSettingsForm({ ...settingsForm, return_policy: e.target.value })} placeholder="Return Policy" className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2 text-sm" />
                        <button type="submit" className="rounded-full bg-[#2E4F3E] text-white px-7 py-2.5 text-sm font-semibold">Save Customization</button>
                    </form>
                )}

                {tab === 'products' && (
                    <div className="space-y-4">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-4 sm:p-5 flex flex-wrap justify-between items-center gap-3">
                            <div>
                                <h2 className="font-serif text-2xl font-bold">My Products ({stats.total_products ?? 0})</h2>
                                <p className="text-xs text-[#6B5B4D]">New products require Super Admin approval before appearing publicly.</p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <button onClick={() => setTab('bulk_upload')} className="rounded-full border border-[#7A4B2A] text-[#7A4B2A] px-4 py-2 text-xs font-semibold">
                                    Category Bulk Upload
                                </button>
                                <button onClick={() => setTab('add_product')} className="rounded-full bg-[#2E4F3E] text-white px-4 py-2 text-xs font-semibold">
                                    + Add Product
                                </button>
                            </div>
                        </div>

                        <ServerDataTable
                            endpoint="/vendor/products"
                            refreshKey={tableRefresh}
                            searchPlaceholder="Search product name, SKU, category, status..."
                            emptyText="No products in your catalog yet."
                            selectable
                            selectedIds={selectedProdIds}
                            onSelectionChange={setSelectedProdIds}
                            bulkBar={
                                <div className="flex flex-wrap items-center justify-between gap-2 w-full">
                                    <div className="text-xs font-bold text-[#2C241E]">
                                        {selectedProdIds.length} product(s) selected
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {[
                                            ['pause', 'Pause Sale', 'bg-amber-600 text-white hover:bg-amber-700'],
                                            ['resume', 'Resume Sale', 'bg-emerald-600 text-white hover:bg-emerald-700'],
                                            ['out_of_stock', 'Out of Stock', 'bg-orange-600 text-white hover:bg-orange-700'],
                                            ['delete', 'Delete Selected', 'bg-rose-700 text-white hover:bg-rose-800'],
                                        ].map(([act, lbl, cls]) => (
                                            <button
                                                key={act}
                                                type="button"
                                                disabled={bulkActionBusy}
                                                onClick={async () => {
                                                    if (act === 'delete' && !window.confirm(`Delete ${selectedProdIds.length} selected product(s)?`)) {
                                                        return;
                                                    }
                                                    setBulkActionBusy(true);
                                                    try {
                                                        const { data } = await api.post('/vendor/products/bulk-action', {
                                                            product_ids: selectedProdIds,
                                                            action: act,
                                                        });
                                                        notify(data.message || `${lbl} applied!`);
                                                        setSelectedProdIds([]);
                                                        loadAll();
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
                                            className="rounded-lg border border-[#D9CBB8] bg-white px-2.5 py-1.5 text-xs font-semibold text-[#5C4D40] hover:bg-[#FAF6F0]"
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
                                        <div className="flex items-center gap-3 min-w-0">
                                            <img src={p.images?.[0]?.image_path || '/images/craft-placeholder.svg'} alt={p.name} className="w-11 h-11 rounded-lg object-cover border border-[#E6DDD0] shrink-0" />
                                            <div className="min-w-0">
                                                <div className="font-semibold text-sm text-[#2C241E] truncate max-w-[240px]">{p.name}</div>
                                                <div className="text-[11px] text-[#6B5B4D] font-mono">
                                                    Stock ID: {p.sku}
                                                    {p.client_sku ? ` • Client SKU: ${p.client_sku}` : ''}
                                                </div>
                                                <div className="flex items-center gap-2.5 text-[10px] font-semibold mt-0.5">
                                                    <span className="text-[#10271D] inline-flex items-center gap-0.5"><Eye className="w-3 h-3" /> {p.views_count || 0}</span>
                                                    <span className="text-[#BA1A1A] inline-flex items-center gap-0.5"><Heart className="w-3 h-3" /> {p.likes_count || 0}</span>
                                                    <span className="text-amber-700 inline-flex items-center gap-0.5"><Star className="w-3 h-3 fill-amber-600" /> {Number(p.rating_avg || 0).toFixed(1)} ({p.rating_count || 0})</span>
                                                </div>
                                            </div>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'category',
                                    label: 'Category',
                                    render: (p) => <span className="text-xs text-[#5C4D40]">{p.category?.name || '—'}</span>,
                                },
                                {
                                    key: 'regular_price',
                                    label: 'Platform Sale / Bank Transfer',
                                    sortKey: 'regular_price',
                                    render: (p) => {
                                        const mrpVal = Number(p.regular_price || 0);
                                        const saleVal = Number(p.sale_price || 0);
                                        const platformSale = saleVal > 0 && saleVal < mrpVal ? saleVal : mrpVal;
                                        const breakdown = calcPlatformDeductionBreakdown(platformSale, platform, p.platform_price);
                                        const bankTransfer = p.vendor_bank_transfer_amount !== undefined && p.vendor_bank_transfer_amount !== null
                                            ? Number(p.vendor_bank_transfer_amount)
                                            : breakdown.bankTransfer;
                                        const deducted = p.platform_price_amount !== undefined && p.platform_price_amount !== null
                                            ? Number(p.platform_price_amount)
                                            : breakdown.deduction;
                                        return (
                                            <div className="text-xs">
                                                <div className="font-bold text-[#2E4F3E]">{formatINR(platformSale)} <span className="font-normal text-[10px] text-[#6B5B4D]">(Platform)</span></div>
                                                <div className="text-[10px] text-[#6B5B4D]">
                                                    MRP: {formatINR(mrpVal)} • Deduct: -{formatINR(deducted)}
                                                </div>
                                                <div className="text-[10px] font-semibold text-emerald-700">
                                                    Bank Transfer: {formatINR(bankTransfer)}
                                                </div>
                                            </div>
                                        );
                                    },
                                },
                                {
                                    key: 'stock_quantity',
                                    label: 'Stock',
                                    sortKey: 'stock_quantity',
                                    cellClassName: 'text-xs text-[#2C241E] font-medium',
                                },
                                {
                                    key: 'status',
                                    label: 'Status',
                                    sortKey: 'status',
                                    render: (p) => (
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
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
                                    cellClassName: 'text-right whitespace-nowrap',
                                    render: (p) => (
                                        <div className="inline-flex items-center gap-1.5">
                                            {['active', 'paused', 'out_of_stock'].includes(p.status) && (
                                                <button
                                                    type="button"
                                                    onClick={async () => {
                                                        const nextStatus = p.status === 'active' ? 'paused' : 'active';
                                                        const { data } = await api.patch(`/vendor/products/${p.id}/status`, { status: nextStatus });
                                                        notify(data.message);
                                                        loadAll();
                                                    }}
                                                    className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold transition ${
                                                        p.status === 'active'
                                                            ? 'bg-amber-50 border border-amber-200 text-amber-800 hover:bg-amber-100'
                                                            : 'bg-emerald-600 text-white hover:bg-emerald-700'
                                                    }`}
                                                >
                                                    {p.status === 'active' ? 'Pause Sale' : 'Resume Sale'}
                                                </button>
                                            )}
                                            <button onClick={() => startEditProduct(p)} className="inline-flex items-center gap-1 rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs font-semibold text-[#2E4F3E] hover:bg-[#FAF6F0]">
                                                <Edit3 className="w-3.5 h-3.5" /> Edit
                                            </button>
                                            <button onClick={() => handleDeleteProduct(p.id)} className="inline-flex items-center gap-1 rounded-lg border border-rose-200 px-2.5 py-1.5 text-xs text-rose-700 font-semibold hover:bg-rose-50">
                                                <Trash2 className="w-3.5 h-3.5" /> Delete
                                            </button>
                                        </div>
                                    ),
                                },
                            ]}
                        />
                    </div>
                )}

                {tab === 'edit_product' && editingProduct && (
                    <form onSubmit={handleUpdateProduct} className="bg-white rounded-2xl border border-[#E6DDD0] p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="sm:col-span-2 flex justify-between items-center border-b border-[#F3ECE1] pb-3">
                            <h2 className="font-serif text-2xl font-bold">Edit Product</h2>
                            <button type="button" onClick={() => setTab('products')} className="text-xs underline text-[#6B5B4D]">Back to Products</button>
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Category *</label>
                            <select
                                required
                                value={editingProduct.category_id}
                                onChange={(e) => setEditingProduct((prev) => mergeAutoSeoFields({ ...prev, category_id: e.target.value }, editSeoTouched, categories))}
                                className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2.5 text-sm"
                            >
                                {renderCategoryOptions()}
                            </select>
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">
                                Client / Seller SKU (Duplicates Allowed)
                            </label>
                            <input
                                placeholder="e.g. MY-SKU-01"
                                value={editingProduct.client_sku ?? editingProduct.sku ?? ''}
                                onChange={(e) => setEditingProduct({ ...editingProduct, client_sku: e.target.value })}
                                className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm"
                            />
                            <div className="mt-1 text-[11px] font-mono text-[#6B5B4D]">
                                Website Stock ID: {editingProduct.sku}
                            </div>
                        </div>
                        <div className="sm:col-span-2">
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Product Title *</label>
                            <input
                                required
                                minLength={3}
                                placeholder="Product Title"
                                value={editingProduct.name}
                                onChange={(e) => setEditingProduct((prev) => mergeAutoSeoFields({ ...prev, name: e.target.value }, editSeoTouched, categories))}
                                className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Brand Name</label>
                            <input
                                placeholder="e.g. RIYANSH LIVING"
                                value={editingProduct.brand_name}
                                onChange={(e) => setEditingProduct((prev) => mergeAutoSeoFields({ ...prev, brand_name: e.target.value }, editSeoTouched, categories))}
                                className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Product Listing Status</label>
                            <select value={editingProduct.status} onChange={(e) => setEditingProduct({ ...editingProduct, status: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2.5 text-sm bg-white">
                                {['active', 'paused', 'out_of_stock'].includes(editingProduct.status) && <option value="active">Active (Live for Sale)</option>}
                                <option value="paused">Paused (Pause Selling)</option>
                                <option value="out_of_stock">Out of Stock</option>
                                <option value="pending_approval">Submit for Admin Approval</option>
                                <option value="draft">Draft</option>
                            </select>
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Regular Price / MRP (₹) *</label>
                            <input required type="number" min={1} step="any" placeholder="e.g. 1299" value={editingProduct.regular_price} onChange={(e) => setEditingProduct({ ...editingProduct, regular_price: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Sale Price / Platform Sale Price (₹ optional, &lt; MRP — Commission &amp; Shipping deducted)</label>
                            <input type="number" min={1} step="any" placeholder="e.g. 999" value={editingProduct.sale_price} onChange={(e) => setEditingProduct({ ...editingProduct, sale_price: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div className="sm:col-span-2">
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">
                                Pay Online Fixed Discount (₹ per unit) <span className="font-normal text-[#6B5B4D]">(Optional: fixed ₹ discount on UPI/Card; leave blank or 0 to hide &amp; apply ₹0)</span>
                            </label>
                            <input type="number" min={0} step="0.01" placeholder="e.g. 25 (or leave blank / 0 to hide online discount)" value={editingProduct.prepaid_discount_amount} onChange={(e) => setEditingProduct({ ...editingProduct, prepaid_discount_amount: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        {renderWebsitePricePreview(editingProduct)}
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Stock Quantity *</label>
                            <input required type="number" min={0} placeholder="e.g. 25" value={editingProduct.stock_quantity} onChange={(e) => setEditingProduct({ ...editingProduct, stock_quantity: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">HSN Code (GST &amp; Tax)</label>
                            <input placeholder="e.g. 4420" value={editingProduct.hsn_code} onChange={(e) => setEditingProduct({ ...editingProduct, hsn_code: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div className="sm:col-span-2 rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/70 p-4 space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div className="text-xs font-bold uppercase tracking-wider text-[#7A4B2A]">
                                        Product Weight &amp; Package Dimensions
                                    </div>
                                    <p className="text-[11px] text-[#6B5B4D]">Used automatically for shipping calculation and customer delivery estimates.</p>
                                </div>
                                {editingProduct.length_cm && editingProduct.breadth_cm && editingProduct.height_cm && (
                                    <span className="text-[11px] font-semibold text-[#2E4F3E]">
                                        Volumetric: {Math.round(((Number(editingProduct.length_cm) * Number(editingProduct.breadth_cm) * Number(editingProduct.height_cm)) / 5000) * 1000)}g • Chargeable: {Math.max(Number(editingProduct.weight_grams || 0), Math.round(((Number(editingProduct.length_cm) * Number(editingProduct.breadth_cm) * Number(editingProduct.height_cm)) / 5000) * 1000))}g
                                    </span>
                                )}
                            </div>
                            <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Weight (grams, max {maxWeightKg} kg / {maxWeightGrams}g) *</label>
                                    <input required type="number" min={50} max={maxWeightGrams} placeholder="500" value={editingProduct.weight_grams} onChange={(e) => setEditingProduct({ ...editingProduct, weight_grams: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Length (cm) *</label>
                                    <input required type="number" min={1} step="any" placeholder="25" value={editingProduct.length_cm} onChange={(e) => setEditingProduct({ ...editingProduct, length_cm: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Breadth (cm) *</label>
                                    <input required type="number" min={1} step="any" placeholder="20" value={editingProduct.breadth_cm} onChange={(e) => setEditingProduct({ ...editingProduct, breadth_cm: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Height (cm) *</label>
                                    <input required type="number" min={1} step="any" placeholder="12" value={editingProduct.height_cm} onChange={(e) => setEditingProduct({ ...editingProduct, height_cm: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Dispatch Ready (Days)</label>
                                    <input type="number" min={1} max={30} placeholder="3" value={editingProduct.estimated_dispatch_days} onChange={(e) => setEditingProduct({ ...editingProduct, estimated_dispatch_days: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                            </div>
                        </div>
                        <div className="sm:col-span-2">
                            <RichTextEditor
                                compact
                                label="Short Summary"
                                minHeight="85px"
                                placeholder="Short Summary (Amazon/Flipkart headline)"
                                value={editingProduct.short_description}
                                onChange={(val) => setEditingProduct((prev) => mergeAutoSeoFields({ ...prev, short_description: val }, editSeoTouched, categories))}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <RichTextEditor
                                label="Full Product Description"
                                minHeight="170px"
                                placeholder="Write rich craft provenance, materials, care guide & packaging details..."
                                value={editingProduct.description}
                                onChange={(val) => setEditingProduct({ ...editingProduct, description: val })}
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Key Highlights (1 bullet per line)</label>
                            <textarea rows={3} placeholder="e.g. 100% Pure 4mm Cotton Cord" value={editingProduct.highlights_text} onChange={(e) => setEditingProduct({ ...editingProduct, highlights_text: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Specifications (Key: Value per line)</label>
                            <textarea rows={3} placeholder="e.g. Material: Sheesham Wood" value={editingProduct.specs_text} onChange={(e) => setEditingProduct({ ...editingProduct, specs_text: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>

                        {editingProduct.existingImages?.length > 0 && (
                            <div className="sm:col-span-2 space-y-2">
                                <div className="text-xs font-semibold">Current Images</div>
                                <div className="flex flex-wrap gap-3">
                                    {editingProduct.existingImages.map((img) => (
                                        <div key={img.id} className="relative w-20 h-20 rounded-xl border border-[#D9CBB8] overflow-hidden">
                                            <img src={img.image_path} alt="" className="w-full h-full object-cover" />
                                            <button
                                                type="button"
                                                onClick={async () => {
                                                    const { data } = await api.delete(`/vendor/products/${editingProduct.id}/images/${img.id}`);
                                                    setEditingProduct({ ...editingProduct, existingImages: data.product.images || [] });
                                                    notify('Image removed');
                                                }}
                                                className="absolute top-1 right-1 bg-black/75 text-white rounded-full p-0.5 text-[10px]"
                                            >
                                                <X className="w-3 h-3" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div>
                            <label className="block text-xs font-semibold mb-1">Add More Images</label>
                            <input type="file" multiple accept="image/*" onChange={(e) => setEditImages(e.target.files)} className="text-xs" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold mb-1">Replace Demo Video Clip (MP4/WebM)</label>
                            <input type="file" accept="video/mp4,video/webm,video/quicktime" onChange={(e) => setEditVideo(e.target.files[0])} className="text-xs" />
                        </div>
                        <div className="sm:col-span-2 rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/70 p-4 space-y-2.5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-xs font-bold uppercase tracking-wider text-[#7A4B2A]">SEO Title, Meta Description &amp; Keywords (Auto-Filled)</span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const catObj = categories.find((c) => String(c.id) === String(editingProduct.category_id || ''));
                                        const gen = generateProductSeoFromFields({
                                            name: editingProduct.name,
                                            short_description: editingProduct.short_description,
                                            brand_name: editingProduct.brand_name,
                                            category_name: catObj?.name || '',
                                        });
                                        setEditSeoTouched({ meta_title: false, meta_description: false, meta_keywords: false });
                                        setEditingProduct({ ...editingProduct, ...gen });
                                    }}
                                    className="rounded-lg border border-[#D9CBB8] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#2E4F3E] hover:bg-[#FAF6F0]"
                                >
                                    Auto-Fill SEO from Title &amp; Summary
                                </button>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div>
                                    <label className="block font-semibold text-[#2C241E] mb-1">SEO Meta Title</label>
                                    <input
                                        value={editingProduct.meta_title || ''}
                                        onChange={(e) => {
                                            setEditSeoTouched((t) => ({ ...t, meta_title: true }));
                                            setEditingProduct({ ...editingProduct, meta_title: e.target.value });
                                        }}
                                        placeholder="Auto-filled from Product Title"
                                        className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold text-[#2C241E] mb-1">SEO Keywords (Comma separated)</label>
                                    <input
                                        value={editingProduct.meta_keywords || ''}
                                        onChange={(e) => {
                                            setEditSeoTouched((t) => ({ ...t, meta_keywords: true }));
                                            setEditingProduct({ ...editingProduct, meta_keywords: e.target.value });
                                        }}
                                        placeholder="Auto-filled keywords"
                                        className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="block font-semibold text-[#2C241E] mb-1">SEO Meta Description</label>
                                    <input
                                        value={editingProduct.meta_description || ''}
                                        onChange={(e) => {
                                            setEditSeoTouched((t) => ({ ...t, meta_description: true }));
                                            setEditingProduct({ ...editingProduct, meta_description: e.target.value });
                                        }}
                                        placeholder="Auto-filled from Short Summary"
                                        className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>
                        </div>
                        {renderVariantBuilder(
                            editingProduct.variants,
                            (nextVars) => setEditingProduct({ ...editingProduct, variants: nextVars }),
                            Number(editingProduct.sale_price || editingProduct.regular_price || 0)
                        )}
                        <button type="submit" className="sm:col-span-2 rounded-full bg-[#2E4F3E] text-white py-3 text-sm font-semibold">Save Product Changes</button>
                    </form>
                )}

                {tab === 'bulk_upload' && (
                    <form onSubmit={handleBulkUpload} className="bg-white rounded-2xl border border-[#E6DDD0] p-4 sm:p-6 space-y-5">
                        <div className="flex flex-wrap justify-between items-center gap-3">
                            <div>
                                <h2 className="font-serif text-2xl font-bold">Category-Wise Bulk Catalog Upload</h2>
                                <p className="text-xs text-[#6B5B4D]">
                                    1. Pick category &amp; front images → 2. Upload filled Excel (.xlsx) template for automated QC Check → 3. Fix any Error Excel (.xlsx) items &amp; re-upload, or go LIVE immediately when QC passes.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSingleStep('pick');
                                        setTab('add_product');
                                    }}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-[#7A4B2A] text-[#7A4B2A] px-4 py-2 text-xs font-semibold hover:bg-[#FAF6F0]"
                                >
                                    <PlusCircle className="w-3.5 h-3.5" /> Add Single Product
                                </button>
                                <button type="button" onClick={() => downloadBulkTemplate(bulkCatId)} className="inline-flex items-center gap-1.5 rounded-full border border-[#2E4F3E] text-[#2E4F3E] px-4 py-2 text-xs font-semibold">
                                    <Download className="w-3.5 h-3.5" /> Empty Excel (.xlsx) Template
                                </button>
                            </div>
                        </div>

                        {renderCategoryUploadBrowser('bulk')}

                        {bulkCsvFile && (
                            <div className="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                                <div className="text-xs text-emerald-900">
                                    <strong>Filled Excel (.xlsx) Ready for QC:</strong> {bulkCsvFile.name} • Category #{bulkCatId || 'Select above'}
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setBulkCsvFile(null);
                                            setBulkQcResult(null);
                                        }}
                                        className="text-xs font-semibold text-rose-700 hover:underline"
                                    >
                                        Remove File
                                    </button>
                                    <button
                                        type="button"
                                        disabled={bulkUploading}
                                        onClick={() => handleBulkUpload(null, { qcOnly: true })}
                                        className="rounded-full border border-[#2E4F3E] bg-white text-[#2E4F3E] px-4 py-1.5 text-xs font-semibold hover:bg-[#FAF6F0]"
                                    >
                                        Run QC Check Only
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={bulkUploading}
                                        className="rounded-full bg-[#2E4F3E] text-white px-4 py-1.5 text-xs font-semibold"
                                    >
                                        {bulkUploading ? 'Checking QC...' : 'Verify QC & Publish Live'}
                                    </button>
                                </div>
                            </div>
                        )}

                        {bulkQcResult && (
                            <div
                                className={`rounded-2xl border-2 p-4 sm:p-5 space-y-4 ${
                                    bulkQcResult.passed
                                        ? 'border-emerald-300 bg-emerald-50/70'
                                        : 'border-rose-300 bg-rose-50/75'
                                }`}
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span
                                                className={`rounded-full px-3 py-0.5 text-[11px] font-bold uppercase tracking-wider ${
                                                    bulkQcResult.passed
                                                        ? 'bg-emerald-700 text-white'
                                                        : 'bg-rose-700 text-white'
                                                }`}
                                            >
                                                {bulkQcResult.passed ? 'QC Passed' : 'QC Failed — Action Needed'}
                                            </span>
                                            {bulkQcResult.report && (
                                                <span className="text-xs font-semibold text-[#2C241E]">
                                                    Passed: {bulkQcResult.report.passed_count} / {bulkQcResult.report.total_rows} • Errors: {bulkQcResult.report.error_count}
                                                </span>
                                            )}
                                        </div>
                                        <p className={`text-xs font-semibold ${bulkQcResult.passed ? 'text-emerald-900' : 'text-rose-900'}`}>
                                            {bulkQcResult.message}
                                        </p>
                                    </div>

                                    {!bulkQcResult.passed && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            {bulkQcResult.errorXlsxBase64 && (
                                                <button
                                                    type="button"
                                                    onClick={() => downloadQcErrorExcel(bulkQcResult.errorFileFilename, bulkQcResult.errorXlsxBase64)}
                                                    className="inline-flex items-center gap-1.5 rounded-full bg-rose-700 text-white px-4 py-2 text-xs font-semibold hover:bg-rose-800 shadow-xs"
                                                >
                                                    <Download className="w-3.5 h-3.5" /> Download Error Excel (.xlsx)
                                                </button>
                                            )}
                                            <label className="inline-flex items-center gap-1.5 rounded-full border border-[#2E4F3E] bg-white text-[#2E4F3E] px-4 py-2 text-xs font-semibold cursor-pointer hover:bg-[#FAF6F0]">
                                                <Upload className="w-3.5 h-3.5" /> Upload Corrected Excel (.xlsx) Again
                                                <input
                                                    type="file"
                                                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                                    className="sr-only"
                                                    onChange={(e) => handleSelectExcelTemplate(e.target.files?.[0] || null)}
                                                />
                                            </label>
                                        </div>
                                    )}

                                    {bulkQcResult.passed && (
                                        <button
                                            type="button"
                                            disabled={bulkUploading}
                                            onClick={(e) => handleBulkUpload(e, { qcOnly: false })}
                                            className="rounded-full bg-[#2E4F3E] text-white px-5 py-2 text-xs font-semibold hover:bg-[#1D3729]"
                                        >
                                            Publish {bulkQcResult.report?.total_rows || ''} Product(s) Live Now →
                                        </button>
                                    )}
                                </div>

                                {bulkQcResult.report?.rows?.length > 0 && (
                                    <div className="overflow-x-auto rounded-xl border border-[#E6DDD0] bg-white">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-[#FAF6F0] border-b border-[#E6DDD0]">
                                                <tr>
                                                    <th className="px-3 py-2">Row</th>
                                                    <th className="px-3 py-2">Client SKU</th>
                                                    <th className="px-3 py-2">Title</th>
                                                    <th className="px-3 py-2">QC Status</th>
                                                    <th className="px-3 py-2">Error Cells</th>
                                                    <th className="px-3 py-2">QC Errors</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-[#F3ECE1]">
                                                {bulkQcResult.report.rows.map((r, rIdx) => {
                                                    const cellErrList = Object.values(r.cell_errors || {});
                                                    return (
                                                        <tr key={rIdx} className={r.qc_status === 'ERROR' ? 'bg-rose-50/50' : ''}>
                                                            <td className="px-3 py-2 font-mono text-[11px]">#{r.row_number}</td>
                                                            <td className="px-3 py-2 font-semibold">{r.client_sku || r.sku || <span className="text-[#6B5B4D] italic">auto</span>}</td>
                                                            <td className={`px-3 py-2 ${r.cell_errors?.name ? 'bg-rose-100/70 font-semibold text-rose-800' : ''}`}>{r.name || <span className="text-rose-600 italic">missing</span>}</td>
                                                            <td className="px-3 py-2">
                                                                <span
                                                                    className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
                                                                        r.qc_status === 'PASS'
                                                                            ? 'bg-emerald-100 text-emerald-800'
                                                                            : 'bg-rose-100 text-rose-800'
                                                                    }`}
                                                                >
                                                                    {r.qc_status}
                                                                </span>
                                                            </td>
                                                            <td className="px-3 py-2">
                                                                {cellErrList.length > 0 ? (
                                                                    <div className="flex flex-wrap gap-1">
                                                                        {cellErrList.map((ce) => (
                                                                            <span
                                                                                key={ce.column}
                                                                                title={ce.message}
                                                                                className="inline-flex items-center rounded border border-rose-200 bg-rose-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-rose-800"
                                                                            >
                                                                                {ce.cell ? `${ce.cell} (${ce.column})` : ce.column}
                                                                            </span>
                                                                        ))}
                                                                    </div>
                                                                ) : (
                                                                    <span className="font-mono text-[10px] font-semibold text-emerald-700">NONE</span>
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-2 text-rose-700">
                                                                {r.errors?.length ? (
                                                                    <ul className="space-y-0.5 list-disc list-inside">
                                                                        {r.errors.map((errMsg, errIdx) => (
                                                                            <li key={errIdx}>{errMsg}</li>
                                                                        ))}
                                                                    </ul>
                                                                ) : (
                                                                    <span className="text-emerald-700">All fields valid</span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        )}
                    </form>
                )}

                {tab === 'add_product' && (
                    singleStep === 'pick' ? (
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-4 sm:p-6 space-y-5">
                            <div className="flex flex-wrap justify-between items-center gap-3">
                                <div>
                                    <h2 className="font-serif text-2xl font-bold">Add Single Product — Step 1: Category &amp; Front Image</h2>
                                    <p className="text-xs text-[#6B5B4D]">
                                        Choose a category, upload your product&apos;s front image(s) or links, then click &quot;Open Add Product Form&quot;.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setTab('bulk_upload')}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-[#7A4B2A] text-[#7A4B2A] px-4 py-2 text-xs font-semibold hover:bg-[#FAF6F0]"
                                >
                                    <Upload className="w-3.5 h-3.5" /> Switch to Bulk Upload
                                </button>
                            </div>
                            {renderCategoryUploadBrowser('single')}
                        </div>
                    ) : (
                    <form onSubmit={handleAddProduct} className="bg-white rounded-2xl border border-[#E6DDD0] p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="sm:col-span-2 flex flex-wrap items-center justify-between gap-3 border-b border-[#E6DDD0] pb-4">
                            <div>
                                <div className="text-[11px] font-bold uppercase tracking-wider text-[#7A4B2A]">Single Craft Studio • Step 2 of 2</div>
                                <h2 className="font-serif text-2xl font-bold">Add New Craft Product Details</h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSingleStep('pick')}
                                className="inline-flex items-center gap-1.5 rounded-full border border-[#D9CBB8] px-4 py-2 text-xs font-semibold text-[#2C241E] hover:bg-[#FAF6F0]"
                            >
                                <ArrowLeft className="w-3.5 h-3.5" /> Change Category / Front Images
                            </button>
                        </div>

                        {prodImageUrls.length > 0 && (
                            <div className="sm:col-span-2 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-xs font-bold text-emerald-900">
                                        Staged Front Image(s) Ready ({prodImageUrls.length})
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => openFrontImageModal('single')}
                                        className="text-xs font-semibold text-[#2E4F3E] hover:underline"
                                    >
                                        + Add More Front Images / Links
                                    </button>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {prodImageUrls.map((url, idx) => (
                                        <div key={idx} className="relative w-16 h-16 rounded-lg overflow-hidden border border-emerald-300 bg-white">
                                            <img src={url} alt={`Staged ${idx + 1}`} className="w-full h-full object-cover" />
                                            <button
                                                type="button"
                                                onClick={() => setProdImageUrls((prev) => prev.filter((_, i) => i !== idx))}
                                                className="absolute top-0.5 right-0.5 rounded-full bg-black/70 text-white p-0.5 hover:bg-rose-600"
                                                title="Remove"
                                            >
                                                <X className="w-3 h-3" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Category *</label>
                            <select
                                required
                                value={prodForm.category_id}
                                onChange={(e) => setProdForm((prev) => mergeAutoSeoFields({ ...prev, category_id: e.target.value }, addSeoTouched, categories))}
                                className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2.5 text-sm"
                            >
                                {renderCategoryOptions()}
                            </select>
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">
                                Client / Seller SKU (Optional — Duplicates Allowed)
                            </label>
                            <input
                                placeholder="e.g. MY-CRAFT-01 (website stock ID auto-generated)"
                                value={prodForm.sku}
                                onChange={(e) => setProdForm({ ...prodForm, sku: e.target.value })}
                                className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm"
                            />
                            <div className="mt-1 text-[11px] text-[#6B5B4D]">
                                Website Unique Stock ID (<code>RL-STK-...</code>) is generated automatically.
                            </div>
                        </div>
                        <div className="sm:col-span-2">
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Product Title *</label>
                            <input
                                required
                                minLength={3}
                                placeholder="e.g. Handcrafted 4mm Cotton Macrame Wall Hanging"
                                value={prodForm.name}
                                onChange={(e) => setProdForm((prev) => mergeAutoSeoFields({ ...prev, name: e.target.value }, addSeoTouched, categories))}
                                className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Brand Name</label>
                            <input
                                placeholder="e.g. RIYANSH LIVING"
                                value={prodForm.brand_name}
                                onChange={(e) => setProdForm((prev) => mergeAutoSeoFields({ ...prev, brand_name: e.target.value }, addSeoTouched, categories))}
                                className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Return Window (Days)</label>
                            <input type="number" min={0} max={30} placeholder="7" value={prodForm.return_days} onChange={(e) => setProdForm({ ...prodForm, return_days: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Regular Price / MRP (₹) *</label>
                            <input required type="number" min={1} step="any" placeholder="e.g. 1299" value={prodForm.regular_price} onChange={(e) => setProdForm({ ...prodForm, regular_price: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Sale Price / Platform Sale Price (₹ optional, &lt; MRP — Commission &amp; Shipping deducted)</label>
                            <input type="number" min={1} step="any" placeholder="e.g. 999" value={prodForm.sale_price} onChange={(e) => setProdForm({ ...prodForm, sale_price: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div className="sm:col-span-2">
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">
                                Pay Online Fixed Discount (₹ per unit) <span className="font-normal text-[#6B5B4D]">(Optional: fixed ₹ discount on UPI/Card; leave blank or 0 to hide &amp; apply ₹0)</span>
                            </label>
                            <input type="number" min={0} step="0.01" placeholder="e.g. 25 (or leave blank / 0 to hide online discount)" value={prodForm.prepaid_discount_amount} onChange={(e) => setProdForm({ ...prodForm, prepaid_discount_amount: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        {renderWebsitePricePreview(prodForm)}
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Stock Quantity *</label>
                            <input required type="number" min={0} placeholder="e.g. 25" value={prodForm.stock_quantity} onChange={(e) => setProdForm({ ...prodForm, stock_quantity: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">HSN Code (GST &amp; Tax)</label>
                            <input placeholder="e.g. 4420" value={prodForm.hsn_code} onChange={(e) => setProdForm({ ...prodForm, hsn_code: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div className="sm:col-span-2 rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/70 p-4 space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div className="text-xs font-bold uppercase tracking-wider text-[#7A4B2A]">
                                        Product Weight &amp; Package Dimensions
                                    </div>
                                    <p className="text-[11px] text-[#6B5B4D]">Used automatically for shipping calculation and customer delivery estimates.</p>
                                </div>
                                {prodForm.length_cm && prodForm.breadth_cm && prodForm.height_cm && (
                                    <span className="text-[11px] font-semibold text-[#2E4F3E]">
                                        Volumetric: {Math.round(((Number(prodForm.length_cm) * Number(prodForm.breadth_cm) * Number(prodForm.height_cm)) / 5000) * 1000)}g • Chargeable: {Math.max(Number(prodForm.weight_grams || 0), Math.round(((Number(prodForm.length_cm) * Number(prodForm.breadth_cm) * Number(prodForm.height_cm)) / 5000) * 1000))}g
                                    </span>
                                )}
                            </div>
                            <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Weight (grams, max {maxWeightKg} kg / {maxWeightGrams}g) *</label>
                                    <input required type="number" min={50} max={maxWeightGrams} placeholder="500" value={prodForm.weight_grams} onChange={(e) => setProdForm({ ...prodForm, weight_grams: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Length (cm) *</label>
                                    <input required type="number" min={1} step="any" placeholder="25" value={prodForm.length_cm} onChange={(e) => setProdForm({ ...prodForm, length_cm: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Breadth (cm) *</label>
                                    <input required type="number" min={1} step="any" placeholder="20" value={prodForm.breadth_cm} onChange={(e) => setProdForm({ ...prodForm, breadth_cm: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Height (cm) *</label>
                                    <input required type="number" min={1} step="any" placeholder="12" value={prodForm.height_cm} onChange={(e) => setProdForm({ ...prodForm, height_cm: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#2C241E] mb-1">Dispatch Ready (Days)</label>
                                    <input type="number" min={1} max={30} placeholder="3" value={prodForm.estimated_dispatch_days} onChange={(e) => setProdForm({ ...prodForm, estimated_dispatch_days: e.target.value })} className="w-full rounded-lg border border-[#D9CBB8] bg-white px-3 py-2 text-xs" />
                                </div>
                            </div>
                        </div>
                        <div className="sm:col-span-2">
                            <RichTextEditor
                                compact
                                label="Short Summary"
                                minHeight="85px"
                                placeholder="Short Summary (Amazon/Flipkart headline)"
                                value={prodForm.short_description}
                                onChange={(val) => setProdForm((prev) => mergeAutoSeoFields({ ...prev, short_description: val }, addSeoTouched, categories))}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <RichTextEditor
                                label="Full Product Description"
                                minHeight="170px"
                                placeholder="Describe craft artistry, dimensions, wood finish, care & delivery..."
                                value={prodForm.description}
                                onChange={(val) => setProdForm({ ...prodForm, description: val })}
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Key Highlights (1 bullet per line)</label>
                            <textarea rows={3} placeholder="e.g. 100% Pure 4mm Cotton Cord" value={prodForm.highlights_text} onChange={(e) => setProdForm({ ...prodForm, highlights_text: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Specifications (Key: Value per line)</label>
                            <textarea rows={3} placeholder="e.g. Cord Thickness: 4mm Cotton" value={prodForm.specs_text} onChange={(e) => setProdForm({ ...prodForm, specs_text: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-[#2C241E] mb-1">Country of Origin</label>
                            <input placeholder="India" value={prodForm.country_of_origin} onChange={(e) => setProdForm({ ...prodForm, country_of_origin: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-4 py-2.5 text-sm" />
                        </div>
                        <div className="sm:col-span-2 rounded-xl border border-[#E6DDD0] bg-[#FAF6F0]/70 p-4 space-y-2.5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-xs font-bold uppercase tracking-wider text-[#7A4B2A]">SEO Title, Meta Description &amp; Keywords (Auto-Filled from Title &amp; Summary)</span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const catObj = categories.find((c) => String(c.id) === String(prodForm.category_id || ''));
                                        const gen = generateProductSeoFromFields({
                                            name: prodForm.name,
                                            short_description: prodForm.short_description,
                                            brand_name: prodForm.brand_name,
                                            category_name: catObj?.name || '',
                                        });
                                        setAddSeoTouched({ meta_title: false, meta_description: false, meta_keywords: false });
                                        setProdForm({ ...prodForm, ...gen });
                                    }}
                                    className="rounded-lg border border-[#D9CBB8] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#2E4F3E] hover:bg-[#FAF6F0]"
                                >
                                    Auto-Fill SEO from Title &amp; Summary
                                </button>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div>
                                    <label className="block font-semibold text-[#2C241E] mb-1">SEO Meta Title</label>
                                    <input
                                        placeholder="Auto-filled from Product Title"
                                        value={prodForm.meta_title}
                                        onChange={(e) => {
                                            setAddSeoTouched((t) => ({ ...t, meta_title: true }));
                                            setProdForm({ ...prodForm, meta_title: e.target.value });
                                        }}
                                        className="w-full rounded-xl border border-[#D9CBB8] bg-white px-4 py-2.5 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="block font-semibold text-[#2C241E] mb-1">SEO Keywords (Comma separated)</label>
                                    <input
                                        placeholder="Auto-filled from Title & Short Summary"
                                        value={prodForm.meta_keywords}
                                        onChange={(e) => {
                                            setAddSeoTouched((t) => ({ ...t, meta_keywords: true }));
                                            setProdForm({ ...prodForm, meta_keywords: e.target.value });
                                        }}
                                        className="w-full rounded-xl border border-[#D9CBB8] bg-white px-4 py-2.5 text-sm"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="block font-semibold text-[#2C241E] mb-1">SEO Meta Description</label>
                                    <input
                                        placeholder="Auto-filled from Short Summary"
                                        value={prodForm.meta_description}
                                        onChange={(e) => {
                                            setAddSeoTouched((t) => ({ ...t, meta_description: true }));
                                            setProdForm({ ...prodForm, meta_description: e.target.value });
                                        }}
                                        className="w-full rounded-xl border border-[#D9CBB8] bg-white px-4 py-2.5 text-sm"
                                    />
                                </div>
                            </div>
                        </div>
                        <div>
                            <label className="block text-xs font-semibold mb-1">Additional Product Image Files</label>
                            <input type="file" multiple accept="image/*" onChange={(e) => setProdImages(e.target.files)} className="text-xs" />
                            <div className="mt-2 flex gap-1.5">
                                <input
                                    type="url"
                                    value={prodImageUrlDraft}
                                    onChange={(e) => setProdImageUrlDraft(e.target.value)}
                                    placeholder="Paste extra image URL (https://...)"
                                    className="flex-1 rounded-lg border border-[#D9CBB8] px-2.5 py-1.5 text-xs"
                                />
                                <button
                                    type="button"
                                    onClick={() => {
                                        const u = prodImageUrlDraft.trim();
                                        if (!/^(https?:\/\/|\/storage\/)/i.test(u)) {
                                            notify('Enter a valid http(s) or /storage/ image URL.', 'error');
                                            return;
                                        }
                                        setProdImageUrls((prev) => Array.from(new Set([...prev, u])));
                                        setProdImageUrlDraft('');
                                    }}
                                    className="rounded-lg bg-[#FAF6F0] border border-[#D9CBB8] px-3 py-1.5 text-xs font-semibold text-[#2E4F3E]"
                                >
                                    + Add URL
                                </button>
                            </div>
                        </div>
                        <div>
                            <label className="block text-xs font-semibold mb-1">Product Demo Video Clip (MP4 / WebM)</label>
                            <input type="file" accept="video/mp4,video/webm,video/quicktime" onChange={(e) => setProdVideo(e.target.files[0])} className="text-xs" />
                        </div>
                        {renderVariantBuilder(
                            prodForm.variants,
                            (nextVars) => setProdForm({ ...prodForm, variants: nextVars }),
                            Number(prodForm.sale_price || prodForm.regular_price || 0)
                        )}
                        <button type="submit" className="sm:col-span-2 rounded-full bg-[#2E4F3E] text-white py-3 text-sm font-semibold">Run QC Check &amp; Publish Product Live</button>
                    </form>
                    )
                )}

                {tab === 'categories' && (
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 sm:p-6 space-y-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-serif text-2xl font-bold">Marketplace Categories & Subcategories</h2>
                                <p className="text-xs text-[#6B5B4D]">Pick any child category to add single items or run category-wise bulk upload.</p>
                            </div>
                            <span className="text-xs font-semibold px-3 py-1 rounded-full bg-[#FAF6F0] border border-[#E6DDD0] text-[#7A4B2A]">
                                {categoryTree.length} Parents • {categories.length - categoryTree.length} Subcategories
                            </span>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            {categoryTree.map((parent) => (
                                <div key={parent.id} className="rounded-2xl border border-[#E6DDD0] bg-[#FAF6F0]/60 p-4 space-y-3">
                                    <div className="flex items-center justify-between border-b border-[#E6DDD0] pb-2 gap-2">
                                        <div className="flex items-center gap-2.5 min-w-0">
                                            <img
                                                src={parent.image_path || '/images/craft-placeholder.svg'}
                                                alt={parent.name}
                                                className="w-10 h-10 rounded-xl object-cover border border-[#E6DDD0] shrink-0 bg-white"
                                            />
                                            <div className="font-serif font-bold text-base text-[#2C241E] truncate">{parent.name}</div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setBulkCatId(String(parent.id));
                                                setTab('bulk_upload');
                                            }}
                                            className="text-[11px] font-semibold text-[#7A4B2A] hover:underline"
                                        >
                                            Bulk Upload
                                        </button>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {(parent.children || []).map((child) => (
                                            <button
                                                key={child.id}
                                                type="button"
                                                onClick={() => {
                                                    setProdForm((p) => ({ ...p, category_id: String(child.id) }));
                                                    setBulkCatId(String(child.id));
                                                    setTab('add_product');
                                                }}
                                                className="inline-flex items-center gap-1.5 text-xs px-3 py-1.5 rounded-xl bg-white border border-[#E6DDD0] text-[#2C241E] hover:border-[#2E4F3E] hover:text-[#2E4F3E] transition"
                                            >
                                                <img
                                                    src={child.image_path || parent.image_path || '/images/craft-placeholder.svg'}
                                                    alt={child.name}
                                                    className="w-4 h-4 rounded object-cover border border-[#E6DDD0] bg-[#FAF6F0]"
                                                />
                                                <span>{child.name}</span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {tab === 'orders' && (
                    <div className="space-y-4">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-4 sm:p-5 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="font-serif text-2xl font-bold">My Studio Orders — Accept &amp; Ready to Pick</h2>
                                <p className="text-xs text-[#6B5B4D]">
                                    Accept incoming customer orders and mark them Ready to Pick once packed. Courier dispatch, transit, delivery, and returns are managed on the Admin side.
                                </p>
                            </div>
                        </div>

                        <ServerDataTable
                            endpoint="/vendor/orders"
                            extraParams={orderStatusFilter ? { status: orderStatusFilter } : {}}
                            refreshKey={tableRefresh}
                            searchPlaceholder="Search sub-order #, main order #, status..."
                            emptyText="No orders received yet."
                            selectable
                            selectedIds={selectedOrderIds}
                            onSelectionChange={setSelectedOrderIds}
                            bulkBar={
                                <div className="flex flex-wrap items-center justify-between gap-2 w-full">
                                    <div className="text-xs font-bold text-[#2C241E]">
                                        {selectedOrderIds.length} order(s) selected
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {[
                                            ['confirmed', 'Accept Orders', 'bg-[#2E4F3E] text-white hover:bg-[#233d30]'],
                                            ['processing', 'Mark Ready to Pick', 'bg-amber-600 text-white hover:bg-amber-700'],
                                        ].map(([st, lbl, cls]) => (
                                            <button
                                                key={st}
                                                type="button"
                                                disabled={bulkActionBusy}
                                                onClick={async () => {
                                                    setBulkActionBusy(true);
                                                    try {
                                                        const { data } = await api.post('/vendor/orders/bulk-action', {
                                                            vendor_order_ids: selectedOrderIds,
                                                            status: st,
                                                        });
                                                        notify(data.message || 'Orders updated!');
                                                        setSelectedOrderIds([]);
                                                        loadAll();
                                                    } catch (err) {
                                                        notify(err.response?.data?.message || 'Bulk order update failed.', 'error');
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
                                            disabled={bulkLabelBusy}
                                            onClick={openVendorBulkShippingLabels}
                                            className="rounded-lg border border-[#7A4B2A] bg-white px-2.5 py-1.5 text-xs font-semibold text-[#7A4B2A] hover:bg-[#FAF6F0] disabled:opacity-50"
                                        >
                                            {bulkLabelBusy ? 'Loading...' : 'Bulk Print Labels'}
                                        </button>
                                        <button
                                            type="button"
                                            disabled={bulkLabelBusy}
                                            onClick={() => downloadVendorBulkLabelsPdf(selectedOrderIds)}
                                            className="rounded-lg bg-slate-900 text-white px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-800 disabled:opacity-50 inline-flex items-center gap-1"
                                        >
                                            <Download className="w-3.5 h-3.5" /> Bulk Labels PDF
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setSelectedOrderIds([])}
                                            className="rounded-lg border border-[#D9CBB8] bg-white px-2.5 py-1.5 text-xs font-semibold text-[#5C4D40] hover:bg-[#FAF6F0]"
                                        >
                                            Clear
                                        </button>
                                    </div>
                                </div>
                            }
                            toolbarLeft={
                                <select
                                    value={orderStatusFilter}
                                    onChange={(e) => setOrderStatusFilter(e.target.value)}
                                    className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700"
                                >
                                    <option value="">All Order Statuses</option>
                                    <option value="pending">PENDING ACCEPTANCE</option>
                                    <option value="confirmed">ACCEPTED</option>
                                    <option value="processing">READY TO PICK</option>
                                    <option value="shipped">SHIPPED (ADMIN)</option>
                                    <option value="delivered">DELIVERED</option>
                                    <option value="return_requested">RETURN REQUESTED</option>
                                    <option value="returned">RETURNED</option>
                                    <option value="rto">RTO</option>
                                    <option value="cancelled">CANCELLED</option>
                                </select>
                            }
                            columns={[
                                {
                                    key: 'sub_order_number',
                                    label: 'Sub-Order #',
                                    sortKey: 'sub_order_number',
                                    render: (o) => (
                                        <div>
                                            <div className="font-mono font-bold text-xs text-slate-900">{o.sub_order_number}</div>
                                            <div className="text-[11px] text-[#7A4B2A] uppercase font-semibold">{o.shipment?.shipping_method || 'standard'}</div>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'customer_address',
                                    label: 'Deliver To',
                                    render: (o) => {
                                        const addr = o.order?.shipping_address_snapshot || {};
                                        return (
                                            <div className="text-xs text-[#5C4D40]">
                                                <div className="font-semibold text-slate-900">{addr.recipient_name || 'Customer'} ({addr.phone || '—'})</div>
                                                <div>{addr.city}{addr.state ? `, ${addr.state}` : ''} {addr.pincode ? `- ${addr.pincode}` : ''}</div>
                                            </div>
                                        );
                                    },
                                },
                                {
                                    key: 'shipment',
                                    label: 'Admin Courier Flow',
                                    render: (o) => {
                                        const sh = o.shipment || {};
                                        const stLabel = sh.status === 'packed' ? 'READY TO PICK' : String(sh.status || 'preparing').replace('_', ' ').toUpperCase();
                                        return (
                                            <div className="text-xs">
                                                <span className="uppercase font-semibold text-[#2E4F3E]">{stLabel}</span>
                                                <div className="text-[11px] text-slate-500">
                                                    {sh.courier_name && sh.tracking_number
                                                        ? `${sh.courier_name} • ${sh.tracking_number}`
                                                        : 'Awaiting Admin courier pickup'}
                                                </div>
                                            </div>
                                        );
                                    },
                                },
                                {
                                    key: 'status',
                                    label: 'Order Stage',
                                    sortKey: 'status',
                                    render: (o) => {
                                        const badgeCls = o.status === 'pending'
                                            ? 'bg-slate-100 text-slate-800'
                                            : o.status === 'confirmed'
                                                ? 'bg-sky-100 text-sky-800'
                                                : o.status === 'processing'
                                                    ? 'bg-amber-100 text-amber-900'
                                                    : o.status === 'shipped'
                                                        ? 'bg-indigo-100 text-indigo-800'
                                                        : o.status === 'delivered'
                                                            ? 'bg-emerald-100 text-emerald-800'
                                                            : 'bg-rose-100 text-rose-800';
                                        const label = o.status === 'pending'
                                            ? 'Pending Accept'
                                            : o.status === 'confirmed'
                                                ? 'Accepted'
                                                : o.status === 'processing'
                                                    ? 'Ready to Pick'
                                                    : o.status.replace('_', ' ');
                                        return (
                                            <span className={`inline-block rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase ${badgeCls}`}>
                                                {label}
                                            </span>
                                        );
                                    },
                                },
                                {
                                    key: 'grand_total',
                                    label: 'Bank Transfer',
                                    sortKey: 'vendor_net_amount',
                                    render: (o) => (
                                        <div>
                                            <span className="font-bold text-xs text-[#2E4F3E]">{formatINR(o.vendor_net_amount ?? o.grand_total)}</span>
                                            {Number(o.return_payout_deduction || 0) > 0 && (
                                                <div className="text-[10px] font-semibold text-rose-700">
                                                    Return Deduct: -{formatINR(o.return_payout_deduction)}
                                                </div>
                                            )}
                                        </div>
                                    ),
                                },
                                {
                                    key: 'actions',
                                    label: 'Vendor Action',
                                    headerClassName: 'text-right',
                                    cellClassName: 'text-right whitespace-nowrap',
                                    render: (o) => (
                                        <div className="inline-flex items-center gap-1.5">
                                            {o.status === 'pending' && (
                                                <button
                                                    type="button"
                                                    onClick={() => handleOrderStatus(o.id, 'confirmed')}
                                                    className="rounded-lg bg-[#2E4F3E] text-white px-3 py-1.5 text-xs font-semibold hover:bg-[#233d30]"
                                                >
                                                    Accept Order
                                                </button>
                                            )}
                                            {o.status === 'confirmed' && (
                                                <button
                                                    type="button"
                                                    onClick={() => handleOrderStatus(o.id, 'processing')}
                                                    className="rounded-lg bg-amber-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-amber-700"
                                                >
                                                    Ready to Pick
                                                </button>
                                            )}
                                            {o.status === 'processing' && (
                                                <span className="rounded-lg bg-amber-50 border border-amber-200 px-2.5 py-1 text-[11px] font-semibold text-amber-900">
                                                    Ready (Admin Pickup)
                                                </span>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => openVendorShippingLabel(o)}
                                                className="rounded-lg border border-[#7A4B2A] text-[#7A4B2A] hover:bg-[#FAF6F0] px-2.5 py-1.5 text-xs font-semibold"
                                            >
                                                Print Label
                                            </button>
                                        </div>
                                    ),
                                },
                            ]}
                        />

                        {labelOrder && (() => {
                            const lbl = labelData || {
                                sub_order_number: labelOrder.sub_order_number,
                                order_number: labelOrder.order?.order_number,
                                courier_name: labelOrder.shipment?.courier_name || 'Awaiting Admin Courier',
                                awb_number: labelOrder.shipment?.tracking_number || '',
                                api_mode: labelOrder.shipment?.api_mode || 'testing',
                                shipping_method: labelOrder.shipment?.shipping_method || 'standard',
                                courier_label_url: labelOrder.shipment?.label_url || null,
                                payment_mode: labelOrder.order?.payment_method === 'cod' ? 'COD' : 'PREPAID',
                                cod_amount: labelOrder.order?.payment_method === 'cod' ? Number(labelOrder.grand_total || 0) : 0,
                                grand_total: Number(labelOrder.grand_total || 0),
                                billable_weight_kg: Number(labelOrder.shipment?.weight_grams || 500) / 1000,
                                dimensions: { length_cm: 25, breadth_cm: 20, height_cm: 12 },
                                ship_from: {
                                    name: overview?.shop?.name || 'Riyansh Studio',
                                    address: overview?.shop?.address || overview?.shop?.city || '',
                                    city: overview?.shop?.city || '',
                                    state: overview?.shop?.state || '',
                                    pincode: overview?.shop?.pincode || '452001',
                                    phone: overview?.shop?.contact_phone || '',
                                    gstin: '',
                                },
                                ship_to: {
                                    name: labelOrder.order?.shipping_address_snapshot?.recipient_name || 'Customer',
                                    address_line_1: labelOrder.order?.shipping_address_snapshot?.address_line_1 || '',
                                    address_line_2: labelOrder.order?.shipping_address_snapshot?.address_line_2 || '',
                                    city: labelOrder.order?.shipping_address_snapshot?.city || '',
                                    state: labelOrder.order?.shipping_address_snapshot?.state || '',
                                    pincode: labelOrder.order?.shipping_address_snapshot?.pincode || '',
                                    phone: labelOrder.order?.shipping_address_snapshot?.phone || '',
                                },
                                items: (labelOrder.items || []).map((i) => ({
                                    sku: i.sku || `SKU-${i.product_id || i.id}`,
                                    name: i.product_name,
                                    hsn_code: '4420',
                                    quantity: i.quantity,
                                    line_total: Number(i.line_total || 0),
                                })),
                            };

                            return (
                                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                                    <div className="bg-white rounded-2xl border border-[#E6DDD0] max-w-2xl w-full p-5 sm:p-6 space-y-4 my-6">
                                        <div className="flex flex-wrap justify-between items-center gap-2 border-b border-[#E6DDD0] pb-3">
                                            <div>
                                                <div className="font-serif text-xl font-bold text-[#1B1C1C]">Real 4×6 Courier Shipping Label</div>
                                                <div className="text-[11px] text-[#6B5B4D]">
                                                    {lbl.sub_order_number} {lbl.awb_number ? `• AWB: ${lbl.awb_number}` : '• Packing Slip (Admin assigns AWB upon dispatch)'}
                                                </div>
                                            </div>
                                            <button type="button" onClick={() => { setLabelOrder(null); setLabelData(null); }} className="rounded-lg border border-slate-300 px-3 py-1 text-xs font-semibold hover:bg-slate-50">
                                                Close
                                            </button>
                                        </div>

                                        {labelLoading && (
                                            <div className="rounded-xl bg-amber-50 border border-amber-200 px-4 py-2.5 text-xs font-semibold text-amber-900">
                                                Fetching live courier AWB &amp; PDF shipping label...
                                            </div>
                                        )}

                                        {lbl.courier_label_url && (
                                            <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 space-y-2.5">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <div className="text-xs font-bold text-emerald-900">Official {lbl.courier_name} Shipping Label PDF Ready</div>
                                                        <div className="text-[11px] text-emerald-800">Generated directly from {lbl.courier_name} API ({lbl.awb_number}).</div>
                                                    </div>
                                                    <a
                                                        href={lbl.courier_label_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white px-3.5 py-2 text-xs font-semibold"
                                                    >
                                                        Open / Download Official PDF Label ↗
                                                    </a>
                                                </div>
                                                <iframe
                                                    title={`Official Shipping Label ${lbl.awb_number}`}
                                                    src={lbl.courier_label_url}
                                                    className="w-full h-64 rounded-lg border border-emerald-200 bg-white"
                                                />
                                            </div>
                                        )}

                                        <RealShippingLabelCard lbl={lbl} id="vendor-real-label-sheet" />

                                        <div className="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                onClick={handlePrintRealLabel}
                                                className="flex-1 rounded-full bg-[#2E4F3E] hover:bg-[#233d30] text-white py-2.5 px-4 text-xs font-semibold"
                                            >
                                                Print 4×6 Shipping Label
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => downloadSingleLabelPdf(labelOrder.id, lbl.sub_order_number)}
                                                className="rounded-full bg-slate-900 hover:bg-slate-800 text-white py-2.5 px-4 text-xs font-semibold inline-flex items-center gap-1.5"
                                            >
                                                <Download className="w-3.5 h-3.5" /> Download 4×6 PDF
                                            </button>
                                            {lbl.tracking_url && (
                                                <a
                                                    href={lbl.tracking_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="rounded-full border border-slate-300 px-4 py-2.5 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                                                >
                                                    Track AWB ↗
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            );
                        })()}

                        {bulkLabels.length > 0 && (
                            <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                                <div className="bg-white rounded-2xl border border-[#E6DDD0] max-w-3xl w-full p-5 sm:p-6 space-y-4 my-6">
                                    <div className="flex flex-wrap justify-between items-center gap-2 border-b border-[#E6DDD0] pb-3">
                                        <div>
                                            <div className="font-serif text-xl font-bold text-[#1B1C1C]">Bulk 4×6 Shipping Labels ({bulkLabels.length} Orders)</div>
                                            <div className="text-[11px] text-[#6B5B4D]">Print all selected labels on 4×6 thermal sheets or download one multi-page PDF.</div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => printLabelElement('vendor-bulk-labels-sheet', `Bulk Shipping Labels (${bulkLabels.length})`)}
                                                className="rounded-lg bg-[#2E4F3E] hover:bg-[#233d30] text-white px-3.5 py-2 text-xs font-semibold"
                                            >
                                                Print All Labels ({bulkLabels.length})
                                            </button>
                                            <button
                                                type="button"
                                                disabled={bulkLabelBusy}
                                                onClick={() => downloadVendorBulkLabelsPdf(bulkLabels.map((l) => l.vendor_order_id))}
                                                className="rounded-lg bg-slate-900 hover:bg-slate-800 text-white px-3.5 py-2 text-xs font-semibold inline-flex items-center gap-1.5 disabled:opacity-50"
                                            >
                                                <Download className="w-3.5 h-3.5" /> {bulkLabelBusy ? 'Preparing PDF...' : 'Download Bulk PDF'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setBulkLabels([])}
                                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50"
                                            >
                                                Close
                                            </button>
                                        </div>
                                    </div>

                                    {bulkLabels.some((l) => l.courier_label_url) && (
                                        <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3 space-y-1.5 text-xs">
                                            <div className="font-bold text-emerald-900">Official Courier PDF Labels Available:</div>
                                            <div className="flex flex-wrap gap-2">
                                                {bulkLabels.filter((l) => l.courier_label_url).map((l) => (
                                                    <a
                                                        key={l.vendor_order_id}
                                                        href={l.courier_label_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="rounded bg-white border border-emerald-300 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-100"
                                                    >
                                                        {l.sub_order_number} ({l.awb_number}) ↗
                                                    </a>
                                                ))}
                                            </div>
                                        </div>
                                    )}

                                    <div id="vendor-bulk-labels-sheet" className="max-h-[65vh] overflow-y-auto space-y-5 pr-1">
                                        {bulkLabels.map((lbl) => (
                                            <RealShippingLabelCard key={lbl.vendor_order_id} lbl={lbl} id={`vendor-bulk-label-${lbl.vendor_order_id}`} />
                                        ))}
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {tab === 'customers' && (
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-3">
                        <h2 className="font-serif text-2xl font-bold">My Shop Customers</h2>
                        {customers.map((c) => (
                            <div key={c.id} className="flex justify-between text-sm py-2 border-b border-[#F3ECE1]">
                                <span>{c.name} ({c.city || 'India'})</span>
                                <span>{c.orders_count} orders • {formatINR(c.total_spent)}</span>
                            </div>
                        ))}
                    </div>
                )}

                {tab === 'reports' && (
                    <div className="space-y-6">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-serif text-2xl font-bold">Sales Reports &amp; Payout Balance</h2>
                                <button
                                    type="button"
                                    onClick={async () => {
                                        try {
                                            const res = await api.get('/vendor/reports/gst-csv', { responseType: 'blob' });
                                            const url = URL.createObjectURL(res.data);
                                            const a = document.createElement('a');
                                            a.href = url;
                                            a.download = 'vendor-gst-payout-statement.csv';
                                            a.click();
                                            URL.revokeObjectURL(url);
                                        } catch {
                                            notify('Could not export GST CSV statement.', 'error');
                                        }
                                    }}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-[#2E4F3E] text-[#2E4F3E] px-4 py-2 text-xs font-semibold hover:bg-[#FAF6F0]"
                                >
                                    <Download className="w-3.5 h-3.5" /> Export GST / Payout CSV
                                </button>
                            </div>
                            <div className="grid grid-cols-2 sm:grid-cols-5 gap-4 text-sm">
                                <div className="p-4 rounded-xl bg-[#FAF6F0]"><div>Gross Sales</div><div className="font-bold text-lg">{formatINR(report?.summary?.gross_sales)}</div></div>
                                <div className="p-4 rounded-xl bg-[#FAF6F0]"><div>Delivered Net</div><div className="font-bold text-lg text-[#2E4F3E]">{formatINR(payoutData?.delivered_earned ?? report?.summary?.net_earnings)}</div></div>
                                <div className="p-4 rounded-xl bg-rose-50 border border-rose-200"><div className="text-rose-800">Return Ship+GST Minus</div><div className="font-bold text-lg text-rose-700">-{formatINR(payoutData?.return_deductions ?? report?.summary?.return_deductions ?? 0)}</div></div>
                                <div className="p-4 rounded-xl bg-emerald-50 border border-emerald-200"><div className="text-emerald-900">Available Payout</div><div className="font-bold text-lg text-emerald-800">{formatINR(payoutData?.available_balance ?? 0)}</div></div>
                                <div className="p-4 rounded-xl bg-[#FAF6F0]"><div>Delivered / Returned</div><div className="font-bold text-lg">{report?.summary?.delivered_orders || 0} / {report?.summary?.returned_orders || 0}</div></div>
                            </div>
                        </div>

                        {(payoutData?.return_deduction_orders || []).length > 0 && (
                            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-3">
                                <h3 className="font-serif text-lg font-bold text-rose-800">
                                    Returned Shipped Orders — Shipping &amp; GST Deductions (Subtracted from Payout)
                                </h3>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="bg-[#FAF6F0] text-[#5C4D40]">
                                            <tr>
                                                <th className="p-2.5">Sub-Order #</th>
                                                <th className="p-2.5">Forward Ship</th>
                                                <th className="p-2.5">Return Ship</th>
                                                <th className="p-2.5">GST Code &amp; %</th>
                                                <th className="p-2.5">GST Amount</th>
                                                <th className="p-2.5 text-right">Payout Minus</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-[#F3ECE1]">
                                            {payoutData.return_deduction_orders.map((ro) => (
                                                <tr key={ro.id}>
                                                    <td className="p-2.5 font-mono font-bold">{ro.sub_order_number}</td>
                                                    <td className="p-2.5">{formatINR(ro.return_forward_shipping)}</td>
                                                    <td className="p-2.5">{formatINR(ro.return_reverse_shipping)}</td>
                                                    <td className="p-2.5 font-semibold">SAC {ro.return_gst_sac_code || '996511'} ({ro.return_gst_percent}%)</td>
                                                    <td className="p-2.5">{formatINR(ro.return_gst_amount)}</td>
                                                    <td className="p-2.5 text-right font-bold text-rose-700">-{formatINR(ro.return_payout_deduction)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}

                        {payoutData?.payouts_enabled && (
                            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4">
                                <h3 className="font-serif text-lg font-bold">Request Vendor Payout</h3>
                                <form
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        try {
                                            const { data } = await api.post('/vendor/payouts', payoutForm);
                                            notify(data.message || 'Payout requested!');
                                            setPayoutForm({ amount: '', payout_method: 'bank_transfer', vendor_notes: '' });
                                            loadTabResources('reports');
                                        } catch (err) {
                                            notify(err.response?.data?.message || 'Could not request payout', 'error');
                                        }
                                    }}
                                    className="grid grid-cols-1 sm:grid-cols-4 gap-3"
                                >
                                    <input
                                        required
                                        type="number"
                                        min={100}
                                        step="any"
                                        placeholder="Amount (min ₹100)"
                                        value={payoutForm.amount}
                                        onChange={(e) => setPayoutForm({ ...payoutForm, amount: e.target.value })}
                                        className="rounded-xl border border-[#D9CBB8] px-3 py-2 text-xs"
                                    />
                                    <select
                                        value={payoutForm.payout_method}
                                        onChange={(e) => setPayoutForm({ ...payoutForm, payout_method: e.target.value })}
                                        className="rounded-xl border border-[#D9CBB8] px-3 py-2 text-xs bg-white"
                                    >
                                        <option value="bank_transfer">Bank Transfer (NEFT/IMPS)</option>
                                        <option value="upi">UPI</option>
                                    </select>
                                    <input
                                        placeholder="Notes (optional)"
                                        value={payoutForm.vendor_notes}
                                        onChange={(e) => setPayoutForm({ ...payoutForm, vendor_notes: e.target.value })}
                                        className="rounded-xl border border-[#D9CBB8] px-3 py-2 text-xs"
                                    />
                                    <button type="submit" className="rounded-full bg-[#10271D] text-white px-4 py-2 text-xs font-semibold hover:bg-[#2E4F3E]">
                                        Request Payout
                                    </button>
                                </form>
                            </div>
                        )}
                    </div>
                )}

                {tab === 'notifications' && (
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-3">
                        <div className="flex justify-between items-center">
                            <h2 className="font-serif text-2xl font-bold">Notifications</h2>
                            <button onClick={() => api.post('/vendor/notifications/read').then(loadAll)} className="text-xs font-semibold text-[#2E4F3E] underline">Mark All Read</button>
                        </div>
                        {notifications.map((n) => (
                            <div key={n.id} className="p-3.5 rounded-xl bg-[#FAF6F0] border border-[#E6DDD0] text-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-start gap-3">
                                    {(n.data?.meta?.poster_image || n.data?.meta?.banner_image) && (
                                        <img src={n.data.meta.poster_image || n.data.meta.banner_image} alt="" className="w-16 h-20 rounded-lg object-cover border border-[#E6DDD0] shrink-0" />
                                    )}
                                    <div>
                                        <div className="font-semibold text-[#1B1C1C]">{n.data?.title}</div>
                                        <div className="text-xs text-[#5C4D40] mt-0.5">{n.data?.message}</div>
                                    </div>
                                </div>
                                {n.data?.category === 'event' && (
                                    <button
                                        type="button"
                                        onClick={() => setTab('events')}
                                        className="rounded-lg bg-[#765438] text-white px-4 py-2 text-xs font-semibold shrink-0 hover:bg-[#5F4026]"
                                    >
                                        Join Event &amp; Add Products →
                                    </button>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                {tab === 'profile' && (
                    <div className="space-y-5">
                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                try {
                                    await api.put('/vendor/profile', vendorProfileForm);
                                    notify('Vendor profile & bank payout details updated cleanly!');
                                    await refreshMe();
                                    loadOverview();
                                } catch (err) {
                                    notify(err.response?.data?.message || 'Unable to update vendor profile', 'error');
                                }
                            }}
                            className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4"
                        >
                            <div>
                                <h2 className="font-serif text-2xl font-bold">Vendor Profile &amp; Payout Details</h2>
                                <p className="text-xs text-[#6B5B4D]">Update owner contact, workshop address, tax IDs, and Bank / UPI settlement account details.</p>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">Full Name *</label>
                                    <input required value={vendorProfileForm.full_name} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, full_name: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">Business / Studio Name *</label>
                                    <input required value={vendorProfileForm.business_name} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, business_name: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">Business Address *</label>
                                    <input required value={vendorProfileForm.business_address} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, business_address: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                </div>
                                <IndiaStateCitySelect
                                    required
                                    compact
                                    stateValue={vendorProfileForm.state}
                                    cityValue={vendorProfileForm.city}
                                    onBothChange={(st, ct) => setVendorProfileForm({ ...vendorProfileForm, state: st, city: ct })}
                                    onStateChange={(st) => setVendorProfileForm({ ...vendorProfileForm, state: st })}
                                    onCityChange={(ct) => setVendorProfileForm({ ...vendorProfileForm, city: ct })}
                                    inputClassName="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-sm"
                                    containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3"
                                />
                                <div className="sm:col-span-2">
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">PIN Code *</label>
                                    <input required maxLength={6} value={vendorProfileForm.pincode} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, pincode: e.target.value.replace(/\D/g, '') })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 font-mono" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">GSTIN</label>
                                    <input value={vendorProfileForm.gstin} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, gstin: e.target.value.toUpperCase() })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 font-mono" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">PAN Number</label>
                                    <input value={vendorProfileForm.pan_number} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, pan_number: e.target.value.toUpperCase() })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 font-mono" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">Bank Account Holder Name</label>
                                    <input value={vendorProfileForm.bank_account_name} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, bank_account_name: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">Bank Account Number</label>
                                    <input value={vendorProfileForm.bank_account_number} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, bank_account_number: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 font-mono" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">Bank IFSC</label>
                                    <input value={vendorProfileForm.bank_ifsc} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, bank_ifsc: e.target.value.toUpperCase() })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 font-mono" />
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-[#5C4D40] mb-1">UPI ID</label>
                                    <input value={vendorProfileForm.upi_id} onChange={(e) => setVendorProfileForm({ ...vendorProfileForm, upi_id: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                </div>
                            </div>
                            <button type="submit" className="rounded-xl bg-[#2E4F3E] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#1D3729]">
                                Save Vendor Profile
                            </button>
                        </form>

                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                try {
                                    await api.post('/auth/change-password', vendorPwdForm);
                                    setVendorPwdForm({ current_password: '', password: '', password_confirmation: '' });
                                    notify('Vendor password updated cleanly and other sessions signed out!');
                                } catch (err) {
                                    notify(err.response?.data?.message || 'Unable to change password', 'error');
                                }
                            }}
                            className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4"
                        >
                            <div>
                                <div className="font-serif text-lg font-bold text-[#1B1C1C]">Change Account Password</div>
                                <div className="text-xs text-[#5C4D40]">Update your login password and automatically sign out older sessions.</div>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                                <input required type="password" placeholder="Current Password *" value={vendorPwdForm.current_password} onChange={(e) => setVendorPwdForm({ ...vendorPwdForm, current_password: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                <input required type="password" placeholder="New Password (8+ chars) *" value={vendorPwdForm.password} onChange={(e) => setVendorPwdForm({ ...vendorPwdForm, password: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                <input required type="password" placeholder="Confirm New Password *" value={vendorPwdForm.password_confirmation} onChange={(e) => setVendorPwdForm({ ...vendorPwdForm, password_confirmation: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <button type="submit" className="rounded-xl bg-[#10271D] text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider">
                                    Update Password
                                </button>
                                <button
                                    type="button"
                                    onClick={async () => {
                                        try {
                                            await api.post('/auth/logout-all');
                                        } catch {
                                            // ignore
                                        }
                                        localStorage.removeItem('rl_token');
                                        window.location.href = '/login';
                                    }}
                                    className="rounded-xl border border-rose-300 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                >
                                    Sign Out All Devices
                                </button>
                            </div>
                        </form>

                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                if (!vendorDeleteForm.current_password) return;
                                if (!window.confirm('Are you sure you want to permanently delete your Vendor Account, deactivate your Shop, and delist your products?')) {
                                    return;
                                }
                                setVendorDeletingAccount(true);
                                try {
                                    const res = await api.post('/auth/delete-account', vendorDeleteForm);
                                    localStorage.removeItem('rl_token');
                                    await refreshMe();
                                    notify(res.data?.message || 'Vendor account & profile deleted cleanly.');
                                    navigate('/login');
                                } catch (err) {
                                    notify(err.response?.data?.message || 'Unable to delete vendor account.', 'error');
                                } finally {
                                    setVendorDeletingAccount(false);
                                }
                            }}
                            className="rounded-2xl border border-rose-200 bg-rose-50/50 p-6 space-y-4"
                        >
                            <div>
                                <div className="font-serif text-lg font-bold text-rose-900">Delete Vendor Account &amp; Profile</div>
                                <div className="text-xs text-rose-700">
                                    Permanently close your vendor profile, deactivate your storefront, delist active catalog items, and revoke all sessions. Enter your current password to confirm.
                                </div>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <input
                                    required
                                    type="password"
                                    placeholder="Confirm Current Password *"
                                    value={vendorDeleteForm.current_password}
                                    onChange={(e) => setVendorDeleteForm({ ...vendorDeleteForm, current_password: e.target.value })}
                                    className="rounded-xl border border-rose-200 bg-white px-3 py-2"
                                />
                                <input
                                    placeholder="Closure reason (optional)"
                                    value={vendorDeleteForm.reason}
                                    onChange={(e) => setVendorDeleteForm({ ...vendorDeleteForm, reason: e.target.value })}
                                    className="rounded-xl border border-rose-200 bg-white px-3 py-2"
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={vendorDeletingAccount}
                                className="rounded-xl bg-rose-700 text-white px-5 py-2 text-xs font-semibold uppercase tracking-wider hover:bg-rose-800 disabled:opacity-60"
                            >
                                {vendorDeletingAccount ? 'Closing Account...' : 'Delete Vendor Account & Close Shop'}
                            </button>
                        </form>
                    </div>
                )}

                {tab === 'kyc' && (
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4">
                        <h2 className="font-serif text-2xl font-bold">KYC Documents (Status: {vendor?.kyc_status})</h2>
                        <form onSubmit={handleUploadKyc} className="flex flex-wrap gap-3 items-center">
                            <select value={kycType} onChange={(e) => setKycType(e.target.value)} className="rounded-xl border border-[#D9CBB8] px-3 py-2 text-sm">
                                <option value="PAN Card">PAN Card</option>
                                <option value="GST Certificate">GST Certificate</option>
                                <option value="Aadhaar / Address Proof">Aadhaar / Address Proof</option>
                            </select>
                            <input type="file" accept=".pdf,image/*" onChange={(e) => setKycFile(e.target.files[0])} className="text-xs" />
                            <button type="submit" className="rounded-full bg-[#2E4F3E] text-white px-5 py-2 text-xs font-semibold">Upload KYC</button>
                        </form>
                        <div className="space-y-2">
                            {kycDocs.map((d) => (
                                <div key={d.id} className="flex justify-between text-xs p-3 rounded-xl bg-[#FAF6F0]">
                                    <span>{d.document_type} ({d.original_name})</span>
                                    <span className="uppercase font-semibold">{d.status}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {tab === 'support' && (
                    <HelpDeskPanel
                        role="vendor"
                        endpointBase="/vendor/support"
                        tickets={tickets}
                        onTicketsChange={setTickets}
                    />
                )}

                {tab === 'inventory' && (
                    <VendorInventoryPanel notify={notify} />
                )}

                {tab === 'returns' && (
                    <VendorReturnsPanel notify={notify} onChanged={loadAll} />
                )}
                </div>
            </main>
            {renderFrontImageUploadModal()}
        </div>
    );
}
