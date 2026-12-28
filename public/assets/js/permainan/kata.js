/* Taman Kata: petak kebun 11 x 11, huruf di tangan dan giliran. Dipanggil oleh bersama.js.
   Pelayan memegang senarai kata, mata dan masa; fail ini hanya melukis kebun dan menghantar huruf yang disusun. */
(function () {
  'use strict';
  const SIZE = 11, CENTER = 60;
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const time = (ms) => { const s = Math.ceil(ms / 1000); return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; };

  /**
   * @param {function} el pembina elemen daripada bersama.js
   * @param {function} send hantar tindakan kepada pelayan sehingga diterima
   */
  function create(el, send) {
    let state = null, B = null, at = 0, key = '', begun = false, busy = false;
    let put = new Map();          // petak => indeks huruf di tangan
    let cursor = null, step = 1;  // petak seterusnya, dan arah: 1 melintang, 11 menegak
    let held = null, swapping = null, order = [], turn = -1, rackKey = '', told = '';

    const cells = Array.from({ length: SIZE * SIZE }, (_, i) => el('button', { type: 'button', class: 'g-petak', onclick: () => tapCell(i) }));
    const board = el('div', { class: 'g-kebun-kata' }, ...cells);
    const people = el('div', { class: 'g-giliran' });
    const news = el('div', { class: 'g-berita' });
    const info = el('div', { class: 'g-say', role: 'status' });
    const rack = el('div', { class: 'g-huruf' });
    const tools = el('div', { class: 'g-tools' });
    const node = el('div', { class: 'g-kata' }, people, board, news, info, rack, tools);

    const name = (id) => state.players.find((p) => p.id === id)?.name ?? '';
    const isMine = (id) => state.me.some((m) => m.id === id);
    const live = () => begun && state.status === 'playing' && !B.over;
    const myTurn = () => live() && !busy && isMine(B.turn);
    /** Anak yang hurufnya dipaparkan: yang mendapat giliran, atau pemilik peranti semasa menunggu. */
    const holder = () => (isMine(B.turn) ? B.turn : state.me[0].id);
    const letters = () => B.racks[holder()] ?? [];

    function update(s) {
      const first = !B;
      state = s;
      B = s.board;
      at = performance.now();
      if (first) {
        board.dir = B.lang === 'ar' ? 'rtl' : 'ltr';
        node.classList.toggle('is-ar', B.lang === 'ar');
        node.lang = B.lang;
      }
      if (turn !== B.n) {
        turn = B.n;
        reset();
        told = '';
        if (!first) grow();
      }
      const k = [s.status, B.n, !!B.over, begun, busy, JSON.stringify(B.hint), s.players.map((p) => p.here).join()].join('|');
      if (k !== key) { key = k; paint(); }
    }
    const again = () => { key = ''; B = { ...B, left: left() }; update({ ...state, board: B }); };

    function reset() {
      put = new Map();
      held = null;
      swapping = null;
      cursor = null;
      step = 1;
      const k = `${holder()}|${letters().join('')}`;
      if (k !== rackKey) { rackKey = k; order = letters().map((_, i) => i); }
    }

    // ===== Lukis =====
    function paint() {
      const mine = letters();
      const last = [...B.log].reverse().find((e) => e.kind === 'word');
      const at = new Map([...put].map(([c, t]) => [c, mine[t]]));
      cells.forEach((c, i) => {
        const l = B.grid[i] || at.get(i) || '';
        const drop = B.drops.includes(i), fly = B.fly === i;
        const mark = l ? '' : fly ? '🦋' : drop ? '💧' : i === CENTER && !B.log.length && B.grid[i] === '' ? '🌱' : i === cursor && !l ? (step === 1 ? (B.lang === 'ar' ? '←' : '→') : '↓') : '';
        const text = l || mark;
        if (c.textContent !== text) c.textContent = text;
        const on = (cls, v) => c.classList.toggle(cls, !!v);
        on('is-huruf', l);
        on('is-baru', at.has(i));
        on('is-emas', l && B.gold.includes(l));
        on('is-akhir', last?.cells.includes(i));
        on('is-air', drop && !l);
        on('is-rama', fly && !l);
        on('is-kursor', i === cursor && myTurn());
        on('is-menegak', i === cursor && step === 11);
        on('is-petunjuk', B.hint?.cells.includes(i) && !l);
        const where = `Baris ${Math.floor(i / SIZE) + 1}, lajur ${(i % SIZE) + 1}`;
        c.setAttribute('aria-label', `${where}: ${l || (fly ? 'rama-rama, mata dua kali ganda' : drop ? 'air, tambah 3 mata' : 'kosong')}`);
      });
      paintPeople();
      paintNews(last);
      paintRack(mine);
      paintTools();
    }

    function paintPeople() {
      people.hidden = state.status === 'done'; // keputusan sudah menunjukkan mata
      people.replaceChildren(...B.order.map((id) => {
        const p = state.players.find((x) => x.id === id);
        const now = B.turn === id && live();
        const clock = now ? el('span', { class: 'g-jam', role: 'timer' }) : null;
        return el('div', { class: 'g-orang' + (now ? ' is-turn' : '') + (p.here ? '' : ' is-away') }, el('span', { class: 'e', textContent: p.avatar }),
          el('span', { class: 'min-w-0 flex-grow-1' }, el('b', { class: 'd-block text-truncate', textContent: p.name }), clock ?? el('small', { textContent: p.here ? 'Menunggu' : 'Terputus' })), el('span', { class: 'pts', textContent: p.score }));
      }));
      tick();
    }

    /** Kata terakhir dengan ejaan penuh dan maknanya, jika ada dalam bank perkataan. */
    function paintNews(last) {
      const e = B.log[B.log.length - 1];
      if (!e) { news.replaceChildren(el('small', { textContent: 'Kata pertama melalui petak 🌱' })); return; }
      const extra = { late: 'kehabisan masa', swap: 'menukar huruf', skip: 'melangkau giliran' }[e.kind];
      news.replaceChildren(...[
        last && el('span', { class: 'g-kata-baru' }, el('b', { textContent: last.spell, lang: B.lang, dir: 'auto' }), el('small', { textContent: ` +${last.points} ${name(last.id)}` })),
        last?.mean && el('small', { class: 'g-makna', textContent: `📖 ${last.mean}`, dir: 'auto' }),
        extra && el('small', { textContent: `${name(e.id)} ${extra}` })].filter(Boolean));
    }

    function paintRack(mine) {
      const used = new Set(put.values());
      rack.hidden = state.status !== 'playing';
      rack.dir = board.dir;
      rack.replaceChildren(...order.map((t) => el('button', {
        type: 'button', lang: B.lang, textContent: mine[t], disabled: used.has(t) || !isMine(B.turn), onclick: () => tapTile(t),
        class: 'g-jubin' + (used.has(t) ? ' is-guna' : '') + (B.gold.includes(mine[t]) ? ' is-emas' : '') + (held === t || swapping?.has(t) ? ' is-pilih' : '') + (B.hint?.tiles.includes(t) && !used.has(t) ? ' is-petunjuk' : ''),
      })));
    }

    function paintTools() {
      if (!live()) { info.textContent = ''; tools.replaceChildren(); return; }
      const btn = (text, onclick, cls = 'btn-light border', disabled = false) => el('button', { type: 'button', class: `btn ${cls}`, textContent: text, onclick, disabled });
      if (!isMine(B.turn)) {
        info.textContent = `Menunggu ${name(B.turn)}…`;
        tools.replaceChildren();
        return;
      }
      const shared = state.me.length > 1;
      info.textContent = told || (swapping ? 'Pilih huruf yang mahu ditukar. Giliran kamu akan tamat.'
        : B.hint ? `Susun huruf bertanda di petak bertanda.${B.hint.mean ? ` Maknanya: ${B.hint.mean}` : ''}`
          : put.size ? 'Sudah siap? Tekan Tanam.' : `${shared ? `Giliran ${name(B.turn)}` : 'Giliran kamu'}. ${cursor === null ? 'Tekan petak mula, kemudian huruf.' : 'Tekan petak itu sekali lagi untuk menukar arah.'}`);
      if (swapping) {
        tools.replaceChildren(btn('Batal', () => { swapping = null; again(); }), btn('Langkau giliran', () => act({ action: 'swap', tiles: [] })),
          btn(`Tukar ${swapping.size || ''} huruf`.replace('  ', ' '), () => act({ action: 'swap', tiles: [...swapping] }), 'btn-primary', !swapping.size || busy));
        return;
      }
      const left = B.hints[B.turn];
      tools.replaceChildren(put.size ? btn('↩️ Kosongkan', () => { put.clear(); held = null; cursor = null; told = ''; again(); }) : btn('🔀 Acak', () => { shuffle(); again(); }),
        btn('🔁 Tukar', () => { put.clear(); held = null; swapping = new Set(); told = ''; again(); }),
        btn(`💡 ${left}`, () => { put.clear(); act({ action: 'hint' }); }, 'btn-light border', !left || !!B.hint || busy),
        btn('🌱 Tanam', plant, 'btn-gold', !put.size || busy));
      tools.children[2].setAttribute('aria-label', `Petunjuk, tinggal ${left}`);
    }
    function shuffle() {
      for (let i = order.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [order[i], order[j]] = [order[j], order[i]]; }
    }

    // ===== Menyusun huruf =====
    const filled = (i) => B.grid[i] !== '' || put.has(i);
    /** Petak kosong seterusnya mengikut arah, melepasi huruf yang sudah ada; null di tepi kebun. */
    function after(i) {
      for (;;) {
        if (step === 1 ? i % SIZE === SIZE - 1 : i >= SIZE * (SIZE - 1)) return null;
        i += step;
        if (!filled(i)) return i;
      }
    }
    function tapCell(i) {
      if (!myTurn() || swapping) return;
      told = '';
      if (put.has(i)) {
        put.delete(i);
        cursor = i;
      } else if (B.grid[i] !== '') {
        // Mula daripada huruf yang sudah ada: teruskan selepasnya
        const n = after(i);
        if (n !== null) cursor = n;
      } else if (held !== null) {
        put.set(i, held);
        held = null;
        cursor = guess(i);
      } else if (cursor === i) {
        step = step === 1 ? 11 : 1;
      } else {
        cursor = i;
      }
      again();
    }
    /** Arah mengikut huruf yang sudah diletakkan dalam giliran ini. */
    function guess(i) {
      const other = [...put.keys()].find((c) => c !== i);
      if (other !== undefined) step = Math.floor(other / SIZE) === Math.floor(i / SIZE) ? 1 : 11;
      return after(i);
    }
    function tapTile(t) {
      if (!myTurn()) return;
      told = '';
      if (swapping) {
        if (!swapping.delete(t)) swapping.add(t);
      } else if (cursor !== null && !filled(cursor)) {
        put.set(cursor, t);
        cursor = after(cursor);
      } else {
        held = held === t ? null : t;
      }
      again();
    }
    function plant() { act({ action: 'plant', cells: [...put] }); }

    async function act(data) {
      if (busy) return;
      busy = true;
      told = '';
      const n = B.n;
      again();
      try { await send({ ...data, player: B.turn, n }); } catch (e) { told = e.message; }
      busy = false;
      if (B.n === n && data.action !== 'plant') swapping = null;
      again();
    }

    /** Huruf baharu tumbuh satu demi satu. */
    function grow() {
      const e = B.log[B.log.length - 1];
      if (calm.matches || e?.kind !== 'word') return;
      e.cells.forEach((c, i) => cells[c].animate([{ transform: 'scale(.2)' }, { transform: 'scale(1.18)' }, { transform: 'none' }], { duration: 420, delay: i * 70, easing: 'ease-out', fill: 'backwards' }));
    }

    // ===== Masa =====
    const left = () => (live() ? Math.max(0, B.left - (performance.now() - at)) : B.left);
    function tick() {
      const c = people.querySelector('.g-jam');
      if (!c) return;
      const ms = left(), t = time(ms);
      if (c.lastText !== t) { c.lastText = t; c.textContent = `⏳ ${t}`; }
      c.classList.toggle('is-low', ms <= 15000);
    }

    return { node, update, tick, begin() { begun = true; at = performance.now(); again(); } };
  }

  window.GhirasKata = { create };
})();
