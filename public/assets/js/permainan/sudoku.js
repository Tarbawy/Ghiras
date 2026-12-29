/* Sudoku: teka-teki dijana dalam telefon dan sentiasa mempunyai satu jawapan sahaja. Yang belum selesai disimpan. */
'use strict';
(window.GhirasGames ||= {}).sudoku = {
  how: ['Isi 1 hingga 9 supaya tiada nombor berulang dalam baris, lajur dan kotak.', 'Guna Nota untuk menanda kemungkinan.'],
  create({ stage, el, load, save, choice, sure, result, shuffle, playing }) {
    const LEVELS = { mudah: ['Mudah', 42], sederhana: ['Sederhana', 34], sukar: ['Sukar', 28] };
    const box = (i) => Math.floor(i / 27) * 3 + Math.floor((i % 9) / 3);
    const PEERS = Array.from({ length: 81 }, (_, i) => Array.from({ length: 81 }, (_, j) => j).filter((j) => j !== i
      && (Math.floor(i / 9) === Math.floor(j / 9) || i % 9 === j % 9 || box(i) === box(j))));

    /** Selesaikan dengan memilih petak yang paling sedikit pilihannya dahulu. Pulangkan bilangan jawapan (sehingga had). */
    function solve(g, limit, random) {
      let at = -1, opts = null;
      for (let i = 0; i < 81; i++) {
        if (g[i]) continue;
        let used = 0;
        for (const p of PEERS[i]) used |= 1 << g[p];
        const o = [];
        for (let n = 1; n <= 9; n++) if (!(used & (1 << n))) o.push(n);
        if (!opts || o.length < opts.length) { at = i; opts = o; if (o.length < 2) break; }
      }
      if (at < 0) return 1;
      let count = 0;
      for (const n of random ? shuffle(opts) : opts) {
        g[at] = n;
        count += solve(g, limit - count, random);
        if (count >= limit) { if (!random) g[at] = 0; return count; }
      }
      g[at] = 0;
      return count;
    }
    function make(clues) {
      const answer = Array(81).fill(0);
      solve(answer, 1, true);
      const g = [...answer];
      let left = 81;
      for (const i of shuffle([...g.keys()])) {
        if (left <= clues) break;
        const v = g[i];
        g[i] = 0;
        if (solve([...g], 2) === 1) left--; else g[i] = v;
      }
      return { given: g, answer, cells: [...g], notes: Array(81).fill(0), wrong: [], done: false };
    }

    let level = LEVELS[load('tahap')] ? load('tahap') : 'mudah';
    let p, sel = -1, noting = false, panel = null;

    const cells = Array.from({ length: 81 }, (_, i) => el('button', { type: 'button', tabIndex: -1, onclick: () => pick(i) }));
    const grid = el('div', { class: 'g-sudoku', role: 'group', 'aria-label': 'Papan sudoku' }, ...cells);
    const board = el('div', { class: 'g-solo' }, grid);
    const digits = Array.from({ length: 9 }, (_, i) => el('button', { type: 'button', textContent: i + 1, onclick: () => enter(i + 1) }));
    const tool = (icon, text, fn) => el('button', { type: 'button', class: 'btn btn-light border', onclick: fn }, el('i', { class: `bi bi-${icon}` }), ' ' + text);
    const noteBtn = tool('pencil', 'Nota', () => { noting = !noting; paint(); });
    stage.append(
      el('div', { class: 'g-play-head' }, choice('Tahap', Object.fromEntries(Object.entries(LEVELS).map(([k, v]) => [k, v[0]])), level, (v) => { level = v; save('tahap', v); open(); }), sure('Baharu', fresh)),
      board, el('div', { class: 'g-digits' }, ...digits),
      el('div', { class: 'g-sudoku-tools' }, noteBtn, tool('eraser', 'Padam', () => enter(0)), tool('check2-circle', 'Semak', check)));

    const keep = () => save('papan-' + level, p);
    function pick(i) { sel = i; paint(); }
    function fresh() { panel?.remove(); p = make(LEVELS[level][1]); sel = -1; keep(); paint(); }
    /** Setiap tahap menyimpan teka-tekinya sendiri, jadi menukar tahap tidak membuang kerja anak. */
    function open() {
      panel?.remove();
      const old = load('papan-' + level);
      if (!old || old.done || old.cells?.length !== 81) return fresh();
      p = old;
      sel = -1;
      paint();
    }
    function enter(n) {
      if (sel < 0 || p.given[sel] || p.done || !playing()) return;
      if (n && noting) {
        if (p.cells[sel]) return;
        p.notes[sel] ^= 1 << n;
      } else {
        p.cells[sel] = p.cells[sel] === n ? 0 : n;
        p.notes[sel] = 0;
        if (p.cells[sel]) PEERS[sel].forEach((j) => { p.notes[j] &= ~(1 << n); });
      }
      p.wrong = p.wrong.filter((i) => i !== sel);
      if (p.cells.every((v, i) => v === p.answer[i])) {
        p.done = true;
        panel = result(board, '🎉', 'Tahniah, selesai!', 'Sabar dan teliti membuahkan hasil.', 'Teka-teki baharu', fresh);
      }
      keep();
      paint();
    }
    function check() {
      p.wrong = p.cells.flatMap((v, i) => (v && v !== p.answer[i] ? [i] : []));
      window.ghirasToast?.(p.wrong.length ? `${p.wrong.length} nombor perlu dibetulkan.` : 'Semua yang diisi setakat ini betul. 👍', p.wrong.length ? 'warning' : 'success');
      keep();
      paint();
    }
    function paint() {
      const v = sel >= 0 ? p.cells[sel] : 0;
      cells.forEach((c, i) => {
        const n = p.cells[i];
        const clash = n && PEERS[i].some((j) => p.cells[j] === n);
        c.className = [p.given[i] ? 'given' : '', i === sel ? 'sel' : sel >= 0 && PEERS[sel].includes(i) ? 'peer' : '', v && n === v && i !== sel ? 'same' : '',
          clash || p.wrong.includes(i) ? 'bad' : ''].filter(Boolean).join(' ');
        c.setAttribute('aria-label', `Baris ${Math.floor(i / 9) + 1}, lajur ${(i % 9) + 1}: ${n || 'kosong'}`);
        if (n || !p.notes[i]) c.textContent = n || '';
        else c.replaceChildren(el('span', { class: 'notes' }, ...Array.from({ length: 9 }, (_, k) => el('i', { textContent: p.notes[i] & (1 << (k + 1)) ? k + 1 : '' }))));
      });
      digits.forEach((b, i) => b.classList.toggle('full', p.cells.filter((n) => n === i + 1).length >= 9));
      noteBtn.classList.toggle('on', noting);
      noteBtn.setAttribute('aria-pressed', noting);
    }
    document.addEventListener('keydown', (e) => {
      if (!playing()) return;
      const go = { ArrowUp: -9, ArrowDown: 9, ArrowLeft: -1, ArrowRight: 1 }[e.key];
      if (go) { e.preventDefault(); pick(sel < 0 ? 0 : (sel + go + 81) % 81); }
      else if (/^[1-9]$/.test(e.key)) enter(Number(e.key));
      else if (e.key === 'Backspace' || e.key === 'Delete' || e.key === '0') enter(0);
      else if (e.key.toLowerCase() === 'n') { noting = !noting; paint(); }
    });
    open();
    return { resume() {}, pause() { keep(); } };
  },
};
