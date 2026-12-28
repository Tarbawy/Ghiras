/* Papan Dam dan Catur untuk permainan bersama. Dipanggil oleh bersama.js.
   Pelayan memegang peraturan dan jam; fail ini hanya melukis papan dan menghantar langkah yang dipilih. */
(function () {
  'use strict';

  // ===== Buah: lukisan sendiri, kotak 45 x 45. Raja memakai bulan sabit. =====
  const BASE = '<path d="M11 39.5c0-3 2-4.5 4-5h15c2 .5 4 2 4 5Z"/>';
  const SHAPES = {
    p: '<circle cx="22.5" cy="14" r="5.6"/><path d="M17 20.5h11l-1.6 2.6c.6 5 2.6 8.4 4.6 11.4h-17c2-3 4-6.4 4.6-11.4Z"/>' + BASE,
    r: '<path d="M12 9h4.5v3.5h3.7V9h4.6v3.5h3.7V9H33v8l-3 3v11l2 3.5H13l2-3.5V20l-3-3Z"/><path class="g" d="M15 20h15M15 31h15"/>' + BASE,
    b: '<circle cx="22.5" cy="7.8" r="2.6"/><path d="M22.5 10.5c5 3.8 8 8.2 8 12.5 0 3.6-1.6 6-3.5 7.5l1.5 4h-12l1.5-4c-1.9-1.5-3.5-3.9-3.5-7.5 0-4.3 3-8.7 8-12.5Z"/><path class="g" d="M25.5 15l-4.5 7M17 30.5h11"/>' + BASE,
    n: '<path d="M13.5 34.5c0-7.5 5.5-10 8-14.5-3 .2-4.5 2.3-7 3.8-1.400.8-3 .7-3.9-.6-.9-1.3-.6-2.600.3-3.9l5.6-8.300.6-4.8 4.4 3.3C29 9.7 33.5 16 33.5 25c0 4-.8 7-1.5 9.5Z"/><circle class="d" cx="18.8" cy="14.6" r="1.3"/><path class="g" d="M26.5 13.5c2.8 3.5 3.8 8 3.4 13"/>' + BASE,
    q: '<circle cx="8" cy="13" r="2.4"/><circle cx="17" cy="9" r="2.4"/><circle cx="28" cy="9" r="2.4"/><circle cx="37" cy="13" r="2.4"/><path d="M8.5 15l5 7L17 11l5.5 10L28 11l3.5 11 5-7-3.8 16-1.7 3.5H14L12.3 31Z"/><path class="g" d="M13 30.5h19"/>' + BASE,
    k: '<path d="M24.8 3.6a4.6 4.6 0 1 0 1.9 7.1 4 4 0 1 1-1.9-7.1Z"/><path d="M22.5 14.5c2.3 0 3.5 1.7 3.5 3.5 4-3 10.5-1.5 10.5 4.3 0 4.2-3.5 6.7-5.5 9.2v3H14v-3c-2-2.5-5.5-5-5.5-9.2 0-5.8 6.5-7.3 10.5-4.3 0-1.8 1.2-3.5 3.5-3.5Z"/><path class="g" d="M14 31.5h17M22.5 19.5v8"/>' + BASE,
    m: '<circle cx="22.5" cy="24" r="16.5"/><circle cx="22.5" cy="21.5" r="16.5"/><circle class="g" cx="22.5" cy="21.5" r="11"/>',
    h: '<circle cx="22.5" cy="25.5" r="16.5"/><circle cx="22.5" cy="20.5" r="16.5"/><path class="c" d="M13.5 27l-1.7-11 6 4.5 4.7-7.5 4.7 7.5 6-4.5-1.7 11Z"/>',
  };
  const NAMES = { p: 'Bidak', r: 'Benteng', b: 'Gajah', n: 'Kuda', q: 'Menteri', k: 'Raja', m: 'Buah', h: 'Haji' };
  const FULL = { p: 8, r: 2, b: 2, n: 2, q: 1, m: 12 };
  const COLOR = { w: 'putih', b: 'hitam' };
  const sideOf = (x) => (x === '.' ? null : x === x.toUpperCase() ? 'w' : 'b');
  const draw = (x) => `<svg viewBox="0 0 45 45" class="g-pc is-${sideOf(x)}" aria-hidden="true">${SHAPES[x.toLowerCase()]}</svg>`;
  const square = (i) => 'abcdefgh'[i % 8] + (8 - (i >> 3));
  const time = (ms) => { const s = Math.ceil(ms / 1000); return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; };
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  const WHY = {
    mate: () => 'Syahmat! Raja tidak dapat diselamatkan lagi.',
    stuck: (loser) => `${loser} tiada buah atau langkah lagi.`,
    time: (loser) => (loser ? `Masa ${loser} sudah habis.` : 'Masa habis, tetapi buah yang tinggal tidak cukup untuk menang.'),
    resign: (loser) => `${loser} mengaku kalah.`,
    agreed: () => 'Kedua-dua pemain bersetuju untuk seri.',
    stalemate: () => 'Raja tidak diserang, tetapi tiada langkah yang boleh dibuat.',
    material: () => 'Buah yang tinggal tidak cukup untuk menang.',
    repeat: () => 'Kedudukan yang sama berulang tiga kali.',
    slow: () => 'Terlalu lama tanpa buah dimakan.',
  };

  /** Sebab permainan tamat, dalam ayat. */
  function reason(state) {
    const { over, sides } = state.board;
    const loser = over.win && state.players.find((p) => p.id === sides[over.win === 'w' ? 'b' : 'w'])?.name;
    return WHY[over.by](loser);
  }

  /**
   * @param {function} el pembina elemen daripada bersama.js
   * @param {function} send hantar tindakan kepada pelayan sehingga diterima
   */
  function create(el, send) {
    let state = null, B = null, key = '', at = 0, picked = null, busy = false, flipped = null, shown = -1, ahead = false, begun = false, dismissed = null;
    const cells = Array.from({ length: 64 }, (_, i) => el('button', { type: 'button', class: 'g-sq ' + (((i >> 3) + i) % 2 ? 'is-dark' : 'is-light'), onclick: () => tap(i) }));
    const board = el('div', { class: 'g-board' });
    const ask = el('div', { class: 'g-promo', hidden: true });
    const strips = [el('div', { class: 'g-side' }), el('div', { class: 'g-side' })];
    const info = el('div', { class: 'g-say', role: 'status' });
    const tools = el('div', { class: 'g-tools' });
    const node = el('div', { class: 'g-duel' }, strips[0], el('div', { class: 'g-board-wrap' }, board, ask), strips[1], info, tools);

    const mine = (side) => state.me.some((m) => m.id === B.sides[side]);
    const who = (side) => state.players.find((p) => p.id === B.sides[side]);
    const myTurn = () => begun && !busy && !B.over && state.status === 'playing' && mine(B.turn);

    function layout() {
      const order = [...cells.keys()];
      board.replaceChildren(...(flipped ? order.reverse() : order).map((i) => cells[i]));
      board.classList.toggle('is-flipped', flipped);
    }

    function update(s) {
      state = s;
      B = s.board;
      at = performance.now();
      if (flipped === null) { flipped = !mine('w'); layout(); }
      if (busy && ahead && B.n === shown && !B.over) return; // jawapan lama tidak mengundurkan langkah yang sedang dihantar
      const k = [s.status, B.n, B.turn, B.offer, !!B.over, dismissed, begun, busy, s.players.map((p) => p.here).join()].join('|');
      if (k === key) return;
      key = k;
      if (shown !== B.n) { picked = B.must; ask.hidden = true; }
      paint();
      if (shown !== B.n && shown >= 0 && B.last && !ahead) slide(...B.last);
      ahead = false;
      shown = B.n;
      sides();
      controls();
    }
    const again = () => { key = ''; update({ ...state, board: { ...B, clock: remaining() } }); };

    function paint() {
      const can = myTurn() ? B.moves : [];
      const to = new Map(can.filter((m) => m[0] === picked).map((m) => [m[1], m]));
      const from = new Set(can.map((m) => m[0]));
      // Dam: tunjukkan buah yang wajib makan. Catur: terlalu banyak pilihan untuk ditandakan
      const hint = B.b.search(/[mh]/i) >= 0;
      cells.forEach((c, i) => {
        const x = B.b[i];
        if (c.piece !== x) { c.innerHTML = x === '.' ? '' : draw(x); c.piece = x; }
        const on = (name, v) => c.classList.toggle(name, !!v);
        on('is-last', B.last?.includes(i));
        on('is-picked', picked === i && myTurn());
        on('is-free', to.has(i) && x === '.');
        on('is-prey', to.has(i) && x !== '.');
        on('is-check', B.check === i);
        on('is-able', hint && from.has(i) && picked === null);
        c.setAttribute('aria-label', `${square(i)}${x === '.' ? '' : `, ${NAMES[x.toLowerCase()]} ${COLOR[sideOf(x)]}`}${to.has(i) ? ', boleh ke sini' : ''}`);
      });
    }

    /** Buah yang baru bergerak meluncur dari petak asalnya. */
    function slide(from, to) {
      if (calm.matches) return;
      const [a, b] = [from, to].map((i) => cells[i].getBoundingClientRect());
      cells[to].firstElementChild?.animate([{ transform: `translate(${a.x - b.x}px, ${a.y - b.y}px)`, zIndex: 5 }, { transform: 'none', zIndex: 5 }], { duration: 220, easing: 'ease-out' });
    }

    function tap(i) {
      if (!myTurn() || !ask.hidden) return;
      const move = B.moves.find((m) => m[0] === picked && m[1] === i);
      if (move) { if (move[2]) choose(move); else go(move); return; }
      if (B.must !== null) return;
      const movable = B.moves.some((m) => m[0] === i);
      if (!movable && sideOf(B.b[i]) === B.turn) {
        say(B.check !== null ? 'Raja sedang diserang. Selamatkan raja dahulu.' : B.b.search(/[mh]/i) >= 0 && canEat() ? 'Wajib makan! Pilih buah yang ditandakan.' : 'Buah ini tidak boleh bergerak sekarang.');
      }
      picked = movable && picked !== i ? i : null;
      paint();
    }
    /** Dam: langkah yang melompat melepasi buah lawan. */
    const canEat = () => B.moves.some(([a, b]) => {
      const step = Math.sign((b >> 3) - (a >> 3)) * 8 + Math.sign((b % 8) - (a % 8));
      for (let i = a + step; i !== b; i += step) if (B.b[i] !== '.') return true;
      return false;
    });

    function choose(move) {
      const s = B.turn;
      ask.replaceChildren(el('b', { textContent: 'Tukar bidak kepada:' }), el('div', {}, ...['q', 'r', 'b', 'n'].map((t) => {
        const b = el('button', { type: 'button', class: 'g-promo-btn', onclick: () => { ask.hidden = true; go(move, t); } });
        b.innerHTML = draw(s === 'w' ? t.toUpperCase() : t);
        b.append(el('small', { textContent: NAMES[t] }));
        return b;
      })));
      ask.hidden = false;
      ask.querySelector('button').focus();
    }

    async function go([from, to], promo) {
      const n = B.n, player = B.sides[B.turn];
      // Tunjukkan langkah serta-merta; keadaan sebenar menyusul daripada pelayan
      const x = B.b[from];
      cells[to].innerHTML = draw(promo ? (B.turn === 'w' ? promo.toUpperCase() : promo) : x);
      cells[to].piece = null;
      cells[from].innerHTML = '';
      cells[from].piece = null;
      picked = null;
      ahead = true;
      cells.forEach((c) => c.classList.remove('is-free', 'is-prey', 'is-picked', 'is-able'));
      slide(from, to);
      await act({ action: 'move', player, n, from, to, promo });
    }

    async function act(data) {
      busy = true;
      try { await send(data); } catch (e) { say(e.message); }
      busy = false;
      again();
    }

    // ===== Pemain dan jam =====
    function sides() {
      const order = flipped ? ['w', 'b'] : ['b', 'w'];
      order.forEach((s, i) => {
        const p = who(s), foe = s === 'w' ? 'b' : 'w';
        const eaten = lostBy(foe);
        strips[i].className = 'g-side' + (B.turn === s && !B.over && state.status === 'playing' ? ' is-turn' : '') + (p.here ? '' : ' is-away');
        const pile = el('span', { class: 'g-pile' });
        pile.innerHTML = eaten.map(draw).join('');
        pile.setAttribute('aria-label', `${eaten.length} buah dimakan`);
        const clock = el('span', { class: 'g-clock', role: 'timer' });
        clock.side = s;
        strips[i].replaceChildren(el('span', { class: 'e', textContent: p.avatar }), el('span', { class: 'min-w-0 flex-grow-1' }, el('b', { class: 'd-block text-truncate', textContent: p.name }),
          eaten.length ? pile : el('small', { textContent: p.here ? `Buah ${COLOR[s]}` : 'Terputus' })), clock);
      });
      tick();
    }
    /** Buah yang sudah hilang bagi satu pihak. Bidak yang naik pangkat tidak dikira sebagai dimakan. */
    function lostBy(s) {
      const have = {};
      for (const x of B.b) if (sideOf(x) === s) have[x.toLowerCase()] = (have[x.toLowerCase()] || 0) + 1;
      const set = B.b.search(/[mh]/i) >= 0 ? ['m'] : ['q', 'r', 'b', 'n', 'p'];
      if (set[0] === 'm') have.m = (have.m || 0) + (have.h || 0);
      else have.p = (have.p || 0) + ['q', 'r', 'b', 'n'].reduce((n, t) => n + Math.max(0, (have[t] || 0) - FULL[t]), 0);
      return set.flatMap((t) => Array(Math.max(0, FULL[t] - (have[t] || 0))).fill(s === 'w' ? t.toUpperCase() : t));
    }
    function remaining() {
      const c = { ...B.clock };
      if (begun && state.status === 'playing' && !B.over) c[B.turn] = Math.max(0, c[B.turn] - (performance.now() - at));
      return c;
    }
    function tick() {
      const c = remaining();
      strips.forEach((s) => {
        const k = s.querySelector('.g-clock');
        if (!k) return;
        const t = time(c[k.side]);
        if (k.textContent !== t) k.textContent = t;
        k.classList.toggle('is-low', c[k.side] <= 30000);
      });
    }

    // ===== Mesej dan butang =====
    function say(text) { info.textContent = text; }
    function controls() {
      if (B.over || state.status !== 'playing') { info.textContent = ''; tools.replaceChildren(); return; }
      const me = mine(B.turn) ? B.turn : mine('w') ? 'w' : 'b';
      const shared = mine('w') && mine('b');
      const name = who(B.turn).name;
      const check = B.check !== null ? 'Syah! ' : '';
      say(B.must !== null && mine(B.turn) ? 'Boleh makan lagi. Teruskan!' : check + (mine(B.turn) ? (shared ? `Giliran ${name}` : 'Giliran kamu') : `Menunggu ${name}…`));
      const other = B.offer && mine(B.offer === 'w' ? 'b' : 'w') ? (B.offer === 'w' ? 'b' : 'w') : null;
      if (other && dismissed !== B.n) {
        tools.replaceChildren(el('div', { class: 'g-offer' }, el('span', { textContent: `${who(B.offer).name} menawarkan seri.` }),
          el('button', { type: 'button', class: 'btn btn-primary btn-sm', textContent: 'Terima', onclick: () => act({ action: 'draw', player: B.sides[other] }) }),
          el('button', { type: 'button', class: 'btn btn-light border btn-sm', textContent: 'Teruskan', onclick: () => { dismissed = B.n; again(); } })));
        return;
      }
      const btn = (text, onclick, disabled) => el('button', { type: 'button', class: 'btn btn-light border btn-sm', textContent: text, onclick, disabled: !!disabled });
      tools.replaceChildren(btn('🔄 Pusing', () => { flipped = !flipped; layout(); again(); }),
        btn(B.offer ? 'Seri ditawarkan' : '🤝 Tawar seri', () => act({ action: 'draw', player: B.sides[me] }), B.offer || !begun || !mine(B.turn)),
        btn('🏳️ Mengaku kalah', () => {
          const sure = el('div', { class: 'g-offer' }, el('span', { textContent: shared ? `${who(me).name} mengaku kalah?` : 'Betul mahu mengaku kalah?' }),
            el('button', { type: 'button', class: 'btn btn-danger btn-sm', textContent: 'Ya', onclick: () => act({ action: 'resign', player: B.sides[me] }) }), btn('Tidak', controls));
          tools.replaceChildren(sure);
        }, !begun));
    }

    return { node, update, tick, begin() { begun = true; at = performance.now(); again(); } };
  }

  window.GhirasPapan = { create, reason };
})();
