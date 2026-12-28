/* Ghiras service worker: cache aset statik, skrin luar talian, penghantaran rekod yang tertangguh dan notifikasi. */
const VERSION = 'ghiras-v0.17.0';
const STATIC = `${VERSION}-static`;
const PAGES = `${VERSION}-pages`;
const BASE = new URL(self.registration.scope).pathname;
importScripts(BASE + 'assets/js/segerak.js');

/** Halaman anak yang diganti dengan skrin rekod apabila tiada internet; salinannya tidak disimpan. */
const RECORD_PAGES = ['anak', 'anak/', 'anak/amalan', 'anak/masuk', 'anak/luar-talian'].map((p) => BASE + p);

const PRECACHE = [
  'luar-talian',
  'anak/luar-talian',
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
  'assets/js/segerak.js',
  'assets/js/luar-talian.js',
  'assets/js/notifikasi.js',
  'assets/js/bacaan.js',
  'assets/js/kebun.js',
  'assets/js/permainan/teras.js',
  'assets/js/permainan/ular.js',
  'assets/js/permainan/kad.js',
  'assets/js/permainan/2048.js',
  'assets/js/permainan/sudoku.js',
  'assets/js/permainan/bersama.js',
  'assets/js/permainan/papan.js',
  'assets/js/permainan/kata.js',
  'assets/js/permainan/tangga.js',
  'assets/js/asrama.js',
  'assets/js/omr.js',
  'assets/vendor/jsqr/jsqr.min.js',
  'assets/vendor/fonts/amiri-quran-arabic-400-normal.woff2',
].map((p) => BASE + p);

self.addEventListener('install', (event) => {
  // 'reload' melangkau cache pelayar: nginx menyimpan CSS/JS selama 30 hari, jadi tanpanya fail lama disimpan sebagai versi baharu
  event.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE.map((p) => new Request(p, { cache: 'reload' })))).then(() => self.skipWaiting()));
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
    event.respondWith(asset(req, url));
    return;
  }

  // Halaman: rangkaian dahulu; jika luar talian, papar skrin rekod anak, salinan terakhir atau halaman luar talian
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).then((res) => {
        // Pelayan dimatikan atau sedang dikemas kini: anak masih boleh merekod
        if (GhirasSync.down(res.status) && RECORD_PAGES.includes(url.pathname)) return offlinePage(req, url, res);
        // Halaman peribadi (perasaan, profil, jurnal, gambar) dihantar dengan no-store: jangan simpan pada peranti kongsi
        const priv = /no-store/.test(res.headers.get('Cache-Control') || '') || RECORD_PAGES.includes(url.pathname);
        if (res.ok && res.type === 'basic' && !priv) {
          const copy = res.clone();
          caches.open(PAGES).then((c) => c.put(req, copy));
        }
        return res;
      }).catch(() => offlinePage(req, url))
    );
  }
});

/**
 * ?v= berubah apabila fail berubah (asset_v), jadi hanya salinan dengan v yang sama boleh digunakan.
 * Salinan versi lain hanya untuk waktu tiada internet, supaya halaman baharu tidak bercampur dengan CSS/JS lama.
 */
async function asset(req, url) {
  const cache = await caches.open(STATIC);
  const hit = await cache.match(req);
  if (hit) return hit;
  try {
    const res = await fetch(req);
    if (res.ok) {
      const copy = res.clone();
      // Simpan satu salinan sahaja bagi setiap fail
      if (url.search) await cache.delete(req, { ignoreSearch: true });
      cache.put(req, copy).catch(() => { /* storan penuh */ });
      return res;
    }
    return (await cache.match(req, { ignoreSearch: true })) || res;
  } catch (e) {
    const old = await cache.match(req, { ignoreSearch: true });
    if (old) return old;
    throw e;
  }
}

async function offlinePage(req, url, fallback) {
  // App keluarga dibuka pada tablet kongsi: terus ke skrin rekod jika anak yang terakhir masuk
  const kid = RECORD_PAGES.includes(url.pathname) || (url.pathname === BASE && (await GhirasSync.get('pack').catch(() => null)));
  return (kid && (await caches.match(BASE + 'anak/luar-talian'))) || fallback || (await caches.match(req)) || caches.match(BASE + 'luar-talian');
}

// ===== Rekod luar talian: Android memanggil ini apabila talian pulih, walaupun app sudah ditutup =====
self.addEventListener('sync', (event) => {
  if (event.tag !== 'ghiras-rekod') return;
  event.waitUntil(GhirasSync.flush(BASE).then((r) => {
    if (r.state === 'offline') throw new Error('offline'); // pelayar akan mencuba lagi
  }));
});

// ===== Notifikasi =====
self.addEventListener('push', (event) => {
  let n = {};
  try { n = event.data.json(); } catch (e) { /* notis tanpa isi */ }
  event.waitUntil(self.registration.showNotification(n.title || 'Ghiras', {
    body: n.body || 'Ada sesuatu yang baharu untuk dilihat.',
    icon: BASE + (n.kids ? 'icons/anak-192.png' : 'icons/icon-192.png'),
    badge: BASE + 'icons/lencana-96.png',
    tag: n.tag || 'ghiras',
    lang: 'ms',
    silent: !!n.silent,
    data: { url: n.url || '' },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = new URL(BASE + (event.notification.data?.url || ''), self.location.origin);
  const kids = (path) => path === BASE + 'anak' || path.startsWith(BASE + 'anak/');
  event.waitUntil((async () => {
    // Guna tetingkap app yang sama (anak atau ibu bapa) jika sudah terbuka
    const open = (await self.clients.matchAll({ type: 'window' })).find((c) => c.url.startsWith(self.registration.scope) && kids(new URL(c.url).pathname) === kids(url.pathname));
    if (open) {
      await open.focus();
      try { return await open.navigate(url.href); } catch (e) { /* belum dikawal oleh service worker ini */ }
    }
    return self.clients.openWindow(url.href);
  })());
});
