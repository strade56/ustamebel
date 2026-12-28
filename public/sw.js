// O‘lchovchi PWA: internet yo‘q joyda (podval, yangi uy) oxirgi ochilgan sahifalar va fayllar ishlashi uchun.
// Faqat to‘liq sahifa yuklash (HTML) va /build fayllari; Inertia XHR va POST’lar tarmoqqa o‘tadi.
const CACHE = 'ustamebel-measurer-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
));

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    // Chiqishda mijoz manzili bor sahifalar qurilmada qolmasin (SEC-110)
    if (req.method === 'POST' && url.origin === location.origin && url.pathname === '/chiqish') return event.waitUntil(caches.delete(CACHE));
    if (req.method !== 'GET' || url.origin !== location.origin || req.headers.has('X-Inertia')) return;

    if (url.pathname.startsWith('/build/')) {
        // Fayl nomida hash bor — keshdan beramiz
        event.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(req, copy));
            return res;
        })));
    } else if (req.mode === 'navigate' && url.pathname.startsWith('/olchovchi')) {
        event.respondWith(fetch(req).then((res) => {
            if (res.ok) {
                const copy = res.clone();
                caches.open(CACHE).then((c) => c.put(req, copy));
            }
            return res;
        }).catch(() => caches.match(req).then((hit) => hit || Response.error())));
    }
});
