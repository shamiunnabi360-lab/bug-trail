#!/usr/bin/env node
/*
 * BugTrail — dependency-free Markdown -> PDF generator for the test booklet.
 * Usage:  node tools/make_test_pdf.js
 * Input : docs/TEST_CASES.md
 * Output: docs/TEST_CASES.pdf
 * Uses the built-in Helvetica / Helvetica-Bold / Courier fonts only, so it
 * needs no external packages or downloads and runs fully offline.
 * Two passes: pass 1 counts pages, pass 2 writes real "Page i of N" footers.
 */
'use strict';

const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const SRC = path.join(ROOT, 'docs', 'TEST_CASES.md');
const OUT = path.join(ROOT, 'docs', 'TEST_CASES.pdf');

/* ---------------------------------------------------------------- page */
const PW = 595.28, PH = 841.89, M = 54;
const BODY = 9.5, LH = 12.5, F = 11, FLH = 15;
const RIGHT = PW - M, BOTTOM = M + 30;

/* ------------------------------------------------------------- encoding */
const WINANSI = {
  '\u2013': 0x96, '\u2014': 0x97, '\u2018': 0x91, '\u2019': 0x92,
  '\u201C': 0x93, '\u201D': 0x94, '\u2026': 0x85, '\u00B7': 0xB7,
  '\u00D7': 0xD7, '\u00A0': 0x20, '\u2011': 0x2D
};
function enc(raw) {
  let out = '';
  for (const ch of raw) {
    const c = ch.codePointAt(0);
    if (ch === '\u2192') { out += '->'; continue; }
    if (ch === '\u2265') { out += '>='; continue; }
    if (ch === '\u2264') { out += '<='; continue; }
    if (WINANSI[ch]) { out += String.fromCharCode(WINANSI[ch]); continue; }
    if (c >= 32 && c <= 255) { out += ch; continue; }
    if (c === 9) { out += ' '; continue; }
    out += '?';
  }
  return out;
}
const esc = s => enc(s).replace(/\\/g, '\\\\').replace(/\(/g, '\\(').replace(/\)/g, '\\)');

/* Helvetica AFM widths */
const WIDTHS_R = [], WIDTHS_B = [];
(function fill() {
  const r = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
   1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
   333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
  const b = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
   975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
   333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
  r.forEach((w, i) => WIDTHS_R[i] = w); b.forEach((w, i) => WIDTHS_B[i] = w);
})();
function textWidth(s, size, bold) {
  const t = bold ? WIDTHS_B : WIDTHS_R;
  let w = 0;
  for (const ch of s) { const c = ch.charCodeAt(0); w += (t[c] !== undefined ? t[c] : 500); }
  return w * size / 1000;
}

/* ------------------------------------------------------------ md parsing */
function inlineRuns(s) {
  const runs = [];
  s.split(/(`[^`]*`)/g).forEach(part => {
    if (!part) return;
    if (part.startsWith('`') && part.endsWith('`') && part.length > 2) runs.push({ t: part.slice(1, -1), mono: true });
    else runs.push({ t: part.replace(/\*\*/g, ''), mono: false });
  });
  return runs;
}
function parse(md) {
  const blocks = [];
  let cur = null;
  const push = () => { if (cur) blocks.push(cur); cur = null; };
  for (const raw of md.split(/\r?\n/)) {
    const line = raw.replace(/\s+$/, '');
    if (line.startsWith('# ')) { push(); blocks.push({ type: 'title', text: line.slice(2).trim() }); continue; }
    if (line.startsWith('## ')) { push(); blocks.push({ type: 'section', text: line.slice(3).trim() }); continue; }
    if (line.startsWith('### ')) {
      push();
      const m = line.slice(4).trim().match(/^(TC-\d+)\s*·\s*(.+)$/);
      cur = { type: 'case', id: m ? m[1] : '', title: m ? m[2].trim() : line.slice(4).trim(), fields: [] };
      continue;
    }
    if (line.startsWith('| ')) { push(); blocks.push({ type: 'tablerow', text: line }); continue; }
    if (line === '') { push(); continue; }
    if (/^- /.test(line)) {
      const m = line.match(/^- ([A-Za-z/ ]+):\s*(.*)$/);
      if (m && cur && cur.type === 'case') { cur.fields.push([m[1], m[2]]); continue; }
      push(); blocks.push({ type: 'para', text: line.replace(/^- /, '') }); continue;
    }
    if (cur && cur.type === 'case') cur.fields.push(['', line]);
    else { push(); blocks.push({ type: 'para', text: line }); }
  }
  push();
  return blocks;
}

const wrap = (runs, size, maxW) => {
  const words = [];
  runs.forEach(r => r.t.split(/(\s+)/).forEach(w => { if (w !== '') words.push({ t: w, mono: !!r.mono, bold: !!r.bold }); }));
  const lines = []; let line = [], wpx = 0;
  for (const w of words) {
    const wW = textWidth(w.t, w.mono ? size - 1 : size, w.bold);
    if (line.length && wpx + wW > maxW) { lines.push(line); line = []; wpx = 0; }
    if (w.t !== ' ' || line.length) { line.push(w); wpx += wW; }
  }
  if (line.length) lines.push(line);
  return lines.length ? lines : [[{ t: ' ', mono: false }]];
};

/* ------------------------------------------------------------ pdf build */
function build(blocks, knownTotal) {
  const pages = [];
  let ops = [], y = PH - M;
  const newPage = headerNote => {
    if (pages.length > 0 || ops.length > 0) { pages.push(ops); } // first page is implicit
    ops = []; y = PH - M;
    if (pages.length > 1) {
      ops.push(`0.35 g BT /F1 ${F - 1.5} Tf 1 0 0 1 ${M} ${(PH - 32).toFixed(1)} Tm (${esc(headerNote)}) Tj ET 0 g`);
      ops.push(`0.8 G ${M} ${(PH - 40).toFixed(1)} m ${RIGHT} ${(PH - 40).toFixed(1)} l S 0 G`);
      y = PH - 54;
    }
  };
  const need = h => { if (y - h < BOTTOM) newPage(HEADER); };
  const put = (runs, size, lh, opts = {}) => {
    const lines = wrap(runs, size, RIGHT - M - (opts.indent || 0));
    lines.forEach(line => {
      need(lh);
      const x = M + (opts.indent || 0);
      ops.push(`0 0 0 rg BT 1 0 0 1 ${x.toFixed(1)} ${(y - size).toFixed(1)} Tm` +
        ' ' + line.map(w => `/F${w.mono ? 3 : (w.bold ? 2 : 1)} ${w.mono ? size - 1 : size} Tf (${esc(w.t)}) Tj`).join(' ') + ' ET');
      y -= lh;
    });
  };
  const putRule = () => { need(10); ops.push(`0.8 G ${M} ${y.toFixed(1)} m ${RIGHT} ${y.toFixed(1)} l S 0 G`); y -= 8; };

  const HEADER = 'BugTrail · Test Case Booklet  —  source: docs/TEST_CASES.md (2026-11-02)';
  newPage(HEADER); // first page (no header)

  for (const b of blocks) {
    if (b.type === 'title') {
      need(46);
      ops.push(`0 0.36 0.25 rg BT /F2 17 Tf 1 0 0 1 ${M} ${(y - 17).toFixed(1)} Tm (${esc(b.text)}) Tj ET 0 0 0 rg`);
      y -= 30;
      putRule();
      continue;
    }
    if (b.type === 'section') {
      need(38); y -= 8;
      ops.push(`0 0 0 rg BT /F2 ${F + 1.5} Tf 1 0 0 1 ${M} ${(y - F - 1.5).toFixed(1)} Tm (${esc(b.text)}) Tj ET`);
      y -= FLH + 4;
      continue;
    }
    if (b.type === 'para') { put(inlineRuns(b.text), BODY, LH); continue; }
    if (b.type === 'tablerow') {
      const cells = b.text.split('|').slice(1, -1).map(c => c.trim());
      if (cells.every(c => /^-+$/.test(c))) continue;
      put(inlineRuns(cells.join('    ')), BODY, LH);
      continue;
    }
    if (b.type === 'case') {
      need(40); y -= 2;
      put([{ t: `${b.id ? b.id + ' — ' : ''}${b.title}`, bold: true }], F, FLH);
      for (const [label, val] of b.fields) {
        const headerRuns = label ? [{ t: label + ':', bold: true }, { t: ' ' + val }] : [{ t: val }];
        if (label) {
          // label in bold on the same wrapped line
          const wates = wrap(headerRuns, BODY, RIGHT - M - 10);
          wates.forEach(line => {
            need(LH);
            ops.push(`0 0 0 rg BT 1 0 0 1 ${(M + 10).toFixed(1)} ${(y - BODY).toFixed(1)} Tm` +
              ' ' + line.map(w => `/F${w.mono ? 3 : (w.bold ? 2 : 1)} ${w.mono ? BODY - 1 : BODY} Tf (${esc(w.t)}) Tj`).join(' ') + ' ET');
            y -= LH;
          });
        } else {
          put([{ t: val }], BODY, LH, { indent: 10 });
        }
      }
      putRule();
      continue;
    }
  }
  pages.push(ops);

  /* ---- footer pass: real page numbers only when the total is known */
  const total = knownTotal !== null ? knownTotal : pages.length;
  if (knownTotal !== null) {
    pages.forEach((opsArr, i) => {
      const label = `Page ${i + 1} of ${total} — execute the booklet and record real results in docs/TEST_CASES.md`;
      opsArr.push(`0.35 g BT /F1 ${F - 2} Tf 1 0 0 1 ${M} ${(M - 12).toFixed(1)} Tm (${esc(label)}) Tj ET 0 g`);
    });
  }

  /* ---- assemble objects */
  const objs = [];
  const add = content => { objs.push(content); return objs.length; };
  const fontR = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
  const fontB = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
  const fontM = add('<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>');
  const contentIds = pages.map(opsArr => {
    return add(`<< /Length ${opsArr.join('\n').length} >>\nstream\n${opsArr.join('\n')}\nendstream`);
  });
  const pagesId = objs.length + pages.length + 1; // Pages node is added after the page objects
  const pageIds = pages.map((_, i) => {
    return add(`<< /Type /Page /Parent ${pagesId} 0 R /MediaBox [0 0 ${PW} ${PH}] /Resources << /Font << /F1 ${fontR} 0 R /F2 ${fontB} 0 R /F3 ${fontM} 0 R >> >> /Contents ${contentIds[i]} 0 R >>`);
  });
  add(`<< /Type /Pages /Kids [${pageIds.map(id => id + ' 0 R').join(' ')}] /Count ${pages.length} >>`);
  const catalogId = add(`<< /Type /Catalog /Pages ${pagesId} 0 R >>`);
  const infoId = add(`<< /Title (BugTrail Test Case Booklet) /Author (BugTrail) /Creator (tools/make_test_pdf.js, dependency-free) >>`);

  let out = '%PDF-1.4\n%\u00E2\u00E3\u00CF\u00D3\n';
  const offsets = [0];
  objs.forEach((o, i) => {
    offsets.push(Buffer.byteLength(out, 'latin1'));
    out += `${i + 1} 0 obj\n${o}\nendobj\n`;
  });
  const xrefPos = Buffer.byteLength(out, 'latin1');
  out += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n`;
  for (let i = 1; i <= objs.length; i++) out += String(offsets[i]).padStart(10, '0') + ' 00000 n \n';
  out += `trailer\n<< /Size ${objs.length + 1} /Root ${catalogId} 0 R /Info ${infoId} 0 R >>\nstartxref\n${xrefPos}\n%%EOF\n`;
  fs.writeFileSync(OUT, Buffer.from(out, 'latin1'));
  return pages.length;
}

const md = fs.readFileSync(SRC, 'utf8').replace(/^\uFEFF/, '');
const blocks = parse(md);
const n1 = build(blocks, null);   // pass 1: determine page count
const n2 = build(blocks, n1);     // pass 2: footers with real totals
console.log(`Wrote ${OUT} (${n2} pages, ${fs.statSync(OUT).size} bytes)`);
