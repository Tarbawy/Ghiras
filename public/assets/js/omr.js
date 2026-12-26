/* Ghiras — pembaca borang OMR. Fungsi tulen (tanpa DOM), jadi ia boleh diuji dalam Node.
   Gambar → empat penanda penjuru → pelurusan → kod QR → kegelapan setiap bulatan.
   Ukuran dalam mm mesti sama dengan App\Services\OmrSheet. */
(function (root) {
  'use strict';
  const MARKS = [[14, 14], [196, 14], [196, 283], [14, 283]];
  const QR = { x: 158, y: 21, s: 25, prefix: 'GHA' };
  const PPM = 6; // piksel setiap mm pada gambar yang telah diluruskan
  const PW = 210 * PPM, PH = 297 * PPM;

  function gray(img) {
    const d = img.data, n = img.width * img.height, g = new Uint8Array(n);
    for (let i = 0, j = 0; i < n; i++, j += 4) g[i] = (d[j] * 77 + d[j + 1] * 150 + d[j + 2] * 29) >> 8;
    return g;
  }

  /** Piksel yang jauh lebih gelap daripada purata sekelilingnya (tahan bayang dan cahaya tidak sekata). */
  function dark(g, w, h) {
    const W = w + 1, sum = new Float64Array(W * (h + 1)), out = new Uint8Array(w * h), half = Math.round(Math.max(w, h) / 24);
    for (let y = 0; y < h; y++) {
      let row = 0;
      for (let x = 0; x < w; x++) { row += g[y * w + x]; sum[(y + 1) * W + x + 1] = sum[y * W + x + 1] + row; }
    }
    for (let y = 0; y < h; y++) {
      const y0 = Math.max(0, y - half), y1 = Math.min(h, y + half + 1);
      for (let x = 0; x < w; x++) {
        const x0 = Math.max(0, x - half), x1 = Math.min(w, x + half + 1);
        const mean = (sum[y1 * W + x1] - sum[y0 * W + x1] - sum[y1 * W + x0] + sum[y0 * W + x0]) / ((y1 - y0) * (x1 - x0));
        out[y * w + x] = g[y * w + x] < mean * 0.72 ? 1 : 0;
      }
    }
    return out;
  }

  function blobs(bin, w, h) {
    const seen = new Uint8Array(w * h), stack = new Int32Array(w * h), out = [], long = Math.max(w, h);
    const min = long * 0.003, max = long * 0.06;
    for (let s = 0; s < bin.length; s++) {
      if (!bin[s] || seen[s]) continue;
      let top = 0, n = 0, sx = 0, sy = 0, x0 = w, x1 = 0, y0 = h, y1 = 0;
      stack[top++] = s; seen[s] = 1;
      while (top) {
        const p = stack[--top], x = p % w, y = (p - x) / w;
        n++; sx += x; sy += y;
        if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
        if (x > 0 && bin[p - 1] && !seen[p - 1]) { seen[p - 1] = 1; stack[top++] = p - 1; }
        if (x < w - 1 && bin[p + 1] && !seen[p + 1]) { seen[p + 1] = 1; stack[top++] = p + 1; }
        if (y > 0 && bin[p - w] && !seen[p - w]) { seen[p - w] = 1; stack[top++] = p - w; }
        if (y < h - 1 && bin[p + w] && !seen[p + w]) { seen[p + w] = 1; stack[top++] = p + w; }
      }
      const bw = x1 - x0 + 1, bh = y1 - y0 + 1;
      if (bw >= min && bh >= min && bw <= max && bh <= max && bw / bh < 2 && bh / bw < 2) {
        out.push({ n, x: sx / n, y: sy / n, cx: (x0 + x1) / 2, cy: (y0 + y1) / 2, size: Math.sqrt(bw * bh), fill: n / (bw * bh) });
      }
    }
    return out;
  }

  /** Penanda ialah petak kecil di dalam petak berongga. Petak penjuru kod QR turut kelihatan begini dan disingkirkan kemudian. */
  function markers(list) {
    const out = [];
    for (const a of list) {
      if (a.fill < 0.22 || a.fill > 0.8) continue;
      for (const b of list) {
        const r = b.size / a.size, m = b.n / a.n;
        if (b === a || r < 0.22 || r > 0.62 || m < 0.1 || m > 0.65 || b.fill < 0.45) continue;
        if (Math.hypot(b.x - a.cx, b.y - a.cy) < a.size * 0.16) { out.push({ x: b.x, y: b.y, size: a.size }); break; }
      }
    }
    return out.sort((a, b) => b.size - a.size).slice(0, 14);
  }

  /** Set empat penanda, daripada yang paling luas. Penanda sebenar berada di penjuru kertas. */
  function quads(m) {
    const out = [];
    for (let a = 0; a < m.length; a++) for (let b = a + 1; b < m.length; b++) for (let c = b + 1; c < m.length; c++) for (let d = c + 1; d < m.length; d++) {
      const q = [m[a], m[b], m[c], m[d]], s = q.map((p) => p.size);
      if (Math.max(...s) > Math.min(...s) * 2.2) continue;
      const cx = (q[0].x + q[1].x + q[2].x + q[3].x) / 4, cy = (q[0].y + q[1].y + q[2].y + q[3].y) / 4;
      q.sort((p, r) => Math.atan2(p.y - cy, p.x - cx) - Math.atan2(r.y - cy, r.x - cx));
      let area = 0, convex = true;
      for (let i = 0; i < 4; i++) {
        const p = q[i], r = q[(i + 1) % 4], t = q[(i + 2) % 4];
        area += p.x * r.y - r.x * p.y;
        if ((r.x - p.x) * (t.y - r.y) - (r.y - p.y) * (t.x - r.x) <= 0) convex = false;
      }
      if (convex) out.push({ q, area: area / 2 });
    }
    return out.sort((a, b) => b.area - a.area).slice(0, 6);
  }

  /** Homografi mm → piksel gambar daripada empat pasangan titik. */
  function homography(from, to) {
    const A = [];
    for (let i = 0; i < 4; i++) {
      const [x, y] = from[i], { x: u, y: v } = to[i];
      A.push([x, y, 1, 0, 0, 0, -u * x, -u * y, u], [0, 0, 0, x, y, 1, -v * x, -v * y, v]);
    }
    for (let c = 0; c < 8; c++) {
      let p = c;
      for (let r = c + 1; r < 8; r++) if (Math.abs(A[r][c]) > Math.abs(A[p][c])) p = r;
      [A[c], A[p]] = [A[p], A[c]];
      if (Math.abs(A[c][c]) < 1e-9) return null;
      for (let r = 0; r < 8; r++) {
        if (r === c) continue;
        const f = A[r][c] / A[c][c];
        for (let k = c; k < 9; k++) A[r][k] -= f * A[c][k];
      }
    }
    return A.map((r, i) => r[8] / r[i]);
  }

  /** Luruskan satu kawasan (mm) kepada imej kelabu dengan ppm piksel setiap mm. */
  function warp(g, w, h, H, x0, y0, mw, mh, ppm) {
    const W = Math.round(mw * ppm), HH = Math.round(mh * ppm), out = new Uint8Array(W * HH);
    for (let j = 0; j < HH; j++) {
      const y = y0 + (j + 0.5) / ppm;
      for (let i = 0; i < W; i++) {
        const x = x0 + (i + 0.5) / ppm, k = H[6] * x + H[7] * y + 1;
        const u = (H[0] * x + H[1] * y + H[2]) / k, v = (H[3] * x + H[4] * y + H[5]) / k;
        const a = Math.floor(u), b = Math.floor(v);
        if (a < 0 || b < 0 || a >= w - 1 || b >= h - 1) { out[j * W + i] = 255; continue; }
        const fu = u - a, fv = v - b, p = b * w + a;
        out[j * W + i] = (g[p] * (1 - fu) + g[p + 1] * fu) * (1 - fv) + (g[p + w] * (1 - fu) + g[p + w + 1] * fu) * fv;
      }
    }
    return { data: out, width: W, height: HH };
  }

  function readQr(jsQR, im) {
    const rgba = new Uint8ClampedArray(im.data.length * 4);
    for (let i = 0, j = 0; i < im.data.length; i++, j += 4) { rgba[j] = rgba[j + 1] = rgba[j + 2] = im.data[i]; rgba[j + 3] = 255; }
    const r = jsQR(rgba, im.width, im.height, { inversionAttempts: 'dontInvert' });
    return r && r.data.startsWith(QR.prefix) && /^[A-Z0-9]{12}$/.test(r.data.slice(QR.prefix.length)) ? r.data.slice(QR.prefix.length) : null;
  }

  /**
   * Cari dan luruskan borang dalam gambar {data: RGBA, width, height}.
   * @returns {{code: string, page: object}|{error: 'corners'|'qr'}}
   */
  function locate(img, jsQR) {
    const w = img.width, h = img.height, g = gray(img);
    const found = markers(blobs(dark(g, w, h), w, h));
    for (const { q } of quads(found)) {
      for (let r = 0; r < 4; r++) {
        const H = homography(MARKS, [q[r], q[(r + 1) % 4], q[(r + 2) % 4], q[(r + 3) % 4]]);
        if (!H) continue;
        const code = readQr(jsQR, warp(g, w, h, H, QR.x - 5, QR.y - 5, QR.s + 10, QR.s + 10, 9));
        if (code) return { code, page: warp(g, w, h, H, 0, 0, 210, 297, PPM) };
      }
    }
    // Petak penjuru kod QR menyerupai penanda, jadi kod yang masih terbaca bermaksud penjuru kertaslah yang terpotong
    return { error: found.length < 4 || readQr(jsQR, { data: g, width: w, height: h }) ? 'corners' : 'qr' };
  }

  /** Kecerahan relatif kepada kertas di sekelilingnya: 1 = kertas, mendekati 0 = hitam. */
  function normalise(page) {
    const B = 7 * PPM, nx = Math.ceil(PW / B), ny = Math.ceil(PH / B), white = new Float32Array(nx * ny);
    for (let j = 0; j < ny; j++) for (let i = 0; i < nx; i++) {
      const hist = new Uint32Array(256);
      let n = 0;
      for (let y = j * B; y < Math.min(PH, (j + 1) * B); y += 2) for (let x = i * B; x < Math.min(PW, (i + 1) * B); x += 2) { hist[page.data[y * PW + x]]++; n++; }
      let c = 0, v = 255;
      while (v > 0 && (c += hist[v]) < n * 0.2) v--;
      white[j * nx + i] = Math.max(1, v);
    }
    const out = new Float32Array(PW * PH);
    for (let y = 0; y < PH; y++) {
      const fy = Math.min(ny - 1, Math.max(0, y / B - 0.5)), b = Math.min(ny - 2, Math.floor(fy)), v = fy - b;
      for (let x = 0; x < PW; x++) {
        const fx = Math.min(nx - 1, Math.max(0, x / B - 0.5)), a = Math.min(nx - 2, Math.floor(fx)), u = fx - a, p = b * nx + a;
        const wh = (white[p] * (1 - u) + white[p + 1] * u) * (1 - v) + (white[p + nx] * (1 - u) + white[p + nx + 1] * u) * v;
        out[y * PW + x] = Math.min(1.2, page.data[y * PW + x] / wh);
      }
    }
    return out;
  }

  const median = (a) => { const s = [...a].sort((x, y) => x - y); return s.length ? s[s.length >> 1] : 0; };

  /**
   * Baca bulatan pada borang yang telah diluruskan.
   * @param layout daripada OmrSheet::reader(): {r, bubbles: [[baris, hari, nilai, x, y]]}
   * @returns {{cells: Object<string, {v: number, flag: ?string}>, marks: number, unsure: number, clear: boolean}}
   *          kunci "baris,hari"; flag: 'faint' (kabur) | 'multi' (lebih daripada satu bulatan)
   */
  function read(page, layout) {
    const n = normalise(page), R = layout.r, at = (x, y) => {
      const i = Math.round(x * PPM - 0.5), j = Math.round(y * PPM - 0.5);
      return i < 0 || j < 0 || i >= PW || j >= PH ? 1 : n[j * PW + i];
    };
    const disc = (cx, cy, r) => {
      let s = 0, c = 0;
      for (let y = -r; y <= r; y += 1 / PPM) for (let x = -r; x <= r; x += 1 / PPM) if (x * x + y * y <= r * r) { s += Math.max(0, 1 - at(cx + x, cy + y)); c++; }
      return s / c;
    };
    const ink = Math.max(0.15, median(MARKS.map(([x, y]) => disc(x, y, 1))));

    // Kertas jarang rata sepenuhnya: cari anjakan setempat dengan memadankan garis bulatan yang dicetak
    const dirs = Array.from({ length: 24 }, (_, i) => [Math.cos((i * Math.PI) / 12), Math.sin((i * Math.PI) / 12)]);
    const ring = (cx, cy) => {
      let s = 0;
      for (const [c, d] of dirs) s += at(cx + c * (R + 0.75), cy + d * (R + 0.75)) - Math.min(at(cx + c * R, cy + d * R), at(cx + c * (R - 0.15), cy + d * (R - 0.15)));
      return s / dirs.length;
    };
    const B = layout.bubbles.map(([r, d, v, x, y]) => ({ r, d, v, x, y }));
    // Mula berhampiran penanda (anjakan paling kecil), kemudian ikut anjakan jiran yang telah ditemui. Lekuk kertas berubah
    // perlahan-lahan, jadi carian setiap bulatan kekal sempit dan tidak tersasar ke bulatan sebelah.
    const nearest = (list, b, k) => list.map((o) => [Math.hypot(o.x - b.x, o.y - b.y), o]).sort((p, q) => p[0] - q[0]).slice(0, k).map((p) => p[1]);
    const edge = (b) => Math.min(...MARKS.map(([x, y]) => Math.hypot(x - b.x, y - b.y))), placed = [];
    for (const b of [...B].sort((p, q) => edge(p) - edge(q))) {
      const by = nearest(placed, b, 5), px = median(by.map((o) => o.dx)), py = median(by.map((o) => o.dy)), span = by.length ? 1.4 : 2.4;
      b.fit = -9;
      for (let dy = -span; dy <= span + 0.01; dy += 0.2) for (let dx = -span; dx <= span + 0.01; dx += 0.2) {
        const s = ring(b.x + px + dx, b.y + py + dy) - 0.01 * Math.hypot(dx, dy);
        if (s > b.fit) { b.fit = s; b.dx = px + dx; b.dy = py + dy; }
      }
      placed.push(b);
    }
    for (const b of B) {
      const near = nearest(B, b, 9);
      const mx = median(near.map((o) => o.dx)), my = median(near.map((o) => o.dy));
      const own = Math.hypot(b.dx - mx, b.dy - my) < 0.5;
      b.s = disc(b.x + (own ? b.dx : mx), b.y + (own ? b.dy : my), 1.5) / ink;
    }
    const fit = median(B.map((b) => b.fit)) / ink, clear = fit > 0.12 && ink > 0.35;

    // Bulatan kosong pada borang ini sendiri menjadi asas perbandingan (nombor bercetak turut menggelapkannya sedikit)
    const size = {};
    for (const b of B) (size[b.r + ',' + b.d] ??= []).push(b);
    for (const kind of [true, false]) {
      const set = B.filter((b) => (size[b.r + ',' + b.d].length > 1) === kind), low = set.map((b) => b.s).sort((p, q) => p - q);
      const base = Math.min(0.2, low.length ? low[Math.floor(low.length * 0.25)] : 0);
      set.forEach((b) => (b.m = b.s - base));
    }
    // Pensel nipis: jika kebanyakan tanda sama nipisnya, ia tidak lagi dianggap kabur
    const marks = B.filter((b) => b.m > 0.16), sure = Math.min(0.36, Math.max(0.2, 0.65 * median(marks.map((b) => b.m))));
    const cells = {};
    let unsure = 0;
    for (const [key, list] of Object.entries(size)) {
      const yes = list.filter((b) => b.m >= sure), maybe = list.filter((b) => b.m >= 0.1 && b.m < sure);
      let v = 0, flag = null;
      if (yes.length) {
        v = Math.max(...yes.map((b) => b.v));
        flag = yes.length > 1 ? 'multi' : (maybe.some((b) => b.m > 0.16) ? 'faint' : null);
      } else if (maybe.length) {
        const top = maybe.reduce((p, b) => (b.m > p.m ? b : p));
        v = top.m > 0.16 ? top.v : 0;
        flag = 'faint';
      }
      if (flag) unsure++;
      if (v || flag) cells[key] = { v, flag };
    }
    return { cells, marks: Object.values(cells).filter((c) => c.v).length, unsure, clear, fit, ink };
  }

  /** Potongan kelabu di sekeliling satu petak, untuk ditunjukkan di sebelah tanda yang kabur. */
  function crop(page, layout, key) {
    const b = layout.bubbles.filter((x) => x[0] + ',' + x[1] === key), m = 3.4;
    const x0 = Math.min(...b.map((x) => x[3])) - m, x1 = Math.max(...b.map((x) => x[3])) + m, y0 = Math.min(...b.map((x) => x[4])) - m, y1 = Math.max(...b.map((x) => x[4])) + m;
    const i0 = Math.round(x0 * PPM), j0 = Math.round(y0 * PPM), w = Math.round((x1 - x0) * PPM), h = Math.round((y1 - y0) * PPM), data = new Uint8ClampedArray(w * h * 4);
    for (let j = 0; j < h; j++) for (let i = 0; i < w; i++) {
      const p = (j * w + i) * 4;
      data[p] = data[p + 1] = data[p + 2] = page.data[(j0 + j) * PW + i0 + i];
      data[p + 3] = 255;
    }
    return { data, width: w, height: h };
  }

  const api = { locate, read, crop };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.GhirasOmr = api;
})(typeof self !== 'undefined' ? self : this);
