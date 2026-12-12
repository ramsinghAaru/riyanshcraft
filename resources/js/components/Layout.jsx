import React, { useEffect, useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router-dom';
import {
    Heart,
    LayoutDashboard,
    LogOut,
    Menu,
    Search,
    ShoppingBag,
    User,
    X,
} from 'lucide-react';
import api from '../api/client';
import { useAuth } from '../context/AuthContext';
import BrowserPushToggle from './BrowserPushToggle';
import PngIcon from './PngIcon';

export default function Layout({ children }) {
    const { user, cartCount, wishlistCount, logout, platform, notify } = useAuth();
    const [mobileOpen, setMobileOpen] = useState(false);
    const [searchText, setSearchText] = useState('');
    const [newsletterEmail, setNewsletterEmail] = useState('');
    const [cmsLinks, setCmsLinks] = useState([]);
    const [headerLinks, setHeaderLinks] = useState([]);
    const [announcement, setAnnouncement] = useState('');
    const [consentGiven, setConsentGiven] = useState(() => Boolean(localStorage.getItem('rl_dpdp_consent')));
    const navigate = useNavigate();

    const handleConsent = (choice) => {
        localStorage.setItem('rl_dpdp_consent', `${choice}:${new Date().toISOString()}`);
        setConsentGiven(true);
    };

    useEffect(() => {
        const hiddenSlugs = new Set([
            'contact-us', 'contact',
            'terms-conditions', 'terms',
            'shipping-returns', 'refund-cancellation', 'refund-policy', 'cancellation-policy',
        ]);
        api.get('/cms/pages')
            .then(({ data }) => {
                const all = (data.blocks || []).filter((b) => !hiddenSlugs.has(String(b.slug || '').toLowerCase()));
                setCmsLinks(all.filter((b) => b.block_type === 'page' && b.show_in_footer));
                setHeaderLinks(all.filter((b) => b.block_type === 'page' && b.show_in_header));
                const notice = all.find((b) => b.block_type === 'announcement');
                if (notice) setAnnouncement(notice.title);
            })
            .catch(() => {});
    }, []);

    const handleSearch = (e) => {
        e.preventDefault();
        navigate(`/marketplace?q=${encodeURIComponent(searchText.trim())}`);
        setMobileOpen(false);
    };

    const handleNewsletter = async (e) => {
        e.preventDefault();
        if (!newsletterEmail.trim()) return;
        try {
            const { data } = await api.post('/marketplace/newsletter', { email: newsletterEmail.trim() });
            notify(data.message || 'Subscribed to The Artisanal Gazette.');
            setNewsletterEmail('');
        } catch (err) {
            notify(err.response?.data?.message || 'Enter a valid email address.', 'error');
        }
    };

    const dashboardRoute = user?.primary_role === 'super_admin'
        ? '/admin'
        : user?.primary_role === 'vendor'
            ? '/vendor/dashboard'
            : '/account';

    const logoUrl = platform.brand_logo_url || '/images/riyansh-logo.png';
    const headerMode = platform.theme_header_style || 'ivory';
    const isDarkHeader = headerMode === 'dark';

    return (
        <div className="min-h-screen flex flex-col text-[#1B1C1C]" style={{ backgroundColor: 'var(--brand-canvas, #FCF9F8)' }}>
            {/* Top Artisanal Utility Bar */}
            <div className="text-[#FCF9F8] text-[11px] py-2 px-4" style={{ backgroundColor: 'var(--brand-primary, #10271D)' }}>
                <div className="max-w-[1440px] mx-auto flex flex-wrap items-center justify-between gap-2">
                    <span className="tracking-[0.12em] uppercase font-medium">
                        {announcement || platform.tagline || 'HOME DECOR • ARTISAN CRAFTS • PREMIUM LIFESTYLE — MULTI-CATEGORY MARKETPLACE'}
                    </span>
                    <div className="flex items-center gap-4 text-[#CEE9D9]">
                        <Link to="/download-app" className="uppercase tracking-wider font-semibold hover:text-white transition">
                            Get App (Android &amp; iOS)
                        </Link>
                        <span className="opacity-40">•</span>
                        <Link to="/help-desk" className="uppercase tracking-wider font-semibold hover:text-white transition">
                            Help Desk
                        </Link>
                        <span className="opacity-40">•</span>
                        <Link to="/register/vendor" className="uppercase tracking-wider font-semibold hover:text-white transition">
                            Sell Multiple Categories
                        </Link>
                    </div>
                </div>
            </div>

            {/* Sticky Dynamic Brand Header */}
            <header
                className={`sticky top-0 z-40 backdrop-blur border-b ${
                    isDarkHeader
                        ? 'text-white border-white/15'
                        : headerMode === 'glass'
                            ? 'bg-white/80 text-[#1B1C1C] border-[#E9DFD0]'
                            : 'text-[#1B1C1C] border-[#E9DFD0]'
                }`}
                style={
                    isDarkHeader
                        ? { backgroundColor: 'var(--brand-primary, #10271D)' }
                        : headerMode === 'glass'
                            ? undefined
                            : { backgroundColor: 'var(--brand-canvas, #FCF9F8)' }
                }
            >
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-3.5 flex items-center justify-between gap-4">
                    <Link to="/" className="flex items-center gap-3 shrink-0">
                        <img
                            src={logoUrl}
                            alt={platform.marketplace_name || 'RIYANSH LIVING'}
                            className="h-11 w-auto object-contain rounded"
                        />
                        <div className={`hidden sm:block border-l pl-3 leading-tight ${isDarkHeader ? 'border-white/20' : 'border-[#E9DFD0]'}`}>
                            <div
                                className="font-serif text-sm font-semibold tracking-[0.14em] uppercase"
                                style={{ color: isDarkHeader ? '#FFFFFF' : 'var(--brand-primary, #10271D)' }}
                            >
                                {platform.marketplace_name || 'RIYANSH LIVING'}
                            </div>
                            <div
                                className="mt-0.5 max-w-[175px] text-[9.5px] leading-[1.3] tracking-[0.11em] uppercase font-semibold line-clamp-2"
                                style={{ color: isDarkHeader ? '#E2C39E' : 'var(--brand-accent, #765438)' }}
                            >
                                {platform.header_brand_subtitle || 'Curated Premium Living & Craft Marketplace'}
                            </div>
                        </div>
                    </Link>

                    {/* Desktop Search */}
                    <form onSubmit={handleSearch} className="hidden md:flex flex-1 max-w-lg relative">
                        <input
                            type="text"
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                            placeholder={platform.search_placeholder || 'Search luxury home decor, woodwork, brassware, ceramics, gifts & sellers...'}
                            className="w-full rounded border border-[#E9DFD0] bg-white pl-4 pr-11 py-2 text-xs sm:text-sm text-[#1B1C1C] placeholder:text-[#727974] focus:outline-none"
                        />
                        <button
                            type="submit"
                            aria-label="Search"
                            style={{ backgroundColor: isDarkHeader ? 'var(--brand-accent, #765438)' : 'var(--brand-primary, #10271D)' }}
                            className="absolute right-1.5 top-1/2 -translate-y-1/2 p-1 rounded text-white hover:opacity-90 transition"
                        >
                            <PngIcon name="search" size={18} />
                        </button>
                    </form>

                    {/* Header Utility Actions */}
                    <div className="flex items-center gap-2 sm:gap-3 shrink-0">
                        <Link
                            to="/account?tab=wishlist"
                            className={`relative p-1.5 rounded border border-transparent transition ${
                                isDarkHeader ? 'text-white hover:bg-white/10' : 'hover:border-[#E9DFD0] hover:bg-white text-[#1B1C1C]'
                            }`}
                            title="Curated Wishlist"
                        >
                            <PngIcon name={wishlistCount > 0 ? 'wishlist-active' : 'wishlist'} size={24} />
                            {wishlistCount > 0 && (
                                <span
                                    style={{ backgroundColor: isDarkHeader ? 'var(--brand-accent, #765438)' : 'var(--brand-primary, #10271D)' }}
                                    className="absolute -top-1 -right-1 text-white text-[10px] font-bold h-4 min-w-4 px-1 rounded-full flex items-center justify-center"
                                >
                                    {wishlistCount}
                                </span>
                            )}
                        </Link>
                        <Link
                            to="/cart"
                            className={`relative p-1.5 rounded border border-transparent transition ${
                                isDarkHeader ? 'text-white hover:bg-white/10' : 'hover:border-[#E9DFD0] hover:bg-white text-[#1B1C1C]'
                            }`}
                            title="Atelier Bag"
                        >
                            <PngIcon name="bag" size={24} />
                            {cartCount > 0 && (
                                <span
                                    style={{ backgroundColor: 'var(--brand-accent, #765438)' }}
                                    className="absolute -top-1 -right-1 text-white text-[10px] font-bold h-4 min-w-4 px-1 rounded-full flex items-center justify-center"
                                >
                                    {cartCount}
                                </span>
                            )}
                        </Link>

                        {user ? (
                            <div className="hidden sm:flex items-center gap-2">
                                <Link
                                    to={dashboardRoute}
                                    style={{ backgroundColor: isDarkHeader ? 'var(--brand-accent, #765438)' : 'var(--brand-primary, #10271D)' }}
                                    className="inline-flex items-center gap-1.5 rounded text-white px-4 py-2 text-xs font-semibold tracking-wider uppercase hover:opacity-90 transition"
                                >
                                    <LayoutDashboard className="w-3.5 h-3.5" />
                                    <span>{user.primary_role === 'super_admin' ? 'Admin' : user.primary_role === 'vendor' ? 'Atelier Panel' : user.name.split(' ')[0]}</span>
                                </Link>
                                <button
                                    onClick={logout}
                                    className="p-2 rounded border border-[#E9DFD0] bg-white hover:bg-[#F6F3F2] theme-text-accent transition"
                                    title="Sign Out"
                                >
                                    <LogOut className="w-4 h-4" />
                                </button>
                            </div>
                        ) : (
                            <div className="hidden sm:flex items-center gap-2">
                                <Link
                                    to="/login"
                                    className="inline-flex items-center gap-1.5 rounded border border-[#E9DFD0] bg-white text-[#1B1C1C] px-3.5 py-2 text-xs font-semibold hover:border-[#263D32] transition"
                                >
                                    <PngIcon name="account" size={16} />
                                    <span>Sign In</span>
                                </Link>
                                <Link
                                    to="/signup"
                                    className="rounded border border-[#E9DFD0] bg-[#F6F3F2] theme-text-primary px-3.5 py-2 text-xs font-semibold tracking-wider uppercase hover:opacity-90 transition"
                                >
                                    Sign Up
                                </Link>
                                <Link
                                    to="/register/vendor"
                                    style={{ backgroundColor: isDarkHeader ? 'var(--brand-accent, #765438)' : 'var(--brand-primary, #10271D)' }}
                                    className="rounded text-white px-4 py-2 text-xs font-semibold tracking-wider uppercase hover:opacity-90 transition"
                                >
                                    Start Selling
                                </Link>
                            </div>
                        )}

                        <button
                            className="lg:hidden p-2 rounded border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:bg-[#F6F3F2]"
                            onClick={() => setMobileOpen(!mobileOpen)}
                            aria-label="Toggle Menu"
                        >
                            {mobileOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
                        </button>
                    </div>
                </div>

                {/* Desktop Editorial Sub-navigation Strip */}
                <div
                    className={`hidden lg:block border-t ${isDarkHeader ? 'border-white/15' : 'border-[#E9DFD0]/70'}`}
                    style={isDarkHeader ? { backgroundColor: 'rgba(0,0,0,0.22)' } : { backgroundColor: 'var(--brand-canvas, #FCF9F8)' }}
                >
                    <nav className={`max-w-[1440px] mx-auto px-10 py-2.5 flex items-center justify-center gap-8 text-[11px] font-semibold uppercase tracking-[0.14em] ${isDarkHeader ? 'text-white/85' : 'text-[#424844]'}`}>
                        <NavLink to="/" end className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                            Home
                        </NavLink>
                        <NavLink to="/marketplace" className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                            Shop Catalog
                        </NavLink>
                        <NavLink to="/shops" className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                            All Vendors
                        </NavLink>
                        <NavLink to="/track-order" className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                            Order Tracker
                        </NavLink>
                        <NavLink to="/help-desk" className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                            Help &amp; FAQs
                        </NavLink>
                        {!headerLinks.some((pg) => pg.slug === 'how-it-works') && (
                            <NavLink to="/pages/how-it-works" className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                                How It Works
                            </NavLink>
                        )}
                        {headerLinks.map((pg) => (
                            <NavLink key={pg.id} to={`/pages/${pg.slug}`} className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                                {pg.slug === 'how-it-works' ? 'How It Works' : pg.title}
                            </NavLink>
                        ))}
                        {!headerLinks.some((pg) => pg.slug === 'about-us') && (
                            <NavLink to="/pages/about-us" className={({ isActive }) => isActive ? 'text-[#10271D] border-b-2 border-[#765438] pb-0.5' : 'hover:text-[#10271D] pb-0.5'}>
                                About Us
                            </NavLink>
                        )}
                    </nav>
                </div>

                {/* Mobile Drawer */}
                {mobileOpen && (
                    <div className="lg:hidden border-t border-[#E9DFD0] bg-[#FCF9F8] px-4 py-4 space-y-3">
                        <form onSubmit={handleSearch} className="flex gap-2">
                            <input
                                type="text"
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder="Search crafts..."
                                className="flex-1 rounded border border-[#E9DFD0] bg-white px-3 py-2 text-sm"
                            />
                            <button type="submit" className="px-4 py-2 rounded bg-[#10271D] text-white text-xs font-semibold uppercase tracking-wider">
                                Go
                            </button>
                        </form>
                        <div className="flex flex-col gap-2 text-xs font-semibold uppercase tracking-wider text-[#242424]">
                            <Link to="/" onClick={() => setMobileOpen(false)} className="py-1.5">Home</Link>
                            <Link to="/marketplace" onClick={() => setMobileOpen(false)} className="py-1.5">Shop Catalog</Link>
                            <Link to="/shops" onClick={() => setMobileOpen(false)} className="py-1.5">All Vendors</Link>
                            <Link to="/track-order" onClick={() => setMobileOpen(false)} className="py-1.5">Order Tracker</Link>
                            <Link to="/pages/how-it-works" onClick={() => setMobileOpen(false)} className="py-1.5">How It Works</Link>
                            <Link to="/help-desk" onClick={() => setMobileOpen(false)} className="py-1.5">Help Desk &amp; FAQs</Link>
                            {user ? (
                                <>
                                    <Link to={dashboardRoute} onClick={() => setMobileOpen(false)} className="py-1.5 text-[#10271D]">
                                        Open Dashboard ({user.name})
                                    </Link>
                                    <button onClick={() => { logout(); setMobileOpen(false); }} className="text-left py-1.5 text-[#BA1A1A]">
                                        Sign Out
                                    </button>
                                </>
                            ) : (
                                <div className="grid grid-cols-3 gap-2 pt-2">
                                    <Link to="/login" onClick={() => setMobileOpen(false)} className="text-center py-2.5 rounded border border-[#10271D] text-[#10271D]">
                                        Sign In
                                    </Link>
                                    <Link to="/signup" onClick={() => setMobileOpen(false)} className="text-center py-2.5 rounded bg-[#10271D] text-white">
                                        Sign Up
                                    </Link>
                                    <Link to="/register/vendor" onClick={() => setMobileOpen(false)} className="text-center py-2.5 rounded bg-[#765438] text-white">
                                        Sell Here
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </header>

            <main className="flex-1">{children}</main>

            {/* Artisanal Gazette & Footer */}
            <footer className="bg-[#F6F3F2] border-t border-[#E9DFD0] text-[#1B1C1C] mt-16">
                {/* Gazette Band */}
                <div className="border-b border-[#E9DFD0]">
                    <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        <div className="max-w-lg">
                            <div className="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#765438]">
                                {platform.gazette_eyebrow || 'The Artisanal Gazette'}
                            </div>
                            <h3 className="font-serif text-2xl font-medium text-[#1B1C1C] mt-1">
                                {platform.gazette_title || 'Subscribe to slow crafted dispatches'}
                            </h3>
                            <p className="text-xs text-[#424844] mt-1.5 leading-relaxed">
                                {platform.gazette_description || 'Receive seasonal curation notes, artisan studio releases, and handcrafted decor stories from verified Indian ateliers.'}
                            </p>
                        </div>
                        <form onSubmit={handleNewsletter} className="flex w-full lg:w-auto max-w-md gap-2">
                            <input
                                type="email"
                                value={newsletterEmail}
                                onChange={(e) => setNewsletterEmail(e.target.value)}
                                placeholder="Enter your email address"
                                className="flex-1 sm:w-72 rounded border border-[#E9DFD0] bg-white px-4 py-2.5 text-xs focus:outline-none focus:border-[#263D32]"
                            />
                            <button
                                type="submit"
                                className="rounded bg-[#10271D] text-white px-5 py-2.5 text-[11px] font-semibold uppercase tracking-[0.1em] hover:bg-[#263D32] transition shrink-0"
                            >
                                Subscribe
                            </button>
                        </form>
                    </div>
                </div>

                {/* Multi-Column Links */}
                <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-12 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
                    <div className="space-y-3">
                        <div className="flex items-center gap-2.5">
                            <img src={logoUrl} alt={platform.marketplace_name || 'RIYANSH LIVING'} className="h-10 w-auto object-contain rounded" />
                            <div>
                                <div className="font-serif text-sm font-bold tracking-[0.12em] uppercase theme-text-primary">{platform.marketplace_name || 'RIYANSH LIVING'}</div>
                                <div className="text-[10px] theme-text-accent uppercase tracking-wider font-semibold">{platform.header_brand_subtitle || 'Premium Home Decor & Multi-Category Crafts'}</div>
                            </div>
                        </div>
                        <p className="text-xs text-[#424844] leading-relaxed max-w-xs">
                            {platform.footer_about || 'A curated multi-category marketplace showcasing premium home decor, heirloom woodcraft, brassware, ceramics, textiles, and boutique lifestyle essentials from verified Indian sellers.'}
                        </p>
                        <div className="text-[11px] font-semibold theme-text-primary uppercase tracking-wider pt-1">
                            Powered by {platform.owner_company || 'RIYANSH TECH SOLUTIONS'}
                        </div>
                        {(() => {
                            if (platform.footer_social_enabled === false || platform.footer_social_enabled === '0') {
                                return null;
                            }
                            const links = Array.isArray(platform.social_links) ? platform.social_links.filter((s) => s && s.url) : [];
                            if (links.length === 0) return null;
                            return (
                                <div className="pt-2 space-y-2">
                                    <div className="text-[10px] font-semibold uppercase tracking-[0.14em] text-[#765438]">
                                        Connect With Us
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {links.map((social) => (
                                            <a
                                                key={social.key}
                                                href={social.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                aria-label={social.label}
                                                title={social.label}
                                                className="inline-flex items-center justify-center w-9 h-9 rounded-full bg-white border border-[#E9DFD0] shadow-xs hover:border-[#765438] hover:-translate-y-0.5 transition"
                                            >
                                                <PngIcon name={social.icon || 'social-website'} alt={social.label} size={22} />
                                            </a>
                                        ))}
                                    </div>
                                </div>
                            );
                        })()}
                    </div>

                    <div className="space-y-2.5 text-xs">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.12em] text-[#765438] mb-3">Marketplace</div>
                        <Link to="/marketplace" className="block text-[#424844] hover:text-[#10271D]">Curated Catalog</Link>
                        <Link to="/shops" className="block text-[#424844] hover:text-[#10271D]">Atelier Directory</Link>
                        <Link to="/pages/how-it-works" className="block text-[#424844] hover:text-[#10271D]">How It Works &amp; Guides</Link>
                        <Link to="/register/customer" className="block text-[#424844] hover:text-[#10271D]">Customer Sign Up (₹100 Wallet Bonus)</Link>
                        <Link to="/register/vendor" className="block text-[#424844] hover:text-[#10271D]">Open Vendor Atelier (Free)</Link>
                        <Link to="/track-order" className="block text-[#424844] hover:text-[#10271D]">Order Tracking</Link>
                        <Link to="/help-desk" className="block text-[#424844] hover:text-[#10271D]">Web Help Desk &amp; FAQs</Link>
                    </div>

                    <div className="space-y-2.5 text-xs">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.12em] text-[#765438] mb-3">Charter &amp; Legal</div>
                        {cmsLinks.map((pg) => (
                            <Link key={pg.id} to={`/pages/${pg.slug}`} className="block text-[#424844] hover:text-[#10271D]">
                                {pg.title}
                            </Link>
                        ))}
                        <Link to="/pages/grievance-compliance" className="block text-[#424844] hover:text-[#10271D]">
                            Grievance Redressal (E-Commerce Rules)
                        </Link>
                        <Link to="/pages/privacy-policy" className="block text-[#424844] hover:text-[#10271D]">
                            Privacy Policy (DPDP 2023)
                        </Link>
                        <Link to="/register/vendor" className="block text-[#424844] hover:text-[#10271D]">Join as Seller Studio</Link>
                        <div className="pt-2 border-t border-[#E9DFD0] space-y-1.5">
                            <div className="text-[10px] font-bold uppercase tracking-wider text-[#10271D]">Download Mobile App</div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={platform.android_app_url || '/downloads/riyanshliving-live.apk'}
                                    download="riyanshliving-live.apk"
                                    className="inline-flex items-center gap-1 rounded border border-[#10271D] bg-[#10271D] text-white px-2.5 py-1 text-[10px] font-semibold hover:opacity-90"
                                >
                                    Android APK ↓
                                </a>
                                <Link
                                    to={platform.ios_app_url && !platform.ios_app_url.startsWith('http') ? platform.ios_app_url : '/download-app?os=ios'}
                                    onClick={(e) => {
                                        if (platform.ios_app_url && platform.ios_app_url.startsWith('http')) {
                                            e.preventDefault();
                                            window.open(platform.ios_app_url, '_blank', 'noopener,noreferrer');
                                        }
                                    }}
                                    className="inline-flex items-center gap-1 rounded border border-[#765438] bg-white text-[#765438] px-2.5 py-1 text-[10px] font-semibold hover:bg-[#FAF6F0]"
                                >
                                    iOS App →
                                </Link>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-2 text-xs">
                        <div className="text-[11px] font-semibold uppercase tracking-[0.12em] text-[#765438] mb-3">Grievance Officer &amp; Admin</div>
                        <div className="font-semibold text-[#1B1C1C]">{platform.admin_shop_name || 'Riyansh Craft Studio'}</div>
                        <div className="text-[#424844]">Nodal / Grievance Officer: {platform.admin_name || 'Praveen Singh'}</div>
                        <div className="text-[#424844]">{platform.admin_address || '14 Ahirkhedi, Hawabangla, Indore'}</div>
                        <div className="text-[#424844]">
                            Support:{' '}
                            <Link to="/help-desk" className="font-semibold text-[#10271D] underline hover:text-[#765438]">
                                Online Help Desk
                            </Link>
                        </div>
                        <div className="text-[#424844]">Email: {platform.support_email || 'support@anubhavorbit.co.in'}</div>
                        <div className="text-[10px] text-[#765438] font-semibold pt-1">
                            {platform.grievance_sla_text || 'Ack: 48 hrs • Resolution: 30 days (IT & E-Commerce Rules)'}
                        </div>
                    </div>
                </div>

                <div className="border-t border-[#E9DFD0] py-4 px-4 lg:px-10">
                    <div className="max-w-[1440px] mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-[#727974]">
                        <BrowserPushToggle />
                        <span>© {new Date().getFullYear()} {platform.marketplace_name || 'RIYANSH LIVING'} • Powered by {platform.owner_company || 'RIYANSH TECH SOLUTIONS'}. All rights reserved.</span>
                        <span>{platform.footer_legal_badge || 'Consumer Protection (E-Commerce) Rules, 2020 • DPDP Act, 2023 • Made in India • IST'}</span>
                    </div>
                </div>
            </footer>

            {/* DPDP Act 2023 Privacy & Essential Cookies Notice */}
            {!consentGiven && (
                <div className="fixed bottom-4 left-4 right-4 md:left-auto md:right-6 md:max-w-md z-40 rounded-xl bg-[#10271D] text-white p-4 shadow-2xl border border-[#263D32] space-y-2.5 text-xs">
                    <div className="font-semibold text-[#CEE9D9] uppercase tracking-wider text-[10px]">
                        Privacy &amp; Data Protection (DPDP Act, 2023)
                    </div>
                    <p className="text-white/90 leading-relaxed">
                        We use essential storage for bag, session security, and encrypted online checkout. Read our{' '}
                        <Link to="/pages/privacy-policy" className="underline text-[#CEE9D9]">Privacy Policy</Link> &amp;{' '}
                        <Link to="/pages/grievance-compliance" className="underline text-[#CEE9D9]">Grievance Charter</Link>.
                    </p>
                    <div className="flex items-center justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => handleConsent('essential')}
                            className="px-3 py-1.5 rounded border border-white/25 text-white/90 hover:bg-white/10 font-semibold"
                        >
                            Essential Only
                        </button>
                        <button
                            type="button"
                            onClick={() => handleConsent('accepted')}
                            className="px-3.5 py-1.5 rounded bg-white text-[#10271D] hover:bg-[#FCF9F8] font-semibold"
                        >
                            Accept &amp; Continue
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
