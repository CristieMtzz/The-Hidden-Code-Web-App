const CACHE_NAME = 'hiddencode-v11.8';
const urlsToCache = [
  'assets/css/estilos.css',
  'assets/img/icono.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(urlsToCache))
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.map((k) => (k !== CACHE_NAME ? caches.delete(k) : Promise.resolve())))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Fully bypass cross-origin requests (e.g., YouTube, Googlevideo, etc.)
  if (url.origin !== self.location.origin) return;

  // Bypass caching for authenticated API endpoints (same-origin)
  if (url.pathname.startsWith('/public/api/')) return;

  if (req.mode === 'navigate') {
    event.respondWith(fetch(req));
    return;
  }

  if (
    url.pathname.endsWith('.php') ||
    url.pathname.endsWith('.html') ||
    url.pathname.endsWith('.js') ||
    url.searchParams.has('userId')
  ) {
    event.respondWith(fetch(req, { cache: 'no-store' }));
    return;
  }

  event.respondWith(
    caches.match(req).then((cached) => {
      if (cached) return cached;
      return fetch(req).then((res) => {
        if (req.method === 'GET' && res && res.status === 200) {
          const clone = res.clone();
          caches.open(CACHE_NAME).then((cache) => cache.put(req, clone));
        }
        return res;
      });
    })
  );
});
