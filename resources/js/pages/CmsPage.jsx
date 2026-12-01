import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Render } from '@puckeditor/core';
import {
    CheckCircle2,
    PackageCheck,
    ShieldCheck,
    ShoppingBag,
    Store,
    Truck,
    UserPlus,
    Wallet,
} from 'lucide-react';
import api, { formatINR } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta } from '../utils/seo';
import { puckConfig } from '../pageBuilder/puckConfig';

const STATUTORY_FALLBACKS = {
    'privacy-policy': {
        title: 'Privacy Policy (DPDP Act, 2023 Compliant)',
        subtitle: 'Data Protection, Payment Privacy & Security Controls',
        meta_title: 'Privacy Policy (DPDP Act 2023) — RIYANSH LIVING',
        meta_description: 'Privacy and data protection policy under India DPDP Act 2023 for customers and vendors on riyanshliving.in.',
        content: "RIYANSH LIVING (https://riyanshliving.in), operated by RIYANSH TECH SOLUTIONS (14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India), processes personal data strictly in compliance with India's Digital Personal Data Protection Act, 2023 (DPDP Act) and IT Security Rules.\n\n1. Purpose Limitation (Customers & Vendors): For 18+ customers we collect essential contact, DOB verification, shipping PIN/address, order/return history, Store Wallet & referral records. For 18+ artisan vendors we collect studio details, optional GSTIN/PAN, KYC proof (PAN / GST / Aadhaar), bank/UPI payout details, and dispatch records.\n2. Encrypted Payment & Gateway Privacy: Online payments run over an encrypted PCI-DSS compliant payment gateway with zero card number or UPI PIN storage on our servers.\n3. Security & Rate Limiting: Accounts are protected by role-scoped expiring tokens, brute-force lockouts, exploit-probe request filtering, and tiered API request rate limits.\n4. Data Principal Rights: Patrons and vendors may update details, log out all devices, or raise access/erasure/grievance tickets anytime via our Web Help Desk (/help-desk).",
    },
    'terms-conditions': {
        title: 'Terms & Conditions of Use',
        subtitle: 'IT Act 2000 • E-Commerce Rules 2020 • Buyer & Seller Charter',
        meta_title: 'Terms & Conditions — Buyer & Seller Charter | RIYANSH LIVING',
        meta_description: 'Marketplace terms for customers and vendors on riyanshliving.in: 18+ eligibility, MRP pricing cap, 6 kg limit, ₹157 return deduction, security & Indian law.',
        content: "Welcome to RIYANSH LIVING (https://riyanshliving.in), operated by RIYANSH TECH SOLUTIONS (14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India).\n\n1. 18+ Eligibility & Consent: Customers and artisan vendors must be 18+ years old and explicitly accept our Terms & DPDP Privacy Policy.\n2. Customer Pricing & Free Checkout Shipping: Displayed GST-inclusive Website Sale Price already includes shipping allocation and platform commission, never exceeds Regular MRP, and shows Free (₹0.00) shipping at checkout.\n3. Vendor Charter (Zero Subscription • 6 kg Cap • ₹157 Return Deduction): Vendors join with ₹0 monthly subscription after KYC & Super Admin approval, list crafts up to 6 kg (6,000 g) per item, earn their Selling Price as Bank Transfer Amount on delivery, and bear a transparent ₹157 fixed deduction on post-dispatch customer returns.\n4. Security & Anti-Abuse: Automated scraping, credential attacks, counterfeit listings, and bypassing rate limits are prohibited under the Information Technology Act, 2000.\n5. Governing Law: Laws of India; exclusive jurisdiction in Indore, Madhya Pradesh.",
    },
    'grievance-compliance': {
        title: 'Grievance Redressal & Consumer E-Commerce Compliance',
        subtitle: 'Consumer Protection (E-Commerce) Rules, 2020 & IT Rules, 2021',
        meta_title: 'Grievance Redressal & Govt Compliance — RIYANSH LIVING',
        meta_description: 'Designated Grievance Officer and Indian E-Commerce Rules 2020 compliance disclosures for riyanshliving.in.',
        content: "In accordance with the Consumer Protection (E-Commerce) Rules, 2020 and IT (Intermediary Guidelines) Rules, 2021:\n\n• Marketplace Domain: https://riyanshliving.in\n• Platform Legal Entity: RIYANSH TECH SOLUTIONS (Marketplace: RIYANSH LIVING)\n• Designated Grievance & Nodal Officer: Praveen Singh\n• Registered Address: 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh 452012, India\n• Online Grievance & Support Desk: /help-desk (Mon–Sat, 10:00 AM – 7:00 PM IST; Ticket acknowledgement within 48 hours; statutory resolution within 30 days).\n\nNational Consumer Helpline Escalation: Dial 1915 or visit consumerhelpline.gov.in.",
    },
    'shipping-returns': {
        title: 'Shipping, Cancellation & Replacement Policy',
        subtitle: 'Free ₹0 Checkout Shipping • 6 kg Standard • 7-Day Returns',
        meta_title: 'Shipping & Returns Policy — RIYANSH LIVING',
        meta_description: 'Free ₹0 checkout shipping, 48-72 hr artisan dispatch, 6 kg weight standard, and 7-day replacement guarantee across India.',
        content: "Standard shipping allocation (₹70 base) is included cleanly in each product's website price (never exceeding MRP), so checkout displays Free Shipping (₹0.00) across India.\n\n1. Dispatch & Tracking: Verified independent workshops accept orders and dispatch parcels (up to 6 kg per SKU) within 48–72 hours via platform-assigned tracked logistics with 6-step tracking at /track-order and /account.\n2. Cancellations & 7-Day Replacement: Orders may be cancelled before dispatch. Delivered crafts carry a 7-day return/replacement window for transit breakage or craftsmanship defects, with refunds to original source or instant Store Wallet credit.\n3. Vendor Return Deduction: Post-dispatch customer returns deduct a fixed ₹157 logistics & handling fee from the vendor settlement ledger.",
    },
    'how-it-works': {
        title: 'How It Works & Registration Guide',
        subtitle: 'Complete Customer & Vendor Journey on riyanshliving.in',
        meta_title: 'How It Works & Vendor / Customer Registration Process — RIYANSH LIVING',
        meta_description: 'Step-by-step guide to customer signup, vendor KYC registration, all-inclusive free shipping pricing, 6 kg product limit, payouts, and 7-day returns.',
        content: 'Follow the step-by-step customer and vendor onboarding, pricing, shipping, and settlement processes below to shop or sell handcrafted decor across India on riyanshliving.in.',
    },
};

function HowItWorksSection({ platform }) {
    const [focusRole, setFocusRole] = useState('all');

    const shippingFee = Number(platform?.standard_shipping_fee ?? 70);
    const maxWeightKg = Math.max(0.5, Number(platform?.max_vendor_product_weight_kg ?? 6));
    const returnDeduction = Number(platform?.return_fixed_payout_deduction ?? 157);
    const onlineDiscount = Number(platform?.online_payment_discount_percent ?? 5);
    const referralBonus = Number(platform?.referral_bonus_amount ?? 100);
    const includeShippingInPrice = platform?.include_shipping_in_website_price !== false;

    const showCustomer = focusRole === 'all' || focusRole === 'customer';
    const showVendor = focusRole === 'all' || focusRole === 'vendor';

    const customerSteps = [
        {
            step: '01',
            title: 'Customer Sign Up (/register/customer)',
            desc: `Enter Full Name, Email, 10-digit Mobile, and 18+ Date of Birth. Optionally add your delivery address/PIN and a friend's Referral Code to get ${formatINR(referralBonus)} Store Wallet credit, then accept Terms & DPDP Policy.`,
        },
        {
            step: '02',
            title: 'All-Inclusive MRP-Safe Pricing',
            desc: includeShippingInPrice
                ? `Website Sale Price cleanly includes shipping (${formatINR(shippingFee)} base) and platform commission and never exceeds Regular MRP — checkout displays Free Shipping (₹0.00).`
                : 'Browse authentic Indian crafts with GST-inclusive pricing capped below Regular MRP and transparent shipping quotes at checkout.',
        },
        {
            step: '03',
            title: 'Encrypted Checkout & Prepaid Savings',
            desc: `Apply Store Wallet credit or coupons and pay securely via UPI, Cards, or NetBanking (${onlineDiscount > 0 ? `save ${onlineDiscount}% online prepaid discount` : 'instant confirmation'}) or choose COD.`,
        },
        {
            step: '04',
            title: '6-Step Tracking, Invoices & 7-Day Returns',
            desc: 'Track each atelier sub-order live from Placed -> Accepted -> Ready to Pick -> Handed to Courier -> In Transit -> Delivered at /track-order or /account, download GST Tax Invoices, and request 7-day replacements.',
        },
    ];

    const vendorSteps = [
        {
            step: '01',
            title: 'Vendor Registration & KYC (/register/vendor)',
            desc: 'Submit Artisan Name, Studio Name, Email, 10-digit Mobile, 18+ DOB, Business Type, full Workshop Address & 6-digit PIN, optional GSTIN/PAN, studio logo, and KYC proof (PAN / GST / Aadhaar PDF or Image).',
        },
        {
            step: '02',
            title: 'Instant Account Creation (No Email OTP)',
            desc: 'Your vendor account activates right away without any email OTP step while Super Admin reviews your KYC. Your storefront (/shop/<slug>) publishes with ₹0 monthly subscription fee.',
        },
        {
            step: '03',
            title: `List Products (Max ${maxWeightKg} kg) & Auto Website Pricing`,
            desc: `Upload single items or bulk CSV catalogs up to ${maxWeightKg} kg (${Math.round(maxWeightKg * 1000)} g) per item. Enter Regular MRP & Selling Price — Website Sale Price = Selling Price + Shipping (${formatINR(shippingFee)} base) + Commission (<= MRP). Your studio shows only Selling Price and net Bank Transfer Amount.`,
        },
        {
            step: '04',
            title: 'Ready to Pick, 4×6 Labels & Bank Payouts',
            desc: `Accept customer orders, pack safely, mark Ready to Pick, and print 4×6 shipping labels PDF. Delivered orders settle your Bank Transfer Amount; post-dispatch customer returns deduct a fixed ${formatINR(returnDeduction)}.`,
        },
    ];

    return (
        <div className="space-y-8">
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div className="artisanal-card rounded-2xl p-4 space-y-1">
                    <div className="flex items-center gap-2 text-[10px] uppercase tracking-wider font-bold text-[#765438]">
                        <Truck className="w-3.5 h-3.5 text-[#10271D]" /> Checkout Shipping
                    </div>
                    <div className="font-serif text-xl font-bold text-[#10271D]">
                        {includeShippingInPrice ? 'Free (₹0.00)' : formatINR(shippingFee)}
                    </div>
                    <div className="text-[11px] text-[#424844]">Included cleanly inside website price</div>
                </div>
                <div className="artisanal-card rounded-2xl p-4 space-y-1">
                    <div className="flex items-center gap-2 text-[10px] uppercase tracking-wider font-bold text-[#765438]">
                        <PackageCheck className="w-3.5 h-3.5 text-[#10271D]" /> Vendor Weight Limit
                    </div>
                    <div className="font-serif text-xl font-bold text-[#1B1C1C]">Max {maxWeightKg} kg</div>
                    <div className="text-[11px] text-[#424844]">Up to {Math.round(maxWeightKg * 1000)} g per craft item</div>
                </div>
                <div className="artisanal-card rounded-2xl p-4 space-y-1">
                    <div className="flex items-center gap-2 text-[10px] uppercase tracking-wider font-bold text-[#765438]">
                        <Wallet className="w-3.5 h-3.5 text-[#10271D]" /> Return Deduction
                    </div>
                    <div className="font-serif text-xl font-bold text-[#1B1C1C]">{formatINR(returnDeduction)} Fixed</div>
                    <div className="text-[11px] text-[#424844]">Deducted from vendor on post-dispatch return</div>
                </div>
                <div className="artisanal-card rounded-2xl p-4 space-y-1">
                    <div className="flex items-center gap-2 text-[10px] uppercase tracking-wider font-bold text-[#765438]">
                        <ShieldCheck className="w-3.5 h-3.5 text-[#10271D]" /> Subscription Fee
                    </div>
                    <div className="font-serif text-xl font-bold text-[#10271D]">₹0 / Month</div>
                    <div className="text-[11px] text-[#424844]">18+ KYC verified artisan ateliers</div>
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="text-xs font-semibold text-[#424844]">Filter guide by role:</div>
                <div className="flex flex-wrap gap-2">
                    {[
                        ['all', 'Both Customer & Vendor'],
                        ['customer', 'Customer Journey'],
                        ['vendor', 'Vendor Atelier Journey'],
                    ].map(([id, label]) => (
                        <button
                            key={id}
                            type="button"
                            onClick={() => setFocusRole(id)}
                            className={`px-4 py-1.5 rounded-lg text-xs font-semibold transition ${
                                focusRole === id ? 'bg-[#10271D] text-white' : 'bg-[#F6F3F2] text-[#424844] hover:text-[#10271D]'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>

            <div className={`grid grid-cols-1 ${focusRole === 'all' ? 'lg:grid-cols-2' : ''} gap-6`}>
                {showCustomer && (
                    <div className="artisanal-card rounded-2xl p-6 sm:p-7 space-y-5">
                        <div className="flex items-center justify-between gap-3 border-b border-[#F0EDED] pb-4">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-xl bg-[#CEE9D9]/60 text-[#10271D] flex items-center justify-center shrink-0">
                                    <ShoppingBag className="w-5 h-5" />
                                </div>
                                <div>
                                    <div className="text-[10px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Shoppers &amp; Patrons</div>
                                    <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Customer Registration &amp; Buying Process</h2>
                                </div>
                            </div>
                        </div>

                        <div className="space-y-4">
                            {customerSteps.map((item) => (
                                <div key={item.step} className="flex items-start gap-3.5 rounded-xl bg-[#FCF9F8] border border-[#E9DFD0] p-4">
                                    <span className="font-mono text-xs font-bold px-2 py-1 rounded bg-[#10271D] text-white shrink-0">
                                        {item.step}
                                    </span>
                                    <div className="space-y-1">
                                        <div className="font-semibold text-sm text-[#1B1C1C]">{item.title}</div>
                                        <p className="text-xs text-[#424844] leading-relaxed">{item.desc}</p>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="flex flex-wrap gap-3 pt-1">
                            <Link
                                to="/register/customer"
                                className="inline-flex items-center gap-2 rounded-lg bg-[#10271D] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]"
                            >
                                <UserPlus className="w-3.5 h-3.5" /> Create Customer Account
                            </Link>
                            <Link
                                to="/marketplace"
                                className="inline-flex items-center gap-2 rounded-lg border border-[#E9DFD0] bg-white text-[#10271D] px-5 py-2.5 text-xs font-semibold hover:bg-[#F6F3F2]"
                            >
                                Browse Catalog →
                            </Link>
                        </div>
                    </div>
                )}

                {showVendor && (
                    <div className="artisanal-card rounded-2xl p-6 sm:p-7 space-y-5">
                        <div className="flex items-center justify-between gap-3 border-b border-[#F0EDED] pb-4">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-xl bg-[#FFDCC2]/75 text-[#765438] flex items-center justify-center shrink-0">
                                    <Store className="w-5 h-5" />
                                </div>
                                <div>
                                    <div className="text-[10px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Artisans &amp; Craft Studios</div>
                                    <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Vendor Registration &amp; Selling Process</h2>
                                </div>
                            </div>
                        </div>

                        <div className="space-y-4">
                            {vendorSteps.map((item) => (
                                <div key={item.step} className="flex items-start gap-3.5 rounded-xl bg-[#FCF9F8] border border-[#E9DFD0] p-4">
                                    <span className="font-mono text-xs font-bold px-2 py-1 rounded bg-[#765438] text-white shrink-0">
                                        {item.step}
                                    </span>
                                    <div className="space-y-1">
                                        <div className="font-semibold text-sm text-[#1B1C1C]">{item.title}</div>
                                        <p className="text-xs text-[#424844] leading-relaxed">{item.desc}</p>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="rounded-xl bg-[#CEE9D9]/35 border border-[#10271D]/15 p-3.5 flex items-start gap-2.5 text-xs text-[#10271D]">
                            <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5" />
                            <span>
                                <strong>KYC Documents Accepted:</strong> PAN Card, GST Certificate, or Aadhaar Card (PDF / JPG / PNG up to 4 MB), plus Studio Logo &amp; 6-digit Workshop PIN Code.
                            </span>
                        </div>

                        <div className="flex flex-wrap gap-3 pt-1">
                            <Link
                                to="/register/vendor"
                                className="inline-flex items-center gap-2 rounded-lg bg-[#765438] text-white px-5 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#5F4026]"
                            >
                                <Store className="w-3.5 h-3.5" /> Register Vendor Atelier
                            </Link>
                            <Link
                                to="/help-desk"
                                className="inline-flex items-center gap-2 rounded-lg border border-[#E9DFD0] bg-white text-[#10271D] px-5 py-2.5 text-xs font-semibold hover:bg-[#F6F3F2]"
                            >
                                Read FAQs &amp; Help Desk →
                            </Link>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

export default function CmsPage({ forcedSlug = null }) {
    const { slug: routeSlug } = useParams();
    const slug = forcedSlug || routeSlug;
    const { platform } = useAuth();
    const [page, setPage] = useState(null);
    const [faqs, setFaqs] = useState([]);
    const [notFound, setNotFound] = useState(false);

    useEffect(() => {
        if (!slug) return;
        setNotFound(false);
        setPage(null);
        api.get(`/cms/pages/${slug}`)
            .then(({ data }) => {
                setPage(data.page);
                setFaqs(data.faqs || []);
                applySeoMeta({
                    title: data.page?.meta_title || data.page?.title || 'RIYANSH LIVING',
                    description: data.page?.meta_description || data.page?.subtitle || data.page?.content?.slice(0, 155),
                    canonicalPath: forcedSlug === 'how-it-works' ? '/how-it-works' : `/pages/${slug}`,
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
                        canonicalPath: forcedSlug === 'how-it-works' ? '/how-it-works' : `/pages/${slug}`,
                    });
                } else {
                    setNotFound(true);
                }
            });
    }, [slug, forcedSlug]);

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
    const isHowItWorks = slug === 'how-it-works';

    return (
        <div>
            {hasBuilderLayout ? (
                <Render config={puckConfig} data={page.builder_data} />
            ) : (
                <div className={`${isHowItWorks ? 'max-w-[1320px]' : 'max-w-4xl'} mx-auto px-4 lg:px-8 py-12 space-y-8`}>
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
                            {!isHowItWorks && (
                                <Link to="/pages/how-it-works" className="inline-block rounded-lg border border-[#E9DFD0] bg-white text-[#10271D] px-5 py-2.5 text-xs font-semibold hover:bg-[#FCF9F8]">
                                    How It Works &amp; Registration Guide
                                </Link>
                            )}
                            <Link to="/help-desk" className="inline-block rounded-lg border border-[#E9DFD0] bg-[#FCF9F8] text-[#10271D] px-5 py-2.5 text-xs font-semibold">
                                Raise Grievance / Help Desk Ticket →
                            </Link>
                        </div>
                    </div>

                    {isHowItWorks && <HowItWorksSection platform={platform} />}
                </div>
            )}

            {faqs.length > 0 && (
                <div className={`${isHowItWorks ? 'max-w-[1320px] px-4 lg:px-8' : 'max-w-4xl px-4'} mx-auto pb-12`}>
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
