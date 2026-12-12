import React, { useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Award, CheckCircle2, Eye, EyeOff, ShieldCheck, Store } from 'lucide-react';
import api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { applySeoMeta } from '../utils/seo';
import IndiaStateCitySelect from '../components/IndiaStateCitySelect';
import AddressLinesInput from '../components/AddressLinesInput';
import EmailOtpStepBox from '../components/EmailOtpStepBox';

function useOtpCooldown(initial = 0) {
    const [cooldown, setCooldown] = useState(initial);

    useEffect(() => {
        if (cooldown <= 0) return undefined;
        const t = setTimeout(() => setCooldown((c) => Math.max(0, c - 1)), 1000);
        return () => clearTimeout(t);
    }, [cooldown]);

    return [cooldown, () => setCooldown(30)];
}

export function LoginPage() {
    useEffect(() => {
        applySeoMeta({
            title: 'Sign In — Patron, Artisan & Admin Access | RIYANSH LIVING',
            description: 'Sign in to your RIYANSH LIVING customer, artisan vendor studio, or admin console account.',
            keywords: 'login, sign in, vendor login, customer account, Riyansh Living',
            canonicalPath: '/login',
            noindex: true,
        });
    }, []);
    const { login, notify, platform } = useAuth();
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [showPwd, setShowPwd] = useState(false);
    const [busy, setBusy] = useState(false);

    const submit = async (e) => {
        e.preventDefault();
        setBusy(true);
        try {
            const user = await login(email, password);
            notify(`Welcome back, ${user.name}`);
            const nextPath = searchParams.get('redirect');
            if (nextPath && nextPath.startsWith('/')) {
                navigate(nextPath);
            } else if (user.primary_role === 'super_admin') {
                navigate('/admin');
            } else if (user.primary_role === 'vendor') {
                navigate('/vendor/dashboard');
            } else {
                navigate('/account');
            }
        } catch (err) {
            notify(err.response?.data?.message || 'Sign in failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="max-w-[1440px] mx-auto px-4 lg:px-10 py-12 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
            {/* Editorial Provenance Column (Stitch Sanctuary Split) */}
            <div className="lg:col-span-6 space-y-6">
                <div className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">
                    Sanctuary of Craft Studios
                </div>
                <h1 className="font-serif text-4xl sm:text-5xl font-semibold text-[#1B1C1C] leading-tight">
                    Enter the Circle of Handcrafted Living
                </h1>
                <p className="text-sm text-[#424844] leading-relaxed max-w-xl">
                    Direct patron and atelier access to handmade 4mm cotton macrame collections, solid timber desk accessories, and transparent multi-vendor commerce.
                </p>

                <div className="space-y-3 pt-2">
                    <div className="artisanal-card rounded-lg p-4 flex items-start gap-3.5">
                        <ShieldCheck className="w-5 h-5 text-[#10271D] shrink-0 mt-0.5" />
                        <div>
                            <div className="text-xs font-semibold text-[#1B1C1C] uppercase tracking-wider">Verified Artisan Custody</div>
                            <p className="text-xs text-[#424844] mt-0.5">Every vendor passes GST/PAN/Aadhaar KYC verification before storefront publishing.</p>
                        </div>
                    </div>
                    <div className="artisanal-card rounded-lg p-4 flex items-start gap-3.5">
                        <Award className="w-5 h-5 text-[#765438] shrink-0 mt-0.5" />
                        <div>
                            <div className="text-xs font-semibold text-[#1B1C1C] uppercase tracking-wider">Curated Provenance</div>
                            <p className="text-xs text-[#424844] mt-0.5">Super Admin approval workflow protects authentic craft photography and pricing standards.</p>
                        </div>
                    </div>
                    <div className="artisanal-card rounded-lg p-4 flex items-start gap-3.5">
                        <Store className="w-5 h-5 text-[#10271D] shrink-0 mt-0.5" />
                        <div>
                            <div className="text-xs font-semibold text-[#1B1C1C] uppercase tracking-wider">Unified Portal Access</div>
                            <p className="text-xs text-[#424844] mt-0.5">Track orders, manage independent atelier storefronts, or administer the marketplace from one sign-in.</p>
                        </div>
                    </div>
                </div>
            </div>

            {/* Right Clean Sign-In Card */}
            <div className="lg:col-span-6 flex justify-center">
                <div className="artisanal-card rounded-lg p-8 sm:p-10 w-full max-w-md space-y-6">
                    <div className="text-center space-y-2 border-b border-[#F0EDED] pb-5">
                        <img src={platform?.brand_logo_url || '/images/riyansh-logo.png'} alt={platform?.marketplace_name || 'RIYANSH LIVING'} className="h-12 mx-auto object-contain" />
                        <h2 className="font-serif text-2xl font-semibold text-[#1B1C1C]">Portal Sign In</h2>
                        <p className="text-xs text-[#424844]">Customer, Artisan Vendor &amp; Admin Access</p>
                    </div>

                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                Email or Phone Number
                            </label>
                            <input
                                type="text"
                                required
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]"
                                placeholder="you@example.com or 10-digit mobile"
                            />
                        </div>
                        <div>
                            <div className="flex items-center justify-between mb-1.5">
                                <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844]">
                                    Password
                                </label>
                                <Link to="/forgot-password" className="text-[11px] font-semibold text-[#765438] hover:text-[#10271D] underline underline-offset-4">
                                    Forgot Password?
                                </Link>
                            </div>
                            <div className="relative">
                                <input
                                    type={showPwd ? 'text' : 'password'}
                                    required
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] pl-4 pr-10 py-2.5 text-sm focus:outline-none focus:border-[#263D32]"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPwd((v) => !v)}
                                    aria-label="Toggle password visibility"
                                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#727974] hover:text-[#10271D]"
                                >
                                    {showPwd ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                </button>
                            </div>
                        </div>
                        <button
                            type="submit"
                            disabled={busy}
                            className="w-full rounded bg-[#10271D] text-white py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] disabled:opacity-60 transition"
                        >
                            {busy ? 'Signing in...' : 'Verify & Enter Portal →'}
                        </button>
                    </form>

                    <div className="text-center text-xs text-[#424844] space-y-2 pt-3 border-t border-[#F0EDED]">
                        <div>
                            New shopper? <Link to="/register/customer" className="text-[#10271D] font-semibold underline underline-offset-4">Create Patron Account</Link>
                        </div>
                        <div>
                            Artisan seller? <Link to="/register/vendor" className="text-[#765438] font-semibold underline underline-offset-4">Register Vendor Atelier</Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

function getMaxAdultDob() {
    const now = new Date();
    const adult = new Date(now.getFullYear() - 18, now.getMonth(), now.getDate());
    const y = adult.getFullYear();
    const m = String(adult.getMonth() + 1).padStart(2, '0');
    const d = String(adult.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export function CustomerRegisterPage() {
    useEffect(() => {
        applySeoMeta({
            title: 'Create Customer Account — RIYANSH LIVING',
            description: 'Create your free 18+ RIYANSH LIVING account with Email OTP verification to track artisan orders, save wishlist crafts, and shop handcrafted decor.',
            keywords: 'customer signup, email otp verification, create account, handmade home decor India, Riyansh Living',
            canonicalPath: '/register/customer',
            noindex: true,
        });
    }, []);
    const { refreshMe, notify } = useAuth();
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const maxAdultDob = getMaxAdultDob();
    const [step, setStep] = useState(1);
    const [form, setForm] = useState({
        name: '', email: '', phone: '', date_of_birth: '', password: '', password_confirmation: '', address_line_1: '', address_line_2: '', city: '', state: '', pincode: '',
    });
    const [emailOtp, setEmailOtp] = useState('');
    const [devHint, setDevHint] = useState('');
    const [cooldown, triggerCooldown] = useOtpCooldown(0);
    const [showPwd, setShowPwd] = useState(false);
    const [busy, setBusy] = useState(false);

    const validateCustomerForm = () => {
        if (form.name.trim().length < 2) {
            notify('Please enter your full name.', 'error');
            return false;
        }
        if (!form.email.trim().includes('@')) {
            notify('Please enter a valid email address.', 'error');
            return false;
        }
        if (!form.date_of_birth || form.date_of_birth > maxAdultDob) {
            notify('You must be at least 18 years old to create an account.', 'error');
            return false;
        }
        if (!/^[6-9]\d{9}$/.test(form.phone.trim())) {
            notify('Enter a valid 10-digit Indian mobile number.', 'error');
            return false;
        }
        if (form.pincode.trim() && !/^[1-9]\d{5}$/.test(form.pincode.trim())) {
            notify('PIN code must be a valid 6-digit Indian postal code.', 'error');
            return false;
        }
        if (form.password.length < 8) {
            notify('Password must be at least 8 characters.', 'error');
            return false;
        }
        if (form.password !== form.password_confirmation) {
            notify('Password and Confirm Password do not match.', 'error');
            return false;
        }
        return true;
    };

    const sendOtp = async (e) => {
        if (e) e.preventDefault();
        if (!validateCustomerForm()) return;
        setBusy(true);
        try {
            const { data } = await api.post('/auth/signup/send-otp', {
                email: form.email.trim(),
                phone: form.phone.trim(),
                name: form.name.trim(),
                purpose: 'customer_signup',
            });
            setEmailOtp('');
            setDevHint(data.dev_otp || '');
            setStep(2);
            triggerCooldown();
            notify(data.message || '6-digit Email OTP sent to your email!');
        } catch (err) {
            const errs = err.response?.data?.errors;
            const firstErr = errs ? Object.values(errs).flat()[0] : null;
            notify(firstErr || err.response?.data?.message || 'Unable to send Email OTP', 'error');
        } finally {
            setBusy(false);
        }
    };

    const verifyAndRegister = async (e) => {
        e.preventDefault();
        if (emailOtp.trim().length < 6) {
            notify('Please enter the 6-digit Email OTP sent to your email.', 'error');
            return;
        }
        setBusy(true);
        try {
            const { data } = await api.post('/auth/register/customer', {
                ...form,
                email: form.email.trim(),
                phone: form.phone.trim(),
                email_otp: emailOtp.trim(),
                accept_terms: true,
            });
            localStorage.setItem('rl_token', data.token);
            await refreshMe();
            notify(data.message || 'Email verified! Customer account created cleanly.');
            const nextPath = searchParams.get('redirect');
            navigate(nextPath && nextPath.startsWith('/') ? nextPath : '/marketplace');
        } catch (err) {
            const errs = err.response?.data?.errors;
            const firstErr = errs ? Object.values(errs).flat()[0] : null;
            notify(firstErr || err.response?.data?.message || 'Registration failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="max-w-xl mx-auto px-4 py-12">
            <div className="artisanal-card rounded-lg p-8 space-y-5">
                <div className="flex rounded-lg border border-[#E9DFD0] bg-[#F6F3F2] p-1 text-xs font-semibold">
                    <span className="flex-1 text-center py-2 rounded bg-[#10271D] text-white">Customer Sign Up</span>
                    <Link to="/register/vendor" className="flex-1 text-center py-2 rounded text-[#765438] hover:text-[#10271D]">
                        Vendor Atelier Sign Up →
                    </Link>
                </div>

                <div className="text-center space-y-1">
                    <div className="text-[11px] uppercase tracking-[0.12em] font-semibold text-[#765438]">Patron Registry • Step {step} of 2</div>
                    <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">Create Customer Account</h1>
                </div>

                <div className="rounded-xl bg-[#FCF9F8] border border-[#E9DFD0] p-4 space-y-2 text-xs text-[#424844]">
                    <div className="flex items-center justify-between gap-2">
                        <span className="font-semibold text-[#10271D] uppercase tracking-wider text-[10px]">
                            Customer Registration Process (Email OTP Verified)
                        </span>
                        <Link to="/pages/how-it-works" className="text-[11px] font-semibold text-[#765438] underline">
                            Full Guide →
                        </Link>
                    </div>
                    <ol className="list-decimal pl-4 space-y-1">
                        <li>Enter your Name, Email, 10-digit Mobile &amp; <strong>18+ Date of Birth</strong> (plus optional delivery state, city &amp; PIN).</li>
                        <li>Verify your email address with a <strong>6-digit Email OTP</strong> to activate your account securely.</li>
                        <li>Shop crafts priced strictly <strong>≤ MRP</strong> with <strong>Free (₹0.00) Checkout Shipping</strong> &amp; track orders live.</li>
                    </ol>
                </div>

                {step === 1 ? (
                    <form onSubmit={sendOtp} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="sm:col-span-2">
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Full Name *</label>
                            <input required minLength={2} placeholder="e.g. Ananya Sharma" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Email Address *</label>
                            <input required type="email" placeholder="you@example.com" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Mobile Number *</label>
                            <input required maxLength={10} placeholder="10-digit mobile number" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value.replace(/\D/g, '') })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Date of Birth (18+ Only) *</label>
                            <input required type="date" max={maxAdultDob} value={form.date_of_birth} onChange={(e) => setForm({ ...form, date_of_birth: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">PIN Code (Optional)</label>
                            <input maxLength={6} placeholder="6-digit Indian PIN code" value={form.pincode} onChange={(e) => setForm({ ...form, pincode: e.target.value.replace(/\D/g, '') })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm font-mono focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <AddressLinesInput
                            required={false}
                            showLabels
                            line1Value={form.address_line_1}
                            line2Value={form.address_line_2 || ''}
                            onChange={({ address_line_1, address_line_2 }) => setForm({ ...form, address_line_1, address_line_2 })}
                            inputClassName="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]"
                            containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4"
                        />
                        <IndiaStateCitySelect
                            stateValue={form.state}
                            cityValue={form.city}
                            onBothChange={(st, ct) => setForm({ ...form, state: st, city: ct })}
                            onStateChange={(st) => setForm({ ...form, state: st })}
                            onCityChange={(ct) => setForm({ ...form, city: ct })}
                            containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4"
                        />
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Password (min 8 chars) *</label>
                            <div className="relative">
                                <input required minLength={8} type={showPwd ? 'text' : 'password'} placeholder="Create password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] pl-4 pr-10 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                                <button type="button" onClick={() => setShowPwd((v) => !v)} aria-label="Show password" className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#727974]">
                                    {showPwd ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                </button>
                            </div>
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Confirm Password *</label>
                            <input required minLength={8} type={showPwd ? 'text' : 'password'} placeholder="Re-enter password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <button type="submit" disabled={busy} className="sm:col-span-2 rounded bg-[#10271D] text-white py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32]">
                            {busy ? 'Sending Email OTP...' : 'Continue & Send Email OTP →'}
                        </button>
                    </form>
                ) : (
                    <form onSubmit={verifyAndRegister}>
                        <EmailOtpStepBox
                            emailLabel="Customer Signup"
                            email={form.email.trim()}
                            otp={emailOtp}
                            onOtpChange={setEmailOtp}
                            devHint={devHint}
                            cooldown={cooldown}
                            busy={busy}
                            onResend={() => sendOtp()}
                            onBack={() => setStep(1)}
                            submitLabel="Verify Email OTP & Sign Up →"
                        />
                    </form>
                )}

                <div className="text-center text-xs text-[#424844] pt-2 border-t border-[#F0EDED]">
                    Already registered? <Link to="/login" className="text-[#10271D] font-semibold underline">Sign In to Account</Link>
                </div>
            </div>
        </div>
    );
}

export function VendorRegisterPage() {
    useEffect(() => {
        applySeoMeta({
            title: 'Open Your Digital Craft Studio (Vendor Registration) — RIYANSH LIVING',
            description: 'Register your Indian craft studio or artisan workshop on RIYANSH LIVING with Email OTP verification and sell handmade woodwork & macrame pan-India.',
            keywords: 'vendor registration, email otp verification, sell handicrafts online, artisan seller onboarding, Riyansh Living',
            canonicalPath: '/register/vendor',
            noindex: true,
        });
    }, []);
    const { refreshMe, notify, platform } = useAuth();
    const navigate = useNavigate();
    const maxAdultDob = getMaxAdultDob();
    const maxWeightKg = Math.max(0.5, Number(platform?.max_vendor_product_weight_kg ?? 6));
    const fixedReturnDeduction = Number(platform?.return_fixed_payout_deduction ?? 157);
    const stdShippingFee = Number(platform?.standard_shipping_fee ?? 70);
    const [step, setStep] = useState(1);
    const [form, setForm] = useState({
        full_name: '',
        business_name: '',
        email: '',
        mobile_number: '',
        date_of_birth: '',
        password: '',
        password_confirmation: '',
        business_address: '',
        city: '',
        state: '',
        pincode: '',
        business_type: 'Proprietorship',
        gstin: '',
        pan_number: '',
        kyc_document_type: 'PAN Card',
    });
    const [files, setFiles] = useState({ profile_image: null, business_logo: null, kyc_document: null });
    const [acceptedTerms, setAcceptedTerms] = useState(false);
    const [emailOtp, setEmailOtp] = useState('');
    const [devHint, setDevHint] = useState('');
    const [cooldown, triggerCooldown] = useOtpCooldown(0);
    const [busy, setBusy] = useState(false);

    const validateVendorForm = () => {
        if (form.full_name.trim().length < 2 || form.business_name.trim().length < 2) {
            notify('Full name and Business / Atelier name are required.', 'error');
            return false;
        }
        if (!form.email.trim().includes('@')) {
            notify('Enter a valid business email address.', 'error');
            return false;
        }
        if (!form.date_of_birth || form.date_of_birth > maxAdultDob) {
            notify('You must be at least 18 years old to register as a vendor.', 'error');
            return false;
        }
        if (!/^[6-9]\d{9}$/.test(form.mobile_number.trim())) {
            notify('Enter a valid 10-digit Indian mobile number.', 'error');
            return false;
        }
        if (!/^[1-9]\d{5}$/.test(form.pincode.trim())) {
            notify('Enter a valid 6-digit Indian workshop PIN code.', 'error');
            return false;
        }
        if (form.password.length < 8) {
            notify('Password must be at least 8 characters.', 'error');
            return false;
        }
        if (form.password !== form.password_confirmation) {
            notify('Password and Confirm Password do not match.', 'error');
            return false;
        }
        if (form.gstin.trim() && form.gstin.trim().length !== 15) {
            notify('GSTIN must be 15 characters when provided.', 'error');
            return false;
        }
        if (form.pan_number.trim() && !/^[A-Z]{5}\d{4}[A-Z]$/i.test(form.pan_number.trim())) {
            notify('PAN Number must match standard 10-character format (e.g. ABCDE1234F).', 'error');
            return false;
        }
        if (!acceptedTerms) {
            notify('Please accept Terms & Conditions and Privacy Policy to register.', 'error');
            return false;
        }
        return true;
    };

    const sendOtp = async (e) => {
        if (e) e.preventDefault();
        if (!validateVendorForm()) return;
        setBusy(true);
        try {
            const { data } = await api.post('/auth/signup/send-otp', {
                email: form.email.trim(),
                phone: form.mobile_number.trim(),
                name: form.full_name.trim(),
                purpose: 'vendor_signup',
            });
            setEmailOtp('');
            setDevHint(data.dev_otp || '');
            setStep(2);
            triggerCooldown();
            notify(data.message || '6-digit Email OTP sent to your business email!');
        } catch (err) {
            const errs = err.response?.data?.errors;
            const firstErr = errs ? Object.values(errs).flat()[0] : null;
            notify(firstErr || err.response?.data?.message || 'Unable to send Business Email OTP', 'error');
        } finally {
            setBusy(false);
        }
    };

    const verifyAndSubmit = async (e) => {
        e.preventDefault();
        if (emailOtp.trim().length < 6) {
            notify('Enter the 6-digit Email OTP sent to your business email.', 'error');
            return;
        }
        setBusy(true);
        const leadRef = new URLSearchParams(window.location.search).get('lead_ref') || '';
        const fd = new FormData();
        Object.entries(form).forEach(([k, v]) => {
            if (v !== '') fd.append(k, v);
        });
        if (leadRef.trim()) fd.append('lead_ref', leadRef.trim());
        fd.append('email_otp', emailOtp.trim());
        fd.append('accept_terms', acceptedTerms ? '1' : '');
        if (files.profile_image) fd.append('profile_image', files.profile_image);
        if (files.business_logo) fd.append('business_logo', files.business_logo);
        if (files.kyc_document) fd.append('kyc_document', files.kyc_document);

        try {
            const { data } = await api.post('/auth/register/vendor', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            localStorage.setItem('rl_token', data.token);
            await refreshMe();
            notify('Business email verified & vendor application submitted for Super Admin KYC review.');
            navigate('/vendor/dashboard');
        } catch (err) {
            const errs = err.response?.data?.errors;
            const firstErr = errs ? Object.values(errs).flat()[0] : null;
            notify(firstErr || err.response?.data?.message || 'Vendor registration failed', 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="max-w-3xl mx-auto px-4 py-12">
            <div className="artisanal-card rounded-lg p-8 space-y-6">
                <div className="flex rounded-lg border border-[#E9DFD0] bg-[#F6F3F2] p-1 text-xs font-semibold max-w-md">
                    <Link to="/register/customer" className="flex-1 text-center py-2 rounded text-[#424844] hover:text-[#10271D]">
                        Customer Sign Up
                    </Link>
                    <span className="flex-1 text-center py-2 rounded bg-[#765438] text-white">Vendor Atelier Sign Up</span>
                </div>
                <div className="border-b border-[#F0EDED] pb-4 space-y-3">
                    <div>
                        <p className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">Partner With RIYANSH LIVING • Step {step} of 2</p>
                        <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C] mt-1">Vendor Atelier Registration</h1>
                        <p className="text-xs sm:text-sm text-[#424844] mt-1">
                            Submit your workshop details, verify your business email with a 6-digit OTP, and upload KYC proof with <strong>₹0 monthly subscription</strong>.
                        </p>
                    </div>
                    <div className="rounded-xl bg-[#FCF9F8] border border-[#E9DFD0] p-4 space-y-2 text-xs text-[#424844]">
                        <div className="flex items-center justify-between gap-2">
                            <span className="font-semibold text-[#10271D] uppercase tracking-wider text-[10px]">
                                Vendor Registration &amp; Payout Process
                            </span>
                            <Link to="/pages/how-it-works" className="text-[11px] font-semibold text-[#765438] underline">
                                Read Full Seller Rules →
                            </Link>
                        </div>
                        <ol className="list-decimal pl-4 space-y-1">
                            <li><strong>Submit Form &amp; KYC:</strong> Complete 18+ owner details, workshop PIN, optional GSTIN/PAN, and upload PAN/GST/Aadhaar proof.</li>
                            <li><strong>Email OTP Verification:</strong> Confirm your business email via a 6-digit OTP; once Super Admin approves KYC, your storefront activates free of monthly fees.</li>
                            <li><strong>Add Products (Max {maxWeightKg} kg):</strong> Enter MRP &amp; Platform Sale Price (&lt; MRP); commission &amp; ₹{stdShippingFee} base shipping are deducted cleanly to show your net Bank Transfer Amount.</li>
                            <li><strong>Dispatch &amp; Settlement:</strong> Accept orders, mark Ready to Pick &amp; print 4×6 labels. Post-dispatch customer returns deduct a fixed <strong>₹{fixedReturnDeduction}</strong> from settlement.</li>
                        </ol>
                    </div>
                </div>

                {step === 1 ? (
                    <form onSubmit={sendOtp} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Full Name *</label>
                            <input required minLength={2} placeholder="Artisan / Owner Name" value={form.full_name} onChange={(e) => setForm({ ...form, full_name: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Business / Atelier Name *</label>
                            <input required minLength={2} placeholder="e.g. Jaipur Craft Loom" value={form.business_name} onChange={(e) => setForm({ ...form, business_name: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Business Email *</label>
                            <input required type="email" placeholder="studio@example.com" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Mobile Number *</label>
                            <input required maxLength={10} placeholder="10-digit mobile number" value={form.mobile_number} onChange={(e) => setForm({ ...form, mobile_number: e.target.value.replace(/\D/g, '') })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Date of Birth (18+ Only) *</label>
                            <input required type="date" max={maxAdultDob} value={form.date_of_birth} onChange={(e) => setForm({ ...form, date_of_birth: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Business Type *</label>
                            <select value={form.business_type} onChange={(e) => setForm({ ...form, business_type: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]">
                                <option value="Individual Artisan">Individual Artisan</option>
                                <option value="Proprietorship">Proprietorship</option>
                                <option value="Partnership">Partnership</option>
                                <option value="Private Limited">Private Limited / LLP</option>
                            </select>
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Password (min 8 chars) *</label>
                            <input required minLength={8} type="password" placeholder="Create password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Confirm Password *</label>
                            <input required minLength={8} type="password" placeholder="Re-enter password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div className="sm:col-span-2">
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Workshop PIN Code *</label>
                            <input required maxLength={6} placeholder="6-digit PIN code" value={form.pincode} onChange={(e) => setForm({ ...form, pincode: e.target.value.replace(/\D/g, '') })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm font-mono focus:outline-none focus:border-[#263D32]" />
                        </div>

                        <div className="sm:col-span-2">
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">Business Address *</label>
                            <input required placeholder="Workshop / Studio Full Address" value={form.business_address} onChange={(e) => setForm({ ...form, business_address: e.target.value })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <IndiaStateCitySelect
                            required
                            stateValue={form.state}
                            cityValue={form.city}
                            onBothChange={(st, ct) => setForm({ ...form, state: st, city: ct })}
                            onStateChange={(st) => setForm({ ...form, state: st })}
                            onCityChange={(ct) => setForm({ ...form, city: ct })}
                            containerClassName="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4"
                        />

                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">GSTIN (Optional)</label>
                            <input maxLength={15} placeholder="15-character GSTIN" value={form.gstin} onChange={(e) => setForm({ ...form, gstin: e.target.value.toUpperCase() })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm font-mono focus:outline-none focus:border-[#263D32]" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">PAN Number (Optional)</label>
                            <input maxLength={10} placeholder="ABCDE1234F" value={form.pan_number} onChange={(e) => setForm({ ...form, pan_number: e.target.value.toUpperCase() })} className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm font-mono focus:outline-none focus:border-[#263D32]" />
                        </div>

                        <div>
                            <label className="block text-[11px] uppercase tracking-wider font-semibold text-[#424844] mb-1">Profile Image</label>
                            <input type="file" accept="image/*" onChange={(e) => setFiles({ ...files, profile_image: e.target.files[0] })} className="text-xs w-full" />
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-wider font-semibold text-[#424844] mb-1">Business Logo</label>
                            <input type="file" accept="image/*" onChange={(e) => setFiles({ ...files, business_logo: e.target.files[0] })} className="text-xs w-full" />
                        </div>
                        <div className="sm:col-span-2">
                            <label className="block text-[11px] uppercase tracking-wider font-semibold text-[#424844] mb-1">KYC Proof (PAN / GST / Aadhaar PDF or Image)</label>
                            <input type="file" accept=".pdf,image/*" onChange={(e) => setFiles({ ...files, kyc_document: e.target.files[0] })} className="text-xs w-full" />
                        </div>

                        <label className="sm:col-span-2 flex items-start gap-2 text-xs text-[#424844]">
                            <input type="checkbox" checked={acceptedTerms} onChange={(e) => setAcceptedTerms(e.target.checked)} className="mt-0.5 accent-[#10271D]" />
                            <span>
                                I confirm that I am <strong>18+ years old</strong> and agree to the <Link to="/pages/privacy-policy" className="underline text-[#10271D]">DPDP Privacy Policy</Link> and{' '}
                                <Link to="/pages/grievance-compliance" className="underline text-[#10271D]">Marketplace Guidelines</Link>.
                            </span>
                        </label>

                        <button type="submit" disabled={busy} className="sm:col-span-2 rounded bg-[#10271D] text-white py-3.5 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] transition">
                            {busy ? 'Sending Business Email OTP...' : 'Continue & Verify Business Email →'}
                        </button>
                    </form>
                ) : (
                    <form onSubmit={verifyAndSubmit}>
                        <EmailOtpStepBox
                            emailLabel="Business Email"
                            email={form.email.trim()}
                            otp={emailOtp}
                            onOtpChange={setEmailOtp}
                            devHint={devHint}
                            cooldown={cooldown}
                            busy={busy}
                            onResend={() => sendOtp()}
                            onBack={() => setStep(1)}
                            submitLabel="Verify Email OTP & Submit Atelier Registration →"
                        />
                    </form>
                )}
            </div>
        </div>
    );
}

export function ForgotPasswordPage() {
    useEffect(() => {
        applySeoMeta({
            title: 'Reset Password — RIYANSH LIVING',
            description: 'Recover and reset access to your RIYANSH LIVING customer or vendor studio account via 6-digit Email OTP.',
            keywords: 'forgot password, email otp reset password, account recovery, Riyansh Living',
            canonicalPath: '/forgot-password',
            noindex: true,
        });
    }, []);
    const { notify } = useAuth();
    const navigate = useNavigate();
    const [step, setStep] = useState(1);
    const [identifier, setIdentifier] = useState('');
    const [token, setToken] = useState('');
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [showPwd, setShowPwd] = useState(false);
    const [devHint, setDevHint] = useState('');
    const [expiresInMinutes, setExpiresInMinutes] = useState(30);
    const [cooldown, triggerCooldown] = useOtpCooldown(0);
    const [busy, setBusy] = useState(false);

    const requestCode = async (e) => {
        if (e) e.preventDefault();
        setBusy(true);
        try {
            const { data } = await api.post('/auth/forgot-password', { identifier: identifier.trim() });
            notify(data.message || '6-digit Email OTP sent to your registered email address!');
            setToken('');
            setDevHint(data.dev_reset_code || '');
            setExpiresInMinutes(data.expires_in_minutes ?? 30);
            setStep(2);
            triggerCooldown();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to process reset request.', 'error');
        } finally {
            setBusy(false);
        }
    };

    const verifyOtp = async (e) => {
        e.preventDefault();
        if (token.trim().length < 6) {
            notify('Please enter the 6-digit Email OTP.', 'error');
            return;
        }
        setBusy(true);
        try {
            const { data } = await api.post('/auth/forgot-password/verify-otp', {
                identifier: identifier.trim(),
                token: token.trim(),
            });
            notify(data.message || 'Email OTP verified!');
            setStep(3);
        } catch (err) {
            notify(err.response?.data?.message || 'Invalid or expired Email OTP.', 'error');
        } finally {
            setBusy(false);
        }
    };

    const submitReset = async (e) => {
        e.preventDefault();
        if (password.length < 8) {
            notify('Password must be at least 8 characters.', 'error');
            return;
        }
        if (password !== passwordConfirmation) {
            notify('Passwords do not match.', 'error');
            return;
        }
        setBusy(true);
        try {
            const { data } = await api.post('/auth/reset-password', {
                identifier: identifier.trim(),
                token: token.trim(),
                password,
                password_confirmation: passwordConfirmation,
            });
            notify(data.message || 'Password updated cleanly!');
            navigate('/login');
        } catch (err) {
            notify(err.response?.data?.message || 'Could not reset password.', 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="max-w-lg mx-auto px-4 py-12">
            <div className="artisanal-card rounded-lg p-7 sm:p-10 space-y-6">
                <div className="border-b border-[#F0EDED] pb-4 text-center space-y-1.5">
                    <div className="text-[11px] uppercase tracking-[0.14em] text-[#765438] font-semibold">
                        Account Recovery • Step {step} of 3
                    </div>
                    <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">Reset Your Password</h1>
                    <p className="text-xs text-[#424844]">
                        {step === 1
                            ? 'Enter your registered email or mobile number to receive a 6-digit Email OTP.'
                            : step === 2
                                ? 'Verify the 6-digit Email OTP sent to your registered email address.'
                                : 'Email OTP verified! Set your strong new password below.'}
                    </p>
                </div>

                {step === 1 && (
                    <form onSubmit={requestCode} className="space-y-4">
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                Registered Email or Mobile *
                            </label>
                            <input
                                type="text"
                                required
                                value={identifier}
                                onChange={(e) => setIdentifier(e.target.value)}
                                placeholder="you@example.com or 10-digit phone"
                                className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm focus:outline-none focus:border-[#263D32]"
                            />
                        </div>
                        <button
                            type="submit"
                            disabled={busy}
                            className="w-full rounded bg-[#10271D] text-white py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] disabled:opacity-60 transition"
                        >
                            {busy ? 'Sending Email OTP...' : 'Send 6-Digit Email OTP →'}
                        </button>
                    </form>
                )}

                {step === 2 && (
                    <form onSubmit={verifyOtp}>
                        <EmailOtpStepBox
                            expiresInMinutes={expiresInMinutes}
                            otp={token}
                            onOtpChange={setToken}
                            devHint={devHint}
                            cooldown={cooldown}
                            busy={busy}
                            onResend={() => requestCode()}
                            onBack={() => setStep(1)}
                            backLabel="Change Account"
                            submitLabel="Verify Email OTP →"
                        />
                    </form>
                )}

                {step === 3 && (
                    <form onSubmit={submitReset} className="space-y-4">
                        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900 flex items-center gap-2 font-semibold">
                            <CheckCircle2 className="w-4 h-4 text-emerald-700 shrink-0" />
                            <span>Email OTP Verified for {identifier.trim()}</span>
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                New Password (Min 8 chars) *
                            </label>
                            <div className="relative">
                                <input
                                    type={showPwd ? 'text' : 'password'}
                                    required
                                    minLength={8}
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] pl-4 pr-10 py-2.5 text-sm"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPwd((v) => !v)}
                                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#727974]"
                                    aria-label="Toggle password visibility"
                                >
                                    {showPwd ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                </button>
                            </div>
                        </div>
                        <div>
                            <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1.5">
                                Confirm New Password *
                            </label>
                            <input
                                type={showPwd ? 'text' : 'password'}
                                required
                                minLength={8}
                                value={passwordConfirmation}
                                onChange={(e) => setPasswordConfirmation(e.target.value)}
                                className="w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm"
                            />
                        </div>
                        <button
                            type="submit"
                            disabled={busy}
                            className="w-full rounded bg-[#10271D] text-white py-3 text-xs font-semibold uppercase tracking-[0.08em] hover:bg-[#263D32] disabled:opacity-60"
                        >
                            {busy ? 'Updating...' : 'Reset Password →'}
                        </button>
                        <button
                            type="button"
                            onClick={requestCode}
                            disabled={busy || cooldown > 0}
                            className="text-xs font-semibold text-[#765438] underline disabled:opacity-50"
                        >
                            {cooldown > 0 ? `Resend OTP in ${cooldown}s` : 'Send a new email code'}
                        </button>
                    </form>
                )}

                <div className="text-center text-xs text-[#424844] pt-3 border-t border-[#F0EDED]">
                    Remember your password? <Link to="/login" className="text-[#10271D] font-semibold underline underline-offset-4">Back to Sign In</Link>
                </div>
            </div>
        </div>
    );
}
