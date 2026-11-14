/*
 * IvoryPOS - Service Worker
 *
 * Gives the app an offline-capable "shell" and makes it installable.
 * Static assets (CSS/JS/fonts/icons) are cached for offline use.
 * Dynamic PHP and AJAX requests always go to the network so data stays fresh.
 */
const CACHE_NAME = 'ivorypos-shell-v1';

// Scope is the folder the app is served from, e.g.
//   http://127.0.0.1:8080/ivorypos/   or   http://localhost/ivorypos/
const SCOPE = self.registration.scope;

const PRECACHE_URLS = [
    SCOPE + 'offline.html',
    SCOPE + 'manifest.json',
    SCOPE + 'assets/css/tailwind.min.css',
    SCOPE + 'assets/css/all.min.css',
    SCOPE + 'assets/js/chart.min.js',
    SCOPE + 'assets/img/icon.svg',
    SCOPE + 'assets/webfonts/fa-solid-900.woff2',
    SCOPE + 'assets/webfonts/fa-regular-400.woff2',
    SCOPE + 'assets/webfonts/fa-brands-400.woff2'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => Promise.all(
                PRECACHE_URLS.map((url) => cache.add(url).catch(() => {
                    /* ignore individual failures (e.g. an optional font) */
                }))
            ))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.map((key) => (key === CACHE_NAME ? null : caches.delete(key)))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // Only handle same-origin GET requests.
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Page navigations: network first, fall back to the offline page.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(SCOPE + 'offline.html'))
        );
        return;
    }

    // Dynamic endpoints (AJAX / PHP) are never cached.
    if (url.pathname.endsWith('.php') || url.pathname.indexOf('/ajax/') !== -1) {
        return;
    }

    // Static assets: cache first, then network.
    event.respondWith(
        caches.match(request).then((cached) => {
            if (cached) {
                return cached;
            }
            return fetch(request).then((response) => {
                if (response && response.ok && request.url.indexOf(SCOPE) === 0) {
                    const copy = response.clone();
                    caches.open(CACHE_NAME)
                        .then((cache) => cache.put(request, copy))
                        .catch(() => {});
                }
                return response;
            });
        })
    );
});