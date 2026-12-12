import React, { useState } from 'react';
import { Puck } from '@puckeditor/core';
import '@puckeditor/core/puck.css';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import { createTemplatePageData, puckConfig } from '../pageBuilder/puckConfig';
import { generatePageSeoFromFields } from '../utils/seo';

export default function PageBuilderStudio({
    initialPage = null,
    initialTemplate = 'story',
    onSave,
    onClose,
}) {
    const [title, setTitle] = useState(initialPage?.title || 'Untitled Custom Page');
    const [slug, setSlug] = useState(initialPage?.slug || '');
    const [subtitle, setSubtitle] = useState(initialPage?.subtitle || 'Crafted Collection');
    const [metaTitle, setMetaTitle] = useState(initialPage?.meta_title || '');
    const [metaDescription, setMetaDescription] = useState(initialPage?.meta_description || '');
    const [metaKeywords, setMetaKeywords] = useState(initialPage?.meta_keywords || '');
    const [showInHeader, setShowInHeader] = useState(Boolean(initialPage?.show_in_header));
    const [showInFooter, setShowInFooter] = useState(initialPage ? Boolean(initialPage.show_in_footer) : true);
    const [isActive, setIsActive] = useState(initialPage ? Boolean(initialPage.is_active) : true);
    const [saving, setSaving] = useState(false);

    const initialPuckData = initialPage?.builder_data?.content?.length
        ? initialPage.builder_data
        : initialPage?.content
            ? {
                content: [
                    {
                        type: 'HeroBanner',
                        props: {
                            id: 'hero-migrated',
                            eyebrow: initialPage.subtitle || 'RIYANSH LIVING',
                            heading: initialPage.title,
                            description: '',
                            primaryLabel: 'Explore Collection',
                            primaryUrl: '/marketplace',
                            secondaryLabel: 'Help Desk',
                            secondaryUrl: '/help-desk',
                            imageUrl: initialPage.image_path || '/images/categories/wall-decor-art.jpg',
                            theme: 'light',
                        },
                    },
                    {
                        type: 'RichTextSection',
                        props: {
                            id: 'rich-migrated',
                            eyebrow: 'PAGE CONTENT',
                            heading: initialPage.title,
                            body: initialPage.content,
                            align: 'left',
                            boxed: 'yes',
                        },
                    },
                ],
                root: { props: {} },
            }
            : createTemplatePageData(initialTemplate, title);

    const handlePublish = async (puckData) => {
        setSaving(true);
        try {
            const cleanTitle = title.trim() || 'Untitled Custom Page';
            const autoSeo = generatePageSeoFromFields({
                title: cleanTitle,
                slug: slug.trim(),
                subtitle,
                content: initialPage?.content || subtitle || cleanTitle,
            });
            await onSave({
                id: initialPage?.id || null,
                title: cleanTitle,
                slug: slug.trim(),
                subtitle,
                meta_title: metaTitle.trim() || autoSeo.meta_title,
                meta_description: metaDescription.trim() || autoSeo.meta_description,
                meta_keywords: metaKeywords.trim() || autoSeo.meta_keywords,
                og_image: initialPage?.og_image || autoSeo.og_image,
                show_in_header: showInHeader,
                show_in_footer: showInFooter,
                is_active: isActive,
                builder_data: puckData,
                content: initialPage?.content || `Built with Visual Page Builder (${title})`,
            });
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="fixed inset-0 z-50 bg-white flex flex-col">
            {/* Compact Top Metadata & Exit Bar above Puck Visual Canvas */}
            <div className="bg-slate-900 text-white px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 border-b border-slate-700 shrink-0">
                <div className="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-1.5 text-xs font-semibold"
                    >
                        <ArrowLeft className="w-3.5 h-3.5" /> Back to Admin
                    </button>
                    <input
                        value={title}
                        onChange={(e) => setTitle(e.target.value)}
                        placeholder="Page Title *"
                        className="rounded-lg bg-slate-800 border border-slate-700 px-3 py-1.5 text-xs text-white w-48 sm:w-56"
                    />
                    <input
                        value={slug}
                        onChange={(e) => setSlug(e.target.value)}
                        placeholder="URL slug (e.g. craft-guide)"
                        className="rounded-lg bg-slate-800 border border-slate-700 px-3 py-1.5 text-xs font-mono text-emerald-300 w-40 sm:w-44"
                    />
                    <input
                        value={subtitle}
                        onChange={(e) => setSubtitle(e.target.value)}
                        placeholder="Eyebrow subtitle"
                        className="hidden xl:block rounded-lg bg-slate-800 border border-slate-700 px-3 py-1.5 text-xs text-slate-200 w-40"
                    />
                </div>

                <div className="flex flex-wrap items-center gap-3 text-[11px]">
                    <label className="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />
                        <span>Published</span>
                    </label>
                    <label className="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" checked={showInHeader} onChange={(e) => setShowInHeader(e.target.checked)} />
                        <span>Header Menu</span>
                    </label>
                    <label className="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" checked={showInFooter} onChange={(e) => setShowInFooter(e.target.checked)} />
                        <span>Footer</span>
                    </label>
                    <input
                        value={metaTitle}
                        onChange={(e) => setMetaTitle(e.target.value)}
                        placeholder="SEO Meta Title"
                        className="hidden 2xl:block rounded bg-slate-800 border border-slate-700 px-2.5 py-1 text-[11px] w-40"
                    />
                    <input
                        value={metaDescription}
                        onChange={(e) => setMetaDescription(e.target.value)}
                        placeholder="SEO Description"
                        className="hidden 2xl:block rounded bg-slate-800 border border-slate-700 px-2.5 py-1 text-[11px] w-44"
                    />
                    <input
                        value={metaKeywords}
                        onChange={(e) => setMetaKeywords(e.target.value)}
                        placeholder="SEO Keywords"
                        className="hidden 2xl:block rounded bg-slate-800 border border-slate-700 px-2.5 py-1 text-[11px] w-40"
                    />
                    {initialPage?.slug && (
                        <a
                            href={`/pages/${initialPage.slug}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 rounded bg-emerald-600 hover:bg-emerald-500 px-2.5 py-1 text-[11px] font-semibold"
                        >
                            Preview <ExternalLink className="w-3 h-3" />
                        </a>
                    )}
                    {saving && <span className="text-amber-300 font-semibold">Saving...</span>}
                </div>
            </div>

            {/* Open-Source Puck Drag & Drop Visual Builder */}
            <div className="flex-1 min-h-0 overflow-hidden">
                <Puck
                    config={puckConfig}
                    data={initialPuckData}
                    onPublish={handlePublish}
                />
            </div>
        </div>
    );
}
