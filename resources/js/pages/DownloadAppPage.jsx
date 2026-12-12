import React, { useEffect } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { CheckCircle2, Download, ShieldCheck, Smartphone } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta } from '../utils/seo';

export default function DownloadAppPage() {
    const [searchParams] = useSearchParams();
    const { platform } = useAuth();
    const preferredOs = searchParams.get('os') || 'all';
    const androidUrl = platform?.android_app_url || '/downloads/riyanshliving-live.apk';
    const iosUrl = platform?.ios_app_url || '/download-app?os=ios';
    const hasDirectIosLink = iosUrl && !iosUrl.startsWith('/download-app');

    useEffect(() => {
        applySeoMeta({
            title: `Download Mobile App (Android & iOS) — ${platform?.marketplace_name || 'RIYANSH LIVING'}`,
            description: 'Download the official RIYANSH LIVING mobile app for Android (.apk) and iOS to shop handcrafted decor, track orders, and manage seller studio dispatches.',
            keywords: 'download Riyansh Living app, Android APK craft shopping app, Indian handicrafts app, Riyansh Living',
            canonicalPath: '/download-app',
        });
    }, [platform?.marketplace_name]);

    return (
        <div className="max-w-5xl mx-auto px-4 lg:px-8 py-12 space-y-8">
            <div className="text-center space-y-2.5 max-w-2xl mx-auto">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-[#FFDCC2] theme-text-accent px-3.5 py-1 text-[11px] font-bold uppercase tracking-wider">
                    <Smartphone className="w-3.5 h-3.5" /> Official Mobile Applications
                </span>
                <h1 className="font-serif text-3xl sm:text-4xl font-semibold text-[#1B1C1C]">
                    Download {platform?.marketplace_name || 'RIYANSH LIVING'} on Android &amp; iOS
                </h1>
                <p className="text-sm text-[#424844]">
                    Shop curated wooden decor, brassware, ceramics, textiles &amp; gifting, track orders live across 6 courier stages, or manage incoming studio orders right from your phone.
                </p>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                {/* Android APK Card */}
                <div className={`artisanal-card rounded-2xl p-6 sm:p-7 space-y-4 ${preferredOs === 'android' ? 'ring-2 ring-[#10271D]' : ''}`}>
                    <div className="flex items-center justify-between gap-2">
                        <span className="rounded-full bg-emerald-100 text-emerald-900 px-3 py-1 text-[11px] font-bold uppercase tracking-wider">
                            Android APK Build
                        </span>
                        <span className="text-xs font-mono text-[#765438]">v1.0.0 • Direct Install</span>
                    </div>

                    <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Android Smartphone App</h2>
                    <p className="text-xs sm:text-sm text-[#424844] leading-relaxed">
                        Direct signed release `.apk` package for Android phones &amp; tablets. Supports Customer Shopping, Cashfree UPI/Card Payments, Live Order Tracking, and Vendor Order Dispatch Studio.
                    </p>

                    <ul className="space-y-1.5 text-xs text-[#424844]">
                        <li className="flex items-center gap-2">
                            <CheckCircle2 className="w-4 h-4 text-emerald-700 shrink-0" /> Free checkout shipping (₹0.00) &amp; instant GST invoices
                        </li>
                        <li className="flex items-center gap-2">
                            <CheckCircle2 className="w-4 h-4 text-emerald-700 shrink-0" /> Vendor order accept &amp; Ready-to-Pick dispatch controls
                        </li>
                        <li className="flex items-center gap-2">
                            <CheckCircle2 className="w-4 h-4 text-emerald-700 shrink-0" /> Account password change &amp; self-service profile deletion
                        </li>
                    </ul>

                    <div className="pt-2">
                        <a
                            href={androidUrl}
                            download="riyanshliving-live.apk"
                            style={{ backgroundColor: 'var(--brand-primary, #10271D)' }}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl text-white px-5 py-3 text-xs font-semibold uppercase tracking-wider hover:opacity-90 transition"
                        >
                            <Download className="w-4 h-4" />
                            <span>Download Android APK (.apk)</span>
                        </a>
                    </div>
                </div>

                {/* iOS App / iPhone Card */}
                <div className={`artisanal-card rounded-2xl p-6 sm:p-7 space-y-4 ${preferredOs === 'ios' ? 'ring-2 ring-[#765438]' : ''}`}>
                    <div className="flex items-center justify-between gap-2">
                        <span className="rounded-full bg-[#FFDCC2] text-[#765438] px-3 py-1 text-[11px] font-bold uppercase tracking-wider">
                            iPhone &amp; iPad (iOS)
                        </span>
                        <span className="text-xs font-mono text-[#765438]">
                            {hasDirectIosLink ? 'App Store / TestFlight Ready' : 'Safari Install Ready'}
                        </span>
                    </div>

                    <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">iOS App Download</h2>
                    <p className="text-xs sm:text-sm text-[#424844] leading-relaxed">
                        {hasDirectIosLink
                            ? 'Install the official RIYANSH LIVING iOS app directly from Apple App Store / TestFlight.'
                            : 'Install RIYANSH LIVING directly onto your iPhone or iPad Home Screen via Safari ("Share → Add to Home Screen"), or download via our official Apple App Store / TestFlight distribution link configured by Admin.'}
                    </p>

                    <div className="rounded-xl bg-[#FAF6F0] border border-[#E9DFD0] p-3.5 text-xs text-[#424844] space-y-1">
                        <div className="font-semibold text-[#1B1C1C]">Quick iPhone / iPad Steps:</div>
                        <div>1. Open <span className="font-mono">riyanshliving.in</span> in Apple Safari (or click iOS link below).</div>
                        <div>2. Tap the <strong>Share</strong> icon and choose <strong>Add to Home Screen</strong> for full-screen native access.</div>
                    </div>

                    <div className="pt-2 flex flex-col sm:flex-row gap-2.5">
                        {hasDirectIosLink ? (
                            <a
                                href={iosUrl}
                                target="_blank"
                                rel="noreferrer"
                                style={{ backgroundColor: 'var(--brand-accent, #765438)' }}
                                className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl text-white px-5 py-3 text-xs font-semibold uppercase tracking-wider hover:opacity-90 transition"
                            >
                                <Download className="w-4 h-4" />
                                <span>Download for iOS (App Store / IPA)</span>
                            </a>
                        ) : (
                            <Link
                                to="/marketplace"
                                style={{ backgroundColor: 'var(--brand-accent, #765438)' }}
                                className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl text-white px-5 py-3 text-xs font-semibold uppercase tracking-wider hover:opacity-90 transition"
                            >
                                <Smartphone className="w-4 h-4" />
                                <span>Open iOS Web App Experience →</span>
                            </Link>
                        )}
                    </div>
                </div>
            </div>

            <div className="rounded-2xl border border-[#E9DFD0] bg-white p-5 flex flex-wrap items-center justify-between gap-3 text-xs text-[#424844]">
                <div className="flex items-center gap-2">
                    <ShieldCheck className="w-4 h-4 text-[#10271D]" />
                    <span>Official release build signed &amp; published by <strong>{platform?.owner_company || 'RIYANSH TECH SOLUTIONS'}</strong>. Need installation help?</span>
                </div>
                <Link to="/help-desk" className="font-semibold text-[#10271D] underline">
                    Visit Help Desk &amp; FAQs →
                </Link>
            </div>
        </div>
    );
}
