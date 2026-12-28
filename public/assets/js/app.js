/* Ghiras — interaksi asas (tanpa kebergantungan selain Bootstrap) */
(function () {
  'use strict';
  const root = document.documentElement;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

  // ===== Mod gelap / cerah =====
  function applyTheme(t) {
    const theme = t === 'auto' || !t ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : t;
    root.setAttribute('data-bs-theme', theme);
    document.querySelectorAll('[data-theme-icon]').forEach((el) => {
      el.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
    });
  }
  applyTheme(localStorage.getItem('ghiras-theme'));
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-toggle-theme]');
    if (!btn) return;
    const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    localStorage.setItem('ghiras-theme', next);
    applyTheme(next);
  });

  // ===== Notis ringkas =====
  function toast(msg, type = 'success') {
    let wrap = document.querySelector('.g-toast-wrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.className = 'g-toast-wrap';
      document.body.appendChild(wrap);
    }
    const el = document.createElement('div');
    el.className = `alert alert-${type} shadow-sm g-pop`;
    el.textContent = msg;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), 3200);
  }
  window.ghirasToast = toast;

  // Kembali daripada borang ke amalan tertentu (#amalan-12): papar mesej sebagai notis terapung,
  // kerana mesej di atas halaman tidak kelihatan dan akan menganjakkan skrin apabila hilang
  const target = /^#amalan-\d+$/.test(location.hash) && document.getElementById(location.hash.slice(1));
  if (target) {
    document.querySelectorAll('.alert[data-autohide]').forEach((el) => {
      toast(el.textContent.trim(), ['danger', 'warning'].find((t) => el.classList.contains('alert-' + t)));
      el.remove();
    });
    target.scrollIntoView({ block: 'center' });
  }

  // Auto tutup mesej flash
  document.querySelectorAll('.alert[data-autohide]').forEach((el) => setTimeout(() => el.remove(), 5000));

  // ===== Konfeti kecil untuk raikan kebaikan =====
  function celebrate(x, y) {
    const items = ['⭐', '🌱', '✨', '🪙', '🌿'];
    for (let i = 0; i < 10; i++) {
      const s = document.createElement('span');
      s.className = 'g-confetti';
      s.textContent = items[i % items.length];
      s.style.left = x + 'px';
      s.style.top = y + 'px';
      s.style.setProperty('--x', (Math.random() * 160 - 80) + 'px');
      s.style.setProperty('--y', (-60 - Math.random() * 120) + 'px');
      document.body.appendChild(s);
      setTimeout(() => s.remove(), 1200);
    }
    if (navigator.vibrate) navigator.vibrate(25);
  }

  // ===== Rekod tanpa internet (segerak.js) =====
  const S = window.GhirasSync;
  const BASE = window.GHIRAS_BASE;
  const child = Number(document.querySelector('meta[name="ghiras-child"]')?.content) || null;
  const offlineScreen = document.getElementById('luar-talian');
  const openedOn = S.today();
  let stockTimer = null;

  // Tukar profil atau log keluar: tanda dahulu, kemudian bersihkan pada halaman berikutnya (kerja tak segerak terhenti apabila halaman bertukar)
  window.ghirasForgotten = (async () => {
    if (!localStorage.getItem('ghiras-lupa')) return;
    await S.forget();
    localStorage.removeItem('ghiras-lupa');
  })().catch(() => {});
  document.addEventListener('submit', (e) => {
    if (e.target.matches('[data-leave]') && !e.defaultPrevented) localStorage.setItem('ghiras-lupa', '1');
  });

  /** Simpan senarai amalan untuk skrin luar talian, sekali setiap 15 minit atau selepas ada rekod baharu. */
  async function stock(force) {
    if (!child) return;
    await window.ghirasForgotten;
    const p = await S.get('pack');
    if (force || !p || p.child !== child || p.on !== S.today() || Date.now() - p.at > 9e5) await S.stock(BASE, child);
  }
  const restock = () => { clearTimeout(stockTimer); stockTimer = setTimeout(() => stock(true).catch(() => {}), 2500); };

  /** Bar di atas halaman: rekod yang menunggu internet dan rekod yang tidak diterima. */
  window.ghirasSyncBar = async function (state) {
    const all = await S.list();
    const failed = ((await S.get('failed')) || []).filter((f) => !child || f.child === child);
    let bar = document.getElementById('g-sync');
    if (!all.length && !failed.length) return bar?.remove();
    if (!bar) {
      bar = document.createElement('div');
      bar.id = 'g-sync';
      bar.setAttribute('role', 'status');
      document.querySelector('main').prepend(bar);
    }
    bar.replaceChildren();
    const line = (cls, text, label, fn) => {
      const d = document.createElement('div');
      d.className = `g-sync ${cls}`;
      const s = document.createElement('span');
      s.textContent = text;
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn btn-sm btn-light fw-bold text-nowrap';
      b.textContent = label;
      b.addEventListener('click', () => { b.disabled = true; fn(); });
      d.append(s, b);
      bar.append(d);
    };
    if (all.length) {
      const others = child && all.every((r) => r.child !== child);
      line('', `📱 ${all.length} rekod disimpan dalam telefon. ` + (state === 'login' || others ? 'Masuk ke profil yang menandanya untuk menghantar.' : 'Akan dihantar apabila ada internet.'), 'Hantar', () => sync(true));
    }
    failed.forEach((f) => line('g-sync-bad', `⚠️ ${f.label}: ${f.why}`, 'Faham', async () => {
      const left = (await S.get('failed')) || [];
      const i = left.findIndex((x) => x.child === f.child && x.label === f.label && x.why === f.why);
      if (i >= 0) left.splice(i, 1);
      await S.set('failed', left);
      window.ghirasSyncBar();
    }));
  };

  let syncing = false;
  async function sync(asked) {
    if (syncing) return;
    syncing = true;
    try {
      const had = (await S.list()).length;
      const r = await S.flush(BASE);
      if (r.sent) {
        sessionStorage.setItem('ghiras-notis', `${r.sent} rekod yang disimpan dalam telefon telah dihantar. Alhamdulillah!`);
        if (offlineScreen || document.querySelector('[data-day-pct]')) return leaveOffline();
        showNotice();
        restock();
      } else if (asked && r.state === 'offline') {
        toast('Belum ada internet. Rekod kamu selamat dalam telefon.', 'warning');
      }
      if (had || r.failed) await window.ghirasSyncBar(r.state);
      // Skrin luar talian: kembali ke halaman biasa sebaik sahaja pelayan boleh dihubungi
      if (offlineScreen && r.state !== 'offline') {
        const res = await fetch(BASE + 'anak/segerak?ringkas=1', { headers: { Accept: 'application/json' }, cache: 'no-store' }).catch(() => null);
        if (res && !S.down(res.status)) leaveOffline();
      }
    } catch (e) {
      /* simpanan telefon tidak boleh digunakan (cth. mod peribadi): rekod dalam talian masih berfungsi */
    } finally {
      syncing = false;
    }
  }
  function leaveOffline() {
    if (location.pathname === BASE + 'anak/luar-talian') location.replace(BASE + 'anak/amalan');
    else location.reload();
  }
  function showNotice() {
    const msg = sessionStorage.getItem('ghiras-notis');
    if (msg) toast(msg);
    sessionStorage.removeItem('ghiras-notis');
  }

  showNotice();
  window.ghirasSyncBar().then(() => sync()).then(() => stock()).catch(() => {});
  window.addEventListener('online', () => sync());
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible') return;
    // App dibuka semula pada hari lain: halaman lama akan merekod pada tarikh semalam
    if (S.today() !== openedOn && (offlineScreen || document.querySelector('[data-day-pct]'))) return location.reload();
    sync();
  });
  setInterval(async () => {
    if (document.visibilityState === 'visible' && (offlineScreen || (await S.list().catch(() => [])).length)) sync();
  }, 30000);

  /** Maklumat rekod daripada borang [data-offline], sedia untuk disimpan dalam telefon. */
  function offlineRecord(form, fd) {
    const fields = [...fd.entries()].filter(([k, v]) => k !== '_token' && typeof v === 'string');
    const photo = fd.get('photo');
    return { child, op: S.uuid(), path: new URL(form.action).pathname.slice(BASE.length), fields, photo: photo && photo.size ? photo : null,
      key: form.dataset.once !== undefined ? `${child}:${form.dataset.once}:${fd.get('date')}` : null,
      label: form.dataset.offline, activity: Number(fd.get('activity_id')) || null, date: fd.get('date'), mode: fd.get('mode') || 'done' };
  }
  async function keepOffline(rec) {
    await S.add(rec);
    await window.ghirasSyncBar();
  }

  // Borang biasa tidak boleh dihantar tanpa internet: kekal di halaman supaya tulisan tidak hilang
  document.addEventListener('submit', (e) => {
    if (navigator.onLine || e.target.method !== 'post' || e.target.matches('[data-ajax], [data-refresh], [data-offline]')) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    toast('Tiada internet. Jangan tutup halaman ini; cuba lagi apabila talian pulih.', 'warning');
  }, true);

  // ===== Borang AJAX: kemas kini tanpa muat semula supaya skrin tidak melompat =====
  // data-ajax: ubah item itu sahaja. data-refresh="#id": ganti bahagian itu dengan paparan terkini daripada pelayan.
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('form[data-ajax], form[data-refresh]');
    if (!form || e.defaultPrevented) return;
    e.preventDefault();
    const submitter = e.submitter;
    const fd = new FormData(form);
    if (submitter && submitter.name) fd.set(submitter.name, submitter.value);
    const rec = child && form.dataset.offline ? offlineRecord(form, fd) : null;
    if (rec) {
      fd.set('op', rec.op);
      fd.set('child', child);
      // Tanda terkini menggantikan tanda yang masih menunggu bagi amalan yang sama
      await S.drop(rec.key).catch(() => {});
    }
    form.querySelectorAll('button').forEach((b) => (b.disabled = true));
    try {
      const res = await fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'fetch' },
        body: fd,
        credentials: 'same-origin',
      });
      if (S.down(res.status)) throw new Error('down');
      const data = await res.json().catch(() => ({}));
      if (!res.ok || data.ok === false) {
        toast(data.error || data.message || 'Maaf, berlaku ralat. Cuba lagi.', 'danger');
        return;
      }
      if (form.dataset.refresh) await refreshAfterRecord(form, data, submitter);
      else updateAfterRecord(form, data, submitter);
      if (rec) restock();
    } catch (err) {
      if (rec && (await keepOffline(rec).then(() => true, () => false))) {
        showKept(form, rec, submitter);
        return;
      }
      toast('Tiada sambungan internet. Sila cuba lagi apabila talian pulih.', 'warning');
    } finally {
      form.querySelectorAll('button').forEach((b) => (b.disabled = false));
    }
  });

  const STATUS = {
    done: ['✅', 'done'], partial: ['🟡', 'partial'], pending: ['⏳', 'pending'], rejected: ['↩️', 'rejected'],
    queued: ['📱', 'pending'], not_done: ['❌', ''], excused: ['⚪', ''], na: ['➖', ''], null: ['', ''],
  };

  /** Tunjukkan bahawa rekod ini disimpan dalam telefon dan belum sampai kepada pelayan. */
  function showKept(form, rec, submitter) {
    if (form.dataset.refresh) {
      const log = form.closest('.g-log');
      const note = document.createElement('div');
      note.className = 'g-log small';
      note.textContent = rec.mode === 'undo' ? '📱 Pembatalan menunggu internet' : '📱 Disimpan dalam telefon, menunggu internet';
      if (log) log.replaceWith(note);
      else form.closest('.g-item').querySelector('.body').append(note);
    } else {
      updateAfterRecord(form, { status: rec.mode === 'undo' ? null : 'queued', statusLabel: rec.mode === 'undo' ? 'Menunggu internet' : 'Disimpan dalam telefon' }, submitter);
    }
    toast('Tiada internet. Rekod kamu disimpan dalam telefon dan akan dihantar kemudian.', 'warning');
  }

  let refreshNo = 0;
  async function refreshAfterRecord(form, data, submitter) {
    const no = ++refreshNo;
    const itemId = form.closest('.g-item')?.id;
    if (data.status === 'done' && submitter) {
      const r = submitter.getBoundingClientRect();
      celebrate(r.left + r.width / 2, r.top);
    }
    if (data.message) toast(data.message, data.status === 'pending' ? 'warning' : 'success');
    updateTotals(data);
    try {
      const res = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store' });
      const fresh = res.ok && new DOMParser().parseFromString(await res.text(), 'text/html').querySelector(form.dataset.refresh);
      if (!fresh) throw new Error('refresh');
      if (no !== refreshNo) return; // rekod yang lebih baharu akan memaparkan keadaan terkini
      // Matikan penambatan skrol pelayar seketika supaya item yang ditekan kekal di tempatnya
      root.style.overflowAnchor = 'none';
      document.querySelector(form.dataset.refresh).replaceWith(fresh);
      requestAnimationFrame(() => requestAnimationFrame(() => root.style.removeProperty('overflow-anchor')));
      if (itemId) document.getElementById(itemId)?.querySelector('[data-add]')?.focus({ preventScroll: true });
    } catch (err) {
      // Rekod sudah disimpan; muat semula mengekalkan kedudukan skrin
      location.reload();
    }
  }

  function updateAfterRecord(form, data, submitter) {
    if (form.dataset.reload !== undefined) {
      location.reload();
      return;
    }
    const item = form.closest('.g-item');
    if (item) {
      const st = data.status ?? null;
      const check = item.querySelector('.g-check');
      if (check) {
        const [icon, cls] = STATUS[st] || ['', ''];
        check.className = 'g-check ' + cls;
        check.textContent = icon;
        check.classList.add('g-pop');
      }
      item.classList.toggle('is-done', st === 'done');
      const modeInput = form.querySelector('input[name="mode"]');
      if (modeInput) modeInput.value = st ? 'undo' : (form.dataset.defaultMode || 'done');
      item.querySelectorAll('.g-status-group .btn').forEach((b) => b.classList.toggle('active', b.value === st));
      const label = item.querySelector('[data-status-label]');
      if (label && data.statusLabel) label.textContent = data.statusLabel;
      if (st === 'done' || st === 'partial') {
        const r = (submitter || check || item).getBoundingClientRect();
        celebrate(r.left + r.width / 2, r.top);
      }
      if (st === 'pending') toast('Direkodkan! Menunggu pengesahan ayah/ibu ⏳', 'warning');
    }
    updateTotals(data);
    if (form.dataset.resetQty !== undefined) {
      const q = form.querySelector('input[name="qty"]');
      if (q) q.value = 1;
      const cnt = item?.querySelector('[data-count]');
      if (cnt && data.status) cnt.textContent = Number(cnt.textContent || 0) + Number(form.querySelector('input[name="qty"]')?.value || 1);
    }
  }

  function updateTotals(data) {
    if (data.pct !== undefined) {
      document.querySelectorAll('[data-day-pct]').forEach((el) => {
        el.style.setProperty('--p', data.pct ?? 0);
        const s = el.querySelector('span');
        if (s) s.textContent = (data.pct ?? 0) + '%';
      });
      document.querySelectorAll('[data-day-count]').forEach((el) => (el.textContent = `${data.done}/${data.applicable}`));
      document.querySelectorAll('[data-day-bar]').forEach((el) => (el.style.width = (data.pct ?? 0) + '%'));
    }
    if (data.totals) {
      document.querySelectorAll('[data-xp]').forEach((el) => (el.textContent = Number(data.totals.xp).toLocaleString('en')));
      document.querySelectorAll('[data-gp]').forEach((el) => (el.textContent = Number(data.totals.gp).toLocaleString('en')));
    }
  }

  // ===== Pengesahan tindakan =====
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  }, true);

  // ===== Pilih semua (pengesahan pukal / pilih anak) =====
  document.addEventListener('change', (e) => {
    const all = e.target.closest('[data-check-all]');
    if (!all) return;
    document.querySelectorAll(all.dataset.checkAll).forEach((c) => (c.checked = all.checked));
  });

  // ===== Medan yang sedang ditulis mesti kelihatan di atas papan kekunci skrin =====
  // iPadOS/iOS menganjakkan skrin apabila papan kekunci dibuka, lalu medan boleh berada di bawah bar atas atau di luar skrin.
  const vv = window.visualViewport;
  if (vv && matchMedia('(any-pointer: coarse)').matches) {
    const NOT_TEXT = ['checkbox', 'radio', 'range', 'file', 'button', 'submit', 'reset', 'color', 'hidden', 'image'];
    const typed = (el) => el?.matches?.('textarea, input') && !NOT_TEXT.includes(el.type) && !el.readOnly;
    let timer = null;
    const reveal = () => {
      const el = document.activeElement;
      if (!typed(el) || vv.scale > 1.01) return;
      const r = el.getBoundingClientRect();
      const top = vv.offsetTop + 12;
      const bottom = vv.offsetTop + vv.height - 12;
      if (r.top >= top && r.bottom <= bottom) return;
      // Medan lebih tinggi daripada ruang yang ada: biar pelayar mengikut kursor
      if (r.height > bottom - top && r.top < bottom && r.bottom > top) return;
      // Medan di hujung halaman: beri ruang setinggi papan kekunci supaya halaman masih boleh diskrol ke atas
      document.body.style.paddingBottom = `${Math.max(0, Math.round(window.innerHeight - vv.height)) + 32}px`;
      window.scrollBy(0, r.top - top - Math.max(0, (bottom - top - r.height) / 2));
    };
    const soon = (ms) => { clearTimeout(timer); timer = setTimeout(reveal, ms); };
    document.addEventListener('focusin', (e) => {
      if (!typed(e.target)) return;
      root.classList.add('g-typing');
      soon(400);
    });
    document.addEventListener('focusout', () => setTimeout(() => {
      if (typed(document.activeElement)) return;
      clearTimeout(timer);
      root.classList.remove('g-typing');
      document.body.style.removeProperty('padding-bottom');
      // Sesetengah versi iPadOS mengekalkan anjakan selepas papan kekunci ditutup; skrol semula supaya bar kembali ke tempatnya
      if (vv.offsetTop > 1 && vv.scale <= 1.01) window.scrollTo(window.scrollX, window.scrollY);
    }, 300));
    vv.addEventListener('resize', () => soon(150));
    document.addEventListener('input', (e) => { if (typed(e.target)) soon(150); });
  }

  // ===== Pratetap markah =====
  document.addEventListener('click', (e) => {
    const p = e.target.closest('[data-preset]');
    if (!p) return;
    const form = p.closest('form');
    form.querySelector('[name="reason"]').value = p.dataset.reason;
    form.querySelector('[name="points"]').value = p.dataset.points;
    form.querySelectorAll('[data-preset]').forEach((b) => b.classList.remove('active'));
    p.classList.add('active');
  });

  // ===== Pilihan emoji: avatar (grid + "Emoji lain") dan ikon amalan mengikut kategori =====
  document.querySelectorAll('[data-emoji-field]').forEach((f) => {
    const other = f.querySelector('.g-emoji-input');
    const radios = f.querySelectorAll('input[type=radio]');
    other?.addEventListener('input', () => { if (other.value.trim()) radios.forEach((r) => (r.checked = false)); });
    radios.forEach((r) => r.addEventListener('change', () => { if (other) other.value = ''; }));
  });
  document.querySelectorAll('[data-icon-picker]').forEach((p) => {
    const input = document.querySelector(p.dataset.iconPicker);
    const mark = () => p.querySelectorAll('.g-icon-choice').forEach((b) => b.classList.toggle('active', input && b.dataset.icon === input.value.trim()));
    p.addEventListener('click', (e) => {
      const b = e.target.closest('.g-icon-choice');
      if (!b || !input) return;
      input.value = b.dataset.icon;
      mark();
    });
    input?.addEventListener('input', mark);
    mark();
  });

  // ===== Salin teks (cth. pautan app anak) =====
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    const el = document.querySelector(b.dataset.copy);
    if (!el) return;
    try { await navigator.clipboard.writeText(el.value || el.textContent); toast('Pautan disalin.', 'success'); }
    catch { el.select?.(); document.execCommand('copy'); toast('Pautan disalin.', 'success'); }
  });

  // ===== Pad PIN pada skrin profil =====
  const pinForm = document.getElementById('pin-form');
  if (pinForm) {
    const secret = pinForm.querySelector('[name="secret"]');
    const dots = pinForm.querySelectorAll('.g-pin-dots span');
    const modalEl = document.getElementById('pinModal');
    const modal = modalEl ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    const render = () => dots.forEach((d, i) => d.classList.toggle('on', i < secret.value.length));
    document.querySelectorAll('[data-profile]').forEach((btn) => btn.addEventListener('click', () => {
      pinForm.querySelector('[name="user_id"]').value = btn.dataset.profile;
      pinForm.querySelector('[data-who]').textContent = btn.dataset.name;
      const isParent = btn.dataset.role === 'parent' && btn.dataset.pin !== '1';
      pinForm.querySelector('.g-pinpad').classList.toggle('d-none', isParent);
      pinForm.querySelector('.g-pin-dots').classList.toggle('d-none', isParent);
      pinForm.querySelector('[data-password]').classList.toggle('d-none', !isParent);
      secret.type = isParent ? 'password' : 'hidden';
      secret.value = '';
      render();
      modal?.show();
      if (isParent) setTimeout(() => pinForm.querySelector('[data-password] input')?.focus(), 300);
    }));
    pinForm.querySelector('[data-password] input')?.addEventListener('input', (e) => (secret.value = e.target.value));
    pinForm.querySelectorAll('.g-pinpad button').forEach((b) => b.addEventListener('click', () => {
      const k = b.dataset.k;
      if (k === 'del') secret.value = secret.value.slice(0, -1);
      else if (k === 'ok') { if (secret.value.length >= 4) pinForm.submit(); return; }
      else if (secret.value.length < 6) secret.value += k;
      render();
    }));
    const pre = pinForm.dataset.pick;
    if (pre) document.querySelector(`[data-profile="${pre}"]`)?.click();
  }

  // ===== Borang butiran amalan: baris berulang =====
  document.querySelectorAll('[data-rows]').forEach((box) => {
    const tpl = box.querySelector('template');
    const add = box.parentElement.querySelector('[data-row-add]');
    let next = box.querySelectorAll('[data-row]').length;
    const renumber = () => {
      const rows = box.querySelectorAll('[data-row]');
      rows.forEach((r, i) => (r.querySelector('[data-row-no]').textContent = i + 1));
      add.hidden = rows.length >= Number(box.dataset.max);
      box.querySelectorAll('[data-row-remove]').forEach((b) => (b.hidden = rows.length < 2));
    };
    const limit = (row) => {
      const max = row.querySelector('[data-surah]')?.selectedOptions[0]?.dataset.ayat;
      if (!max) return;
      row.querySelectorAll('[data-ayat-input]').forEach((i) => { i.max = max; i.placeholder = '1–' + max; });
    };
    add.addEventListener('click', () => {
      const wrap = document.createElement('div');
      wrap.innerHTML = tpl.innerHTML.replaceAll('__i__', next++);
      const row = wrap.firstElementChild;
      box.insertBefore(row, tpl);
      renumber();
      row.querySelector('input,select')?.focus();
    });
    box.addEventListener('click', (e) => {
      if (!e.target.closest('[data-row-remove]')) return;
      e.target.closest('[data-row]').remove();
      renumber();
    });
    box.addEventListener('change', (e) => { if (e.target.matches('[data-surah]')) limit(e.target.closest('[data-row]')); });
    box.querySelectorAll('[data-row]').forEach(limit);
    renumber();
  });

  // ===== Gambar bukti: kecilkan di telefon sebelum dihantar (jimat data dan had muat naik pelayan) =====
  document.querySelectorAll('[data-photo-field]').forEach((f) => {
    const input = f.querySelector('input[type=file]');
    const prev = f.querySelector('[data-photo-preview]');
    const btn = input.form.querySelector('.g-sticky-actions button');
    input.addEventListener('change', async () => {
      const file = input.files[0];
      if (!file) return;
      const url = URL.createObjectURL(file);
      btn.disabled = true;
      try {
        const img = new Image();
        img.src = url;
        await img.decode();
        const k = Math.min(1, 1280 / Math.max(img.naturalWidth, img.naturalHeight));
        const c = document.createElement('canvas');
        c.width = Math.round(img.naturalWidth * k);
        c.height = Math.round(img.naturalHeight * k);
        const g = c.getContext('2d');
        g.fillStyle = '#fff';
        g.fillRect(0, 0, c.width, c.height);
        g.drawImage(img, 0, 0, c.width, c.height);
        const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.82));
        const dt = new DataTransfer();
        dt.items.add(new File([blob], 'gambar.jpg', { type: 'image/jpeg' }));
        input.files = dt.files;
        prev.src = URL.createObjectURL(blob);
        prev.hidden = false;
        f.querySelector('[data-photo-label]').textContent = 'Tukar gambar';
      } catch (err) {
        input.value = '';
        toast('Gambar tidak dapat dibaca. Cuba gambar lain.', 'danger');
      } finally {
        URL.revokeObjectURL(url);
        btn.disabled = false;
      }
    });
  });
  document.querySelectorAll('form[data-entry-form]').forEach((f) => f.addEventListener('submit', async (e) => {
    const buttons = f.querySelectorAll('.g-sticky-actions button');
    buttons.forEach((b) => (b.disabled = true));
    if (!child) return;
    e.preventDefault();
    const fd = new FormData(f);
    const rec = offlineRecord(f, fd);
    fd.set('op', rec.op);
    fd.set('child', child);
    await S.drop(rec.key).catch(() => {});
    try {
      const res = await fetch(f.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: fd, credentials: 'same-origin' });
      if (S.down(res.status)) throw new Error('down');
      const data = await res.json().catch(() => ({}));
      if (res.ok) {
        sessionStorage.setItem('ghiras-notis', data.message);
      } else {
        toast(res.status === 419 ? 'Halaman ini sudah lama dibuka. Salin tulisan kamu, kemudian buka semula halaman.'
          : data.error || Object.values(data.errors || {})[0]?.[0] || 'Maaf, berlaku ralat. Cuba lagi.', 'danger');
        buttons.forEach((b) => (b.disabled = false));
        return;
      }
    } catch (err) {
      try {
        await keepOffline(rec);
      } catch (err2) {
        toast('Tiada internet. Jangan tutup halaman ini; cuba lagi apabila talian pulih.', 'warning');
        buttons.forEach((b) => (b.disabled = false));
        return;
      }
      sessionStorage.setItem('ghiras-notis', 'Tiada internet. Rekod kamu disimpan dalam telefon dan akan dihantar kemudian.');
    }
    location.href = f.dataset.back;
  }));
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) document.querySelectorAll('.g-sticky-actions button').forEach((b) => (b.disabled = false));
  });

  // ===== Lihat gambar bukti =====
  document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-photo]');
    if (!a) return;
    e.preventDefault();
    const m = document.createElement('div');
    m.className = 'modal fade';
    m.tabIndex = -1;
    m.innerHTML = '<div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0 p-2"><button type="button" class="btn-close ms-auto mb-2" data-bs-dismiss="modal" aria-label="Tutup"></button><img class="w-100 rounded-3" alt="Gambar bukti"></div></div>';
    m.querySelector('img').src = a.href;
    document.body.appendChild(m);
    m.addEventListener('hidden.bs.modal', () => m.remove());
    bootstrap.Modal.getOrCreateInstance(m).show();
  });

  // ===== Perasaan, borang amalan ibu bapa, uji kosa kata =====
  document.querySelector('[data-moods]')?.addEventListener('change', (e) => {
    document.querySelector('[data-mood-tip]').textContent = e.target.dataset.tip;
  });
  document.querySelector('[data-form-types]')?.addEventListener('change', (e) => {
    document.querySelector('[data-details-required]').hidden = e.target.value === 'general';
  });
  document.querySelectorAll('[data-vocab]').forEach((v) => v.addEventListener('click', (e) => {
    const t = e.target.closest('[data-vocab-toggle]');
    if (t) {
      const on = v.classList.toggle('g-quiz');
      v.querySelectorAll('.g-word').forEach((w) => w.classList.remove('open'));
      t.textContent = on ? '👀 Tunjukkan makna' : '🙈 Sembunyikan makna';
      return;
    }
    e.target.closest('.g-word')?.classList.toggle('open');
  }));

  // ===== Carta tumbesaran: sentuh, hala atau fokus titik untuk membaca nilainya =====
  document.querySelectorAll('[data-chart]').forEach((c) => {
    const read = c.querySelector('[data-chart-read]');
    const show = (e) => {
      const p = e.target.closest('.pt');
      if (!p) return;
      c.querySelectorAll('.pt.on').forEach((x) => x.classList.remove('on'));
      p.classList.add('on');
      read.textContent = p.dataset.tip;
    };
    ['pointerover', 'click', 'focusin'].forEach((ev) => c.addEventListener(ev, show));
  });
  // Pesanan ibu bapa: idea ayat mengikut jenis; tekan untuk menambahnya ke dalam kotak pesanan
  document.querySelector('[data-letter]')?.addEventListener('change', (e) => {
    if (e.target.name === 'kind') document.querySelectorAll('[data-starters]').forEach((s) => (s.hidden = s.dataset.starters !== e.target.value));
  });
  document.querySelector('[data-letter]')?.addEventListener('click', (e) => {
    const b = e.target.closest('[data-starter]');
    if (!b) return;
    const t = document.getElementById('body');
    t.value = (t.value.trim() ? t.value.trim() + ' ' : '') + b.textContent;
    t.focus();
  });
  document.querySelector('[data-calendar]')?.addEventListener('change', (e) => {
    if (e.target.name !== 'calendar') return;
    document.querySelectorAll('[data-calendar-fields]').forEach((f) => (f.hidden = f.dataset.calendarFields !== e.target.value));
  });

  // ===== PWA: daftar service worker & butang pasang =====
  if ('serviceWorker' in navigator && window.GHIRAS_BASE !== undefined) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register(window.GHIRAS_BASE + 'sw.js', { scope: window.GHIRAS_BASE, updateViaCache: 'none' }).catch(() => {});
    });
  }
  let deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    document.querySelectorAll('.g-install-banner').forEach((b) => b.classList.add('show'));
  });
  document.addEventListener('click', async (e) => {
    if (!e.target.closest('[data-install]')) return;
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    await deferredPrompt.userChoice;
    deferredPrompt = null;
    document.querySelectorAll('.g-install-banner').forEach((b) => b.classList.remove('show'));
  });

  // Status talian
  window.addEventListener('offline', () => toast(child ? 'Tiada internet. Kamu masih boleh menanda amalan.' : 'Anda kini luar talian.', 'warning'));
  window.addEventListener('online', () => toast('Talian internet pulih. Alhamdulillah!', 'success'));
})();
