import React, { useEffect, useState } from 'react';
import api from '../api/client';
import { useAuth } from '../context/AuthContext';
import BrowserPushToggle from './BrowserPushToggle';

const platforms = [['web', 'Website'], ['android', 'Android'], ['ios', 'iOS']];
const fields = [['apiKey', 'API key'], ['appId', 'Firebase App ID'], ['messagingSenderId', 'Messaging Sender ID']];
const fieldClass = 'w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm';

function responseError(error) {
    const data = error.response?.data;
    return Object.values(data?.errors ?? {}).flat()[0] || data?.message || 'Unable to update Firebase push settings.';
}

export default function FirebasePushSettings() {
    const { notify } = useAuth();
    const [settings, setSettings] = useState(null);
    const [busy, setBusy] = useState(false);
    const [refreshKey, setRefreshKey] = useState(0);
    const [platform, setPlatform] = useState('web');
    const [loadError, setLoadError] = useState('');

    function loadSettings() {
        setLoadError('');
        api.get('/admin/firebase-push').then(({ data }) => setSettings(data))
            .catch((error) => setLoadError(responseError(error)));
    }

    useEffect(loadSettings, []);

    async function save(event) {
        event.preventDefault();
        setBusy(true);
        const form = event.currentTarget;
        const files = new FormData(form);
        const clients = Object.fromEntries(platforms.flatMap(([key]) => {
            const allowedFields = key === 'web' ? [...fields, ['vapidKey']] : fields;
            const config = Object.fromEntries(allowedFields.map(([name]) => [name, (settings.clients[key]?.[name] ?? '').trim()]));
            return Object.values(config).some(Boolean) ? [[key, config]] : [];
        }));
        const data = new FormData();
        data.append('enabled', settings.enabled ? '1' : '0');
        data.append('clients', JSON.stringify(clients));
        for (const name of ['service_account', 'android_config']) {
            const file = files.get(name);
            if (file?.size) data.append(name, file);
        }
        if (files.has('remove_service_account')) data.append('remove_service_account', '1');
        try {
            const response = await api.post('/admin/firebase-push', data);
            setSettings(response.data);
            form.reset();
            setRefreshKey((value) => value + 1);
            notify('Firebase push settings saved.');
        } catch (error) {
            notify(responseError(error), 'error');
        } finally {
            setBusy(false);
        }
    }

    async function sendTest() {
        setBusy(true);
        try {
            const { data } = await api.post('/admin/firebase-push/test', { platform });
            notify(data.message);
        } catch (error) {
            notify(responseError(error), 'error');
        } finally {
            setBusy(false);
        }
    }

    if (!settings) {
        return loadError ? <p>{loadError} <button type="button" onClick={loadSettings} className="underline">Retry</button></p> : <p>Loading Firebase settings…</p>;
    }

    return (
        <section className="artisanal-card space-y-5 rounded-xl p-5">
            <h2 className="font-serif text-2xl font-semibold text-[#10271D]">Firebase push notifications</h2>
            <form onSubmit={save} className="space-y-4">
                <fieldset disabled={busy} className="space-y-4">
                    <label className="flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" checked={settings.enabled} onChange={(event) => setSettings({ ...settings, enabled: event.target.checked })} />
                        Enable push notifications
                    </label>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="text-sm">
                            Firebase service-account JSON
                            <input type="file" name="service_account" accept=".json,application/json" className={fieldClass} />
                            <span className="text-xs text-[#424844]">{settings.has_service_account ? `Encrypted key stored for ${settings.project_id}` : 'Upload the file from Firebase Project Settings → Service accounts.'}</span>
                        </label>
                        <label className="text-sm">
                            Android google-services.json
                            <input type="file" name="android_config" accept=".json,application/json" className={fieldClass} />
                            <span className="text-xs text-[#424844]">Optional. Fills the Android fields for in.riyanshliving.app.</span>
                        </label>
                    </div>
                    {settings.has_service_account && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="remove_service_account" /> Remove stored service-account key
                        </label>
                    )}
                    <div className="grid gap-3 lg:grid-cols-3">
                        {platforms.map(([key, label]) => (
                            <fieldset key={key} className="space-y-2 rounded border border-[#E9DFD0] p-3">
                                <legend className="px-1 text-sm font-semibold">{label}</legend>
                                {(key === 'web' ? [...fields, ['vapidKey', 'Web Push public VAPID key']] : fields).map(([name, title]) => (
                                    <label key={name} className="block text-xs text-[#424844]">
                                        {title}
                                        <input className={fieldClass} value={settings.clients[key]?.[name] ?? ''} onChange={(event) => setSettings({
                                            ...settings,
                                            clients: { ...settings.clients, [key]: { ...settings.clients[key], [name]: event.target.value } },
                                        })} />
                                    </label>
                                ))}
                                {key === 'ios' && <p className="text-xs text-[#424844]">Bundle ID in.riyanshliving.riyanshLivingApp. Upload the APNs key in Firebase Cloud Messaging settings.</p>}
                            </fieldset>
                        ))}
                    </div>
                    <button type="submit" className="rounded bg-[#10271D] px-4 py-2 text-sm font-semibold text-white">Save Firebase settings</button>
                </fieldset>
            </form>
            <div className="flex flex-wrap items-center gap-3 border-t border-[#E9DFD0] pt-4">
                <BrowserPushToggle refreshKey={refreshKey} />
                <select aria-label="Test notification platform" value={platform} onChange={(event) => setPlatform(event.target.value)} className="rounded border border-[#E9DFD0] px-3 py-2 text-sm">
                    {platforms.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <button type="button" onClick={sendTest} disabled={busy} className="rounded border border-[#D9CBB8] px-3 py-2 text-sm font-semibold disabled:opacity-60">Send test to my device</button>
            </div>
        </section>
    );
}
