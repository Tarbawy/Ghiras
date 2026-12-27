/* Padanan kad: cari pasangan. Set Jawi dan Asmaul Husna memadankan tulisan dengan sebutan atau maknanya. */
'use strict';
(window.GhirasGames ||= {}).kad = {
  how: ['Buka dua kad setiap kali.', 'Ingat tempatnya dan cari semua pasangan.'],
  create({ stage, el, load, save, best, choice, result, shuffle }) {
    const same = (x) => [x, x];
    const SETS = {
      haiwan: ['🐱 Haiwan', ['🐱', '🐰', '🦁', '🐘', '🦒', '🐢', '🐬', '🦋', '🐝', '🐫', '🦜', '🐼', '🐠', '🐓', '🐐', '🐄'].map(same)],
      jawi: ['ج Jawi', [['ا', 'Alif'], ['ب', 'Ba'], ['ت', 'Ta'], ['ج', 'Jim'], ['چ', 'Ca'], ['خ', 'Kha'], ['د', 'Dal'], ['ر', 'Ra'], ['ز', 'Zai'], ['س', 'Sin'], ['ش', 'Syin'],
        ['ص', 'Sad'], ['ع', 'Ain'], ['غ', 'Ghain'], ['ڠ', 'Nga'], ['ف', 'Fa'], ['ڤ', 'Pa'], ['ق', 'Qaf'], ['ک', 'Kaf'], ['ݢ', 'Ga'], ['ل', 'Lam'], ['م', 'Mim'], ['ن', 'Nun'],
        ['و', 'Wau'], ['ۏ', 'Va'], ['ي', 'Ya'], ['ڽ', 'Nya']]],
      // Nama-nama Allah dalam surah al-Hasyr, ayat 22 hingga 24
      asma: ['✨ Asmaul Husna', [['الرَّحْمٰن', 'Ar-Rahman', 'Maha Pemurah'], ['الرَّحِيم', 'Ar-Rahim', 'Maha Mengasihani'], ['المَلِك', 'Al-Malik', 'Maha Menguasai'],
        ['القُدُّوس', 'Al-Quddus', 'Maha Suci'], ['السَّلَام', 'As-Salam', 'Maha Selamat Sejahtera'], ['المُؤْمِن', 'Al-Mu’min', 'Maha Melimpahkan Keamanan'],
        ['المُهَيْمِن', 'Al-Muhaimin', 'Maha Pengawal dan Pengawas'], ['العَزِيز', 'Al-‘Aziz', 'Maha Kuasa'], ['الجَبَّار', 'Al-Jabbar', 'Maha Kuat'],
        ['المُتَكَبِّر', 'Al-Mutakabbir', 'Maha Memiliki Kebesaran'], ['الخَالِق', 'Al-Khaliq', 'Maha Pencipta'], ['البَارِئ', 'Al-Bari’', 'Maha Mengadakan'],
        ['المُصَوِّر', 'Al-Musawwir', 'Maha Membentuk Rupa'], ['الحَكِيم', 'Al-Hakim', 'Maha Bijaksana']]],
    };
    const SIZES = { 6: '12 kad', 8: '16 kad', 10: '20 kad' };
    let set = SETS[load('set')] ? load('set') : 'haiwan';
    let size = SIZES[load('saiz')] ? String(load('saiz')) : '6';
    let open = [], found = 0, moves = 0, timer = null, panel = null;

    const movesEl = el('span', { class: 'g-chip g-chip-emerald' });
    const bestEl = el('span', { class: 'g-chip g-chip-gold' });
    const grid = el('div', { class: 'g-cards' });
    const board = el('div', { class: 'position-relative' }, grid);
    stage.append(
      el('div', { class: 'g-play-head' }, choice('Set kad', Object.fromEntries(Object.entries(SETS).map(([k, v]) => [k, v[0]])), set, (v) => { set = v; save('set', v); deal(); })),
      el('div', { class: 'g-play-head' }, choice('Bilangan kad', SIZES, size, (v) => { size = v; save('saiz', v); deal(); }), el('span', { class: 'd-flex gap-1' }, movesEl, bestEl)),
      board);

    const mark = () => `${set}-${size}`;
    function paint() {
      movesEl.textContent = `Langkah ${moves}`;
      bestEl.textContent = `Rekod ${load('rekod-' + mark()) ?? '–'}`;
    }
    function face(pair, side) {
      if (set === 'haiwan') return [el('span', { class: 'pic', textContent: pair[0] })];
      if (side === 0) return [el('span', { class: set === 'jawi' ? 'huruf' : 'nama', lang: 'ar', dir: 'rtl', textContent: pair[0] })];
      return [el('span', { class: set === 'jawi' ? 'rumi' : 'sebut', textContent: pair[1] }), pair[2] ? el('small', { textContent: pair[2] }) : null].filter(Boolean);
    }
    function deal() {
      clearTimeout(timer);
      timer = null;
      panel?.remove();
      [open, found, moves] = [[], 0, 0];
      const pairs = shuffle([...SETS[set][1]]).slice(0, Number(size));
      const cards = shuffle(pairs.flatMap((p, i) => [[p, i, 0], [p, i, 1]]));
      grid.className = `g-cards is-${size}`;
      grid.replaceChildren(...cards.map(([p, i, side], n) => {
        const b = el('button', { type: 'button', class: 'g-flip', 'aria-label': `Kad ${n + 1}, tertutup` },
          el('span', { class: 'in' }, el('span', { class: 'back', 'aria-hidden': 'true', textContent: '🌿' }), el('span', { class: 'front', 'aria-hidden': 'true' }, ...face(p, side))));
        b.pair = i;
        b.say = set === 'haiwan' ? p[0] : p[side] + (side && p[2] ? ', ' + p[2] : '');
        b.n = n + 1;
        b.addEventListener('click', () => flip(b));
        return b;
      }));
      paint();
    }
    function turn(b, up) {
      b.classList.toggle('up', up);
      b.setAttribute('aria-label', up ? b.say : `Kad ${b.n}, tertutup`);
    }
    function hide() {
      clearTimeout(timer);
      timer = null;
      open.forEach((b) => turn(b, false));
      open = [];
    }
    function flip(b) {
      if (b.classList.contains('up')) return;
      if (open.length === 2) hide(); // anak yang laju tidak perlu menunggu kad tertutup sendiri
      turn(b, true);
      open.push(b);
      if (open.length < 2) return;
      moves++;
      paint();
      if (open[0].pair !== open[1].pair) { timer = setTimeout(hide, set === 'haiwan' ? 1000 : 1600); return; }
      open.forEach((x) => x.classList.add('ok'));
      open = [];
      if (++found < Number(size)) return;
      const r = best(mark(), moves, true);
      paint();
      timer = setTimeout(() => { panel = result(board, r.fresh ? '🏆' : '🎉', r.fresh ? 'Rekod baharu!' : 'Semua pasangan dijumpai!', `Selesai dalam ${moves} langkah.`, 'Main lagi', deal); }, 700);
    }
    deal();
    return { resume() {}, pause() {} };
  },
};
