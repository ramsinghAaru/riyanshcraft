import React, { useEffect, useState } from 'react';
import {
    CheckCircle2,
    Eye,
    FileSpreadsheet,
    Mail,
    Plus,
    RefreshCw,
    Search,
    Send,
    Settings,
    ShieldAlert,
    Sparkles,
    Trash2,
    TrendingUp,
} from 'lucide-react';
import api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import IndiaStateCitySelect from '../IndiaStateCitySelect';

const SUB_MODULES = [
    ['discovery', '1. Gemini Seller Agent', Search],
    ['leads', '2. Seller Lead Management', FileSpreadsheet],
    ['details', '3. Seller Details', Eye],
    ['ai_generator', '4. AI Email Generator', Sparkles],
    ['templates', '5. Graphical Email Templates', Mail],
    ['approvals', '6. Email Approval Queue', CheckCircle2],
    ['campaigns', '7. Email Campaigns', Send],
    ['logs', '8. Email Logs', RefreshCw],
    ['unsubscribes', '9. Unsubscribe Suppression', ShieldAlert],
    ['analytics', '10. Conversion Analytics', TrendingUp],
    ['ai_config', '11. Gemini AI Configuration', Settings],
    ['brevo_config', '12. Brevo Provider Settings', Settings],
];

const DEFAULT_CATEGORIES = [
    'Macramé Manufacturers',
    'Wooden Craft Manufacturers',
    'Handmade Product Sellers',
    'Home Decor Businesses',
    'Bamboo and Cane Craft Sellers',
    'Handmade Gift Manufacturers',
    'Artificial Flower and Decorative Product Businesses',
    'Ceramic and Pottery Businesses',
    'Handloom and Textile Sellers',
    'Home Accessories Manufacturers',
    'Small Manufacturers and Wholesalers',
    'Indian Artisan Businesses',
];

export default function SellerOutreachHub() {
    const { notify } = useAuth();
    const [tab, setTab] = useState('discovery');
    const [stats, setStats] = useState({});
    const [categories, setCategories] = useState(DEFAULT_CATEGORIES);
    const [byState, setByState] = useState([]);
    const [sources, setSources] = useState([]);

    const [leads, setLeads] = useState([]);
    const [leadMeta, setLeadMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
    const [filters, setFilters] = useState({
        state: '', city: '', product_category: '', email_verification_status: '',
        invitation_status: '', registration_status: '', q: '', page: 1,
    });
    const [selectedLeadIds, setSelectedLeadIds] = useState([]);
    const [activeLead, setActiveLead] = useState(null);

    const [agentForm, setAgentForm] = useState({
        state: '',
        city: '',
        seller_category: DEFAULT_CATEGORIES[0],
        business_type: 'Manufacturer & Wholesaler',
        keywords: '',
        max_results: 15,
        language_mode: 'both',
        auto_generate_emails: true,
        auto_send_invitations: false,
    });
    const [lastAgentRun, setLastAgentRun] = useState(null);

    const [manualLead, setManualLead] = useState({
        business_name: '', owner_name: '', business_email: '', public_phone: '',
        website_url: '', business_address: '', city: '', state: '', pincode: '',
        product_category: DEFAULT_CATEGORIES[0], business_type: 'Manufacturer',
        business_description: '', discovery_source_url: '', contact_permission_status: 'eligible_b2b',
    });

    const [templates, setTemplates] = useState([]);
    const [previewHtml, setPreviewHtml] = useState({ en: '', hi: '', lang: 'en', subject: '' });

    const [campaigns, setCampaigns] = useState([]);
    const [campForm, setCampForm] = useState({
        name: '', email_template_id: '', language_mode: 'both', scheduled_at: '',
        state: '', city: '', product_category: '',
    });

    const [aiGen, setAiGen] = useState(null);
    const [logs, setLogs] = useState([]);
    const [unsubscribes, setUnsubscribes] = useState([]);
    const [unsubForm, setUnsubForm] = useState({ email: '', reason: '' });
    const [analytics, setAnalytics] = useState({ funnel: {}, conversions: [] });
    const [settingsData, setSettingsData] = useState({
        outreach_gemini_model: 'gemini-2.5-flash',
        ai: {},
        brevo: {},
    });
    const [secretInputs, setSecretInputs] = useState({
        gemini_api_key: '',
        brevo_api_key: '',
        brevo_webhook_secret: '',
        brevo_sender_email: '',
        brevo_sender_name: '',
        brevo_enabled: false,
    });
    const [busy, setBusy] = useState(false);
    const [testingGemini, setTestingGemini] = useState(false);

    const loadDashboard = async () => {
        try {
            const { data } = await api.get('/admin/outreach/dashboard');
            setStats(data.stats || {});
            if (Array.isArray(data.target_categories) && data.target_categories.length > 0) {
                setCategories(data.target_categories);
            }
            setByState(data.by_state || []);
            setSources(data.recent_sources || []);
        } catch {
            // silent
        }
    };

    const loadLeads = async (override = {}) => {
        try {
            const params = { ...filters, ...override };
            const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null));
            const { data } = await api.get('/admin/outreach/leads', { params: clean });
            setLeads(data.leads?.data || []);
            setLeadMeta({
                current_page: data.leads?.current_page || 1,
                last_page: data.leads?.last_page || 1,
                total: data.leads?.total || 0,
            });
        } catch {
            notify('Failed to load seller leads', 'error');
        }
    };

    const loadTemplates = async () => {
        const { data } = await api.get('/admin/outreach/templates');
        const list = data.templates || [];
        setTemplates(list);
        if (list[0]) {
            previewTemplate(list[0].id, 'en');
        }
    };

    const previewTemplate = async (id, lang = 'en') => {
        try {
            const { data } = await api.get(`/admin/outreach/templates/${id}/preview`, { params: { language: lang } });
            setPreviewHtml({
                en: lang === 'en' ? data.preview?.html_body || '' : previewHtml.en,
                hi: lang === 'hi' ? data.preview?.html_body || '' : previewHtml.hi,
                lang,
                subject: data.preview?.subject || '',
            });
        } catch {
            // silent
        }
    };

    const loadCampaigns = async () => {
        const { data } = await api.get('/admin/outreach/campaigns');
        setCampaigns(data.campaigns?.data || []);
    };

    const loadSettings = async () => {
        const { data } = await api.get('/admin/outreach/settings');
        setSettingsData(data);
        setSecretInputs((prev) => ({
            ...prev,
            brevo_sender_email: data.brevo?.sender_email || '',
            brevo_sender_name: data.brevo?.sender_name || 'RIYANSH LIVING',
            brevo_enabled: Boolean(data.brevo?.enabled),
        }));
    };

    useEffect(() => {
        loadDashboard();
        loadLeads();
    }, []);

    useEffect(() => {
        if (tab === 'templates') loadTemplates();
        if (tab === 'campaigns' || tab === 'approvals') loadCampaigns();
        if (tab === 'logs') api.get('/admin/outreach/logs').then(({ data }) => setLogs(data.logs?.data || []));
        if (tab === 'unsubscribes') api.get('/admin/outreach/unsubscribes').then(({ data }) => setUnsubscribes(data.unsubscribes?.data || []));
        if (tab === 'analytics') api.get('/admin/outreach/analytics').then(({ data }) => setAnalytics(data));
        if (tab === 'ai_config' || tab === 'brevo_config') loadSettings();
    }, [tab]);

    const runGeminiAgent = async (e) => {
        e.preventDefault();
        setBusy(true);
        try {
            const { data } = await api.post('/admin/outreach/discover', agentForm);
            notify(data.message || 'Gemini Seller Agent completed');
            setLastAgentRun(data);
            await Promise.all([loadDashboard(), loadLeads()]);
        } catch (err) {
            notify(err.response?.data?.message || 'Gemini agent failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    const saveManualLead = async (e) => {
        e.preventDefault();
        try {
            const { data } = await api.post('/admin/outreach/leads', manualLead);
            notify(data.message);
            setManualLead({
                ...manualLead,
                business_name: '', owner_name: '', business_email: '', public_phone: '',
                website_url: '', business_address: '', pincode: '', business_description: '', discovery_source_url: '',
            });
            loadDashboard();
            loadLeads();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to save lead', 'error');
        }
    };

    const openLeadDetail = async (id) => {
        const { data } = await api.get(`/admin/outreach/leads/${id}`);
        setActiveLead(data.lead);
        setAiGen(data.lead?.ai_generations?.[0] || null);
        setTab('details');
    };

    const generateAiForLead = async (leadId) => {
        setBusy(true);
        try {
            const { data } = await api.post(`/admin/outreach/leads/${leadId}/ai-generate`);
            setAiGen(data.generation);
            notify(data.message);
            await openLeadDetail(leadId);
            setTab('ai_generator');
            loadDashboard();
        } catch (err) {
            notify(err.response?.data?.message || 'AI generation failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    const reviewAiDraft = async (id, reviewStatus) => {
        await api.post(`/admin/outreach/ai-generations/${id}/review`, {
            review_status: reviewStatus,
            html_body_en: aiGen?.html_body_en,
            html_body_hi: aiGen?.html_body_hi,
        });
        notify(`Draft ${reviewStatus}`);
        loadDashboard();
        loadLeads();
    };

    const createCampaign = async (e) => {
        e.preventDefault();
        try {
            const { data } = await api.post('/admin/outreach/campaigns', {
                name: campForm.name,
                email_template_id: campForm.email_template_id || null,
                language_mode: campForm.language_mode,
                scheduled_at: campForm.scheduled_at || null,
                lead_ids: selectedLeadIds.length > 0 ? selectedLeadIds : null,
                filters: { state: campForm.state, city: campForm.city, product_category: campForm.product_category },
            });
            notify(data.message);
            setCampForm({ ...campForm, name: '' });
            loadCampaigns();
            loadDashboard();
        } catch (err) {
            notify(err.response?.data?.message || 'Could not create campaign', 'error');
        }
    };

    const handleApproveCampaign = async (id, dispatchNow) => {
        await api.post(`/admin/outreach/campaigns/${id}/approve`, { dispatch_now: dispatchNow });
        notify(dispatchNow ? 'Campaign approved & queued to Brevo!' : 'Campaign approved.');
        loadCampaigns();
        loadDashboard();
    };

    const saveAllSettings = async (e) => {
        e.preventDefault();
        await api.put('/admin/outreach/settings', {
            outreach_gemini_model: settingsData.outreach_gemini_model,
            ai: secretInputs.gemini_api_key ? { gemini_api_key: secretInputs.gemini_api_key, gemini_enabled: true } : undefined,
            brevo: {
                enabled: secretInputs.brevo_enabled,
                api_key: secretInputs.brevo_api_key || undefined,
                webhook_secret: secretInputs.brevo_webhook_secret || undefined,
                sender_email: secretInputs.brevo_sender_email,
                sender_name: secretInputs.brevo_sender_name,
            },
        });
        notify('Gemini AI and Brevo settings saved securely!');
        setSecretInputs((prev) => ({ ...prev, gemini_api_key: '', brevo_api_key: '', brevo_webhook_secret: '' }));
        loadSettings();
    };

    const handleTestGemini = async () => {
        setTestingGemini(true);
        try {
            const { data } = await api.post('/admin/outreach/settings/test-gemini', {
                api_key: secretInputs.gemini_api_key || undefined,
                model: settingsData.outreach_gemini_model || undefined,
            });
            notify(data.message || 'Gemini connection verified!');
        } catch (err) {
            notify(err.response?.data?.message || 'Gemini connection failed', 'error');
        } finally {
            setTestingGemini(false);
        }
    };

    const statCards = [
        ['Discovered Businesses', stats.total_discovered_businesses ?? 0],
        ['Verified Emails', stats.verified_business_emails ?? 0],
        ['Eligible Contacts', stats.eligible_contacts ?? 0],
        ['Pending Approvals', stats.pending_email_approvals ?? 0],
        ['Emails Sent', stats.emails_sent ?? 0],
        ['Delivered', stats.delivered_emails ?? 0],
        ['Bounced', stats.bounced_emails ?? 0],
        ['Unsubscribed', stats.unsubscribed_contacts ?? 0],
        ['Registrations', stats.seller_registrations ?? 0],
        ['Converted Vendors', stats.converted_sellers ?? 0],
    ];

    return (
        <div className="space-y-6">
            <div className="rounded-2xl bg-gradient-to-r from-[#10271D] to-[#2E4F3E] p-6 text-white flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div className="text-[11px] uppercase tracking-[0.16em] text-[#CEE9D9] font-semibold">
                        Gemini AI Seller Discovery &amp; Onboarding Agent
                    </div>
                    <h1 className="font-serif text-2xl font-bold mt-1">
                        RIYANSH LIVING — Gemini Seller Outreach Studio
                    </h1>
                    <p className="text-xs text-[#E7F4EC] mt-1">
                        Gemini Search Grounding by Category • Deduplicated seller_leads • Bilingual Graphical Invitations • Brevo Delivery &amp; Webhooks
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => { loadDashboard(); loadLeads(); }}
                    className="inline-flex items-center gap-1.5 rounded-full bg-white/15 hover:bg-white/25 px-4 py-2 text-xs font-semibold"
                >
                    <RefreshCw className="w-3.5 h-3.5" /> Refresh Stats
                </button>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                {statCards.map(([label, val]) => (
                    <div key={label} className="bg-white rounded-xl border border-[#E6DDD0] p-3.5 shadow-xs">
                        <div className="text-[11px] text-[#6B5B4D] font-medium">{label}</div>
                        <div className="text-xl font-bold text-[#10271D] mt-0.5">{val}</div>
                    </div>
                ))}
            </div>

            <div className="flex flex-wrap gap-1.5 bg-white p-2 rounded-2xl border border-[#E6DDD0]">
                {SUB_MODULES.map(([key, label, Icon]) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setTab(key)}
                        className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold transition ${
                            tab === key
                                ? 'bg-[#10271D] text-white'
                                : 'text-[#4B4138] hover:bg-[#FAF6F0]'
                        }`}
                    >
                        <Icon className="w-3.5 h-3.5" />
                        {label}
                    </button>
                ))}
            </div>

            {tab === 'discovery' && (
                <div className="space-y-6">
                    <form onSubmit={runGeminiAgent} className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-serif text-lg font-bold text-[#10271D] flex items-center gap-2">
                                    <Sparkles className="w-4 h-4 text-[#765438]" /> Gemini Category Seller Search &amp; Invitation Agent
                                </h2>
                                <p className="text-xs text-[#6B5B4D] mt-0.5">
                                    Powered exclusively by Google Gemini Search Grounding. Discovers public businesses matching your selected category, verifies business emails, generates English/Hindi vendor invitations, and optionally queues Brevo delivery.
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                            <div>
                                <label className="block font-semibold text-[#4B4138] mb-1">Target Seller Category</label>
                                <select value={agentForm.seller_category} onChange={(e) => setAgentForm({ ...agentForm, seller_category: e.target.value })} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 bg-white">
                                    {categories.map((c) => <option key={c} value={c}>{c}</option>)}
                                </select>
                            </div>
                            <div className="sm:col-span-2">
                                <label className="block font-semibold text-[#4B4138] mb-1">Indian State &amp; City (optional)</label>
                                <IndiaStateCitySelect
                                    showLabels={false}
                                    stateValue={agentForm.state}
                                    cityValue={agentForm.city}
                                    onBothChange={(st, ct) => setAgentForm({ ...agentForm, state: st, city: ct })}
                                    onStateChange={(st) => setAgentForm({ ...agentForm, state: st })}
                                    onCityChange={(ct) => setAgentForm({ ...agentForm, city: ct })}
                                    inputClassName="w-full rounded-xl border border-[#D9CBB8] bg-white px-3 py-2 text-xs"
                                    containerClassName="grid grid-cols-1 sm:grid-cols-2 gap-3"
                                />
                            </div>
                            <input value={agentForm.business_type} onChange={(e) => setAgentForm({ ...agentForm, business_type: e.target.value })} placeholder="Business Type (Manufacturer / Artisan / Wholesaler)" className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            <input value={agentForm.keywords} onChange={(e) => setAgentForm({ ...agentForm, keywords: e.target.value })} placeholder="Keywords (e.g. Sheesham trays, boho macrame)" className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            <div className="grid grid-cols-2 gap-2">
                                <input type="number" min={1} max={30} value={agentForm.max_results} onChange={(e) => setAgentForm({ ...agentForm, max_results: Number(e.target.value || 15) })} title="Max Results (1-30)" className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                                <select value={agentForm.language_mode} onChange={(e) => setAgentForm({ ...agentForm, language_mode: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-2 py-2 bg-white">
                                    <option value="both">EN + Hindi</option>
                                    <option value="en">English Only</option>
                                    <option value="hi">Hindi Only</option>
                                </select>
                            </div>
                        </div>

                        <div className="flex flex-wrap gap-5 text-xs pt-1">
                            <label className="inline-flex items-center gap-2 font-semibold text-[#10271D]">
                                <input type="checkbox" checked={agentForm.auto_generate_emails} onChange={(e) => setAgentForm({ ...agentForm, auto_generate_emails: e.target.checked })} />
                                Auto-generate Gemini personalized seller invitation drafts (EN &amp; HI)
                            </label>
                            <label className="inline-flex items-center gap-2 font-semibold text-[#765438]">
                                <input type="checkbox" checked={agentForm.auto_send_invitations} onChange={(e) => setAgentForm({ ...agentForm, auto_send_invitations: e.target.checked })} />
                                Immediately send invitations via Brevo to eligible verified business emails (invite to riyanshliving.in/register/vendor)
                            </label>
                        </div>

                        <button disabled={busy} type="submit" className="w-full sm:w-auto px-8 rounded-full bg-[#10271D] hover:bg-[#193D2D] text-white py-3 text-xs font-semibold inline-flex items-center justify-center gap-2">
                            <Sparkles className="w-4 h-4" />
                            {busy ? 'Gemini Agent Searching & Preparing Invitations...' : 'Run Gemini Seller Search & Outreach Agent'}
                        </button>
                    </form>

                    {lastAgentRun && (
                        <div className="bg-[#FAF6F0] rounded-2xl border border-[#D9CBB8] p-4 text-xs space-y-2">
                            <div className="font-bold text-[#10271D]">{lastAgentRun.message}</div>
                            {Array.isArray(lastAgentRun.source?.api_metadata?.grounding_urls) && lastAgentRun.source.api_metadata.grounding_urls.length > 0 && (
                                <div className="text-[#4B4138]">
                                    <strong>Grounded Web Sources:</strong>{' '}
                                    {lastAgentRun.source.api_metadata.grounding_urls.slice(0, 6).join(' • ')}
                                </div>
                            )}
                        </div>
                    )}

                    {sources.length > 0 && (
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-3">
                            <h3 className="font-semibold text-sm text-[#10271D]">Recent Gemini Seller Agent Runs</h3>
                            <div className="overflow-x-auto text-xs">
                                <table className="w-full text-left">
                                    <thead>
                                        <tr className="border-b border-[#E6DDD0] text-[#6B5B4D]">
                                            <th className="py-2">Agent</th><th>Category / Keywords</th><th>Location</th><th>Saved</th><th>Duplicates</th><th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sources.map((s) => (
                                            <tr key={s.id} className="border-b border-[#F5EFE6]">
                                                <td className="py-2 font-medium">{s.source_label || s.source_type}</td>
                                                <td>{s.seller_category || s.keywords || '—'}</td>
                                                <td>{[s.city, s.state].filter(Boolean).join(', ') || 'All India'}</td>
                                                <td className="font-bold text-emerald-700">{s.leads_saved}</td>
                                                <td>{s.duplicates_skipped}</td>
                                                <td>{s.status}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            )}

            {tab === 'leads' && (
                <div className="space-y-4">
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-4 grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2.5 text-xs">
                        <input value={filters.q} onChange={(e) => setFilters({ ...filters, q: e.target.value })} placeholder="Search business/email..." className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input value={filters.state} onChange={(e) => setFilters({ ...filters, state: e.target.value })} placeholder="State filter" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input value={filters.city} onChange={(e) => setFilters({ ...filters, city: e.target.value })} placeholder="City filter" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <select value={filters.product_category} onChange={(e) => setFilters({ ...filters, product_category: e.target.value })} className="rounded-lg border border-[#D9CBB8] px-2 py-2 bg-white">
                            <option value="">All Categories</option>
                            {categories.map((c) => <option key={c} value={c}>{c}</option>)}
                        </select>
                        <select value={filters.email_verification_status} onChange={(e) => setFilters({ ...filters, email_verification_status: e.target.value })} className="rounded-lg border border-[#D9CBB8] px-2 py-2 bg-white">
                            <option value="">Email Verification</option>
                            <option value="verified">Verified</option>
                            <option value="pending">Pending</option>
                            <option value="invalid">Invalid</option>
                            <option value="missing">Missing</option>
                        </select>
                        <select value={filters.invitation_status} onChange={(e) => setFilters({ ...filters, invitation_status: e.target.value })} className="rounded-lg border border-[#D9CBB8] px-2 py-2 bg-white">
                            <option value="">Invitation Status</option>
                            <option value="not_invited">Not Invited</option>
                            <option value="draft_ready">Draft Ready</option>
                            <option value="approved">Approved</option>
                            <option value="sent">Sent</option>
                            <option value="delivered">Delivered</option>
                            <option value="bounced">Bounced</option>
                            <option value="unsubscribed">Unsubscribed</option>
                        </select>
                        <button type="button" onClick={() => loadLeads({ page: 1 })} className="rounded-lg bg-[#10271D] text-white font-semibold px-3 py-2">
                            Apply Filters
                        </button>
                    </div>

                    <form onSubmit={saveManualLead} className="bg-white rounded-2xl border border-[#E6DDD0] p-4 grid grid-cols-1 sm:grid-cols-4 gap-2.5 text-xs">
                        <div className="sm:col-span-4 font-semibold text-[#10271D] flex items-center gap-1.5">
                            <Plus className="w-3.5 h-3.5" /> Add Verified Public Seller Lead Manually
                        </div>
                        <input required value={manualLead.business_name} onChange={(e) => setManualLead({ ...manualLead, business_name: e.target.value })} placeholder="Business Name *" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input value={manualLead.owner_name} onChange={(e) => setManualLead({ ...manualLead, owner_name: e.target.value })} placeholder="Owner / Contact Person" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input type="email" value={manualLead.business_email} onChange={(e) => setManualLead({ ...manualLead, business_email: e.target.value })} placeholder="Public Business Email" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input value={manualLead.public_phone} onChange={(e) => setManualLead({ ...manualLead, public_phone: e.target.value })} placeholder="Public Business Phone" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input value={manualLead.website_url} onChange={(e) => setManualLead({ ...manualLead, website_url: e.target.value })} placeholder="Website URL" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <input value={manualLead.discovery_source_url} onChange={(e) => setManualLead({ ...manualLead, discovery_source_url: e.target.value })} placeholder="Public Source URL" className="rounded-lg border border-[#D9CBB8] px-3 py-2" />
                        <select value={manualLead.product_category} onChange={(e) => setManualLead({ ...manualLead, product_category: e.target.value })} className="rounded-lg border border-[#D9CBB8] px-2 py-2 bg-white">
                            {categories.map((c) => <option key={c} value={c}>{c}</option>)}
                        </select>
                        <button type="submit" className="rounded-lg bg-[#765438] text-white font-semibold py-2">Save Lead</button>
                    </form>

                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-4 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span className="font-semibold text-[#10271D]">Seller Leads ({leadMeta.total})</span>
                            {selectedLeadIds.length > 0 && (
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        onClick={async () => {
                                            const { data } = await api.post('/admin/outreach/leads/bulk-verify', { lead_ids: selectedLeadIds });
                                            notify(data.message);
                                            loadLeads();
                                        }}
                                        className="rounded-lg bg-emerald-700 text-white px-3 py-1.5 font-semibold"
                                    >
                                        Bulk Verify Emails ({selectedLeadIds.length})
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setTab('campaigns')}
                                        className="rounded-lg bg-[#765438] text-white px-3 py-1.5 font-semibold"
                                    >
                                        Create Campaign with Selected
                                    </button>
                                </div>
                            )}
                        </div>

                        <div className="overflow-x-auto text-xs">
                            <table className="w-full text-left">
                                <thead>
                                    <tr className="border-b border-[#E6DDD0] text-[#6B5B4D]">
                                        <th className="py-2"><input type="checkbox" onChange={(e) => setSelectedLeadIds(e.target.checked ? leads.map((l) => l.id) : [])} /></th>
                                        <th>Business &amp; Source</th><th>Contact</th><th>Location</th><th>Category</th><th>Verify</th><th>Permission</th><th>Invite</th><th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {leads.map((l) => (
                                        <tr key={l.id} className="border-b border-[#F5EFE6]">
                                            <td className="py-2">
                                                <input type="checkbox" checked={selectedLeadIds.includes(l.id)} onChange={(e) => setSelectedLeadIds(e.target.checked ? [...selectedLeadIds, l.id] : selectedLeadIds.filter((x) => x !== l.id))} />
                                            </td>
                                            <td>
                                                <button type="button" onClick={() => openLeadDetail(l.id)} className="font-bold text-[#10271D] hover:underline text-left">
                                                    {l.business_name}
                                                </button>
                                                <div className="text-[10px] text-[#6B5B4D]">{l.source_channel} {l.discovery_source_url ? '• Source Link' : ''}</div>
                                            </td>
                                            <td>
                                                <div>{l.business_email || '—'}</div>
                                                <div className="text-[10px] text-[#6B5B4D]">{l.public_phone || ''}</div>
                                            </td>
                                            <td>{[l.city, l.state].filter(Boolean).join(', ') || '—'}</td>
                                            <td>{l.product_category || '—'}</td>
                                            <td><span className="px-2 py-0.5 rounded-full bg-[#FAF6F0] border border-[#E6DDD0]">{l.email_verification_status}</span></td>
                                            <td>{l.contact_permission_status}</td>
                                            <td>{l.invitation_status}</td>
                                            <td className="space-x-1.5 whitespace-nowrap">
                                                <button type="button" onClick={() => generateAiForLead(l.id)} className="text-[#765438] font-semibold hover:underline">AI Draft</button>
                                                <button type="button" onClick={() => openLeadDetail(l.id)} className="text-[#10271D] font-semibold hover:underline">View</button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'details' && activeLead && (
                <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4 text-xs">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-serif text-xl font-bold text-[#10271D]">{activeLead.business_name}</h2>
                            <p className="text-[#6B5B4D]">{activeLead.product_category} • {[activeLead.city, activeLead.state, activeLead.pincode].filter(Boolean).join(', ')}</p>
                        </div>
                        <div className="flex gap-2">
                            <button type="button" onClick={() => api.post(`/admin/outreach/leads/${activeLead.id}/verify-email`).then(() => openLeadDetail(activeLead.id))} className="rounded-lg border border-[#D9CBB8] px-3 py-1.5 font-semibold">Re-verify Email</button>
                            <button type="button" onClick={() => generateAiForLead(activeLead.id)} className="rounded-lg bg-[#10271D] text-white px-4 py-1.5 font-semibold">Generate Gemini AI Email</button>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-[#FAF6F0] p-4 rounded-xl">
                        <div><strong>Owner:</strong> {activeLead.owner_name || '—'}</div>
                        <div><strong>Email:</strong> {activeLead.business_email || '—'} ({activeLead.email_verification_status})</div>
                        <div><strong>Phone:</strong> {activeLead.public_phone || '—'}</div>
                        <div><strong>Website:</strong> {activeLead.website_url || '—'}</div>
                        <div><strong>Permission:</strong> {activeLead.contact_permission_status}</div>
                        <div><strong>Registration:</strong> {activeLead.registration_status}</div>
                    </div>
                    {activeLead.ai_summary && (
                        <div className="rounded-xl border border-[#E6DDD0] p-4">
                            <div className="font-bold text-[#10271D] mb-1">AI Research Summary</div>
                            <p className="text-[#4B4138]">{activeLead.ai_summary}</p>
                        </div>
                    )}
                </div>
            )}

            {tab === 'ai_generator' && (
                <div className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-serif text-lg font-bold text-[#10271D]">Gemini Bilingual Invitation Draft Review (EN &amp; HI)</h2>
                        {aiGen && (
                            <div className="flex items-center gap-2 text-xs">
                                <span className="px-2.5 py-1 rounded-full bg-[#FAF6F0] border border-[#E6DDD0]">
                                    Provider: <strong>{aiGen.provider}</strong> • Tokens: <strong>{aiGen.total_tokens}</strong>
                                </span>
                                <button type="button" onClick={() => reviewAiDraft(aiGen.id, 'approved')} className="rounded-lg bg-emerald-700 text-white px-3 py-1.5 font-semibold">Approve Draft</button>
                                <button type="button" onClick={() => reviewAiDraft(aiGen.id, 'rejected')} className="rounded-lg bg-rose-700 text-white px-3 py-1.5 font-semibold">Reject</button>
                            </div>
                        )}
                    </div>
                    {!aiGen ? (
                        <p className="text-xs text-[#6B5B4D]">Select a lead in Module 2 and click &ldquo;AI Draft&rdquo; to generate factual English &amp; Hindi seller invitations.</p>
                    ) : (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div>
                                <div className="text-xs font-bold mb-1">English Graphical Preview</div>
                                <iframe title="AI English Preview" srcDoc={aiGen.html_body_en || ''} className="w-full h-96 rounded-xl border border-[#D9CBB8]" />
                            </div>
                            <div>
                                <div className="text-xs font-bold mb-1">Hindi Graphical Preview</div>
                                <iframe title="AI Hindi Preview" srcDoc={aiGen.html_body_hi || ''} className="w-full h-96 rounded-xl border border-[#D9CBB8]" />
                            </div>
                        </div>
                    )}
                </div>
            )}

            {tab === 'templates' && (
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-3 text-xs">
                        <h2 className="font-serif text-lg font-bold text-[#10271D]">Graphical Email Templates ({templates.length})</h2>
                        {templates.map((t) => (
                            <div key={t.id} className="p-3 rounded-xl border border-[#E6DDD0] flex items-center justify-between gap-2">
                                <div>
                                    <div className="font-bold text-[#10271D]">{t.name}</div>
                                    <div className="text-[11px] text-[#6B5B4D]">EN: {t.subject_en}</div>
                                </div>
                                <div className="flex gap-1.5">
                                    <button type="button" onClick={() => previewTemplate(t.id, 'en')} className="rounded border border-[#D9CBB8] px-2.5 py-1 font-semibold">EN</button>
                                    <button type="button" onClick={() => previewTemplate(t.id, 'hi')} className="rounded border border-[#D9CBB8] px-2.5 py-1 font-semibold">HI</button>
                                </div>
                            </div>
                        ))}
                    </div>
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-2">
                        <div className="text-xs font-bold text-[#10271D]">Graphical Preview ({previewHtml.lang.toUpperCase()}): {previewHtml.subject}</div>
                        <iframe title="Template Preview" srcDoc={previewHtml[previewHtml.lang] || previewHtml.en || ''} className="w-full h-[520px] rounded-xl border border-[#D9CBB8]" />
                    </div>
                </div>
            )}

            {(tab === 'campaigns' || tab === 'approvals') && (
                <div className="space-y-6">
                    {tab === 'campaigns' && (
                        <form onSubmit={createCampaign} className="bg-white rounded-2xl border border-[#E6DDD0] p-5 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <h2 className="sm:col-span-3 font-serif text-lg font-bold text-[#10271D]">Create New Invitation Campaign</h2>
                            <input required value={campForm.name} onChange={(e) => setCampForm({ ...campForm, name: e.target.value })} placeholder="Campaign Name *" className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            <select value={campForm.language_mode} onChange={(e) => setCampForm({ ...campForm, language_mode: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-3 py-2 bg-white">
                                <option value="both">Both English &amp; Hindi</option>
                                <option value="en">English Only</option>
                                <option value="hi">Hindi Only</option>
                            </select>
                            <input type="datetime-local" value={campForm.scheduled_at} onChange={(e) => setCampForm({ ...campForm, scheduled_at: e.target.value })} className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            <input value={campForm.state} onChange={(e) => setCampForm({ ...campForm, state: e.target.value })} placeholder="Filter State (optional)" className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            <input value={campForm.product_category} onChange={(e) => setCampForm({ ...campForm, product_category: e.target.value })} placeholder="Filter Category (optional)" className="rounded-xl border border-[#D9CBB8] px-3 py-2" />
                            <button type="submit" className="rounded-xl bg-[#10271D] text-white font-semibold py-2">Prepare Campaign for Approval</button>
                        </form>
                    )}
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-3 text-xs">
                        <h3 className="font-serif text-lg font-bold text-[#10271D]">Campaign Approval &amp; Dispatch Queue</h3>
                        {campaigns.map((c) => (
                            <div key={c.id} className="p-4 rounded-xl border border-[#E6DDD0] flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div className="font-bold text-sm text-[#10271D]">{c.name} <span className="text-[11px] font-mono text-[#765438]">({c.campaign_code})</span></div>
                                    <div className="text-[#6B5B4D]">
                                        Status: <strong>{c.approval_status}</strong> • Recipients: {c.total_recipients} • Sent: {c.sent_count} • Delivered: {c.delivered_count} • Converted: {c.converted_count}
                                    </div>
                                </div>
                                <div className="flex gap-2">
                                    {c.approval_status === 'pending_approval' && (
                                        <>
                                            <button type="button" onClick={() => handleApproveCampaign(c.id, false)} className="rounded-lg bg-emerald-700 text-white px-3 py-1.5 font-semibold">Approve</button>
                                            <button type="button" onClick={() => handleApproveCampaign(c.id, true)} className="rounded-lg bg-[#10271D] text-white px-3 py-1.5 font-semibold">Approve &amp; Send Now</button>
                                        </>
                                    )}
                                    {c.approval_status === 'approved' && (
                                        <button type="button" onClick={() => api.post(`/admin/outreach/campaigns/${c.id}/dispatch`).then(() => { notify('Queued to Brevo!'); loadCampaigns(); })} className="rounded-lg bg-[#765438] text-white px-3 py-1.5 font-semibold">Dispatch via Brevo</button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {tab === 'logs' && (
                <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 text-xs overflow-x-auto">
                    <h2 className="font-serif text-lg font-bold text-[#10271D] mb-3">Brevo Delivery, Bounce &amp; Event Logs</h2>
                    <table className="w-full text-left">
                        <thead><tr className="border-b border-[#E6DDD0] text-[#6B5B4D]"><th className="py-2">Email</th><th>Event</th><th>Brevo Message ID</th><th>Time</th></tr></thead>
                        <tbody>
                            {logs.map((lg) => (
                                <tr key={lg.id} className="border-b border-[#F5EFE6]">
                                    <td className="py-2">{lg.recipient_email}</td>
                                    <td className="font-bold">{lg.event_type}</td>
                                    <td className="font-mono text-[11px]">{lg.brevo_message_id || '—'}</td>
                                    <td>{lg.occurred_at}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {tab === 'unsubscribes' && (
                <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4 text-xs">
                    <h2 className="font-serif text-lg font-bold text-[#10271D]">Suppression &amp; Unsubscribe List</h2>
                    <form onSubmit={async (e) => { e.preventDefault(); await api.post('/admin/outreach/unsubscribes', unsubForm); notify('Suppressed'); setUnsubForm({ email: '', reason: '' }); api.get('/admin/outreach/unsubscribes').then(({ data }) => setUnsubscribes(data.unsubscribes?.data || [])); }} className="flex flex-wrap gap-2">
                        <input required type="email" value={unsubForm.email} onChange={(e) => setUnsubForm({ ...unsubForm, email: e.target.value })} placeholder="Add email to suppression list" className="rounded-lg border border-[#D9CBB8] px-3 py-2 flex-1 min-w-48" />
                        <input value={unsubForm.reason} onChange={(e) => setUnsubForm({ ...unsubForm, reason: e.target.value })} placeholder="Reason" className="rounded-lg border border-[#D9CBB8] px-3 py-2 flex-1 min-w-48" />
                        <button type="submit" className="rounded-lg bg-rose-700 text-white px-4 py-2 font-semibold">Suppress Email</button>
                    </form>
                    <div className="space-y-1.5">
                        {unsubscribes.map((u) => (
                            <div key={u.id} className="flex items-center justify-between p-2.5 rounded-lg border border-[#E6DDD0]">
                                <div><strong>{u.email}</strong> <span className="text-[#6B5B4D]">({u.source}) — {u.reason}</span></div>
                                <button type="button" onClick={() => api.delete(`/admin/outreach/unsubscribes/${u.id}`).then(() => setUnsubscribes(unsubscribes.filter((x) => x.id !== u.id)))} className="text-rose-700 hover:underline inline-flex items-center gap-1"><Trash2 className="w-3 h-3" /> Remove</button>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {tab === 'analytics' && (
                <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4 text-xs">
                    <h2 className="font-serif text-lg font-bold text-[#10271D]">Seller Conversion Funnel Analytics</h2>
                    <div className="grid grid-cols-2 sm:grid-cols-6 gap-3">
                        {Object.entries(analytics.funnel || {}).map(([k, v]) => (
                            <div key={k} className="rounded-xl bg-[#FAF6F0] p-3 border border-[#E6DDD0] text-center">
                                <div className="uppercase text-[10px] text-[#6B5B4D] font-bold">{k.replace(/_/g, ' ')}</div>
                                <div className="text-lg font-bold text-[#10271D] mt-1">{v}</div>
                            </div>
                        ))}
                    </div>
                    {byState.length > 0 && (
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-2">
                            {byState.map((row) => (
                                <div key={row.state} className="p-2.5 rounded-lg border border-[#E6DDD0] flex justify-between">
                                    <span>{row.state}</span><strong>{row.total}</strong>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {(tab === 'ai_config' || tab === 'brevo_config') && (
                <form onSubmit={saveAllSettings} className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-4 text-xs">
                    <h2 className="font-serif text-lg font-bold text-[#10271D]">
                        {tab === 'ai_config' ? 'Google Gemini AI Configuration' : 'Brevo API Email Provider Settings'}
                    </h2>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label className="block font-semibold text-[#4B4138] mb-1">Gemini Model</label>
                            <input value={settingsData.outreach_gemini_model || ''} onChange={(e) => setSettingsData({ ...settingsData, outreach_gemini_model: e.target.value })} placeholder="Gemini Model (e.g. gemini-2.5-flash)" className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                        </div>
                        <div>
                            <label className="block font-semibold text-[#4B4138] mb-1">Gemini API Key (Used for Discovery &amp; Email Agent)</label>
                            <input type="password" value={secretInputs.gemini_api_key} onChange={(e) => setSecretInputs({ ...secretInputs, gemini_api_key: e.target.value })} placeholder={`Gemini API Key (${settingsData.ai?.gemini_key_preview || 'not set'})`} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                        </div>
                        <div>
                            <label className="block font-semibold text-[#4B4138] mb-1">Brevo Sender Email</label>
                            <input value={secretInputs.brevo_sender_email} onChange={(e) => setSecretInputs({ ...secretInputs, brevo_sender_email: e.target.value })} placeholder="Brevo Sender Email (sellers@riyanshliving.in)" className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                        </div>
                        <div>
                            <label className="block font-semibold text-[#4B4138] mb-1">Brevo Sender Name</label>
                            <input value={secretInputs.brevo_sender_name} onChange={(e) => setSecretInputs({ ...secretInputs, brevo_sender_name: e.target.value })} placeholder="Brevo Sender Name" className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                        </div>
                        <div>
                            <label className="block font-semibold text-[#4B4138] mb-1">Brevo API Key</label>
                            <input type="password" value={secretInputs.brevo_api_key} onChange={(e) => setSecretInputs({ ...secretInputs, brevo_api_key: e.target.value })} placeholder={`Brevo API Key (${settingsData.brevo?.api_key_preview || 'sandbox mode if blank'})`} className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                        </div>
                        <div>
                            <label className="block font-semibold text-[#4B4138] mb-1">Brevo Webhook Secret Header</label>
                            <input type="password" value={secretInputs.brevo_webhook_secret} onChange={(e) => setSecretInputs({ ...secretInputs, brevo_webhook_secret: e.target.value })} placeholder="Brevo Webhook Secret Header" className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2" />
                        </div>
                        <label className="inline-flex items-center gap-2 font-semibold sm:col-span-2">
                            <input type="checkbox" checked={secretInputs.brevo_enabled} onChange={(e) => setSecretInputs({ ...secretInputs, brevo_enabled: e.target.checked })} />
                            Enable Live Brevo API Sending (otherwise Sandbox Simulation)
                        </label>
                    </div>
                    <div className="rounded-xl bg-[#FAF6F0] p-3 border border-[#E6DDD0]">
                        <strong>Brevo Webhook Endpoint URL:</strong> <code>{settingsData.brevo?.webhook_url || '/api/v1/webhooks/brevo'}</code> (Header: <code>X-Brevo-Webhook-Secret</code>)
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <button type="submit" className="rounded-full bg-[#10271D] text-white px-6 py-2.5 font-semibold">Save Gemini &amp; Brevo Settings</button>
                        <button type="button" disabled={testingGemini} onClick={handleTestGemini} className="rounded-full border border-[#765438] text-[#765438] px-5 py-2.5 font-semibold hover:bg-[#FAF6F0]">
                            {testingGemini ? 'Testing Gemini...' : 'Test Gemini Connection'}
                        </button>
                    </div>
                </form>
            )}
        </div>
    );
}
