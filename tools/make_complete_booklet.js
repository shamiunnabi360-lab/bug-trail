#!/usr/bin/env node
/*
 * BugTrail - clean-cut complete test booklet generator.
 * Usage:  BT_PHP=/path/to/php node tools/make_complete_booklet.js
 * Input : docs/TEST_CASES.md + includes/sql_queries.php (via export_booklet_data.php)
 * Output: docs/BugTrail_Complete_Clear_Cut_Test_Cases.pdf
 *
 * Dependency-free: raw PDF 1.4 with the built-in Helvetica fonts.
 * Two layout passes so the contents page can show real page numbers.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.join(__dirname, '..');
const SRC = path.join(ROOT, 'docs', 'TEST_CASES.md');
const OUT = path.join(ROOT, 'docs', 'BugTrail_Complete_Clear_Cut_Test_Cases.pdf');
const EDITION = '2026-11-02';

/* ------------------------------------------------------------ geometry */
const PW = 595.28, PH = 841.89, M = 50;
const CW = PW - 2 * M;
const BOTTOM = M + 34;
const BODY = 9.4, LH = 12.0;
const GREEN = [0.06, 0.33, 0.25];
const BLUE = [0.13, 0.27, 0.42];
const GRAY = [0.35, 0.35, 0.35];

/* ------------------------------------------------------------ encoding */
const WINANSI = {
  '\u2013': 0x96, '\u2014': 0x97, '\u2018': 0x91, '\u2019': 0x92,
  '\u201C': 0x93, '\u201D': 0x94, '\u2026': 0x85, '\u00B7': 0xB7,
  '\u00D7': 0xD7, '\u00A0': 0x20, '\u2011': 0x2D
};
function enc(raw) {
  let out = '';
  for (const ch of String(raw)) {
    const c = ch.codePointAt(0);
    if (ch === '\u2192') { out += '->'; continue; }
    if (ch === '\u2265') { out += '>='; continue; }
    if (ch === '\u2264') { out += '<='; continue; }
    if (ch === '\u2026') { out += '...'; continue; }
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
  for (const ch of enc(s)) { const c = ch.charCodeAt(0); w += (t[c] !== undefined ? t[c] : 500); }
  return w * size / 1000;
}

/* ------------------------------------------------------------- parsing */
function inlineRuns(s) {
  const runs = [];
  String(s).split(/(`[^`]*`)/g).forEach(part => {
    if (!part) return;
    if (part.startsWith('`') && part.endsWith('`') && part.length > 2) runs.push({ t: part.slice(1, -1), mono: true });
    else runs.push({ t: part.replace(/\*\*/g, ''), mono: false });
  });
  return runs;
}

function parseCases(md) {
  const sections = [];
  let current = null, currentCase = null, title = '';
  for (const raw of md.split(/\r?\n/)) {
    const line = raw.replace(/\s+$/, '');
    if (line.startsWith('# ')) { title = line.slice(2).trim(); continue; }
    if (line.startsWith('## ')) {
      const t = line.slice(3).trim();
      currentCase = null;
      if (/^Summary$/i.test(t) || /^0\s*·/.test(t)) { current = null; continue; }
      const cut = t.indexOf('·');
      current = {
        id: cut > 0 ? t.slice(0, cut).trim() : t,
        title: cut > 0 ? t.slice(cut + 1).trim() : '',
        cases: []
      };
      sections.push(current);
      continue;
    }
    if (line.startsWith('### ')) {
      const rest = line.slice(4).trim();
      const m = rest.match(/^(TC-\d+)\s*·\s*(.+)$/);
      currentCase = { id: m ? m[1] : '', title: m ? m[2].trim() : rest, fields: [] };
      if (current) current.cases.push(currentCase);
      continue;
    }
    if (!currentCase) continue;
    const m = line.match(/^- ([^:]+):\s*(.*)$/);
    if (m) { currentCase.fields.push([m[1].trim(), m[2].trim()]); continue; }
    if (line.trim() !== '') {
      const last = currentCase.fields[currentCase.fields.length - 1];
      if (last) last[1] = (last[1] + ' ' + line.trim()).trim();
      else currentCase.fields.push(['', line.trim()]);
    }
  }
  return { title, sections };
}

function loadSqlData() {
  const candidates = [process.env.BT_PHP, 'php', 'D:/xampp/php/php.exe', 'C:/xampp/php/php.exe'].filter(Boolean);
  let lastErr = null;
  for (const php of candidates) {
    try {
      const out = execFileSync(php, [path.join(__dirname, 'export_booklet_data.php')], { encoding: 'utf8' });
      return JSON.parse(out);
    } catch (e) { lastErr = e; }
  }
  throw new Error('Could not run PHP to export sql_queries.php. Set BT_PHP to your php binary.\n' + (lastErr && lastErr.message));
}

/* --------------------------------------------------------------- model */
function buildModel(md, sqlData) {
  const { sections } = parseCases(md);
  const cases = [];
  sections.forEach(sec => sec.cases.forEach(c => cases.push(c)));
  const stats = { Pass: 0, Fail: 0, Blocked: 0, 'Not Run': 0 };
  cases.forEach(c => {
    const st = (c.fields.find(f => /^status$/i.test(f[0])) || ['', 'Not Run'])[1];
    if (/^pass/i.test(st)) stats.Pass++;
    else if (/^fail/i.test(st)) stats.Fail++;
    else if (/^block/i.test(st)) stats.Blocked++;
    else stats['Not Run']++;
  });

  const toc = [];
  const add = (level, key, label) => toc.push({ level, key, label });
  add(0, 'howto', 'How to use this booklet');
  add(0, 'partA', 'Part A - Functional, authorization, security and integrity cases');
  sections.forEach(sec => {
    add(1, 'sec:' + sec.id, `${sec.id}  ·  ${sec.title}`);
    sec.cases.forEach(c => add(2, c.id, `${c.id}  ·  ${c.title}`));
  });
  add(0, 'partB', 'Part B - SQL query cards (43)');
  sqlData.library.forEach((card, i) => add(2, 'SQL-' + String(i + 1).padStart(2, '0'), `SQL-${String(i + 1).padStart(2, '0')}  ·  ${card.title}`));
  add(0, 'partC', 'Part C - Copy-ready SQL operations (12)');
  sqlData.static.forEach((ex, i) => add(2, 'OP-' + String(i + 1).padStart(2, '0'), `OP-${String(i + 1).padStart(2, '0')}  ·  ${ex[0]}`));
  add(0, 'partD', 'Part D - SQL EasyLab coverage matrix and final checklist');

  return { sections, cases, stats, toc, sqlData };
}

/* --------------------------------------------------------------- writer */
let pages, meta, ops, y, pageOf, tocIndex;

const pad2 = n => String(n).padStart(2, '0');

function newPage(header) {
  if (ops.length) pages.push(ops);
  ops = [];
  meta.push({ header });
  y = PH - M;
}
const need = h => { if (y - h < BOTTOM) newPage(meta[meta.length - 1].header); };
function ensure(h) {
  if (y - h < BOTTOM) { newPage(meta[meta.length - 1].header); return true; }
  return false;
}
function miniLabel(text, color) {
  drawTextAt(text + '  (continued)', M, y, 8.4, true, color || GRAY);
  y -= 12;
  rule(0.88, 0.5);
  y -= 4;
}
function putBlock(runs, size, lh, onBreak) {
  const lines = wrapRuns(runs, size, CW);
  if (onBreak && lines.length * lh <= PH - 2 * M && ensure(lines.length * lh)) onBreak();
  for (const line of lines) {
    need(lh);
    drawTokenLine(line, M, y, size);
    y -= lh;
  }
}

function fillRect(x, yTop, w, h, c) {
  ops.push(`q ${c[0]} ${c[1]} ${c[2]} rg ${x.toFixed(2)} ${(yTop - h).toFixed(2)} ${w.toFixed(2)} ${h.toFixed(2)} re f Q`);
}
function drawTextAt(text, x, yTop, size, bold, color) {
  const c = color || [0, 0, 0];
  ops.push(`${c[0]} ${c[1]} ${c[2]} rg BT 1 0 0 1 ${x.toFixed(2)} ${(yTop - size).toFixed(2)} Tm /${bold ? 'F2' : 'F1'} ${size} Tf (${esc(text)}) Tj ET 0 0 0 rg`);
}
function drawTextRight(text, rightX, yTop, size, bold, color) {
  drawTextAt(text, rightX - textWidth(text, size, bold), yTop, size, bold, color);
}
function drawWhite(text, x, yTop, size, bold) {
  ops.push(`1 1 1 rg BT 1 0 0 1 ${x.toFixed(2)} ${(yTop - size).toFixed(2)} Tm /${bold ? 'F2' : 'F1'} ${size} Tf (${esc(text)}) Tj ET 0 0 0 rg`);
}
function rule(color, width, dy) {
  const c = color || 0.82;
  ops.push(`q ${c} G ${(width || 0.6)} w ${M} ${(y - (dy || 0)).toFixed(2)} m ${(M + CW).toFixed(2)} ${(y - (dy || 0)).toFixed(2)} l S Q`);
}

function wrapRuns(runs, size, maxW) {
  const words = [];
  for (const r of runs) {
    const fs = r.mono ? size - 0.9 : size;
    for (const part of String(r.t).split(/(\s+)/)) {
      if (!part) continue;
      if (/^\s+$/.test(part)) { words.push({ t: ' ', mono: false, bold: false, fs }); continue; }
      let rest = part;
      while (textWidth(rest, fs, !!r.bold) > maxW && rest.length > 1) {
        let n = rest.length;
        while (n > 1 && textWidth(rest.slice(0, n), fs, !!r.bold) > maxW) n--;
        words.push({ t: rest.slice(0, n), mono: !!r.mono, bold: !!r.bold, fs, brk: true });
        rest = rest.slice(n);
      }
      if (rest) words.push({ t: rest, mono: !!r.mono, bold: !!r.bold, fs });
    }
  }
  const lines = [];
  let line = [], wpx = 0;
  for (const w of words) {
    const wW = textWidth(w.t, w.fs, w.bold);
    if (line.length && wpx + wW > maxW) { lines.push(line); line = []; wpx = 0; }
    if (w.t !== ' ' || line.length) { line.push(w); wpx += wW; }
    if (w.brk) { lines.push(line); line = []; wpx = 0; }
  }
  if (line.length) lines.push(line);
  return lines;
}
function drawTokenLine(line, x, yTop, baseSize) {
  if (!line.length) return;
  let parts = '';
  for (const w of line) {
    const f = w.mono ? 'F3' : (w.bold ? 'F2' : 'F1');
    parts += ` /${f} ${w.fs.toFixed(1)} Tf (${esc(w.t)}) Tj`;
  }
  ops.push(`0 0 0 rg BT 1 0 0 1 ${x.toFixed(2)} ${(yTop - baseSize).toFixed(2)} Tm${parts} ET`);
}
function put(runs, size, lh, opts) {
  opts = opts || {};
  const indent = opts.indent || 0;
  const lines = wrapRuns(runs, size, CW - indent);
  for (const line of lines) {
    need(lh);
    drawTokenLine(line, M + indent, y, size);
    y -= lh;
  }
}
function monoBlock(text, size, lh, onBreak) {
  size = size || 8.0; lh = lh || 10.3;
  const maxChars = Math.max(24, Math.floor((CW - 12) / (size * 0.6)));
  const brk = () => { if (ensure(lh) && onBreak) onBreak(); };
  for (const raw of String(text).replace(/\r/g, '').split('\n')) {
    const line = raw.replace(/\t/g, '    ').replace(/\s+$/, '');
    if (!line.trim()) { brk(); y -= lh * 0.5; continue; }
    let rest = line;
    while (rest.length) {
      brk();
      let chunk = rest.slice(0, maxChars);
      if (rest.length > maxChars) {
        const sp = chunk.lastIndexOf(' ');
        if (sp > maxChars * 0.55) chunk = rest.slice(0, sp);
      }
      ops.push(`0 0 0 rg BT 1 0 0 1 ${(M + 6).toFixed(2)} ${(y - size).toFixed(2)} Tm /F3 ${size} Tf (${esc(chunk)}) Tj ET`);
      y -= lh;
      rest = rest.slice(chunk.length);
      if (rest.startsWith(' ')) rest = rest.slice(1);
    }
  }
  y -= 3;
}
function recordLine() {
  need(36);
  drawTextAt('[   ] PASS        [   ] FAIL        [   ] BLOCKED        [   ] NOT RUN', M, y, 8.4, true, GRAY);
  y -= 14;
  const label = 'Actual result / evidence:';
  drawTextAt(label, M, y, 8.2, false, GRAY);
  const x1 = M + textWidth(label, 8.2, false) + 6;
  ops.push(`q 0.55 G 0.7 w ${x1.toFixed(2)} ${(y - 1.5).toFixed(2)} m ${(M + CW).toFixed(2)} ${(y - 1.5).toFixed(2)} l S Q`);
  y -= 12;
}

/* ----------------------------------------------------------- components */
function heading(text, size) {
  need((size || 16) + 14);
  drawTextAt(text, M, y, size || 16, true, GREEN);
  y -= (size || 16) + 8;
}
function partTitle(key, kicker, title, blurb) {
  newPage(kicker);
  pageOf[tocIndex[key]] = pages.length + 1;
  y = PH - M - 10;
  drawTextAt(kicker.toUpperCase(), M, y, 8.6, true, GREEN);
  y -= 18;
  put([{ t: title, bold: true }], 19, 23);
  y -= 4;
  rule(0.55, 1.0);
  y -= 16;
  if (blurb) { put([{ t: blurb }], BODY, LH); y -= 10; }
}
function sectionHeading(sec) {
  need(64);
  pageOf[tocIndex['sec:' + sec.id]] = pages.length + 1;
  y -= 6;
  fillRect(M, y - 3, 3.2, 14, GREEN);
  drawTextAt(`${sec.id}  ·  ${sec.title}`, M + 11, y, 11.4, true, GREEN);
  y -= 17;
  rule(0.85, 0.6);
  y -= 6;
}
function caseBlock(c) {
  need(120);
  pageOf[tocIndex[c.id]] = pages.length + 1;
  const h = 16;
  fillRect(M, y, CW, h, GREEN);
  drawWhite(`${c.id}  ·  ${c.title}`, M + 6, y - (h - 9.5 * 0.72) / 2, 9.5, true);
  y -= h + 8;
  recordLine();
  rule(0.9, 0.5);
  y -= 4;
  const cont = () => miniLabel(`${c.id} · ${c.title}`, GREEN);
  for (const [label, val] of c.fields) {
    if (!val.trim()) continue;
    const shown = label === 'Input/SQL' ? 'Input / SQL'
      : label === 'Actual' ? 'Actual (source)'
      : label === 'Status' ? 'Source status'
      : label;
    if (!shown) continue;
    putBlock([{ t: shown + ': ', bold: true }].concat(inlineRuns(val)), BODY, LH, cont);
  }
  y -= 6;
  rule(0.85, 0.6);
  y -= 8;
}
function ruleText(cmp) {
  if (cmp === 'rows') return 'Pass when the main query returns exactly the number of rows reported by the verification query.';
  if (String(cmp).startsWith('sum:')) return `Pass when SUM(${cmp.slice(4)}) across the main result rows equals the single value returned by the verification query.`;
  return 'The verification result is displayed next to the main result; compare the values directly before recording a result.';
}
function sqlCard(card, n) {
  need(110);
  const key = 'SQL-' + pad2(n);
  pageOf[tocIndex[key]] = pages.length + 1;
  fillRect(M, y, CW, 16, BLUE);
  drawWhite(`${key}  ·  ${card.title}`, M + 6, y - 4.3, 9.4, true);
  y -= 24;
  drawTextAt(`Topic: ${card.topic}`, M, y, 8.6, true, BLUE);
  y -= 13;
  const cont = () => miniLabel(`${key} · ${card.title}`, BLUE);
  putBlock([{ t: card.explain }], BODY, LH, cont);
  y -= 2;
  drawTextAt('Main SQL', M, y, 8.4, true, GRAY);
  y -= 12;
  monoBlock(card.sql, 8.0, 10.3, cont);
  if (ensure(34)) cont();
  drawTextAt('Independent verification SQL', M, y, 8.4, true, GRAY);
  y -= 12;
  monoBlock(card.verify, 8.0, 10.3, cont);
  if (ensure(98)) cont();
  put([{ t: 'Reconciliation: ', bold: true }, { t: ruleText(card.cmp) }], 8.9, 11.4);
  recordLine();
  y -= 4;
  rule(0.85, 0.6);
  y -= 8;
}
function opCard(label, code, n) {
  need(110);
  const key = 'OP-' + pad2(n);
  pageOf[tocIndex[key]] = pages.length + 1;
  fillRect(M, y, CW, 16, BLUE);
  drawWhite(`${key}  ·  ${label}`, M + 6, y - 4.3, 9.4, true);
  y -= 24;
  const cont = () => miniLabel(`${key} · ${label}`, BLUE);
  monoBlock(code, 7.9, 10.2, cont);
  drawTextAt('Safety: run destructive statements only in a scratch schema; never on the only copy of the project database.', M, y, 8.5, false, GRAY);
  y -= 14;
  if (ensure(60)) cont();
  recordLine();
  y -= 4;
  rule(0.85, 0.6);
  y -= 8;
}

/* --------------------------------------------------------------- tables */
function matrixTable(rows) {
  const cols = [150, 190, CW - 340];
  const head = ['Course category', 'SQL topics', 'Where BugTrail demonstrates it'];
  const drawHead = () => {
    fillRect(M, y, CW, 18, [0.90, 0.93, 0.91]);
    let x = M;
    head.forEach((t, i) => { drawTextAt(t, x + 4, y - 4, 8.4, true, GREEN); x += cols[i]; });
    y -= 18;
  };
  need(28);
  drawHead();
  rows.forEach((row, ri) => {
    const cells = row.map((c, i) => wrapRuns([{ t: c }], 8.2, cols[i] - 8));
    const lines = Math.max(...cells.map(c => c.length));
    const rowH = lines * 10.4 + 10;
    if (y - rowH < BOTTOM) { newPage('Part D · Course coverage matrix'); drawHead(); }
    if (ri % 2 === 1) fillRect(M, y, CW, rowH, [0.965, 0.972, 0.965]);
    let x = M;
    cells.forEach((cellLines, i) => {
      let ly = y - 3;
      for (const line of cellLines) { drawTokenLine(line, x + 4, ly, 8.2); ly -= 10.4; }
      x += cols[i];
    });
    y -= rowH;
    rule(0.88, 0.5, 1);
  });
  y -= 8;
}

/* ------------------------------------------------------------- document */
function build(model, pageOfPrev) {
  pages = []; meta = []; ops = []; y = PH - M; pageOf = {};
  tocIndex = {};
  model.toc.forEach((e, i) => { tocIndex[e.key] = i; });

  /* ---- cover */
  newPage('Cover');
  y = PH - 170;
  drawTextAt('BUGTRAIL  ·  TEST DOCUMENTATION', M, y, 9, true, GREEN);
  y -= 34;
  put([{ t: 'Complete Test Case Booklet', bold: true }], 28, 33);
  y -= 6;
  put([{ t: 'Functional · Authorization · Security · Database integrity · SQL EasyLab' }], 11.5, 15);
  y -= 10;
  rule(0.55, 1.2);
  y -= 18;
  drawTextAt(`Edition ${EDITION}  ·  clean-cut rebuild`, M, y, 9.5, true, GRAY);
  y -= 22;
  put([{ t: 'Rebuilt from the project sources: docs/TEST_CASES.md (73 cases), includes/sql_queries.php (43 live cards, 12 copy-ready operations, 19-row matrix), database/schema.sql and database/seed.sql. Every SQL statement is printed in full and every case has its own execution record line.' }], 9.6, 13);
  y -= 16;
  const stat = (n, text) => { put([{ t: n + '   ', bold: true }, { t: text }], 10, 15); };
  stat(String(model.sections.reduce((a, s) => a + s.cases.length, 0)), 'functional, authorization, security and integrity cases (TC-01 to TC-73)');
  stat(String(model.sqlData.library.length), 'live SQL query cards, each with its independent verification query (SQL-01 to SQL-43)');
  stat(String(model.sqlData.static.length), 'copy-ready SQL operations for DDL, DML, views, triggers, transactions and privileges (OP-01 to OP-12)');
  stat(String(model.sqlData.coverage.length), 'course coverage rows mapping every SQL EasyLab category to a BugTrail demonstration');
  y -= 8;
  fillRect(M, y, CW, 58, [0.95, 0.97, 0.96]);
  ops.push(`q 0.78 G 0.9 w ${M} ${y.toFixed(2)} m ${M} ${(y - 58).toFixed(2)} l S Q`);
  drawTextAt('Source execution status', M + 10, y - 10, 9, true, GREEN);
  drawTextAt(`Pass ${model.stats.Pass}   ·   Failed ${model.stats.Fail}   ·   Blocked ${model.stats.Blocked}   ·   Not Run ${model.stats['Not Run']}`, M + 10, y - 25, 9, false);
  drawTextAt('Statuses are carried over from the source and are not yours until you execute the case.', M + 10, y - 42, 8.4, false, GRAY);
  y -= 78;
  put([{ t: 'Important: ', bold: true }, { t: 'Do not mark a case PASS until you execute it and record your own evidence (screenshot or SQL output) with a date and time.' }], 9.2, 12);

  /* ---- how to use */
  newPage('How to use this booklet');
  pageOf[tocIndex['howto']] = pages.length + 1;
  heading('How to use this booklet', 17);
  put([{ t: 'Read each case, run it against a disposable local database, then record PASS, FAIL, BLOCKED or NOT RUN on the case\'s own line. The source status is shown for transparency and must never replace your own result.' }], BODY, LH);
  y -= 6;
  drawTextAt('Run order', M, y, 10.5, true, GREEN);
  y -= 15;
  const steps = [
    'Start Apache and MySQL in the XAMPP control panel (MariaDB 10.4+ or MySQL 8.0.16+; CHECK constraints must be enforced).',
    'Import database/schema.sql, then database/seed.sql (or run http://localhost/bugtrail/install.php once).',
    'Sign in at http://localhost/bugtrail/ with an Administrator account to reach the SQL library. Seed accounts use Demo@1234; this workspace also has email@gmail.com / 123 as an Administrator on the live local database.',
    'Run SQL steps in phpMyAdmin (database bugtrail) or on the SQL library page, which is Administrator-only.',
    'Work through Part A first, then Part B and Part C as SQL practice, then use Part D to confirm topic coverage.',
    'After destructive blocks (G and OP cards), re-run Admin > Reset demo data or re-import seed.sql so the demo stays clean.'
  ];
  steps.forEach((s, i) => {
    need(26);
    drawTextAt(String(i + 1) + '.', M, y, 9.4, true, GREEN);
    put([{ t: s }], BODY, LH, { indent: 16 });
    y -= 3;
  });
  y -= 4;
  drawTextAt('Recording every result', M, y, 10.5, true, GREEN);
  y -= 15;
  const legend = [
    ['PASS', 'Executed and the actual result matches the expected result; evidence recorded.'],
    ['FAIL', 'Executed and the actual result differs; write what happened and the error or screenshot name.'],
    ['BLOCKED', 'Could not execute because of the environment or a missing precondition; say why.'],
    ['NOT RUN', 'Not executed yet; leave the line blank and do not infer a result.']
  ];
  legend.forEach(([k, v]) => {
    need(26);
    drawTextAt('[   ] ' + k, M, y, 8.8, true, GRAY);
    put([{ t: v }], 9.0, 11.6, { indent: 78 });
    y -= 3;
  });
  y -= 4;
  drawTextAt('About this edition', M, y, 10.5, true, GREEN);
  y -= 15;
  const about = [
    'SQL is printed at full page width and wrapped; no statement is clipped or reordered.',
    'The coverage matrix uses fixed columns, so cells wrap inside their own column instead of overlapping.',
    'Cases run in ascending ID order: K (52-59), L security (60-63), M extended SQL (64-73).',
    'Each case has labelled lines and a printable PASS / FAIL / BLOCKED / NOT RUN record line.',
    'A contents page with page numbers makes the 73 cases, 43 cards and 12 operations easy to find.',
    'Version note: on MariaDB 10.4 rename a column with ALTER TABLE ... CHANGE COLUMN; RENAME COLUMN needs 10.5.2+ / MySQL 8.0.'
  ];
  about.forEach(t => {
    need(26);
    drawTextAt('·', M + 2, y, 9.4, true, GREEN);
    put([{ t }], 9.0, 11.6, { indent: 12 });
    y -= 2;
  });

  /* ---- contents */
  newPage('Contents');
  heading('Contents', 17);
  model.toc.forEach((e, i) => {
    const step = e.level === 0 ? 19 : 11.9;
    if (y - step < BOTTOM) newPage('Contents');
    if (e.level === 0 && e.key !== 'howto') y -= 5;
    const size = e.level === 0 ? 10.6 : e.level === 1 ? 9.6 : 9.0;
    const indent = e.level === 0 ? 0 : e.level === 1 ? 12 : 24;
    const bold = e.level <= 1;
    drawTextAt(e.label, M + indent, y, size, bold, e.level === 0 ? GREEN : [0, 0, 0]);
    const no = pageOfPrev[i];
    drawTextRight(no ? String(no) : '-', M + CW, y, size, false, GRAY);
    y -= step;
  });

  /* ---- Part A */
  partTitle('partA', 'Part A',
    'Functional, authorization, security and integrity cases',
    'The cases below preserve the IDs, intent, preconditions, steps and expected results from docs/TEST_CASES.md. Cases marked Pass were executed on 2026-11-02 against the live MariaDB; the rest are authored but not yet executed - record your own result on the line provided.');
  for (const sec of model.sections) {
    sectionHeading(sec);
    for (const c of sec.cases) caseBlock(c);
  }

  /* ---- Part B */
  partTitle('partB', 'Part B',
    'SQL query cards',
    'Each card uses the exact SQL stored in includes/sql_queries.php and rendered on the Administrator-only SQL library page. Run the main query, then the verification query. The app shows a green pill when they reconcile; absolute counts may change with your data, so reconciliation is the pass criterion.');
  model.sqlData.library.forEach((card, i) => sqlCard(card, i + 1));

  /* ---- Part C */
  partTitle('partC', 'Part C',
    'Copy-ready SQL operations',
    'Static DDL, DML, view, trigger, transaction and privilege examples from sql_static_examples(). They are for study and lab practice: destructive statements belong in a scratch schema, never on the only copy of the project database.');
  model.sqlData.static.forEach((ex, i) => opCard(ex[0], ex[1], i + 1));

  /* ---- Part D */
  partTitle('partD', 'Part D',
    'SQL EasyLab coverage matrix',
    'Every SQL EasyLab course category with the BugTrail feature that demonstrates it. The matrix is generated from sql_topic_coverage(), so additions to the library stay visible here.');
  matrixTable(model.sqlData.coverage);
  need(70);
  y -= 6;
  drawTextAt('Final execution checklist', M, y, 12, true, GREEN);
  y -= 18;
  const checks = [
    'Functional cases TC-01 to TC-63 executed, or explicitly marked Not Run.',
    'Extended SQL cases TC-64 to TC-73 re-checked and reconciled against their verification queries.',
    'SQL-01 to SQL-43 executed at least once; every card shows a green reconciliation pill.',
    'OP-01 to OP-12 run only in a scratch schema; all temporary objects removed afterwards.',
    'Trigger UPDATE and DELETE rejections returned SQLSTATE 45000 and left the audit history unchanged.',
    'Authorization checked with direct URLs and forged POSTs, not only by looking for hidden buttons.',
    'Integrity checks covered PK, UNIQUE, FK, CHECK, ENUM, composite same-project FKs and ROLLBACK.',
    'Evidence (screenshot or SQL output file) recorded per case with date and time; no source pass was copied.',
    'Database backed up and demo data reset to seed before the presentation.'
  ];
  checks.forEach(t => {
    need(26);
    drawTextAt('[   ]', M, y, 9.0, true);
    put([{ t }], 9.2, 11.8, { indent: 22 });
    y -= 2;
  });

  if (ops.length) pages.push(ops);

  /* ---- decorate */
  const total = pages.length;
  pages.forEach((p, i) => {
    if (i > 0) {
      const hdr = meta[i].header;
      ops = p;
      drawTextAt(hdr, M, PH - 30, 7.5, false, GRAY);
      drawTextRight('BugTrail · Complete Test Case Booklet', M + CW, PH - 30, 7.5, false, GRAY);
      p.push(`0.82 G 0.6 w ${M} ${PH - 36} m ${(M + CW).toFixed(2)} ${PH - 36} l S 0 G`);
    }
    const left = `Edition ${EDITION} · rebuilt from project sources`;
    const right = `Page ${i + 1} of ${total}`;
    p.push(`0.35 g BT /F1 7.5 Tf 1 0 0 1 ${M} ${(M - 14).toFixed(2)} Tm (${esc(left)}) Tj ET 0 g`);
    const rw = textWidth(right, 7.5, false);
    p.push(`0.35 g BT /F1 7.5 Tf 1 0 0 1 ${(M + CW - rw).toFixed(2)} ${(M - 14).toFixed(2)} Tm (${esc(right)}) Tj ET 0 g`);
    p.push(`0.82 G 0.6 w ${M} ${(M - 9).toFixed(2)} m ${(M + CW).toFixed(2)} ${(M - 9).toFixed(2)} l S 0 G`);
  });

  return { pages, pageOf };
}

/* ------------------------------------------------------------- assemble */
function writePdf(pages) {
  const objs = [];
  const add = content => { objs.push(content); return objs.length; };
  const f1 = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
  const f2 = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
  const f3 = add('<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>');
  const contentIds = pages.map(p => {
    const s = p.join('\n');
    return add(`<< /Length ${Buffer.byteLength(s, 'latin1')} >>\nstream\n${s}\nendstream`);
  });
  const pagesId = objs.length + pages.length + 1;
  const pageIds = pages.map((_, i) => add(`<< /Type /Page /Parent ${pagesId} 0 R /MediaBox [0 0 ${PW} ${PH}] /Resources << /Font << /F1 ${f1} 0 R /F2 ${f2} 0 R /F3 ${f3} 0 R >> >> /Contents ${contentIds[i]} 0 R >>`));
  add(`<< /Type /Pages /Kids [${pageIds.map(id => id + ' 0 R').join(' ')}] /Count ${pages.length} >>`);
  const catalogId = add(`<< /Type /Catalog /Pages ${pagesId} 0 R >>`);
  const infoId = add('<< /Title (BugTrail Complete Test Case Booklet) /Author (BugTrail) /Subject (Functional, authorization, security, integrity and SQL course tests) /Creator (tools/make_complete_booklet.js, dependency-free) >>');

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
}

/* ------------------------------------------------------------------ run */
const md = fs.readFileSync(SRC, 'utf8').replace(/^\uFEFF/, '');
const model = buildModel(md, loadSqlData());
const first = build(model, {});
const second = build(model, first.pageOf);
writePdf(second.pages);
console.log(`Wrote ${OUT} (${second.pages.length} pages, ${fs.statSync(OUT).size} bytes)`);
console.log(`Cases ${model.cases.length} · Pass ${model.stats.Pass} · Not Run ${model.stats['Not Run']} · Cards ${model.sqlData.library.length} · Ops ${model.sqlData.static.length} · Matrix ${model.sqlData.coverage.length}`);
