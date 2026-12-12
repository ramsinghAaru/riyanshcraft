importScripts(
    'https://www.gstatic.com/firebasejs/13.4.0/firebase-app-compat.js',
    'https://www.gstatic.com/firebasejs/13.4.0/firebase-messaging-compat.js',
);

const settings = new URL(self.location.href).searchParams;
firebase.initializeApp({
    apiKey: settings.get('apiKey'),
    appId: settings.get('appId'),
    messagingSenderId: settings.get('messagingSenderId'),
    projectId: settings.get('projectId'),
}, settings.get('appName'));
firebase.messaging();
