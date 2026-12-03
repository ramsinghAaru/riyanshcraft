<?php

namespace App\Support;

class MarketplaceCmsDefaults
{
    /**
     * Canonical CMS pages, banners, announcements, and FAQs used by both
     * PlatformSeeder and idempotent production migrations.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function cmsBlocks(): array
    {
        return [
            [
                'slug' => 'home-hero-primary',
                'block_type' => 'banner',
                'title' => 'Curated Luxury for Mindful Modern Living',
                'subtitle' => 'HOME DECOR • ARTISAN CRAFTS • MULTI-CATEGORY MARKETPLACE',
                'content' => 'Discover independent Indian sellers & craft ateliers creating heirloom woodcraft, hammered brassware, ceramic vessels, cotton macrame, handloom textiles, and premium home gifting.',
                'cta_label' => 'Explore Collection',
                'cta_url' => '/marketplace',
                'placement' => 'home_hero',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'top-announcement-bar',
                'block_type' => 'announcement',
                'title' => 'HOME DECOR • ARTISAN CRAFTS • PREMIUM LIFESTYLE — MULTI-CATEGORY MARKETPLACE',
                'content' => 'Shop curated multi-category creations directly from Riyansh Craft Studio & verified Indian sellers at riyanshliving.in.',
                'placement' => 'top_bar',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'about-us',
                'block_type' => 'page',
                'title' => 'About RIYANSH LIVING',
                'subtitle' => 'Curated Indian Artisans • riyanshliving.in',
                'content' => <<<'TEXT'
RIYANSH LIVING (https://riyanshliving.in) is a curated Indian multi-vendor craft marketplace connecting independent artisan ateliers directly with mindful homes.

Operated by RIYANSH TECH SOLUTIONS (Riyansh Craft Studio) from 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh (Support Desk: /help-desk), our marketplace is built on complete transparency for both patrons and craft studios:

• Multi-Category Premium Curation: Solid seasoned timber, 4mm cotton macrame, hammered brassware, ceramics, woven textiles, festive gifting, and expanding boutique lifestyle categories crafted across India (Country of Origin displayed on every listing).
• Transparent All-Inclusive Customer Pricing: Shipping allocation and marketplace platform commission are cleanly built into the website sale price (strictly within Regular MRP), so checkout always shows Free Shipping (₹0.00).
• Zero-Subscription Vendor Empowerment: Verified makers join with ₹0 monthly subscription fees, manage individual or category bulk listings (up to 6 kg per parcel), print 4×6 courier labels, and receive direct Bank Transfer settlements on delivery.
• Multi-Layer Security & Legal Compliance: Protected under India's DPDP Act 2023, Consumer Protection (E-Commerce) Rules 2020, tiered request rate limiting, and encrypted PCI-DSS online payment processing.
TEXT,
                'meta_title' => 'About RIYANSH LIVING — Authentic Handmade Indian Marketplace',
                'meta_description' => 'Learn how RIYANSH LIVING (riyanshliving.in), operated by RIYANSH TECH SOLUTIONS in Indore, empowers verified Indian craft ateliers and patrons.',
                'cta_label' => 'See How RIYANSH LIVING Works',
                'cta_url' => '/pages/how-it-works',
                'placement' => 'footer',
                'sort_order' => 1,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'how-it-works',
                'block_type' => 'page',
                'title' => 'How It Works & Registration Guide',
                'subtitle' => 'Complete Customer & Vendor Journey on riyanshliving.in',
                'content' => <<<'TEXT'
Welcome to RIYANSH LIVING (https://riyanshliving.in). Here is the complete step-by-step guide to how shopping, selling, registration, pricing, shipping, returns, and payouts work on our marketplace.

1. CUSTOMER REGISTRATION PROCESS (/register/customer)
• Step 1 — Account & Eligibility Check: Enter your Full Name, Email, 10-digit Indian mobile number, and Date of Birth (minimum 18 years required by law), plus optional delivery address/PIN code.
• Step 2 — Referral Bonus & Consent: Enter a friend's referral code (optional) to receive an instant ₹100 Store Wallet bonus for both of you upon signup, accept our Terms & Conditions and DPDP Privacy Policy, and verify your password (minimum 8 characters).
• Step 3 — Shop & Save at Checkout: Enjoy all-inclusive website prices (always at or below MRP) with Free Checkout Shipping (₹0.00), automatic Online Payment Prepaid Discounts (UPI / Cards / NetBanking), promotional coupons, and instant Store Wallet redemption.
• Step 4 — Track Orders & 7-Day Returns: Each workshop dispatches your parcel in tracked 6-step stages (Order Placed -> Accepted by Seller -> Ready to Pick -> Handed to Courier -> In Transit -> Delivered) visible inside My Account (/account) and Order Tracker (/track-order), alongside downloadable GST Tax Invoices and 7-day replacement requests.

2. VENDOR REGISTRATION PROCESS (/register/vendor)
• Step 1 — Atelier Application & KYC: Fill in Owner Name, Business/Atelier Name, Business Email, 10-digit mobile number, 18+ Date of Birth, Business Type (Individual Artisan / Proprietorship / Partnership / Private Limited), full workshop address & 6-digit PIN code, optional GSTIN/PAN, and upload KYC proof (PAN / GST / Aadhaar PDF or Image) along with profile photo & studio logo.
• Step 2 — Instant Onboarding (No Email OTP Required): Accept Seller Terms & DPDP Policy and submit — your vendor account activates immediately without any email OTP while Super Admin reviews your KYC, with ₹0 monthly subscription fee.
• Step 3 — Catalogue Upload (Max 6 kg Limit): Once approved, publish single listings or category bulk uploads with auto-filled SEO titles/descriptions/keywords. Each craft product must weigh 6 kg (6,000 g) or less.
• Step 4 — Smart Pricing & Bank Transfer View: You enter Regular MRP and your desired Selling Price. The platform automatically calculates Website Sale Price = Selling Price + Shipping Allocation (₹70 base) + Admin Commission and guarantees it never exceeds MRP. Your Vendor Studio cleanly displays your Selling Price and your net Bank Transfer Amount.
• Step 5 — Order Dispatch & Return Settlement: Accept new orders, pack securely, mark "Ready to Pick", and download 4×6 shipping labels PDF. Delivered orders settle your Bank Transfer Amount. If a customer returns an order after dispatch, a fixed ₹157 return logistics deduction is recorded transparently against your payout ledger.

3. SECURITY & FAIR USAGE ACROSS EVERY PORTAL
Every Customer, Vendor, Guest, and Admin interaction on riyanshliving.in is protected by role-scoped authentication tokens, encrypted password hashing, brute-force login & OTP lockouts, and tiered API rate limiting ("limit of hit") to safeguard accounts and prevent automated abuse.
TEXT,
                'meta_title' => 'How It Works & Vendor / Customer Registration Process — RIYANSH LIVING',
                'meta_description' => 'Step-by-step guide to customer signup, vendor KYC registration, all-inclusive free shipping pricing, 6 kg product limit, payouts, and 7-day returns on riyanshliving.in.',
                'cta_label' => 'Start Customer or Vendor Signup',
                'cta_url' => '/register/vendor',
                'placement' => 'footer',
                'sort_order' => 2,
                'is_active' => true,
                'show_in_header' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'shipping-returns',
                'block_type' => 'page',
                'title' => 'Shipping, Cancellation & Replacement Policy',
                'subtitle' => 'Free ₹0 Checkout Shipping • 6 kg Standard • 7-Day Returns',
                'content' => <<<'TEXT'
RIYANSH LIVING (https://riyanshliving.in) maintains clear, predictable shipping and return rules across all verified independent Indian workshops:

1. FREE CHECKOUT SHIPPING (₹0.00) & ALL-INCLUSIVE PRICING
• Standard shipping allocation (₹70 base) and platform charges are built directly into the displayed Website Sale Price, never exceeding Regular MRP.
• Customers pay ₹0.00 extra for shipping at checkout across India (no hidden delivery add-ons or third-party courier upsells).

2. PARCEL WEIGHT LIMIT (6 KG CAP) & DISPATCH TIMELINE
• All vendor catalog products are capped at a maximum package weight of 6 kg (6,000 g) to preserve safe handmade wood and 4mm cotton macrame packaging across national logistics routes.
• Vendors accept orders and mark consignments Ready to Pick within 48–72 hours of order confirmation.
• Multi-atelier orders split automatically by workshop so each studio dispatches directly to your doorstep with individual 6-step tracking at /track-order and /account.

3. CANCELLATIONS, 7-DAY REPLACEMENTS & RETURNS
• Pre-Dispatch Cancellation: Customers may cancel any order in Pending or Accepted status before studio handover for automatic stock restoration and refund.
• 7-Day Replacement / Return Window: Delivered handcrafted items are eligible for return or replacement within 7 days for transit breakage, wrong item delivery, or verified manufacturing defects (unboxing photos/videos help expedite approval).
• Customer Refunds: Approved refunds are credited directly to your original payment method or instantly into your RIYANSH LIVING Store Wallet (zero 5–7 bank-day wait when Wallet refund is chosen).
• Vendor Return Settlement: For any post-dispatch customer return or RTO, a fixed ₹157 return logistics & handling deduction (subject to prevailing admin settings and GST SAC 996511 rules) is transparently applied to the vendor payout ledger.
TEXT,
                'meta_title' => 'Shipping, Cancellation & 7-Day Return Policy — RIYANSH LIVING',
                'meta_description' => 'Free ₹0 checkout shipping, 48-72 hr artisan dispatch, 6 kg weight standard, 6-step live tracking, and 7-day return policy on riyanshliving.in.',
                'cta_label' => 'Track an Existing Order',
                'cta_url' => '/track-order',
                'placement' => 'footer',
                'sort_order' => 3,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'privacy-policy',
                'block_type' => 'page',
                'title' => 'Privacy Policy (DPDP Act, 2023 Compliant)',
                'subtitle' => 'Data Protection, Payment Privacy & Security Controls',
                'content' => <<<'TEXT'
RIYANSH LIVING (https://riyanshliving.in), operated by RIYANSH TECH SOLUTIONS (14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India), processes personal data strictly in compliance with India's Digital Personal Data Protection Act, 2023 (DPDP Act) and the Information Technology (Reasonable Security Practices and Procedures) Rules, 2011.

1. DATA WE COLLECT & PURPOSE LIMITATION
• Customers (18+ Years): Full name, email address, 10-digit mobile number, Date of Birth (strictly to verify 18+ eligibility), shipping/billing addresses & PIN codes, order & return records, Store Wallet ledger, referral codes, and Help Desk tickets.
• Artisan Vendors (18+ Years): Studio owner name, business/atelier name, workshop address & PIN code, email/mobile, Date of Birth, optional GSTIN/PAN, KYC proof documents (PAN / GST / Aadhaar), bank/UPI payout details, product catalog metadata, and dispatch records.
• Consent Timestamping: Explicit digital acceptance of our Terms & Conditions and Privacy Policy is recorded with IST timestamp at registration and guest checkout.

2. PAYMENT GATEWAY & FINANCIAL DATA PRIVACY
• All online payments (UPI, Cards, NetBanking) are processed securely over TLS/HTTPS through an encrypted PCI-DSS compliant payment gateway using cryptographic signature verification.
• RIYANSH LIVING never stores full debit/credit card numbers, CVV codes, UPI PINs, or netbanking passwords on its servers, and avoids unnecessary third-party payment or courier brand exposure in customer checkout interfaces.

3. LOGISTICS & THIRD-PARTY SHARING
• Only essential recipient name, phone number, delivery address, and parcel weight/dimensions are shared strictly with platform-assigned Indian logistics partners to execute delivery, AWB tracking, and reverse pickups. We never sell or rent user data to third-party marketers.

4. MULTI-LAYER SECURITY & RATE LIMITING
• We enforce bcrypt/Argon hashed passwords, role-scoped expiring access tokens, OTP/login brute-force lockouts, security response headers, XSS/CSV output sanitization, exploit-probe request filtering, and tiered API request rate limiting across customer, vendor, public, and admin endpoints.

5. DATA PRINCIPAL RIGHTS & GRIEVANCE REDRESSAL
• You may view/update your profile, rotate passwords, log out from all active devices, or raise data access, correction, or erasure requests anytime via our Web Help Desk (/help-desk) or by contacting Grievance Officer Praveen Singh (Acknowledgement within 48 hours; resolution within 30 days).
TEXT,
                'meta_title' => 'Privacy Policy (DPDP Act 2023) — RIYANSH LIVING',
                'meta_description' => 'Read the DPDP Act 2023 compliant privacy policy for customers and vendors on riyanshliving.in, covering encrypted payments, KYC protection, and data rights.',
                'cta_label' => 'Submit a Privacy Request',
                'cta_url' => '/help-desk',
                'placement' => 'footer',
                'sort_order' => 4,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'terms-conditions',
                'block_type' => 'page',
                'title' => 'Terms & Conditions of Use',
                'subtitle' => 'IT Act 2000 • E-Commerce Rules 2020 • Buyer & Seller Charter',
                'content' => <<<'TEXT'
Welcome to RIYANSH LIVING (https://riyanshliving.in), operated by RIYANSH TECH SOLUTIONS, 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India. By creating an account, registering an atelier, or placing an order on riyanshliving.in, you agree to these Terms & Conditions.

1. ACCOUNT ELIGIBILITY & CONSENT (18+ MANDATORY)
• Both Customers and Vendors must be at least 18 years of age (verified via Date of Birth during signup) and legally competent to contract under the Indian Contract Act, 1872.
• All registered accounts use verified contact details and role-based portal access (Customer Portal, Vendor Operational Studio, or Admin Console).

2. CUSTOMER PRICING, SHIPPING & ORDER TERMS
• Transparent MRP-Capped Pricing: Every product listing shows Regular MRP and an all-inclusive GST-inclusive Website Sale Price (combining Vendor Selling Price, shipping allocation, and platform commission), which is strictly prohibited from exceeding MRP.
• Free Checkout Shipping: Standard checkout shipping appears as Free (₹0.00) when built into website pricing.
• Discounts, Store Wallet & COD: Online Prepaid Discounts apply automatically only on verified online payment methods. Store Wallet credits (from referral rewards or instant return refunds) can be applied directly at checkout. Orders may be cancelled prior to courier handover; post-delivery issues follow our 7-Day Replacement & Return Policy.

3. VENDOR ONBOARDING, 6 KG LIMIT & SETTLEMENT TERMS
• Zero Subscription & KYC Verification: Artisans register free with zero monthly subscription fee. Publishing products requires valid KYC submission (PAN / Aadhaar / GSTIN) and Super Admin approval.
• Product Weight Cap (6 kg): Vendors may list products weighing up to a maximum of 6 kg (6,000 g) per SKU. Listings exceeding 6 kg or breaching MRP ceilings are automatically blocked.
• Automated Pricing & Bank Transfer Payouts: Vendors enter Regular MRP and Selling Price; the platform computes the public Website Sale Price (`Selling Price + Shipping + Commission <= MRP`) and displays the vendor's Selling Price and Bank Transfer Amount in Vendor Studio.
• Return Logistics Deduction (₹157 Fixed): When a shipped or delivered order is returned by a customer or marked RTO, a fixed deduction of ₹157 (or the prevailing admin-configured return fee, inclusive of applicable SAC 996511 accounting) is deducted from the vendor's settlement balance.
• Authenticity & Dispatch SLA: Vendors must supply authentic handmade items, display accurate Country of Origin (India), avoid counterfeit/prohibited goods, accept orders promptly, and mark shipments Ready to Pick with printed 4×6 labels.

4. SECURITY, ANTI-SCRAPING & FAIR ACCESS (IT ACT, 2000)
• Automated scraping, credential stuffing, OTP flooding, SQL/XSS/path-traversal probing, fake order placement, and bypassing API rate limits ("limit of hit") are strictly illegal under the Information Technology Act, 2000 and result in immediate IP throttling, account suspension, and legal reporting.

5. GOVERNING LAW & JURISDICTION
• These Terms are governed by the laws of India, with exclusive jurisdiction vested in the courts at Indore, Madhya Pradesh.
TEXT,
                'meta_title' => 'Terms & Conditions — Buyer & Seller Charter | RIYANSH LIVING',
                'meta_description' => 'Marketplace terms for customers and artisan vendors on riyanshliving.in: 18+ eligibility, MRP pricing rule, 6 kg limit, ₹157 return deduction, security & Indian law.',
                'cta_label' => 'View Customer & Vendor Guide',
                'cta_url' => '/pages/how-it-works',
                'placement' => 'footer',
                'sort_order' => 5,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'grievance-compliance',
                'block_type' => 'page',
                'title' => 'Grievance Redressal & Consumer E-Commerce Compliance',
                'subtitle' => 'Consumer Protection (E-Commerce) Rules, 2020 & IT Rules, 2021',
                'content' => <<<'TEXT'
In strict accordance with India's Consumer Protection (E-Commerce) Rules, 2020 and the Information Technology (Intermediary Guidelines and Digital Media Ethics Code) Rules, 2021:

• Marketplace Domain: https://riyanshliving.in
• Platform Legal Entity: RIYANSH TECH SOLUTIONS (Marketplace: RIYANSH LIVING / Riyansh Craft Studio)
• Product & Seller Disclosures: Every listing clearly displays the independent Artisan Studio name, city/state, Country of Origin, GST-inclusive Website Sale Price, Regular MRP, and return eligibility.
• Designated Grievance & Nodal Officer: Praveen Singh
• Registered Office: 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh 452012, India
• Support Email: support@anubhavorbit.co.in
• Online Grievance & Support Desk: https://riyanshliving.in/help-desk (Mon–Sat, 10:00 AM – 7:00 PM IST)
• Statutory Timelines: Ticket acknowledgement with unique TKT tracking ID within 48 hours; statutory resolution within 30 days.

National Consumer Helpline (Govt. of India Escalation): Dial 1915 or visit consumerhelpline.gov.in.
TEXT,
                'meta_title' => 'Grievance Redressal & Govt Compliance — RIYANSH LIVING',
                'meta_description' => 'Designated Grievance Officer, Nodal disclosures, and Indian Consumer Protection E-Commerce Rules 2020 compliance for riyanshliving.in.',
                'cta_label' => 'Open Web Help Desk',
                'cta_url' => '/help-desk',
                'placement' => 'footer',
                'sort_order' => 6,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            // Categorized FAQs for HelpDeskPage & CmsPage
            [
                'slug' => 'faq-free-shipping-pricing',
                'block_type' => 'faq',
                'title' => 'Why does checkout show Free Shipping (₹0.00) and how is Website Price calculated?',
                'content' => 'Standard shipping (₹70 base) and platform commission are cleanly built into each product\'s GST-inclusive Website Sale Price, strictly capped so it never exceeds Regular MRP. At checkout, shipping displays as Free (₹0.00) with zero surprise delivery charges.',
                'placement' => 'faq_section',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-customer-registration',
                'block_type' => 'faq',
                'title' => 'How does Customer Registration work and how do I earn the ₹100 Store Wallet bonus?',
                'content' => 'Open Customer Sign Up (/register/customer), enter your name, email, 10-digit mobile number, and 18+ Date of Birth, accept Terms & DPDP Privacy Policy, and optionally enter a friend\'s referral code. Both you and your referrer receive ₹100 instant Store Wallet credit usable at checkout.',
                'placement' => 'faq_section',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-vendor-registration',
                'block_type' => 'faq',
                'title' => 'What is the Vendor Registration & KYC Approval process?',
                'content' => 'Apply via Vendor Atelier Sign Up (/register/vendor) with your personal details (18+ DOB), business/atelier name, workshop PIN code, business type, optional GSTIN/PAN, and KYC document upload (PAN / GST / Aadhaar). Signup completes without email OTP; once Super Admin approves KYC, your shop goes live immediately with ₹0 monthly subscription fee.',
                'placement' => 'faq_section',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-vendor-weight-limit',
                'block_type' => 'faq',
                'title' => 'What is the maximum product weight limit for vendors?',
                'content' => 'Vendors can list handcrafted products weighing up to 6 kg (6,000 g) per item. Both single-product creation and category CSV/grid bulk uploads validate this 6 kg maximum parcel weight limit to ensure safe pan-India transit.',
                'placement' => 'faq_section',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-vendor-payout-and-returns',
                'block_type' => 'faq',
                'title' => 'How much Bank Transfer Amount does a vendor receive and what happens on customer returns?',
                'content' => 'In Vendor Studio, you set Regular MRP and your Selling Price (`Selling Price + Shipping + Commission <= MRP`). On successful delivery, your full Selling Price settles to your Bank Transfer balance. If a customer returns an order after dispatch, a fixed ₹157 return logistics deduction is transparently deducted from your payout ledger.',
                'placement' => 'faq_section',
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-payments-and-security',
                'block_type' => 'faq',
                'title' => 'How are payments, personal data, and login security protected on riyanshliving.in?',
                'content' => 'Online UPI, Card, and NetBanking payments run over an encrypted PCI-DSS compliant gateway with zero card/PIN storage and automatic prepaid discounts. All portals enforce DPDP Act 2023 consent, hashed passwords, OTP/login brute-force lockouts, role-scoped token expiry, and tiered API request rate limits ("limit of hit").',
                'placement' => 'faq_section',
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-multi-atelier-tracking',
                'block_type' => 'faq',
                'title' => 'How do I track orders from multiple artisan workshops or request a 7-day replacement?',
                'content' => 'A multi-vendor bag splits automatically into sub-orders per workshop. Visit Order Tracker (/track-order) or My Account (/account) to monitor 6 live dispatch steps, download Tax Invoices, cancel before handover, or request a 7-day replacement with bank or instant Store Wallet refund.',
                'placement' => 'faq_section',
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'slug' => 'faq-macrame-care',
                'block_type' => 'faq',
                'title' => 'How do I care for 4mm cotton macrame and solid wooden decor?',
                'content' => 'Dust macrame wall hangings gently with a soft brush or lint roller and spot-clean with cool water away from harsh sunlight. Wipe seasoned Sheesham/Teak wood decor with a soft dry cloth and condition every 6 months with beeswax or natural wood oil.',
                'placement' => 'faq_section',
                'sort_order' => 8,
                'is_active' => true,
            ],
        ];
    }
}
