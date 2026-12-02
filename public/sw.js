// Project Tracker service worker: makes the site installable and keeps a little working offline.
//
//  - The app's own files (/build/..., icons, the offline page) are cached; built files have the
//    version in their name, so a cached copy is never stale.
//  - "My tasks" pages are kept after each visit so they can be read without a connection.
//    Nothing else that belongs to a person is stored, and app.js empties this cache on log out.
//  - Everything else goes to the network as usual; with no connection a page shows offline.html.
const VERSION = 'v1';
const STATIC = `pt-static-${VERSION}`;
const PAGES = 'pt-pages';
const PRECACHE = ['/offline.html', '/icons/icon-192.png', '/icons/icon-512.png', '/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('pt-static-') && key !== STATIC).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (event.data === 'clear-pages') {
        event.waitUntil(caches.delete(PAGES));
    }
});

const isMyTasks = (url) => /^\/orgs\/\d+\/my-tasks$/.test(url.pathname);

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Built assets and icons: from the cache when there, else fetched and kept.
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')) {
        event.respondWith(
            caches.open(STATIC).then(async (cache) => {
                const hit = await cache.match(request);
                if (hit) return hit;
                const response = await fetch(request);
                if (response.ok) cache.put(request, response.clone());
                return response;
            }),
        );
        return;
    }

    if (request.mode !== 'navigate') {
        return;
    }

    // Pages: always the network first. "My tasks" is kept for reading offline.
    event.respondWith(
        fetch(request)
            .then((response) => {
                if (isMyTasks(url) && response.ok && !response.redirected) {
                    const copy = response.clone();
                    caches.open(PAGES).then((cache) => cache.put(request, copy));
                }
                return response;
            })
            .catch(async () => (isMyTasks(url) && (await caches.match(request, { cacheName: PAGES }))) || caches.match('/offline.html')),
    );
});
