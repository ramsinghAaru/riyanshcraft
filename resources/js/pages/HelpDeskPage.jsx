import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    CheckCircle2,
    ChevronDown,
    Clock,
    HelpCircle,
    LifeBuoy,
    Mail,
    MapPin,
    Package,
    Search,
    Send,
    ShieldCheck,
    Store,
    Truck,
} from 'lucide-react';
import api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta } from '../utils/seo';

const WEB_TOPICS = [
    {
        id: 'buyer',
        icon: Truck,
        title: 'Customers: Buying, Free Shipping & Returns',
        desc: 'Free (₹0.00) checkout shipping, MRP-safe pricing, Store Wallet, 6-step tracking & 7-day replacements.',
        articles: [
            {
                q: 'How do pricing & Free Checkout Shipping (₹0.00) work for customers?',
                a: 'Shipping allocation (₹70 base) and marketplace commission are built directly into the GST-inclusive Website Sale Price (capped strictly at or below Regular MRP). At checkout you see Free Shipping (₹0.00) with zero hidden delivery add-ons.',
            },
            {
                q: 'How does Customer Registration & Store Wallet work?',
                a: 'Register via Customer Sign Up (/register/customer) with your 18+ Date of Birth, mobile number, and email. Eligible return refunds can be credited directly to your Store Wallet for instant checkout savings.',
            },
            {
                q: 'How can I track multi-atelier orders, cancel, or request a 7-day return?',
                a: 'Multi-vendor carts split into per-workshop sub-orders with 6 live steps on Order Tracker (/track-order) and My Account (/account). You can cancel before dispatch, download GST Tax Invoices, or request a 7-day replacement for transit damage or defects.',
            },
        ],
    },
    {
        id: 'vendor',
        icon: Store,
        title: 'Vendors: Registration, 6 kg Limit & Bank Payouts',
        desc: 'Zero-subscription KYC onboarding, 6 kg weight cap, Bank Transfer Amount & ₹157 return settlement.',
        articles: [
            {
                q: 'What is the Vendor Registration & Atelier Approval process?',
                a: 'Submit your 18+ owner details, workshop address/PIN, optional GSTIN/PAN, and KYC document (PAN / GST / Aadhaar) at Open Your Atelier (/register/vendor) and verify your email via 6-digit OTP. Once approved by Super Admin, your storefront publishes immediately with ₹0 monthly subscription fee.',
            },
            {
                q: 'How do product weight limits (6 kg), Sale Price & Bank Transfer Amount work?',
                a: 'Vendors may upload handcrafted items weighing up to 6 kg (6,000 g). You enter Regular MRP and your Platform Sale Price (must be < MRP); Commission and Shipping are deducted from the Sale Price so Vendor Studio clearly displays your net Bank Transfer Amount.',
            },
            {
                q: 'How do dispatch labels (4×6 PDF) and the ₹157 return deduction work?',
                a: 'Accept incoming orders, mark consignments Ready to Pick, and print 4×6 shipping labels PDF — platform-managed logistics handles pickup and doorstep tracking. Delivered orders credit your Bank Transfer balance; post-dispatch customer returns deduct a fixed ₹157 return logistics fee.',
            },
        ],
    },
    {
        id: 'care',
        icon: ShieldCheck,
        title: 'Security, Payments, DPDP & Craft Care',
        desc: 'Encrypted online checkout, API rate limits ("limit of hit"), DPDP data protection, and material care.',
        articles: [
            {
                q: 'How are online payments, account security & DPDP privacy protected?',
                a: 'Online UPI, Cards, and NetBanking run through an encrypted PCI-DSS compliant gateway with zero card/PIN storage and automatic prepaid savings. riyanshliving.in enforces DPDP Act 2023 consent, role-scoped token expiry, OTP/login lockouts, and tiered request rate limits.',
            },
            {
                q: 'How should solid Sheesham & Teak decor be maintained?',
                a: 'Wipe gently with a dry or slightly damp soft cotton cloth and apply cold-pressed beeswax or teak oil every 6 months to preserve natural grain.',
            },
            {
                q: 'How should handmade cotton macrame wall hangings be cleaned?',
                a: 'Lightly dust with a soft brush or hand-vacuum attachment; spot clean with mild soap water if needed without wringing the hand-knotted cords.',
            },
        ],
    },
];

const ALL_CATEGORIES = [
    'Order & Delivery Tracking',
    'Returns & Replacements',
    'Vendor Onboarding & KYC',
    'Platform Charges & Billing',
    'Product Care & Provenance',
    'General Inquiry',
];

export default function HelpDeskPage() {
    const { user, platform, notify } = useAuth();
    const [faqs, setFaqs] = useState([]);
    const [livePlatform, setLivePlatform] = useState(platform);
    const [searchText, setSearchText] = useState('');
    const [topicFilter, setTopicFilter] = useState('all');
    const [openIdx, setOpenIdx] = useState('0-0');
    const [submitting, setSubmitting] = useState(false);
    const [createdTicket, setCreatedTicket] = useState(null);

    const [form, setForm] = useState({
        guest_name: '',
        guest_email: '',
        guest_phone: '',
        category: ALL_CATEGORIES[0],
        priority: 'normal',
        subject: '',
        message: '',
    });

    useEffect(() => {
        applySeoMeta({
            title: 'Web Help Desk & Customer Care — RIYANSH LIVING',
            description: 'Get assistance with orders, courier tracking, returns, vendor onboarding, or Indian E-Commerce compliance grievances.',
            keywords: 'help desk, FAQ, customer care, vendor support, grievance redressal, Riyansh Living',
            canonicalPath: '/help-desk',
        });
        api.get('/help-desk')
            .then(({ data }) => {
                setFaqs(data.faqs || []);
                if (data.platform) setLivePlatform(data.platform);
            })
            .catch(() => {});
    }, []);

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSubmitting(true);
        try {
            const payload = user
                ? {
                    category: form.category,
                    priority: form.priority,
                    subject: form.subject,
                    message: form.message,
                }
                : form;

            const { data } = await api.post('/help-desk/tickets', payload);
            setCreatedTicket(data.ticket);
            setForm({
                guest_name: '',
                guest_email: '',
                guest_phone: '',
                category: ALL_CATEGORIES[0],
                priority: 'normal',
                subject: '',
                message: '',
            });
            notify(`Help Desk ticket ${data.ticket?.ticket_number || ''} created!`);
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to submit ticket. Please verify required fields.', 'error');
        } finally {
            setSubmitting(false);
        }
    };

    const qLower = searchText.trim().toLowerCase();
    const visibleTopics = WEB_TOPICS.filter((t) => topicFilter === 'all' || t.id === topicFilter)
        .map((t) => ({
            ...t,
            articles: t.articles.filter(
                (a) => !qLower || a.q.toLowerCase().includes(qLower) || a.a.toLowerCase().includes(qLower),
            ),
        }))
        .filter((t) => t.articles.length > 0 || !qLower);

    const visibleCmsFaqs = faqs.filter(
        (f) => !qLower || String(f.title || '').toLowerCase().includes(qLower) || String(f.content || '').toLowerCase().includes(qLower),
    );

    const panelLink = user?.primary_role === 'vendor' ? '/vendor/dashboard' : '/account?tab=support';

    return (
        <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 space-y-10">
            {/* Breadcrumb */}
            <nav className="flex items-center gap-2 text-[11px] uppercase tracking-[0.14em] text-[#727974]">
                <Link to="/" className="hover:text-[#10271D]">Home</Link>
                <span>/</span>
                <span className="text-[#765438] font-semibold">Web Help Desk</span>
            </nav>

            {/* Hero Search Banner */}
            <section className="rounded-3xl bg-[#10271D] text-white p-8 sm:p-12 relative overflow-hidden">
                <div className="max-w-3xl space-y-4 relative z-10">
                    <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 text-[#CEE9D9] text-[10px] font-bold uppercase tracking-[0.18em]">
                        <LifeBuoy className="w-3.5 h-3.5" /> Web Help Desk &amp; Concierge
                    </div>
                    <h1 className="font-serif text-3xl sm:text-5xl font-semibold leading-tight">
                        How can our Studio Desk assist you today?
                    </h1>
                    <p className="text-xs sm:text-sm text-white/80 max-w-2xl leading-relaxed">
                        Search shipping guides, pricing &amp; return rules, vendor onboarding steps, and material care — or raise a direct support ticket.{' '}
                        <Link to="/pages/how-it-works" className="underline text-[#CEE9D9] font-semibold hover:text-white">
                            Read How It Works &amp; Registration Process →
                        </Link>
                    </p>
                    <div className="relative max-w-xl pt-2">
                        <Search className="w-4 h-4 text-[#727974] absolute left-4 top-1/2 -translate-y-1/2 mt-1" />
                        <input
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                            placeholder="Search shipping, returns, vendor KYC, GST invoices, macrame care..."
                            className="w-full rounded-xl bg-white text-[#1B1C1C] pl-11 pr-4 py-3.5 text-sm placeholder:text-[#727974] focus:outline-none shadow-lg"
                        />
                    </div>
                </div>
            </section>

            {/* Quick Portal Links */}
            <section className="grid grid-cols-1 md:grid-cols-3 gap-5">
                <Link to={user ? panelLink : '/account?tab=support'} className="artisanal-card rounded-2xl p-6 hover:border-[#10271D]/40 transition space-y-2">
                    <img src="/images/icons/orders.png" alt="" className="w-10 h-10 rounded-xl object-contain" />
                    <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Buyer Help Desk</h2>
                    <p className="text-xs text-[#424844]">Track orders, inspect AWB courier milestones, and manage returns inside your Customer Portal.</p>
                </Link>

                <Link to={user?.primary_role === 'vendor' ? '/vendor/dashboard' : '/register/vendor'} className="artisanal-card rounded-2xl p-6 hover:border-[#765438]/50 transition space-y-2">
                    <img src="/images/icons/shops.png" alt="" className="w-10 h-10 rounded-xl object-contain" />
                    <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Vendor Studio &amp; Guide</h2>
                    <p className="text-xs text-[#424844]">Get help with KYC onboarding, 6 kg listing rules, 4×6 label dispatches, Bank Transfer payouts, and ₹157 return settlements.</p>
                </Link>

                <a href="#web-ticket-form" className="artisanal-card rounded-2xl p-6 hover:border-[#10271D]/40 transition space-y-2">
                    <img src="/images/icons/support.png" alt="" className="w-10 h-10 rounded-xl object-contain" />
                    <h2 className="font-serif text-xl font-semibold text-[#1B1C1C]">Submit Direct Ticket</h2>
                    <p className="text-xs text-[#424844]">Receive a tracked TKT reference ID with responses straight from Indore Studio Operations.</p>
                </a>
            </section>

            {/* Knowledge Base + Web Ticket Form */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                {/* Left 7 Cols: Searchable FAQs & Guides */}
                <div className="lg:col-span-7 space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">Knowledge Base</div>
                            <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">Frequently Asked Questions</h2>
                        </div>
                        <div className="flex flex-wrap gap-1.5">
                            {[
                                ['all', 'All Topics'],
                                ['buyer', 'Buyers'],
                                ['vendor', 'Artisans'],
                                ['care', 'Craft Care'],
                            ].map(([id, lbl]) => (
                                <button
                                    key={id}
                                    type="button"
                                    onClick={() => setTopicFilter(id)}
                                    className={`px-3.5 py-1.5 rounded-lg text-xs font-semibold transition ${
                                        topicFilter === id ? 'bg-[#10271D] text-white' : 'bg-[#F6F3F2] text-[#424844] hover:text-[#10271D]'
                                    }`}
                                >
                                    {lbl}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="space-y-4">
                        {visibleTopics.map((group, gIdx) => {
                            const Icon = group.icon;
                            return (
                                <div key={group.id} className="artisanal-card rounded-2xl p-6 space-y-3">
                                    <div className="flex items-center gap-3 pb-2 border-b border-[#F0EDED]">
                                        <div className="w-9 h-9 rounded-lg bg-[#FCF9F8] border border-[#E9DFD0] text-[#765438] flex items-center justify-center shrink-0">
                                            <Icon className="w-4 h-4" />
                                        </div>
                                        <div>
                                            <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">{group.title}</h3>
                                            <p className="text-xs text-[#424844]">{group.desc}</p>
                                        </div>
                                    </div>
                                    <div className="divide-y divide-[#F0EDED]">
                                        {group.articles.map((art, aIdx) => {
                                            const key = `${gIdx}-${aIdx}`;
                                            const isOpen = openIdx === key;
                                            return (
                                                <div key={key} className="py-3">
                                                    <button
                                                        type="button"
                                                        onClick={() => setOpenIdx(isOpen ? '' : key)}
                                                        className="w-full flex items-center justify-between gap-3 text-left text-sm font-semibold text-[#1B1C1C]"
                                                    >
                                                        <span>{art.q}</span>
                                                        <ChevronDown className={`w-4 h-4 text-[#765438] shrink-0 transition-transform ${isOpen ? 'rotate-180' : ''}`} />
                                                    </button>
                                                    {isOpen && (
                                                        <p className="mt-2 text-xs sm:text-sm text-[#424844] leading-relaxed">{art.a}</p>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            );
                        })}

                        {visibleCmsFaqs.length > 0 && (
                            <div className="artisanal-card rounded-2xl p-6 space-y-3">
                                <div className="flex items-center gap-2">
                                    <HelpCircle className="w-4 h-4 text-[#10271D]" />
                                    <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">Marketplace Policy FAQs</h3>
                                </div>
                                <div className="divide-y divide-[#F0EDED]">
                                    {visibleCmsFaqs.map((faq) => (
                                        <div key={faq.id} className="py-3 space-y-1">
                                            <div className="text-sm font-semibold text-[#10271D]">{faq.title}</div>
                                            <p className="text-xs sm:text-sm text-[#424844] whitespace-pre-line">{faq.content}</p>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                {/* Right 5 Cols: Web Support Ticket Submission + Direct Studio Info */}
                <div id="web-ticket-form" className="lg:col-span-5 space-y-6 lg:sticky lg:top-24">
                    {createdTicket && (
                        <div className="rounded-2xl bg-[#CEE9D9]/45 border border-[#10271D]/30 p-5 space-y-2.5">
                            <div className="flex items-center gap-2 text-[#10271D] font-semibold text-sm">
                                <CheckCircle2 className="w-5 h-5" />
                                <span>Help Desk Ticket Registered</span>
                            </div>
                            <p className="text-xs text-[#1B1C1C]">
                                Your ticket reference is <strong className="font-mono">{createdTicket.ticket_number}</strong>. Our Indore operations team will review and respond promptly.
                            </p>
                            {user && (
                                <Link
                                    to={user.primary_role === 'vendor' ? '/vendor/dashboard' : '/account?tab=support'}
                                    className="inline-block rounded-lg bg-[#10271D] text-white px-4 py-2 text-xs font-semibold"
                                >
                                    Track inside {user.primary_role === 'vendor' ? 'Vendor Panel' : 'Customer Portal'} →
                                </Link>
                            )}
                        </div>
                    )}

                    <form onSubmit={handleSubmit} className="artisanal-card rounded-2xl p-6 space-y-4">
                        <div>
                            <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">Online Ticket Desk</div>
                            <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Send a Message</h2>
                            {user ? (
                                <p className="text-xs text-[#10271D] font-medium mt-1">
                                    Signed in as {user.name} ({user.email}) — ticket will appear inside your account panel.
                                </p>
                            ) : (
                                <p className="text-xs text-[#424844] mt-1">
                                    No login required for general inquiries. Buyers &amp; vendors may also{' '}
                                    <Link to="/login" className="text-[#10271D] font-semibold underline">sign in</Link> for portal tracking.
                                </p>
                            )}
                        </div>

                        {!user && (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <input
                                    required
                                    placeholder="Your Full Name *"
                                    value={form.guest_name}
                                    onChange={(e) => setForm({ ...form, guest_name: e.target.value })}
                                    className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2.5 text-xs"
                                />
                                <input
                                    required
                                    type="email"
                                    placeholder="Email Address *"
                                    value={form.guest_email}
                                    onChange={(e) => setForm({ ...form, guest_email: e.target.value })}
                                    className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2.5 text-xs"
                                />
                                <input
                                    placeholder="Phone Number (Optional)"
                                    value={form.guest_phone}
                                    onChange={(e) => setForm({ ...form, guest_phone: e.target.value })}
                                    className="sm:col-span-2 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2.5 text-xs"
                                />
                            </div>
                        )}

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <select
                                value={form.category}
                                onChange={(e) => setForm({ ...form, category: e.target.value })}
                                className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2.5 text-xs font-semibold"
                            >
                                {ALL_CATEGORIES.map((c) => (
                                    <option key={c} value={c}>{c}</option>
                                ))}
                            </select>
                            <select
                                value={form.priority}
                                onChange={(e) => setForm({ ...form, priority: e.target.value })}
                                className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2.5 text-xs font-semibold"
                            >
                                <option value="low">Low Priority</option>
                                <option value="normal">Normal Priority</option>
                                <option value="high">High Priority</option>
                                <option value="urgent">Urgent Issue</option>
                            </select>
                        </div>

                        <input
                            required
                            placeholder="Subject *"
                            value={form.subject}
                            onChange={(e) => setForm({ ...form, subject: e.target.value })}
                            className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm"
                        />

                        <textarea
                            required
                            rows={4}
                            placeholder="How can our team help you?"
                            value={form.message}
                            onChange={(e) => setForm({ ...form, message: e.target.value })}
                            className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm"
                        />

                        <button
                            type="submit"
                            disabled={submitting}
                            className="w-full rounded-lg bg-[#10271D] text-white py-3 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32] disabled:opacity-60 transition"
                        >
                            {submitting ? 'Sending Ticket...' : 'Submit Ticket to Help Desk'}
                        </button>
                    </form>

                    {/* Studio Contact Details */}
                    <div className="artisanal-card rounded-2xl p-6 space-y-3 text-xs text-[#424844]">
                        <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">Central Operations Desk</div>
                        <div className="font-serif text-lg font-semibold text-[#1B1C1C]">
                            {livePlatform.admin_shop_name || 'Riyansh Craft Studio'}
                        </div>
                        <div className="flex items-center gap-2.5">
                            <LifeBuoy className="w-4 h-4 text-[#10271D] shrink-0" />
                            <span>Support strictly via Online Help Desk tickets above</span>
                        </div>
                        <div className="flex items-center gap-2.5">
                            <Mail className="w-4 h-4 text-[#10271D] shrink-0" />
                            <span>{livePlatform.support_email || 'support@anubhavorbit.co.in'}</span>
                        </div>
                        <div className="flex items-center gap-2.5">
                            <MapPin className="w-4 h-4 text-[#10271D] shrink-0" />
                            <span>{livePlatform.admin_address || '14 Ahirkhedi, Hawabangla, Indore'}</span>
                        </div>
                        <div className="flex items-center gap-2.5 pt-1 text-[#765438] font-medium">
                            <Clock className="w-4 h-4 shrink-0" />
                            <span>{livePlatform.support_hours || 'Mon–Sat • 10:00 AM – 7:00 PM IST'}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
