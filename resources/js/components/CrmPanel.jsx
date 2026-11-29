import React, { useEffect, useState } from 'react';
import {
    Calendar,
    CheckCircle2,
    Columns3,
    Download,
    Edit3,
    List,
    Mail,
    MessageCircle,
    MessageSquare,
    Phone,
    Plus,
    RefreshCw,
    Trash2,
    UserPlus,
    X,
} from 'lucide-react';
import api, { formatINR, formatIST } from '../api/client';
import { useAuth } from '../context/AuthContext';

const STAGES = [
    ['new', 'New Lead', 'bg-[#F3ECE1] text-[#2C241E]'],
    ['contacted', 'Contacted', 'bg-amber-100 text-amber-900'],
    ['qualified', 'Qualified', 'bg-sky-100 text-sky-900'],
    ['proposal_sent', 'Proposal Sent', 'bg-indigo-100 text-indigo-900'],
    ['negotiation', 'Negotiation', 'bg-purple-100 text-purple-900'],
    ['won', 'Won', 'bg-emerald-100 text-emerald-900'],
    ['lost', 'Lost', 'bg-red-100 text-red-900'],
];

const EMPTY_LEAD = {
    contact_name: '',
    company_name: '',
    email: '',
    phone: '',
    city: '',
    source: 'website',
    stage: 'new',
    priority: 'medium',
    estimated_value: '',
    next_followup_at: '',
    tags_text: '',
    notes: '',
};

export default function CrmPanel({ basePath = '/admin/crm', title = 'CRM & Lead Pipeline' }) {
    const { notify } = useAuth();
    const [summary, setSummary] = useState({});
    const [leads, setLeads] = useState([]);
    const [selectedLead, setSelectedLead] = useState(null);
    const [customerStats, setCustomerStats] = useState(null);
    const [viewMode, setViewMode] = useState('board');
    const [stageFilter, setStageFilter] = useState('');
    const [priorityFilter, setPriorityFilter] = useState('');
    const [sourceFilter, setSourceFilter] = useState('');
    const [dueOnly, setDueOnly] = useState(false);
    const [search, setSearch] = useState('');
    const [showNewForm, setShowNewForm] = useState(false);
    const [editingLead, setEditingLead] = useState(false);

    const [leadForm, setLeadForm] = useState(EMPTY_LEAD);
    const [editForm, setEditForm] = useState(EMPTY_LEAD);

    const [activityForm, setActivityForm] = useState({
        activity_type: 'call',
        summary: '',
        outcome: '',
        next_followup_at: '',
    });

    const loadLeads = async () => {
        try {
            const { data } = await api.get(`${basePath}/leads`, {
                params: {
                    stage: stageFilter || undefined,
                    priority: priorityFilter || undefined,
                    source: sourceFilter || undefined,
                    followup: dueOnly ? 'due' : undefined,
                    q: search || undefined,
                },
            });
            setSummary(data.summary || {});
            setLeads(data.leads || []);
            if (selectedLead) {
                const updated = (data.leads || []).find((l) => l.id === selectedLead.id);
                if (updated) setSelectedLead(updated);
            }
        } catch {
            notify('Could not load CRM leads', 'error');
        }
    };

    useEffect(() => {
        loadLeads();
    }, [basePath, stageFilter, priorityFilter, sourceFilter, dueOnly, search]);

    const openLeadDetail = async (lead) => {
        setSelectedLead(lead);
        setEditingLead(false);
        try {
            const { data } = await api.get(`${basePath}/leads/${lead.id}`);
            setSelectedLead(data.lead);
            setCustomerStats(data.customer_stats);
        } catch {
            setCustomerStats(null);
        }
    };

    const startEditingLead = () => {
        if (!selectedLead) return;
        setEditForm({
            contact_name: selectedLead.contact_name || '',
            company_name: selectedLead.company_name || '',
            email: selectedLead.email || '',
            phone: selectedLead.phone || '',
            city: selectedLead.city || '',
            source: selectedLead.source || 'website',
            stage: selectedLead.stage || 'new',
            priority: selectedLead.priority || 'medium',
            estimated_value: String(selectedLead.estimated_value ?? ''),
            next_followup_at: selectedLead.next_followup_at ? selectedLead.next_followup_at.slice(0, 16) : '',
            tags_text: Array.isArray(selectedLead.tags) ? selectedLead.tags.join(', ') : '',
            notes: selectedLead.notes || '',
        });
        setEditingLead(true);
    };

    const handleCreateLead = async (e) => {
        e.preventDefault();
        try {
            const tags = leadForm.tags_text
                .split(',')
                .map((t) => t.trim())
                .filter(Boolean);
            const { data } = await api.post(`${basePath}/leads`, {
                ...leadForm,
                tags,
                estimated_value: Number(leadForm.estimated_value || 0),
                next_followup_at: leadForm.next_followup_at || null,
            });
            notify('Lead added to CRM!');
            setShowNewForm(false);
            setLeadForm(EMPTY_LEAD);
            await loadLeads();
            if (data.lead) setSelectedLead(data.lead);
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to create lead', 'error');
        }
    };

    const handleSaveEditLead = async (e) => {
        e.preventDefault();
        if (!selectedLead) return;
        try {
            const tags = editForm.tags_text
                .split(',')
                .map((t) => t.trim())
                .filter(Boolean);
            const { data } = await api.put(`${basePath}/leads/${selectedLead.id}`, {
                ...editForm,
                tags,
                estimated_value: Number(editForm.estimated_value || 0),
                next_followup_at: editForm.next_followup_at || null,
            });
            notify('Lead details updated!');
            setEditingLead(false);
            setSelectedLead(data.lead);
            loadLeads();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to update lead', 'error');
        }
    };

    const handleStageChange = async (leadId, stage) => {
        try {
            const { data } = await api.put(`${basePath}/leads/${leadId}`, { stage });
            notify(`Lead moved to ${stage.replace('_', ' ')}`);
            setSelectedLead(data.lead);
            loadLeads();
        } catch {
            notify('Failed to update stage', 'error');
        }
    };

    const handleLogActivity = async (e) => {
        e.preventDefault();
        if (!selectedLead) return;
        try {
            const { data } = await api.post(`${basePath}/leads/${selectedLead.id}/activities`, {
                ...activityForm,
                next_followup_at: activityForm.next_followup_at || null,
            });
            notify('CRM interaction logged!');
            setActivityForm({ activity_type: 'call', summary: '', outcome: '', next_followup_at: '' });
            setSelectedLead(data.lead);
            loadLeads();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to log activity', 'error');
        }
    };

    const handleSyncCustomers = async () => {
        try {
            const { data } = await api.post(`${basePath}/sync-customers`);
            notify(data.message);
            loadLeads();
        } catch {
            notify('Could not sync customers', 'error');
        }
    };

    const handleExportCsv = async () => {
        try {
            const res = await api.get(`${basePath}/export`, { responseType: 'blob' });
            const url = window.URL.createObjectURL(new Blob([res.data]));
            const link = document.createElement('a');
            link.href = url;
            link.setAttribute('download', 'riyansh-crm-leads.csv');
            document.body.appendChild(link);
            link.click();
            link.remove();
            notify('CRM CSV downloaded!');
        } catch {
            notify('Could not export CSV', 'error');
        }
    };

    const handleDeleteLead = async (id) => {
        await api.delete(`${basePath}/leads/${id}`);
        notify('Lead deleted from CRM.');
        if (selectedLead?.id === id) setSelectedLead(null);
        loadLeads();
    };

    return (
        <div className="space-y-5 min-w-0">
            {/* KPI Bar */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4">
                <div className="bg-white rounded-xl border border-slate-200 p-4">
                    <div className="text-xs text-slate-500">Total Leads</div>
                    <div className="text-2xl font-bold mt-1 text-slate-900">{summary.total_leads || 0}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4">
                    <div className="text-xs text-slate-500">Open Pipeline</div>
                    <div className="text-xl sm:text-2xl font-bold mt-1 text-amber-700">{formatINR(summary.open_pipeline_value)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4">
                    <div className="text-xs text-slate-500">Won Deals ({summary.won_count || 0})</div>
                    <div className="text-xl sm:text-2xl font-bold mt-1 text-emerald-700">{formatINR(summary.won_value)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4">
                    <div className="text-xs text-slate-500">Win Rate</div>
                    <div className="text-2xl font-bold mt-1 text-indigo-700">{summary.conversion_rate ?? 0}%</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4 col-span-2 sm:col-span-1">
                    <div className="text-xs text-slate-500">Follow-ups Due</div>
                    <div className="text-2xl font-bold mt-1 text-rose-600">{summary.due_followups || 0}</div>
                </div>
            </div>

            {/* Toolbar */}
            <div className="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 className="text-base sm:text-lg font-bold text-slate-900">{title}</h2>
                        <p className="text-xs text-slate-500">Track inquiries, custom orders, WhatsApp/call follow-ups & deal conversions</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={handleExportCsv}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 text-slate-700 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50"
                        >
                            <Download className="w-3.5 h-3.5" /> Export CSV
                        </button>
                        <button
                            type="button"
                            onClick={handleSyncCustomers}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-amber-700 text-amber-800 px-3 py-1.5 text-xs font-semibold hover:bg-amber-50"
                        >
                            <RefreshCw className="w-3.5 h-3.5" /> Sync Customers
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowNewForm(!showNewForm)}
                            className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 text-white px-3.5 py-1.5 text-xs font-semibold hover:bg-emerald-700"
                        >
                            <Plus className="w-3.5 h-3.5" /> Add Lead
                        </button>
                    </div>
                </div>

                {/* Filters Row */}
                <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search name, phone, city, code..."
                        className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs flex-1 min-w-[160px]"
                    />
                    <select value={stageFilter} onChange={(e) => setStageFilter(e.target.value)} className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                        <option value="">All Stages</option>
                        {STAGES.map(([val, label]) => <option key={val} value={val}>{label}</option>)}
                    </select>
                    <select value={priorityFilter} onChange={(e) => setPriorityFilter(e.target.value)} className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                        <option value="">All Priorities</option>
                        <option value="high">High Priority</option>
                        <option value="medium">Medium</option>
                        <option value="low">Low</option>
                    </select>
                    <select value={sourceFilter} onChange={(e) => setSourceFilter(e.target.value)} className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                        <option value="">All Sources</option>
                        <option value="website">Website</option>
                        <option value="whatsapp">WhatsApp</option>
                        <option value="instagram">Instagram</option>
                        <option value="marketplace_inquiry">Bulk Inquiry</option>
                        <option value="vendor_onboarding">Vendor Onboarding</option>
                        <option value="marketplace_customer">Synced Buyer</option>
                    </select>
                    <button
                        type="button"
                        onClick={() => setDueOnly(!dueOnly)}
                        className={`px-3 py-1.5 rounded-lg text-xs font-semibold border ${
                            dueOnly ? 'bg-rose-600 text-white border-rose-600' : 'bg-white text-slate-700 border-slate-300'
                        }`}
                    >
                        Due Follow-ups
                    </button>

                    <div className="inline-flex rounded-lg border border-slate-300 overflow-hidden ml-auto">
                        <button
                            type="button"
                            onClick={() => setViewMode('board')}
                            className={`px-2.5 py-1.5 text-xs flex items-center gap-1 ${viewMode === 'board' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'}`}
                        >
                            <Columns3 className="w-3.5 h-3.5" /> Board
                        </button>
                        <button
                            type="button"
                            onClick={() => setViewMode('list')}
                            className={`px-2.5 py-1.5 text-xs flex items-center gap-1 ${viewMode === 'list' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'}`}
                        >
                            <List className="w-3.5 h-3.5" /> List
                        </button>
                    </div>
                </div>
            </div>

            {/* New Lead Form */}
            {showNewForm && (
                <form onSubmit={handleCreateLead} className="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div className="sm:col-span-3 font-bold text-sm text-slate-900 flex items-center gap-2">
                        <UserPlus className="w-4 h-4 text-emerald-600" /> Add New CRM Lead / Inquiry
                    </div>
                    <input required placeholder="Contact Name *" value={leadForm.contact_name} onChange={(e) => setLeadForm({ ...leadForm, contact_name: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="Company / Shop Name" value={leadForm.company_name} onChange={(e) => setLeadForm({ ...leadForm, company_name: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="Phone / WhatsApp" value={leadForm.phone} onChange={(e) => setLeadForm({ ...leadForm, phone: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input type="email" placeholder="Email" value={leadForm.email} onChange={(e) => setLeadForm({ ...leadForm, email: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="City" value={leadForm.city} onChange={(e) => setLeadForm({ ...leadForm, city: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input type="number" placeholder="Est. Deal Value (₹)" value={leadForm.estimated_value} onChange={(e) => setLeadForm({ ...leadForm, estimated_value: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <select value={leadForm.source} onChange={(e) => setLeadForm({ ...leadForm, source: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="website">Website Inquiry</option>
                        <option value="whatsapp">WhatsApp</option>
                        <option value="instagram">Instagram</option>
                        <option value="referral">Referral</option>
                        <option value="marketplace_inquiry">Bulk / Corporate</option>
                        <option value="vendor_onboarding">Vendor Onboarding</option>
                    </select>
                    <select value={leadForm.priority} onChange={(e) => setLeadForm({ ...leadForm, priority: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="low">Low Priority</option>
                        <option value="medium">Medium Priority</option>
                        <option value="high">High Priority</option>
                    </select>
                    <input type="datetime-local" value={leadForm.next_followup_at} onChange={(e) => setLeadForm({ ...leadForm, next_followup_at: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="Tags (comma separated, e.g. VIP, Bulk, Custom)" value={leadForm.tags_text} onChange={(e) => setLeadForm({ ...leadForm, tags_text: e.target.value })} className="sm:col-span-3 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <textarea rows={2} placeholder="Requirement notes..." value={leadForm.notes} onChange={(e) => setLeadForm({ ...leadForm, notes: e.target.value })} className="sm:col-span-3 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <div className="sm:col-span-3 flex gap-2">
                        <button type="submit" className="rounded-lg bg-slate-900 text-white px-5 py-2 text-xs font-semibold">Save Lead</button>
                        <button type="button" onClick={() => setShowNewForm(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-xs">Cancel</button>
                    </div>
                </form>
            )}

            {/* Main Pipeline + Detail Split */}
            <div className="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
                <div className={selectedLead ? 'xl:col-span-7 min-w-0 w-full' : 'xl:col-span-12 min-w-0 w-full'}>
                    {viewMode === 'board' ? (
                        <div className="flex gap-3.5 overflow-x-auto pb-3 admin-sidebar-scroll snap-x">
                            {STAGES.filter(([st]) => !stageFilter || st === stageFilter).map(([stageKey, stageLabel, badgeCls]) => {
                                const stageLeads = leads.filter((l) => l.stage === stageKey);
                                return (
                                    <div key={stageKey} className="w-[260px] shrink-0 bg-slate-100 rounded-xl border border-slate-200 p-3 space-y-2.5 min-h-[240px] snap-start">
                                        <div className="flex items-center justify-between gap-2 px-1">
                                            <span className={`text-[11px] font-bold px-2.5 py-0.5 rounded-full whitespace-nowrap ${badgeCls}`}>{stageLabel}</span>
                                            <span className="text-xs font-semibold text-slate-600 shrink-0">{stageLeads.length}</span>
                                        </div>
                                        {stageLeads.length === 0 ? (
                                            <div className="text-[11px] text-slate-400 text-center py-8">No leads</div>
                                        ) : stageLeads.map((lead) => (
                                            <div
                                                key={lead.id}
                                                onClick={() => openLeadDetail(lead)}
                                                className={`bg-white rounded-xl border p-3 cursor-pointer transition space-y-2 hover:shadow-sm min-w-0 ${
                                                    selectedLead?.id === lead.id ? 'border-emerald-600 ring-1 ring-emerald-600' : 'border-slate-200'
                                                }`}
                                            >
                                                <div className="flex items-start justify-between gap-2 min-w-0">
                                                    <div className="font-semibold text-sm text-slate-900 truncate min-w-0 flex-1">{lead.contact_name}</div>
                                                    <span className={`text-[10px] uppercase font-bold shrink-0 px-1.5 py-0.5 rounded ${
                                                        lead.priority === 'high' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700'
                                                    }`}>
                                                        {lead.priority}
                                                    </span>
                                                </div>
                                                {lead.company_name && <div className="text-xs text-slate-500 truncate">{lead.company_name}</div>}
                                                {Array.isArray(lead.tags) && lead.tags.length > 0 && (
                                                    <div className="flex flex-wrap gap-1">
                                                        {lead.tags.slice(0, 3).map((t, i) => (
                                                            <span key={i} className="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">{t}</span>
                                                        ))}
                                                    </div>
                                                )}
                                                <div className="flex flex-wrap items-center justify-between gap-1 text-xs pt-1.5 border-t border-slate-100">
                                                    <span className="font-bold text-emerald-700 whitespace-nowrap">{formatINR(lead.estimated_value)}</span>
                                                    <span className="text-[11px] text-slate-500 truncate max-w-[115px]">{lead.phone || lead.city || lead.source}</span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                );
                            })}
                        </div>
                    ) : (
                        <div className="bg-white rounded-xl border border-slate-200 overflow-x-auto">
                            <div className="divide-y divide-slate-100 min-w-[420px]">
                                {leads.length === 0 ? (
                                    <div className="p-8 text-center text-sm text-slate-500">No CRM leads matched your filters.</div>
                                ) : leads.map((lead) => (
                                    <div
                                        key={lead.id}
                                        onClick={() => openLeadDetail(lead)}
                                        className="p-4 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-50 cursor-pointer text-sm"
                                    >
                                        <div>
                                            <div className="font-bold text-slate-900">
                                                {lead.contact_name} <span className="text-xs font-mono font-normal text-slate-500">({lead.lead_code})</span>
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                {lead.company_name ? `${lead.company_name} • ` : ''}{lead.phone || lead.email} {lead.city ? `• ${lead.city}` : ''}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2 text-xs">
                                            <span className="uppercase px-2.5 py-0.5 rounded-full bg-slate-100 font-semibold">{lead.stage.replace('_', ' ')}</span>
                                            <span className="font-bold text-emerald-700">{formatINR(lead.estimated_value)}</span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>

                {/* Selected Lead Drawer & Timeline */}
                {selectedLead && (
                    <div className="order-first xl:order-none xl:col-span-5 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 space-y-4 h-fit shadow-xs min-w-0">
                        <div className="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                            <div>
                                <div className="text-[11px] font-mono font-bold text-amber-700">{selectedLead.lead_code} • {selectedLead.source}</div>
                                <h3 className="text-xl font-bold text-slate-900">{selectedLead.contact_name}</h3>
                                {selectedLead.company_name && <div className="text-xs text-slate-500">{selectedLead.company_name}</div>}
                            </div>
                            <div className="flex items-center gap-1">
                                <button onClick={startEditingLead} className="p-2 text-slate-600 hover:bg-slate-100 rounded-lg" title="Edit Lead">
                                    <Edit3 className="w-4 h-4" />
                                </button>
                                <button onClick={() => handleDeleteLead(selectedLead.id)} className="p-2 text-rose-600 hover:bg-rose-50 rounded-lg" title="Delete Lead">
                                    <Trash2 className="w-4 h-4" />
                                </button>
                                <button onClick={() => setSelectedLead(null)} className="p-2 text-slate-500 hover:bg-slate-100 rounded-lg" title="Close Panel">
                                    <X className="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        {/* Quick Outreach Buttons (Call / WhatsApp / Email) */}
                        <div className="flex flex-wrap gap-2">
                            {selectedLead.phone && (
                                <>
                                    <a href={`tel:${selectedLead.phone}`} className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 text-white px-3 py-1.5 text-xs font-semibold">
                                        <Phone className="w-3.5 h-3.5" /> Call
                                    </a>
                                    <a
                                        href={`https://wa.me/91${selectedLead.phone.replace(/\D/g, '').slice(-10)}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 text-white px-3 py-1.5 text-xs font-semibold"
                                    >
                                        <MessageCircle className="w-3.5 h-3.5" /> WhatsApp
                                    </a>
                                </>
                            )}
                            {selectedLead.email && (
                                <a href={`mailto:${selectedLead.email}`} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 text-slate-700 px-3 py-1.5 text-xs font-semibold">
                                    <Mail className="w-3.5 h-3.5" /> Email
                                </a>
                            )}
                        </div>

                        {editingLead ? (
                            <form onSubmit={handleSaveEditLead} className="bg-slate-50 rounded-xl p-3.5 border border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                                <input required value={editForm.contact_name} onChange={(e) => setEditForm({ ...editForm, contact_name: e.target.value })} placeholder="Name" className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <input value={editForm.company_name} onChange={(e) => setEditForm({ ...editForm, company_name: e.target.value })} placeholder="Company" className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <input value={editForm.phone} onChange={(e) => setEditForm({ ...editForm, phone: e.target.value })} placeholder="Phone" className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <input value={editForm.email} onChange={(e) => setEditForm({ ...editForm, email: e.target.value })} placeholder="Email" className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <input value={editForm.city} onChange={(e) => setEditForm({ ...editForm, city: e.target.value })} placeholder="City" className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <input type="number" value={editForm.estimated_value} onChange={(e) => setEditForm({ ...editForm, estimated_value: e.target.value })} placeholder="Value ₹" className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <select value={editForm.priority} onChange={(e) => setEditForm({ ...editForm, priority: e.target.value })} className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                                    <option value="low">Low</option>
                                    <option value="medium">Medium</option>
                                    <option value="high">High</option>
                                </select>
                                <input type="datetime-local" value={editForm.next_followup_at} onChange={(e) => setEditForm({ ...editForm, next_followup_at: e.target.value })} className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <input value={editForm.tags_text} onChange={(e) => setEditForm({ ...editForm, tags_text: e.target.value })} placeholder="Tags (comma separated)" className="sm:col-span-2 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <textarea rows={2} value={editForm.notes} onChange={(e) => setEditForm({ ...editForm, notes: e.target.value })} placeholder="Notes" className="sm:col-span-2 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                                <div className="sm:col-span-2 flex gap-2">
                                    <button type="submit" className="rounded-lg bg-emerald-600 text-white px-4 py-1.5 font-semibold">Save</button>
                                    <button type="button" onClick={() => setEditingLead(false)} className="rounded-lg border border-slate-300 bg-white px-3 py-1.5">Cancel</button>
                                </div>
                            </form>
                        ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <div className="p-2.5 rounded-lg bg-slate-50">Phone: <strong>{selectedLead.phone || '—'}</strong></div>
                                <div className="p-2.5 rounded-lg bg-slate-50 truncate">Email: <strong>{selectedLead.email || '—'}</strong></div>
                                <div className="p-2.5 rounded-lg bg-slate-50">Est. Value: <strong className="text-emerald-700">{formatINR(selectedLead.estimated_value)}</strong></div>
                                <div className="p-2.5 rounded-lg bg-slate-50 flex items-center gap-1"><Calendar className="w-3.5 h-3.5 shrink-0" /> {selectedLead.next_followup_at ? formatIST(selectedLead.next_followup_at) : 'No follow-up'}</div>
                            </div>
                        )}

                        {customerStats && (
                            <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-xs flex justify-between">
                                <span>Linked Orders: <strong>{customerStats.orders_count}</strong></span>
                                <span>Lifetime Spend: <strong>{formatINR(customerStats.total_spent)}</strong></span>
                            </div>
                        )}

                        <div>
                            <label className="block text-xs font-semibold uppercase text-slate-500 mb-1">Pipeline Stage</label>
                            <select
                                value={selectedLead.stage}
                                onChange={(e) => handleStageChange(selectedLead.id, e.target.value)}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold bg-white"
                            >
                                {STAGES.map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>

                        {/* Log Interaction */}
                        <form onSubmit={handleLogActivity} className="bg-slate-50 rounded-xl p-3.5 space-y-2.5 border border-slate-200">
                            <div className="text-xs font-bold uppercase text-slate-700 flex items-center gap-1.5">
                                <MessageSquare className="w-3.5 h-3.5 text-emerald-600" /> Log Call / WhatsApp / Follow-up
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <select
                                    value={activityForm.activity_type}
                                    onChange={(e) => setActivityForm({ ...activityForm, activity_type: e.target.value })}
                                    className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs w-full"
                                >
                                    <option value="call">Phone Call</option>
                                    <option value="whatsapp">WhatsApp</option>
                                    <option value="email">Email</option>
                                    <option value="meeting">Meeting</option>
                                    <option value="follow_up">Follow-up Reminder</option>
                                    <option value="note">Internal Note</option>
                                </select>
                                <input
                                    type="datetime-local"
                                    value={activityForm.next_followup_at}
                                    onChange={(e) => setActivityForm({ ...activityForm, next_followup_at: e.target.value })}
                                    className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                    title="Next follow-up date"
                                />
                            </div>
                            <input
                                required
                                placeholder="Summary (e.g. Sent quote for 15 pcs 4mm Macrame)"
                                value={activityForm.summary}
                                onChange={(e) => setActivityForm({ ...activityForm, summary: e.target.value })}
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                            />
                            <textarea
                                rows={2}
                                placeholder="Detailed outcome / customer feedback..."
                                value={activityForm.outcome}
                                onChange={(e) => setActivityForm({ ...activityForm, outcome: e.target.value })}
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                            />
                            <button type="submit" className="w-full rounded-lg bg-slate-900 text-white py-2 text-xs font-semibold">
                                Save Interaction
                            </button>
                        </form>

                        {/* Timeline */}
                        <div className="space-y-2 max-h-60 overflow-y-auto pr-1">
                            <div className="text-xs font-bold uppercase text-slate-500">Activity Timeline</div>
                            {(selectedLead.activities || []).map((act) => (
                                <div key={act.id} className="p-2.5 rounded-lg border border-slate-100 bg-slate-50/50 text-xs space-y-1">
                                    <div className="flex justify-between font-semibold">
                                        <span className="inline-flex items-center gap-1 text-emerald-700 uppercase">
                                            <CheckCircle2 className="w-3 h-3" /> {act.activity_type.replace('_', ' ')}
                                        </span>
                                        <span className="text-slate-400">{formatIST(act.created_at)}</span>
                                    </div>
                                    <div className="font-medium text-slate-900">{act.summary}</div>
                                    {act.outcome && <div className="text-slate-600">{act.outcome}</div>}
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
