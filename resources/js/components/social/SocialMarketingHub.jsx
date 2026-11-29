import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
    BarChart3,
    Bot,
    CheckCircle2,
    Copy,
    ExternalLink,
    Film,
    History,
    Image as ImageIcon,
    Link2,
    MousePointerClick,
    RefreshCw,
    Save,
    Send,
    Settings,
    Share2,
    Shield,
    Sparkles,
    Trash2,
    Unlink,
    Upload,
    Video,
} from 'lucide-react';
import api, { formatINR, formatIST } from '../../api/client';
import PosterGeneratorCanvas from './PosterGeneratorCanvas';
import { FacebookIcon, InstagramIcon, WhatsAppIcon, XBrandIcon, YouTubeIcon } from './SocialBrandIcons';

const SUBTABS = [
    ['accounts', 'My Social Accounts', Link2],
    ['promote', 'Promote Products', Share2],
    ['creator', 'Social Media Post Creator', Sparkles],
    ['posters', 'Promotional Posters', ImageIcon],
    ['videos', 'Video Promotion', Video],
    ['history', 'Post History', History],
    ['analytics', 'Share Analytics', BarChart3],
    ['ai_settings', 'Gemini AI & Ollama Settings', Settings],
];

const PLATFORM_META = {
    facebook: { label: 'Facebook', icon: FacebookIcon, color: 'text-[#1877F2]', bg: 'bg-[#EFF6FF]' },
    instagram: { label: 'Instagram', icon: InstagramIcon, color: 'text-[#C13584]', bg: 'bg-[#FDF2F8]' },
    youtube: { label: 'YouTube', icon: YouTubeIcon, color: 'text-[#DC2626]', bg: 'bg-[#FEF2F2]' },
    whatsapp: { label: 'WhatsApp', icon: WhatsAppIcon, color: 'text-[#128C7E]', bg: 'bg-[#ECFDF5]' },
    x: { label: 'X (Twitter)', icon: XBrandIcon, color: 'text-[#1B1C1C]', bg: 'bg-[#F4F4F5]' },
};

export default function SocialMarketingHub({ initialSubTab = 'promote', initialProduct = null, onPromoteProductModal, notify }) {
    const [subTab, setSubTab] = useState(initialSubTab || 'promote');
    const [loading, setLoading] = useState(false);

    // Core datasets
    const [accounts, setAccounts] = useState([]);
    const [providers, setProviders] = useState({});
    const [videoCaps, setVideoCaps] = useState({ ffmpeg_available: false, browser_recorder_supported: true });
    const [products, setProducts] = useState([]);
    const [selectedProductId, setSelectedProductId] = useState(initialProduct?.id || '');
    const [mediaLibrary, setMediaLibrary] = useState([]);
    const [postsHistory, setPostsHistory] = useState([]);
    const [publishLogs, setPublishLogs] = useState([]);
    const [analytics, setAnalytics] = useState(null);

    // Admin Gemini AI & Ollama Settings
    const [aiSettings, setAiSettings] = useState({
        preferred_provider: 'auto',
        gemini_enabled: true,
        has_gemini_key: false,
        gemini_key_preview: '',
        gemini_api_key: '',
        gemini_model: 'gemini-2.5-flash',
        ollama_enabled: true,
        ollama_url: 'http://127.0.0.1:11434',
        ollama_model: 'llama3.2',
    });
    const [savingAiSettings, setSavingAiSettings] = useState(false);
    const [testingGemini, setTestingGemini] = useState(false);

    // Post Creator state
    const [aiTone, setAiTone] = useState('warm');
    const [aiProviderChoice, setAiProviderChoice] = useState('auto');
    const [aiGenerating, setAiGenerating] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [lastPostResult, setLastPostResult] = useState(null);
    const [postForm, setPostForm] = useState({
        title: '',
        caption_en: '',
        caption_hi: '',
        hashtags: '#RiyanshLiving #HandmadeInIndia #IndianArtisan',
        video_script: '',
        cta_text: 'Buy Now',
        ai_provider: 'manual',
        platforms: ['facebook', 'whatsapp'],
        media_id: '',
    });

    // Video Studio state
    const [videoFile, setVideoFile] = useState(null);
    const [videoUploading, setVideoUploading] = useState(false);
    const [videoSynthesizing, setVideoSynthesizing] = useState(false);
    const [browserRecording, setBrowserRecording] = useState(false);
    const [videoAspect, setVideoAspect] = useState('9:16');
    const videoCanvasRef = useRef(null);

    useEffect(() => {
        if (initialSubTab) setSubTab(initialSubTab);
    }, [initialSubTab]);

    useEffect(() => {
        if (initialProduct?.id) setSelectedProductId(String(initialProduct.id));
    }, [initialProduct?.id]);

    const selectedProduct = useMemo(
        () => products.find((p) => String(p.id) === String(selectedProductId)) || products[0] || null,
        [products, selectedProductId]
    );

    const loadBaseData = async () => {
        setLoading(true);
        try {
            const [accRes, prodRes, mediaRes] = await Promise.all([
                api.get('/admin/social/accounts'),
                api.get('/admin/social/products'),
                api.get('/admin/social/media'),
            ]);
            setAccounts(accRes.data.accounts || []);
            setProviders(accRes.data.providers || {});
            setVideoCaps(accRes.data.video_capabilities || {});
            if (accRes.data.ai_settings) {
                setAiSettings((prev) => ({ ...prev, ...accRes.data.ai_settings, gemini_api_key: '' }));
                setAiProviderChoice(accRes.data.ai_settings.preferred_provider || 'auto');
            }
            const prods = prodRes.data.data || [];
            setProducts(prods);
            if (!selectedProductId && prods.length > 0) {
                setSelectedProductId(String(prods[0].id));
            }
            setMediaLibrary(mediaRes.data.data || []);
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not load Admin social marketing hub.', 'error');
        } finally {
            setLoading(false);
        }
    };

    const loadHistoryAndAnalytics = async () => {
        try {
            const [histRes, statRes] = await Promise.all([
                api.get('/admin/social/posts/history'),
                api.get('/admin/social/analytics'),
            ]);
            setPostsHistory(histRes.data.posts || []);
            setPublishLogs(histRes.data.logs || []);
            setAnalytics(statRes.data || null);
        } catch {
            // ignore secondary fetch errors
        }
    };

    useEffect(() => {
        loadBaseData();
        loadHistoryAndAnalytics();
    }, []);

    useEffect(() => {
        if (subTab === 'history' || subTab === 'analytics') {
            loadHistoryAndAnalytics();
        }
    }, [subTab]);

    const handleConnectOAuth = async (provider) => {
        try {
            const { data } = await api.get(`/admin/social/oauth/${provider}/authorize`);
            if (data.url) {
                window.location.href = data.url;
            }
        } catch (err) {
            notify?.(err.response?.data?.message || `OAuth setup required for ${provider}.`, 'error');
        }
    };

    const handleDisconnect = async (id) => {
        try {
            await api.delete(`/admin/social/accounts/${id}`);
            notify?.('Social account disconnected.');
            loadBaseData();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Failed to disconnect.', 'error');
        }
    };

    const handleRefreshToken = async (id) => {
        try {
            const { data } = await api.post(`/admin/social/accounts/${id}/refresh`);
            notify?.(data.message || 'Token status updated.');
            loadBaseData();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Reconnect needed.', 'error');
        }
    };

    const handleSaveAiSettings = async (e) => {
        e.preventDefault();
        setSavingAiSettings(true);
        try {
            const payload = {
                preferred_provider: aiSettings.preferred_provider,
                gemini_enabled: Boolean(aiSettings.gemini_enabled),
                gemini_model: aiSettings.gemini_model,
                ollama_enabled: Boolean(aiSettings.ollama_enabled),
                ollama_url: aiSettings.ollama_url,
                ollama_model: aiSettings.ollama_model,
            };
            if (aiSettings.gemini_api_key.trim() !== '') {
                payload.gemini_api_key = aiSettings.gemini_api_key.trim();
            }
            const { data } = await api.put('/admin/social/ai-settings', payload);
            setAiSettings((prev) => ({ ...prev, ...data.ai_settings, gemini_api_key: '' }));
            setAiProviderChoice(data.ai_settings.preferred_provider || 'auto');
            notify?.(data.message || 'Gemini & AI settings saved!');
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not save AI settings.', 'error');
        } finally {
            setSavingAiSettings(false);
        }
    };

    const handleTestGemini = async () => {
        setTestingGemini(true);
        try {
            const { data } = await api.post('/admin/social/ai-settings/test', {
                gemini_api_key: aiSettings.gemini_api_key.trim() || undefined,
                gemini_model: aiSettings.gemini_model,
            });
            notify?.(data.message || 'Gemini connected successfully!');
        } catch (err) {
            notify?.(err.response?.data?.message || 'Gemini connection test failed.', 'error');
        } finally {
            setTestingGemini(false);
        }
    };

    const handleGenerateAi = async () => {
        if (!selectedProduct) return;
        setAiGenerating(true);
        try {
            const { data } = await api.post('/admin/social/ai/generate', {
                product_id: selectedProduct.id,
                tone: aiTone,
                platform_focus: postForm.platforms[0] || 'all',
                ai_provider: aiProviderChoice,
            });
            setPostForm((prev) => ({
                ...prev,
                title: data.title || prev.title,
                caption_en: data.caption_en || prev.caption_en,
                caption_hi: data.caption_hi || prev.caption_hi,
                hashtags: data.hashtags || prev.hashtags,
                video_script: data.video_script || prev.video_script,
                cta_text: data.cta_text || prev.cta_text,
                ai_provider: data.ai_provider || 'template',
            }));
            const label = data.ai_provider === 'gemini'
                ? `Google Gemini (${data.model})`
                : data.ai_provider === 'ollama'
                    ? `Local Ollama (${data.model})`
                    : 'Smart Template Fallback';
            notify?.(`Promotional copy generated via ${label}!`);
        } catch (err) {
            notify?.(err.response?.data?.message || 'AI generation failed.', 'error');
        } finally {
            setAiGenerating(false);
        }
    };

    const togglePlatform = (plat) => {
        setPostForm((prev) => {
            const exists = prev.platforms.includes(plat);
            const next = exists ? prev.platforms.filter((p) => p !== plat) : [...prev.platforms, plat];
            return { ...prev, platforms: next.length ? next : [plat] };
        });
    };

    const handleCreatePost = async (publishMode) => {
        if (!selectedProduct) return;
        setPublishing(true);
        try {
            const { data } = await api.post('/admin/social/posts', {
                product_id: selectedProduct.id,
                ...postForm,
                media_id: postForm.media_id ? Number(postForm.media_id) : null,
                publish_mode: publishMode,
            });
            setLastPostResult(data);
            notify?.(data.message || 'Social promotional post saved!');
            loadHistoryAndAnalytics();
        } catch (err) {
            notify?.(err.response?.data?.message || 'Could not create social post.', 'error');
        } finally {
            setPublishing(false);
        }
    };

    const handleUploadVideo = async (e) => {
        e.preventDefault();
        if (!selectedProduct || !videoFile) return;
        setVideoUploading(true);
        try {
            const fd = new FormData();
            fd.append('product_id', String(selectedProduct.id));
            fd.append('media_type', 'promo_video');
            fd.append('format', videoAspect);
            fd.append('file', videoFile);
            const { data } = await api.post('/admin/social/media', fd);
            setMediaLibrary((prev) => [data.media, ...prev]);
            setVideoFile(null);
            notify?.('Promotional video uploaded & ready for YouTube / Reels!');
        } catch (err) {
            notify?.(err.response?.data?.message || 'Video upload failed.', 'error');
        } finally {
            setVideoUploading(false);
        }
    };

    const handleServerFfmpegSynthesize = async () => {
        if (!selectedProduct) return;
        setVideoSynthesizing(true);
        try {
            const { data } = await api.post('/admin/social/video/synthesize', {
                product_id: selectedProduct.id,
                aspect: videoAspect,
                seconds_per_slide: 3,
            });
            setMediaLibrary((prev) => [data.media, ...prev]);
            notify?.('MP4 video created with FFmpeg!');
        } catch (err) {
            notify?.(err.response?.data?.message || 'FFmpeg not available; use Browser Video Studio.', 'error');
        } finally {
            setVideoSynthesizing(false);
        }
    };

    const handleBrowserReelGenerate = async () => {
        if (!selectedProduct || !videoCanvasRef.current) return;
        if (typeof MediaRecorder === 'undefined') {
            notify?.('Your browser does not support MediaRecorder video synthesis.', 'error');
            return;
        }

        setBrowserRecording(true);
        try {
            const canvas = videoCanvasRef.current;
            const [w, h] = videoAspect === '16:9' ? [1280, 720] : videoAspect === '1:1' ? [720, 720] : [720, 1280];
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');

            const srcs = (selectedProduct.images || []).map((i) => i.image_path).filter(Boolean);
            if (srcs.length === 0 && selectedProduct.primary_image) srcs.push(selectedProduct.primary_image);
            if (srcs.length === 0) srcs.push('/images/riyansh-craft-studio-logo.png');

            const loaded = await Promise.all(
                srcs.slice(0, 4).map(
                    (src) =>
                        new Promise((res) => {
                            const im = new Image();
                            im.crossOrigin = 'anonymous';
                            im.onload = () => res(im);
                            im.onerror = () => res(null);
                            im.src = src;
                        })
                )
            );
            const validImgs = loaded.filter(Boolean);

            const stream = canvas.captureStream(24);
            const mimeType = MediaRecorder.isTypeSupported('video/webm;codecs=vp9') ? 'video/webm;codecs=vp9' : 'video/webm';
            const recorder = new MediaRecorder(stream, { mimeType });
            const chunks = [];
            recorder.ondataavailable = (ev) => ev.data.size > 0 && chunks.push(ev.data);

            const finished = new Promise((resolve) => {
                recorder.onstop = () => resolve(new Blob(chunks, { type: 'video/webm' }));
            });

            recorder.start();
            const totalFrames = 144;
            for (let frame = 0; frame < totalFrames; frame++) {
                ctx.fillStyle = '#10271D';
                ctx.fillRect(0, 0, w, h);

                if (validImgs.length > 0) {
                    const img = validImgs[Math.floor((frame / totalFrames) * validImgs.length) % validImgs.length];
                    const zoom = 1 + 0.06 * ((frame % 48) / 48);
                    const scale = Math.max(w / img.width, (h * 0.72) / img.height) * zoom;
                    const dw = img.width * scale;
                    const dh = img.height * scale;
                    ctx.drawImage(img, (w - dw) / 2, (h * 0.72 - dh) / 2, dw, dh);
                }

                ctx.fillStyle = 'rgba(16, 39, 29, 0.92)';
                ctx.fillRect(0, h * 0.72, w, h * 0.28);
                ctx.fillStyle = '#E9DFD0';
                ctx.font = 'bold 24px "Plus Jakarta Sans", sans-serif';
                ctx.fillText('RIYANSH LIVING', 40, h * 0.72 + 44);
                ctx.fillStyle = '#FFFFFF';
                ctx.font = 'bold 34px Georgia, serif';
                ctx.fillText(selectedProduct.name.slice(0, 32), 40, h * 0.72 + 94);
                ctx.fillStyle = '#F5D692';
                ctx.font = 'bold 38px "Plus Jakarta Sans", sans-serif';
                ctx.fillText(`${formatINR(selectedProduct.website_sale_price)}  •  Buy Now`, 40, h * 0.72 + 148);

                await new Promise((r) => setTimeout(r, 40));
            }
            recorder.stop();
            const blob = await finished;

            const fd = new FormData();
            fd.append('product_id', String(selectedProduct.id));
            fd.append('media_type', 'promo_video');
            fd.append('format', `${videoAspect}-webm`);
            fd.append('file', blob, `${selectedProduct.slug || 'promo'}-reel.webm`);
            const { data } = await api.post('/admin/social/media', fd);
            setMediaLibrary((prev) => [data.media, ...prev]);
            notify?.('Promotional reel video rendered & saved to Media Library!');
        } catch (err) {
            notify?.(err.response?.data?.message || 'Browser video synthesis failed.', 'error');
        } finally {
            setBrowserRecording(false);
        }
    };

    const promoVideos = mediaLibrary.filter((m) => m.media_type === 'promo_video');
    const savedPosters = mediaLibrary.filter((m) => m.media_type === 'poster_image');

    return (
        <div className="space-y-6">
            {/* Header + Active Product Selector */}
            <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-[#765438]">
                        <Share2 size={14} /> Super Admin Official Social & Gemini AI Studio
                    </div>
                    <h2 className="font-serif text-2xl font-bold text-[#10271D] mt-0.5">
                        Social Media Marketing &amp; Gemini AI
                    </h2>
                    <p className="text-xs text-[#6B6259] mt-0.5">
                        Admin-only suite to promote published marketplace products across your official Facebook, Instagram, YouTube, WhatsApp &amp; X channels using Google Gemini AI.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <div className="min-w-[260px]">
                        <label className="text-[10px] font-bold uppercase tracking-wider text-[#5C5249] block mb-1">
                            Active Marketplace Product
                        </label>
                        <select
                            value={selectedProduct?.id || ''}
                            onChange={(e) => setSelectedProductId(e.target.value)}
                            className="w-full rounded-xl border border-[#D9CBB8] px-3 py-2 text-xs font-semibold bg-[#FCF9F8]"
                        >
                            {products.length === 0 ? (
                                <option value="">No active published products yet</option>
                            ) : (
                                products.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name} ({formatINR(p.website_sale_price)})
                                    </option>
                                ))
                            )}
                        </select>
                    </div>
                    <button
                        type="button"
                        onClick={() => { loadBaseData(); loadHistoryAndAnalytics(); }}
                        className="mt-4 px-3.5 py-2 rounded-xl border border-[#D9CBB8] text-xs font-semibold hover:bg-[#FCF9F8] inline-flex items-center gap-1.5"
                    >
                        <RefreshCw size={13} className={loading ? 'animate-spin' : ''} /> Refresh
                    </button>
                </div>
            </div>

            {/* Sub-Navigation */}
            <div className="flex flex-wrap gap-2">
                {SUBTABS.map(([key, label, Icon]) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setSubTab(key)}
                        className={`px-4 py-2.5 rounded-full text-xs font-semibold inline-flex items-center gap-2 border transition ${
                            subTab === key
                                ? 'bg-[#10271D] text-white border-[#10271D] shadow-xs'
                                : 'bg-white text-[#3F3A35] border-[#E6DDD0] hover:border-[#765438]'
                        }`}
                    >
                        <Icon size={14} /> {label}
                    </button>
                ))}
            </div>

            {/* 1. MY SOCIAL ACCOUNTS */}
            {subTab === 'accounts' && (
                <div className="space-y-5">
                    <div className="bg-[#EEF5F0] border border-[#CFE2D5] rounded-2xl p-4 flex items-start gap-3 text-xs text-[#10271D]">
                        <Shield size={18} className="shrink-0 mt-0.5 text-[#2E4F3E]" />
                        <div>
                            <strong>Admin OAuth Security:</strong> Connect your official brand accounts without sharing passwords. OAuth tokens are encrypted at rest with AES-256 Laravel Crypt, and free instant sharing dialogs work even without OAuth credentials.
                        </div>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {[
                            { key: 'meta', title: 'Meta (Facebook Pages + Instagram)', desc: 'Publish directly to official Facebook Pages & Instagram Professional accounts.' },
                            { key: 'youtube', title: 'YouTube (Google OAuth)', desc: 'Upload promotional product videos directly to your official YouTube channel.' },
                            { key: 'x', title: 'X (Twitter OAuth 2.0)', desc: 'Publish promotional posts & tracked product links via X API v2.' },
                        ].map((item) => {
                            const cfg = providers[item.key] || {};
                            const connectedList = accounts.filter((a) =>
                                item.key === 'meta'
                                    ? ['facebook', 'instagram'].includes(a.platform) && a.status === 'connected'
                                    : a.platform === item.key && a.status === 'connected'
                            );
                            return (
                                <div key={item.key} className="bg-white rounded-2xl border border-[#E6DDD0] p-5 flex flex-col justify-between space-y-4">
                                    <div>
                                        <div className="flex items-center justify-between gap-2">
                                            <h3 className="font-serif text-lg font-bold text-[#10271D]">{item.title}</h3>
                                            <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                                                cfg.configured ? 'bg-[#E8F5E9] text-[#2E4F3E]' : 'bg-[#FDF4E7] text-[#8B5A19]'
                                            }`}>
                                                {cfg.configured ? 'OAuth Ready' : 'Env Required'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-[#6B6259] mt-1.5">{item.desc}</p>
                                        {!cfg.configured && cfg.required_env && (
                                            <p className="mt-2 text-[11px] bg-[#FCF9F8] border border-[#E6DDD0] rounded-lg p-2 text-[#5C5249]">
                                                Configure <code>{cfg.required_env.join(', ')}</code> in <code>.env</code> for direct API publishing.
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() => handleConnectOAuth(item.key)}
                                            className="rounded-full bg-[#10271D] text-white px-4 py-2 text-xs font-semibold hover:bg-[#2E4F3E]"
                                        >
                                            {connectedList.length > 0 ? 'Reconnect / Add Account' : 'Connect via Official OAuth'}
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5">
                        <h3 className="font-serif text-lg font-bold text-[#10271D] mb-3">Connected Admin Social Accounts</h3>
                        {accounts.length === 0 ? (
                            <p className="text-sm text-[#6B6259]">
                                No OAuth accounts connected yet. Free Facebook Dialog, WhatsApp Share, Instagram Poster Download, X Intent, and YouTube Studio export work immediately!
                            </p>
                        ) : (
                            <div className="divide-y divide-[#F0E8DC]">
                                {accounts.map((acc) => {
                                    const meta = PLATFORM_META[acc.platform] || PLATFORM_META.facebook;
                                    const Icon = meta.icon;
                                    return (
                                        <div key={acc.id} className="py-3 flex flex-wrap items-center justify-between gap-3">
                                            <div className="flex items-center gap-3">
                                                <span className={`w-10 h-10 rounded-xl flex items-center justify-center ${meta.bg} ${meta.color}`}>
                                                    <Icon size={18} />
                                                </span>
                                                <div>
                                                    <div className="text-sm font-bold text-[#10271D]">
                                                        {acc.account_name || meta.label}
                                                        {acc.account_handle && <span className="text-xs font-normal text-[#6B6259] ml-1.5">({acc.account_handle})</span>}
                                                    </div>
                                                    <div className="text-[11px] text-[#6B6259]">
                                                        Status: <strong className={acc.status === 'connected' && !acc.is_expired ? 'text-[#2E4F3E]' : 'text-[#B91C1C]'}>{acc.is_expired ? 'expired' : acc.status}</strong>
                                                        {acc.token_expires_at && ` • Expires ${formatIST(acc.token_expires_at)}`}
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                {acc.status !== 'disconnected' && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleRefreshToken(acc.id)}
                                                            className="px-3 py-1.5 rounded-full border border-[#D9CBB8] text-xs font-semibold hover:bg-[#FCF9F8] inline-flex items-center gap-1"
                                                        >
                                                            <RefreshCw size={12} /> Check / Refresh
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDisconnect(acc.id)}
                                                            className="px-3 py-1.5 rounded-full border border-[#F2C6C2] text-[#B91C1C] text-xs font-semibold hover:bg-[#FEF2F2] inline-flex items-center gap-1"
                                                        >
                                                            <Unlink size={12} /> Disconnect
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* 2. PROMOTE PRODUCTS */}
            {subTab === 'promote' && (
                <div className="space-y-4">
                    {products.length === 0 ? (
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-8 text-center text-sm text-[#6B6259]">
                            No active published products found on the marketplace.
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                            {products.map((p) => (
                                <div key={p.id} className="bg-white rounded-2xl border border-[#E6DDD0] p-4 flex flex-col justify-between gap-4 hover:shadow-md transition">
                                    <div className="flex gap-3.5">
                                        <img
                                            src={p.primary_image || '/images/riyansh-craft-studio-logo.png'}
                                            alt={p.name}
                                            className="w-20 h-20 rounded-xl object-cover border border-[#E6DDD0] shrink-0"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <h3 className="font-serif text-base font-bold text-[#10271D] line-clamp-2">{p.name}</h3>
                                            {p.shop_name && <div className="text-[11px] text-[#6B6259] truncate">{p.shop_name}</div>}
                                            <div className="mt-1 flex items-center gap-2">
                                                <span className="text-sm font-bold text-[#765438]">{formatINR(p.website_sale_price)}</span>
                                                {p.discount_percent > 0 && (
                                                    <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-[#E8F5E9] text-[#2E4F3E]">
                                                        {p.discount_percent}% OFF
                                                    </span>
                                                )}
                                            </div>
                                            <div className="mt-1.5 text-[11px] text-[#6B6259] flex items-center gap-3">
                                                <span>Shares: <strong>{p.share_count}</strong></span>
                                                <span>Clicks: <strong>{p.click_count}</strong></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2">
                                        <button
                                            type="button"
                                            onClick={() => onPromoteProductModal?.(p)}
                                            className="rounded-full bg-[#10271D] text-white py-2 px-3 text-[11px] font-semibold hover:bg-[#2E4F3E]"
                                        >
                                            Promote Now
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => { setSelectedProductId(String(p.id)); setSubTab('posters'); }}
                                            className="rounded-full border border-[#D9CBB8] py-2 px-3 text-[11px] font-semibold hover:bg-[#FCF9F8]"
                                        >
                                            Poster
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => { setSelectedProductId(String(p.id)); setSubTab('creator'); }}
                                            className="rounded-full border border-[#765438] text-[#765438] py-2 px-3 text-[11px] font-semibold hover:bg-[#FCF9F8]"
                                        >
                                            Gemini AI Post
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* 3. SOCIAL MEDIA POST CREATOR */}
            {subTab === 'creator' && (
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div className="lg:col-span-7 bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#EFE8DC]">
                            <h3 className="font-serif text-xl font-bold text-[#10271D]">Compose Promotional Post</h3>
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    value={aiProviderChoice}
                                    onChange={(e) => setAiProviderChoice(e.target.value)}
                                    className="rounded-full border border-[#D9CBB8] px-3 py-1.5 text-xs bg-[#FCF9F8]"
                                >
                                    <option value="auto">Auto (Gemini → Ollama → Template)</option>
                                    <option value="gemini">Google Gemini AI</option>
                                    <option value="ollama">Local Ollama</option>
                                    <option value="template">Built-in Template</option>
                                </select>
                                <select
                                    value={aiTone}
                                    onChange={(e) => setAiTone(e.target.value)}
                                    className="rounded-full border border-[#D9CBB8] px-3 py-1.5 text-xs bg-[#FCF9F8]"
                                >
                                    <option value="warm">Warm Storytelling</option>
                                    <option value="festive">Festive Offer</option>
                                    <option value="minimal">Minimal Luxury</option>
                                    <option value="bold">Bold Conversion</option>
                                </select>
                                <button
                                    type="button"
                                    disabled={aiGenerating || !selectedProduct}
                                    onClick={handleGenerateAi}
                                    className="rounded-full bg-[#765438] text-white px-4 py-1.5 text-xs font-semibold hover:bg-[#5D412A] inline-flex items-center gap-1.5 disabled:opacity-60"
                                >
                                    <Sparkles size={13} /> {aiGenerating ? 'Generating...' : 'Generate AI Copy (EN + HI)'}
                                </button>
                            </div>
                        </div>

                        {!aiSettings.has_gemini_key && (
                            <div className="rounded-xl bg-[#FDF8F2] border border-[#E6D4BC] p-3 text-xs text-[#5C5249] flex flex-wrap items-center justify-between gap-2">
                                <span>Add your Google Gemini API Key to unlock Gemini AI generation.</span>
                                <button
                                    type="button"
                                    onClick={() => setSubTab('ai_settings')}
                                    className="px-3 py-1 rounded-full bg-[#10271D] text-white text-[11px] font-semibold"
                                >
                                    Configure Gemini Key
                                </button>
                            </div>
                        )}

                        <div>
                            <label className="text-xs font-semibold text-[#5C5249] block mb-1">Promotional Title</label>
                            <input
                                value={postForm.title}
                                onChange={(e) => setPostForm({ ...postForm, title: e.target.value })}
                                placeholder={selectedProduct ? `Showcase: ${selectedProduct.name}` : 'Post Title'}
                                className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-sm"
                            />
                        </div>

                        <div>
                            <div className="flex items-center justify-between mb-1">
                                <label className="text-xs font-semibold text-[#5C5249]">English Caption</label>
                                {postForm.ai_provider !== 'manual' && (
                                    <span className="text-[10px] px-2 py-0.5 rounded-full bg-[#EEF5F0] text-[#2E4F3E] font-bold uppercase">
                                        Generated via: {postForm.ai_provider}
                                    </span>
                                )}
                            </div>
                            <textarea
                                rows={4}
                                value={postForm.caption_en}
                                onChange={(e) => setPostForm({ ...postForm, caption_en: e.target.value })}
                                placeholder="Write or Gemini-generate your English promotional caption..."
                                className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-sm"
                            />
                        </div>

                        <div>
                            <label className="text-xs font-semibold text-[#5C5249] block mb-1">Hindi Promotional Caption (हिंदी कैप्शन)</label>
                            <textarea
                                rows={3}
                                value={postForm.caption_hi}
                                onChange={(e) => setPostForm({ ...postForm, caption_hi: e.target.value })}
                                placeholder="हिंदी प्रचार संदेश यहाँ लिखें या Gemini AI से जनरेट करें..."
                                className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-sm"
                            />
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">Hashtags</label>
                                <input
                                    value={postForm.hashtags}
                                    onChange={(e) => setPostForm({ ...postForm, hashtags: e.target.value })}
                                    className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">Attach Saved Poster / Video</label>
                                <select
                                    value={postForm.media_id}
                                    onChange={(e) => setPostForm({ ...postForm, media_id: e.target.value })}
                                    className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-xs bg-white"
                                >
                                    <option value="">Use Default Product Open Graph Preview</option>
                                    {mediaLibrary.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            [{m.media_type === 'promo_video' ? 'Video' : 'Poster'}] {m.product?.name || 'Asset'} ({m.format})
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div>
                            <label className="text-xs font-semibold text-[#5C5249] block mb-1">Short Video / Reel Script</label>
                            <textarea
                                rows={3}
                                value={postForm.video_script}
                                onChange={(e) => setPostForm({ ...postForm, video_script: e.target.value })}
                                placeholder="20-second Reel/Shorts hook & CTA script..."
                                className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div className="lg:col-span-5 space-y-4">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                            <h3 className="font-serif text-lg font-bold text-[#10271D]">Select Channels &amp; Publish</h3>
                            <div className="space-y-2">
                                {Object.entries(PLATFORM_META).map(([key, meta]) => {
                                    const Icon = meta.icon;
                                    const selected = postForm.platforms.includes(key);
                                    const oauthAccount = accounts.find((a) => a.platform === key && a.status === 'connected' && !a.is_expired);
                                    return (
                                        <label
                                            key={key}
                                            className={`flex items-center justify-between p-3 rounded-xl border cursor-pointer transition ${
                                                selected ? 'border-[#10271D] bg-[#EEF5F0]/50' : 'border-[#E6DDD0]'
                                            }`}
                                        >
                                            <div className="flex items-center gap-2.5">
                                                <input
                                                    type="checkbox"
                                                    checked={selected}
                                                    onChange={() => togglePlatform(key)}
                                                    className="accent-[#10271D]"
                                                />
                                                <Icon size={16} className={meta.color} />
                                                <span className="text-xs font-bold text-[#10271D]">{meta.label}</span>
                                            </div>
                                            <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#FCF9F8] border border-[#E6DDD0] text-[#5C5249]">
                                                {oauthAccount ? 'Official API Connected' : 'Free Share / Manual'}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2">
                                <button
                                    type="button"
                                    disabled={publishing || !selectedProduct}
                                    onClick={() => handleCreatePost('publish_now')}
                                    className="rounded-full bg-[#10271D] text-white py-2.5 px-4 text-xs font-semibold hover:bg-[#2E4F3E] inline-flex items-center justify-center gap-1.5 disabled:opacity-60"
                                >
                                    <Send size={13} /> {publishing ? 'Processing...' : 'Publish / Generate Share Links'}
                                </button>
                                <button
                                    type="button"
                                    disabled={publishing || !selectedProduct}
                                    onClick={() => handleCreatePost('draft')}
                                    className="rounded-full border border-[#10271D] text-[#10271D] py-2.5 px-4 text-xs font-semibold hover:bg-[#FCF9F8] disabled:opacity-60"
                                >
                                    Save as Draft
                                </button>
                            </div>
                        </div>

                        {lastPostResult?.free_share_urls && (
                            <div className="bg-[#EEF5F0] rounded-2xl border border-[#CFE2D5] p-5 space-y-3">
                                <div className="flex items-center gap-2 text-sm font-bold text-[#10271D]">
                                    <CheckCircle2 size={16} className="text-[#2E4F3E]" /> Promotional Links Ready
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <a href={lastPostResult.free_share_urls.facebook} target="_blank" rel="noreferrer" className="px-3 py-1.5 rounded-full bg-white text-[#1877F2] text-xs font-semibold border border-[#D9CBB8]">
                                        Open Facebook Dialog
                                    </a>
                                    <a href={lastPostResult.free_share_urls.whatsapp} target="_blank" rel="noreferrer" className="px-3 py-1.5 rounded-full bg-white text-[#128C7E] text-xs font-semibold border border-[#D9CBB8]">
                                        Open WhatsApp
                                    </a>
                                    <a href={lastPostResult.free_share_urls.x} target="_blank" rel="noreferrer" className="px-3 py-1.5 rounded-full bg-white text-black text-xs font-semibold border border-[#D9CBB8]">
                                        Open X Tweet
                                    </a>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            navigator.clipboard.writeText(lastPostResult.free_share_urls.copy_url);
                                            notify?.('Tracked link copied!');
                                        }}
                                        className="px-3 py-1.5 rounded-full bg-[#10271D] text-white text-xs font-semibold inline-flex items-center gap-1"
                                    >
                                        <Copy size={12} /> Copy Tracked URL
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* 4. PROMOTIONAL POSTERS */}
            {subTab === 'posters' && (
                <div className="space-y-6">
                    <PosterGeneratorCanvas
                        product={selectedProduct}
                        notify={notify}
                        onSavedMedia={(m) => setMediaLibrary((prev) => [m, ...prev])}
                    />
                    {savedPosters.length > 0 && (
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5">
                            <h3 className="font-serif text-lg font-bold text-[#10271D] mb-3">Saved Promotional Posters</h3>
                            <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3">
                                {savedPosters.map((m) => (
                                    <div key={m.id} className="rounded-xl border border-[#E6DDD0] overflow-hidden bg-[#FCF9F8]">
                                        <img src={m.file_path} alt="" className="w-full h-32 object-cover" />
                                        <div className="p-2 flex items-center justify-between text-[10px]">
                                            <span className="truncate font-semibold">{m.format}</span>
                                            <a href={m.file_path} download className="text-[#10271D] font-bold underline">Download</a>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            )}

            {/* 5. VIDEO PROMOTION */}
            {subTab === 'videos' && (
                <div className="space-y-6">
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                            <h3 className="font-serif text-xl font-bold text-[#10271D] flex items-center gap-2">
                                <Film size={18} className="text-[#765438]" /> Create Product Promotional Video
                            </h3>
                            <p className="text-xs text-[#6B6259]">
                                Create slideshow promo videos with product images, name &amp; website price overlay ready for YouTube Shorts, Instagram Reels &amp; WhatsApp Status.
                            </p>

                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">Video Format / Ratio</label>
                                <select
                                    value={videoAspect}
                                    onChange={(e) => setVideoAspect(e.target.value)}
                                    className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2 text-sm bg-white"
                                >
                                    <option value="9:16">Vertical 9:16 (YouTube Shorts &amp; Instagram Reels)</option>
                                    <option value="16:9">Widescreen 16:9 (YouTube Standard Video)</option>
                                    <option value="1:1">Square 1:1 (Instagram &amp; Facebook Feed)</option>
                                </select>
                            </div>

                            <div className="flex flex-wrap gap-2.5">
                                <button
                                    type="button"
                                    disabled={browserRecording || !selectedProduct}
                                    onClick={handleBrowserReelGenerate}
                                    className="rounded-full bg-[#10271D] text-white px-5 py-2.5 text-xs font-semibold hover:bg-[#2E4F3E] disabled:opacity-60 inline-flex items-center gap-1.5"
                                >
                                    <Video size={14} /> {browserRecording ? 'Rendering 6s Reel Video...' : 'Generate Video in Browser (6s Reel)'}
                                </button>
                                <button
                                    type="button"
                                    disabled={videoSynthesizing || !selectedProduct || !videoCaps.ffmpeg_available}
                                    onClick={handleServerFfmpegSynthesize}
                                    className="rounded-full border border-[#765438] text-[#765438] px-4 py-2.5 text-xs font-semibold hover:bg-[#FCF9F8] disabled:opacity-50"
                                >
                                    {videoSynthesizing ? 'Running FFmpeg...' : videoCaps.ffmpeg_available ? 'Render MP4 via Server FFmpeg' : 'Server FFmpeg Not Installed'}
                                </button>
                            </div>
                            <canvas ref={videoCanvasRef} className="w-full max-w-[260px] rounded-xl border border-[#E6DDD0] bg-[#10271D]" />
                        </div>

                        <form onSubmit={handleUploadVideo} className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                            <h3 className="font-serif text-xl font-bold text-[#10271D] flex items-center gap-2">
                                <Upload size={18} className="text-[#765438]" /> Upload Promotional Video
                            </h3>
                            <p className="text-xs text-[#6B6259]">
                                Upload your own edited MP4, WebM, or MOV video (up to 64MB) to attach to YouTube Data API uploads or download anytime.
                            </p>
                            <input
                                type="file"
                                accept="video/mp4,video/webm,video/quicktime"
                                onChange={(e) => setVideoFile(e.target.files?.[0] || null)}
                                className="w-full text-xs border border-dashed border-[#D9CBB8] rounded-xl p-4 bg-[#FCF9F8]"
                            />
                            <button
                                type="submit"
                                disabled={!videoFile || !selectedProduct || videoUploading}
                                className="rounded-full bg-[#765438] text-white px-5 py-2.5 text-xs font-semibold hover:bg-[#5D412A] disabled:opacity-60"
                            >
                                {videoUploading ? 'Uploading Video...' : 'Save Video to Library'}
                            </button>

                            <div className="bg-[#FCF9F8] rounded-xl border border-[#E6DDD0] p-3.5 text-xs text-[#5C5249] space-y-1">
                                <div className="font-bold text-[#10271D]">YouTube Upload Guide:</div>
                                <p>1. Connect your official YouTube channel under <strong>My Social Accounts</strong> to upload videos directly from Post Creator, OR</p>
                                <p>2. Download your rendered video below and upload manually in <a href="https://studio.youtube.com" target="_blank" rel="noreferrer" className="underline font-semibold text-[#CC0000]">YouTube Studio</a> with your Gemini AI title &amp; description.</p>
                            </div>
                        </form>
                    </div>

                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5">
                        <h3 className="font-serif text-lg font-bold text-[#10271D] mb-3">Saved Promotional Videos</h3>
                        {promoVideos.length === 0 ? (
                            <p className="text-sm text-[#6B6259]">No promotional videos generated or uploaded yet.</p>
                        ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                {promoVideos.map((v) => (
                                    <div key={v.id} className="rounded-2xl border border-[#E6DDD0] overflow-hidden bg-[#FCF9F8]">
                                        <video src={v.file_path} controls className="w-full h-48 bg-black object-contain" />
                                        <div className="p-3 flex items-center justify-between gap-2 text-xs">
                                            <div>
                                                <div className="font-bold text-[#10271D] truncate">{v.product?.name || 'Product Video'}</div>
                                                <div className="text-[11px] text-[#6B6259]">{v.format}</div>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <a href={v.file_path} download className="px-3 py-1 rounded-full bg-[#10271D] text-white font-semibold">
                                                    Download
                                                </a>
                                                <button
                                                    type="button"
                                                    onClick={async () => {
                                                        await api.delete(`/admin/social/media/${v.id}`);
                                                        setMediaLibrary((prev) => prev.filter((item) => item.id !== v.id));
                                                    }}
                                                    className="p-1.5 text-[#B91C1C]"
                                                >
                                                    <Trash2 size={14} />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* 6. POST HISTORY */}
            {subTab === 'history' && (
                <div className="space-y-6">
                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5">
                        <h3 className="font-serif text-xl font-bold text-[#10271D] mb-4">Social Post History &amp; Channel Status</h3>
                        {postsHistory.length === 0 ? (
                            <p className="text-sm text-[#6B6259]">No promotional posts created yet.</p>
                        ) : (
                            <div className="space-y-3">
                                {postsHistory.map((post) => (
                                    <div key={post.id} className="rounded-2xl border border-[#E6DDD0] p-4 space-y-2.5 bg-[#FCF9F8]">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <span className="font-serif font-bold text-base text-[#10271D]">{post.title || post.product?.name}</span>
                                                <span className="ml-2 text-[11px] text-[#6B6259]">{formatIST(post.created_at)}</span>
                                            </div>
                                            <div className="flex items-center gap-2 text-xs">
                                                <span className="px-2.5 py-0.5 rounded-full bg-white border border-[#D9CBB8]">
                                                    AI: <strong>{post.ai_provider || 'manual'}</strong>
                                                </span>
                                                <span className="px-2.5 py-0.5 rounded-full bg-white border border-[#D9CBB8]">
                                                    Shares: <strong>{post.shares_count || 0}</strong>
                                                </span>
                                                <span className="px-2.5 py-0.5 rounded-full bg-white border border-[#D9CBB8]">
                                                    Clicks: <strong>{post.clicks_count || 0}</strong>
                                                </span>
                                                <span className="px-2.5 py-0.5 rounded-full bg-[#EEF5F0] text-[#10271D] font-bold uppercase text-[10px]">
                                                    {post.status}
                                                </span>
                                            </div>
                                        </div>
                                        {post.caption_en && <p className="text-xs text-[#3F3A35] line-clamp-2">{post.caption_en}</p>}
                                        <div className="flex flex-wrap gap-2">
                                            {(post.platforms || []).map((pl) => (
                                                <span key={pl.id} className={`text-[11px] px-2.5 py-1 rounded-full border font-semibold ${
                                                    pl.publish_status === 'failed'
                                                        ? 'bg-[#FEF2F2] border-[#FECACA] text-[#B91C1C]'
                                                        : 'bg-white border-[#D9CBB8] text-[#10271D]'
                                                }`}>
                                                    {pl.platform}: {pl.publish_status}
                                                    {pl.external_post_url && (
                                                        <a href={pl.external_post_url} target="_blank" rel="noreferrer" className="ml-1.5 underline inline-flex items-center">
                                                            <ExternalLink size={10} />
                                                        </a>
                                                    )}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5">
                        <h3 className="font-serif text-lg font-bold text-[#10271D] mb-3">Publish &amp; OAuth Activity Logs</h3>
                        {publishLogs.length === 0 ? (
                            <p className="text-xs text-[#6B6259]">No logs recorded yet.</p>
                        ) : (
                            <div className="divide-y divide-[#F0E8DC] text-xs">
                                {publishLogs.map((log) => (
                                    <div key={log.id} className="py-2 flex items-center justify-between gap-3">
                                        <div>
                                            <span className="font-bold uppercase text-[#765438] mr-2">[{log.platform}]</span>
                                            <span className="font-semibold text-[#10271D]">{log.action}:</span> {log.message}
                                        </div>
                                        <span className="text-[11px] text-[#6B6259] shrink-0">{formatIST(log.created_at)}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* 7. SHARE ANALYTICS */}
            {subTab === 'analytics' && analytics && (
                <div className="space-y-6">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                        {[
                            ['Total Product Shares', analytics.summary.total_shares, Share2],
                            ['Tracked Link Clicks', analytics.summary.total_clicks, MousePointerClick],
                            ['Promotional Posts', analytics.summary.total_posts, Sparkles],
                            ['Promotable Products', analytics.summary.promotable_products, CheckCircle2],
                        ].map(([label, val, Icon]) => (
                            <div key={label} className="bg-white rounded-2xl border border-[#E6DDD0] p-4">
                                <div className="flex items-center justify-between text-xs text-[#6B6259]">
                                    <span>{label}</span>
                                    <Icon size={16} className="text-[#765438]" />
                                </div>
                                <div className="mt-2 font-serif text-3xl font-bold text-[#10271D]">{val}</div>
                            </div>
                        ))}
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5">
                            <h3 className="font-serif text-lg font-bold text-[#10271D] mb-4">Platform-wise Shares &amp; Link Clicks</h3>
                            <div className="space-y-3">
                                {(analytics.platform_breakdown || []).map((row) => (
                                    <div key={row.platform} className="flex items-center justify-between p-3 rounded-xl bg-[#FCF9F8] border border-[#EFE8DC] text-xs">
                                        <span className="font-bold uppercase text-[#10271D]">{row.platform.replace('_', ' ')}</span>
                                        <div className="flex items-center gap-4">
                                            <span>Shares: <strong>{row.shares}</strong></span>
                                            <span>Clicks: <strong>{row.clicks}</strong></span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="bg-white rounded-2xl border border-[#E6DDD0] p-5 space-y-4">
                            <h3 className="font-serif text-lg font-bold text-[#10271D]">Most Shared Marketplace Products</h3>
                            {(analytics.most_shared_products || []).length === 0 ? (
                                <p className="text-xs text-[#6B6259]">Share products to see top performing items here.</p>
                            ) : (
                                <div className="space-y-2.5">
                                    {analytics.most_shared_products.map((item) => (
                                        <div key={item.product_id} className="flex items-center justify-between gap-3 p-2.5 rounded-xl bg-[#FCF9F8] border border-[#EFE8DC] text-xs">
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                <img src={item.image_path || '/images/riyansh-craft-studio-logo.png'} alt="" className="w-10 h-10 rounded-lg object-cover" />
                                                <span className="font-bold text-[#10271D] truncate">{item.name}</span>
                                            </div>
                                            <div className="shrink-0 flex items-center gap-3">
                                                <span>Shares: <strong>{item.shares}</strong></span>
                                                <span>Clicks: <strong>{item.clicks}</strong></span>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="bg-[#FDF8F2] border border-[#E6D4BC] rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <h4 className="font-serif text-base font-bold text-[#10271D]">Separate Marketplace Storefront Orders</h4>
                            <p className="text-xs text-[#5C5249] mt-0.5">{analytics.ecommerce_orders_separate?.disclaimer}</p>
                        </div>
                        <div className="flex items-center gap-6 shrink-0">
                            <div>
                                <div className="text-[11px] uppercase text-[#6B6259]">Paid Orders</div>
                                <div className="text-xl font-bold text-[#10271D]">{analytics.ecommerce_orders_separate?.paid_orders_count ?? 0}</div>
                            </div>
                            <div>
                                <div className="text-[11px] uppercase text-[#6B6259]">Paid Gross Sales</div>
                                <div className="text-xl font-bold text-[#765438]">{formatINR(analytics.ecommerce_orders_separate?.paid_gross_sales ?? 0)}</div>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* 8. ADMIN GEMINI AI & OLLAMA SETTINGS */}
            {subTab === 'ai_settings' && (
                <form onSubmit={handleSaveAiSettings} className="bg-white rounded-2xl border border-[#E6DDD0] p-6 space-y-6 max-w-4xl">
                    <div className="flex items-center justify-between gap-3 border-b border-[#EFE8DC] pb-4">
                        <div className="flex items-center gap-2.5">
                            <Bot size={22} className="text-[#765438]" />
                            <div>
                                <h3 className="font-serif text-xl font-bold text-[#10271D]">Admin Gemini AI &amp; Local Ollama Configuration</h3>
                                <p className="text-xs text-[#6B6259]">
                                    API keys are encrypted in the database (`PlatformSetting`) and never returned in plaintext.
                                </p>
                            </div>
                        </div>
                        <span className={`px-3 py-1 rounded-full text-xs font-bold ${
                            aiSettings.has_gemini_key ? 'bg-[#E8F5E9] text-[#2E4F3E]' : 'bg-[#FDF4E7] text-[#8B5A19]'
                        }`}>
                            {aiSettings.has_gemini_key ? `Gemini Key Saved (${aiSettings.gemini_key_preview})` : 'Gemini Key Not Set'}
                        </span>
                    </div>

                    <div>
                        <label className="text-xs font-bold uppercase tracking-wider text-[#5C5249] block mb-1.5">Default AI Strategy</label>
                        <select
                            value={aiSettings.preferred_provider}
                            onChange={(e) => setAiSettings({ ...aiSettings, preferred_provider: e.target.value })}
                            className="w-full rounded-xl border border-[#D9CBB8] px-3.5 py-2.5 text-sm bg-white"
                        >
                            <option value="auto">Auto (Try Google Gemini → Local Ollama → Smart Bilingual Template)</option>
                            <option value="gemini">Google Gemini AI Primary</option>
                            <option value="ollama">Local Ollama Primary (Self-Hosted)</option>
                            <option value="template">Built-in Smart Bilingual Templates Only</option>
                        </select>
                    </div>

                    {/* Gemini Card */}
                    <div className="rounded-2xl border border-[#E6DDD0] bg-[#FCF9F8] p-5 space-y-4">
                        <div className="flex items-center justify-between">
                            <h4 className="font-serif text-lg font-bold text-[#10271D]">Google Gemini API (Admin Side)</h4>
                            <label className="flex items-center gap-2 text-xs font-semibold text-[#10271D]">
                                <input
                                    type="checkbox"
                                    checked={Boolean(aiSettings.gemini_enabled)}
                                    onChange={(e) => setAiSettings({ ...aiSettings, gemini_enabled: e.target.checked })}
                                    className="accent-[#10271D]"
                                />
                                Enable Gemini AI
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">
                                    Gemini API Key {aiSettings.has_gemini_key ? `(leave blank to keep ${aiSettings.gemini_key_preview})` : ''}
                                </label>
                                <input
                                    type="password"
                                    value={aiSettings.gemini_api_key}
                                    onChange={(e) => setAiSettings({ ...aiSettings, gemini_api_key: e.target.value })}
                                    placeholder={aiSettings.has_gemini_key ? '•••••••••••• (saved encrypted)' : 'AIzaSy...'}
                                    className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3.5 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">Gemini Model</label>
                                <select
                                    value={aiSettings.gemini_model}
                                    onChange={(e) => setAiSettings({ ...aiSettings, gemini_model: e.target.value })}
                                    className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3.5 py-2 text-sm"
                                >
                                    <option value="gemini-2.5-flash">gemini-2.5-flash (Recommended Fast)</option>
                                    <option value="gemini-2.5-pro">gemini-2.5-pro (High Reasoning)</option>
                                    <option value="gemini-2.0-flash">gemini-2.0-flash</option>
                                </select>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                disabled={testingGemini}
                                onClick={handleTestGemini}
                                className="rounded-full border border-[#10271D] text-[#10271D] px-4 py-2 text-xs font-semibold hover:bg-white disabled:opacity-60"
                            >
                                {testingGemini ? 'Testing Gemini...' : 'Test Gemini Connection'}
                            </button>
                        </div>
                    </div>

                    {/* Local Ollama Card */}
                    <div className="rounded-2xl border border-[#E6DDD0] bg-[#FCF9F8] p-5 space-y-4">
                        <div className="flex items-center justify-between">
                            <h4 className="font-serif text-lg font-bold text-[#10271D]">Optional Local Ollama (Zero API Cost)</h4>
                            <label className="flex items-center gap-2 text-xs font-semibold text-[#10271D]">
                                <input
                                    type="checkbox"
                                    checked={Boolean(aiSettings.ollama_enabled)}
                                    onChange={(e) => setAiSettings({ ...aiSettings, ollama_enabled: e.target.checked })}
                                    className="accent-[#10271D]"
                                />
                                Enable Local Ollama
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">Ollama Base URL</label>
                                <input
                                    value={aiSettings.ollama_url}
                                    onChange={(e) => setAiSettings({ ...aiSettings, ollama_url: e.target.value })}
                                    placeholder="http://127.0.0.1:11434"
                                    className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3.5 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-semibold text-[#5C5249] block mb-1">Ollama Model</label>
                                <input
                                    value={aiSettings.ollama_model}
                                    onChange={(e) => setAiSettings({ ...aiSettings, ollama_model: e.target.value })}
                                    placeholder="llama3.2"
                                    className="w-full rounded-xl border border-[#D9CBB8] bg-white px-3.5 py-2 text-sm"
                                />
                            </div>
                        </div>
                    </div>

                    <button
                        type="submit"
                        disabled={savingAiSettings}
                        className="rounded-full bg-[#10271D] text-white px-6 py-3 text-xs font-semibold hover:bg-[#2E4F3E] inline-flex items-center gap-2 disabled:opacity-60"
                    >
                        <Save size={14} /> {savingAiSettings ? 'Saving...' : 'Save Admin AI Settings'}
                    </button>
                </form>
            )}
        </div>
    );
}
