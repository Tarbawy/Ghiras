/* 2048: leret untuk menggabungkan nombor yang sama. Permainan yang belum selesai disimpan. */
'use strict';
(window.GhirasGames ||= {})['2048'] = {
  how: ['Leret ke atas, bawah, kiri atau kanan.', 'Dua nombor yang sama akan bergabung. Capai 2048!'],
  create({ stage, el, load, save, best, sure, steer, result, playing }) {
    const N = 4;
    let grid, score, won, over = false, panel = null; // grid[y][x] = {v, el} | null

    const scoreEl = el('span', { class: 'g-chip g-chip-emerald' });
    const bestEl = el('span', { class: 'g-chip g-chip-gold' });
    const layer = el('div', { class: 'g-2048-tiles' });
    const board = el('div', { class: 'g-board g-2048' }, ...Array.from({ length: N * N }, () => el('i')), layer);
    stage.append(el('div', { class: 'g-play-head' }, el('span', { class: 'd-flex gap-1' }, scoreEl, bestEl), sure('Mula semula', fresh)), board,
      el('p', { class: 'small text-muted text-center mt-2 mb-0', textContent: 'Kumpulkan nombor besar di satu penjuru.' }));

    const cells = () => grid.flatMap((row, y) => row.map((t, x) => [t, x, y]));
    function place(t, x, y) { t.el.style.setProperty('--x', x); t.el.style.setProperty('--y', y); }
    function dress(t) {
      t.el.className = `g-tile v${Math.min(t.v, 4096)}`;
      t.el.textContent = t.v;
      t.el.dataset.len = String(t.v).length;
    }
    function put(v, x, y, pop) {
      const t = { v, el: el('b') };
      dress(t);
      place(t, x, y);
      if (pop) t.el.classList.add('new');
      layer.append(t.el);
      grid[y][x] = t;
    }
    function spawn() {
      const free = cells().filter(([t]) => !t);
      if (!free.length) return;
      const [, x, y] = free[Math.floor(Math.random() * free.length)];
      put(Math.random() < 0.9 ? 2 : 4, x, y, true);
    }
    function paint() {
      scoreEl.textContent = `Skor ${score}`;
      bestEl.textContent = `Rekod ${Math.max(score, load('rekod-skor', 0))}`;
    }
    function keep() { save('papan', over ? null : { g: grid.map((r) => r.map((t) => t?.v || 0)), score, won }); }
    function clear() {
      panel?.remove();
      layer.replaceChildren();
      grid = Array.from({ length: N }, () => Array(N).fill(null));
      over = false;
    }
    function fresh() {
      if (grid) best('skor', score);
      clear();
      [score, won] = [0, false];
      spawn();
      spawn();
      paint();
      keep();
    }
    const stuck = () => cells().every(([t, x, y]) => t && grid[y][x + 1]?.v !== t.v && grid[y + 1]?.[x]?.v !== t.v);

    function move(d) {
      if (over || panel?.isConnected || !playing()) return;
      const flip = d === 'right' || d === 'down', tall = d === 'up' || d === 'down';
      let moved = false;
      for (let line = 0; line < N; line++) {
        const at = (i) => { const k = flip ? N - 1 - i : i; return tall ? [line, k] : [k, line]; };
        const tiles = [];
        for (let i = 0; i < N; i++) { const [x, y] = at(i); if (grid[y][x]) tiles.push([grid[y][x], i]); grid[y][x] = null; }
        let to = 0;
        for (let i = 0; i < tiles.length; i++, to++) {
          const [t, was] = tiles[i];
          const [x, y] = at(to);
          const next = tiles[i + 1]?.[0];
          place(t, x, y);
          grid[y][x] = t;
          if (next && next.v === t.v) {
            place(next, x, y);
            next.el.classList.add('gone');
            setTimeout(() => next.el.remove(), 130);
            t.v *= 2;
            score += t.v;
            dress(t);
            t.el.classList.add('merge');
            t.el.addEventListener('animationend', () => t.el.classList.remove('merge'), { once: true });
            moved = true;
            i++;
          } else if (was !== to) moved = true;
        }
      }
      if (!moved) return;
      spawn();
      paint();
      if (!won && cells().some(([t]) => t?.v >= 2048)) {
        won = true;
        panel = result(board, '🏆', 'MasyaAllah, 2048!', 'Boleh teruskan untuk nombor yang lebih besar.', 'Teruskan', () => {});
      } else if (stuck()) {
        over = true;
        const r = best('skor', score);
        panel = result(board, r.fresh ? '🏆' : '🔢', r.fresh ? 'Rekod baharu!' : 'Papan sudah penuh', `Skor kamu ${score}.`, 'Main lagi', fresh);
      }
      keep();
    }

    const old = load('papan');
    if (old?.g?.length === N) {
      clear();
      [score, won] = [old.score, old.won];
      old.g.forEach((r, y) => r.forEach((v, x) => { if (v) put(v, x, y); }));
      paint();
    } else fresh();
    steer(board, move);
    return { resume() {}, pause() { if (!over) { best('skor', score); keep(); } } };
  },
};
