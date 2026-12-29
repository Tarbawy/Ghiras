/* Permainan bersama: lobi, bilik menunggu, Kuiz Pantas dan Bina Masjid. Papan Dam Ular Ilmu dilukis oleh tangga.js, Dam dan Catur dilukis oleh papan.js, Taman Kata oleh kata.js.
   Pelayan memegang soalan, masa dan markah; fail ini hanya bertanya keadaan secara berkala (tiada websocket) dan melukisnya. */
(function () {
  'use strict';
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'fetch' };

  // ===== Lobi: segarkan senarai ajakan =====
  const lobby = document.getElementById('g-lobby');
  if (lobby?.dataset.url) {
    const refresh = async () => {
      if (document.hidden) return;
      try {
        const r = await fetch(lobby.dataset.url, { method: 'POST', headers: { ...headers, Accept: 'text/html' }, signal: AbortSignal.timeout(8000) });
        if (!r.ok || r.redirected) return;
        const html = await r.text(); // Blade telah menapis nama
        if (html !== lobby.last) lobby.innerHTML = lobby.last = html;
      } catch (e) { /* cuba lagi pada giliran seterusnya */ }
    };
    refresh();
    setInterval(refresh, 4000);
    document.addEventListener('visibilitychange', refresh);
  }

  const box = document.getElementById('g-room');
  if (!box) return;
  const stage = box.querySelector('[data-stage]');
  const clock = box.querySelector('.g-play-time');
  const TEAM = box.dataset.game === 'masjid';
  const DUEL = ['dam', 'catur'].includes(box.dataset.game);
  const WORDS = box.dataset.game === 'kata';
  const RACE = box.dataset.game === 'damular'; // ruang soalan biasa, tetapi soalan dibuka serentak setiap pusingan
  const LIVE = DUEL || WORDS; // papan yang dilukis daripada keadaan pelayan, tanpa ruang soalan
  const TOTAL_Q = Number(box.dataset.questions);

  function el(tag, props = {}, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(props)) {
      if (k === 'class') n.className = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else if (k in n) n[k] = v;
      else n.setAttribute(k, v);
    }
    n.append(...kids.filter((x) => x !== null && x !== undefined && x !== false));
    return n;
  }
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

  // ===== Pelayan =====
  let state = null, sent = 0, applied = 0, misses = 0, pollTimer = null;
  let startsAt = 0, endsAt = 0;

  async function call(data, url = box.dataset.url) {
    const seq = ++sent;
    const r = await fetch(url, { method: 'POST', headers: { ...headers, 'Content-Type': 'application/json' }, body: JSON.stringify(data), signal: AbortSignal.timeout(8000) });
    if ([401, 403, 419].includes(r.status)) { location.reload(); return new Promise(() => {}); }
    const d = await r.json();
    if (r.status === 422) throw Object.assign(new Error(d.error || d.message), { told: true });
    if (!r.ok) throw new Error(r.status);
    misses = 0;
    if (seq > applied) { applied = seq; apply(d); } // respons yang tiba lewat tidak menimpa keadaan yang lebih baharu
    return d;
  }
  /** Ulang sehingga pelayan menjawab; pelayan mengabaikan jawapan yang sama jika ia sudah diterima. */
  async function insist(data) {
    for (;;) {
      try { return await call(data); } catch (e) {
        if (e.told) throw e;
        lost();
        await sleep(1500);
      }
    }
  }
  function lost() { if (++misses === 2) window.ghirasToast?.('Talian terputus. Sedang mencuba semula…', 'warning'); }

  const ended = () => ['done', 'cancelled'].includes(state?.status);
  async function poll() {
    clearTimeout(pollTimer);
    if (document.hidden || ended()) return;
    try { await call({ action: 'poll' }); } catch (e) { if (!e.told) lost(); }
    clearTimeout(pollTimer);
    if (!ended()) pollTimer = setTimeout(poll, (LIVE || RACE) && state?.status === 'playing' ? 1000 : 1500);
  }
  // Skrin tidak padam semasa menunggu atau bermain (jika telefon menyokongnya)
  const awake = () => { if (!document.hidden && !ended()) navigator.wakeLock?.request('screen').catch(() => {}); };
  document.addEventListener('visibilitychange', () => { poll(); awake(); });

  // ===== Lukis mengikut keadaan =====
  let view = null;
  function apply(d) {
    const was = state?.status;
    state = d;
    if (d.status === 'cancelled' || !d.in) {
      if (was !== 'cancelled') { stage.replaceChildren(note('👋', d.in ? 'Permainan ini telah ditutup.' : 'Permainan sudah bermula tanpa kamu.', 'Ajak semula atau sertai permainan lain.'), back()); }
      state.status = 'cancelled';
      return;
    }
    if (d.status === 'playing') {
      startsAt = performance.now() + d.starts_in;
      endsAt = performance.now() + d.ends_in;
    }
    if (d.status === 'waiting') waiting();
    else if (d.status === 'playing') playing();
    else if (d.status === 'done' && was !== 'done') finished();
  }
  const note = (icon, title, text) => el('div', { class: 'g-card text-center' }, el('div', { style: 'font-size:3rem', textContent: icon }), el('h2', { class: 'h5', textContent: title }), el('p', { class: 'mb-0', textContent: text }));
  const back = () => el('a', { class: 'btn btn-primary btn-lg w-100', href: box.dataset.back, textContent: 'Kembali' });

  // ===== Menunggu pemain =====
  function waiting() {
    if (view?.kind !== 'waiting') {
      const list = el('div', { class: 'g-seats' });
      const action = el('div', { class: 'd-grid gap-2 my-3' });
      const call = box.dataset.call && el('button', { type: 'button', class: 'btn btn-outline-primary w-100 mb-3', textContent: '📣 Panggil ayah atau ibu', onclick: callParents });
      const share = box.querySelector('[data-share-form]').content.cloneNode(true).firstElementChild;
      share.querySelector('form').addEventListener('submit', join);
      stage.replaceChildren(el('div', { class: 'g-card' }, el('ul', { class: 'mb-0 ps-3' }, box.querySelector('[data-how]').content.cloneNode(true))),
        el('div', { class: 'g-section-title', textContent: 'Siapa sudah sedia?' }), list, action, ...(call ? [call] : []), share);
      view = { kind: 'waiting', list, action, share, call };
    }
    const here = state.players.filter((p) => p.here);
    view.list.replaceChildren(...state.players.map((p) => el('div', { class: 'g-seat' + (p.here ? '' : ' is-away') }, el('span', { class: 'e', textContent: p.avatar }), el('b', { textContent: p.name }), el('small', { textContent: p.here ? 'Sedia' : 'Terputus' }))),
      ...(state.players.length < 2 ? [el('div', { class: 'g-seat is-empty' }, el('span', { class: 'e', textContent: '…' }), el('b', { textContent: 'Menunggu' }), el('small', { textContent: box.dataset.call ? 'kawan bermain' : 'anak' }))] : []));
    const key = `${state.host}-${here.length > 1}`;
    if (view.key !== key) {
      view.key = key;
      view.action.replaceChildren(state.host
        ? el('button', { type: 'button', class: 'btn btn-gold btn-lg', disabled: here.length < 2, textContent: here.length < 2 ? 'Menunggu seorang lagi…' : 'Mula sekarang', onclick: begin })
        : el('p', { class: 'text-center text-muted mb-0', textContent: 'Tunggu sebentar. Permainan akan dimulakan oleh yang mengajak.' }));
    }
    if (view.call) view.call.hidden = !state.host || state.players.length >= Number(box.dataset.max);
    // Satu peranti untuk paling ramai dua orang
    view.share.hidden = state.me.length > 1 || state.players.length >= Number(box.dataset.max);
    view.share.querySelectorAll('[data-sib]').forEach((l) => { l.hidden = state.players.some((p) => String(p.id) === l.dataset.sib); });
    if (![...view.share.querySelectorAll('[data-sib]')].some((l) => !l.hidden)) view.share.hidden = true;
  }
  async function callParents(e) {
    const b = e.currentTarget;
    b.disabled = true;
    try {
      const r = await fetch(box.dataset.call, { method: 'POST', headers, signal: AbortSignal.timeout(8000) });
      if (!r.ok) throw new Error(r.status);
      window.ghirasToast?.((await r.json()).sent ? 'Ayah dan ibu sudah diberitahu. Tunggu sebentar ya!' : 'Beritahu ayah atau ibu supaya membuka Main bersama di telefon mereka.', 'success');
      setTimeout(() => { b.disabled = false; }, 30000);
    } catch (err) { window.ghirasToast?.('Belum dapat memanggil. Cuba lagi.', 'warning'); b.disabled = false; }
  }
  async function begin(e) {
    const b = e.currentTarget;
    b.disabled = true;
    try { await call({ action: 'start' }); } catch (err) { window.ghirasToast?.(err.told ? err.message : 'Talian terputus. Cuba lagi.', 'warning'); b.disabled = false; }
  }
  async function join(e) {
    e.preventDefault();
    const f = e.currentTarget, msg = f.querySelector('[data-error]'), b = f.querySelector('button');
    msg.textContent = '';
    b.disabled = true;
    try { await call({ child: Number(f.elements.child.value), pin: f.elements.pin.value }, box.dataset.share); f.elements.pin.blur(); } catch (err) { msg.textContent = err.told ? err.message : 'Talian terputus. Cuba lagi.'; }
    f.elements.pin.value = '';
    b.disabled = false;
  }
  box.querySelector('[data-exit]').addEventListener('click', async (e) => {
    if (state?.status !== 'waiting') return;
    e.preventDefault();
    try { await call({ action: 'leave' }); } catch (err) { /* bilik akan ditutup sendiri */ }
    location.href = box.dataset.back;
  });

  // ===== Bermain =====
  function playing() {
    if (LIVE) { live(); return; }
    if (view?.kind !== 'playing') {
      const hud = el('div', { class: 'g-hud' });
      const count = el('div', { class: 'g-count', role: 'status' });
      const panels = state.me.map((m) => panel(m, state.me.length > 1));
      const race = RACE ? window.GhirasTangga.create(el) : null;
      stage.replaceChildren(el('div', { class: 'g-table' + (panels.length > 1 ? ' is-duo' : '') + (TEAM ? ' is-team' : '') + (RACE ? ' is-race' : '') }, race ? race.node : hud, ...panels.map((p) => p.node)), count);
      view = { kind: 'playing', hud, count, panels, race, mosque: TEAM ? mosque(hud) : null, tick: setInterval(tick, 200) };
      clock.hidden = false;
      tick();
    }
    hud();
    state.me.forEach((m) => view.panels.find((p) => p.id === m.id)?.sync(m));
  }
  const papanBaharu = () => (WORDS ? window.GhirasKata : window.GhirasPapan).create(el, insist);
  function live() {
    if (view?.kind !== 'playing') {
      const count = el('div', { class: 'g-count', role: 'status' });
      const papan = papanBaharu();
      stage.replaceChildren(papan.node, count);
      view = { kind: 'playing', count, papan, panels: [], tick: setInterval(tick, 200) };
    }
    view.papan.update(state);
    tick();
  }
  function tick() {
    if (state.status !== 'playing') { clearInterval(view.tick); return; }
    const wait = startsAt - performance.now();
    if (LIVE) view.papan.tick();
    const left = Math.max(0, Math.ceil((endsAt - performance.now()) / 1000));
    const shown = Math.min(left, RACE ? 480 : 240);
    clock.lastElementChild.textContent = `${Math.floor(shown / 60)}:${String(shown % 60).padStart(2, '0')}`;
    clock.lastElementChild.classList.toggle('is-low', left <= 30);
    view.count.hidden = wait <= 0;
    if (wait > 0) view.count.textContent = Math.ceil(wait / 1000);
    else if (!view.begun) { view.begun = true; view.panels.forEach((p) => p.ask()); view.papan?.begin(); }
  }
  function hud() {
    if (RACE) { view.race.update(state); return; }
    if (TEAM) { view.mosque(state.bricks, state.total); return; }
    view.hud.replaceChildren(...state.players.map((p) => el('div', { class: 'g-score' + (p.mine ? ' is-me' : '') + (p.here ? '' : ' is-away') }, el('span', { class: 'e', textContent: p.avatar }),
      el('span', { class: 'min-w-0' }, el('b', { class: 'd-block text-truncate', textContent: p.name }), el('small', { textContent: p.done ? 'Selesai' : `Soalan ${Math.min(p.answered + 1, TOTAL_Q)}/${TOTAL_Q}` })), el('span', { class: 'pts', textContent: p.score }))));
  }

  /** Ruang menjawab bagi seorang anak. Dua ruang jika peranti dikongsi. */
  function panel(me, duo) {
    const body = el('div', { class: 'g-turn-body' });
    const head = el('div', { class: 'g-turn-head' });
    const node = el('section', { class: 'g-turn', 'aria-label': me.name }, head, body);
    let q = null, busy = false, resting = false, alarm = null, round = RACE ? state.board.n : 0;
    const say = (icon, text) => body.replaceChildren(el('div', { class: 'g-turn-note' }, el('div', { class: 'e', textContent: icon }), el('div', { textContent: text })));

    function sync(m) {
      const was = me;
      me = m;
      head.replaceChildren(...[duo && el('b', { textContent: `${m.avatar} ${m.name}` }), el('span', { class: 'small', textContent: RACE ? `Petak ${state.board.pos[m.id]} · ${m.correct} betul` : TEAM ? (m.need ? `${m.need} bata lagi untuk bahagian kamu` : '✅ Bahagian kamu cukup') : `${m.correct} betul` })].filter(Boolean));
      if (TEAM && resting && m.build && !was.build) ask();
      if (!RACE) return;
      if (state.board.n !== round) { // semua buah bergerak, kemudian soalan pusingan baharu dibuka
        round = state.board.n;
        clearTimeout(alarm);
        q?.buttons.forEach((b) => { b.disabled = true; });
        q = null;
        body.querySelector('.g-tunggu')?.remove();
        if (!state.board.over) setTimeout(ask, state.board.opens_in + 50);
      }
    }
    async function ask() {
      if (RACE && busy && state.status === 'playing') { setTimeout(ask, 300); return; }
      if (busy || state.status !== 'playing') return;
      if (me.done) { say('🏁', 'Selesai! Tunggu yang lain sekejap.'); return; }
      if (TEAM && !me.build) { resting = true; say('💪', 'Bahagian kamu siap. Beri semangat kepada yang lain!'); return; }
      busy = true;
      resting = false;
      let d;
      try { d = await insist({ action: 'next', player: me.id }); } catch (e) { busy = false; return; }
      busy = false;
      if (d.question) show(d.question);
      else if (d.wait) setTimeout(ask, d.wait + 50);
      else if (RACE && state.status === 'playing' && state.board.ready.includes(me.id)) say('⏳', 'Tunggu yang lain menjawab…'); // halaman dimuat semula
      else if (state.status === 'playing') setTimeout(ask, 800);
    }
    function show(x) {
      q = x;
      const opts = x.o.map((t, i) => el('button', { type: 'button', class: 'g-opt' + (x.oar ? ' is-ar' : ''), textContent: t, lang: x.oar ? 'ar' : '', dir: x.oar ? 'rtl' : 'auto', onclick: () => pick(i) }));
      const bar = x.left === null ? null : el('div', { class: 'g-fuse' }, el('i'));
      body.replaceChildren(...[bar, x.jump && el('div', { class: `g-khas is-${x.jump}`, textContent: x.jump === 'up' ? `Soalan tangga! Betul: naik ke petak ${x.to}` : `🐍 Soalan ular! Salah: turun ke petak ${x.to}` }),
        el('div', { class: 'small text-muted', textContent: x.ask }),
        el('div', { class: 'g-soal' + (x.ar ? ' is-ar' : '') + (x.q.length > 28 ? ' is-long' : ''), textContent: x.q, lang: x.ar ? 'ar' : '', dir: x.ar ? 'rtl' : 'auto' }), el('div', { class: 'g-opts' }, ...opts)].filter(Boolean));
      q.buttons = opts;
      if (bar) {
        const i = bar.firstChild;
        i.style.width = `${x.left / x.limit / 10}%`;
        i.getBoundingClientRect(); // mula animasi daripada lebar semasa
        i.style.transition = `width ${x.left}ms linear`;
        i.style.width = '0';
        alarm = setTimeout(() => pick(-1), x.left);
      }
    }
    async function pick(i) {
      if (busy || !q) return;
      busy = true;
      clearTimeout(alarm);
      const mine = q;
      const fuse = body.querySelector('.g-fuse i');
      if (fuse) { fuse.style.width = getComputedStyle(fuse).width; fuse.style.transition = 'none'; }
      mine.buttons.forEach((b) => { b.disabled = true; });
      mine.buttons[i]?.classList.add('is-picked');
      let d;
      try { d = await insist({ action: 'answer', player: me.id, n: mine.n, choice: i }); } catch (e) { d = {}; }
      q = null;
      busy = false;
      if (!d.result) { if (state.status === 'playing' && !RACE) setTimeout(ask, 800); return; }
      const r = d.result;
      mine.buttons[r.a]?.classList.add('is-right');
      if (!r.ok) mine.buttons[i]?.classList.add('is-wrong');
      body.append(el('div', { class: 'g-verdict' + (r.ok ? ' is-ok' : ''), role: 'status', textContent: r.ok ? (TEAM ? '🧱 Betul! Satu bata lagi' : '✅ Betul!') : r.late ? '⏰ Masa tamat' : 'Belum tepat. Lihat jawapan yang betul' }));
      if (RACE) {
        body.lastChild.textContent = raceVerdict(mine, r);
        if (mine.n === round) body.append(el('div', { class: 'g-tunggu small text-muted', textContent: 'Tunggu yang lain menjawab…' }));
        return;
      }
      setTimeout(ask, r.ok ? 900 : TEAM ? 3000 : 2000);
    }
    function raceVerdict(x, r) {
      if (r.ok) return x.jump === 'up' ? `✅ Betul! Naik tangga ke petak ${x.to}` : `✅ ${x.jump ? 'Terlepas daripada ular!' : 'Betul!'} Maju ${r.steps} petak`;
      return `${r.late ? '⏰ Masa tamat.' : 'Belum tepat.'} ${x.jump === 'down' ? `Turun ke petak ${x.to}` : x.jump ? 'Belum dapat naik tangga' : 'Cuba lagi soalan seterusnya'}`;
    }
    sync(me);
    return { id: me.id, node, sync, ask };
  }

  // ===== Lukisan masjid =====
  function mosque(host) {
    const NS = 'http://www.w3.org/2000/svg';
    const svg = (tag, a, ...kids) => { const n = document.createElementNS(NS, tag); Object.entries(a).forEach(([k, v]) => n.setAttribute(k, v)); n.append(...kids); return n; };
    const SHAPE = 'M44 176V50L53 26L62 50V140H78V112H108V100C108 66 134 50 160 40C186 50 212 66 212 100V112H242V140H258V50L267 26L276 50V176Z';
    const part = (x, y) => {
      if ((x >= 44 && x <= 62) || (x >= 258 && x <= 276)) return y > 50 ? 'menara' : y > 24 ? 'kubah' : null;
      if (y > 140 && x > 62 && x < 258) return 'dinding';
      if (y > 112 && x > 78 && x < 242) return 'dinding';
      return y > 34 && x > 106 && x < 214 ? 'kubah' : null;
    };
    const COLORS = { dinding: ['#fde68a', '#fcd34d', '#fbd38d'], menara: ['#fef3c7', '#fde68a', '#fef9c3'], kubah: ['#10b981', '#059669', '#34d399'] };
    const cells = [];
    for (let row = 0; row < 25; row++) {
      const y = 170 - row * 6;
      for (let x = 38 - (row % 2 ? 5 : 0); x < 282; x += 10) {
        const p = part(x + 5, y + 3) || part(x + 1, y + 3) || part(x + 9, y + 3);
        if (p) cells.push(svg('rect', { x: x + 0.4, y: y + 0.4, width: 9.2, height: 5.2, rx: 1, fill: COLORS[p][(row * 7 + x) % 3], class: 'b' }));
      }
    }
    const id = 'masjid-bentuk';
    const lights = svg('g', { class: 'siap' },
      svg('path', { d: 'M148 176V152C148 144 154 139 160 135C166 139 172 144 172 152V176Z', fill: '#92400e' }),
      ...[94, 122, 198, 226].map((x) => svg('path', { d: `M${x - 6} 158V140C${x - 6} 135 ${x - 3} 132 ${x} 129C${x + 3} 132 ${x + 6} 135 ${x + 6} 140V158Z`, fill: '#38bdf8' })),
      svg('path', { d: 'M160 40V30', stroke: '#b45309', 'stroke-width': 2 }), svg('path', { d: 'M164 16a8 8 0 1 0 0 13a6.5 6.5 0 1 1 0-13Z', fill: '#f59e0b' }));
    const label = el('div', { class: 'g-bricks' });
    const mates = el('div', { class: 'g-mates' });
    const pic = svg('svg', { viewBox: '0 10 320 172', class: 'g-mosque', role: 'img', 'aria-label': 'Masjid yang sedang dibina' },
      svg('clipPath', { id }, svg('path', { d: SHAPE })), svg('path', { d: SHAPE, class: 'rangka' }), svg('g', { 'clip-path': `url(#${id})` }, ...cells), lights, svg('path', { d: 'M10 177H310', class: 'tanah' }));
    host.replaceChildren(pic, label, mates);
    return (done, total) => {
      const n = Math.round((cells.length * done) / total);
      cells.forEach((c, i) => c.classList.toggle('on', i < n));
      pic.classList.toggle('is-siap', done >= total);
      label.textContent = `🧱 ${done} daripada ${total} bata`;
      mates.replaceChildren(...state.players.map((p) => el('span', { class: 'g-chip' + (p.enough ? ' g-chip-emerald' : ''), title: p.name, textContent: `${p.avatar} ${p.name} ${p.enough ? '✅' : '…'}` })));
    };
  }

  // ===== Keputusan =====
  async function finished() {
    clearTimeout(pollTimer);
    if (view?.kind === 'playing') {
      clearInterval(view.tick);
      if (LIVE) view.papan.update(state); else hud();
      await sleep(1300 + (view.race?.busy() ?? 0)); // beri masa melihat jawapan atau bata terakhir
    }
    clock.hidden = true;
    const wins = state.players.filter((p) => p.winner);
    const mine = state.players.filter((p) => p.mine);
    const parts = [];
    if (TEAM) {
      const pic = el('div', { class: 'g-hud' });
      mosque(pic)(state.bricks, state.total);
      parts.push(note(state.won ? '🎉' : '🧱', state.won ? 'Alhamdulillah, masjid siap!' : 'Masa tamat. Hampir siap!', state.won ? 'Kamu semua berjaya kerana saling membantu.' : `${state.bricks} daripada ${state.total} bata sudah diletakkan. Jom cuba sekali lagi bersama.`), el('div', { class: 'g-card g-table is-team' }, pic));
    } else if (DUEL) {
      const won = wins.some((p) => p.mine);
      parts.push(note(!wins.length ? '🤝' : won ? '🏆' : '🌱', wins.length ? `${wins[0].name} menang!` : 'Seri! Sama-sama hebat', window.GhirasPapan.reason(state)));
      if (wins.length && !won) parts[0].append(el('p', { class: 'mb-0 mt-1 text-muted', textContent: 'Ucapkan tahniah kepada pemenang. Cuba lagi nanti!' }));
      const papan = papanBaharu();
      papan.update(state);
      parts.push(papan.node);
    } else {
      const happy = mine.some((p) => p.winner);
      parts.push(note(happy ? '🏆' : '🌱', !wins.length ? 'Permainan tamat' : wins.length > 1 ? 'Seri! Sama-sama hebat' : `${wins[0].name} menang!`, happy || !wins.length ? 'Alhamdulillah, usaha yang baik.' : 'Ucapkan tahniah kepada pemenang. Cuba lagi nanti!'),
        el('div', { class: 'g-card' }, ...[...state.players].sort((a, b) => b.score - a.score).map((p) => el('div', { class: 'g-score' + (p.mine ? ' is-me' : '') }, el('span', { class: 'e', textContent: p.avatar }), el('b', { class: 'flex-grow-1', textContent: `${p.name}${p.winner ? ' 🏆' : ''}` }), el('span', { class: 'pts', textContent: RACE ? `Petak ${p.score}` : p.score })))));
      if (RACE) {
        const papan = window.GhirasTangga.create(el);
        papan.update(state);
        parts.push(papan.node);
      }
      if (WORDS) {
        const papan = papanBaharu();
        papan.update(state);
        parts.push(papan.node);
      }
    }
    const paid = mine.filter((p) => 'gp' in p); // ibu bapa tidak menerima GP
    if (Number(box.dataset.cap) && paid.length) {
      parts.push(el('div', { class: 'g-card' }, ...paid.map((p) => el('div', { class: 'd-flex align-items-center gap-2 py-1' }, el('span', { class: 'fs-4', textContent: p.avatar }), el('span', { class: 'flex-grow-1 small', textContent: p.gp ? p.name
        : p.effort ? `${p.name}: GP permainan untuk hari ini sudah penuh` : `${p.name}: ${WORDS ? `tanam sekurang-kurangnya ${box.dataset.effort} kata` : DUEL ? `main sekurang-kurangnya ${box.dataset.effort} langkah` : `jawab sekurang-kurangnya ${box.dataset.effort} soalan dengan betul`} untuk mendapat GP` }), p.gp ? el('b', { class: 'text-gold g-pop', textContent: `🪙 +${p.gp} GP` }) : null))));
    }
    stage.replaceChildren(...parts, el('div', { class: 'd-grid gap-2 mt-3' }, el('button', { type: 'button', class: 'btn btn-gold btn-lg', textContent: 'Main sekali lagi', onclick: () => box.querySelector('[data-again]').submit() }), back()));
    view = { kind: 'done' };
    window.scrollTo({ top: 0 });
  }

  poll();
  awake();
})();
