import React, { Suspense, lazy, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Edit3,
    ExternalLink,
    Eye,
    EyeOff,
    FileText,
    HelpCircle,
    Image as ImageIcon,
    LayoutTemplate,
    Megaphone,
    Plus,
    Sparkles,
    Trash2,
} from 'lucide-react';
import api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { generatePageSeoFromFields } from '../utils/seo';

const PageBuilderStudio = lazy(() => import('./PageBuilderStudio'));

const BLOCK_TYPES = [
    ['all', 'All Content', FileText],
    ['page', 'Web Pages', FileText],
    ['banner', 'Hero & Banners', ImageIcon],
    ['promo_card', 'Promo Cards', Sparkles],
    ['announcement', 'Announcements', Megaphone],
    ['faq', 'FAQs', HelpCircle],
];

const EMPTY_FORM = {
    title: '',
    slug: '',
    block_type: 'page',
    subtitle: '',
    content: '',
    cta_label: '',
    cta_url: '',
    meta_title: '',
    meta_description: '',
    meta_keywords: '',
    og_image: '',
    placement: 'home_hero',
    sort_order: '1',
    is_active: true,
    show_in_header: false,
    show_in_footer: true,
};

export default function CmsPanel({ initialFilter = 'all', builderFocused = false }) {
    const { notify } = useAuth();
    const [blocks, setBlocks] = useState([]);
    const [filterType, setFilterType] = useState(initialFilter);
    const [editingId, setEditingId] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [form, setForm] = useState(EMPTY_FORM);
    const [imageFile, setImageFile] = useState(null);
    const [builderTarget, setBuilderTarget] = useState(null); // { page: null|obj, template: 'story'|'lookbook' }

    useEffect(() => {
        setFilterType(initialFilter);
    }, [initialFilter]);

    const loadBlocks = async () => {
        try {
            const { data } = await api.get('/admin/cms', {
                params: filterType !== 'all' ? { block_type: filterType } : {},
            });
            setBlocks(data.blocks || []);
        } catch {
            notify('Failed to load CMS content', 'error');
        }
    };

    useEffect(() => {
        loadBlocks();
    }, [filterType]);

    const openCreate = () => {
        setEditingId(null);
        setForm({ ...EMPTY_FORM, block_type: filterType === 'all' ? 'page' : filterType });
        setImageFile(null);
        setShowForm(true);
    };

    const openEdit = (b) => {
        setEditingId(b.id);
        setForm({
            title: b.title || '',
            slug: b.slug || '',
            block_type: b.block_type || 'banner',
            subtitle: b.subtitle || '',
            content: b.content || '',
            cta_label: b.cta_label || '',
            cta_url: b.cta_url || '',
            meta_title: b.meta_title || '',
            meta_description: b.meta_description || '',
            meta_keywords: b.meta_keywords || '',
            og_image: b.og_image || '',
            placement: b.placement || 'home_hero',
            sort_order: String(b.sort_order ?? 1),
            is_active: Boolean(b.is_active),
            show_in_header: Boolean(b.show_in_header),
            show_in_footer: Boolean(b.show_in_footer),
        });
        setImageFile(null);
        setShowForm(true);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        const autoSeo = generatePageSeoFromFields({
            title: form.title,
            slug: form.slug,
            subtitle: form.subtitle,
            content: form.content,
        });
        const payloadForm = {
            ...form,
            meta_title: String(form.meta_title || '').trim() || autoSeo.meta_title,
            meta_description: String(form.meta_description || '').trim() || autoSeo.meta_description,
            meta_keywords: String(form.meta_keywords || '').trim() || autoSeo.meta_keywords,
            og_image: String(form.og_image || '').trim() || autoSeo.og_image,
        };
        const fd = new FormData();
        Object.entries(payloadForm).forEach(([k, v]) => {
            if (typeof v === 'boolean') fd.append(k, v ? '1' : '0');
            else if (v !== '' && v !== null) fd.append(k, v);
        });
        if (imageFile) fd.append('image', imageFile);

        try {
            if (editingId) {
                await api.post(`/admin/cms/${editingId}`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                notify('CMS content updated!');
            } else {
                await api.post('/admin/cms', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                notify('CMS content published!');
            }
            setShowForm(false);
            setEditingId(null);
            loadBlocks();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to save CMS item', 'error');
        }
    };

    const togglePublish = async (b) => {
        await api.post(`/admin/cms/${b.id}`, { is_active: !b.is_active });
        notify(b.is_active ? 'Moved to Draft' : 'Published Live');
        loadBlocks();
    };

    const handleDelete = async (id) => {
        await api.delete(`/admin/cms/${id}`);
        notify('CMS item deleted.');
        loadBlocks();
    };

    const handleSaveFromBuilder = async (builderPayload) => {
        try {
            const payload = {
                ...builderPayload,
                block_type: 'page',
                placement: 'footer',
            };
            if (builderPayload.id) {
                await api.post(`/admin/cms/${builderPayload.id}`, payload);
                notify('Visual page updated & published!');
            } else {
                await api.post('/admin/cms', payload);
                notify('New visual page built & published!');
            }
            setBuilderTarget(null);
            loadBlocks();
        } catch (err) {
            notify(err.response?.data?.message || 'Could not save builder page', 'error');
        }
    };

    return (
        <div className="space-y-5 min-w-0">
            {builderTarget && (
                <Suspense fallback={<div className="fixed inset-0 z-50 bg-white flex items-center justify-center text-sm font-semibold">Loading Visual Page Builder...</div>}>
                    <PageBuilderStudio
                        initialPage={builderTarget.page}
                        initialTemplate={builderTarget.template || 'story'}
                        onSave={handleSaveFromBuilder}
                        onClose={() => setBuilderTarget(null)}
                    />
                </Suspense>
            )}

            {builderFocused && (
                <div className="bg-gradient-to-r from-slate-900 to-emerald-950 text-white rounded-xl p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 shadow-sm">
                    <div className="space-y-1">
                        <div className="text-[10px] uppercase tracking-[0.16em] text-emerald-300 font-semibold">Open-Source Visual Page Builder (Puck)</div>
                        <h2 className="font-bold text-lg">Build &amp; Edit Custom Website Pages Visually</h2>
                        <p className="text-xs text-slate-300">Drag and drop Hero Banners, Feature Grids, Split Images, FAQs, and CTA Banners with instant live publishing at <code className="font-mono text-emerald-200">/pages/your-slug</code>.</p>
                    </div>
                    <div className="flex flex-wrap gap-2 shrink-0">
                        <button
                            type="button"
                            onClick={() => setBuilderTarget({ page: null, template: 'story' })}
                            className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold"
                        >
                            <LayoutTemplate className="w-4 h-4" /> + New Story Page
                        </button>
                        <button
                            type="button"
                            onClick={() => setBuilderTarget({ page: null, template: 'lookbook' })}
                            className="inline-flex items-center gap-1.5 rounded-lg bg-white text-slate-900 hover:bg-slate-100 px-4 py-2 text-xs font-semibold"
                        >
                            <Sparkles className="w-4 h-4 text-amber-600" /> + New Lookbook Page
                        </button>
                    </div>
                </div>
            )}
            {/* CMS Summary Stats */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
                    <div className="text-xs text-slate-500">Total CMS Items</div>
                    <div className="text-2xl font-bold mt-1 text-slate-900">{blocks.length}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
                    <div className="text-xs text-slate-500">Published Pages</div>
                    <div className="text-2xl font-bold mt-1 text-emerald-700">
                        {blocks.filter((b) => b.block_type === 'page' && b.is_active).length}
                    </div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
                    <div className="text-xs text-slate-500">Active Banners</div>
                    <div className="text-2xl font-bold mt-1 text-indigo-700">
                        {blocks.filter((b) => b.block_type === 'banner' && b.is_active).length}
                    </div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
                    <div className="text-xs text-slate-500">FAQs & Notices</div>
                    <div className="text-2xl font-bold mt-1 text-amber-700">
                        {blocks.filter((b) => ['faq', 'announcement'].includes(b.block_type)).length}
                    </div>
                </div>
            </div>

            {/* Header & Type Filters */}
            <div className="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                <div className="flex flex-wrap gap-2">
                    {BLOCK_TYPES.map(([type, label, Icon]) => (
                        <button
                            key={type}
                            type="button"
                            onClick={() => setFilterType(type)}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                                filterType === type ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                            }`}
                        >
                            <Icon className="w-3.5 h-3.5" />
                            <span>{label}</span>
                        </button>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        onClick={() => setBuilderTarget({ page: null, template: 'story' })}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 text-white px-4 py-2 text-xs font-semibold hover:bg-indigo-700"
                    >
                        <LayoutTemplate className="w-3.5 h-3.5" /> Open Page Builder
                    </button>
                    <button
                        type="button"
                        onClick={openCreate}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 text-white px-4 py-2 text-xs font-semibold hover:bg-emerald-700"
                    >
                        <Plus className="w-3.5 h-3.5" /> Create CMS Content
                    </button>
                </div>
            </div>

            {/* Create / Edit Form */}
            {showForm && (
                <form onSubmit={handleSubmit} className="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 shadow-xs">
                    <div className="sm:col-span-2 flex justify-between items-center border-b border-slate-100 pb-3">
                        <h3 className="text-base font-bold text-slate-900">{editingId ? 'Edit CMS Item' : 'Create New CMS Page / Banner'}</h3>
                        <button type="button" onClick={() => setShowForm(false)} className="text-xs text-slate-500 underline">Close</button>
                    </div>

                    <select value={form.block_type} onChange={(e) => setForm({ ...form, block_type: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="page">Web Page (/pages/slug)</option>
                        <option value="banner">Hero / Promo Banner</option>
                        <option value="announcement">Top Announcement Strip</option>
                        <option value="faq">FAQ Item</option>
                        <option value="promo_card">Promo Card</option>
                    </select>
                    <input required placeholder="Title *" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="URL Slug (auto if blank, e.g. about-us)" value={form.slug} onChange={(e) => setForm({ ...form, slug: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="Subtitle / Eyebrow" value={form.subtitle} onChange={(e) => setForm({ ...form, subtitle: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />

                    <textarea required rows={5} placeholder="Page Body / Banner Copy / FAQ Answer..." value={form.content} onChange={(e) => setForm({ ...form, content: e.target.value })} className="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm" />

                    <input placeholder="CTA Button Label (optional)" value={form.cta_label} onChange={(e) => setForm({ ...form, cta_label: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="CTA Link URL (e.g. /marketplace)" value={form.cta_url} onChange={(e) => setForm({ ...form, cta_url: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />

                    <div className="sm:col-span-2 flex items-center justify-between gap-2 pt-1">
                        <span className="text-xs font-semibold text-slate-600">SEO Metadata &amp; Dynamic 1200×630 OG Image (auto-generated if blank)</span>
                        <button
                            type="button"
                            onClick={() => {
                                const auto = generatePageSeoFromFields({
                                    title: form.title,
                                    slug: form.slug,
                                    subtitle: form.subtitle,
                                    content: form.content,
                                });
                                setForm({ ...form, ...auto });
                            }}
                            className="rounded-lg border border-slate-300 bg-slate-50 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            Auto-Generate Page SEO
                        </button>
                    </div>
                    <input placeholder="SEO Meta Title (auto-generated)" value={form.meta_title} onChange={(e) => setForm({ ...form, meta_title: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="SEO Keywords (comma-separated, auto)" value={form.meta_keywords} onChange={(e) => setForm({ ...form, meta_keywords: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="SEO Meta Description (auto-generated)" value={form.meta_description} onChange={(e) => setForm({ ...form, meta_description: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <input placeholder="OG Image URL (auto /og/render.png)" value={form.og_image} onChange={(e) => setForm({ ...form, og_image: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />

                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1">Banner / Page Image (optional)</label>
                        <input type="file" accept="image/*" onChange={(e) => setImageFile(e.target.files[0])} className="text-xs" />
                    </div>
                    <input type="number" placeholder="Sort Order" value={form.sort_order} onChange={(e) => setForm({ ...form, sort_order: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />

                    <div className="sm:col-span-2 flex flex-wrap gap-6 text-xs font-medium pt-1">
                        <label className="inline-flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} /> Published (Live)</label>
                        <label className="inline-flex items-center gap-2"><input type="checkbox" checked={form.show_in_footer} onChange={(e) => setForm({ ...form, show_in_footer: e.target.checked })} /> Show Link in Footer</label>
                        <label className="inline-flex items-center gap-2"><input type="checkbox" checked={form.show_in_header} onChange={(e) => setForm({ ...form, show_in_header: e.target.checked })} /> Feature in Header</label>
                    </div>

                    <div className="sm:col-span-2 flex gap-2">
                        <button type="submit" className="rounded-lg bg-slate-900 text-white px-6 py-2.5 text-xs font-semibold">
                            {editingId ? 'Save Changes' : 'Publish Content'}
                        </button>
                    </div>
                </form>
            )}

            {/* Standard Admin Data Table */}
            <div className="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-xs">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase">
                            <tr>
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3">Title & Slug</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Order</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {blocks.map((b) => (
                                <tr key={b.id} className="hover:bg-slate-50/70">
                                    <td className="px-4 py-3">
                                        <span className="text-[10px] uppercase font-bold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                                            {b.block_type}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="font-bold text-sm text-slate-900">{b.title}</div>
                                        <div className="text-slate-500 font-mono">
                                            /{b.block_type === 'page' ? `pages/${b.slug}` : b.slug}
                                            {b.show_in_header ? ' • Header' : ''}
                                            {b.show_in_footer ? ' • Footer' : ''}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <span className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${b.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700'}`}>
                                            {b.is_active ? 'Published' : 'Draft'}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 font-semibold text-slate-700">{b.sort_order}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center justify-end gap-1.5">
                                            {b.block_type === 'page' && (
                                                <button
                                                    type="button"
                                                    onClick={() => setBuilderTarget({ page: b, template: 'story' })}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-[11px] font-semibold"
                                                    title="Edit visually with Open-Source Page Builder"
                                                >
                                                    <LayoutTemplate className="w-3.5 h-3.5" /> Builder
                                                </button>
                                            )}
                                            {b.block_type === 'page' && b.is_active && (
                                                <Link to={`/pages/${b.slug}`} className="p-1.5 rounded-lg border border-slate-200 text-emerald-700 hover:bg-slate-100" title="View Live Page">
                                                    <ExternalLink className="w-4 h-4" />
                                                </Link>
                                            )}
                                            <button type="button" onClick={() => togglePublish(b)} className="p-1.5 rounded-lg border border-slate-200 hover:bg-slate-100" title={b.is_active ? 'Unpublish' : 'Publish'}>
                                                {b.is_active ? <Eye className="w-4 h-4 text-emerald-600" /> : <EyeOff className="w-4 h-4 text-slate-500" />}
                                            </button>
                                            <button type="button" onClick={() => openEdit(b)} className="p-1.5 rounded-lg border border-slate-200 text-indigo-600 hover:bg-slate-100" title="Edit">
                                                <Edit3 className="w-4 h-4" />
                                            </button>
                                            <button type="button" onClick={() => handleDelete(b.id)} className="p-1.5 rounded-lg border border-slate-200 text-rose-600 hover:bg-rose-50" title="Delete">
                                                <Trash2 className="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
