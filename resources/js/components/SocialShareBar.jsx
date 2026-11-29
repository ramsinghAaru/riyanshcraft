import React, { useState } from 'react';
import { Check, Copy, Share2 } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

export default function SocialShareBar({
    url,
    title = 'RIYANSH LIVING — Handcrafted Indian Decor',
    description = '',
    image = '',
    compact = false,
}) {
    const { notify } = useAuth();
    const [copied, setCopied] = useState(false);

    const shareUrl = url || (typeof window !== 'undefined' ? window.location.href : '');
    const shareText = description ? `${title} — ${description}` : title;
    const encodedUrl = encodeURIComponent(shareUrl);
    const encodedText = encodeURIComponent(shareText);
    const encodedMedia = encodeURIComponent(
        image
            ? (image.startsWith('http') ? image : `${typeof window !== 'undefined' ? window.location.origin : ''}${image}`)
            : ''
    );

    const channels = [
        {
            name: 'WhatsApp',
            href: `https://wa.me/?text=${encodeURIComponent(`${shareText} ${shareUrl}`)}`,
            bg: 'bg-[#10271D] text-white hover:bg-[#263D32]',
        },
        {
            name: 'Facebook',
            href: `https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}`,
            bg: 'bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] hover:border-[#10271D]',
        },
        {
            name: 'X',
            href: `https://twitter.com/intent/tweet?url=${encodedUrl}&text=${encodedText}`,
            bg: 'bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] hover:border-[#10271D]',
        },
        {
            name: 'LinkedIn',
            href: `https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}`,
            bg: 'bg-[#F6F3F2] border border-[#E9DFD0] text-[#1B1C1C] hover:border-[#10271D]',
        },
        {
            name: 'Pinterest',
            href: `https://pinterest.com/pin/create/button/?url=${encodedUrl}&media=${encodedMedia}&description=${encodedText}`,
            bg: 'bg-[#FFDCC2]/75 border border-[#765438]/25 text-[#5F4026] hover:bg-[#FFDCC2]',
        },
    ];

    const copyLink = async () => {
        try {
            if (navigator?.clipboard?.writeText) {
                await navigator.clipboard.writeText(shareUrl);
            }
            setCopied(true);
            notify('Share link copied to clipboard!');
            setTimeout(() => setCopied(false), 2000);
        } catch {
            notify('Copy failed. Please copy the browser URL.', 'error');
        }
    };

    const nativeShare = async () => {
        if (typeof navigator !== 'undefined' && navigator.share) {
            try {
                await navigator.share({ title, text: shareText, url: shareUrl });
                return;
            } catch {
                // fallback to clipboard
            }
        }
        copyLink();
    };

    return (
        <div className={compact ? 'flex flex-wrap items-center gap-1.5' : 'artisanal-card rounded-lg p-4 space-y-2.5'}>
            {!compact && (
                <div className="flex items-center justify-between gap-2">
                    <span className="text-[11px] font-semibold uppercase tracking-[0.12em] text-[#765438] flex items-center gap-1.5">
                        <Share2 className="w-3.5 h-3.5" /> Share Craft &amp; Studio
                    </span>
                    <span className="text-[10px] text-[#727974]">Social &amp; WhatsApp Ready</span>
                </div>
            )}
            <div className="flex flex-wrap items-center gap-1.5">
                {channels.map((c) => (
                    <a
                        key={c.name}
                        href={c.href}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={`px-2.5 py-1.5 rounded text-[11px] font-semibold transition ${c.bg}`}
                    >
                        {c.name}
                    </a>
                ))}
                <button
                    type="button"
                    onClick={copyLink}
                    className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded border border-[#E9DFD0] bg-white text-[11px] font-semibold text-[#1B1C1C] hover:border-[#10271D] transition"
                >
                    {copied ? <Check className="w-3 h-3 text-[#10271D]" /> : <Copy className="w-3 h-3 text-[#765438]" />}
                    <span>{copied ? 'Copied' : 'Copy Link'}</span>
                </button>
                {typeof navigator !== 'undefined' && typeof navigator.share === 'function' && (
                    <button
                        type="button"
                        onClick={nativeShare}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded border border-[#10271D] text-[11px] font-semibold text-[#10271D] hover:bg-[#10271D] hover:text-white transition"
                    >
                        <Share2 className="w-3 h-3" /> Share
                    </button>
                )}
            </div>
        </div>
    );
}
