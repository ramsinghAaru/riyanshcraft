import React, { useEffect, useState } from 'react';
import {
    Check,
    Copy,
    Download,
    ExternalLink,
    Share2,
    Sparkles,
    Video,
    X,
} from 'lucide-react';
import { FacebookIcon, InstagramIcon, WhatsAppIcon, XBrandIcon, YouTubeIcon } from './SocialBrandIcons';
import api, { formatINR, getWebsitePrices } from '../../api/client';

export default function PromoteProductModal({ product, isOpen, onClose, onOpenHubTab, notify }) {
    const [copied, setCopied] = useState(false);
    const [loadingShare, setLoadingShare] = useState(false);
    const [caption, setCaption] = useState('');
    const [hashtags, setHashtags] = useState('#RiyanshLiving #HandmadeInIndia #HomeDecor');
    const [trackedUrl, setTrackedUrl] = useState('');

    useEffect(() => {
        if (!isOpen || !product) return;
        const { websiteSale } = getWebsitePrices(product);
        const directUrl = `${window.location.origin}/products/${product.slug}`;
        setTrackedUrl(directUrl);
        setCaption(
            `Discover ${product.name} — Handcrafted Indian decor now at ${formatINR(websiteSale)} on RIYANSH LIVING.\nShop directly: ${directUrl}`
        );
    }, [isOpen, product?.id]);

    if (!isOpen || !product) return null;

    const { websiteSale: sale, websiteMrp: regular, discountPct: discountPercent } = getWebsitePrices(product);
    const primaryImage =
        product.primary_image ||
        product.images?.[0]?.image_path ||
        '/images/riyansh-craft-studio-logo.png';
    const productUrl = trackedUrl || `${window.location.origin}/products/${product.slug}`;

    const recordAndLaunch = async (platform) => {
        setLoadingShare(true);
        try {
            const { data } = await api.post('/admin/social/quick-share', {
                product_id: product.id,
                platform,
                caption,
            });
            const urls = data.free_share_urls || {};
            const finalTracked = data.tracked_url || productUrl;
            setTrackedUrl(finalTracked);

            if (platform === 'copy_link') {
                await navigator.clipboard.writeText(finalTracked);
                setCopied(true);
                setTimeout(() => setCopied(false), 2000);
                notify?.('Tracked product link copied!');
                return;
            }
            if (platform === 'facebook' && urls.facebook) {
                window.open(urls.facebook, '_blank', 'noopener,noreferrer');
                notify?.('Opened Facebook Share Dialog & logged share.');
                return;
            }
            if (platform === 'whatsapp' && urls.whatsapp) {
                window.open(urls.whatsapp, '_blank', 'noopener,noreferrer');
                notify?.('Opened WhatsApp share & logged share.');
                return;
            }
            if (platform === 'x' && urls.x) {
                window.open(urls.x, '_blank', 'noopener,noreferrer');
                notify?.('Opened X share intent & logged share.');
                return;
            }
            if (platform === 'instagram') {
                await navigator.clipboard.writeText(`${caption}\n\n${hashtags}`);
                notify?.('Instagram caption & hashtags copied! Download the poster or open Social Post Creator to publish.', 'success');
                return;
            }
            if (platform === 'youtube') {
                await navigator.clipboard.writeText(`${product.name} | ${caption}\n\n${hashtags}`);
                notify?.('YouTube title, description & hashtags copied! Opening Video Promotion studio.');
                onClose?.();
                onOpenHubTab?.('videos', product);
            }
        } catch (err) {
            notify?.(err.response?.data?.message || 'Unable to log social share right now.', 'error');
        } finally {
            setLoadingShare(false);
        }
    };

    const downloadImage = async () => {
        try {
            const a = document.createElement('a');
            a.href = primaryImage;
            a.download = `${product.slug || 'product'}-promo.jpg`;
            a.target = '_blank';
            a.click();
            notify?.('Product promotional image download triggered.');
        } catch {
            notify?.('Right-click the image to save.', 'error');
        }
    };

    return (
        <div className="fixed inset-0 z-50 bg-black/55 backdrop-blur-xs flex items-center justify-center p-4">
            <div className="bg-white w-full max-w-3xl rounded-3xl border border-[#E6DDD0] shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
                <div className="px-6 py-4 bg-[#10271D] text-white flex items-center justify-between">
                    <div className="flex items-center gap-2.5">
                        <Share2 size={18} className="text-[#E9DFD0]" />
                        <div>
                            <h3 className="font-serif text-lg font-bold">Admin Social Product Promotion</h3>
                            <p className="text-[11px] text-[#DCEAD8]">
                                Promote on official marketplace social channels — links open the live product page on RIYANSH LIVING
                            </p>
                        </div>
                    </div>
                    <button type="button" onClick={onClose} className="p-1.5 rounded-full hover:bg-white/15">
                        <X size={18} />
                    </button>
                </div>

                <div className="p-6 overflow-y-auto space-y-5">
                    {/* Product Summary */}
                    <div className="flex flex-col sm:flex-row gap-4 bg-[#FCF9F8] rounded-2xl border border-[#E6DDD0] p-4">
                        <img
                            src={primaryImage}
                            alt={product.name}
                            className="w-28 h-28 rounded-xl object-cover border border-[#D9CBB8] shrink-0"
                        />
                        <div className="flex-1 min-w-0">
                            <h4 className="font-serif text-xl font-bold text-[#10271D] truncate">{product.name}</h4>
                            <div className="mt-1 flex flex-wrap items-center gap-2">
                                <span className="text-lg font-bold text-[#765438]">{formatINR(sale)}</span>
                                {regular > sale && (
                                    <span className="text-xs line-through text-[#8B8178]">{formatINR(regular)}</span>
                                )}
                                {discountPercent > 0 && (
                                    <span className="px-2 py-0.5 rounded-full bg-[#E8F5E9] text-[#2E4F3E] text-[11px] font-bold">
                                        {discountPercent}% OFF
                                    </span>
                                )}
                            </div>
                            <p className="mt-1.5 text-xs text-[#5C5249] line-clamp-2">
                                {product.short_description || (product.description || '').replace(/<[^>]+>/g, '') || 'Authentic Indian handcrafted product.'}
                            </p>
                            <div className="mt-2.5 flex flex-wrap items-center gap-2">
                                <a
                                    href={`/products/${product.slug}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-xs font-semibold text-[#10271D] underline inline-flex items-center gap-1"
                                >
                                    Open Product Page <ExternalLink size={12} />
                                </a>
                                <button
                                    type="button"
                                    onClick={downloadImage}
                                    className="text-xs font-semibold px-3 py-1 rounded-full border border-[#D9CBB8] bg-white hover:bg-[#F5EFE8] inline-flex items-center gap-1"
                                >
                                    <Download size={12} /> Download Product Image
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Product URL Copy */}
                    <div>
                        <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">
                            Tracked Product URL
                        </label>
                        <div className="flex gap-2">
                            <input
                                readOnly
                                value={productUrl}
                                className="flex-1 rounded-xl border border-[#D9CBB8] bg-[#FCF9F8] px-3.5 py-2 text-xs text-[#3F3A35]"
                            />
                            <button
                                type="button"
                                disabled={loadingShare}
                                onClick={() => recordAndLaunch('copy_link')}
                                className="rounded-xl bg-[#10271D] text-white px-4 py-2 text-xs font-semibold inline-flex items-center gap-1.5 hover:bg-[#2E4F3E]"
                            >
                                {copied ? <Check size={14} /> : <Copy size={14} />}
                                {copied ? 'Copied!' : 'Copy Product Link'}
                            </button>
                        </div>
                    </div>

                    {/* Editable Promotional Caption */}
                    <div>
                        <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-1.5">
                            Quick Promotional Caption & Hashtags
                        </label>
                        <textarea
                            rows={3}
                            value={caption}
                            onChange={(e) => setCaption(e.target.value)}
                            className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2.5 text-sm"
                        />
                        <input
                            value={hashtags}
                            onChange={(e) => setHashtags(e.target.value)}
                            className="mt-2 w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-xs text-[#5C5249]"
                        />
                    </div>

                    {/* Platform Share Buttons */}
                    <div>
                        <label className="text-xs font-semibold uppercase tracking-wider text-[#5C5249] block mb-2">
                            Share Directly on Social Platforms
                        </label>
                        <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                            <button
                                type="button"
                                disabled={loadingShare}
                                onClick={() => recordAndLaunch('facebook')}
                                className="rounded-2xl border border-[#D9CBB8] p-3 text-xs font-semibold text-[#1877F2] hover:bg-[#F0F6FF] flex flex-col items-center gap-1.5"
                            >
                                <FacebookIcon size={20} /> Facebook Share
                            </button>
                            <button
                                type="button"
                                disabled={loadingShare}
                                onClick={() => recordAndLaunch('whatsapp')}
                                className="rounded-2xl border border-[#D9CBB8] p-3 text-xs font-semibold text-[#128C7E] hover:bg-[#EFFAF4] flex flex-col items-center gap-1.5"
                            >
                                <WhatsAppIcon size={20} /> WhatsApp Share
                            </button>
                            <button
                                type="button"
                                disabled={loadingShare}
                                onClick={() => recordAndLaunch('instagram')}
                                className="rounded-2xl border border-[#D9CBB8] p-3 text-xs font-semibold text-[#C13584] hover:bg-[#FDF2F8] flex flex-col items-center gap-1.5"
                            >
                                <InstagramIcon size={20} /> Instagram Copy
                            </button>
                            <button
                                type="button"
                                disabled={loadingShare}
                                onClick={() => recordAndLaunch('x')}
                                className="rounded-2xl border border-[#D9CBB8] p-3 text-xs font-semibold text-[#1B1C1C] hover:bg-[#F4F4F5] flex flex-col items-center gap-1.5"
                            >
                                <XBrandIcon size={20} /> X Share
                            </button>
                            <button
                                type="button"
                                disabled={loadingShare}
                                onClick={() => recordAndLaunch('youtube')}
                                className="rounded-2xl border border-[#D9CBB8] p-3 text-xs font-semibold text-[#CC0000] hover:bg-[#FEF2F2] flex flex-col items-center gap-1.5"
                            >
                                <YouTubeIcon size={20} /> YouTube Promo
                            </button>
                        </div>
                    </div>

                    {/* Deep Links into Studio Tools */}
                    <div className="pt-2 border-t border-[#E6DDD0] flex flex-wrap gap-2.5 justify-between items-center">
                        <span className="text-[11px] text-[#6B6259]">
                            Need AI captions in Hindi/English, a branded PNG/JPG poster, or a product reel video?
                        </span>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    onClose?.();
                                    onOpenHubTab?.('posters', product);
                                }}
                                className="rounded-full border border-[#765438] text-[#765438] px-4 py-2 text-xs font-semibold hover:bg-[#FCF9F8] inline-flex items-center gap-1.5"
                            >
                                <Sparkles size={13} /> Design Poster
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    onClose?.();
                                    onOpenHubTab?.('videos', product);
                                }}
                                className="rounded-full border border-[#10271D] text-[#10271D] px-4 py-2 text-xs font-semibold hover:bg-[#EEF5F0] inline-flex items-center gap-1.5"
                            >
                                <Video size={13} /> Video Studio
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    onClose?.();
                                    onOpenHubTab?.('creator', product);
                                }}
                                className="rounded-full bg-[#10271D] text-white px-4 py-2 text-xs font-semibold hover:bg-[#2E4F3E] inline-flex items-center gap-1.5"
                            >
                                Open AI Post Creator
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
