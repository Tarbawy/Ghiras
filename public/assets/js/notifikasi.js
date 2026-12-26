/* Ghiras — hidupkan atau matikan notifikasi pada peranti ini.
   localStorage 'ghiras-notif:{pengguna}' menyimpan alamat langganan yang didaftarkan bagi pengguna itu; tablet kongsi mempunyai satu bagi setiap anak. */
(function () {
  'use strict';
  const user = document.querySelector('meta[name="ghiras-user"]')?.content;
  if (!user) return;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const KEY = 'ghiras-notif:' + user;
  const LATER = 'ghiras-notif-nanti:' + user;
  const card = document.querySelector('[data-push]');
  const ask = document.querySelector('[data-push-ask]');
  const api = window.GHIRAS_BASE + 'notifikasi';
  const saved = () => { try { return JSON.parse(localStorage.getItem(KEY)); } catch (e) { return null; } };
  const ok = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const apple = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

  async function call(path, body) {
    const res = await fetch(api + path, { method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: body && JSON.stringify(body) });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Maaf, berlaku ralat. Cuba lagi.');
    return data;
  }
  const b64 = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

  /** Langgan (atau perbaharui jika kunci pelayan berubah) dan daftarkan pada pelayan. */
  async function subscribe() {
    const { key } = await call('');
    const reg = await navigator.serviceWorker.ready;
    let sub = await reg.pushManager.getSubscription();
    if (sub && sub.options.applicationServerKey && b64(sub.options.applicationServerKey) !== key) {
      await sub.unsubscribe();
      sub = null;
    }
    sub = sub || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) }));
    await call('', { endpoint: sub.endpoint, p256dh: b64(sub.getKey('p256dh')), auth: b64(sub.getKey('auth')) });
    localStorage.setItem(KEY, JSON.stringify({ endpoint: sub.endpoint, at: Date.now() }));
  }

  async function turnOn(btn) {
    btn.disabled = true;
    try {
      if ((await Notification.requestPermission()) === 'granted') {
        await subscribe();
        window.ghirasToast('Notifikasi dihidupkan pada telefon ini. 🔔');
      }
    } catch (e) {
      window.ghirasToast(e.name === 'AbortError' || e.name === 'NotAllowedError' ? 'Pelayar ini tidak membenarkan notifikasi.' : e.message, 'danger');
    }
    btn.disabled = false;
    show();
  }

  function show() {
    const on = ok && Notification.permission === 'granted' && saved();
    if (ask) ask.style.display = ok && !on && Notification.permission === 'default' && !localStorage.getItem(LATER) && (!apple || installed) ? 'flex' : 'none';
    if (!card) return;
    const btn = (n, v) => (card.querySelector(`[data-push-${n}]`).hidden = !v);
    let text = '⚪ Notifikasi belum dihidupkan.';
    let can = ok;
    if (apple && !installed) {
      text = '📲 Pada iPhone dan iPad, pasang Ghiras dahulu: buka dalam Safari, tekan butang Kongsi, pilih “Add to Home Screen”, kemudian buka Ghiras dari skrin utama dan kembali ke sini.';
      can = false;
    } else if (!ok) {
      text = window.isSecureContext ? 'Pelayar ini tidak menyokong notifikasi. Cuba Chrome pada Android, atau Safari pada iPhone.' : 'Notifikasi memerlukan alamat https. Buka Ghiras melalui alamat https keluarga anda.';
    } else if (Notification.permission === 'denied') {
      text = '🚫 Notifikasi untuk Ghiras disekat pada telefon ini. Benarkan semula dalam tetapan telefon atau pelayar, kemudian buka semula halaman ini.';
      can = false;
    } else if (on) {
      text = '✅ Notifikasi hidup pada telefon ini.';
    }
    card.querySelector('[data-push-state]').textContent = text;
    btn('on', can && !on);
    btn('off', on);
    btn('test', on);
  }

  document.querySelectorAll('[data-push-on]').forEach((b) => b.addEventListener('click', () => turnOn(b)));
  ask?.querySelector('[data-push-later]').addEventListener('click', () => { localStorage.setItem(LATER, '1'); show(); });
  card?.querySelector('[data-push-off]').addEventListener('click', async () => {
    try {
      // Langganan pelayar dibiarkan kerana adik-beradik mungkin menggunakannya; pelayan berhenti menghantar kepada pengguna ini
      await call('/padam', { endpoint: saved().endpoint });
      localStorage.removeItem(KEY);
    } catch (e) {
      window.ghirasToast(e.message, 'danger');
    }
    show();
  });
  card?.querySelector('[data-push-test]').addEventListener('click', async (e) => {
    e.target.disabled = true;
    try {
      await call('/uji', { endpoint: saved().endpoint });
      window.ghirasToast('Notis percubaan dihantar. Ia akan muncul sebentar lagi.');
    } catch (err) {
      window.ghirasToast(err.message, 'danger');
    }
    e.target.disabled = false;
  });

  // Log keluar menghentikan notifikasi pengguna ini pada peranti ini
  document.addEventListener('submit', (e) => {
    if (e.target.dataset.leave !== 'keluar' || e.defaultPrevented || !saved()) return;
    const i = document.createElement('input');
    Object.assign(i, { type: 'hidden', name: 'peranti', value: saved().endpoint });
    e.target.append(i);
    localStorage.removeItem(KEY);
  });

  show();
  // Pelayar boleh menukar alamat langganan; daftarkan semula sekali sehari
  if (ok && Notification.permission === 'granted' && saved() && Date.now() - saved().at > 864e5) subscribe().then(show).catch(() => {});
})();
