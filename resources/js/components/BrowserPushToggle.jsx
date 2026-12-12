import React, { useEffect, useState } from 'react';
import { useAuth } from '../context/AuthContext';

const workerScope = '/firebase-push/';

async function updateDevice(method, session, body, signal) {
    const response = await fetch('/api/v1/auth/push-device', {
        method,
        signal,
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${session}`,
            ...(body && { 'Content-Type': 'application/json' }),
        },
        ...(body && { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
        const error = await response.json().catch(() => ({}));
        throw new Error(error.message || 'Could not update this browser’s push registration.');
    }
}

function waitForWorker(registration) {
    if (registration.active) return Promise.resolve();
    const worker = registration.installing ?? registration.waiting;
    if (!worker) return Promise.reject(new Error('The push service worker could not start.'));

    return new Promise((resolve, reject) => {
        const cleanup = () => {
            clearTimeout(timeout);
            worker.removeEventListener('statechange', check);
        };
        const check = () => {
            if (worker.state === 'activated') {
                cleanup();
                resolve();
            } else if (worker.state === 'redundant') {
                cleanup();
                reject(new Error('The push service worker could not start.'));
            }
        };
        const timeout = setTimeout(() => {
            cleanup();
            reject(new Error('The push service worker took too long to start.'));
        }, 12000);
        worker.addEventListener('statechange', check);
        check();
    });
}

async function connectPush(config, session, signal, onMessage) {
    const [appSdk, messagingSdk] = await Promise.all([
        import(/* @vite-ignore */ 'https://www.gstatic.com/firebasejs/13.4.0/firebase-app.js'),
        import(/* @vite-ignore */ 'https://www.gstatic.com/firebasejs/13.4.0/firebase-messaging.js'),
    ]);
    if (!(await messagingSdk.isSupported())) {
        throw new Error('Push notifications are unavailable in this browser.');
    }

    const { vapidKey, ...options } = config.options;
    const appName = `marketplace-push-${config.configuration_id}`;
    const app = appSdk.getApps().find((existing) => existing.name === appName) ?? appSdk.initializeApp(options, appName);
    const messaging = messagingSdk.getMessaging(app);
    const params = new URLSearchParams({ ...options, appName });
    const workerPath = `/firebase-messaging-sw.js?${params}`;
    const oldRegistration = await navigator.serviceWorker.getRegistration(workerScope);
    if (oldRegistration?.scope === new URL(workerScope, location.origin).href && oldRegistration.active
        && new URL(oldRegistration.active.scriptURL).search !== `?${params}`) {
        await oldRegistration.unregister();
    }
    signal.throwIfAborted();
    const registration = await navigator.serviceWorker.register(workerPath, { scope: workerScope });
    await waitForWorker(registration);
    let resolveRegistration;
    let rejectRegistration;
    const registered = new Promise((resolve, reject) => {
        resolveRegistration = resolve;
        rejectRegistration = reject;
    });
    const timeout = setTimeout(() => rejectRegistration(new Error('Firebase registration timed out.')), 15000);
    const abort = () => rejectRegistration(signal.reason);
    signal.addEventListener('abort', abort, { once: true });
    const stopRegistration = messagingSdk.onRegistered(messaging, async (installationId) => {
        try {
            await updateDevice('PUT', session, {
                platform: 'web', installation_id: installationId, configuration_id: config.configuration_id,
            }, signal);
            resolveRegistration();
        } catch (error) {
            rejectRegistration(error);
        }
    });

    try {
        await Promise.all([
            messagingSdk.register(messaging, { vapidKey, serviceWorkerRegistration: registration }),
            registered,
        ]);
        signal.throwIfAborted();
    } catch (error) {
        stopRegistration();
        throw error;
    } finally {
        clearTimeout(timeout);
        signal.removeEventListener('abort', abort);
    }

    const stopMessages = messagingSdk.onMessage(messaging, onMessage);
    return () => {
        stopMessages();
        stopRegistration();
    };
}

export default function BrowserPushToggle({ refreshKey }) {
    const { user, notify } = useAuth();
    return user && <BrowserPushControl key={user.id} userId={user.id} notify={notify} refreshKey={refreshKey} />;
}

function BrowserPushControl({ userId, notify, refreshKey }) {
    const preferenceKey = `rl_push_enabled_${userId}`;
    const [config, setConfig] = useState(null);
    const [requested, setRequested] = useState(() => localStorage.getItem(preferenceKey) === 'true');
    const [registered, setRegistered] = useState(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!window.isSecureContext || !('Notification' in window) || !('serviceWorker' in navigator) || !('PushManager' in window)) return;
        const request = new AbortController();
        fetch('/api/v1/push/firebase-config?platform=web', { signal: request.signal })
            .then((response) => response.ok ? response.json() : null)
            .then(setConfig)
            .catch(() => {});
        return () => request.abort();
    }, [refreshKey]);

    useEffect(() => {
        if (!config?.enabled || !requested || Notification.permission !== 'granted') {
            setBusy(false);
            setRegistered(false);
            return;
        }
        const session = localStorage.getItem('rl_token');
        if (!session) return;
        const request = new AbortController();
        let unsubscribe;
        setBusy(true);
        connectPush(config, session, request.signal, ({ notification }) => {
            if (notification?.title) notify(notification.body ? `${notification.title} · ${notification.body}` : notification.title);
        }).then((cancel) => {
            if (request.signal.aborted) {
                cancel();
                return;
            }
            unsubscribe = cancel;
            localStorage.setItem(preferenceKey, 'true');
            setRegistered(true);
        }).catch((error) => {
            if (!request.signal.aborted) {
                setRequested(false);
                setRegistered(false);
                notify(error.message || 'Could not enable browser notifications.', 'error');
            }
        }).finally(() => {
            if (!request.signal.aborted) setBusy(false);
        });
        return () => {
            request.abort();
            unsubscribe?.();
        };
    }, [config, notify, preferenceKey, requested]);

    if (!config?.enabled) return null;

    async function toggle() {
        try {
            if (registered) {
                setBusy(true);
                await updateDevice('DELETE', localStorage.getItem('rl_token'));
                localStorage.removeItem(preferenceKey);
                setRequested(false);
                setRegistered(false);
                setBusy(false);
            } else {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    setRequested(false);
                    throw new Error('Allow notifications in this browser’s site settings to enable push.');
                }
                setRequested(true);
            }
        } catch (error) {
            setBusy(false);
            notify(error.message, 'error');
        }
    }

    return (
        <button type="button" onClick={toggle} disabled={busy} className="rounded border border-[#D9CBB8] px-3 py-2 text-xs font-semibold text-[#10271D] disabled:opacity-60">
            {busy ? 'Updating push notifications…' : registered ? 'Disable browser notifications' : 'Enable browser notifications'}
        </button>
    );
}
