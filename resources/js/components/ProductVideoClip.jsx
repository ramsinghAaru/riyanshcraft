import React, { useEffect, useState } from 'react';
import { Pause, Play, Volume2, VolumeX } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

export default function ProductVideoClip({ product, images = [] }) {
    const { platform } = useAuth() || {};
    const categoryLabel = product?.category?.name || 'Curated Artisan Collection';
    const slides = images.length > 0
        ? images.map((img, i) => ({
            src: img.image_path,
            caption: [
                `${product?.name || 'Handcrafted Edition'} • ${categoryLabel}`,
                `Fine Finish & Multi-Point Quality Check • Crafted for Daily Living`,
                `${product?.shop?.name || 'Verified Seller Studio'} • Pan-India Insured Dispatch`,
                `${platform?.marketplace_name || 'RIYANSH LIVING'} • Curated Multi-Category Marketplace`,
            ][i % 4],
        }))
        : [{ src: '/images/craft-placeholder.svg', caption: product?.name || 'RIYANSH LIVING Collection' }];

    const [playing, setPlaying] = useState(true);
    const [muted, setMuted] = useState(true);
    const [tick, setTick] = useState(0); // 0 to 160 (16s clip)
    const durationTicks = 160;

    useEffect(() => {
        if (!playing) return undefined;
        const timer = setInterval(() => {
            setTick((prev) => (prev + 1) % durationTicks);
        }, 100);
        return () => clearInterval(timer);
    }, [playing]);

    const slideIndex = Math.min(slides.length - 1, Math.floor((tick / durationTicks) * slides.length));
    const slideProgress = ((tick % (durationTicks / slides.length)) / (durationTicks / slides.length));
    const scale = 1 + slideProgress * 0.09;
    const currentSeconds = Math.floor(tick / 10);
    const totalSeconds = Math.floor(durationTicks / 10);

    // If a real uploaded MP4/WebM file is present, render native HTML5 video player
    if (product?.video_path && /\.(mp4|webm|mov)(\?.*)?$/i.test(product.video_path)) {
        return (
            <div className="relative w-full h-full bg-black flex items-center justify-center">
                <video
                    src={product.video_path}
                    controls
                    autoPlay
                    muted
                    playsInline
                    className="w-full h-full object-contain"
                />
            </div>
        );
    }

    return (
        <div className="relative w-full h-full bg-[#1C1713] overflow-hidden select-none">
            <img
                src={slides[slideIndex].src}
                alt={slides[slideIndex].caption}
                style={{ transform: `scale(${scale.toFixed(3)})`, transition: 'transform 120ms linear' }}
                className="w-full h-full object-cover opacity-95"
            />

            {/* Top Brand Watermark */}
            <div className="absolute top-3 left-3 right-3 flex items-center justify-between pointer-events-none">
                <div className="bg-white/95 backdrop-blur px-2.5 py-1 rounded-lg shadow flex items-center gap-2">
                    <img src={platform?.brand_logo_url || '/images/riyansh-logo.png'} alt={platform?.marketplace_name || 'RIYANSH LIVING'} className="h-6 w-auto object-contain" />
                </div>
                <span className="bg-black/65 text-white text-[11px] font-semibold px-2.5 py-1 rounded-full">
                    PRODUCT VIDEO CLIP • HD
                </span>
            </div>

            {/* Bottom Caption + Video Controls */}
            <div className="absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/85 via-black/45 to-transparent p-4 text-white space-y-2.5">
                <div className="text-xs sm:text-sm font-medium tracking-wide">
                    {slides[slideIndex].caption}
                </div>

                {/* Scrubber */}
                <div
                    onClick={(e) => {
                        const rect = e.currentTarget.getBoundingClientRect();
                        const ratio = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
                        setTick(Math.floor(ratio * durationTicks));
                    }}
                    className="h-1.5 w-full bg-white/30 rounded-full cursor-pointer overflow-hidden"
                >
                    <div
                        className="h-full bg-[#D9CBB8] rounded-full"
                        style={{ width: `${(tick / durationTicks) * 100}%` }}
                    />
                </div>

                <div className="flex items-center justify-between text-xs">
                    <div className="flex items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setPlaying(!playing)}
                            className="p-1.5 rounded-full bg-white/20 hover:bg-white/30"
                            aria-label={playing ? 'Pause video' : 'Play video'}
                        >
                            {playing ? <Pause className="w-3.5 h-3.5" /> : <Play className="w-3.5 h-3.5" />}
                        </button>
                        <span>
                            0:{String(currentSeconds).padStart(2, '0')} / 0:{String(totalSeconds).padStart(2, '0')}
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setMuted(!muted)}
                        className="p-1.5 rounded-full bg-white/20 hover:bg-white/30"
                        aria-label="Toggle sound"
                    >
                        {muted ? <VolumeX className="w-3.5 h-3.5" /> : <Volume2 className="w-3.5 h-3.5" />}
                    </button>
                </div>
            </div>
        </div>
    );
}
