/* Ghiras — rekod amalan tanpa internet.
   Digunakan oleh halaman (app.js, luar-talian.js) dan service worker (sw.js), jadi jangan guna document atau window di sini.
   Setiap rekod membawa kod rawak (op) supaya pelayan menerimanya sekali sahaja walaupun dihantar dua kali. */
(function (g) {
  'use strict';

  // ===== Simpanan dalam telefon =====
  let opening;
  function db() {
    opening = opening || new Promise((ok, no) => {
      const r = indexedDB.open('ghiras', 1);
      r.onupgradeneeded = () => {
        r.result.createObjectStore('ops', { keyPath: 'op' });
        r.result.createObjectStore('kv', { keyPath: 'k' });
      };
      r.onsuccess = () => {
        r.result.onclose = () => (opening = null);
        ok(r.result);
      };
      r.onerror = () => { opening = null; no(r.error); };
    });
    return opening;
  }
  async function run(store, mode, fn) {
    const d = await db();
    return new Promise((ok, no) => {
      const t = d.transaction(store, mode);
      const r = fn(t.objectStore(store));
      t.oncomplete = () => ok(r && r.result);
      t.onabort = t.onerror = () => no(t.error);
    });
  }
  const get = async (k) => (await run('kv', 'readonly', (s) => s.get(k)))?.v ?? null;
  const set = (k, v) => run('kv', 'readwrite', (s) => s.put({ k, v }));
  const list = async () => (await run('ops', 'readonly', (s) => s.getAll())).sort((a, b) => a.at - b.at);
  const remove = (op) => run('ops', 'readwrite', (s) => s.delete(op));

  // ===== Bantuan =====
  function uuid() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64;
    b[8] = (b[8] & 63) | 128;
    return [...b].map((x, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + x.toString(16).padStart(2, '0')).join('');
  }
  function today() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }
  /** Pelayan tidak dapat dihubungi walaupun telefon ada talian (cth. Raspberry Pi dimatikan atau sedang dikemas kini). */
  const down = (status) => [502, 503, 504, 520, 521, 522, 523, 524, 530].includes(status);

  /** Buang rekod yang masih menunggu bagi amalan dan tarikh yang sama. */
  const drop = (key) => key ? run('ops', 'readwrite', (s) => {
    const c = s.openCursor();
    c.onsuccess = () => {
      if (!c.result) return;
      if (c.result.value.key === key) c.result.delete();
      c.result.continue();
    };
  }) : Promise.resolve();

  /** r: {child, path, fields, photo, key, label, op}. key hanya bagi amalan yang ditanda sekali sehari: rekod terkini menggantikan yang lama. */
  async function add(r) {
    await drop(r.key);
    await run('ops', 'readwrite', (s) => s.put({ op: uuid(), made_on: today(), ...r, at: Date.now(), tries: 0 }));
    try {
      const reg = g.registration || (await g.navigator.serviceWorker.getRegistration());
      await reg.sync.register('ghiras-rekod'); // Android: dihantar walaupun app sudah ditutup
    } catch (e) { /* iPhone: dihantar apabila app dibuka semula */ }
  }

  // ===== Penghantaran =====
  async function send(base) {
    const out = { sent: 0, failed: 0, state: 'ok' };
    if (!(await list()).length) return out;
    let me;
    try {
      const res = await fetch(base + 'anak/segerak?ringkas=1', { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
      if (!res.ok || res.redirected) return { ...out, state: down(res.status) ? 'offline' : 'login' };
      me = await res.json();
    } catch (e) {
      return { ...out, state: 'offline' };
    }
    for (const r of await list()) {
      if (r.child !== me.child) continue; // rekod adik-beradik menunggu pemiliknya masuk
      const fd = new FormData();
      r.fields.forEach(([k, v]) => fd.append(k, v));
      if (r.photo) fd.append('photo', r.photo, 'gambar.jpg');
      fd.set('op', r.op);
      fd.set('child', r.child);
      fd.set('made_on', r.made_on);
      let res;
      try {
        res = await fetch(base + r.path, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': me.token }, body: fd, credentials: 'same-origin' });
      } catch (e) {
        return { ...out, state: 'offline' };
      }
      if (down(res.status)) return { ...out, state: 'offline' };
      if ([401, 403, 409, 419, 429].includes(res.status)) return { ...out, state: res.status === 429 ? 'offline' : 'login' };
      if (res.ok) {
        out.sent++;
        await remove(r.op);
        continue;
      }
      if (res.status >= 500 && r.tries < 4) {
        await run('ops', 'readwrite', (s) => {
          const q = s.get(r.op);
          q.onsuccess = () => q.result && s.put({ ...q.result, tries: r.tries + 1 });
        });
        continue;
      }
      const data = await res.json().catch(() => ({}));
      const why = data.error || Object.values(data.errors || {})[0]?.[0] || 'Pelayan tidak menerima rekod ini.';
      await set('failed', [...((await get('failed')) || []), { child: r.child, label: r.label, why }].slice(-20));
      await remove(r.op);
      out.failed++;
    }
    return out;
  }
  /** Satu penghantaran pada satu masa, walaupun app terbuka di dua tempat atau service worker sedang menghantar. */
  function flush(base) {
    const locks = g.navigator.locks;
    return locks ? locks.request('ghiras-segerak', () => send(base)) : send(base);
  }

  // ===== Bekalan skrin luar talian =====
  /** Simpan senarai amalan beberapa hari akan datang bagi anak ini. */
  async function stock(base, child) {
    const res = await fetch(base + 'anak/segerak', { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
    if (!res.ok || res.redirected) return;
    const d = await res.json();
    if (d.child === child) await set('pack', { child, name: d.name, days: d.days, on: today(), at: Date.now() });
  }
  /** Tukar profil atau log keluar: buang senarai amalan anak itu. Rekod yang belum dihantar tetap disimpan. */
  async function forget() {
    await run('kv', 'readwrite', (s) => s.delete('pack'));
    if (g.caches) await Promise.all((await caches.keys()).filter((k) => k.endsWith('-pages')).map((k) => caches.delete(k)));
  }

  g.GhirasSync = { get, set, list, remove, drop, add, flush, stock, forget, uuid, today, down };
})(self);
