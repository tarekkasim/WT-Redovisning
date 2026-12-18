/*
 * NONOX service worker. It makes the app installable and shows a Swedish
 * offline page when there is no connection. It caches nothing else: every
 * page and every file is fetched from the server, so no bookkeeping or
 * personal data is stored on the device. The staff ledger kiosk has its own
 * worker under /personalliggare/kiosk/ that works offline.
 */
const WT = new URL(self.location.href).searchParams.get('brand') === 'wt';
const CACHE = WT ? 'wt-offline-v1' : 'nonox-offline-v1';
const OFFLINE = WT ? '/wt-offline.html' : '/offline.html';
const ICON = WT ? '/brand/wt-redovisning-icon.svg' : '/brand/nonox-icon.svg';
const PRECACHE = [OFFLINE, ICON];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => (key.startsWith('nonox-offline-') || key.startsWith('wt-offline-')) && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    // Only the exact public brand asset is served from the static cache.
    if (event.request.method === 'GET' && event.request.url === new URL(ICON, self.location.origin).href) {
        event.respondWith(caches.open(CACHE).then((cache) => cache.match(ICON)).then((icon) => icon || fetch(event.request)));
        return;
    }

    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});
