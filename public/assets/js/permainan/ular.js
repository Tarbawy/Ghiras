/* Ular: makan buah, jangan langgar badan sendiri. Tahap Mudah boleh menembusi dinding. */
'use strict';
(window.GhirasGames ||= {}).ular = {
  how: ['Leret skrin atau tekan anak panah untuk membelok.', 'Makan buah dan jangan langgar badan sendiri.'],
  create({ stage, el, load, save, best, choice, steer, result }) {
    const N = 15;
    const LEVELS = { mudah: ['Mudah', 230], sederhana: ['Sederhana', 170], laju: ['Laju', 115] };
    const DIRS = { up: [0, -1], down: [0, 1], left: [-1, 0], right: [1, 0] };
    const FRUIT = ['🍎', '🍌', '🍇', '🍉', '🍓', '🥭', '🍍', '🍒'];
    let level = LEVELS[load('tahap')] ? load('tahap') : 'mudah';
    let snake, prev, dir, turns, food, score, dead, waiting, frame = null, last = 0, acc = 0, panel = null;

    const scoreEl = el('span', { class: 'g-chip g-chip-emerald' });
    const bestEl = el('span', { class: 'g-chip g-chip-gold' });
    const canvas = el('canvas', { class: 'g-snake', role: 'img', 'aria-label': 'Papan permainan ular' });
    const hint = el('div', { class: 'g-snake-hint', textContent: 'Leret untuk mula' });
    const board = el('div', { class: 'g-board' }, canvas, hint);
    const pad = el('div', { class: 'g-dpad' }, ...[['up', 'Atas'], ['left', 'Kiri'], ['down', 'Bawah'], ['right', 'Kanan']].map(([d, t]) =>
      el('button', { type: 'button', class: 'is-' + d, 'aria-label': t, onpointerdown: (e) => { e.preventDefault(); turn(d); }, onclick: (e) => { if (e.detail === 0) turn(d); } },
        el('i', { class: `bi bi-caret-${d}-fill` }))));
    stage.append(
      el('div', { class: 'g-play-head' }, choice('Tahap', Object.fromEntries(Object.entries(LEVELS).map(([k, v]) => [k, v[0]])), level, (v) => { level = v; save('tahap', v); reset(); }),
        el('span', { class: 'd-flex gap-1' }, scoreEl, bestEl)), board, pad);
    const g = canvas.getContext('2d');

    function reset() {
      panel?.remove();
      snake = [[7, 8], [6, 8], [5, 8], [4, 8]];
      prev = snake.map((p) => [...p]);
      dir = 'right'; turns = []; score = 0; dead = false; acc = 0;
      drop();
      wait();
      paintScore();
      draw(1);
    }
    function wait() { waiting = true; hint.hidden = false; }
    function drop() {
      const free = [];
      for (let y = 0; y < N; y++) for (let x = 0; x < N; x++) if (!snake.some((s) => s[0] === x && s[1] === y)) free.push([x, y]);
      food = free.length ? { at: free[Math.floor(Math.random() * free.length)], icon: FRUIT[Math.floor(Math.random() * FRUIT.length)] } : null;
    }
    function paintScore() {
      scoreEl.textContent = `Skor ${score}`;
      bestEl.textContent = `Rekod ${load('rekod-' + level, 0)}`;
    }
    function turn(d) {
      if (dead || !frame) return;
      const from = turns[turns.length - 1] || dir;
      const back = DIRS[from][0] + DIRS[d][0] === 0 && DIRS[from][1] + DIRS[d][1] === 0;
      if (waiting && !back) { waiting = false; hint.hidden = true; acc = 0; }
      if (d !== from && !back && turns.length < 2) turns.push(d);
    }
    function step() {
      dir = turns.shift() || dir;
      let [x, y] = [snake[0][0] + DIRS[dir][0], snake[0][1] + DIRS[dir][1]];
      if (level === 'mudah') [x, y] = [(x + N) % N, (y + N) % N];
      const eats = food && x === food.at[0] && y === food.at[1];
      const tail = snake[snake.length - 1];
      // Hujung ekor akan bergerak, jadi petaknya selamat kecuali ular sedang memanjang
      const hit = x < 0 || y < 0 || x >= N || y >= N || snake.some((s) => s[0] === x && s[1] === y && (eats || s !== tail));
      if (hit) return over();
      prev = snake.map((p) => [...p]);
      snake.unshift([x, y]);
      if (eats) { prev.push([...tail]); score++; drop(); paintScore(); if (!food) return over(); } else snake.pop();
    }
    function over() {
      dead = true;
      prev = snake.map((p) => [...p]);
      const r = best(level, score);
      paintScore();
      panel = result(board, r.fresh ? '🏆' : '🐍', r.fresh ? 'Rekod baharu!' : 'Cubaan yang baik!', `Kamu makan ${score} buah.`, 'Main lagi', reset);
    }
    function draw(t) {
      const size = canvas.clientWidth || 300;
      const dpr = Math.min(3, window.devicePixelRatio || 1);
      if (canvas.width !== Math.round(size * dpr)) canvas.width = canvas.height = Math.round(size * dpr);
      g.setTransform(dpr, 0, 0, dpr, 0, 0);
      const c = size / N;
      const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
      for (let y = 0; y < N; y++) for (let x = 0; x < N; x++) {
        g.fillStyle = (x + y) % 2 ? (dark ? '#143026' : '#d3f1da') : (dark ? '#173a2d' : '#dff7e4');
        g.fillRect(x * c, y * c, c + 1, c + 1);
      }
      if (food) {
        g.font = `${c * 0.82}px sans-serif`;
        g.textAlign = 'center';
        g.textBaseline = 'middle';
        g.fillText(food.icon, (food.at[0] + 0.5) * c, (food.at[1] + 0.56) * c);
      }
      // Kedudukan antara langkah; petak yang menembusi dinding terus dilukis di tempat baharu
      const pts = snake.map((s, i) => {
        const p = prev[i] || s;
        const far = Math.abs(p[0] - s[0]) + Math.abs(p[1] - s[1]) > 1;
        return far ? s : [p[0] + (s[0] - p[0]) * t, p[1] + (s[1] - p[1]) * t];
      }).map(([x, y]) => [(x + 0.5) * c, (y + 0.5) * c]);
      g.lineCap = g.lineJoin = 'round';
      for (let i = pts.length - 1; i >= 0; i--) {
        g.strokeStyle = i % 2 ? '#10b981' : '#059669';
        g.lineWidth = c * (i ? 0.72 : 0.86);
        g.beginPath();
        g.moveTo(...pts[i]);
        const n = pts[i + 1];
        if (n && Math.hypot(n[0] - pts[i][0], n[1] - pts[i][1]) < c * 1.6) g.lineTo(...n); else g.lineTo(pts[i][0] + 0.01, pts[i][1]);
        g.stroke();
      }
      const [dx, dy] = DIRS[dir];
      for (const side of [-1, 1]) {
        const ex = pts[0][0] + dx * c * 0.16 - dy * side * c * 0.2, ey = pts[0][1] + dy * c * 0.16 + dx * side * c * 0.2;
        g.fillStyle = '#fff'; g.beginPath(); g.arc(ex, ey, c * 0.14, 0, 7); g.fill();
        g.fillStyle = '#1e293b'; g.beginPath(); g.arc(ex + dx * c * 0.05, ey + dy * c * 0.05, c * 0.075, 0, 7); g.fill();
      }
    }
    function loop(now) {
      frame = requestAnimationFrame(loop);
      const dt = Math.min(100, now - last);
      last = now;
      const ms = LEVELS[level][1];
      if (!waiting && !dead) {
        acc += dt;
        while (acc >= ms && !dead) { acc -= ms; step(); }
      }
      draw(waiting || dead ? 1 : acc / ms);
    }
    steer(board, turn);
    reset();
    return {
      resume() { if (!dead) { prev = snake.map((p) => [...p]); wait(); } last = performance.now(); frame = requestAnimationFrame(loop); },
      pause() { cancelAnimationFrame(frame); frame = null; },
    };
  },
};
