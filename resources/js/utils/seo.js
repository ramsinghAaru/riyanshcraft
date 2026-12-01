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

export function generateProductSeoFromFields({
    name = '',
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

    const tokenSource = `${cleanName} ${cleanCat} ${cleanShort}`;
    const words = tokenSource
        .toLowerCase()
        .replace(/[^a-z0-9\s-]/g, ' ')
        .split(/\s+/)
        .filter((w) => w.length >= 3 && !SEO_STOP_WORDS.has(w));

    const candidates = [];
    if (cleanName) candidates.push(cleanName);
    if (cleanCat) candidates.push(cleanCat);
    words.forEach((w) => candidates.push(w));
    if (cleanBrand && cleanBrand.toLowerCase() !== 'riyansh living') {
        candidates.push(cleanBrand);
    }
    candidates.push('handmade India craft', 'Riyansh Living');

    const seen = new Set();
    const deduped = [];
    for (const item of candidates) {
        const val = String(item || '').trim();
        const key = val.toLowerCase();
        if (val && !seen.has(key)) {
            seen.add(key);
            deduped.push(val);
        }
        if (deduped.length >= 12) break;
    }

    const meta_keywords = deduped.join(', ').slice(0, 240);

    return { meta_title, meta_description, meta_keywords };
}

export function mergeAutoSeoFields(nextForm, touched = {}, categories = []) {
    const catObj = categories.find((c) => String(c.id) === String(nextForm.category_id || ''));
    const generated = generateProductSeoFromFields({
        name: nextForm.name,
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
    const absImage = image
        ? (image.startsWith('http') ? image : `${origin}${image.startsWith('/') ? image : `/${image}`}`)
        : `${origin}/images/riyansh-craft-studio-logo.png`;

    if (title) {
        document.title = title;
        upsertMeta('property', 'og:title', title);
        upsertMeta('name', 'twitter:title', title);
    }

    if (description) {
        const cleanDesc = stripHtmlText(description).slice(0, 160);
        upsertMeta('name', 'description', cleanDesc);
        upsertMeta('property', 'og:description', cleanDesc);
        upsertMeta('name', 'twitter:description', cleanDesc);
    }

    if (keywords) {
        upsertMeta('name', 'keywords', keywords);
    }

    upsertMeta('name', 'robots', noindex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large');
    upsertLink('canonical', canonical);
    upsertMeta('property', 'og:type', type);
    upsertMeta('property', 'og:url', canonical);
    upsertMeta('property', 'og:image', absImage);
    upsertMeta('name', 'twitter:card', 'summary_large_image');
    upsertMeta('name', 'twitter:image', absImage);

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
