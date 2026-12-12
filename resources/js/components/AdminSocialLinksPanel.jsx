import React from 'react';
import PngIcon from './PngIcon';

export const SOCIAL_PLATFORM_LIST = [
    { key: 'instagram', label: 'Instagram', icon: 'social-instagram', placeholder: 'https://instagram.com/riyanshliving' },
    { key: 'facebook', label: 'Facebook', icon: 'social-facebook', placeholder: 'https://facebook.com/riyanshliving' },
    { key: 'pinterest', label: 'Pinterest', icon: 'social-pinterest', placeholder: 'https://pinterest.com/riyanshliving' },
    { key: 'youtube', label: 'YouTube', icon: 'social-youtube', placeholder: 'https://youtube.com/@riyanshliving' },
    { key: 'whatsapp', label: 'WhatsApp', icon: 'social-whatsapp', placeholder: 'https://wa.me/919203861341' },
    { key: 'x', label: 'X (Twitter)', icon: 'social-x', placeholder: 'https://x.com/riyanshliving' },
    { key: 'linkedin', label: 'LinkedIn', icon: 'social-linkedin', placeholder: 'https://linkedin.com/company/riyanshliving' },
    { key: 'threads', label: 'Threads', icon: 'social-threads', placeholder: 'https://threads.net/@riyanshliving' },
    { key: 'telegram', label: 'Telegram', icon: 'social-telegram', placeholder: 'https://t.me/riyanshliving' },
];

const ICON_CHOICES = [
    { value: 'social-website', label: 'Website / Other' },
    ...SOCIAL_PLATFORM_LIST.map((p) => ({ value: p.icon, label: p.label })),
];

const isBoolTrue = (val) => val === true || val === 1 || String(val).toLowerCase() === 'true' || String(val) === '1';

export default function AdminSocialLinksPanel({ settings, setSettings, onQuickSave }) {
    const getVal = (key, fallback = '') => {
        const found = settings.find((s) => s.key === key);
        return found ? found.value : fallback;
    };

    const setVal = (key, value, type = 'string', label = key) => {
        setSettings((prev) => {
            const idx = prev.findIndex((s) => s.key === key);
            if (idx >= 0) {
                const next = [...prev];
                next[idx] = { ...next[idx], value };
                return next;
            }
            return [...prev, { key, value, type, group: 'social', label }];
        });
    };

    const parseCustomLinks = () => {
        const raw = getVal('social_custom_links', '[]');
        if (Array.isArray(raw)) return raw;
        try {
            const parsed = JSON.parse(String(raw || '[]'));
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    };

    const masterEnabled = isBoolTrue(getVal('footer_social_enabled', '1'));
    const customLinks = parseCustomLinks();

    const updateCustomLinks = (nextList) => {
        setVal('social_custom_links', JSON.stringify(nextList), 'json', 'Custom Social Media Links');
    };

    return (
        <div className="bg-white rounded-xl border border-slate-200 p-5 space-y-5 shadow-xs">
            <div className="border-b border-slate-100 pb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="font-bold text-sm text-slate-900">Social Media Links &amp; Footer PNG Icons</h3>
                    <p className="text-xs text-slate-500">
                        Add your official social media URLs and enable or disable each platform toggle for display on the website footer.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        role="switch"
                        aria-checked={masterEnabled}
                        onClick={() => setVal('footer_social_enabled', masterEnabled ? '0' : '1', 'boolean', 'Show Social Media Icons in Website Footer')}
                        className={`inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition ${
                            masterEnabled
                                ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                : 'border-slate-300 bg-slate-100 text-slate-600'
                        }`}
                    >
                        <span className={`w-2.5 h-2.5 rounded-full ${masterEnabled ? 'bg-emerald-600' : 'bg-slate-400'}`} />
                        {masterEnabled ? 'Footer Social Section: Enabled' : 'Footer Social Section: Disabled'}
                    </button>
                    {onQuickSave && (
                        <button
                            type="button"
                            onClick={onQuickSave}
                            className="rounded-lg bg-slate-900 text-white px-4 py-1.5 text-xs font-semibold hover:bg-slate-800"
                        >
                            Save Social Links
                        </button>
                    )}
                </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
                {SOCIAL_PLATFORM_LIST.map((plat) => {
                    const enabled = isBoolTrue(getVal(`social_${plat.key}_enabled`, '0'));
                    const url = String(getVal(`social_${plat.key}_url`, '') ?? '');

                    return (
                        <div
                            key={plat.key}
                            className={`rounded-xl border p-3.5 space-y-2.5 transition ${
                                enabled ? 'border-emerald-200 bg-emerald-50/30' : 'border-slate-200 bg-slate-50/60'
                            }`}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2.5">
                                    <PngIcon name={plat.icon} alt={plat.label} size={26} />
                                    <span className="font-semibold text-xs text-slate-900">{plat.label}</span>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={enabled}
                                    onClick={() => setVal(`social_${plat.key}_enabled`, enabled ? '0' : '1', 'boolean', `Show ${plat.label} on Web Footer`)}
                                    className={`rounded-full px-2.5 py-1 text-[11px] font-bold transition ${
                                        enabled
                                            ? 'bg-emerald-700 text-white hover:bg-emerald-800'
                                            : 'bg-slate-200 text-slate-700 hover:bg-slate-300'
                                    }`}
                                >
                                    {enabled ? 'Enabled' : 'Disabled'}
                                </button>
                            </div>
                            <input
                                type="url"
                                value={url}
                                onChange={(e) => setVal(`social_${plat.key}_url`, e.target.value, 'string', `${plat.label} Profile URL`)}
                                placeholder={plat.placeholder}
                                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs focus:outline-none focus:border-slate-900"
                            />
                        </div>
                    );
                })}
            </div>

            <div className="border-t border-slate-100 pt-4 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div className="text-xs font-bold text-slate-900">Additional / Custom Social Links</div>
                        <div className="text-[11px] text-slate-500">Add any other social channel or community page with an individual enable/disable toggle.</div>
                    </div>
                    <button
                        type="button"
                        onClick={() => updateCustomLinks([...customLinks, { label: '', url: '', icon: 'social-website', enabled: true }])}
                        className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                    >
                        + Add Custom Social Link
                    </button>
                </div>

                {customLinks.length > 0 && (
                    <div className="space-y-2.5">
                        {customLinks.map((row, idx) => (
                            <div key={idx} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                                <div className="sm:col-span-3 flex items-center gap-2">
                                    <PngIcon name={row.icon || 'social-website'} alt={row.label || 'Custom'} size={22} />
                                    <input
                                        type="text"
                                        value={row.label || ''}
                                        onChange={(e) => {
                                            const next = [...customLinks];
                                            next[idx] = { ...row, label: e.target.value };
                                            updateCustomLinks(next);
                                        }}
                                        placeholder="Platform Name (e.g. Moj)"
                                        className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5"
                                    />
                                </div>
                                <div className="sm:col-span-4">
                                    <input
                                        type="url"
                                        value={row.url || ''}
                                        onChange={(e) => {
                                            const next = [...customLinks];
                                            next[idx] = { ...row, url: e.target.value };
                                            updateCustomLinks(next);
                                        }}
                                        placeholder="https://..."
                                        className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <select
                                        value={row.icon || 'social-website'}
                                        onChange={(e) => {
                                            const next = [...customLinks];
                                            next[idx] = { ...row, icon: e.target.value };
                                            updateCustomLinks(next);
                                        }}
                                        className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5"
                                    >
                                        {ICON_CHOICES.map((ic) => (
                                            <option key={ic.value} value={ic.value}>{ic.label}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="sm:col-span-3 flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            const next = [...customLinks];
                                            next[idx] = { ...row, enabled: !isBoolTrue(row.enabled) };
                                            updateCustomLinks(next);
                                        }}
                                        className={`rounded-full px-2.5 py-1 text-[11px] font-bold ${
                                            isBoolTrue(row.enabled)
                                                ? 'bg-emerald-700 text-white'
                                                : 'bg-slate-200 text-slate-700'
                                        }`}
                                    >
                                        {isBoolTrue(row.enabled) ? 'Enabled' : 'Disabled'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => updateCustomLinks(customLinks.filter((_, i) => i !== idx))}
                                        className="rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50"
                                    >
                                        Remove
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
