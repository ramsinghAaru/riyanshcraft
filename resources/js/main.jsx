import React, { Suspense, lazy, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Link, Route, Routes, useLocation } from 'react-router-dom';
import '../css/app.css';
import { AuthProvider } from './context/AuthContext';
import Layout from './components/Layout';
import HomePage from './pages/HomePage';
import { CustomerRegisterPage, ForgotPasswordPage, LoginPage, VendorRegisterPage } from './pages/AuthPages';
import { applySeoMeta } from './utils/seo';

const MarketplacePage = lazy(() => import('./pages/MarketplacePage'));
const EventDetailPage = lazy(() => import('./pages/EventDetailPage'));
const ProductDetailPage = lazy(() => import('./pages/ProductDetailPage'));
const ShopPage = lazy(() => import('./pages/ShopPage'));
const ShopsDirectoryPage = lazy(() => import('./pages/ShopsDirectoryPage'));
const CartAndCheckoutPage = lazy(() => import('./pages/CartAndCheckoutPage'));
const CustomerPortalPage = lazy(() => import('./pages/CustomerPortalPage'));
const TrackOrderPage = lazy(() => import('./pages/TrackOrderPage'));
const VendorDashboard = lazy(() => import('./pages/VendorDashboard'));
const AdminDashboard = lazy(() => import('./pages/AdminDashboard'));
const CmsPage = lazy(() => import('./pages/CmsPage'));
const HelpDeskPage = lazy(() => import('./pages/HelpDeskPage'));
const DownloadAppPage = lazy(() => import('./pages/DownloadAppPage'));

function PageLoader() {
    return (
        <div className="min-h-[45vh] flex items-center justify-center p-6 text-sm text-slate-500">
            Loading...
        </div>
    );
}

function NotFoundPage() {
    useEffect(() => {
        applySeoMeta({
            title: 'Page Not Found (404) — RIYANSH LIVING',
            description: 'Browse our curated Indian handmade home decor, wooden crafts, and verified artisan ateliers.',
            keywords: 'Riyansh Living, handmade home decor, wooden crafts',
            noindex: true,
        });
    }, []);

    return (
        <div className="max-w-xl mx-auto px-4 py-20 text-center space-y-4">
            <div className="artisanal-card rounded-2xl p-10 space-y-4">
                <div className="text-[11px] uppercase tracking-[0.16em] text-[#765438] font-semibold">404 • Page Not Found</div>
                <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">This Craft Corner Does Not Exist</h1>
                <p className="text-sm text-[#424844]">Explore our curated handmade catalog, verified Indian ateliers, or sign in to track your order.</p>
                <div className="flex flex-wrap justify-center gap-3 pt-2">
                    <Link to="/" className="rounded bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#263D32]">
                        Go Home
                    </Link>
                    <Link to="/marketplace" className="rounded border border-[#E9DFD0] bg-white text-[#10271D] px-6 py-2.5 text-xs font-semibold uppercase tracking-wider hover:bg-[#F6F3F2]">
                        Shop Catalog
                    </Link>
                </div>
            </div>
        </div>
    );
}

function StorefrontRoutes() {
    return (
        <Layout>
            <Suspense fallback={<PageLoader />}>
                <Routes>
                    <Route path="/" element={<HomePage />} />
                    <Route path="/marketplace" element={<MarketplacePage />} />
                    <Route path="/events/:slug" element={<EventDetailPage />} />
                    <Route path="/products/:slug" element={<ProductDetailPage />} />
                    <Route path="/shops" element={<ShopsDirectoryPage />} />
                    <Route path="/shop/:slug" element={<ShopPage />} />
                    <Route path="/login" element={<LoginPage />} />
                    <Route path="/forgot-password" element={<ForgotPasswordPage />} />
                    <Route path="/signup" element={<CustomerRegisterPage />} />
                    <Route path="/register" element={<CustomerRegisterPage />} />
                    <Route path="/register/customer" element={<CustomerRegisterPage />} />
                    <Route path="/register/vendor" element={<VendorRegisterPage />} />
                    <Route path="/cart" element={<CartAndCheckoutPage />} />
                    <Route path="/account/*" element={<CustomerPortalPage />} />
                    <Route path="/track-order" element={<TrackOrderPage />} />
                    <Route path="/help-desk" element={<HelpDeskPage />} />
                    <Route path="/support" element={<HelpDeskPage />} />
                    <Route path="/faq" element={<HelpDeskPage />} />
                    <Route path="/how-it-works" element={<CmsPage forcedSlug="how-it-works" />} />
                    <Route path="/download-app" element={<DownloadAppPage />} />
                    <Route path="/pages/:slug" element={<CmsPage />} />
                    <Route path="*" element={<NotFoundPage />} />
                </Routes>
            </Suspense>
        </Layout>
    );
}

function ScrollToTop() {
    const { pathname, search, hash } = useLocation();

    useEffect(() => {
        if (hash) {
            const target = document.getElementById(hash.slice(1));
            if (target) {
                target.scrollIntoView({ behavior: 'smooth' });
                return;
            }
        }
        window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    }, [pathname, search, hash]);

    return null;
}

function App() {
    return (
        <BrowserRouter>
            <ScrollToTop />
            <AuthProvider>
                <Suspense fallback={<PageLoader />}>
                    <Routes>
                        <Route path="/admin/*" element={<AdminDashboard />} />
                        <Route path="/vendor/*" element={<VendorDashboard />} />
                        <Route path="*" element={<StorefrontRoutes />} />
                    </Routes>
                </Suspense>
            </AuthProvider>
        </BrowserRouter>
    );
}

createRoot(document.getElementById('root')).render(<App />);
