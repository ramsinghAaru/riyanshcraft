import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    CheckCircle2,
    ChevronDown,
    Clock,
    ExternalLink,
    HelpCircle,
    LifeBuoy,
    Mail,
    MessageSquarePlus,
    Search,
} from 'lucide-react';
import api, { formatIST } from '../api/client';
import { useAuth } from '../context/AuthContext';

const VENDOR_CATEGORIES = [
    'Pricing, Commission & Bank Payouts',
    '4x6 Labels & Courier Dispatch',
    'Returns & ₹157 Settlement',
    'Product Weight Limit (6 kg) & Approval',
    'KYC Verification & Onboarding',
    'General',
];

const CUSTOMER_CATEGORIES = [
    'Order & Delivery Tracking',
    'Returns & 7-Day Replacements',
    'Store Wallet & Referral Bonus',
    'Online Payment & GST Invoices',
    'Account & Privacy (DPDP)',
    'General',
];

const VENDOR_GUIDES = [
    {
        q: 'How quickly are newly uploaded craft products approved (max 6 kg)?',
        a: 'All newly submitted craft pieces (maximum weight 6 kg / 6,000 g per SKU) and category bulk batches are reviewed by the RIYANSH LIVING curation desk within 12–24 hours to verify photos, MRP caps, and artisanal authenticity.',
    },
    {
        q: 'How do I mark Ready to Pick and print 4×6 courier labels?',
        a: 'Open "Orders & 4×6 Shipping Labels" in Vendor Studio, accept new orders, pack securely, mark Ready to Pick, and print single or bulk 4×6 courier labels PDF while Admin coordinates pickup and AWB tracking.',
    },
    {
        q: 'How do Selling Price, Bank Transfer Amount & ₹157 return deductions work?',
        a: 'There is ₹0 monthly subscription fee. You set Regular MRP and your Selling Price (`Selling Price + Shipping + Commission <= MRP`). Delivered orders credit your Selling Price as Bank Transfer Amount; post-dispatch customer returns deduct a fixed ₹157 return logistics fee.',
    },
];

const CUSTOMER_GUIDES = [
    {
        q: 'Why does checkout show Free Shipping (₹0.00)?',
        a: 'Shipping allocation and platform commission are built cleanly into each product’s GST-inclusive Website Sale Price (never exceeding MRP), so checkout displays Free Shipping (₹0.00) with zero extra shipping fees.',
    },
    {
        q: 'How do I track my consignment or request a 7-day return?',
        a: 'Open "Order History & Tracking" in My Account (/account) or /track-order to view 6 live milestones per workshop sub-order, download Tax Invoices, or request a 7-day replacement with refund to source or instant Store Wallet credit.',
    },
    {
        q: 'How do Store Wallet & Referral rewards work?',
        a: 'Invite friends using your referral code on /register/customer — both receive ₹100 instant Store Wallet credit usable directly on future orders alongside coupons and prepaid online discounts.',
    },
];

const statusBadgeClass = (status) => {
    const s = String(status || '').toLowerCase();
    if (['resolved', 'closed'].includes(s)) return 'bg-[#CEE9D9] text-[#10271D]';
    if (s === 'in_progress') return 'bg-[#FFDCC2] text-[#765438]';
    return 'bg-white border border-[#E9DFD0] text-[#765438]';
};

const priorityBadgeClass = (priority) => {
    const p = String(priority || 'normal').toLowerCase();
    if (p === 'urgent') return 'bg-[#FFDAD6] text-[#BA1A1A]';
    if (p === 'high') return 'bg-[#FFDCC2] text-[#765438]';
    return 'bg-[#F6F3F2] text-[#424844]';
};

export default function HelpDeskPanel({
    role = 'customer',
    endpointBase = '/customer/support',
    tickets: externalTickets = null,
    onTicketsChange = null,
}) {
    const { platform, notify } = useAuth();
    const isVendor = role === 'vendor';
    const categories = isVendor ? VENDOR_CATEGORIES : CUSTOMER_CATEGORIES;
    const guides = isVendor ? VENDOR_GUIDES : CUSTOMER_GUIDES;

    const [tickets, setTickets] = useState(externalTickets || []);
    const [loading, setLoading] = useState(externalTickets === null);
    const [faqs, setFaqs] = useState([]);
    const [openGuide, setOpenGuide] = useState(0);
    const [statusFilter, setStatusFilter] = useState('all');
    const [searchText, setSearchText] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const [form, setForm] = useState({
        category: categories[0],
        priority: 'normal',
        subject: '',
        message: '',
    });

    useEffect(() => {
        if (externalTickets) {
            setTickets(externalTickets);
            setLoading(false);
        }
    }, [externalTickets]);

    const syncTickets = (next) => {
        setTickets(next);
        if (onTicketsChange) onTicketsChange(next);
    };

    useEffect(() => {
        if (externalTickets === null) {
            api.get(endpointBase)
                .then(({ data }) => syncTickets(data.tickets || []))
                .finally(() => setLoading(false));
        }
        api.get('/help-desk')
            .then(({ data }) => setFaqs(data.faqs || []))
            .catch(() => {});
    }, [endpointBase]);

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSubmitting(true);
        try {
            const { data } = await api.post(endpointBase, form);
            if (data.ticket) {
                syncTickets([data.ticket, ...tickets]);
            }
            setForm({
                category: categories[0],
                priority: 'normal',
                subject: '',
                message: '',
            });
            notify(`Help Desk ticket ${data.ticket?.ticket_number || ''} submitted!`);
        } catch (err) {
            notify(err.response?.data?.message || 'Could not submit Help Desk ticket', 'error');
        } finally {
            setSubmitting(false);
        }
    };

    const openCount = tickets.filter((t) => String(t.status || '').toLowerCase() === 'open').length;
    const inProgressCount = tickets.filter((t) => String(t.status || '').toLowerCase() === 'in_progress').length;
    const resolvedCount = tickets.filter((t) => ['resolved', 'closed'].includes(String(t.status || '').toLowerCase())).length;

    const filteredTickets = tickets.filter((t) => {
        const s = String(t.status || '').toLowerCase();
        if (statusFilter === 'open' && s !== 'open') return false;
        if (statusFilter === 'in_progress' && s !== 'in_progress') return false;
        if (statusFilter === 'resolved' && !['resolved', 'closed'].includes(s)) return false;

        if (searchText.trim()) {
            const q = searchText.trim().toLowerCase();
            return (
                String(t.ticket_number || '').toLowerCase().includes(q)
                || String(t.subject || '').toLowerCase().includes(q)
                || String(t.category || '').toLowerCase().includes(q)
                || String(t.message || '').toLowerCase().includes(q)
            );
        }
        return true;
    });

    return (
        <div className="space-y-6">
            {/* Help Desk Summary Banner */}
            <div className="artisanal-card rounded-2xl p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div className="flex items-start gap-3.5">
                    <div className="w-11 h-11 rounded-xl bg-[#10271D] text-white flex items-center justify-center shrink-0">
                        <LifeBuoy className="w-5 h-5" />
                    </div>
                    <div>
                        <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">
                            {isVendor ? 'Artisan Operations Support' : 'Patron Care & Order Concierge'}
                        </div>
                        <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">
                            {isVendor ? 'Vendor Studio Help Desk' : 'Customer Help Desk'}
                        </h2>
                        <p className="text-xs text-[#424844] mt-0.5">
                            Raise categorized tickets directly to RIYANSH LIVING administrators, track live replies, or consult quick guides.
                        </p>
                    </div>
                </div>

                <Link
                    to="/help-desk"
                    className="inline-flex items-center gap-1.5 rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2 text-xs font-semibold text-[#10271D] hover:bg-[#ECE7E2] transition shrink-0"
                >
                    <ExternalLink className="w-3.5 h-3.5" /> Public Web Help Desk
                </Link>
            </div>

            {/* 4 Ticket Stats */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3.5">
                <div className="artisanal-card rounded-xl p-4">
                    <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold">Open Tickets</div>
                    <div className="font-serif text-2xl font-semibold text-[#1B1C1C] mt-1">{openCount}</div>
                </div>
                <div className="artisanal-card rounded-xl p-4">
                    <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold">In Progress</div>
                    <div className="font-serif text-2xl font-semibold text-[#765438] mt-1">{inProgressCount}</div>
                </div>
                <div className="artisanal-card rounded-xl p-4">
                    <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold">Resolved</div>
                    <div className="font-serif text-2xl font-semibold text-[#10271D] mt-1">{resolvedCount}</div>
                </div>
                <div className="artisanal-card rounded-xl p-4">
                    <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold">Response SLA</div>
                    <div className="font-serif text-2xl font-semibold text-[#10271D] mt-1">&lt; 24 hrs</div>
                </div>
            </div>

            {/* Composer + Quick Contact */}
            <div className="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
                <form onSubmit={handleSubmit} className="xl:col-span-7 artisanal-card rounded-2xl p-6 space-y-4">
                    <div className="flex items-center gap-2">
                        <MessageSquarePlus className="w-5 h-5 text-[#10271D]" />
                        <h3 className="font-serif text-xl font-semibold text-[#1B1C1C]">Raise a New Help Desk Ticket</h3>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label className="block text-[10px] uppercase tracking-wider font-semibold text-[#727974] mb-1">
                                Department / Topic
                            </label>
                            <select
                                value={form.category}
                                onChange={(e) => setForm({ ...form, category: e.target.value })}
                                className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2.5 text-xs font-semibold text-[#1B1C1C]"
                            >
                                {categories.map((cat) => (
                                    <option key={cat} value={cat}>{cat}</option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="block text-[10px] uppercase tracking-wider font-semibold text-[#727974] mb-1">
                                Priority Level
                            </label>
                            <select
                                value={form.priority}
                                onChange={(e) => setForm({ ...form, priority: e.target.value })}
                                className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-3.5 py-2.5 text-xs font-semibold text-[#1B1C1C]"
                            >
                                <option value="low">Low — General Question</option>
                                <option value="normal">Normal — Standard Desk (24h)</option>
                                <option value="high">High — Dispatch / Billing Impact</option>
                                <option value="urgent">Urgent — Time-Sensitive Issue</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label className="block text-[10px] uppercase tracking-wider font-semibold text-[#727974] mb-1">
                            Subject *
                        </label>
                        <input
                            required
                            placeholder={isVendor ? 'e.g. Need GST invoice copy / AWB pickup delay' : 'e.g. Delivery update on RL-ORDER / custom timber care'}
                            value={form.subject}
                            onChange={(e) => setForm({ ...form, subject: e.target.value })}
                            className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm"
                        />
                    </div>

                    <div>
                        <label className="block text-[10px] uppercase tracking-wider font-semibold text-[#727974] mb-1">
                            Describe Your Request *
                        </label>
                        <textarea
                            required
                            rows={4}
                            placeholder="Share order IDs, SKU codes, or exact details so our desk resolves it on the first reply..."
                            value={form.message}
                            onChange={(e) => setForm({ ...form, message: e.target.value })}
                            className="w-full rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm"
                        />
                    </div>

                    <button
                        type="submit"
                        disabled={submitting}
                        className="rounded-lg bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32] disabled:opacity-60 transition"
                    >
                        {submitting ? 'Submitting Ticket...' : 'Submit Help Desk Ticket'}
                    </button>
                </form>

                {/* Right: Direct Helpline + Quick Guides */}
                <div className="xl:col-span-5 space-y-5">
                    <div className="rounded-2xl bg-[#10271D] text-white p-6 space-y-3.5 shadow-md">
                        <div className="text-[10px] uppercase tracking-[0.16em] text-[#CEE9D9] font-semibold">
                            Direct Desk Channels
                        </div>
                        <h4 className="font-serif text-lg font-semibold">RIYANSH LIVING Central Help Desk</h4>
                        <div className="space-y-2 text-xs text-white/85">
                            <div className="flex items-center gap-2.5">
                                <LifeBuoy className="w-4 h-4 text-[#CEE9D9] shrink-0" />
                                <span>Web Help Desk Support (Mon–Sat, 10 AM – 7 PM IST)</span>
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Mail className="w-4 h-4 text-[#CEE9D9] shrink-0" />
                                <span>{platform.support_email || 'support@anubhavorbit.co.in'}</span>
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Clock className="w-4 h-4 text-[#CEE9D9] shrink-0" />
                                <span>{platform.admin_address || '14 Ahirkhedi, Hawabangla, Indore'}</span>
                            </div>
                        </div>
                    </div>

                    <div className="artisanal-card rounded-2xl p-5 space-y-3">
                        <div className="flex items-center gap-2">
                            <HelpCircle className="w-4 h-4 text-[#765438]" />
                            <h4 className="font-serif text-base font-semibold text-[#1B1C1C]">Quick Troubleshooting</h4>
                        </div>
                        <div className="divide-y divide-[#F0EDED]">
                            {[...guides, ...faqs.slice(0, 2).map((f) => ({ q: f.title, a: f.content }))].map((item, idx) => (
                                <div key={idx} className="py-2.5">
                                    <button
                                        type="button"
                                        onClick={() => setOpenGuide(openGuide === idx ? -1 : idx)}
                                        className="w-full flex items-center justify-between gap-2 text-left text-xs font-semibold text-[#1B1C1C]"
                                    >
                                        <span>{item.q}</span>
                                        <ChevronDown className={`w-4 h-4 text-[#765438] shrink-0 transition-transform ${openGuide === idx ? 'rotate-180' : ''}`} />
                                    </button>
                                    {openGuide === idx && (
                                        <p className="mt-2 text-xs text-[#424844] leading-relaxed">{item.a}</p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>

            {/* Ticket History */}
            <div className="artisanal-card rounded-2xl p-5 sm:p-6 space-y-4">
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div>
                        <h3 className="font-serif text-xl font-semibold text-[#1B1C1C]">Your Help Desk Tickets ({tickets.length})</h3>
                        <p className="text-xs text-[#424844]">Track active conversations and official responses from our concierge desk.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex flex-wrap gap-1">
                            {[
                                ['all', 'All'],
                                ['open', 'Open'],
                                ['in_progress', 'In Progress'],
                                ['resolved', 'Resolved'],
                            ].map(([fKey, fLbl]) => (
                                <button
                                    key={fKey}
                                    type="button"
                                    onClick={() => setStatusFilter(fKey)}
                                    className={`px-3 py-1.5 rounded-lg text-[11px] font-semibold transition ${
                                        statusFilter === fKey
                                            ? 'bg-[#10271D] text-white'
                                            : 'bg-[#F6F3F2] text-[#424844] hover:text-[#10271D]'
                                    }`}
                                >
                                    {fLbl}
                                </button>
                            ))}
                        </div>
                        <div className="relative">
                            <Search className="w-3.5 h-3.5 text-[#727974] absolute left-2.5 top-1/2 -translate-y-1/2" />
                            <input
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder="Filter tickets..."
                                className="rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] pl-8 pr-3 py-1.5 text-xs w-44"
                            />
                        </div>
                    </div>
                </div>

                {loading ? (
                    <div className="py-8 text-center text-xs text-[#424844]">Loading Help Desk tickets...</div>
                ) : filteredTickets.length === 0 ? (
                    <div className="rounded-xl bg-[#FCF9F8] border border-dashed border-[#E9DFD0] p-8 text-center text-xs text-[#424844]">
                        {tickets.length === 0 ? 'No Help Desk tickets raised yet.' : 'No tickets match your selected filter.'}
                    </div>
                ) : (
                    <div className="space-y-3">
                        {filteredTickets.map((t) => (
                            <div key={t.id} className="rounded-xl bg-[#FCF9F8] border border-[#E9DFD0] p-4 space-y-2.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        {t.ticket_number && (
                                            <span className="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-white border border-[#E9DFD0] text-[#10271D]">
                                                {t.ticket_number}
                                            </span>
                                        )}
                                        <span className="font-serif font-semibold text-base text-[#1B1C1C]">{t.subject}</span>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="px-2.5 py-0.5 rounded-full bg-white border border-[#E9DFD0] text-[10px] font-semibold text-[#424844]">
                                            {t.category || 'general'}
                                        </span>
                                        <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase ${priorityBadgeClass(t.priority)}`}>
                                            {t.priority || 'normal'}
                                        </span>
                                        <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase ${statusBadgeClass(t.status)}`}>
                                            {String(t.status || 'open').replace('_', ' ')}
                                        </span>
                                    </div>
                                </div>

                                <p className="text-xs text-[#424844] leading-relaxed whitespace-pre-line">{t.message}</p>

                                <div className="text-[11px] text-[#727974]">
                                    Submitted {t.created_at ? formatIST(t.created_at) : ''}
                                </div>

                                {t.admin_reply && (
                                    <div className="mt-2 p-3.5 rounded-lg bg-[#CEE9D9]/35 border border-[#10271D]/15 text-xs text-[#10271D] space-y-1">
                                        <div className="flex items-center gap-1.5 font-semibold">
                                            <CheckCircle2 className="w-3.5 h-3.5" />
                                            <span>RIYANSH Concierge Reply</span>
                                            {t.replied_at && <span className="text-[10px] font-normal text-[#424844]">• {formatIST(t.replied_at)}</span>}
                                        </div>
                                        <div className="text-[#1B1C1C] whitespace-pre-line">{t.admin_reply}</div>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
