// SmartBox app worker: keeps the app's files and the offline stock page on the phone.
// Every other page always comes fresh from the server; with no internet it shows offline.html.
const FILES = 'smartbox-files-v2';
const PAGES = 'smartbox-pages'; // emptied on sign-out (resources/js/app.js)
const OFFLINE_PAGE = '/stock/offline';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(FILES).then((cache) => cache.addAll(['/offline.html', '/favicon.svg', '/icons/icon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((keys) => Promise.all(keys.filter((key) => key.startsWith('smartbox-files-') && key !== FILES).map((key) => caches.delete(key))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    // Built files have their content's hash in the name, so a kept copy is always right.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(caches.match(request).then((kept) => kept ?? fetch(request).then((response) => {
            // Copied now: once the page reads the response, it can't be copied any more.
            if (response.ok) {
                const copy = response.clone();
                caches.open(FILES).then((cache) => cache.put(request, copy));
            }
            return response;
        })));
        return;
    }

    if (request.mode !== 'navigate') return;
    event.respondWith(fetch(request).then((response) => {
        // Kept only when it really is the page, not a sign-in page it was sent to.
        if (url.pathname === OFFLINE_PAGE && response.ok && !response.redirected) {
            const copy = response.clone();
            caches.open(PAGES).then((cache) => cache.put(OFFLINE_PAGE, copy));
        }
        return response;
    }).catch(async () => (url.pathname === OFFLINE_PAGE && await caches.match(OFFLINE_PAGE, { cacheName: PAGES })) || caches.match('/offline.html')));
});
