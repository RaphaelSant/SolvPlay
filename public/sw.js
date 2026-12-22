/* SolvPlay — service worker (PWA).
 * - /build/assets/* e /icons/*: cache-first (nomes com hash, nunca mudam).
 * - Páginas: sempre da rede (nada pessoal fica em cache); sem conexão, mostra offline.html.
 * - POST, API, webhooks e demais requisições: não passam pelo cache.
 */
const VERSION = 'solvplay-v1';
const BASE = new URL(self.registration.scope).pathname; // "/" em produção, "/SolvPlay/public/" local
const OFFLINE = BASE + 'offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((c) => c.addAll([OFFLINE, BASE + 'icons/icon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;
    const path = url.pathname;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }

    if (path.startsWith(BASE + 'build/assets/') || path.startsWith(BASE + 'icons/')) {
        event.respondWith(
            caches.match(req).then(
                (hit) =>
                    hit ||
                    fetch(req).then((res) => {
                        if (res.ok) {
                            const copy = res.clone();
                            caches.open(VERSION).then((c) => c.put(req, copy));
                        }
                        return res;
                    }),
            ),
        );
    }
});
