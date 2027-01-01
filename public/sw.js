/* MyWork PWA Service Worker — Static Assets Only (NEVER caches private pages, API, or documents) */
const CACHE_NAME = 'mywork-static-v1';
const STATIC_ASSETS = [
    '/assets/css/app.css',
    '/assets/js/app.js',
    '/assets/icons/icon.svg',
    '/manifest.webmanifest',
    '/offline.html'
];

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.addAll(STATIC_ASSETS);
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (k) { return k !== CACHE_NAME; })
                    .map(function (k) { return caches.delete(k); })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', function (event) {
    const req = event.request;
    if (req.method !== 'GET') {
        return;
    }

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Cache-first ONLY for allowlisted static assets
    if (STATIC_ASSETS.indexOf(url.pathname) !== -1) {
        event.respondWith(
            caches.match(req).then(function (cached) {
                if (cached) {
                    return cached;
                }
                return fetch(req).then(function (resp) {
                    if (resp && resp.status === 200) {
                        const copy = resp.clone();
                        caches.open(CACHE_NAME).then(function (cache) {
                            cache.put(req, copy);
                        });
                    }
                    return resp;
                });
            })
        );
        return;
    }

    // Network-only for ALL private pages, APIs, exports, and documents; show static offline page on navigation failure
    if (req.mode === 'navigate') {
        event.respondWith(
            fetch(req).catch(function () {
                return caches.match('/offline.html');
            })
        );
    }
});
