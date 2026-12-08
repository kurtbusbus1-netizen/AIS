// QR code reader for webcam frames. Self-contained: no libraries and no internet, so the attendance
// scanner works offline on a laptop webcam (Chrome and Edge on Windows have no built-in QR reader).
// Steps: grayscale -> local threshold -> find the three corner (finder) squares -> estimate size and the
// alignment square -> perspective-correct sample of the grid -> format bits -> unmask -> de-interleave ->
// Reed-Solomon error correction -> text. Handles QR versions 1 to 10, all four error-correction levels.
(function (root) {
  'use strict';

  // ---------- Galois field GF(256), polynomial 0x11D ----------
  var EXP = new Uint8Array(512), LOG = new Uint8Array(256);
  (function () {
    var x = 1, i;
    for (i = 0; i < 255; i++) { EXP[i] = x; LOG[x] = i; x <<= 1; if (x & 0x100) x ^= 0x11D; }
    for (i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
  })();
  function gmul(a, b) { return a && b ? EXP[LOG[a] + LOG[b]] : 0; }
  function ginv(a) { return EXP[255 - LOG[a]]; }
  function gdiv(a, b) { return a ? EXP[(LOG[a] + 255 - LOG[b]) % 255] : 0; }
  function zeros(n) { var a = new Array(n); for (var i = 0; i < n; i++) a[i] = 0; return a; }
  function polyScale(p, x) { return p.map(function (c) { return gmul(c, x); }); }
  function polyAdd(p, q) {
    var n = Math.max(p.length, q.length), r = zeros(n), i;
    for (i = 0; i < p.length; i++) r[i + n - p.length] = p[i];
    for (i = 0; i < q.length; i++) r[i + n - q.length] ^= q[i];
    return r;
  }
  function polyMul(p, q) {
    var r = zeros(p.length + q.length - 1);
    for (var j = 0; j < q.length; j++) for (var i = 0; i < p.length; i++) r[i + j] ^= gmul(p[i], q[j]);
    return r;
  }
  function polyEval(p, x) { var y = p[0]; for (var i = 1; i < p.length; i++) y = gmul(y, x) ^ p[i]; return y; }
  function polyRem(dividend, divisor) {
    var out = dividend.slice();
    for (var i = 0; i < dividend.length - (divisor.length - 1); i++) {
      var c = out[i];
      if (c) for (var j = 1; j < divisor.length; j++) if (divisor[j]) out[i + j] ^= gmul(divisor[j], c);
    }
    return out.slice(out.length - (divisor.length - 1));
  }
  function syndromes(msg, nsym) { var s = [0]; for (var i = 0; i < nsym; i++) s.push(polyEval(msg, EXP[i])); return s; }
  function allZero(a) { for (var i = 0; i < a.length; i++) if (a[i]) return false; return true; }

  /** Corrects up to nsym/2 wrong bytes in one block (data then ECC, first byte = highest power). Null if it can't. */
  function rsCorrect(msg, nsym) {
    msg = msg.slice();
    var synd = syndromes(msg, nsym);
    if (allZero(synd)) return msg;
    // Berlekamp-Massey: error locator polynomial
    var errLoc = [1], oldLoc = [1], i, j;
    for (i = 0; i < nsym; i++) {
      var K = i + 1, delta = synd[K];
      for (j = 1; j < errLoc.length; j++) delta ^= gmul(errLoc[errLoc.length - 1 - j], synd[K - j]);
      oldLoc = oldLoc.concat([0]);
      if (delta) {
        if (oldLoc.length > errLoc.length) { var nl = polyScale(oldLoc, delta); oldLoc = polyScale(errLoc, ginv(delta)); errLoc = nl; }
        errLoc = polyAdd(errLoc, polyScale(oldLoc, delta));
      }
    }
    while (errLoc.length && errLoc[0] === 0) errLoc.shift();
    var errs = errLoc.length - 1, n = msg.length;
    if (errs < 1 || errs * 2 > nsym) return null;
    // Chien search: where the errors are
    var rev = errLoc.slice().reverse(), pos = [];
    for (i = 0; i < n; i++) if (polyEval(rev, EXP[i]) === 0) pos.push(n - 1 - i);
    if (pos.length !== errs) return null;
    // Forney: how big each error is
    var coefPos = pos.map(function (p) { return n - 1 - p; }), eLoc = [1];
    coefPos.forEach(function (cp) { eLoc = polyMul(eLoc, polyAdd([1], [EXP[cp % 255], 0])); });
    var evaluator = polyRem(polyMul(synd.slice().reverse(), eLoc), [1].concat(zeros(eLoc.length)));
    var X = coefPos.map(function (cp) { return EXP[cp % 255]; }), E = zeros(n);
    for (i = 0; i < X.length; i++) {
      var xi = ginv(X[i]), prime = 1;
      for (j = 0; j < X.length; j++) if (j !== i) prime = gmul(prime, 1 ^ gmul(xi, X[j]));
      if (!prime) return null;
      E[pos[i]] = gdiv(gmul(X[i], polyEval(evaluator, xi)), prime);
    }
    msg = polyAdd(msg, E);
    return allZero(syndromes(msg, nsym)) ? msg : null;
  }

  // ---------- QR tables (versions 1..10) ----------
  var ECC = { L: [7, 10, 15, 20, 26, 18, 20, 24, 30, 18], M: [10, 16, 26, 18, 24, 16, 18, 22, 22, 26],
              Q: [13, 22, 18, 26, 18, 24, 18, 22, 20, 24], H: [17, 28, 22, 16, 22, 28, 26, 26, 24, 28] };
  var BLOCKS = { L: [1, 1, 1, 1, 1, 2, 2, 2, 2, 4], M: [1, 1, 1, 2, 2, 4, 4, 4, 5, 5],
                 Q: [1, 1, 2, 2, 4, 4, 6, 6, 8, 8], H: [1, 1, 2, 4, 4, 4, 5, 6, 8, 8] };
  var LEVEL_BITS = { 1: 'L', 0: 'M', 3: 'Q', 2: 'H' };
  var ALNUM = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';
  var FORMATS = (function () {
    var out = [];
    for (var d = 0; d < 32; d++) {
      var rem = d;
      for (var i = 0; i < 10; i++) rem = (rem << 1) ^ ((rem >> 9) * 0x537);
      out.push({ data: d, bits: ((d << 10) | rem) ^ 0x5412 });
    }
    return out;
  })();
  function popcount(x) { var c = 0; while (x) { c += x & 1; x >>>= 1; } return c; }
  function rawModules(v) {
    var r = (16 * v + 128) * v + 64;
    if (v >= 2) { var a = Math.floor(v / 7) + 2; r -= (25 * a - 10) * a - 55; if (v >= 7) r -= 36; }
    return r;
  }
  function alignmentPositions(v) {
    if (v === 1) return [];
    var num = Math.floor(v / 7) + 2, size = v * 4 + 17;
    var step = Math.floor((v * 8 + num * 3 + 5) / (num * 4 - 4)) * 2, r = [6];
    for (var p = size - 7; r.length < num; p -= step) r.splice(1, 0, p);
    return r;
  }
  function functionMask(v) {
    var n = v * 4 + 17, F = [], r, c, i, j;
    for (r = 0; r < n; r++) F.push(new Uint8Array(n));
    function mark(rr, cc) { if (rr >= 0 && rr < n && cc >= 0 && cc < n) F[rr][cc] = 1; }
    for (r = 0; r < 9; r++) for (c = 0; c < 9; c++) mark(r, c);
    for (r = 0; r < 9; r++) for (c = n - 8; c < n; c++) mark(r, c);
    for (r = n - 8; r < n; r++) for (c = 0; c < 9; c++) mark(r, c);
    for (i = 0; i < n; i++) { mark(6, i); mark(i, 6); }
    var a = alignmentPositions(v);
    for (i = 0; i < a.length; i++) for (j = 0; j < a.length; j++) {
      if ((i === 0 && j === 0) || (i === 0 && j === a.length - 1) || (i === a.length - 1 && j === 0)) continue;
      for (r = -2; r <= 2; r++) for (c = -2; c <= 2; c++) mark(a[i] + r, a[j] + c);
    }
    if (v >= 7) for (r = 0; r < 6; r++) for (c = n - 11; c < n - 8; c++) { mark(r, c); mark(c, r); }
    return F;
  }
  var MASKS = [
    function (i, j) { return (i + j) % 2 === 0; }, function (i) { return i % 2 === 0; },
    function (i, j) { return j % 3 === 0; }, function (i, j) { return (i + j) % 3 === 0; },
    function (i, j) { return (Math.floor(i / 2) + Math.floor(j / 3)) % 2 === 0; },
    function (i, j) { return (i * j) % 2 + (i * j) % 3 === 0; },
    function (i, j) { return ((i * j) % 2 + (i * j) % 3) % 2 === 0; },
    function (i, j) { return ((i * j) % 3 + (i + j) % 2) % 2 === 0; }
  ];

  /** Decodes a module grid (array of rows of booleans, true = dark). Returns the text or null. */
  function decodeGrid(M) {
    var n = M.length, v = (n - 17) / 4, r, c, i;
    if (v < 1 || v > 10 || v !== Math.floor(v)) return null;
    // Format information: two copies, take the closest valid code
    var seq1 = [[8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8], [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]];
    var seq2 = [];
    for (i = 0; i < 7; i++) seq2.push([n - 1 - i, 8]);
    for (i = 0; i < 8; i++) seq2.push([8, n - 8 + i]);
    var best = null, bestDist = 99;
    [seq1, seq2].forEach(function (seq) {
      var bits = 0;
      seq.forEach(function (p) { bits = (bits << 1) | (M[p[0]][p[1]] ? 1 : 0); });
      FORMATS.forEach(function (f) { var d = popcount(f.bits ^ bits); if (d < bestDist) { bestDist = d; best = f.data; } });
    });
    if (bestDist > 3) return null;
    var level = LEVEL_BITS[best >> 3], mask = MASKS[best & 7];
    // Read the data modules in the zigzag order, removing the mask
    var F = functionMask(v), bits = [], up = true;
    for (c = n - 1; c > 0; c -= 2) {
      if (c === 6) c = 5;
      for (var k = 0; k < n; k++) {
        r = up ? n - 1 - k : k;
        for (var d = 0; d < 2; d++) {
          var cc = c - d;
          if (!F[r][cc]) bits.push((M[r][cc] ? 1 : 0) ^ (mask(r, cc) ? 1 : 0));
        }
      }
      up = !up;
    }
    var raw = Math.floor(rawModules(v) / 8), cw = [];
    for (i = 0; i < raw; i++) { var b = 0; for (var t = 0; t < 8; t++) b = (b << 1) | (bits[i * 8 + t] || 0); cw.push(b); }
    // De-interleave the blocks and correct each one
    var nb = BLOCKS[level][v - 1], ecc = ECC[level][v - 1], numShort = nb - raw % nb, shortLen = Math.floor(raw / nb);
    var lens = [], blocks = [], kk = 0, maxLen = 0;
    for (i = 0; i < nb; i++) { lens.push(shortLen - ecc + (i < numShort ? 0 : 1)); blocks.push([]); maxLen = Math.max(maxLen, lens[i]); }
    for (i = 0; i < maxLen; i++) for (var bI = 0; bI < nb; bI++) if (i < lens[bI]) blocks[bI].push(cw[kk++]);
    for (i = 0; i < ecc; i++) for (bI = 0; bI < nb; bI++) blocks[bI].push(cw[kk++]);
    var data = [];
    for (bI = 0; bI < nb; bI++) {
      var fixed = rsCorrect(blocks[bI], ecc);
      if (!fixed) return null;
      for (i = 0; i < lens[bI]; i++) data.push(fixed[i]);
    }
    return parseSegments(data, v);
  }

  function parseSegments(data, v) {
    var pos = 0, total = data.length * 8, out = [], text = '';
    function read(nbits) {
      if (pos + nbits > total) throw new Error('short');
      var x = 0;
      for (var i = 0; i < nbits; i++, pos++) x = (x << 1) | ((data[pos >> 3] >> (7 - (pos & 7))) & 1);
      return x;
    }
    try {
      while (pos + 4 <= total) {
        var mode = read(4), count, i;
        if (mode === 0) break;
        if (mode === 1) {   // numeric
          count = read(v < 10 ? 10 : 12);
          for (i = 0; i + 3 <= count; i += 3) text += ('00' + read(10)).slice(-3);
          if (count % 3 === 2) text += ('0' + read(7)).slice(-2); else if (count % 3 === 1) text += read(4);
        } else if (mode === 2) {   // alphanumeric
          count = read(v < 10 ? 9 : 11);
          for (i = 0; i + 2 <= count; i += 2) { var x = read(11); text += ALNUM[Math.floor(x / 45)] + ALNUM[x % 45]; }
          if (count % 2) text += ALNUM[read(6)];
        } else if (mode === 4) {   // bytes
          count = read(v < 10 ? 8 : 16);
          var bytes = [];
          for (i = 0; i < count; i++) bytes.push(read(8));
          text += bytesToText(bytes);
        } else if (mode === 7) {   // ECI designator, ignored
          read(8);
        } else break;
      }
    } catch (e) { if (!text) return null; }
    return text;
  }
  function bytesToText(bytes) {
    try { if (typeof TextDecoder !== 'undefined') return new TextDecoder('utf-8', { fatal: true }).decode(new Uint8Array(bytes)); } catch (e) { /* not UTF-8 */ }
    return String.fromCharCode.apply(null, bytes);
  }

  // ---------- Image: grayscale and local threshold ----------
  function binarize(rgba, w, h) {
    var lum = new Uint8Array(w * h), i;
    for (i = 0; i < w * h; i++) lum[i] = (rgba[i * 4] * 77 + rgba[i * 4 + 1] * 150 + rgba[i * 4 + 2] * 29) >> 8;
    var B = 8, bw = Math.ceil(w / B), bh = Math.ceil(h / B), bp = new Float32Array(bw * bh), bx, by, x, y;
    for (by = 0; by < bh; by++) for (bx = 0; bx < bw; bx++) {
      var sum = 0, cnt = 0, mn = 255, mx = 0;
      for (y = by * B; y < Math.min(h, by * B + B); y++) for (x = bx * B; x < Math.min(w, bx * B + B); x++) {
        var val = lum[y * w + x]; sum += val; cnt++; if (val < mn) mn = val; if (val > mx) mx = val;
      }
      var avg = sum / cnt;
      if (mx - mn <= 24) {   // flat block: assume it's light unless the neighbours say otherwise
        avg = mn / 2;
        if (by > 0 && bx > 0) {
          var nb = (bp[(by - 1) * bw + bx] + 2 * bp[by * bw + bx - 1] + bp[(by - 1) * bw + bx - 1]) / 4;
          if (mn < nb) avg = nb;
        }
      }
      bp[by * bw + bx] = avg;
    }
    var out = new Uint8Array(w * h);
    for (by = 0; by < bh; by++) for (bx = 0; bx < bw; bx++) {
      var cx = Math.min(Math.max(bx, 2), Math.max(2, bw - 3)), cy = Math.min(Math.max(by, 2), Math.max(2, bh - 3)), s = 0, c = 0;
      for (var dy = -2; dy <= 2; dy++) for (var dx = -2; dx <= 2; dx++) {
        var xx = cx + dx, yy = cy + dy;
        if (xx >= 0 && xx < bw && yy >= 0 && yy < bh) { s += bp[yy * bw + xx]; c++; }
      }
      var th = s / c;
      for (y = by * B; y < Math.min(h, by * B + B); y++) for (x = bx * B; x < Math.min(w, bx * B + B); x++) out[y * w + x] = lum[y * w + x] <= th ? 1 : 0;
    }
    return out;
  }

  // ---------- Finder patterns (the three big corner squares, 1:1:3:1:1) ----------
  function crossOk(s) {
    var total = s[0] + s[1] + s[2] + s[3] + s[4];
    if (total < 7 || !s[0] || !s[1] || !s[2] || !s[3] || !s[4]) return false;
    var m = total / 7, v = m / 2;
    return Math.abs(m - s[0]) < v && Math.abs(m - s[1]) < v && Math.abs(3 * m - s[2]) < 3 * v && Math.abs(m - s[3]) < v && Math.abs(m - s[4]) < v;
  }

  function findFinders(img, w, h) {
    var found = [];
    function dark(x, y) { return img[y * w + x] === 1; }
    function crossCheck(startA, fixedB, maxCount, origTotal, vertical) {
      var lim = vertical ? h : w, s = [0, 0, 0, 0, 0], i = startA;
      var px = vertical ? function (a) { return dark(fixedB, a); } : function (a) { return dark(a, fixedB); };
      while (i >= 0 && px(i)) { s[2]++; i--; }
      if (i < 0) return NaN;
      while (i >= 0 && !px(i) && s[1] <= maxCount) { s[1]++; i--; }
      if (i < 0 || s[1] > maxCount) return NaN;
      while (i >= 0 && px(i) && s[0] <= maxCount) { s[0]++; i--; }
      if (s[0] > maxCount) return NaN;
      i = startA + 1;
      while (i < lim && px(i)) { s[2]++; i++; }
      if (i === lim) return NaN;
      while (i < lim && !px(i) && s[3] < maxCount) { s[3]++; i++; }
      if (i === lim || s[3] >= maxCount) return NaN;
      while (i < lim && px(i) && s[4] < maxCount) { s[4]++; i++; }
      if (s[4] >= maxCount) return NaN;
      var total = s[0] + s[1] + s[2] + s[3] + s[4];
      if (5 * Math.abs(total - origTotal) >= 2 * origTotal) return NaN;
      return crossOk(s) ? (i - s[4] - s[3]) - s[2] / 2 : NaN;
    }
    function handle(s, y, xEnd) {
      var total = s[0] + s[1] + s[2] + s[3] + s[4];
      var cx = xEnd - s[4] - s[3] - s[2] / 2;
      var cy = crossCheck(y, Math.floor(cx), s[2] * 2, total, true);
      if (isNaN(cy)) return false;
      cx = crossCheck(Math.floor(cx), Math.floor(cy), s[2] * 2, total, false);
      if (isNaN(cx)) return false;
      var size = total / 7;
      for (var k = 0; k < found.length; k++) {
        var f = found[k];
        if (Math.abs(cy - f.y) <= size && Math.abs(cx - f.x) <= size && Math.abs(size - f.size) <= Math.max(1, f.size)) {
          var n = f.count + 1;
          f.x = (f.x * f.count + cx) / n; f.y = (f.y * f.count + cy) / n; f.size = (f.size * f.count + size) / n; f.count = n;
          return true;
        }
      }
      found.push({ x: cx, y: cy, size: size, count: 1 });
      return true;
    }
    for (var y = 0; y < h; y++) {
      var s = [0, 0, 0, 0, 0], st = 0;
      for (var x = 0; x < w; x++) {
        if (dark(x, y)) {
          if (st & 1) st++;
          s[st]++;
        } else if (!(st & 1)) {
          if (st === 4) {
            if (crossOk(s) && handle(s, y, x)) { s = [0, 0, 0, 0, 0]; st = 0; }
            else { s = [s[2], s[3], s[4], 1, 0]; st = 3; }
          } else { st++; s[st]++; }
        } else s[st]++;
      }
      if (st === 4 && crossOk(s)) handle(s, y, w);
    }
    return found;
  }

  // ---------- Perspective transform (unit square <-> quadrilateral) ----------
  function PT(a11, a21, a31, a12, a22, a32, a13, a23, a33) { return { a11: a11, a21: a21, a31: a31, a12: a12, a22: a22, a32: a32, a13: a13, a23: a23, a33: a33 }; }
  function squareToQuad(x0, y0, x1, y1, x2, y2, x3, y3) {
    var dx3 = x0 - x1 + x2 - x3, dy3 = y0 - y1 + y2 - y3;
    if (Math.abs(dx3) < 1e-9 && Math.abs(dy3) < 1e-9) return PT(x1 - x0, x2 - x1, x0, y1 - y0, y2 - y1, y0, 0, 0, 1);
    var dx1 = x1 - x2, dx2 = x3 - x2, dy1 = y1 - y2, dy2 = y3 - y2, den = dx1 * dy2 - dx2 * dy1;
    var a13 = (dx3 * dy2 - dx2 * dy3) / den, a23 = (dx1 * dy3 - dx3 * dy1) / den;
    return PT(x1 - x0 + a13 * x1, x3 - x0 + a23 * x3, x0, y1 - y0 + a13 * y1, y3 - y0 + a23 * y3, y0, a13, a23, 1);
  }
  function adjoint(t) {
    return PT(t.a22 * t.a33 - t.a23 * t.a32, t.a23 * t.a31 - t.a21 * t.a33, t.a21 * t.a32 - t.a22 * t.a31,
              t.a13 * t.a32 - t.a12 * t.a33, t.a11 * t.a33 - t.a13 * t.a31, t.a12 * t.a31 - t.a11 * t.a32,
              t.a12 * t.a23 - t.a13 * t.a22, t.a13 * t.a21 - t.a11 * t.a23, t.a11 * t.a22 - t.a12 * t.a21);
  }
  function times(a, o) {
    return PT(a.a11 * o.a11 + a.a21 * o.a12 + a.a31 * o.a13, a.a11 * o.a21 + a.a21 * o.a22 + a.a31 * o.a23, a.a11 * o.a31 + a.a21 * o.a32 + a.a31 * o.a33,
              a.a12 * o.a11 + a.a22 * o.a12 + a.a32 * o.a13, a.a12 * o.a21 + a.a22 * o.a22 + a.a32 * o.a23, a.a12 * o.a31 + a.a22 * o.a32 + a.a32 * o.a33,
              a.a13 * o.a11 + a.a23 * o.a12 + a.a33 * o.a13, a.a13 * o.a21 + a.a23 * o.a22 + a.a33 * o.a23, a.a13 * o.a31 + a.a23 * o.a32 + a.a33 * o.a33);
  }
  /** Transform taking src quad (4 points, in order) onto dst quad. */
  function quadToQuad(src, dst) {
    var qToS = adjoint(squareToQuad(src[0].x, src[0].y, src[1].x, src[1].y, src[2].x, src[2].y, src[3].x, src[3].y));
    var sToQ = squareToQuad(dst[0].x, dst[0].y, dst[1].x, dst[1].y, dst[2].x, dst[2].y, dst[3].x, dst[3].y);
    return times(sToQ, qToS);
  }
  function apply(t, x, y) {
    var d = t.a13 * x + t.a23 * y + t.a33;
    return { x: (t.a11 * x + t.a21 * y + t.a31) / d, y: (t.a12 * x + t.a22 * y + t.a32) / d };
  }

  // ---------- From three finders to a module grid ----------
  function dist(a, b) { return Math.hypot(a.x - b.x, a.y - b.y); }

  function orderTriple(p) {
    var d01 = dist(p[0], p[1]), d12 = dist(p[1], p[2]), d02 = dist(p[0], p[2]), tl, a, b;
    if (d12 >= d01 && d12 >= d02) { tl = p[0]; a = p[1]; b = p[2]; }
    else if (d02 >= d01 && d02 >= d12) { tl = p[1]; a = p[0]; b = p[2]; }
    else { tl = p[2]; a = p[0]; b = p[1]; }
    var cross = (a.x - tl.x) * (b.y - tl.y) - (a.y - tl.y) * (b.x - tl.x);
    return cross > 0 ? { tl: tl, tr: a, bl: b } : { tl: tl, tr: b, bl: a };
  }

  function sampleGrid(img, w, h, t, dim) {
    var M = [], bad = 0;
    for (var y = 0; y < dim; y++) {
      var row = [];
      for (var x = 0; x < dim; x++) {
        var p = apply(t, x + 0.5, y + 0.5), px = Math.round(p.x - 0.5), py = Math.round(p.y - 0.5);
        if (px < 0 || py < 0 || px >= w || py >= h) { bad++; row.push(false); }
        else row.push(img[py * w + px] === 1);
      }
      M.push(row);
    }
    return bad > dim ? null : M;
  }

  function findAlignment(img, w, h, o, dim, ms) {
    var f = (dim - 10) / (dim - 7);
    var ux = (o.tr.x - o.tl.x) / (dim - 7), uy = (o.tr.y - o.tl.y) / (dim - 7);
    var vx = (o.bl.x - o.tl.x) / (dim - 7), vy = (o.bl.y - o.tl.y) / (dim - 7);
    var ex = o.tl.x + f * (o.tr.x - o.tl.x) + f * (o.bl.x - o.tl.x), ey = o.tl.y + f * (o.tr.y - o.tl.y) + f * (o.bl.y - o.tl.y);
    var R = Math.max(6, 5 * ms), step = Math.max(1, ms / 3), best = null, bestScore = 0, bestD = 1e9;
    for (var sy = -R; sy <= R; sy += step) for (var sx = -R; sx <= R; sx += step) {
      var cx = ex + sx, cy = ey + sy, score = 0;
      for (var dy = -2; dy <= 2; dy++) for (var dx = -2; dx <= 2; dx++) {
        var px = Math.round(cx + dx * ux + dy * vx - 0.5), py = Math.round(cy + dx * uy + dy * vy - 0.5);
        if (px < 0 || py < 0 || px >= w || py >= h) continue;
        var want = Math.max(Math.abs(dx), Math.abs(dy)) !== 1;
        if ((img[py * w + px] === 1) === want) score++;
      }
      var d = sx * sx + sy * sy;
      if (score > bestScore || (score === bestScore && d < bestD)) { bestScore = score; best = { x: cx, y: cy }; bestD = d; }
    }
    return bestScore >= 21 ? best : null;
  }

  /**
   * Module size measured across a finder square along direction (dx, dy): from the centre, the 3rd
   * dark/light change on each side is the outer edge, so edge-to-edge is 7 modules.
   */
  function moduleAlong(img, w, h, p, dx, dy) {
    var len = Math.hypot(dx, dy), ux = dx / len, uy = dy / len, total = 0;
    for (var sgn = -1; sgn <= 1; sgn += 2) {
      var prev = true, changes = 0, t = 0;
      for (t = 0.5; t < 20 * p.size; t += 0.5) {
        var x = Math.round(p.x + sgn * ux * t - 0.5), y = Math.round(p.y + sgn * uy * t - 0.5);
        if (x < 0 || y < 0 || x >= w || y >= h) return NaN;
        var d = img[y * w + x] === 1;
        if (d !== prev) { changes++; prev = d; if (changes === 3) break; }
      }
      if (changes < 3) return NaN;
      total += t;
    }
    return total / 7;
  }
  function avgValid(list, fallback) {
    var s = 0, c = 0;
    list.forEach(function (x) { if (isFinite(x) && x > 0) { s += x; c++; } });
    return c ? s / c : fallback;
  }

  function tryTriple(img, w, h, o, deep) {
    var ms0 = (o.tl.size + o.tr.size + o.bl.size) / 3;
    var ax = o.tr.x - o.tl.x, ay = o.tr.y - o.tl.y, bx = o.bl.x - o.tl.x, by = o.bl.y - o.tl.y;
    var msU = avgValid([moduleAlong(img, w, h, o.tl, ax, ay), moduleAlong(img, w, h, o.tr, ax, ay)], ms0);
    var msV = avgValid([moduleAlong(img, w, h, o.tl, bx, by), moduleAlong(img, w, h, o.bl, bx, by)], ms0);
    var ms = (msU + msV) / 2;
    var est = (dist(o.tl, o.tr) / msU + dist(o.tl, o.bl) / msV) / 2 + 7;
    var dims = [];
    for (var v = 1; v <= 10; v++) dims.push(v * 4 + 17);
    dims.sort(function (a, b) { return Math.abs(a - est) - Math.abs(b - est); });
    dims = dims.filter(function (d) { return Math.abs(d - est) <= 4.5; }).slice(0, 2);
    for (var k = 0; k < dims.length; k++) {
      var dim = dims[k], corners = [];
      if (dim > 21) {
        var ap = findAlignment(img, w, h, o, dim, ms);
        if (ap) corners.push({ p: ap, m: dim - 6.5 });
      }
      var brx = o.tr.x + o.bl.x - o.tl.x, bry = o.tr.y + o.bl.y - o.tl.y;
      corners.push({ p: { x: brx, y: bry }, m: dim - 3.5 });
      // Tilted codes: the fourth corner isn't where a parallelogram puts it, so try nearby spots too
      if (deep) for (var oy = -2; oy <= 2; oy++) for (var ox = -2; ox <= 2; ox++) {
        if (ox || oy) corners.push({ p: { x: brx + ox * ms, y: bry + oy * ms }, m: dim - 3.5 });
      }
      for (var c = 0; c < corners.length; c++) {
        var src = [{ x: 3.5, y: 3.5 }, { x: dim - 3.5, y: 3.5 }, { x: corners[c].m, y: corners[c].m }, { x: 3.5, y: dim - 3.5 }];
        var dst = [o.tl, o.tr, corners[c].p, o.bl];
        var M = sampleGrid(img, w, h, quadToQuad(src, dst), dim);
        if (!M) continue;
        var text = decodeGrid(M);
        if (text === null) {   // a mirrored picture reads as the grid flipped on its diagonal
          var T = M.map(function (row, y) { return row.map(function (_, x) { return M[x][y]; }); });
          text = decodeGrid(T);
        }
        if (text !== null) return text;
      }
    }
    return null;
  }

  /** Finds and reads a QR code in RGBA pixels. Returns { text } or null. */
  function decode(rgba, w, h) {
    var img = binarize(rgba, w, h);
    var cands = findFinders(img, w, h);
    if (cands.length < 3) return null;
    var strong = cands.filter(function (c) { return c.count >= 2; });
    var pool = (strong.length >= 3 ? strong : cands).sort(function (a, b) { return b.count - a.count; }).slice(0, 10);
    var triples = [];
    for (var i = 0; i < pool.length; i++) for (var j = i + 1; j < pool.length; j++) for (var k = j + 1; k < pool.length; k++) {
      var p = [pool[i], pool[j], pool[k]];
      var sizes = p.map(function (q) { return q.size; });
      if (Math.max.apply(null, sizes) / Math.min.apply(null, sizes) > 1.7) continue;
      var d = [dist(p[0], p[1]), dist(p[1], p[2]), dist(p[0], p[2])].sort(function (a, b) { return a - b; });
      if (d[0] < 7 * Math.min.apply(null, sizes)) continue;
      var score = Math.abs(d[2] * d[2] - d[0] * d[0] - d[1] * d[1]) / (d[2] * d[2]) + Math.abs(d[0] - d[1]) / d[1];
      if (score > 0.8) continue;
      triples.push({ p: p, score: score });
    }
    triples.sort(function (a, b) { return a.score - b.score; });
    var text;
    for (i = 0; i < Math.min(5, triples.length); i++) {
      text = tryTriple(img, w, h, orderTriple(triples[i].p), false);
      if (text !== null) return { text: text };
    }
    for (i = 0; i < Math.min(2, triples.length); i++) {   // slower search for tilted codes
      text = tryTriple(img, w, h, orderTriple(triples[i].p), true);
      if (text !== null) return { text: text };
    }
    return null;
  }

  var api = { decode: decode, decodeGrid: decodeGrid, rsCorrect: rsCorrect };
  if (typeof module !== 'undefined' && module.exports) module.exports = api; else root.QRReader = api;
})(this);
