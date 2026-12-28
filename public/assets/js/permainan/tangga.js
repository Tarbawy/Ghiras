/* Dam Ular Ilmu: papan 8 x 8, tangga, ular dan buah pemain. Dipanggil oleh bersama.js, yang melukis ruang soalan.
   Pelayan menentukan setiap pergerakan; fail ini hanya melukis papan dan menghidupkan pergerakan pusingan lepas. */
(function () {
  'use strict';
  const SIDE = 8, HOME = 64, U = 100;
  const NS = 'http://www.w3.org/2000/svg';
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const RINGS = ['#dc2626', '#2563eb', '#d97706', '#7c3aed', '#0891b2', '#db2777'];
  const SKINS = [['#15803d', '#bbf7d0'], ['#7c3aed', '#ddd6fe'], ['#be185d', '#fbcfe8'], ['#0369a1', '#bae6fd'], ['#c2410c', '#fed7aa']];
  const svg = (tag, a, ...kids) => { const n = document.createElementNS(NS, tag); Object.entries(a).forEach(([k, v]) => n.setAttribute(k, v)); n.append(...kids); return n; };

  /** Pusat petak dalam unit papan. Petak 1 di kiri bawah; baris berselang-seli arah. */
  function at(s) {
    const row = Math.floor((s - 1) / SIDE), i = (s - 1) % SIDE;
    return [((row % 2 ? SIDE - 1 - i : i) + 0.5) * U, (SIDE - row - 0.5) * U];
  }

  function ladder([a, b]) {
    const [x1, y1] = at(a), [x2, y2] = at(b);
    const len = Math.hypot(x2 - x1, y2 - y1), nx = ((y1 - y2) / len) * 17, ny = ((x2 - x1) / len) * 17;
    const g = svg('g', { class: 'tangga' });
    const line = (p, w, c) => svg('path', { d: p, stroke: c, 'stroke-width': w, 'stroke-linecap': 'round', fill: 'none' });
    const rails = [1, -1].map((k) => `M${x1 + nx * k} ${y1 + ny * k}L${x2 + nx * k} ${y2 + ny * k}`).join('');
    const n = Math.round(len / 36);
    let rungs = '';
    for (let i = 1; i < n; i++) {
      const x = x1 + ((x2 - x1) * i) / n, y = y1 + ((y2 - y1) * i) / n;
      rungs += `M${x + nx} ${y + ny}L${x - nx} ${y - ny}`;
    }
    g.append(line(rails + rungs, 13, '#fffbeb'), line(rungs, 6, '#d97706'), line(rails, 8, '#92400e'));
    return g;
  }

  /** Badan ular beralun dari kepala ke ekor. */
  function snake([a, b], skin) {
    const [x1, y1] = at(a), [x2, y2] = at(b);
    const len = Math.hypot(x2 - x1, y2 - y1), ux = (x2 - x1) / len, uy = (y2 - y1) / len;
    const waves = Math.max(2, Math.round(len / 110)), pts = [];
    for (let i = 0; i <= waves * 10; i++) {
      const t = i / (waves * 10), w = Math.sin(t * waves * Math.PI) * 20 * Math.min(1, (1 - t) * 4);
      pts.push(`${(x1 + ux * len * t - uy * w).toFixed(1)} ${(y1 + uy * len * t + ux * w).toFixed(1)}`);
    }
    const d = `M${pts.join('L')}`;
    const [dark, light] = skin;
    const body = svg('path', { d, class: 'badan', stroke: dark, 'stroke-width': 22, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', fill: 'none' });
    const turn = (Math.atan2(-uy, -ux) * 180) / Math.PI;
    const head = svg('g', { transform: `translate(${x1} ${y1}) rotate(${turn})` },
      svg('path', { d: 'M22 0H36M36 0l8-6M36 0l8 6', stroke: '#dc2626', 'stroke-width': 4, 'stroke-linecap': 'round', fill: 'none' }),
      svg('ellipse', { rx: 27, ry: 20, fill: dark, stroke: '#fff', 'stroke-width': 3 }),
      ...[-9, 9].flatMap((y) => [svg('circle', { cx: 8, cy: y, r: 6.5, fill: '#fff' }), svg('circle', { cx: 10, cy: y, r: 3.2, fill: '#111827' })]));
    const g = svg('g', { class: 'ular' }, svg('path', { d, stroke: '#fff', 'stroke-width': 28, 'stroke-linecap': 'round', fill: 'none' }), body,
      svg('path', { d, stroke: light, 'stroke-width': 7, 'stroke-dasharray': '3 17', 'stroke-linecap': 'round', fill: 'none' }), head);
    g.body = body;
    return g;
  }

  function create(el) {
    const art = svg('svg', { viewBox: `0 0 ${SIDE * U} ${SIDE * U}`, 'aria-hidden': 'true' });
    const cells = el('div', { class: 'g-lantai' });
    const board = el('div', { class: 'g-dam-ular', role: 'img' }, cells, art);
    const people = el('div', { class: 'g-pelumba' });
    const node = el('div', { class: 'g-tangga' }, people, board);
    const snakes = {}, pieces = {};
    let round = null, moving = 0;

    function build(state) {
      const numbers = [];
      for (let row = SIDE - 1; row >= 0; row--) {
        for (let c = 0; c < SIDE; c++) {
          const s = row * SIDE + (row % 2 ? SIDE - 1 - c : c) + 1;
          cells.append(el('span', { class: (row + c) % 2 ? 'b' : '' }));
          const [x, y] = at(s);
          // Nombor di atas tangga dan ular supaya sentiasa boleh dibaca
          numbers.push(svg('text', s === HOME ? { x: x, y: y + 22, class: 'tamat' } : { x: x - 44, y: y - 22 }, s === HOME ? '🏁' : s));
        }
      }
      const up = state.board.jumps.filter(([a, b]) => b > a), down = state.board.jumps.filter(([a, b]) => b < a);
      down.forEach((j, i) => { snakes[j[0]] = snake(j, SKINS[i % SKINS.length]); });
      art.append(...up.map(ladder), ...Object.values(snakes), ...numbers);
      state.players.forEach((p, i) => {
        pieces[p.id] = el('span', { class: 'g-buah' + (p.mine ? ' is-me' : ''), title: p.name, textContent: p.avatar });
        pieces[p.id].style.setProperty('--cincin', RINGS[i % RINGS.length]);
        board.append(pieces[p.id]);
      });
    }

    const css = ([x, y]) => ({ left: `${x / SIDE}%`, top: `${y / SIDE}%` });
    /** Beberapa buah di petak yang sama disusun mengelilingi pusatnya. */
    function spot(id, pos) {
      const same = Object.keys(pos).filter((k) => pos[k] === pos[id]), [x, y] = at(pos[id]);
      if (same.length < 2) return [x, y];
      const t = (2 * Math.PI * same.indexOf(String(id))) / same.length + Math.PI;
      return [x + Math.cos(t) * 24, y + Math.sin(t) * 24];
    }
    /** Laluan buah: petak demi petak, terus melalui tangga, atau mengikut badan ular. */
    function route(m) {
      if (m.kind === 'walk') return Array.from({ length: m.to - m.from + 1 }, (_, i) => at(m.from + i));
      if (m.kind === 'slide') {
        const p = snakes[m.from].body, len = p.getTotalLength();
        return Array.from({ length: 21 }, (_, i) => { const q = p.getPointAtLength((len * i) / 20); return [q.x, q.y]; });
      }
      return [at(m.from), at(m.to)];
    }

    function update(state) {
      const B = state.board, first = round === null;
      if (first) build(state);
      const moved = !first && round !== B.n;
      round = B.n;
      for (const id of Object.keys(pieces)) {
        const to = css(spot(id, B.pos)), m = B.moves[id];
        Object.assign(pieces[id].style, to);
        if (moved && m && m.from !== m.to && !calm.matches) {
          const ms = m.kind === 'walk' ? (m.to - m.from) * 230 : 1300;
          moving = Math.max(moving, performance.now() + ms);
          pieces[id].animate([...route(m).map(css), to], { duration: ms, easing: m.kind === 'walk' ? 'linear' : 'ease-in-out' });
        }
      }
      const playing = state.status === 'playing';
      people.hidden = !playing; // keputusan sudah menunjukkan petak
      people.replaceChildren(...state.players.map((p, i) => {
        const chip = el('span', { class: 'g-pelari' + (p.mine ? ' is-me' : '') + (p.here ? '' : ' is-away') }, el('span', { class: 'e', textContent: p.avatar }), el('b', { class: 'text-truncate', textContent: p.name }),
          el('span', { class: 'pts', textContent: B.pos[p.id] }), el('span', { class: 's', textContent: !p.here ? '📵' : B.ready.includes(p.id) ? '✅' : '💭', title: !p.here ? 'Terputus' : B.ready.includes(p.id) ? 'Sudah menjawab' : 'Sedang berfikir' }));
        chip.style.setProperty('--cincin', RINGS[i % RINGS.length]);
        return chip;
      }));
      board.setAttribute('aria-label', `Papan dam ular. ${state.players.map((p) => `${p.name} di petak ${B.pos[p.id]}`).join(', ')}`);
    }

    return { node, update, /** Baki masa pergerakan (ms). */ busy: () => Math.max(0, moving - performance.now()) };
  }

  window.GhirasTangga = { create };
})();
