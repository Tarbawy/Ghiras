/* Kebun maya: langit mengikut waktu telefon, sentuhan pada pokok, dan raikan apabila pokok naik tahap */
(function () {
  'use strict';
  const PHASES = ['fajar', 'siang', 'senja', 'malam'];
  const NAMES = { fajar: 'Waktu fajar', siang: 'Waktu siang', senja: 'Waktu senja', malam: 'Waktu malam' };
  const skies = document.querySelectorAll('[data-sky]');
  const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let picked = false;

  /** Sama seperti Garden::phase() di pelayan. */
  function phaseAt(d) {
    const m = d.getHours() * 60 + d.getMinutes();
    return m < 360 || m >= 1170 ? 'malam' : m < 450 ? 'fajar' : m < 1050 ? 'siang' : 'senja';
  }
  const current = (sky) => PHASES.find((p) => sky.classList.contains('is-' + p));
  function paint(sky, phase) {
    sky.classList.remove(...PHASES.map((p) => 'is-' + p));
    sky.classList.add('is-' + phase);
  }
  const follow = () => { if (!picked) skies.forEach((s) => paint(s, phaseAt(new Date()))); };
  follow();
  setInterval(follow, 60000);

  // Sentuh matahari atau bulan: lihat kebun pada waktu lain (kembali kepada waktu sebenar apabila halaman dibuka semula)
  document.querySelectorAll('[data-orb]').forEach((b) => b.addEventListener('click', () => {
    const sky = b.closest('[data-sky]');
    const next = PHASES[(PHASES.indexOf(current(sky)) + 1) % PHASES.length];
    picked = true;
    paint(sky, next);
    b.setAttribute('aria-label', NAMES[next] + '. Tukar waktu di kebun');
  }));

  /** Kelopak dan daun gugur perlahan dari pokok. */
  function shed(sky, items, n) {
    if (still) return;
    for (let i = 0; i < n; i++) {
      const s = document.createElement('span');
      s.className = 'g-petal';
      s.textContent = items[i % items.length];
      s.style.left = 30 + Math.random() * 40 + '%';
      s.style.top = 25 + Math.random() * 25 + '%';
      s.style.setProperty('--x', Math.random() * 120 - 60 + 'px');
      s.style.animationDelay = Math.random() * 0.5 + 's';
      sky.appendChild(s);
      setTimeout(() => s.remove(), 3600);
    }
  }
  document.querySelectorAll('[data-garden] .g-sky').forEach((sky) => {
    const tree = sky.querySelector('.g-scene');
    tree.addEventListener('click', () => {
      tree.classList.remove('is-touched');
      void tree.offsetWidth;
      tree.classList.add('is-touched');
      shed(sky, sky.querySelector('.g-bloom') ? ['🌸', '🍃', '🌼'] : ['🍃'], 7);
      if (navigator.vibrate) navigator.vibrate(15);
    });
  });

  // Pokok naik tahap sejak kali terakhir anak ini membuka kebunnya pada telefon ini
  const garden = document.querySelector('[data-garden]');
  if (garden && document.querySelector('meta[name="ghiras-child"]')) {
    const key = 'ghiras-tahap-' + garden.dataset.child;
    const level = Number(garden.dataset.level);
    const before = Number(localStorage.getItem(key));
    localStorage.setItem(key, level);
    if (before && level > before) {
      garden.querySelector('.g-scene').classList.add('is-grown');
      shed(garden.querySelector('.g-sky'), ['✨', '🌸', '🍃', '⭐'], 16);
      window.ghirasToast?.(`MasyaAllah! Pokokmu kini ${garden.dataset.levelName}.`);
    }
  }
})();
