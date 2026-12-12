const SEO_STOP_WORDS = new Set([
    'the', 'and', 'for', 'with', 'from', 'that', 'this', 'your', 'our', 'are', 'was',
    'has', 'have', 'into', 'over', 'made', 'pure', 'very', 'more', 'best', 'only',
    'all', 'per', 'inch', 'cms', 'set', 'pcs', 'size', 'free', 'new', 'you',
]);

export function stripHtmlText(html = '') {
    return String(html || '')
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, '&')
        .replace(/&lt;/gi, '<')
        .replace(/&gt;/gi, '>')
        .replace(/\s+/g, ' ')
        .trim();
}

function buildKeywordList(text = '', prefix = [], suffix = ['handmade India craft', 'Riyansh Living']) {
    const words = String(text || '')
        .toLowerCase()
        .replace(/[^a-z0-9\s-]/g, ' ')
        .split(/\s+/)
        .filter((w) => w.length >= 3 && !SEO_STOP_WORDS.has(w))
        .slice(0, 10);
    const candidates = [...prefix, ...words, ...suffix];
    const seen = new Set();
    const deduped = [];
    for (const item of candidates) {
        const val = stripHtmlText(item).trim();
        const key = val.toLowerCase();
        if (val && !seen.has(key)) {
            seen.add(key);
            deduped.push(val);
        }
        if (deduped.length >= 16) break;
    }
    return deduped.join(', ').slice(0, 240);
}

export function buildOgImagePath(type = 'page', { slug = '', title = '', subtitle = '', badge = '' } = {}) {
    const params = new URLSearchParams();
    params.set('type', type || 'page');
    if (slug) params.set('slug', slug);
    if (title) params.set('title', String(title).slice(0, 90));
    if (subtitle) params.set('subtitle', stripHtmlText(subtitle).slice(0, 120));
    if (badge) params.set('badge', String(badge).slice(0, 52));
    return `/og/render.png?${params.toString()}`;
}

export function generateProductSeoFromFields({
    name = '',
    slug = '',
    short_description = '',
    brand_name = '',
    category_name = '',
} = {}) {
    const cleanName = stripHtmlText(name).slice(0, 120);
    const cleanShort = stripHtmlText(short_description);
    const cleanBrand = stripHtmlText(brand_name) || 'RIYANSH LIVING';
    const cleanCat = stripHtmlText(category_name);

    let meta_title = '';
    if (cleanName) {
        const suffix = cleanBrand.toLowerCase() === 'riyansh living'
            ? 'RIYANSH LIVING'
            : `${cleanBrand} | RIYANSH LIVING`;
        const fullTitle = `${cleanName} — ${suffix}`;
        meta_title = fullTitle.length <= 70 ? fullTitle : `${cleanName.slice(0, 52).trim()} | RIYANSH LIVING`;
    }

    let meta_description = '';
    if (cleanShort) {
        meta_description = cleanShort.slice(0, 155).trim();
    } else if (cleanName) {
        const catPart = cleanCat ? `${cleanCat} — ` : '';
        meta_description = `${cleanName} (${catPart}by ${cleanBrand}). Shop authentic handcrafted Indian home decor & artisan crafts on RIYANSH LIVING.`.slice(0, 155);
    }

    const prefix = [];
    if (cleanName) prefix.push(cleanName);
    if (cleanCat) prefix.push(cleanCat, `buy ${cleanCat} online`);
    const suffix = [];
    if (cleanBrand && cleanBrand.toLowerCase() !== 'riyansh living') suffix.push(cleanBrand);
    suffix.push('handmade India craft', 'artisan home decor', 'Riyansh Living');
    const meta_keywords = buildKeywordList(`${cleanName} ${cleanCat} ${cleanShort}`, prefix, suffix);
    const og_image = slug
        ? buildOgImagePath('product', { slug })
        : (cleanName ? buildOgImagePath('page', { title: meta_title || cleanName, subtitle: meta_description, badge: cleanCat || cleanBrand }) : '');

    return { meta_title, meta_description, meta_keywords, og_image };
}

export function generateVendorSeoFromFields({
    name = '',
    slug = '',
    tagline = '',
    description = '',
    city = '',
    state = '',
} = {}) {
    const cleanName = stripHtmlText(name).slice(0, 120);
    const cleanTag = stripHtmlText(tagline).slice(0, 180);
    const cleanDesc = stripHtmlText(description).slice(0, 300);
    const cleanCity = stripHtmlText(city).slice(0, 60);
    const cleanState = stripHtmlText(state).slice(0, 60);
    const loc = [cleanCity, cleanState].filter(Boolean).join(', ');

    let meta_title = '';
    if (cleanName) {
        const full = cleanCity
            ? `${cleanName} — ${cleanCity} Artisan Studio | RIYANSH LIVING`
            : `${cleanName} — Artisan Atelier | RIYANSH LIVING`;
        meta_title = full.length <= 70 ? full : `${cleanName.slice(0, 48).trim()} | RIYANSH LIVING`;
    }

    let meta_description = [cleanTag, cleanDesc].filter(Boolean).join('. ').slice(0, 155).trim();
    if (!meta_description && cleanName) {
        const where = loc ? ` in ${loc}` : ' across India';
        meta_description = `Explore verified handmade crafts & wooden decor from ${cleanName}${where} on RIYANSH LIVING.`.slice(0, 155);
    }

    const prefix = [cleanName];
    if (cleanCity) prefix.push(`${cleanCity} craft shop`);
    if (cleanState) prefix.push(`${cleanState} artisans`);
    const meta_keywords = buildKeywordList(
        `${cleanName} ${cleanTag} ${cleanDesc} ${cleanCity} ${cleanState}`,
        prefix,
        ['verified artisan studio', 'handmade home decor India', 'Riyansh Living']
    );
    const og_image = slug
        ? buildOgImagePath('shop', { slug })
        : (cleanName ? buildOgImagePath('page', { title: meta_title || cleanName, subtitle: meta_description, badge: 'VERIFIED ARTISAN ATELIER' }) : '');

    return { meta_title, meta_description, meta_keywords, og_image };
}

export function generatePageSeoFromFields({
    title = '',
    slug = '',
    subtitle = '',
    content = '',
} = {}) {
    const cleanTitle = stripHtmlText(title).slice(0, 140);
    const cleanSub = stripHtmlText(subtitle).slice(0, 180);
    const cleanContent = stripHtmlText(content).slice(0, 300);

    let meta_title = '';
    if (cleanTitle) {
        const full = `${cleanTitle} — RIYANSH LIVING`;
        meta_title = full.length <= 75 ? full : `${cleanTitle.slice(0, 55).trim()} | RIYANSH LIVING`;
    }
    const meta_description = ([cleanSub, cleanContent].filter(Boolean).join('. ') || `${cleanTitle} on RIYANSH LIVING — Authentic Indian handcrafted decor marketplace.`)
        .slice(0, 155)
        .trim();
    const meta_keywords = buildKeywordList(
        `${cleanTitle} ${cleanSub} ${cleanContent}`,
        [cleanTitle, cleanSub].filter(Boolean),
        ['Riyansh Living', 'handmade home decor India', 'artisan marketplace']
    );
    const og_image = slug
        ? buildOgImagePath('page', { slug })
        : (cleanTitle ? buildOgImagePath('page', { title: meta_title || cleanTitle, subtitle: meta_description }) : '');

    return { meta_title, meta_description, meta_keywords, og_image };
}

export function mergeAutoSeoFields(nextForm, touched = {}, categories = []) {
    const catObj = categories.find((c) => String(c.id) === String(nextForm.category_id || ''));
    const generated = generateProductSeoFromFields({
        name: nextForm.name,
        slug: nextForm.slug,
        short_description: nextForm.short_description,
        brand_name: nextForm.brand_name,
        category_name: catObj?.name || '',
    });

    const out = { ...nextForm };
    if (!touched.meta_title || !String(out.meta_title || '').trim()) {
        out.meta_title = generated.meta_title;
    }
    if (!touched.meta_description || !String(out.meta_description || '').trim()) {
        out.meta_description = generated.meta_description;
    }
    if (!touched.meta_keywords || !String(out.meta_keywords || '').trim()) {
        out.meta_keywords = generated.meta_keywords;
    }
    if (!touched.og_image || !String(out.og_image || '').trim()) {
        out.og_image = generated.og_image;
    }

    return out;
}

function upsertMeta(attrName, attrValue, content) {
    if (content === undefined || content === null || content === '') return;
    let el = document.head.querySelector(`meta[${attrName}="${attrValue}"]`);
    if (!el) {
        el = document.createElement('meta');
        el.setAttribute(attrName, attrValue);
        document.head.appendChild(el);
    }
    el.setAttribute('content', String(content));
}

function upsertLink(rel, href) {
    if (!href) return;
    let el = document.head.querySelector(`link[rel="${rel}"]`);
    if (!el) {
        el = document.createElement('link');
        el.setAttribute('rel', rel);
        document.head.appendChild(el);
    }
    el.setAttribute('href', href);
}

export function applySeoMeta({
    title,
    description,
    canonicalPath,
    image,
    type = 'website',
    keywords,
    noindex = false,
    priceAmount = null,
    jsonLd = null,
} = {}) {
    const origin = window.location.origin;
    const canonical = canonicalPath
        ? `${origin}${canonicalPath.startsWith('/') ? canonicalPath : `/${canonicalPath}`}`
        : window.location.href;
    const effectiveTitle = stripHtmlText(title || document.title || 'RIYANSH LIVING — Handcrafted Home Decor');
    const cleanDesc = stripHtmlText(
        description || `${effectiveTitle} — Shop authentic handcrafted Indian home decor & artisan ateliers on RIYANSH LIVING.`
    ).slice(0, 160);
    const effectiveKeywords = stripHtmlText(keywords || '') || buildKeywordList(
        `${effectiveTitle} ${cleanDesc}`,
        [],
        ['handmade home decor India', 'artisan craft', 'Riyansh Living']
    );
    const resolvedImage = image
        ? image
        : buildOgImagePath('page', { title: effectiveTitle, subtitle: cleanDesc });
    const absImage = resolvedImage.startsWith('http')
        ? resolvedImage
        : `${origin}${resolvedImage.startsWith('/') ? resolvedImage : `/${resolvedImage}`}`;

    document.title = effectiveTitle;
    upsertMeta('property', 'og:title', effectiveTitle);
    upsertMeta('name', 'twitter:title', effectiveTitle);

    upsertMeta('name', 'description', cleanDesc);
    upsertMeta('property', 'og:description', cleanDesc);
    upsertMeta('name', 'twitter:description', cleanDesc);

    upsertMeta('name', 'keywords', effectiveKeywords);

    upsertMeta('name', 'robots', noindex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large');
    upsertLink('canonical', canonical);
    upsertMeta('property', 'og:type', type);
    upsertMeta('property', 'og:url', canonical);
    upsertMeta('property', 'og:image', absImage);
    upsertMeta('property', 'og:image:width', '1200');
    upsertMeta('property', 'og:image:height', '630');
    upsertMeta('property', 'og:image:alt', effectiveTitle);
    upsertMeta('name', 'twitter:card', 'summary_large_image');
    upsertMeta('name', 'twitter:image', absImage);
    upsertMeta('name', 'twitter:image:alt', effectiveTitle);

    if (priceAmount !== null && priceAmount !== undefined) {
        upsertMeta('property', 'product:price:amount', String(priceAmount));
        upsertMeta('property', 'product:price:currency', 'INR');
    }

    if (jsonLd) {
        let script = document.getElementById('rl-structured-data');
        if (!script) {
            script = document.createElement('script');
            script.id = 'rl-structured-data';
            script.type = 'application/ld+json';
            document.head.appendChild(script);
        }
        script.textContent = JSON.stringify(jsonLd);
    }
}
