// EMS service worker: caches the app shell (CSS/JS/fonts/icons) so the app installs and loads fast,
// always fetches PHP pages from the server (data must be live), and shows offline.html when the server is unreachable.
const CACHE = 'ems-v2';
const SHELL = [
  'offline.html', 'manifest.webmanifest',
  'assets/css/style.css', 'assets/js/app.js',
  'assets/vendor/bootstrap/bootstrap.min.css', 'assets/vendor/bootstrap/bootstrap.bundle.min.js',
  'assets/vendor/bootstrap-icons/bootstrap-icons.min.css', 'assets/vendor/inter/inter.css',
  'assets/icons/icon-192.png', 'assets/icons/icon-512.png'
];
self.addEventListener('install', e => e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)).then(() => self.skipWaiting())));
self.addEventListener('activate', e => e.waitUntil(
  caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET' || new URL(req.url).origin !== location.origin) return;
  if (req.url.includes('/assets/')) {                       // static files: cache first
    e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(res => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
      return res;
    })));
  } else if (req.mode === 'navigate') {                     // pages: network only, offline fallback
    e.respondWith(fetch(req).catch(() => caches.match('offline.html')));
  }
});
