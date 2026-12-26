/* Ghiras service worker — Fasa 1: cache aset statik + halaman luar talian.
   Penyegerakan rekod luar talian (IndexedDB) akan ditambah dalam Fasa 4. */
const VERSION = 'ghiras-v0.9.0';
const STATIC = `${VERSION}-static`;
const PAGES = `${VERSION}-pages`;
const BASE = new URL(self.registration.scope).pathname;

const PRECACHE = [
  'luar-talian',
  'manifest.webmanifest',
  'icons/icon-192.png',
  'icons/logo.svg',
  'anak.webmanifest',
  'icons/anak-192.png',
  'icons/anak.svg',
  'assets/vendor/bootstrap/bootstrap.min.css',
  'assets/vendor/bootstrap/bootstrap.bundle.min.js',
  'assets/vendor/bootstrap-icons/bootstrap-icons.min.css',
  'assets/vendor/fonts/nunito-latin-400-normal.woff2',
  'assets/vendor/fonts/nunito-latin-700-normal.woff2',
  'assets/vendor/fonts/nunito-latin-800-normal.woff2',
  'assets/css/app.css',
  'assets/js/app.js',
  'assets/js/bacaan.js',
  'assets/js/asrama.js',
  'assets/js/omr.js',
  'assets/vendor/jsqr/jsqr.min.js',
  'assets/vendor/fonts/amiri-quran-arabic-400-normal.woff2',
].map((p) => BASE + p);

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Aset statik: cache dahulu, kemudian rangkaian
  if (url.pathname.startsWith(BASE + 'assets/') || url.pathname.startsWith(BASE + 'icons/')) {
    event.respondWith(
      caches.match(req, { ignoreSearch: true }).then((hit) => hit || fetch(req).then((res) => {
        const copy = res.clone();
        caches.open(STATIC).then((c) => c.put(req, copy));
        return res;
      }))
    );
    return;
  }

  // Halaman: rangkaian dahulu; jika luar talian, papar salinan terakhir atau halaman luar talian
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).then((res) => {
        // Halaman peribadi (perasaan, profil, jurnal, gambar) dihantar dengan no-store: jangan simpan pada peranti kongsi
        const priv = /no-store/.test(res.headers.get('Cache-Control') || '');
        if (res.ok && res.type === 'basic' && !priv) {
          const copy = res.clone();
          caches.open(PAGES).then((c) => c.put(req, copy));
        }
        return res;
      }).catch(() => caches.match(req).then((hit) => hit || caches.match(BASE + 'luar-talian')))
    );
  }
});
