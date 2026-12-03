import React, { useMemo, useState } from 'react';
import {
    AlertTriangle,
    FolderTree,
    ImagePlus,
    Pencil,
    Plus,
    Search,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import api from '../api/client';

const EMPTY_CREATE_FORM = {
    parent_id: '',
    name: '',
    description: '',
    sort_order: '0',
    is_active: true,
    image_path: '',
    imageFile: null,
    imagePreview: '',
};

export default function AdminCategoriesPanel({
    categories = [],
    categoryTree = [],
    notify,
    onRefresh,
}) {
    const [searchQuery, setSearchQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [createForm, setCreateForm] = useState(EMPTY_CREATE_FORM);
    const [savingCreate, setSavingCreate] = useState(false);

    const [editModal, setEditModal] = useState(null);
    const [savingEdit, setSavingEdit] = useState(false);

    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleteCascade, setDeleteCascade] = useState(false);
    const [deleteForce, setDeleteForce] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [uploadingImageId, setUploadingImageId] = useState(null);

    const parentOptionsForSelect = useMemo(() => {
        const list = [];
        categoryTree.forEach((p) => {
            list.push({ id: p.id, label: p.name, depth: 0 });
            (p.children || []).forEach((c) => {
                list.push({ id: c.id, label: `${p.name} → ${c.name}`, depth: 1 });
            });
        });
        return list;
    }, [categoryTree]);

    const collectDescendantIds = (cat) => {
        const ids = new Set();
        const walk = (node) => {
            (node?.children || []).forEach((c) => {
                ids.add(Number(c.id));
                walk(c);
            });
        };
        walk(cat);
        return ids;
    };

    const filteredTree = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        const matchStatus = (item) => {
            if (statusFilter === 'active') return item.is_active !== false;
            if (statusFilter === 'inactive') return item.is_active === false;
            return true;
        };
        const matchQuery = (item) =>
            !q
            || String(item.name || '').toLowerCase().includes(q)
            || String(item.slug || '').toLowerCase().includes(q)
            || String(item.description || '').toLowerCase().includes(q);

        const filterChild = (child) => {
            const subMatches = (child.children || []).filter((gc) => matchStatus(gc) && matchQuery(gc));
            const selfMatches = matchStatus(child) && (matchQuery(child) || subMatches.length > 0);
            if (!selfMatches && subMatches.length === 0) return null;
            return { ...child, children: q ? subMatches : (child.children || []).filter(matchStatus) };
        };

        return categoryTree
            .map((parent) => {
                const visibleChildren = (parent.children || []).map(filterChild).filter(Boolean);
                const parentMatches = matchStatus(parent) && (matchQuery(parent) || visibleChildren.length > 0);
                if (!parentMatches && visibleChildren.length === 0) return null;
                return {
                    ...parent,
                    children: q ? visibleChildren : (parent.children || []).map((c) => ({
                        ...c,
                        children: (c.children || []).filter(matchStatus),
                    })).filter(matchStatus),
                };
            })
            .filter(Boolean);
    }, [categoryTree, searchQuery, statusFilter]);

    const withImageCount = useMemo(
        () => categories.filter((c) => Boolean(String(c.image_path || '').trim())).length,
        [categories]
    );

    const handleCreateFileChange = (file) => {
        if (createForm.imagePreview) {
            URL.revokeObjectURL(createForm.imagePreview);
        }
        if (!file) {
            setCreateForm((prev) => ({ ...prev, imageFile: null, imagePreview: '' }));
            return;
        }
        setCreateForm((prev) => ({
            ...prev,
            imageFile: file,
            imagePreview: URL.createObjectURL(file),
        }));
    };

    const handleCreateSubmit = async (e) => {
        e.preventDefault();
        if (!createForm.name.trim()) return;
        setSavingCreate(true);
        try {
            const fd = new FormData();
            fd.append('name', createForm.name.trim());
            if (createForm.parent_id) fd.append('parent_id', createForm.parent_id);
            if (createForm.description.trim()) fd.append('description', createForm.description.trim());
            fd.append('sort_order', createForm.sort_order || '0');
            fd.append('is_active', createForm.is_active ? '1' : '0');
            if (createForm.imageFile) {
                fd.append('image', createForm.imageFile);
            } else if (createForm.image_path.trim()) {
                fd.append('image_path', createForm.image_path.trim());
            }

            await api.post('/admin/categories', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            if (createForm.imagePreview) {
                URL.revokeObjectURL(createForm.imagePreview);
            }
            setCreateForm(EMPTY_CREATE_FORM);
            notify(createForm.parent_id ? 'Child category created!' : 'Parent category created!');
            onRefresh();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to create category.', 'error');
        } finally {
            setSavingCreate(false);
        }
    };

    const openEditModal = (cat) => {
        setEditModal({
            id: cat.id,
            rawNode: cat,
            parent_id: cat.parent_id ? String(cat.parent_id) : '',
            name: cat.name || '',
            slug: cat.slug || '',
            description: cat.description || '',
            sort_order: String(cat.sort_order ?? 0),
            is_active: cat.is_active !== false,
            image_path: cat.image_path || '',
            imageFile: null,
            imagePreview: '',
            remove_image: false,
        });
    };

    const closeEditModal = () => {
        if (editModal?.imagePreview) {
            URL.revokeObjectURL(editModal.imagePreview);
        }
        setEditModal(null);
    };

    const handleEditFileChange = (file) => {
        if (!editModal) return;
        if (editModal.imagePreview) {
            URL.revokeObjectURL(editModal.imagePreview);
        }
        if (!file) {
            setEditModal((prev) => ({ ...prev, imageFile: null, imagePreview: '' }));
            return;
        }
        setEditModal((prev) => ({
            ...prev,
            imageFile: file,
            imagePreview: URL.createObjectURL(file),
            remove_image: false,
        }));
    };

    const handleSaveEdit = async (e) => {
        e.preventDefault();
        if (!editModal || !editModal.name.trim()) return;
        setSavingEdit(true);
        try {
            const fd = new FormData();
            fd.append('name', editModal.name.trim());
            fd.append('parent_id', editModal.parent_id || '');
            fd.append('slug', editModal.slug.trim());
            fd.append('description', editModal.description || '');
            fd.append('sort_order', editModal.sort_order || '0');
            fd.append('is_active', editModal.is_active ? '1' : '0');
            if (editModal.imageFile) {
                fd.append('image', editModal.imageFile);
            } else if (editModal.remove_image) {
                fd.append('remove_image', '1');
            } else {
                fd.append('image_path', editModal.image_path.trim());
            }

            await api.post(`/admin/categories/${editModal.id}`, fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            notify(editModal.parent_id ? 'Child category updated!' : 'Category updated!');
            closeEditModal();
            onRefresh();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to update category.', 'error');
        } finally {
            setSavingEdit(false);
        }
    };

    const handleQuickImageUpload = async (cat, file) => {
        if (!file) return;
        setUploadingImageId(cat.id);
        try {
            const fd = new FormData();
            fd.append('image', file);
            await api.post(`/admin/categories/${cat.id}/image`, fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            notify(`Image uploaded & optimized for "${cat.name}".`);
            onRefresh();
        } catch (err) {
            notify(err.response?.data?.message || 'Category image upload failed.', 'error');
        } finally {
            setUploadingImageId(null);
        }
    };

    const openDeleteDialog = (cat) => {
        setDeleteTarget(cat);
        setDeleteCascade(false);
        setDeleteForce(false);
    };

    const confirmDelete = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        try {
            const params = new URLSearchParams();
            if (deleteCascade) params.set('cascade', '1');
            if (deleteForce) params.set('force', '1');
            const qs = params.toString() ? `?${params.toString()}` : '';
            const res = await api.delete(`/admin/categories/${deleteTarget.id}${qs}`);
            notify(res.data?.message || 'Category deleted.');
            setDeleteTarget(null);
            onRefresh();
        } catch (err) {
            const data = err.response?.data;
            if (data?.requires_cascade) {
                setDeleteCascade(true);
            }
            if (data?.requires_force) {
                setDeleteForce(true);
            }
            notify(data?.message || 'Unable to delete category.', 'error');
        } finally {
            setDeleting(false);
        }
    };

    const excludedEditIds = useMemo(() => {
        if (!editModal?.rawNode) return new Set();
        const ids = collectDescendantIds(editModal.rawNode);
        ids.add(Number(editModal.id));
        return ids;
    }, [editModal]);

    const renderChildRow = (child, depth = 1) => (
        <div key={child.id} className={depth > 1 ? 'ml-5 space-y-1.5' : 'space-y-1.5'}>
            <div className="flex items-center justify-between gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200 hover:border-slate-300 transition">
                <div className="flex items-center gap-2.5 min-w-0">
                    <label
                        title="Upload / Replace Child Category Image"
                        className="relative group cursor-pointer shrink-0 block"
                    >
                        <img
                            src={child.image_path || '/images/craft-placeholder.svg'}
                            alt={child.name}
                            className="w-9 h-9 rounded-lg object-cover border border-slate-200 bg-slate-50"
                        />
                        <span className="absolute inset-0 rounded-lg bg-slate-900/50 text-white opacity-0 group-hover:opacity-100 flex items-center justify-center transition">
                            <ImagePlus className="w-3.5 h-3.5" />
                        </span>
                        <input
                            type="file"
                            accept="image/*"
                            className="hidden"
                            disabled={uploadingImageId === child.id}
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (file) handleQuickImageUpload(child, file);
                                e.target.value = '';
                            }}
                        />
                    </label>
                    <div className="min-w-0">
                        <div className="flex items-center gap-1.5 flex-wrap">
                            <span className="text-slate-400 text-xs">↳</span>
                            <span className="font-semibold text-xs text-slate-800 truncate">{child.name}</span>
                            {child.is_active === false && (
                                <span className="px-1.5 py-0.2 rounded bg-amber-100 text-amber-800 text-[9px] font-bold uppercase">
                                    Hidden
                                </span>
                            )}
                            {uploadingImageId === child.id && (
                                <span className="text-[10px] text-emerald-700 font-semibold">Uploading...</span>
                            )}
                        </div>
                        <div className="text-[10px] text-slate-500 font-mono truncate">
                            /{child.slug} • #{child.sort_order ?? 0} • {child.products_count ?? 0} products
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-1 shrink-0">
                    <label
                        title="Add / Change Child Image"
                        className="p-1.5 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 cursor-pointer"
                    >
                        <ImagePlus className="w-3.5 h-3.5" />
                        <input
                            type="file"
                            accept="image/*"
                            className="hidden"
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (file) handleQuickImageUpload(child, file);
                                e.target.value = '';
                            }}
                        />
                    </label>
                    <button
                        type="button"
                        onClick={() => openEditModal(child)}
                        title="Edit Child Category"
                        className="p-1.5 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 hover:border-indigo-200"
                    >
                        <Pencil className="w-3.5 h-3.5" />
                    </button>
                    <button
                        type="button"
                        onClick={() => openDeleteDialog(child)}
                        title="Delete Child Category"
                        className="p-1.5 rounded-lg border border-slate-200 bg-slate-50 text-rose-600 hover:bg-rose-50 hover:border-rose-200"
                    >
                        <Trash2 className="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>
            {(child.children || []).map((grandChild) => renderChildRow(grandChild, depth + 1))}
        </div>
    );

    return (
        <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-5 shadow-xs">
            {/* Header & Stats */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="font-bold text-base text-slate-900 flex items-center gap-2">
                        <FolderTree className="w-4 h-4 text-emerald-700" />
                        Marketplace Categories &amp; Child Categories
                    </h2>
                    <p className="text-xs text-slate-500">
                        Create, edit, reorder, delete, and upload compressed images for both parent categories and child subcategories.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-xs font-semibold px-3 py-1 rounded-full bg-slate-100 text-slate-700">
                        {categoryTree.length} Parents • {Math.max(0, categories.length - categoryTree.length)} Child Categories
                    </span>
                    <span className="text-xs font-semibold px-3 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200">
                        {withImageCount} With Images
                    </span>
                </div>
            </div>

            {/* Add Category / Child Category Form */}
            <form
                onSubmit={handleCreateSubmit}
                className="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3"
            >
                <div className="flex items-center justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                        <Plus className="w-3.5 h-3.5" />
                        {createForm.parent_id ? 'Add New Child Category' : 'Add New Parent or Child Category'}
                    </span>
                    {createForm.parent_id && (
                        <button
                            type="button"
                            onClick={() => setCreateForm((p) => ({ ...p, parent_id: '' }))}
                            className="text-[11px] font-semibold text-slate-600 hover:text-slate-900"
                        >
                            Switch to Top-Level Parent
                        </button>
                    )}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                    <div className="md:col-span-3">
                        <label className="block text-[11px] font-semibold text-slate-600 mb-1">Hierarchy Level</label>
                        <select
                            aria-label="Category Parent Level"
                            value={createForm.parent_id}
                            onChange={(e) => setCreateForm((p) => ({ ...p, parent_id: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white"
                        >
                            <option value="">Top-Level Parent Category</option>
                            {parentOptionsForSelect.map((opt) => (
                                <option key={opt.id} value={opt.id}>Child under: {opt.label}</option>
                            ))}
                        </select>
                    </div>

                    <div className="md:col-span-3">
                        <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            {createForm.parent_id ? 'Child Category Name *' : 'Parent Category Name *'}
                        </label>
                        <input
                            required
                            placeholder={createForm.parent_id ? 'e.g. Wall Hangings' : 'e.g. Home Decor'}
                            value={createForm.name}
                            onChange={(e) => setCreateForm((p) => ({ ...p, name: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white"
                        />
                    </div>

                    <div className="md:col-span-3">
                        <label className="block text-[11px] font-semibold text-slate-600 mb-1">Description</label>
                        <input
                            placeholder="Short description (optional)"
                            value={createForm.description}
                            onChange={(e) => setCreateForm((p) => ({ ...p, description: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white"
                        />
                    </div>

                    <div className="md:col-span-1">
                        <label className="block text-[11px] font-semibold text-slate-600 mb-1">Order</label>
                        <input
                            type="number"
                            min={0}
                            value={createForm.sort_order}
                            onChange={(e) => setCreateForm((p) => ({ ...p, sort_order: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs bg-white"
                        />
                    </div>

                    <div className="md:col-span-2 flex items-end gap-2 pt-4">
                        <label className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer pb-2">
                            <input
                                type="checkbox"
                                checked={createForm.is_active}
                                onChange={(e) => setCreateForm((p) => ({ ...p, is_active: e.target.checked }))}
                                className="rounded border-slate-300"
                            />
                            Active
                        </label>
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-12 gap-3 items-end pt-1">
                    <div className="md:col-span-5 flex items-center gap-3">
                        <img
                            src={createForm.imagePreview || createForm.image_path || '/images/craft-placeholder.svg'}
                            alt="Category Preview"
                            className="w-12 h-12 rounded-lg object-cover border border-slate-300 bg-white shrink-0"
                        />
                        <div className="flex-1 min-w-0">
                            <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                                Upload Category / Child Image
                            </label>
                            <input
                                type="file"
                                accept="image/*"
                                aria-label="Upload Category Image"
                                onChange={(e) => handleCreateFileChange(e.target.files?.[0] || null)}
                                className="block w-full text-xs text-slate-700 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-slate-300 file:text-xs file:font-semibold file:bg-white file:text-slate-700 hover:file:bg-slate-100"
                            />
                        </div>
                    </div>

                    <div className="md:col-span-5">
                        <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            Or Category Image URL
                        </label>
                        <input
                            placeholder="https://... or /storage/... or /images/..."
                            value={createForm.image_path}
                            onChange={(e) => setCreateForm((p) => ({ ...p, image_path: e.target.value }))}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white"
                        />
                    </div>

                    <div className="md:col-span-2 flex justify-end">
                        <button
                            type="submit"
                            disabled={savingCreate}
                            className="w-full rounded-lg bg-slate-900 text-white px-4 py-2 text-xs font-semibold hover:bg-slate-800 disabled:opacity-60"
                        >
                            {savingCreate
                                ? 'Saving...'
                                : createForm.parent_id
                                    ? '+ Add Child'
                                    : '+ Add Category'}
                        </button>
                    </div>
                </div>
            </form>

            {/* Search & Status Filters */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="relative flex-1 min-w-[220px] max-w-md">
                    <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" />
                    <input
                        type="text"
                        placeholder="Search parent or child category name, slug..."
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        className="w-full rounded-lg border border-slate-300 pl-9 pr-3 py-1.5 text-xs bg-white"
                    />
                </div>
                <div className="flex items-center gap-1.5">
                    {['all', 'active', 'inactive'].map((st) => (
                        <button
                            key={st}
                            type="button"
                            onClick={() => setStatusFilter(st)}
                            className={`px-3 py-1.5 rounded-lg text-xs font-semibold capitalize ${
                                statusFilter === st
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                            }`}
                        >
                            {st}
                        </button>
                    ))}
                </div>
            </div>

            {/* Category Cards Grid */}
            {filteredTree.length === 0 ? (
                <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500">
                    No categories matched your filter.
                </div>
            ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    {filteredTree.map((parent) => (
                        <div
                            key={parent.id}
                            className="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3 flex flex-col justify-between"
                        >
                            <div>
                                {/* Parent Header */}
                                <div className="flex items-start justify-between gap-2 pb-3 border-b border-slate-200">
                                    <div className="flex items-center gap-3 min-w-0">
                                        <label
                                            title="Upload / Replace Parent Category Image"
                                            className="relative group cursor-pointer shrink-0 block"
                                        >
                                            <img
                                                src={parent.image_path || '/images/craft-placeholder.svg'}
                                                alt={parent.name}
                                                className="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-white"
                                            />
                                            <span className="absolute inset-0 rounded-xl bg-slate-900/50 text-white opacity-0 group-hover:opacity-100 flex items-center justify-center transition">
                                                <ImagePlus className="w-4 h-4" />
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                className="hidden"
                                                disabled={uploadingImageId === parent.id}
                                                onChange={(e) => {
                                                    const file = e.target.files?.[0];
                                                    if (file) handleQuickImageUpload(parent, file);
                                                    e.target.value = '';
                                                }}
                                            />
                                        </label>
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-1.5 flex-wrap">
                                                <span className="font-bold text-sm text-slate-900 truncate">{parent.name}</span>
                                                {parent.is_active === false && (
                                                    <span className="px-1.5 py-0.2 rounded bg-amber-100 text-amber-800 text-[9px] font-bold uppercase">
                                                        Hidden
                                                    </span>
                                                )}
                                            </div>
                                            <div className="text-[11px] font-mono text-slate-500 truncate">
                                                /{parent.slug} • #{parent.sort_order ?? 0}
                                            </div>
                                            <div className="text-[10px] text-slate-500">
                                                {(parent.children || []).length} child • {parent.products_count ?? 0} products
                                                {uploadingImageId === parent.id ? ' • Uploading...' : ''}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            onClick={() => setCreateForm((p) => ({ ...p, parent_id: String(parent.id) }))}
                                            className="text-[11px] px-2 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold hover:bg-emerald-100"
                                            title="Add Child Category under this Parent"
                                        >
                                            + Child
                                        </button>
                                        <label
                                            title="Add / Change Parent Image"
                                            className="p-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 cursor-pointer"
                                        >
                                            <ImagePlus className="w-3.5 h-3.5" />
                                            <input
                                                type="file"
                                                accept="image/*"
                                                className="hidden"
                                                disabled={uploadingImageId === parent.id}
                                                onChange={(e) => {
                                                    const file = e.target.files?.[0];
                                                    if (file) handleQuickImageUpload(parent, file);
                                                    e.target.value = '';
                                                }}
                                            />
                                        </label>
                                        <button
                                            type="button"
                                            onClick={() => openEditModal(parent)}
                                            className="p-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 hover:border-indigo-200"
                                            title="Edit Parent Category & Image"
                                        >
                                            <Pencil className="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => openDeleteDialog(parent)}
                                            className="p-1.5 rounded-lg border border-slate-200 bg-white text-rose-600 hover:bg-rose-50 hover:border-rose-200"
                                            title="Delete Parent Category"
                                        >
                                            <Trash2 className="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>

                                {parent.description && (
                                    <p className="mt-2 text-[11px] text-slate-600 line-clamp-2">{parent.description}</p>
                                )}

                                {/* Child Categories List */}
                                <div className="mt-3 space-y-1.5">
                                    {(parent.children || []).length === 0 ? (
                                        <div className="text-xs text-slate-400 italic py-1">No child categories yet.</div>
                                    ) : (parent.children || []).map((child) => renderChildRow(child, 1))}
                                </div>
                            </div>
                        </div>
                    ))}
                </div>
            )}

            {/* Edit Category / Child Category Modal */}
            {editModal && (
                <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[1px] flex items-center justify-center p-4">
                    <form
                        onSubmit={handleSaveEdit}
                        className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg overflow-hidden"
                    >
                        <div className="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                            <div>
                                <span className="text-[10px] font-bold uppercase tracking-wider text-emerald-700">
                                    {editModal.parent_id ? 'Child Category' : 'Parent Category'}
                                </span>
                                <h3 className="text-base font-bold text-slate-900">
                                    Edit {editModal.name}
                                </h3>
                            </div>
                            <button
                                type="button"
                                onClick={closeEditModal}
                                className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 space-y-4 max-h-[75vh] overflow-y-auto">
                            {/* Image Manager */}
                            <div className="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
                                <label className="block text-xs font-bold text-slate-700">
                                    Category Image
                                </label>
                                <div className="flex items-center gap-3.5">
                                    <img
                                        src={
                                            editModal.remove_image
                                                ? '/images/craft-placeholder.svg'
                                                : (editModal.imagePreview || editModal.image_path || '/images/craft-placeholder.svg')
                                        }
                                        alt={editModal.name}
                                        className="w-16 h-16 rounded-xl object-cover border border-slate-300 bg-white shrink-0"
                                    />
                                    <div className="flex-1 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <label className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 text-white px-3 py-1.5 text-xs font-semibold hover:bg-slate-800 cursor-pointer">
                                                <Upload className="w-3.5 h-3.5" />
                                                Upload New Image
                                                <input
                                                    type="file"
                                                    accept="image/*"
                                                    className="hidden"
                                                    onChange={(e) => handleEditFileChange(e.target.files?.[0] || null)}
                                                />
                                            </label>
                                            {(editModal.image_path || editModal.imagePreview) && !editModal.remove_image && (
                                                <button
                                                    type="button"
                                                    onClick={() => setEditModal((p) => ({
                                                        ...p,
                                                        imageFile: null,
                                                        imagePreview: '',
                                                        image_path: '',
                                                        remove_image: true,
                                                    }))}
                                                    className="rounded-lg border border-rose-200 bg-rose-50 text-rose-700 px-2.5 py-1.5 text-xs font-semibold hover:bg-rose-100"
                                                >
                                                    Remove Image
                                                </button>
                                            )}
                                        </div>
                                        <input
                                            placeholder="Or paste Image URL (/storage/..., https://...)"
                                            value={editModal.remove_image ? '' : editModal.image_path}
                                            onChange={(e) => setEditModal((p) => ({
                                                ...p,
                                                image_path: e.target.value,
                                                remove_image: false,
                                                imageFile: null,
                                            }))}
                                            className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 mb-1">Category Name *</label>
                                    <input
                                        required
                                        value={editModal.name}
                                        onChange={(e) => setEditModal((p) => ({ ...p, name: e.target.value }))}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 mb-1">URL Slug</label>
                                    <input
                                        value={editModal.slug}
                                        onChange={(e) => setEditModal((p) => ({ ...p, slug: e.target.value }))}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                                <div className="sm:col-span-2">
                                    <label className="block text-xs font-semibold text-slate-700 mb-1">Parent Category</label>
                                    <select
                                        value={editModal.parent_id}
                                        onChange={(e) => setEditModal((p) => ({ ...p, parent_id: e.target.value }))}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs bg-white"
                                    >
                                        <option value="">Top-Level Parent Category (No Parent)</option>
                                        {parentOptionsForSelect
                                            .filter((opt) => !excludedEditIds.has(Number(opt.id)))
                                            .map((opt) => (
                                                <option key={opt.id} value={opt.id}>{opt.label}</option>
                                            ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 mb-1">Sort Order</label>
                                    <input
                                        type="number"
                                        min={0}
                                        value={editModal.sort_order}
                                        onChange={(e) => setEditModal((p) => ({ ...p, sort_order: e.target.value }))}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">Description</label>
                                <textarea
                                    rows={2}
                                    value={editModal.description}
                                    onChange={(e) => setEditModal((p) => ({ ...p, description: e.target.value }))}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>

                            <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={editModal.is_active}
                                    onChange={(e) => setEditModal((p) => ({ ...p, is_active: e.target.checked }))}
                                    className="rounded border-slate-300"
                                />
                                Category is Active &amp; Visible in Marketplace
                            </label>
                        </div>

                        <div className="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={closeEditModal}
                                className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={savingEdit}
                                className="rounded-lg bg-slate-900 text-white px-5 py-2 text-xs font-semibold hover:bg-slate-800 disabled:opacity-60"
                            >
                                {savingEdit ? 'Saving...' : 'Save Changes'}
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Delete Confirmation Modal */}
            {deleteTarget && (
                <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[1px] flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-5 space-y-4">
                        <div className="flex items-start gap-3">
                            <div className="p-2 rounded-full bg-rose-100 text-rose-700 shrink-0">
                                <AlertTriangle className="w-5 h-5" />
                            </div>
                            <div className="space-y-1">
                                <h3 className="text-base font-bold text-slate-900">
                                    Delete &ldquo;{deleteTarget.name}&rdquo;?
                                </h3>
                                <p className="text-xs text-slate-600">
                                    {deleteTarget.parent_id
                                        ? 'This child category will be removed from the marketplace.'
                                        : 'You are deleting a parent category.'}
                                </p>
                            </div>
                        </div>

                        {((deleteTarget.children || []).length > 0 || (deleteTarget.products_count ?? 0) > 0) && (
                            <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 space-y-2 text-xs text-amber-900">
                                {(deleteTarget.children || []).length > 0 && (
                                    <label className="flex items-start gap-2 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={deleteCascade}
                                            onChange={(e) => setDeleteCascade(e.target.checked)}
                                            className="mt-0.5 rounded border-amber-400"
                                        />
                                        <span>
                                            Also delete all <strong>{(deleteTarget.children || []).length}</strong> child category(ies) under this parent.
                                        </span>
                                    </label>
                                )}
                                {(deleteTarget.products_count ?? 0) > 0 && (
                                    <label className="flex items-start gap-2 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={deleteForce}
                                            onChange={(e) => setDeleteForce(e.target.checked)}
                                            className="mt-0.5 rounded border-amber-400"
                                        />
                                        <span>
                                            Confirm deletion even though <strong>{deleteTarget.products_count}</strong> product(s) reference this category.
                                        </span>
                                    </label>
                                )}
                            </div>
                        )}

                        <div className="flex justify-end gap-2 pt-1">
                            <button
                                type="button"
                                onClick={() => setDeleteTarget(null)}
                                className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={deleting}
                                onClick={confirmDelete}
                                className="rounded-lg bg-rose-600 text-white px-4 py-2 text-xs font-semibold hover:bg-rose-700 disabled:opacity-60"
                            >
                                {deleting ? 'Deleting...' : 'Confirm Delete'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
