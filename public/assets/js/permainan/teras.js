/* Permainan: jam bermain, jeda dan alat bersama. Setiap permainan mendaftar dalam GhirasGames (ular.js, kad.js, 2048.js, sudoku.js). */
(function () {
  'use strict';
  const box = document.getElementById('g-play');
  const def = box && window.GhirasGames?.[box.dataset.game];
  if (!def) return;

  const timed = box.dataset.left !== '';
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const BEAT = Number(box.dataset.beat) * 1000;
  const stage = box.querySelector('[data-stage]');
  const cover = box.querySelector('[data-cover]');
  const clock = box.querySelector('[data-time]');
  const pauseBtn = box.querySelector('[data-pause]');

  // ===== Alat untuk permainan =====
  function el(tag, props = {}, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(props)) {
      if (k === 'class') n.className = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else if (k in n && k !== 'list') n[k] = v;
      else n.setAttribute(k, v);
    }
    n.append(...kids.filter((x) => x !== null && x !== undefined));
    return n;
  }
  // Rekod dan permainan yang belum selesai disimpan dalam telefon ini sahaja, berasingan bagi setiap anak
  const key = (k) => `ghiras-main:${box.dataset.player}:${box.dataset.game}:${k}`;
  const load = (k, d = null) => { try { return JSON.parse(localStorage.getItem(key(k))) ?? d; } catch (e) { return d; } };
  const save = (k, v) => { try { localStorage.setItem(key(k), JSON.stringify(v)); } catch (e) { /* storan penuh */ } };
  /** Simpan rekod peribadi; pulangkan {best, fresh}. */
  function best(k, score, lower = false) {
    const old = load('rekod-' + k);
    const fresh = score > 0 && (old === null || (lower ? score < old : score > old));
    if (fresh) save('rekod-' + k, score);
    return { best: fresh ? score : old, fresh: fresh && old !== null };
  }
  /** Pilihan sebaris (tahap, set). */
  function choice(label, options, value, onpick) {
    const wrap = el('div', { class: 'g-seg', role: 'group', 'aria-label': label });
    const paint = (v) => [...wrap.children].forEach((b) => { b.classList.toggle('on', b.value === v); b.setAttribute('aria-pressed', b.value === v); });
    Object.entries(options).forEach(([v, t]) => wrap.append(el('button', { type: 'button', value: v, textContent: t, onclick: () => { paint(v); onpick(v); } })));
    paint(value);
    return wrap;
  }
  /** Butang yang meminta tekanan kedua sebelum membuang permainan semasa. */
  function sure(text, fn) {
    let t = null;
    const b = el('button', { type: 'button', class: 'btn btn-sm btn-light border', textContent: text });
    const calm = () => { clearTimeout(t); t = null; b.textContent = text; b.classList.remove('btn-warning'); };
    b.addEventListener('click', () => {
      if (t) { calm(); fn(); return; }
      b.textContent = 'Tekan sekali lagi';
      b.classList.add('btn-warning');
      t = setTimeout(calm, 3000);
    });
    return b;
  }
  /** Leret pada papan dan kekunci anak panah → 'up' | 'down' | 'left' | 'right'. */
  function steer(target, fn) {
    let from = null;
    target.addEventListener('pointerdown', (e) => { from = [e.clientX, e.clientY]; });
    target.addEventListener('pointermove', (e) => {
      if (!from) return;
      const dx = e.clientX - from[0], dy = e.clientY - from[1];
      if (Math.max(Math.abs(dx), Math.abs(dy)) < 24) return;
      from = null;
      fn(Math.abs(dx) > Math.abs(dy) ? (dx > 0 ? 'right' : 'left') : (dy > 0 ? 'down' : 'up'));
    });
    ['pointerup', 'pointercancel'].forEach((t) => window.addEventListener(t, () => { from = null; }));
    const keys = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' };
    document.addEventListener('keydown', (e) => {
      if (!keys[e.key] || state !== 'run') return;
      e.preventDefault();
      fn(keys[e.key]);
    });
  }
  /** Papan keputusan di atas permainan. */
  function result(host, icon, title, text, label, fn) {
    const p = el('div', { class: 'g-result g-pop', role: 'status' }, el('div', { class: 'e', textContent: icon }), el('div', { class: 'fw-bold fs-5', textContent: title }),
      el('div', { class: 'small mb-2', textContent: text }), el('button', { type: 'button', class: 'btn btn-gold', textContent: label, onclick: () => { p.remove(); fn(); } }));
    host.append(p);
    return p;
  }
  const shuffle = (a) => { for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; } return a; };

  // ===== Jam =====
  let state = 'ready';
  let endsAt = 0, closesAt = Infinity, warned = false, misses = 0;
  let ticker = null, beater = null, queue = Promise.resolve();
  let left = timed ? Number(box.dataset.left) : null;
  const show = (s) => { clock.textContent = timed ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : 'Cubaan'; };

  function body(action) {
    const f = new FormData();
    f.append('_token', csrf);
    f.append('action', action);
    return f;
  }
  /** Permintaan jam dihantar satu demi satu supaya jeda tidak mendahului mula. */
  function post(action) {
    const run = async () => {
      const r = await fetch(box.dataset.clock, { method: 'POST', headers: { Accept: 'application/json' }, body: body(action), keepalive: true, signal: AbortSignal.timeout(8000) });
      if ([401, 403, 419].includes(r.status)) location.reload();
      if (!r.ok) throw new Error(r.status);
      return r.json();
    };
    queue = queue.then(run, run);
    return queue;
  }

  const TEXT = {
    ready: () => ({ icon: box.dataset.icon, title: box.dataset.name, lines: def.how, go: 'Mula' }),
    paused: () => ({ icon: '⏸️', title: 'Dijeda', lines: ['Baki masa kamu disimpan.'], go: 'Sambung' }),
    lost: () => ({ icon: '📡', title: 'Sambungan terputus', lines: ['Permainan dijeda supaya masa kamu tidak hilang.', 'Semak internet, kemudian sambung.'], go: 'Sambung' }),
    over: () => ({ icon: '🌿', title: 'Masa bermain tamat', lines: ['Alhamdulillah, seronok bermain!', 'Jom rehatkan mata dan sambung kebaikan yang lain.'], end: true }),
    closed: () => ({ icon: '🌙', title: 'Waktu bermain sudah tamat', lines: ['Baki masa kamu disimpan untuk hari lain.'], end: true }),
    off: () => ({ icon: '🔒', title: 'Permainan ditutup', lines: ['Ayah atau ibu telah menutup permainan buat masa ini.'], end: true }),
  };
  function curtain(kind) {
    const t = TEXT[kind]();
    const go = t.go && el('button', { type: 'button', class: 'btn btn-gold btn-lg px-5', textContent: t.go, onclick: () => start(go) });
    cover.replaceChildren(...[el('div', { class: 'e', textContent: t.icon }), el('h2', { class: 'h4 mb-2', textContent: t.title }),
      ...t.lines.map((l) => el('p', { class: 'mb-1', textContent: l })),
      el('div', { class: 'd-grid gap-2 mt-3' }, go, t.end && box.dataset.deeds ? el('a', { class: 'btn btn-primary btn-lg', href: box.dataset.deeds, textContent: 'Lihat amalan saya' }) : null,
        kind === 'ready' ? null : el('a', { class: 'btn btn-light border', href: box.dataset.back, textContent: t.end ? 'Kembali' : 'Keluar' }))].filter(Boolean));
    cover.hidden = false;
    stage.inert = true;
    pauseBtn.disabled = true;
    go?.focus({ preventScroll: true });
  }

  async function start(btn) {
    if (state === 'run') return;
    btn.disabled = true;
    if (timed) {
      let r;
      try { r = await post('start'); } catch (e) { curtain('lost'); return; }
      if (r.state !== 'run') { finish(r.state); return; }
      sync(r);
      if (document.hidden) { state = 'run'; stop('paused'); return; }
      ticker = setInterval(tick, 250);
      beater = setInterval(beat, BEAT);
      misses = 0;
    }
    state = 'run';
    cover.hidden = true;
    stage.inert = false;
    pauseBtn.disabled = false;
    game.resume();
  }
  function sync(r) {
    endsAt = performance.now() + r.left * 1000;
    closesAt = r.closes === undefined ? Infinity : performance.now() + r.closes * 1000;
  }
  function tick() {
    const now = performance.now();
    left = Math.max(0, Math.ceil((endsAt - now) / 1000));
    show(left);
    clock.classList.toggle('is-low', left <= 60);
    if (left <= 60 && !warned) { warned = true; window.ghirasToast?.('Tinggal seminit lagi ⏳', 'warning'); }
    if (left <= 0) stop('over'); else if (now >= closesAt) stop('closed');
  }
  async function beat() {
    try {
      const r = await post('beat');
      misses = 0;
      if (state !== 'run') return;
      if (r.state === 'run') sync(r); else { halt(); curtain(r.state === 'paused' ? 'paused' : r.state); state = r.state; }
    } catch (e) {
      if (++misses >= 2 && state === 'run') stop('lost');
    }
  }
  function halt() {
    clearInterval(ticker);
    clearInterval(beater);
    game.pause();
  }
  function finish(kind) { state = kind; curtain(TEXT[kind] ? kind : 'over'); }
  /** Berhenti dan beritahu pelayan. beacon: halaman sedang ditutup atau disorok. */
  function stop(kind, beacon = false) {
    if (state !== 'run') return;
    halt();
    finish(kind);
    if (!timed) return;
    if (beacon && navigator.sendBeacon) navigator.sendBeacon(box.dataset.clock, body('pause'));
    else post('pause').catch(() => {});
  }

  pauseBtn.addEventListener('click', () => stop('paused'));
  document.addEventListener('visibilitychange', () => { if (document.hidden) stop('paused', true); });
  window.addEventListener('pagehide', () => stop('paused', true));

  if (timed) show(left); else show(0);
  const game = def.create({ stage, el, load, save, best, choice, sure, steer, result, shuffle, playing: () => state === 'run' });
  curtain('ready');
})();
