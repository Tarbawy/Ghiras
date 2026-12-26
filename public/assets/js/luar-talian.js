/* Ghiras — skrin rekod amalan apabila tiada internet (anak/luar-talian). Isinya daripada GhirasSync 'pack' dalam telefon ini. */
(async function () {
  'use strict';
  const box = document.getElementById('luar-talian');
  if (!box) return;
  const S = window.GhirasSync;
  const base = window.GHIRAS_BASE;
  const DAY = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
  const MONTH = ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogo', 'Sep', 'Okt', 'Nov', 'Dis'];
  const ICON = { done: ['✅', 'done'], partial: ['🟡', 'partial'], pending: ['⏳', 'pending'], rejected: ['↩️', 'rejected'], queued: ['📱', 'pending'] };

  function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;
    return e;
  }
  const label = (d) => { const t = new Date(d + 'T12:00'); return `${DAY[t.getDay()]}, ${t.getDate()} ${MONTH[t.getMonth()]}`; };

  await window.ghirasForgotten;
  const pack = await S.get('pack').catch(() => null);
  const today = S.today();
  let date = today;
  if (!pack) {
    box.append(el('p', 'text-muted', 'Masuk ke Ghiras sekali semasa ada internet. Selepas itu, amalan boleh ditanda di sini walaupun talian terputus.'));
  } else if (!pack.days[today]) {
    box.append(el('p', 'text-muted', 'Sudah lama Ghiras tidak dibuka dengan internet. Sambungkan talian sebentar untuk mendapatkan senarai amalan hari ini.'));
  } else {
    document.getElementById('luar-talian-nama').textContent = `Assalamualaikum, ${pack.name}!`;
    await render();
  }

  async function put(it, key, mode, qty) {
    const fields = [['activity_id', it.id], ['date', date], ['mode', mode]];
    if (qty) fields.push(['qty', qty]);
    await S.add({ child: pack.child, path: 'anak/rekod', fields, key, label: it.name, activity: it.id, date, mode });
  }

  async function render() {
    const mine = (await S.list()).filter((r) => r.child === pack.child);
    box.replaceChildren();
    const days = Object.keys(pack.days).filter((d) => d <= today).slice(-2);
    if (days.length > 1) {
      const tabs = el('div', 'btn-group btn-group-sm mb-2');
      days.reverse().forEach((d) => {
        const b = el('button', 'btn ' + (d === date ? 'btn-primary' : 'btn-outline-primary'), d === today ? 'Hari ini' : label(d));
        b.type = 'button';
        b.addEventListener('click', () => { date = d; render(); });
        tabs.append(b);
      });
      box.append(tabs);
    }
    box.append(el('div', 'small text-muted mb-2', label(date)));

    const card = el('div', 'g-card');
    const ul = el('ul', 'g-list');
    let domain = null;
    let forms = false;
    for (const it of pack.days[date]) {
      const head = it.again ? '➕ Kebaikan tambahan' : it.domain;
      if (head !== domain) ul.append(el('li', 'g-domain-head', (domain = head)));
      ul.append(item(it, mine));
      forms = forms || it.mode === 'form';
    }
    if (!pack.days[date].length) ul.append(el('li', 'g-empty', 'Tiada amalan sasaran pada hari ini.'));
    card.append(ul);
    box.append(card);
    if (forms) box.append(el('p', 'small text-muted', '✏️ Amalan yang memerlukan borang, nota atau gambar boleh diisi apabila talian pulih.'));
  }

  function item(it, mine) {
    const li = el('li', 'g-item');
    li.append(el('div', 'emoji', it.icon));
    const body = el('div', 'body');
    body.append(el('div', 'name', it.name));
    const meta = el('div', 'meta', it.unit && !it.again ? `Sasaran ${it.target} ${it.unit}` : '');
    body.append(meta);
    li.append(body);
    const say = (t) => (meta.textContent += (meta.textContent ? ' · ' : '') + t);

    if (it.mode !== 'tick') {
      const s = ICON[it.status];
      const c = el('span', 'g-check ' + (s ? s[1] : ''), s ? s[0] : it.mode === 'form' ? '✏️' : '🔒');
      if (it.mode === 'form' && !s) say('perlukan internet');
      li.append(c);
      return li;
    }

    const form = el('div', 'd-flex align-items-center gap-1');
    let qty = null;
    if (it.unit) {
      qty = el('input', 'form-control form-control-sm text-center');
      Object.assign(qty, { type: 'number', min: 1, max: 999, value: it.again ? 1 : it.target });
      qty.style.width = '62px';
      qty.setAttribute('aria-label', 'Kuantiti ' + it.unit);
    }
    const amount = () => Math.max(1, Math.min(999, parseInt(qty?.value, 10) || 1));

    if (it.again) {
      const queued = mine.filter((r) => r.activity === it.id && r.date === date && r.mode === 'done');
      say(`${it.count + queued.length} kali`);
      queued.forEach((r) => {
        const row = el('div', 'g-log d-flex align-items-center gap-2 small', '📱 Menunggu internet');
        const x = el('button', 'btn btn-sm btn-outline-danger', 'Batalkan');
        x.type = 'button';
        x.addEventListener('click', async () => { await S.remove(r.op); changed(); });
        row.append(x);
        body.append(row);
      });
      const b = el('button', 'btn btn-primary rounded-4');
      b.type = 'button';
      b.style.height = '44px';
      b.setAttribute('aria-label', 'Rekod ' + it.name);
      b.append(el('i', 'bi bi-plus-lg'));
      b.addEventListener('click', async () => { b.disabled = true; await put(it, null, 'done', amount()); changed(); });
      if (qty) form.append(qty);
      form.append(b);
    } else {
      const key = `${pack.child}:${it.id}:${date}`;
      const last = mine.filter((r) => r.key === key).pop();
      const server = it.status && it.status !== 'rejected' ? it.status : null;
      const now = last ? (last.mode === 'undo' ? null : 'queued') : it.status;
      const on = now && now !== 'rejected';
      const s = ICON[now] || ['', ''];
      if (last) say(last.mode === 'undo' ? 'pembatalan menunggu internet' : 'menunggu internet');
      const b = el('button', 'g-check ' + s[1], s[0]);
      b.type = 'button';
      b.setAttribute('aria-label', (on ? 'Batalkan ' : 'Tanda ') + it.name);
      b.addEventListener('click', async () => {
        b.disabled = true;
        // Kembali kepada keadaan yang sudah ada pada pelayan: buang rekod yang menunggu sahaja
        if (last && (last.mode === 'undo') === !!server) await S.drop(key);
        else await put(it, key, on ? 'undo' : 'done', on ? null : qty && amount());
        changed();
      });
      if (qty && !on) form.append(qty);
      form.append(b);
    }
    li.append(form);
    return li;
  }

  function changed() {
    render();
    window.ghirasSyncBar();
  }
})();
