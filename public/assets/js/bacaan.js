/* Ghiras — bacaan al-Quran dan hadith: saiz tulisan, latihan hafazan, borang petikan ibu bapa dan perakam suara anak */
(function () {
  'use strict';
  const toast = window.ghirasToast;

  // ===== Paparan ayat: saiz tulisan dan terjemahan (diingat oleh peranti) =====
  const box = document.querySelector('[data-quran]');
  if (box) {
    const clamp = (n) => Math.min(3, Math.max(-2, n));
    let size = clamp(Number(localStorage.getItem('ghiras-quran-size')) || 0);
    const paint = () => box.style.setProperty('--q', (1.75 + size * 0.25) + 'rem');
    paint();
    document.querySelectorAll('[data-quran-size]').forEach((b) => b.addEventListener('click', (e) => {
      e.preventDefault();
      size = clamp(size + Number(b.dataset.quranSize));
      localStorage.setItem('ghiras-quran-size', size);
      paint();
    }));
  }

  // Butang terjemahan: tekan untuk papar, tekan lagi untuk sembunyi (cth. semasa menghafaz). Pilihan diingat bagi setiap pengguna.
  function translation(root) {
    const btn = root.querySelector('[data-quran-tr]');
    const text = root.querySelector('[data-quran]');
    if (!btn || !text) return;
    const key = 'ghiras-quran-tr-' + btn.dataset.quranTr;
    const show = (on) => {
      text.classList.toggle('with-tr', on);
      btn.setAttribute('aria-expanded', on);
      btn.querySelector('span').textContent = on ? 'Sembunyikan terjemahan' : 'Papar terjemahan';
      btn.querySelector('i').className = on ? 'bi bi-eye-slash' : 'bi bi-eye';
    };
    show(localStorage.getItem(key) !== '0');
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const on = !text.classList.contains('with-tr');
      localStorage.setItem(key, on ? '1' : '0');
      show(on);
    });
  }
  if (box) translation(document);

  // Rakaman daripada pelayar tidak menyimpan tempohnya: lompat ke hujung sekali supaya bar masa berfungsi
  function fixDuration(audio) {
    audio.addEventListener('loadedmetadata', () => {
      if (audio.duration !== Infinity) return;
      const back = () => {
        if (audio.duration === Infinity) return;
        audio.removeEventListener('durationchange', back);
        audio.currentTime = 0;
      };
      audio.addEventListener('durationchange', back);
      audio.currentTime = 1e7;
    });
  }
  document.querySelectorAll('[data-recording], [data-rec-preview]').forEach(fixDuration);

  // ===== Borang ibu bapa: pratonton petikan =====
  const form = document.querySelector('[data-quran-form]');
  if (form) {
    const f = form.elements;
    const out = form.querySelector('[data-quran-preview]');
    let no = 0;
    let timer;
    const load = async () => {
      const mine = ++no;
      const q = new URLSearchParams({ surah: f.surah.value, from_ayah: f.from_ayah.value || 0, to_ayah: f.to_ayah.value || 0 });
      form.querySelectorAll('[name="children[]"]:checked').forEach((c) => q.append('children[]', c.value));
      try {
        const res = await fetch(form.dataset.quranForm + '?' + q, { credentials: 'same-origin' });
        if (!res.ok || res.redirected) throw new Error('pelayan');
        const html = await res.text();
        if (mine !== no) return;
        const keep = form.querySelector('[name="split"]:checked')?.value;
        out.innerHTML = html;
        translation(out);
        if (keep === '0') { const r = out.querySelector('[name="split"][value="0"]'); if (r) r.checked = true; }
      } catch (err) {
        if (mine === no) out.textContent = err.message === 'pelayan'
          ? 'Petikan tidak dapat dipaparkan kerana masalah pada pelayan. Muat semula halaman ini dan cuba lagi.'
          : 'Petikan tidak dapat dipaparkan. Semak sambungan internet.';
      }
    };
    const later = () => { clearTimeout(timer); timer = setTimeout(load, 300); };
    const ayat = () => Number(f.surah.selectedOptions[0].dataset.ayat);
    const limits = () => { f.from_ayah.max = f.to_ayah.max = ayat(); };
    f.surah.addEventListener('change', () => { f.from_ayah.value = 1; f.to_ayah.value = Math.min(7, ayat()); limits(); load(); });
    [f.from_ayah, f.to_ayah].forEach((i) => i.addEventListener('input', later));
    form.addEventListener('change', (e) => { if (e.target.name === 'children[]') load(); });
    form.addEventListener('click', (e) => {
      const b = e.target.closest('[data-passage]');
      if (!b) return;
      const [s, a, z] = b.dataset.passage.split('-');
      f.surah.value = s;
      limits();
      f.from_ayah.value = a;
      f.to_ayah.value = z;
      load();
      out.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    limits();
    load();
  }

  // ===== Latihan hafazan hadith: perkataan disembunyikan sedikit demi sedikit =====
  const bar = document.querySelector('[data-hafal-bar]');
  if (bar) {
    const words = [...document.querySelectorAll('[data-hafal-text] .g-w')];
    const names = ['Semua teks', 'Sedikit hilang', 'Separuh hilang', 'Hampir semua hilang', 'Tanpa teks'];
    const order = [2, 0, 3, 1]; // perkataan yang disembunyikan pada setiap tahap, supaya ruang kosong berselang-seli
    let level = Number(bar.dataset.start);
    let locked = false; // semasa merakam, teks tidak boleh dibuka
    const draw = () => {
      const n = locked ? 4 : level;
      const hide = order.slice(0, n);
      words.forEach((w, i) => {
        const off = hide.includes(i % 4);
        w.classList.toggle('is-off', off);
        w.classList.remove('is-peek');
        if (off) w.setAttribute('aria-hidden', 'true'); else w.removeAttribute('aria-hidden');
      });
      bar.querySelector('[data-hafal-level]').textContent = locked ? 'Sedang merakam' : names[n];
      bar.querySelector('[data-hafal="-1"]').disabled = locked || n === 0;
      bar.querySelector('[data-hafal="1"]').disabled = locked || n === 4;
    };
    bar.querySelectorAll('[data-hafal]').forEach((b) => b.addEventListener('click', () => {
      level = Math.min(4, Math.max(0, level + Number(b.dataset.hafal)));
      draw();
    }));
    words.forEach((w) => w.addEventListener('click', () => { if (!locked && w.classList.contains('is-off')) w.classList.toggle('is-peek'); }));
    document.addEventListener('ghiras:rakam', (e) => { locked = e.detail === 'live'; draw(); });
    bar.hidden = false;
    draw();
  }

  // ===== Perakam suara anak =====
  const rec = document.querySelector('[data-recorder]');
  if (!rec || !rec.querySelector('[data-rec]')) return;
  const $ = (n) => rec.querySelector(`[data-rec-${n}]`);
  const panel = (name) => {
    rec.querySelectorAll('[data-rec]').forEach((p) => (p.hidden = p.dataset.rec !== name));
    const skip = $('skip');
    if (skip) skip.hidden = name !== 'idle' && name !== 'file';
    document.dispatchEvent(new CustomEvent('ghiras:rakam', { detail: name }));
  };
  const time = (s) => Math.floor(s / 60) + ':' + String(Math.floor(s % 60)).padStart(2, '0');

  let stream, recorder, chunks, bytes, blob, url, wake, audioCtx, tick;
  let secs = 0; // tempoh sebenar rakaman, tidak termasuk jeda
  let mark = 0;
  let shown = 0; // tempoh terakhir yang dipaparkan, jika mikrofon terputus tanpa amaran

  const useFile = (why) => {
    $('why').textContent = why + ' Kamu boleh merakam dengan aplikasi perakam suara telefon dan memilih failnya di sini, atau membaca terus di hadapan ayah atau ibu.';
    panel('file');
  };
  if (!window.isSecureContext) return useFile('Mikrofon hanya boleh digunakan melalui alamat https.');
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) return useFile('Pelayar ini belum menyokong rakaman.');

  // AAC dalam MP4 didahulukan kerana ia boleh dimainkan pada iPhone, Android dan komputer
  const type = ['audio/mp4;codecs=mp4a.40.2', 'audio/webm;codecs=opus', 'audio/mp4', 'audio/webm', 'audio/ogg;codecs=opus']
    .find((t) => MediaRecorder.isTypeSupported(t));

  const elapsed = () => secs + (recorder?.state === 'recording' ? (performance.now() - mark) / 1000 : 0);

  async function keepAwake() {
    try { wake = await navigator.wakeLock?.request('screen'); } catch (err) { /* pilihan sahaja */ }
  }

  function meter() {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return () => {};
    audioCtx = new Ctx();
    const an = audioCtx.createAnalyser();
    an.fftSize = 512;
    audioCtx.createMediaStreamSource(stream).connect(an);
    const buf = new Uint8Array(an.fftSize);
    return () => {
      an.getByteTimeDomainData(buf);
      const peak = buf.reduce((m, v) => Math.max(m, Math.abs(v - 128)), 0) / 128;
      $('level').style.width = Math.min(100, Math.round(peak * 160)) + '%';
    };
  }

  function release() {
    clearInterval(tick);
    stream?.getTracks().forEach((t) => t.stop());
    audioCtx?.close().catch(() => {});
    wake?.release().catch(() => {});
    stream = audioCtx = wake = null;
  }

  async function start() {
    $('start').disabled = true;
    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true } });
      recorder = new MediaRecorder(stream, { ...(type ? { mimeType: type } : {}), audioBitsPerSecond: 48000 });
    } catch (err) {
      release();
      if (err.name === 'NotAllowedError') toast('Benarkan mikrofon dahulu dalam tetapan pelayar, kemudian tekan Mula rakam sekali lagi.', 'warning');
      else useFile(err.name === 'NotFoundError' ? 'Mikrofon tidak dijumpai pada peranti ini.' : 'Mikrofon tidak dapat digunakan sekarang.');
      return;
    } finally {
      $('start').disabled = false;
    }
    drop();
    chunks = [];
    bytes = 0;
    secs = shown = 0;
    recorder.addEventListener('dataavailable', (e) => {
      if (!e.data.size) return;
      chunks.push(e.data);
      bytes += e.data.size;
      if (bytes > Number(rec.dataset.maxBytes)) stop('Rakaman sudah cukup panjang, jadi ia dihentikan.');
    });
    recorder.addEventListener('stop', finish);
    // Panggilan telefon atau app lain boleh mengambil mikrofon: simpan apa yang sudah dirakam
    stream.getAudioTracks()[0].addEventListener('ended', () => stop('Mikrofon terputus. Dengar dahulu rakaman kamu.'));
    recorder.start(1000);
    mark = performance.now();
    paused(false);
    panel('live');
    keepAwake();
    let level = () => {};
    try { level = meter(); } catch (err) { /* penunjuk suara sahaja */ }
    tick = setInterval(() => {
      if (recorder.state !== 'inactive') shown = elapsed();
      $('time').textContent = time(shown);
      level();
      if (elapsed() >= Number(rec.dataset.max)) stop('Rakaman sudah cukup panjang, jadi ia dihentikan.');
    }, 150);
  }

  function paused(on) {
    $('dot').classList.toggle('is-paused', on);
    $('pause').innerHTML = `<i class="bi bi-${on ? 'play' : 'pause'}-fill"></i>`;
    $('pause').setAttribute('aria-label', on ? 'Sambung' : 'Jeda');
  }

  function togglePause() {
    if (recorder.state === 'recording') {
      secs = elapsed();
      recorder.pause();
    } else if (recorder.state === 'paused') {
      recorder.resume();
      mark = performance.now();
    }
    paused(recorder.state === 'paused');
  }

  function stop(msg) {
    if (!recorder || recorder.state === 'inactive') return;
    secs = elapsed();
    recorder.stop();
    if (msg) toast(msg, 'warning');
  }

  function finish() {
    secs = Math.max(secs, shown);
    release();
    if (!bytes) {
      toast('Tiada suara dirakam. Cuba sekali lagi.', 'warning');
      return panel('idle');
    }
    blob = new Blob(chunks, { type: recorder.mimeType || type || 'audio/mp4' });
    url = URL.createObjectURL(blob);
    $('preview').src = url;
    $('progress').textContent = 'Dengar dahulu, kemudian hantar. Tempoh ' + time(secs) + '.';
    panel('ready');
  }

  function drop() {
    $('preview').pause();
    $('preview').removeAttribute('src');
    if (url) URL.revokeObjectURL(url);
    blob = url = null;
  }

  function send() {
    const fd = new FormData();
    fd.append('_token', rec.elements._token.value);
    fd.append('secs', Math.round(secs));
    fd.append('audio', blob, 'bacaan.' + (/mp4/.test(blob.type) ? 'm4a' : /ogg/.test(blob.type) ? 'ogg' : 'webm'));
    const busy = (on) => rec.querySelectorAll('button').forEach((b) => (b.disabled = on));
    const fail = (msg) => { busy(false); $('progress').textContent = msg; toast(msg, 'danger'); };
    busy(true);
    $('preview').pause();
    // XMLHttpRequest supaya kemajuan muat naik boleh dipaparkan. Rakaman kekal di skrin jika penghantaran gagal.
    const x = new XMLHttpRequest();
    x.open('POST', rec.action);
    x.setRequestHeader('Accept', 'application/json');
    x.upload.onprogress = (e) => { if (e.lengthComputable) $('progress').textContent = 'Menghantar… ' + Math.round(e.loaded / e.total * 100) + '%'; };
    x.onload = () => {
      let d = {};
      try { d = JSON.parse(x.responseText); } catch (err) { /* bukan JSON */ }
      if (x.status >= 200 && x.status < 300 && d.ok) {
        blob = null;
        location.href = rec.dataset.done;
        return;
      }
      fail(x.status === 413 ? 'Rakaman terlalu besar. Cuba rakam dengan lebih pendek.' : x.status === 419 ? 'Sesi kamu tamat. Buka semula aplikasi dan log masuk.' : d.error || d.message || 'Rakaman gagal dihantar. Cuba lagi.');
    };
    x.onerror = () => fail('Tiada sambungan internet. Rakaman kamu masih ada di sini, cuba hantar lagi sebentar nanti.');
    x.send(fd);
  }

  $('start').addEventListener('click', start);
  $('pause').addEventListener('click', togglePause);
  $('stop').addEventListener('click', () => stop());
  $('again').addEventListener('click', () => { drop(); panel('idle'); });
  rec.addEventListener('submit', (e) => {
    if (!blob) return; // tanpa rakaman atau fail pilihan: borang biasa
    e.preventDefault();
    send();
  });
  window.addEventListener('beforeunload', (e) => {
    if (blob || (recorder && recorder.state !== 'inactive')) e.preventDefault();
  });
})();
