import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Download, Image as ImageIcon, RefreshCw, Save, Sparkles } from 'lucide-react';
import api, { formatINR } from '../../api/client';

const TEMPLATES = [
    {
        id: 'royal_heritage',
        name: 'Royal Heritage Forest',
        bgTop: '#10271D',
        bgBottom: '#1F3E30',
        cardBg: '#FCF9F8',
        accent: '#765438',
        gold: '#E9DFD0',
        titleColor: '#10271D',
        badgeBg: '#765438',
        badgeText: '#FFFFFF',
    },
    {
        id: 'sandstone_minimal',
        name: 'Sandstone Craft Minimal',
        bgTop: '#F7F1E8',
        bgBottom: '#E9DFD0',
        cardBg: '#FFFFFF',
        accent: '#10271D',
        gold: '#765438',
        titleColor: '#1B1C1C',
        badgeBg: '#10271D',
        badgeText: '#FFFFFF',
    },
    {
        id: 'festive_gold',
        name: 'Festive Celebration',
        bgTop: '#5E2414',
        bgBottom: '#2B140C',
        cardBg: '#FFFBF5',
        accent: '#B9781D',
        gold: '#F5D692',
        titleColor: '#2B140C',
        badgeBg: '#B9781D',
        badgeText: '#FFFFFF',
    },
    {
        id: 'instagram_bold',
        name: 'Artisan Studio Dark',
        bgTop: '#18181B',
        bgBottom: '#2E4F3E',
        cardBg: '#FFFFFF',
        accent: '#2E4F3E',
        gold: '#D8B888',
        titleColor: '#10271D',
        badgeBg: '#2E4F3E',
        badgeText: '#FFFFFF',
    },
];

const FORMATS = [
    { id: '1080x1080', label: 'Square Post (Instagram / FB)', width: 1080, height: 1080 },
    { id: '1080x1920', label: 'Vertical Story / Reel Cover', width: 1080, height: 1920 },
    { id: '1200x628', label: 'Landscape Card (FB / X Link)', width: 1200, height: 628 },
];

function wrapText(ctx, text, maxWidth, maxLines = 2) {
    const words = String(text || '').trim().split(/\s+/);
    const lines = [];
    let current = '';
    for (const word of words) {
        const test = current ? `${current} ${word}` : word;
        if (ctx.measureText(test).width <= maxWidth) {
            current = test;
        } else {
            if (current) lines.push(current);
            current = word;
            if (lines.length >= maxLines) break;
        }
    }
    if (current && lines.length < maxLines) {
        lines.push(current);
    }
    return lines;
}

function drawRoundedRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
}

export default function PosterGeneratorCanvas({ product, onSavedMedia, notify }) {
    const canvasRef = useRef(null);
    const [templateId, setTemplateId] = useState('royal_heritage');
    const [formatId, setFormatId] = useState('1080x1080');
    const [selectedImageIdx, setSelectedImageIdx] = useState(0);
    const [ctaText, setCtaText] = useState('Buy Now');
    const [tagline, setTagline] = useState('Handcrafted in India • Direct from Artisan');
    const [rendering, setRendering] = useState(false);
    const [saving, setSaving] = useState(false);

    const template = useMemo(() => TEMPLATES.find((t) => t.id === templateId) || TEMPLATES[0], [templateId]);
    const format = useMemo(() => FORMATS.find((f) => f.id === formatId) || FORMATS[0], [formatId]);
    const images = useMemo(() => {
        if (!product) return [];
        const list = (product.images || []).map((i) => i.image_path).filter(Boolean);
        if (list.length === 0 && product.primary_image) list.push(product.primary_image);
        return list;
    }, [product]);

    useEffect(() => {
        setSelectedImageIdx(0);
    }, [product?.id]);

    const loadImg = (src) =>
        new Promise((resolve) => {
            if (!src) return resolve(null);
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => resolve(img);
            img.onerror = () => resolve(null);
            img.src = src;
        });

    const renderPoster = async () => {
        const canvas = canvasRef.current;
        if (!canvas || !product) return;
        setRendering(true);
        const { width, height } = format;
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');

        // Background Gradient
        const grad = ctx.createLinearGradient(0, 0, width, height);
        grad.addColorStop(0, template.bgTop);
        grad.addColorStop(1, template.bgBottom);
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, width, height);

        // Decorative outer frame
        ctx.strokeStyle = template.gold;
        ctx.globalAlpha = 0.35;
        ctx.lineWidth = 4;
        ctx.strokeRect(24, 24, width - 48, height - 48);
        ctx.globalAlpha = 1;

        const [prodImg, logoImg] = await Promise.all([
            loadImg(images[selectedImageIdx] || '/images/riyansh-craft-studio-logo.png'),
            loadImg('/images/riyansh-craft-studio-logo.png'),
        ]);

        const isLandscape = width > height;
        const isStory = height > width * 1.4;
        const salePrice = Number(product.website_sale_price || 0);
        const regPrice = Number(product.website_regular_price || salePrice);
        const discountPct = Number(product.discount_percent || 0);
        const siteUrl = (typeof window !== 'undefined' ? window.location.host : 'riyanshliving.com') + `/products/${product.slug}`;

        if (isLandscape) {
            // Left column: Product Photo Card
            const imgBoxX = 56;
            const imgBoxY = 56;
            const imgBoxW = 500;
            const imgBoxH = height - 112;
            ctx.fillStyle = template.cardBg;
            drawRoundedRect(ctx, imgBoxX, imgBoxY, imgBoxW, imgBoxH, 28);
            ctx.fill();

            if (prodImg) {
                ctx.save();
                drawRoundedRect(ctx, imgBoxX + 12, imgBoxY + 12, imgBoxW - 24, imgBoxH - 24, 22);
                ctx.clip();
                const scale = Math.max((imgBoxW - 24) / prodImg.width, (imgBoxH - 24) / prodImg.height);
                const dw = prodImg.width * scale;
                const dh = prodImg.height * scale;
                ctx.drawImage(prodImg, imgBoxX + 12 + (imgBoxW - 24 - dw) / 2, imgBoxY + 12 + (imgBoxH - 24 - dh) / 2, dw, dh);
                ctx.restore();
            }

            // Right column: Brand + Info
            const rx = 596;
            const rw = width - rx - 60;
            ctx.fillStyle = template.cardBg;
            drawRoundedRect(ctx, rx, 56, rw, height - 112, 28);
            ctx.fill();

            if (logoImg) {
                ctx.drawImage(logoImg, rx + 32, 84, 48, 48);
            }
            ctx.fillStyle = template.accent;
            ctx.font = 'bold 24px "Plus Jakarta Sans", sans-serif';
            ctx.fillText('RIYANSH LIVING', rx + (logoImg ? 94 : 32), 116);

            if (discountPct > 0) {
                ctx.fillStyle = template.badgeBg;
                drawRoundedRect(ctx, rx + rw - 175, 84, 145, 44, 22);
                ctx.fill();
                ctx.fillStyle = template.badgeText;
                ctx.font = 'bold 22px "Plus Jakarta Sans", sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(`${discountPct}% OFF`, rx + rw - 102, 113);
                ctx.textAlign = 'left';
            }

            ctx.fillStyle = template.titleColor;
            ctx.font = 'bold 42px "Playfair Display", Georgia, serif';
            const lines = wrapText(ctx, product.name, rw - 64, 2);
            lines.forEach((line, idx) => ctx.fillText(line, rx + 32, 200 + idx * 52));

            ctx.fillStyle = '#574E46';
            ctx.font = '500 22px "Plus Jakarta Sans", sans-serif';
            ctx.fillText(tagline.slice(0, 48), rx + 32, 318);

            ctx.fillStyle = template.accent;
            ctx.font = 'bold 54px "Plus Jakarta Sans", sans-serif';
            ctx.fillText(formatINR(salePrice), rx + 32, 404);

            if (regPrice > salePrice) {
                ctx.fillStyle = '#8B8178';
                ctx.font = '500 26px "Plus Jakarta Sans", sans-serif';
                const strike = formatINR(regPrice);
                const sx = rx + 260;
                ctx.fillText(strike, sx, 400);
                const sw = ctx.measureText(strike).width;
                ctx.fillRect(sx, 391, sw, 3);
            }

            // CTA Button
            ctx.fillStyle = template.badgeBg;
            drawRoundedRect(ctx, rx + 32, 446, 220, 58, 29);
            ctx.fill();
            ctx.fillStyle = template.badgeText;
            ctx.font = 'bold 24px "Plus Jakarta Sans", sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(ctaText || 'Buy Now', rx + 142, 483);
            ctx.textAlign = 'left';

            ctx.fillStyle = '#6B6259';
            ctx.font = '600 18px "Plus Jakarta Sans", sans-serif';
            ctx.fillText(siteUrl.slice(0, 52), rx + 32, 542);
        } else {
            // Square or Story layout
            const cardMargin = 56;
            const cardW = width - cardMargin * 2;
            const cardH = height - cardMargin * 2;
            ctx.fillStyle = template.cardBg;
            drawRoundedRect(ctx, cardMargin, cardMargin, cardW, cardH, 36);
            ctx.fill();

            // Header bar inside card
            if (logoImg) {
                ctx.drawImage(logoImg, cardMargin + 38, cardMargin + 34, 58, 58);
            }
            ctx.fillStyle = template.accent;
            ctx.font = 'bold 28px "Plus Jakarta Sans", sans-serif';
            ctx.fillText('RIYANSH LIVING', cardMargin + (logoImg ? 112 : 40), cardMargin + 64);
            ctx.fillStyle = '#6B6259';
            ctx.font = '500 19px "Plus Jakarta Sans", sans-serif';
            ctx.fillText((product.shop_name || 'Verified Artisan Atelier').slice(0, 36), cardMargin + (logoImg ? 112 : 40), cardMargin + 92);

            if (discountPct > 0) {
                ctx.fillStyle = template.badgeBg;
                drawRoundedRect(ctx, cardMargin + cardW - 210, cardMargin + 38, 170, 54, 27);
                ctx.fill();
                ctx.fillStyle = template.badgeText;
                ctx.font = 'bold 26px "Plus Jakarta Sans", sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(`${discountPct}% OFF`, cardMargin + cardW - 125, cardMargin + 74);
                ctx.textAlign = 'left';
            }

            // Product Image Area
            const photoY = cardMargin + 124;
            const photoH = isStory ? 960 : 495;
            const photoX = cardMargin + 40;
            const photoW = cardW - 80;

            ctx.fillStyle = '#EFE9E0';
            drawRoundedRect(ctx, photoX, photoY, photoW, photoH, 26);
            ctx.fill();

            if (prodImg) {
                ctx.save();
                drawRoundedRect(ctx, photoX, photoY, photoW, photoH, 26);
                ctx.clip();
                const scale = Math.max(photoW / prodImg.width, photoH / prodImg.height);
                const dw = prodImg.width * scale;
                const dh = prodImg.height * scale;
                ctx.drawImage(prodImg, photoX + (photoW - dw) / 2, photoY + (photoH - dh) / 2, dw, dh);
                ctx.restore();
            }

            // Event tag on image corner if present
            if (product.active_event?.title) {
                ctx.fillStyle = 'rgba(16, 39, 29, 0.88)';
                drawRoundedRect(ctx, photoX + 20, photoY + 20, 310, 46, 23);
                ctx.fill();
                ctx.fillStyle = '#FCEBD4';
                ctx.font = 'bold 20px "Plus Jakarta Sans", sans-serif';
                ctx.fillText(String(product.active_event.title).slice(0, 26), photoX + 40, photoY + 50);
            }

            // Text Info Section
            const textY = photoY + photoH + (isStory ? 66 : 48);
            ctx.fillStyle = template.titleColor;
            ctx.font = `bold ${isStory ? 54 : 44}px "Playfair Display", Georgia, serif`;
            const lines = wrapText(ctx, product.name, cardW - 96, 2);
            lines.forEach((line, idx) => ctx.fillText(line, cardMargin + 44, textY + idx * (isStory ? 66 : 54)));

            const subY = textY + lines.length * (isStory ? 66 : 54) + 12;
            ctx.fillStyle = '#5C5249';
            ctx.font = `500 ${isStory ? 28 : 22}px "Plus Jakarta Sans", sans-serif`;
            ctx.fillText(tagline.slice(0, 56), cardMargin + 44, subY);

            // Bottom Price + CTA Bar
            const footerY = cardMargin + cardH - (isStory ? 210 : 148);
            ctx.fillStyle = template.accent;
            ctx.font = `bold ${isStory ? 68 : 54}px "Plus Jakarta Sans", sans-serif`;
            ctx.fillText(formatINR(salePrice), cardMargin + 44, footerY + 24);

            if (regPrice > salePrice) {
                ctx.fillStyle = '#8B8178';
                ctx.font = `500 ${isStory ? 34 : 26}px "Plus Jakarta Sans", sans-serif`;
                const mrpText = formatINR(regPrice);
                const mx = cardMargin + 44;
                const my = footerY + (isStory ? 68 : 56);
                ctx.fillText(mrpText, mx, my);
                const mw = ctx.measureText(mrpText).width;
                ctx.fillRect(mx, my - 10, mw, 3);
            }

            // Buy Now Pill
            const btnW = isStory ? 300 : 250;
            const btnH = isStory ? 84 : 68;
            ctx.fillStyle = template.badgeBg;
            drawRoundedRect(ctx, cardMargin + cardW - btnW - 44, footerY - 26, btnW, btnH, btnH / 2);
            ctx.fill();
            ctx.fillStyle = template.badgeText;
            ctx.font = `bold ${isStory ? 30 : 26}px "Plus Jakarta Sans", sans-serif`;
            ctx.textAlign = 'center';
            ctx.fillText(ctaText || 'Buy Now', cardMargin + cardW - btnW / 2 - 44, footerY + (isStory ? 26 : 18));
            ctx.textAlign = 'left';

            // Website URL bar
            ctx.fillStyle = '#756C63';
            ctx.font = `600 ${isStory ? 24 : 20}px "Plus Jakarta Sans", sans-serif`;
            ctx.fillText(siteUrl.slice(0, 62), cardMargin + 44, cardMargin + cardH - 36);
        }

        setRendering(false);
    };

    useEffect(() => {
        renderPoster();
    }, [product?.id, templateId, formatId, selectedImageIdx, ctaText, tagline]);

    const downloadPoster = (mime = 'image/png', ext = 'png') => {
        const canvas = canvasRef.current;
        if (!canvas || !product) return;
        const url = canvas.toDataURL(mime, 0.94);
        const a = document.createElement('a');
        a.href = url;
        a.download = `${product.slug || 'product'}-${formatId}.${ext}`;
        a.click();
        notify?.(`Poster downloaded as ${ext.toUpperCase()}!`);
    };

    const saveToLibrary = async () => {
        const canvas = canvasRef.current;
        if (!canvas || !product) return;
        setSaving(true);
        try {
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
            const fd = new FormData();
            fd.append('product_id', String(product.id));
            fd.append('media_type', 'poster_image');
            fd.append('template_key', templateId);
            fd.append('format', formatId);
            fd.append('file', blob, `${product.slug}-${formatId}.png`);
            const { data } = await api.post('/admin/social/media', fd);
            notify?.('Poster saved to Admin Social Media Library!');
            onSavedMedia?.(data.media);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not save poster image.', 'error');
        } finally {
            setSaving(false);
        }
    };

    if (!product) {
        return (
            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-8 text-center text-sm text-[#6B6259]">
                Select an approved active product to generate a promotional poster.
            </div>
        );
    }

    return (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div className="lg:col-span-5 bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                <div className="flex items-center justify-between">
                    <h3 className="font-serif text-xl font-bold text-[#10271D] flex items-center gap-2">
                        <Sparkles size={18} className="text-[#765438]" /> Poster Controls
                    </h3>
                    <button
                        type="button"
                        onClick={renderPoster}
                        className="text-xs px-3 py-1.5 rounded-full border border-[#D9CBB8] hover:bg-[#FCF9F8] inline-flex items-center gap-1"
                    >
                        <RefreshCw size={13} className={rendering ? 'animate-spin' : ''} /> Redraw
                    </button>
                </div>

                <div>
                    <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">Social Format</label>
                    <select
                        value={formatId}
                        onChange={(e) => setFormatId(e.target.value)}
                        className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2.5 text-sm bg-white"
                    >
                        {FORMATS.map((f) => (
                            <option key={f.id} value={f.id}>{f.label} ({f.width}×{f.height})</option>
                        ))}
                    </select>
                </div>

                <div>
                    <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">Design Template</label>
                    <div className="grid grid-cols-2 gap-2">
                        {TEMPLATES.map((t) => (
                            <button
                                key={t.id}
                                type="button"
                                onClick={() => setTemplateId(t.id)}
                                className={`text-left rounded-xl border p-2.5 text-xs font-semibold transition ${
                                    templateId === t.id
                                        ? 'border-[#10271D] bg-[#EEF5F0] text-[#10271D]'
                                        : 'border-[#E6DDD0] hover:border-[#765438]'
                                }`}
                            >
                                <span
                                    className="inline-block w-3.5 h-3.5 rounded-full mr-1.5 align-middle border border-black/15"
                                    style={{ background: t.bgTop }}
                                />
                                {t.name}
                            </button>
                        ))}
                    </div>
                </div>

                {images.length > 1 && (
                    <div>
                        <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">Choose Product Image</label>
                        <div className="flex flex-wrap gap-2">
                            {images.map((src, idx) => (
                                <button
                                    key={src + idx}
                                    type="button"
                                    onClick={() => setSelectedImageIdx(idx)}
                                    className={`w-14 h-14 rounded-lg overflow-hidden border-2 ${
                                        selectedImageIdx === idx ? 'border-[#10271D]' : 'border-transparent opacity-70'
                                    }`}
                                >
                                    <img src={src} alt="" className="w-full h-full object-cover" />
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                <div>
                    <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">Poster Tagline</label>
                    <input
                        value={tagline}
                        onChange={(e) => setTagline(e.target.value)}
                        className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-sm"
                        placeholder="Handcrafted in India"
                    />
                </div>

                <div>
                    <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">Call-To-Action Button Text</label>
                    <input
                        value={ctaText}
                        onChange={(e) => setCtaText(e.target.value)}
                        className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-sm"
                        placeholder="Buy Now"
                    />
                </div>

                <div className="pt-2 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <button
                        type="button"
                        onClick={() => downloadPoster('image/png', 'png')}
                        className="rounded-full bg-[#10271D] text-white py-2.5 px-4 text-xs font-semibold inline-flex items-center justify-center gap-1.5 hover:bg-[#2E4F3E]"
                    >
                        <Download size={14} /> Download PNG
                    </button>
                    <button
                        type="button"
                        onClick={() => downloadPoster('image/jpeg', 'jpg')}
                        className="rounded-full border border-[#10271D] text-[#10271D] py-2.5 px-4 text-xs font-semibold inline-flex items-center justify-center gap-1.5 hover:bg-[#FCF9F8]"
                    >
                        <Download size={14} /> Download JPG
                    </button>
                </div>
                <button
                    type="button"
                    disabled={saving}
                    onClick={saveToLibrary}
                    className="w-full rounded-full bg-[#765438] text-white py-2.5 px-4 text-xs font-semibold inline-flex items-center justify-center gap-1.5 hover:bg-[#5E412A] disabled:opacity-60"
                >
                    <Save size={14} /> {saving ? 'Saving Poster...' : 'Save Poster to Media Library'}
                </button>
            </div>

            <div className="lg:col-span-7 bg-[#F5EFE8] rounded-2xl border border-[#E6DDD0] p-5 flex flex-col items-center justify-center">
                <div className="text-xs font-semibold text-[#5C5249] mb-3 flex items-center gap-1.5">
                    <ImageIcon size={14} /> Live Canvas Preview ({format.width} × {format.height}px)
                </div>
                <canvas
                    ref={canvasRef}
                    className="max-w-full max-h-[540px] rounded-xl shadow-lg border border-[#D9CBB8] bg-white"
                    style={{ aspectRatio: `${format.width} / ${format.height}` }}
                />
            </div>
        </div>
    );
}
