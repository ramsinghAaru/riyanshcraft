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
        const cleanDesc = String(description).replace(/\s+/g, ' ').trim().slice(0, 160);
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
