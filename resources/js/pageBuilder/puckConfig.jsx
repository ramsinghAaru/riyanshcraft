import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { CheckCircle2, ChevronDown } from 'lucide-react';

function SafeActionLink({ href, className, children }) {
    if (!href) return null;
    if (href.startsWith('http')) {
        return (
            <a href={href} target="_blank" rel="noopener noreferrer" className={className}>
                {children}
            </a>
        );
    }
    return <Link to={href} className={className}>{children}</Link>;
}

function FaqSectionBlock({ heading, items = [] }) {
    const [openIndex, setOpenIndex] = useState(0);

    return (
        <section className="max-w-5xl mx-auto px-4 py-8">
            <div className="bg-white rounded-2xl border border-[#E9DFD0] p-6 sm:p-8 space-y-4">
                {heading && (
                    <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">{heading}</h2>
                )}
                <div className="divide-y divide-[#F0EDED]">
                    {items.map((item, idx) => (
                        <div key={idx} className="py-3.5">
                            <button
                                type="button"
                                onClick={() => setOpenIndex(openIndex === idx ? -1 : idx)}
                                className="w-full flex items-center justify-between gap-3 text-left text-sm font-semibold text-[#10271D]"
                            >
                                <span>{item.question}</span>
                                <ChevronDown className={`w-4 h-4 text-[#765438] shrink-0 transition-transform ${openIndex === idx ? 'rotate-180' : ''}`} />
                            </button>
                            {openIndex === idx && (
                                <p className="mt-2 text-xs sm:text-sm text-[#424844] leading-relaxed whitespace-pre-line">
                                    {item.answer}
                                </p>
                            )}
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}

export const puckConfig = {
    root: {
        render: ({ children }) => (
            <div className="bg-[#FCF9F8] text-[#1B1C1C] min-h-[50vh]">{children}</div>
        ),
    },
    categories: {
        sections: {
            title: 'Artisanal Page Sections',
            components: ['HeroBanner', 'RichTextSection', 'ImageSplitSection', 'FeatureCards', 'CallToActionBanner', 'FaqList', 'DividerSpacer'],
        },
    },
    components: {
        HeroBanner: {
            label: 'Hero Banner',
            fields: {
                eyebrow: { type: 'text', label: 'Eyebrow Badge' },
                heading: { type: 'text', label: 'Hero Heading' },
                description: { type: 'textarea', label: 'Subtitle / Summary' },
                primaryLabel: { type: 'text', label: 'Primary Button Label' },
                primaryUrl: { type: 'text', label: 'Primary Button URL' },
                secondaryLabel: { type: 'text', label: 'Secondary Button Label' },
                secondaryUrl: { type: 'text', label: 'Secondary Button URL' },
                imageUrl: { type: 'text', label: 'Hero Image URL (optional)' },
                theme: {
                    type: 'select',
                    label: 'Color Theme',
                    options: [
                        { label: 'Forest Green (#10271D)', value: 'dark' },
                        { label: 'Warm Ivory (#FCF9F8)', value: 'light' },
                    ],
                },
            },
            defaultProps: {
                eyebrow: 'HANDCRAFTED INDIAN HERITAGE',
                heading: 'Mindful Living Crafted by Independent Studios',
                description: 'Discover heirloom Sheesham wood creations and hand-knotted 4mm pure cotton macrame accents.',
                primaryLabel: 'Explore Catalog',
                primaryUrl: '/marketplace',
                secondaryLabel: 'Visit Shops',
                secondaryUrl: '/shops',
                imageUrl: '/images/products/macrame-4mm-main.jpg',
                theme: 'dark',
            },
            render: ({ eyebrow, heading, description, primaryLabel, primaryUrl, secondaryLabel, secondaryUrl, imageUrl, theme }) => {
                const isDark = theme === 'dark';
                return (
                    <section className={`py-12 sm:py-16 px-4 lg:px-10 ${isDark ? 'bg-[#10271D] text-white' : 'bg-[#F6F3F2] text-[#1B1C1C] border-b border-[#E9DFD0]'}`}>
                        <div className="max-w-[1280px] mx-auto grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                            <div className={imageUrl ? 'lg:col-span-7 space-y-4' : 'lg:col-span-12 space-y-4 text-center max-w-3xl mx-auto'}>
                                {eyebrow && (
                                    <span className={`inline-block px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-[0.16em] ${isDark ? 'bg-white/10 text-[#CEE9D9]' : 'bg-[#FFDCC2] text-[#765438]'}`}>
                                        {eyebrow}
                                    </span>
                                )}
                                <h1 className="font-serif text-3xl sm:text-5xl font-semibold leading-tight">{heading}</h1>
                                {description && (
                                    <p className={`text-sm sm:text-base leading-relaxed ${isDark ? 'text-white/85' : 'text-[#424844]'}`}>
                                        {description}
                                    </p>
                                )}
                                {(primaryLabel || secondaryLabel) && (
                                    <div className={`flex flex-wrap gap-3 pt-2 ${!imageUrl ? 'justify-center' : ''}`}>
                                        {primaryLabel && (
                                            <SafeActionLink
                                                href={primaryUrl || '/marketplace'}
                                                className={`rounded-lg px-6 py-2.5 text-xs font-semibold uppercase tracking-wider transition ${
                                                    isDark ? 'bg-white text-[#10271D] hover:bg-[#FCF9F8]' : 'bg-[#10271D] text-white hover:bg-[#263D32]'
                                                }`}
                                            >
                                                {primaryLabel}
                                            </SafeActionLink>
                                        )}
                                        {secondaryLabel && (
                                            <SafeActionLink
                                                href={secondaryUrl || '/shops'}
                                                className={`rounded-lg border px-5 py-2.5 text-xs font-semibold uppercase tracking-wider transition ${
                                                    isDark ? 'border-white/30 text-white hover:bg-white/10' : 'border-[#765438] text-[#765438] hover:bg-white'
                                                }`}
                                            >
                                                {secondaryLabel}
                                            </SafeActionLink>
                                        )}
                                    </div>
                                )}
                            </div>
                            {imageUrl && (
                                <div className="lg:col-span-5">
                                    <img
                                        src={imageUrl}
                                        alt={heading}
                                        className="w-full h-64 sm:h-80 object-cover rounded-2xl border border-white/15 shadow-xl"
                                    />
                                </div>
                            )}
                        </div>
                    </section>
                );
            },
        },

        RichTextSection: {
            label: 'Rich Story Block',
            fields: {
                eyebrow: { type: 'text', label: 'Section Eyebrow' },
                heading: { type: 'text', label: 'Heading' },
                body: { type: 'textarea', label: 'Body Content' },
                align: {
                    type: 'radio',
                    label: 'Alignment',
                    options: [
                        { label: 'Left', value: 'left' },
                        { label: 'Center', value: 'center' },
                    ],
                },
                boxed: {
                    type: 'radio',
                    label: 'Surface Style',
                    options: [
                        { label: 'Card Box', value: 'yes' },
                        { label: 'Plain Editorial', value: 'no' },
                    ],
                },
            },
            defaultProps: {
                eyebrow: 'ATELIER NOTES',
                heading: 'Rooted in Authentic Indian Craftsmanship',
                body: 'Every creation is produced in limited batches by master craftspeople across Jodhpur, Saharanpur, Jaipur, and Indore using sustainably harvested timber and pure natural cotton cords.',
                align: 'left',
                boxed: 'yes',
            },
            render: ({ eyebrow, heading, body, align, boxed }) => (
                <section className="max-w-5xl mx-auto px-4 py-8">
                    <div className={`${boxed === 'yes' ? 'bg-white rounded-2xl border border-[#E9DFD0] p-7 sm:p-10 shadow-xs' : 'py-4'} ${align === 'center' ? 'text-center' : ''}`}>
                        {eyebrow && (
                            <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold mb-1.5">
                                {eyebrow}
                            </div>
                        )}
                        {heading && (
                            <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C] mb-3">{heading}</h2>
                        )}
                        <p className="text-sm sm:text-base text-[#424844] leading-relaxed whitespace-pre-line">{body}</p>
                    </div>
                </section>
            ),
        },

        ImageSplitSection: {
            label: 'Split Image + Text',
            fields: {
                eyebrow: { type: 'text', label: 'Eyebrow' },
                heading: { type: 'text', label: 'Heading' },
                body: { type: 'textarea', label: 'Description' },
                imageUrl: { type: 'text', label: 'Image Path / URL' },
                imagePosition: {
                    type: 'radio',
                    label: 'Image Side',
                    options: [
                        { label: 'Left', value: 'left' },
                        { label: 'Right', value: 'right' },
                    ],
                },
                buttonLabel: { type: 'text', label: 'Optional Link Label' },
                buttonUrl: { type: 'text', label: 'Optional Link URL' },
            },
            defaultProps: {
                eyebrow: 'MATERIAL PROVENANCE',
                heading: 'Solid Sheesham Timber & 4mm Virgin Cotton',
                body: 'No particle board, zero synthetic fillers. Every tabletop stand and wall tapestry undergoes quality verification before leaving the workshop.',
                imageUrl: '/images/categories/wooden-desk-organizer.jpg',
                imagePosition: 'left',
                buttonLabel: 'Browse Catalog',
                buttonUrl: '/marketplace',
            },
            render: ({ eyebrow, heading, body, imageUrl, imagePosition, buttonLabel, buttonUrl }) => (
                <section className="max-w-6xl mx-auto px-4 py-8">
                    <div className="bg-white rounded-2xl border border-[#E9DFD0] p-6 sm:p-8 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                        <div className={`lg:col-span-6 ${imagePosition === 'right' ? 'lg:order-2' : ''}`}>
                            <img
                                src={imageUrl || '/images/craft-placeholder.svg'}
                                alt={heading}
                                className="w-full h-72 object-cover rounded-xl border border-[#E9DFD0]"
                            />
                        </div>
                        <div className="lg:col-span-6 space-y-3">
                            {eyebrow && (
                                <div className="text-[10px] uppercase tracking-[0.16em] text-[#765438] font-semibold">{eyebrow}</div>
                            )}
                            <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">{heading}</h2>
                            <p className="text-sm text-[#424844] leading-relaxed whitespace-pre-line">{body}</p>
                            {buttonLabel && (
                                <div className="pt-2">
                                    <SafeActionLink
                                        href={buttonUrl || '/marketplace'}
                                        className="inline-block rounded-lg bg-[#10271D] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]"
                                    >
                                        {buttonLabel}
                                    </SafeActionLink>
                                </div>
                            )}
                        </div>
                    </div>
                </section>
            ),
        },

        FeatureCards: {
            label: 'Feature / Trust Grid',
            fields: {
                heading: { type: 'text', label: 'Section Heading' },
                columns: {
                    type: 'select',
                    label: 'Grid Columns',
                    options: [
                        { label: '2 Columns', value: '2' },
                        { label: '3 Columns', value: '3' },
                        { label: '4 Columns', value: '4' },
                    ],
                },
                items: {
                    type: 'array',
                    label: 'Cards',
                    arrayFields: {
                        badge: { type: 'text', label: 'Metric / Tag' },
                        title: { type: 'text', label: 'Card Title' },
                        description: { type: 'textarea', label: 'Description' },
                    },
                },
            },
            defaultProps: {
                heading: 'Why Choose RIYANSH LIVING',
                columns: '3',
                items: [
                    { badge: '100% Natural', title: 'Artisan-Finished Timber', description: 'Hand-rubbed oils and seasoned hardwood frames crafted to last.' },
                    { badge: '7-Day Cover', title: 'Replacement Assurance', description: 'Insured transit handling with easy online return requests.' },
                    { badge: 'Direct Makers', title: 'KYC-Verified Studios', description: 'Every atelier is reviewed directly by our Indore curation desk.' },
                ],
            },
            render: ({ heading, columns, items = [] }) => {
                const colClass = columns === '4' ? 'md:grid-cols-4' : columns === '2' ? 'md:grid-cols-2' : 'md:grid-cols-3';
                return (
                    <section className="max-w-6xl mx-auto px-4 py-8 space-y-5">
                        {heading && (
                            <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C] text-center">{heading}</h2>
                        )}
                        <div className={`grid grid-cols-1 ${colClass} gap-5`}>
                            {items.map((item, idx) => (
                                <div key={idx} className="bg-white rounded-xl border border-[#E9DFD0] p-6 space-y-2">
                                    {item.badge && (
                                        <div className="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-[#CEE9D9]/65 text-[#10271D]">
                                            <CheckCircle2 className="w-3 h-3" /> {item.badge}
                                        </div>
                                    )}
                                    <h3 className="font-serif text-lg font-semibold text-[#1B1C1C]">{item.title}</h3>
                                    <p className="text-xs sm:text-sm text-[#424844] leading-relaxed">{item.description}</p>
                                </div>
                            ))}
                        </div>
                    </section>
                );
            },
        },

        CallToActionBanner: {
            label: 'CTA Callout Banner',
            fields: {
                eyebrow: { type: 'text', label: 'Eyebrow Text' },
                heading: { type: 'text', label: 'Banner Headline' },
                body: { type: 'textarea', label: 'Supporting Copy' },
                buttonLabel: { type: 'text', label: 'Button Label' },
                buttonUrl: { type: 'text', label: 'Button URL' },
            },
            defaultProps: {
                eyebrow: 'READY TO EXPLORE?',
                heading: 'Discover Verified Indian Craft Studios',
                body: 'Shop directly from independent workshops or launch your own digital craft atelier.',
                buttonLabel: 'Explore Marketplace',
                buttonUrl: '/marketplace',
            },
            render: ({ eyebrow, heading, body, buttonLabel, buttonUrl }) => (
                <section className="max-w-6xl mx-auto px-4 py-8">
                    <div className="rounded-2xl bg-[#10271D] text-white p-7 sm:p-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                        <div className="space-y-2 max-w-2xl">
                            {eyebrow && (
                                <div className="text-[10px] uppercase tracking-[0.16em] text-[#CEE9D9] font-semibold">{eyebrow}</div>
                            )}
                            <h3 className="font-serif text-2xl sm:text-3xl font-semibold">{heading}</h3>
                            {body && <p className="text-xs sm:text-sm text-white/80">{body}</p>}
                        </div>
                        {buttonLabel && (
                            <SafeActionLink
                                href={buttonUrl || '/marketplace'}
                                className="rounded-lg bg-[#765438] hover:bg-[#5F4026] text-white px-6 py-3 text-xs font-semibold uppercase tracking-wider shrink-0 transition"
                            >
                                {buttonLabel}
                            </SafeActionLink>
                        )}
                    </div>
                </section>
            ),
        },

        FaqList: {
            label: 'FAQ Accordion',
            fields: {
                heading: { type: 'text', label: 'FAQ Section Title' },
                items: {
                    type: 'array',
                    label: 'Questions & Answers',
                    arrayFields: {
                        question: { type: 'text', label: 'Question' },
                        answer: { type: 'textarea', label: 'Answer' },
                    },
                },
            },
            defaultProps: {
                heading: 'Frequently Asked Questions',
                items: [
                    { question: 'How fast are handmade crafts dispatched?', answer: 'Independent ateliers dispatch tracked parcels within 48–72 hours across India.' },
                    { question: 'Are items covered against transit damage?', answer: 'Yes, all items include a 7-day transit damage replacement guarantee.' },
                ],
            },
            render: (props) => <FaqSectionBlock {...props} />,
        },

        DividerSpacer: {
            label: 'Spacer / Divider',
            fields: {
                size: {
                    type: 'select',
                    label: 'Vertical Space',
                    options: [
                        { label: 'Small (16px)', value: 'sm' },
                        { label: 'Medium (32px)', value: 'md' },
                        { label: 'Large (56px)', value: 'lg' },
                    ],
                },
                showLine: {
                    type: 'radio',
                    label: 'Show Hairline Divider',
                    options: [
                        { label: 'Yes', value: 'yes' },
                        { label: 'No', value: 'no' },
                    ],
                },
            },
            defaultProps: {
                size: 'md',
                showLine: 'yes',
            },
            render: ({ size, showLine }) => {
                const pad = size === 'lg' ? 'py-7' : size === 'sm' ? 'py-2' : 'py-4';
                return (
                    <div className={`max-w-6xl mx-auto px-4 ${pad}`}>
                        {showLine === 'yes' && <hr className="border-[#E9DFD0]" />}
                    </div>
                );
            },
        },
    },
};

export function createTemplatePageData(templateKey = 'story', title = 'New Artisanal Page') {
    if (templateKey === 'lookbook') {
        return {
            content: [
                {
                    type: 'HeroBanner',
                    props: {
                        id: 'hero-1',
                        eyebrow: 'SEASONAL CURATION',
                        heading: title,
                        description: 'Explore our curated heirloom macrame & solid hardwood creations.',
                        primaryLabel: 'Shop All Crafts',
                        primaryUrl: '/marketplace',
                        secondaryLabel: 'All Workshops',
                        secondaryUrl: '/shops',
                        imageUrl: '/images/products/macrame-4mm-main.jpg',
                        theme: 'dark',
                    },
                },
                {
                    type: 'ImageSplitSection',
                    props: {
                        id: 'split-1',
                        eyebrow: 'HANDMADE FEATURE',
                        heading: '4mm Unbleached Cotton & Kiln-Dried Timber',
                        body: 'Every piece is hand-finished for calm modern sanctuaries.',
                        imageUrl: '/images/categories/wooden-laptop-stand.jpg',
                        imagePosition: 'left',
                        buttonLabel: 'View Laptop Stands',
                        buttonUrl: '/marketplace?category=laptop-stands',
                    },
                },
                {
                    type: 'CallToActionBanner',
                    props: {
                        id: 'cta-1',
                        eyebrow: 'ARTISAN ATELIER',
                        heading: 'Interested in Bulk Gifting or Custom Orders?',
                        body: 'Reach out directly via our Help Desk for bespoke artisan commissions.',
                        buttonLabel: 'Open Help Desk',
                        buttonUrl: '/help-desk',
                    },
                },
            ],
            root: { props: {} },
        };
    }

    return {
        content: [
            {
                type: 'HeroBanner',
                props: {
                    id: 'hero-1',
                    eyebrow: 'RIYANSH LIVING',
                    heading: title,
                    description: 'Built visually using the RIYANSH Open-Source Page Builder.',
                    primaryLabel: 'Explore Catalog',
                    primaryUrl: '/marketplace',
                    secondaryLabel: 'Contact Help Desk',
                    secondaryUrl: '/help-desk',
                    imageUrl: '/images/categories/wall-decor-art.jpg',
                    theme: 'light',
                },
            },
            {
                type: 'RichTextSection',
                props: {
                    id: 'rich-1',
                    eyebrow: 'OVERVIEW',
                    heading: 'Our Story & Commitment',
                    body: 'Customize this editorial story block or drag and drop additional Trust Grids, Split Images, FAQs, and CTA Banners from the left palette.',
                    align: 'left',
                    boxed: 'yes',
                },
            },
        ],
        root: { props: {} },
    };
}
