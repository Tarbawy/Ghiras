/* Ghiras — Mod Asrama: halaman imbas borang dan grid semakan. Gambar dibaca dalam peranti ini dan tidak dihantar. */
(function () {
  'use strict';
  const KEY = 'ghiras-omr:';
  const box = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
  const stored = () => Object.keys(sessionStorage).filter((k) => k.startsWith(KEY)).map((k) => { try { return JSON.parse(sessionStorage.getItem(k)); } catch (e) { return null; } }).filter(Boolean).sort((a, b) => b.at - a.at);

  document.querySelectorAll('[data-sheet-saved]').forEach((el) => sessionStorage.removeItem(KEY + el.dataset.sheetSaved));

  // ===== Halaman imbas =====
  const scan = document.querySelector('[data-omr-scan]');
  if (scan) {
    const list = scan.querySelector('[data-omr-list]'), inputs = scan.querySelectorAll('input[type="file"]');
    const FAIL = {
      corners: 'Empat petak hitam di penjuru tidak kelihatan semuanya. Letakkan kertas di atas permukaan rata, kemudian ambil gambar seluruh kertas dari atas.',
      qr: 'Kod QR tidak dapat dibaca. Ambil gambar sekali lagi dengan lebih dekat dan terang.',
      open: 'Gambar ini tidak dapat dibuka. Cuba gambar JPG, atau ambil gambar terus dari sini.',
      net: 'Tiada sambungan ke pelayan. Cuba lagi apabila talian pulih.',
      blur: 'Gambar ini terlalu kabur atau gelap untuk dibaca dengan yakin. Ambil gambar sekali lagi.',
    };

    const row = (ico, title, note, cls) => {
      const el = box('div', 'g-item ' + (cls || '')), body = box('div', 'body');
      el.append(box('div', 'emoji', ico), body);
      body.append(box('div', 'name', title), box('div', 'meta', note));
      return el;
    };
    const card = (r) => {
      const n = r.unsure ? `${r.marks} tanda dibaca, ${r.unsure} perlu diperiksa` : `${r.marks} tanda dibaca`;
      const el = row(r.unsure ? '🟡' : '📄', `${r.child} · ${r.label}`, `${n}. Belum disimpan.`), a = box('a', 'btn btn-primary btn-sm', 'Semak');
      a.href = r.url;
      el.dataset.id = r.id;
      el.append(a);
      return el;
    };
    stored().forEach((r) => list.append(card(r)));

    const picture = (file) => new Promise((ok, no) => {
      const url = URL.createObjectURL(file), im = new Image();
      im.onload = () => {
        const k = Math.min(1, 2000 / Math.max(im.naturalWidth, im.naturalHeight)), c = document.createElement('canvas');
        c.width = Math.round(im.naturalWidth * k); c.height = Math.round(im.naturalHeight * k);
        const x = c.getContext('2d', { willReadFrequently: true });
        x.drawImage(im, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        try { ok(x.getImageData(0, 0, c.width, c.height)); } catch (e) { no(new Error('open')); }
        c.width = c.height = 0; // iOS mengehadkan ingatan kanvas
      };
      im.onerror = () => { URL.revokeObjectURL(url); no(new Error('open')); };
      im.src = url;
    });
    const jpeg = (im) => {
      const c = document.createElement('canvas');
      c.width = im.width; c.height = im.height;
      c.getContext('2d').putImageData(new ImageData(im.data, im.width, im.height), 0, 0);
      return c.toDataURL('image/jpeg', 0.7);
    };

    async function handle(file) {
      const img = await picture(file), found = window.GhirasOmr.locate(img, window.jsQR);
      if (found.error) throw new Error(found.error);
      let res, data;
      try {
        res = await fetch(scan.dataset.lookup.replace('XXXXXXXXXXXX', found.code), { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        data = await res.json();
      } catch (e) { throw new Error('net'); }
      if (!res.ok) { const e = new Error('server'); e.say = data.error || FAIL.net; throw e; }
      const r = window.GhirasOmr.read(found.page, data.layout);
      if (!r.clear) throw new Error('blur');
      const cells = {};
      for (const [k, c] of Object.entries(r.cells)) cells[k] = c.flag ? { ...c, img: jpeg(window.GhirasOmr.crop(found.page, data.layout, k)) } : c;
      const out = { id: data.id, child: data.child, label: data.label, url: data.url, star: data.layout.star, marks: r.marks, unsure: r.unsure, cells, at: Date.now() };
      sessionStorage.setItem(KEY + data.id, JSON.stringify(out));
      return out;
    }

    const go = async (files) => {
      inputs.forEach((i) => (i.disabled = true));
      scan.classList.add('is-busy');
      let last = null, ok = 0;
      for (const [i, f] of files.entries()) {
        const wait = row('⏳', files.length > 1 ? `Membaca gambar ${i + 1} daripada ${files.length}…` : 'Membaca gambar…', 'Sebentar sahaja');
        list.prepend(wait);
        await new Promise((r) => setTimeout(r, 60)); // beri peluang skrin dikemas kini
        try {
          last = await handle(f);
          ok++;
          list.querySelectorAll(`[data-id="${last.id}"]`).forEach((e) => e.remove());
          wait.replaceWith(card(last));
        } catch (e) {
          wait.replaceWith(row('⚠️', files.length > 1 ? `Gambar ${i + 1} tidak dapat dibaca` : 'Borang belum dapat dibaca', e.say || FAIL[e.message] || FAIL.open, 'text-danger-emphasis'));
        }
      }
      scan.classList.remove('is-busy');
      inputs.forEach((i) => { i.disabled = false; i.value = ''; });
      if (files.length === 1 && ok === 1 && stored().length === 1) location.href = last.url;
    };
    inputs.forEach((i) => i.addEventListener('change', () => i.files.length && go([...i.files])));
  }

  // ===== Grid semakan =====
  const form = document.querySelector('[data-omr-grid]');
  if (!form) return;
  const set = (btn, v) => {
    const input = btn.previousElementSibling;
    if (input.type === 'checkbox') input.checked = v > 0;
    else input.value = v;
    const single = btn.dataset.opts.indexOf(',') < 0;
    btn.textContent = v ? (single ? '✓' : v) : '';
    btn.classList.toggle('on', v > 0);
    btn.setAttribute('aria-label', `${btn.dataset.name}: ${v ? (single ? 'ditanda' : v) : 'kosong'}`);
  };
  const val = (btn) => { const i = btn.previousElementSibling; return i.type === 'checkbox' ? Number(i.checked) : Number(i.value); };
  const count = () => {
    const n = form.querySelectorAll('.g-omr-cell.ask').length, el = form.querySelector('[data-omr-left]');
    if (el) el.textContent = n ? `${n} tanda lagi perlu diperiksa` : 'Semua tanda yang kabur telah diperiksa. 👍';
  };
  const settle = (btn) => {
    btn.classList.remove('ask');
    form.querySelector(`[data-ask="${btn.dataset.key}"]`)?.classList.add('is-done');
    count();
  };
  form.addEventListener('click', (e) => {
    const btn = e.target.closest('.g-omr-cell');
    if (!btn || btn.disabled) return;
    const steps = [0, ...btn.dataset.opts.split(',').map(Number)], now = val(btn);
    // Nilai sedia ada yang tiada pada borang (cth. 7 halaman) kembali ke kosong apabila ditekan
    set(btn, steps[(steps.indexOf(now) + 1) % steps.length] ?? 0);
    settle(btn);
  });

  let r = null;
  if (form.dataset.scan) { try { r = JSON.parse(sessionStorage.getItem(KEY + form.dataset.sheet)); } catch (e) { r = null; } }
  if (!r) return;
  form.querySelector('[name="method"]').value = 'scan';
  const ask = [];
  for (const btn of form.querySelectorAll('.g-omr-cell')) {
    const c = r.cells[btn.dataset.key];
    if (!c || btn.disabled) continue;
    const had = val(btn);
    // Petak kosong pada kertas tidak memadam rekod sedia ada
    if (c.v) set(btn, c.v);
    let why = { multi: 'Lebih daripada satu bulatan ditanda', faint: 'Tanda kabur atau tidak penuh' }[c.flag];
    if (c.v && had && had !== c.v) why = `Rekod sedia ada: ${had}. Pada kertas: ${c.v}`;
    if (why) { btn.classList.add('ask'); ask.push([btn, c, why]); }
  }
  const panel = form.querySelector('[data-omr-ask]');
  panel.hidden = false;
  panel.querySelector('[data-omr-total]').textContent = `${r.marks} tanda dibaca daripada kertas.`;
  const wrap = panel.querySelector('[data-omr-asks]');
  ask.forEach(([btn, c, why]) => {
    const el = box('div', 'g-omr-ask'), body = box('div', 'flex-grow-1'), ok = box('button', 'btn btn-sm btn-light border', 'Betul');
    el.dataset.ask = btn.dataset.key;
    if (c.img && c.img.startsWith('data:image/jpeg;base64,')) { const im = new Image(); im.src = c.img; im.alt = 'Petak pada kertas'; el.append(im); }
    const see = box('button', 'btn btn-link btn-sm p-0 fw-bold text-start', btn.dataset.name);
    see.type = ok.type = 'button';
    see.addEventListener('click', () => { btn.scrollIntoView({ block: 'center', inline: 'center', behavior: 'smooth' }); btn.focus({ preventScroll: true }); });
    const read = () => (val(btn) ? (btn.dataset.opts.indexOf(',') < 0 ? 'ditanda' : val(btn)) : 'kosong');
    body.append(see, box('div', 'small text-muted', `${why}. Dibaca sebagai: ${read()}`));
    ok.addEventListener('click', () => settle(btn));
    const fix = box('button', 'btn btn-sm btn-primary', 'Tukar');
    fix.type = 'button';
    fix.addEventListener('click', () => { btn.click(); body.lastChild.textContent = `Ditukar kepada: ${read()}`; });
    const acts = box('div', 'd-flex gap-1');
    acts.append(ok, fix);
    el.append(body, acts);
    wrap.append(el);
  });
  count();
})();
