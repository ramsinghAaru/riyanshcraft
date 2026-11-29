import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Render } from '@puckeditor/core';
import { ShieldCheck } from 'lucide-react';
import api from '../api/client';
import { applySeoMeta } from '../utils/seo';
import { puckConfig } from '../pageBuilder/puckConfig';

const STATUTORY_FALLBACKS = {
    'privacy-policy': {
        title: 'Privacy Policy (DPDP Act, 2023 Compliant)',
        subtitle: 'Data Protection & User Rights',
        meta_title: 'Privacy Policy — DPDP Act 2023 — RIYANSH LIVING',
        meta_description: 'Privacy and data protection policy under India DPDP Act 2023 for RIYANSH LIVING marketplace.',
        content: "RIYANSH LIVING (operated by RIYANSH TECH SOLUTIONS) processes personal information strictly in compliance with India's Digital Personal Data Protection Act, 2023 (DPDP Act) and IT Security Practices Rules.\n\n1. Purpose Limitation: We collect only essential order fulfillment, shipping, GST invoicing, and verified vendor KYC information.\n2. Zero Card Storage: Financial transactions are tokenized via PCI-DSS compliant Razorpay.\n3. Data Principal Rights: Users may review, update, or raise grievance/erasure requests anytime via our Web Help Desk (/help-desk).",
    },
    'terms-conditions': {
        title: 'Terms & Conditions of Use',
        subtitle: 'IT Act 2000 & E-Commerce Marketplace Terms',
        meta_title: 'Terms & Conditions — RIYANSH LIVING',
        meta_description: 'Marketplace terms of service, artisan seller guidelines, and Indian jurisdiction disclosures.',
        content: "Welcome to RIYANSH LIVING, operated by RIYANSH TECH SOLUTIONS (14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India).\n\n1. Transparent Marketplace: Every product clearly displays Country of Origin, workshop city/state, GST-inclusive pricing, and return eligibility.\n2. Security & Integrity: Automated scraping, credential abuse, counterfeit uploads, and unauthorized system probing are strictly prohibited under the Information Technology Act, 2000.\n3. Governing Law: Governed by the laws of India with jurisdiction in Indore, Madhya Pradesh.",
    },
    'grievance-compliance': {
        title: 'Grievance Redressal & Consumer E-Commerce Compliance',
        subtitle: 'Consumer Protection (E-Commerce) Rules, 2020 & IT Rules, 2021',
        meta_title: 'Grievance Redressal & Govt Compliance — RIYANSH LIVING',
        meta_description: 'Designated Grievance Officer and Indian E-Commerce Rules 2020 compliance disclosures for RIYANSH LIVING.',
        content: "In accordance with the Consumer Protection (E-Commerce) Rules, 2020 and IT (Intermediary Guidelines) Rules, 2021:\n\n• Platform Legal Entity: RIYANSH TECH SOLUTIONS (Marketplace: RIYANSH LIVING)\n• Designated Grievance & Nodal Officer: Praveen Singh\n• Registered Address: 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India\n• Online Grievance & Support Desk: /help-desk (Mon–Sat, 10:00 AM – 7:00 PM IST; Ticket acknowledgement within 48 hours; statutory resolution within 30 days).\n\nNational Consumer Helpline Escalation: Dial 1915 or visit consumerhelpline.gov.in.",
    },
    'shipping-returns': {
        title: 'Shipping, Cancellation & Replacement Policy',
        subtitle: 'Transparent Logistics & Fair Returns',
        meta_title: 'Shipping & Returns Policy — RIYANSH LIVING',
        meta_description: 'Dispatch SLAs, shipping rates, cancellation window, and 7-day replacement guarantee across India.',
        content: "Orders are dispatched by verified independent workshops within 48–72 hours across India via Shiprocket & XpressBees Surface tracked courier partners.\n\nEvery handmade wooden and cotton macrame product carries a clear replacement window (typically 7 days from delivery) for transit damage or craftsmanship defects.",
    },
};

export default function CmsPage() {
    const { slug } = useParams();
    const [page, setPage] = useState(null);
    const [faqs, setFaqs] = useState([]);
    const [notFound, setNotFound] = useState(false);

    useEffect(() => {
        setNotFound(false);
        api.get(`/cms/pages/${slug}`)
            .then(({ data }) => {
                setPage(data.page);
                setFaqs(data.faqs || []);
                applySeoMeta({
                    title: data.page?.meta_title || data.page?.title || 'RIYANSH LIVING',
                    description: data.page?.meta_description || data.page?.subtitle || data.page?.content?.slice(0, 155),
                    canonicalPath: `/pages/${slug}`,
                    image: data.page?.image_path,
                });
            })
            .catch(() => {
                const fallback = STATUTORY_FALLBACKS[slug];
                if (fallback) {
                    setPage(fallback);
                    setFaqs([]);
                    applySeoMeta({
                        title: fallback.meta_title || fallback.title,
                        description: fallback.meta_description,
                        canonicalPath: `/pages/${slug}`,
                    });
                } else {
                    setNotFound(true);
                }
            });
    }, [slug]);

    if (notFound) {
        return (
            <div className="max-w-2xl mx-auto px-4 py-20 text-center space-y-4">
                <h1 className="font-serif text-3xl font-bold">Page Not Found</h1>
                <Link to="/" className="inline-block rounded-lg bg-[#10271D] text-white px-6 py-2.5 text-sm font-semibold">
                    Return Home
                </Link>
            </div>
        );
    }

    if (!page) {
        return <div className="max-w-4xl mx-auto px-4 py-16 text-center text-sm">Loading page...</div>;
    }

    const hasBuilderLayout = Array.isArray(page.builder_data?.content) && page.builder_data.content.length > 0;

    return (
        <div>
            {hasBuilderLayout ? (
                <Render config={puckConfig} data={page.builder_data} />
            ) : (
                <div className="max-w-4xl mx-auto px-4 py-12 space-y-8">
                    <nav className="flex items-center gap-2 text-[11px] uppercase tracking-[0.14em] text-[#727974]">
                        <Link to="/" className="hover:text-[#10271D]">Home</Link>
                        <span>/</span>
                        <span className="text-[#765438] font-semibold">{page.title}</span>
                    </nav>

                    <div className="artisanal-card rounded-2xl p-8 sm:p-10 space-y-5">
                        {page.subtitle && (
                            <div className="inline-flex items-center gap-2 text-xs uppercase tracking-[0.18em] text-[#765438] font-semibold">
                                <ShieldCheck className="w-4 h-4 text-[#10271D]" />
                                <span>{page.subtitle}</span>
                            </div>
                        )}
                        <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C]">{page.title}</h1>

                        {page.image_path && (
                            <img src={page.image_path} alt={page.title} className="w-full rounded-xl max-h-80 object-cover border border-[#E9DFD0]" />
                        )}

                        <div className="text-sm sm:text-base text-[#424844] leading-relaxed whitespace-pre-line">
                            {page.content}
                        </div>

                        <div className="pt-4 border-t border-[#F0EDED] flex flex-wrap gap-3">
                            {page.cta_label && page.cta_url && (
                                <Link to={page.cta_url} className="inline-block rounded-lg bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider">
                                    {page.cta_label}
                                </Link>
                            )}
                            <Link to="/help-desk" className="inline-block rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] text-[#10271D] px-5 py-2.5 text-xs font-semibold">
                                Raise Grievance / Help Desk Ticket →
                            </Link>
                        </div>
                    </div>
                </div>
            )}

            {faqs.length > 0 && (
                <div className="max-w-4xl mx-auto px-4 pb-12">
                    <div className="artisanal-card rounded-2xl p-8 space-y-4">
                        <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Frequently Asked Questions</h2>
                        <div className="divide-y divide-[#F0EDED]">
                            {faqs.map((faq) => (
                                <div key={faq.id} className="py-4 space-y-1">
                                    <div className="font-semibold text-sm text-[#10271D]">{faq.title}</div>
                                    <p className="text-sm text-[#424844] whitespace-pre-line">{faq.content}</p>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
