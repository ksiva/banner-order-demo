// @ts-check
// Order page behaviour: instant price, to-scale preview, file checks, then a server price check.
import { quote, fmtMoney, fmtDims, fmtSize, areaUnit } from './pricing.js';

/** @typedef {import('./pricing.js').Config & {upload:{max_mb:number,types:string[]}, quoteUrl:string}} PageConfig */

const cfgEl = document.getElementById('bc-config');
const form = /** @type {HTMLFormElement|null} */ (document.getElementById('bc-form'));
if (cfgEl && form) init(/** @type {PageConfig} */ (JSON.parse(cfgEl.textContent || '{}')), form);

/** @param {PageConfig} cfg @param {HTMLFormElement} form */
function init(cfg, form) {
  const $ = (/** @type {string} */ id) => /** @type {HTMLElement} */ (document.getElementById(id));
  /** Replays the short "value changed" pop on the price figures (CSS does nothing when motion is reduced). */
  const pop = (/** @type {string[]} */ ...ids) => {
    for (const id of ids) { const el = $(id); el.classList.remove('bc-pop'); void el.offsetWidth; el.classList.add('bc-pop'); }
  };
  const field = (/** @type {string} */ name) => /** @type {HTMLInputElement|HTMLSelectElement|null} */ (form.elements.namedItem(name));
  const val = (/** @type {string} */ name) => (field(name)?.value ?? '').trim();
  const metric = cfg.units === 'metric';
  const svg = /** @type {SVGSVGElement} */ (/** @type {unknown} */ ($('bc-svg')));
  const fileInput = /** @type {HTMLInputElement} */ ($('bc-file'));
  /** @type {string|null} */ let artUrl = null;
  /** @type {string|null} */ let fileError = null;
  /** Pixel size of an uploaded PNG/JPEG, for the print-resolution note. @type {{w:number,h:number}|null} */
  let artPx = null;
  let seq = 0;
  /** @type {number|undefined} */ let timer;

  /** Mirror of OrderInput::int: '' → 0, digits only, else NaN. */
  const toInt = (/** @type {string} */ s) => (s === '' ? 0 : /^\d{1,6}$/.test(s) ? Number(s) : NaN);

  /** @returns {{input: import('./pricing.js').Input, parse: Record<string,string>}} */
  function readForm() {
    /** @type {Record<string,string>} */ const parse = {};
    let w; let h;
    if (metric) {
      w = toInt(val('width_cm')); h = toInt(val('height_cm'));
      if (Number.isNaN(w)) parse.width = 'Width must be a whole number of cm.';
      if (Number.isNaN(h)) parse.height = 'Height must be a whole number of cm.';
    } else {
      const fi = (/** @type {string} */ d) => {
        const f = toInt(val(d + '_ft')); const i = toInt(val(d + '_in'));
        return Number.isNaN(f) || Number.isNaN(i) || i > 11 ? NaN : f * 12 + i;
      };
      w = fi('width'); h = fi('height');
      if (Number.isNaN(w)) parse.width = 'Width: whole feet, and inches from 0 to 11.';
      if (Number.isNaN(h)) parse.height = 'Height: whole feet, and inches from 0 to 11.';
    }
    /** @type {Record<string,number>} */ const options = {};
    for (const g of cfg.groups) options[String(g.id)] = Number(val(`opt[${g.id}]`));
    const qty = toInt(val('qty'));
    return {
      input: { width: Number.isNaN(w) ? -1 : w, height: Number.isNaN(h) ? -1 : h, material: Number(val('material')), options, qty: Number.isNaN(qty) ? 0 : qty },
      parse,
    };
  }

  /** @param {Record<string,string>} errors */
  function showErrors(errors) {
    for (const el of form.querySelectorAll('.bc-error')) {
      const key = el.id.replace(/^err-/, '');
      if (key === 'artwork' || key === 'job_name' || key === 'email' || key === 'form') continue;
      el.textContent = errors[key] ?? '';
      /** @type {HTMLElement} */ (el).hidden = !errors[key];
    }
    for (const [name, key] of [['width', 'width'], ['height', 'height'], ['qty', 'qty']]) {
      form.querySelectorAll(`[name^="${name}"]`).forEach((i) => i.classList.toggle('is-bad', Boolean(errors[key])));
    }
  }

  /** A small line under a group's dropdown, made on first use. */
  function slot(/** @type {number} */ gid, /** @type {string} */ kind) {
    let el = document.getElementById(`bc-${kind}-${gid}`);
    if (!el) {
      el = document.createElement('p');
      el.id = `bc-${kind}-${gid}`;
      el.className = `bc-${kind}`;
      el.setAttribute('aria-live', 'polite');
      $(`bc-opt-note-${gid}`).after(el);
    }
    return el;
  }

  /**
   * Shop rules set in the admin, said where the shopper is looking:
   * a choice limited to some materials gets a one-tap fix, and a group the shop recommends
   * for big banners (webbing) gets a note while nothing from it is chosen.
   */
  function guide(/** @type {import('./pricing.js').Input} */ input) {
    const per = metric ? 100 : 12;
    for (const g of cfg.groups) {
      const o = g.options.find((x) => x.id === input.options[String(g.id)]);
      const only = o?.only_materials ?? [];
      const fix = slot(g.id, 'fix');
      fix.replaceChildren();
      if (o && only.length && !only.includes(input.material)) {
        const open = (/** @type {import('./pricing.js').Option} */ x) => !(x.only_materials ?? []).length;
        const fallback = g.options.find((x) => x.is_default && open(x)) ?? g.options.find(open);
        for (const mid of only.slice(0, 2)) {
          const m = cfg.materials.find((z) => z.id === mid);
          if (!m) continue;
          const b = document.createElement('button');
          b.type = 'button';
          b.textContent = `Switch to ${m.name}`;
          b.addEventListener('click', () => { const s = field('material'); if (s) s.value = String(mid); update(); });
          fix.append(b);
        }
        if (fallback) {
          const b = document.createElement('button');
          b.type = 'button';
          b.textContent = `Use ${fallback.label}`;
          b.addEventListener('click', () => { /** @type {HTMLSelectElement} */ ($(`bc-opt-${g.id}`)).value = String(fallback.id); update(); });
          fix.append(b);
        }
      }
      fix.hidden = !fix.childElementCount;
      const advice = slot(g.id, 'advise');
      const limit = g.advise_area ?? 0;
      const big = limit > 0 && input.width * input.height > limit * per * per;
      advice.textContent = big && o && o.charge_type === 'free'
        ? `* ${g.name} is recommended for banners over ${limit} ${areaUnit(cfg.units)}.` : '';
      advice.hidden = !advice.textContent;
    }
  }

  // Material as picture cards. The select stays the real form field (hidden), so the order post is unchanged.
  const matSel = /** @type {HTMLSelectElement} */ ($('bc-material'));
  const cards = $('bc-cards');
  /** A swatch look from the material's name, so new materials get a sensible one without code. */
  const swatch = (/** @type {string} */ name) => (/mesh/i.test(name) ? 'mesh' : /fabric|polyester|cloth/i.test(name) ? 'fabric'
    : /block|18 ?oz|heavy/i.test(name) ? 'blockout' : 'matte');
  for (const m of cfg.materials) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'bc-card';
    b.dataset.id = String(m.id);
    b.setAttribute('role', 'radio');
    const sw = document.createElement('span'); sw.className = `bc-swatch bc-swatch--${swatch(m.name)}`;
    const nm = document.createElement('strong'); nm.textContent = m.name;
    const ds = document.createElement('small'); ds.textContent = m.description ?? '';
    const rt = document.createElement('em'); rt.textContent = `${fmtMoney(m.rate_cents, cfg.currency)}/${areaUnit(cfg.units)}`;
    b.append(sw, nm, ds, rt);
    b.addEventListener('click', () => { matSel.value = String(m.id); update(); });
    cards.append(b);
  }
  if (cfg.materials.length) { cards.hidden = false; form.classList.add('bc-has-cards'); }

  // Desktop: the "price away" total sits under the sticky preview, never over the options.
  const bar = form.querySelector('.bc-bar');
  if (bar) form.querySelector('.bc-preview')?.after(bar);

  function update() {
    const { input, parse } = readForm();
    const q = quote(cfg, input);
    const errors = { ...q.errors, ...parse };
    const ok = q.ok && Object.keys(parse).length === 0;
    showErrors(errors);
    guide(input);
    for (const c of form.querySelectorAll('.bc-chip')) {
      const on = Number(/** @type {HTMLElement} */ (c).dataset.w) === input.width && Number(/** @type {HTMLElement} */ (c).dataset.h) === input.height;
      c.classList.toggle('is-on', on);
      c.setAttribute('aria-pressed', String(on));
    }

    for (const c of cards.children) {
      const on = Number(/** @type {HTMLElement} */ (c).dataset.id) === input.material;
      c.classList.toggle('is-on', on);
      c.setAttribute('aria-checked', String(on));
      /** @type {HTMLElement} */ (c).tabIndex = on ? 0 : -1;
    }
    const mat = cfg.materials.find((m) => m.id === input.material);
    $('bc-material-note').textContent = mat?.description ?? '';
    if (input.width > 0 && input.height > 0) $('bc-dims').textContent = fmtDims(input.width, input.height, cfg.units);
    $('bc-rate').textContent = mat ? `${fmtMoney(mat.rate_cents, cfg.currency)}/${areaUnit(cfg.units)}` : '';

    const total = ok ? fmtMoney(q.total_cents, cfg.currency) : '—';
    $('bc-lineprice').textContent = total;
    $('bc-subtotal').textContent = total;
    const changed = $('bc-total').textContent !== total;
    $('bc-total').textContent = total;
    $('bc-bar-total').textContent = total;
    if (changed) pop('bc-total', 'bc-bar-total', 'bc-lineprice');
    const table = $('bc-breakdown');
    table.replaceChildren();
    if (ok) {
      // Leave out "nothing added" defaults (1 Side, No Webbing...) so the list shows only what changes the price
      // or the banner; the saved order still records every choice.
      const quiet = new Set();
      for (const g of cfg.groups) {
        const o = g.options.find((z) => z.id === input.options[String(g.id)]);
        if (o && o.is_default && o.charge_type === 'free' && o.edges === 'none') quiet.add(`${g.name}: ${o.label}`);
      }
      for (const l of q.lines) if (!quiet.has(l.label)) addRow(table, l.label, l.detail, fmtMoney(l.cents, cfg.currency));
      addRow(table, 'Per banner', '', fmtMoney(q.unit_cents, cfg.currency), 'bc-row-unit');
      if (q.qty > 1) addRow(table, `× ${q.qty} banners`, '', total, 'bc-row-total');
    }
    for (const b of form.querySelectorAll('.bc-cart')) /** @type {HTMLButtonElement} */ (b).disabled = !ok || fileError !== null;
    if (input.width > 0 && input.height > 0) {
      showPreview(input);
    } else {
      // Keep the last drawing while a size is being fixed, instead of an empty box (and stop a resize still in motion).
      cancelAnimationFrame(morph);
      $('bc-scale').textContent = 'Fix the size above to update the drawing';
    }
    artNote(input);
    serverCheck(ok, q.total_cents);
  }

  /** Print-resolution and shape note for an uploaded PNG/JPEG at the banner's real size (advice only). */
  function artNote(/** @type {import('./pricing.js').Input} */ input) {
    let note = /** @type {HTMLElement|null} */ (form.querySelector('#bc-art-note'));
    if (!note) {
      note = document.createElement('p');
      note.id = 'bc-art-note';
      note.className = 'bc-art-note';
      note.setAttribute('aria-live', 'polite');
      $('bc-drop').after(note);
    }
    if (!artPx || fileError || input.width <= 0 || input.height <= 0) { note.hidden = true; return; }
    const toIn = (/** @type {number} */ v) => (metric ? v / 2.54 : v);
    const dpi = Math.floor(Math.min(artPx.w / toIn(input.width), artPx.h / toIn(input.height)));
    // Bigger banners are seen from farther away, so they need fewer dots per inch at full size.
    const longFt = Math.max(toIn(input.width), toIn(input.height)) / 12;
    const [good, fair] = longFt <= 4 ? [100, 50] : longFt <= 10 ? [60, 30] : [40, 20];
    const parts = [];
    let level = 'ok';
    if (dpi >= good) parts.push(`Sharp: ${dpi} dpi at full size.`);
    else if (dpi >= fair) { parts.push(`${dpi} dpi at full size: fine from a few steps away; ${good} dpi or more is sharpest at this size.`); level = 'warn'; }
    else { parts.push(`Low resolution: ${dpi} dpi at full size, so it may look blurry. Aim for ${good} dpi or more at this size.`); level = 'bad'; }
    const ra = artPx.w / artPx.h; const rb = input.width / input.height;
    if (Math.abs(ra / rb - 1) > 0.1) {
      parts.push(`The artwork's shape (${artPx.w} x ${artPx.h} px) differs from the banner's, so we'll check the fit on the proof.`);
      if (level === 'ok') level = 'warn';
    }
    note.textContent = parts.join(' ');
    note.dataset.level = level;
    note.hidden = false;
  }

  /** @param {HTMLElement} table @param {string} a @param {string} b @param {string} c @param {string} [cls] */
  function addRow(table, a, b, c, cls) {
    const tr = document.createElement('tr');
    if (cls) tr.className = cls;
    const td1 = document.createElement('td');
    td1.textContent = a;
    if (b) { const s = document.createElement('small'); s.textContent = b; td1.append(document.createElement('br'), s); }
    const td2 = document.createElement('td');
    td2.className = 'num';
    td2.textContent = c;
    tr.append(td1, td2);
    table.append(tr);
  }

  /** Ask the server for the same price; it is the one the order will use. */
  function serverCheck(/** @type {boolean} */ ok, /** @type {number} */ cents) {
    const note = $('bc-check');
    window.clearTimeout(timer);
    if (!ok) { note.textContent = ''; note.className = 'bc-check'; return; }
    note.textContent = 'Checking price…';
    note.className = 'bc-check';
    const mine = ++seq;
    timer = window.setTimeout(async () => {
      const fd = new FormData(form);
      fd.delete('artwork');
      try {
        const r = await fetch(cfg.quoteUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const s = await r.json();
        if (mine !== seq) return;
        if (s.ok && s.total_cents === cents) {
          note.textContent = '✓ Price confirmed by the server';
          note.className = 'bc-check is-ok';
        } else if (s.ok) {
          // Rates changed since the page loaded: show the server's price.
          const t = fmtMoney(s.total_cents, cfg.currency);
          for (const id of ['bc-lineprice', 'bc-subtotal', 'bc-total', 'bc-bar-total']) $(id).textContent = t;
          note.textContent = 'Prices were just updated. Reload the page to see the new rates.';
          note.className = 'bc-check is-warn';
        } else {
          note.textContent = Object.values(s.errors ?? {})[0] ?? '';
          note.className = 'bc-check is-warn';
        }
      } catch {
        if (mine === seq) { note.textContent = ''; }
      }
    }, 350);
  }

  // ---- preview -----------------------------------------------------------------

  const NS = 'http://www.w3.org/2000/svg';
  /** @param {string} tag @param {Record<string,string|number>} attrs @param {Element} [parent] */
  function el(tag, attrs, parent) {
    const e = document.createElementNS(NS, tag);
    for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, String(v));
    (parent ?? svg).append(e);
    return e;
  }

  const backdrop = new URL('backdrop.jpg', import.meta.url).href;
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  /** @type {{w:number,h:number}|null} */ let shown = null; let morph = 0;
  /** A size change grows or shrinks the banner beside the person over 250 ms, instead of jumping (instant when motion is reduced). */
  function showPreview(/** @type {import('./pricing.js').Input} */ input) {
    cancelAnimationFrame(morph);
    const from = shown; shown = { w: input.width, h: input.height };
    if (!from || calm.matches || (from.w === input.width && from.h === input.height)) { drawPreview(input); return; }
    const t0 = performance.now(); const ease = (/** @type {number} */ t) => 1 - Math.pow(1 - t, 3);
    const step = (/** @type {number} */ now) => {
      const k = ease(Math.min(1, (now - t0) / 250));
      drawPreview({ ...input, width: from.w + (input.width - from.w) * k, height: from.h + (input.height - from.h) * k }, input);
      if (k < 1) morph = requestAnimationFrame(step);
    };
    drawPreview({ ...input, width: from.w, height: from.h }, input);
    morph = requestAnimationFrame(step);
  }

  /** @param {import('./pricing.js').Input|null} input @param {import('./pricing.js').Input|null} [real] the target size, for the caption */
  function drawPreview(input, real) {
    svg.replaceChildren();
    const W = 500; const H = 360; const pad = 46;
    const bg = el('linearGradient', { id: 'bc-bg', x1: 0, y1: 0, x2: 0, y2: 1 }, el('defs', {}));
    el('stop', { offset: 0, 'stop-color': '#f7f9fb' }, bg);
    el('stop', { offset: 1, 'stop-color': '#e9eef3' }, bg);
    el('rect', { x: 0, y: 0, width: W, height: H, fill: 'url(#bc-bg)' });
    if (!input || input.width <= 0 || input.height <= 0) return;
    // A 5' 9" (175 cm) person stands beside the banner, drawn to the same scale, so the size feels real.
    const ph = metric ? 175 : 69; const pw = ph * 0.3; const gap = ph * 0.22;
    const s = Math.min((W - 2 * pad) / (input.width + gap + pw), (H - 2 * pad) / Math.max(input.height, ph));
    const bw = input.width * s; const bh = input.height * s;
    const total = bw + (gap + pw) * s;
    const x = (W - total) / 2; const floor = H - pad; const y = floor - bh; // everything stands on the pavement line of the photo
    // A soft photo of a shop wall behind it (Gemini still, blurred so it never fights the scale); its pavement edge sits at
    // 88.1 % of its height, so it is placed with that edge on the floor line. Then a light veil keeps the labels readable.
    const ih = 390; const iw = ih * 1.401;
    el('image', { href: backdrop, x: (W - iw) / 2, y: floor - 0.881 * ih, width: iw, height: ih, preserveAspectRatio: 'none' });
    const veil = el('linearGradient', { id: 'bc-veil', x1: 0, y1: 0, x2: 0, y2: 1 }, el('defs', {}));
    el('stop', { offset: 0, 'stop-color': '#fff', 'stop-opacity': 0.45 }, veil);
    el('stop', { offset: 0.6, 'stop-color': '#fff', 'stop-opacity': 0.08 }, veil);
    el('stop', { offset: 1, 'stop-color': '#fff', 'stop-opacity': 0.2 }, veil);
    el('rect', { x: 0, y: 0, width: W, height: H, fill: 'url(#bc-veil)' });
    // floor line and grid ticks every foot (or 50 cm) when they are far enough apart
    
    const tick = (metric ? 50 : 12) * s;
    if (tick >= 6) for (let tx = x; tx <= x + bw + 0.5; tx += tick) el('line', { x1: tx, y1: floor + 1, x2: tx, y2: floor + 4, stroke: '#7b8794' });
    person(x + bw + gap * s, floor, ph * s);
    const mat = cfg.materials.find((m) => m.id === input.material);
    const mesh = /mesh/i.test(mat?.name ?? '');

    el('rect', { x: x + 3, y: y + 4, width: bw, height: bh, fill: 'rgba(0,0,0,.12)', rx: 2 });
    if (artUrl) {
      el('image', { href: artUrl, x, y, width: bw, height: bh, preserveAspectRatio: 'xMidYMid slice' });
    } else {
      // Sample artwork until the customer adds their own, so the drawing reads as a real printed banner.
      // Drawn as shapes, not a picture, so it fits any banner shape without cropping the words.
      const d = el('defs', {});
      const st = el('pattern', { id: 'bc-stripe', width: 14, height: 14, patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' }, d);
      el('rect', { width: 7, height: 14, fill: 'rgba(0,0,0,.12)' }, st);
      const clip = el('clipPath', { id: 'bc-art-clip' }, d); el('rect', { x, y, width: bw, height: bh }, clip);
      const g = el('g', { 'clip-path': 'url(#bc-art-clip)' });
      el('rect', { x, y, width: bw, height: bh, fill: '#1a6fb5' }, g);
      el('rect', { x, y, width: bw, height: bh, fill: 'url(#bc-stripe)' }, g);
      const fh = Math.min(bh * 0.17, bw * 0.1);
      el('rect', { x, y: y + bh - fh, width: bw, height: fh, fill: '#f8c53a' }, g);
      const txt = (/** @type {string} */ str, /** @type {number} */ cy, /** @type {number} */ size, /** @type {string} */ fill, /** @type {number} */ maxW) => {
        const t = el('text', { x: x + bw / 2, y: cy, 'text-anchor': 'middle', 'dominant-baseline': 'middle', fill, 'font-weight': 800,
          'font-family': 'Arial, Helvetica, sans-serif', 'font-size': size }, g);
        t.textContent = str;
        // Arial caps run about 0.68 em per letter; shrink to fit the width.
        const want = str.length * size * 0.68; if (want > maxW) t.setAttribute('font-size', String(size * maxW / want));
      };
      const body = bh - fh;
      txt('SPRING SALE', y + body * 0.42, body * 0.3, '#fff', bw * 0.88);
      txt('UP TO 40% OFF ALL WEEKEND', y + body * 0.74, body * 0.11, '#f8c53a', bw * 0.8);
      txt('MAIN STREET GARDEN CENTRE  ·  OPEN 8AM - 6PM', y + bh - fh / 2, fh * 0.42, '#173a66', bw * 0.86);
    }
    if (mesh) {
      const p = el('pattern', { id: 'bc-mesh', width: 6, height: 6, patternUnits: 'userSpaceOnUse' }, el('defs', {}));
      el('circle', { cx: 3, cy: 3, r: 1.1, fill: 'rgba(255,255,255,.55)' }, p);
      el('rect', { x, y, width: bw, height: bh, fill: 'url(#bc-mesh)' });
    }
    el('rect', { x, y, width: bw, height: bh, fill: 'none', stroke: '#9aa5b1', 'stroke-width': 1 });

    // Finishing, drawn where it goes on the banner.
    const inset = Math.max(3, Math.min(8, Math.min(bw, bh) * 0.04));
    let topPad = 0; let leftPad = 0;
    for (const g of cfg.groups) {
      const o = g.options.find((z) => z.id === input.options[String(g.id)]);
      if (!o || o.edges === 'none') continue;
      const edges = o.edges;
      const has = (/** @type {string} */ side) => edges === 'all' || (edges === 'top_bottom' && (side === 't' || side === 'b'))
        || (edges === 'left_right' && (side === 'l' || side === 'r')) || (edges === 'top' && side === 't');
      if (/webbing/i.test(g.name)) {
        // A strap sewn along the edge, with a D-ring at each corner it reaches.
        const b = Math.max(3, Math.min(7, Math.min(bw, bh) * 0.035));
        const strap = { fill: 'rgba(255,255,255,.78)', stroke: '#8a949e', 'stroke-width': 0.8 };
        if (has('t')) el('rect', { x, y, width: bw, height: b, ...strap });
        if (has('b')) el('rect', { x, y: y + bh - b, width: bw, height: b, ...strap });
        if (has('l')) el('rect', { x, y, width: b, height: bh, ...strap });
        if (has('r')) el('rect', { x: x + bw - b, y, width: b, height: bh, ...strap });
        const ring = (/** @type {number} */ cx, /** @type {number} */ cy) =>
          el('circle', { cx, cy, r: 4.2, fill: 'none', stroke: '#3d4752', 'stroke-width': 1.8 });
        if (has('t') || has('l')) ring(x - 2, y - 2);
        if (has('t') || has('r')) ring(x + bw + 2, y - 2);
        if (has('b') || has('l')) ring(x - 2, y + bh + 2);
        if (has('b') || has('r')) ring(x + bw + 2, y + bh + 2);
      } else if (/pocket/i.test(g.name)) {
        // A sleeve folded behind the edge, with the pole through it, drawn just outside the print.
        const d = Math.max(5, Math.min(11, Math.min(bw, bh) * 0.06));
        const over = 10;
        const sleeve = (/** @type {number} */ bx, /** @type {number} */ by, /** @type {number} */ w, /** @type {number} */ h, /** @type {boolean} */ horiz) => {
          el('rect', { x: bx, y: by, width: w, height: h, rx: Math.min(w, h) / 2, fill: '#e9edf1', stroke: '#6b7682', 'stroke-width': 1 });
          if (horiz) el('line', { x1: bx - over, y1: by + h / 2, x2: bx + w + over, y2: by + h / 2, stroke: '#3d4752', 'stroke-width': 2.4, 'stroke-linecap': 'round' });
          else el('line', { x1: bx + w / 2, y1: by - over, x2: bx + w / 2, y2: by + h + over, stroke: '#3d4752', 'stroke-width': 2.4, 'stroke-linecap': 'round' });
        };
        if (has('t')) { sleeve(x, y - d, bw, d, true); topPad = d + over / 2; }
        if (has('b')) sleeve(x, y + bh, bw, d, true);
        if (has('l')) { sleeve(x - d, y, d, bh, false); leftPad = d + over / 2; }
        if (has('r')) sleeve(x + bw, y, d, bh, false);
      } else if (o.charge_type === 'per_piece' || /grommet|eyelet/i.test(g.name)) {
        const pts = grommets(o.edges, input.width, input.height, o.spacing);
        for (const [gx, gy] of pts) {
          el('circle', { cx: x + inset + (gx / input.width) * (bw - 2 * inset), cy: y + inset + (gy / input.height) * (bh - 2 * inset), r: 3.2, fill: '#d9dde2', stroke: '#4a5560', 'stroke-width': 1.4 });
        }
      } else {
        const line = (/** @type {number} */ x1, /** @type {number} */ y1, /** @type {number} */ x2, /** @type {number} */ y2) =>
          el('line', { x1, y1, x2, y2, stroke: '#ffffff', 'stroke-width': 1.3, 'stroke-dasharray': '5 3', opacity: 0.95 });
        if (has('t')) line(x + inset, y + inset, x + bw - inset, y + inset);
        if (has('b')) line(x + inset, y + bh - inset, x + bw - inset, y + bh - inset);
        if (has('l')) line(x + inset, y + inset, x + inset, y + bh - inset);
        if (has('r')) line(x + bw - inset, y + inset, x + bw - inset, y + bh - inset);
      }
    }

    // Dimension arrows
    const dim = (/** @type {number} */ x1, /** @type {number} */ y1, /** @type {number} */ x2, /** @type {number} */ y2, /** @type {string} */ label, /** @type {boolean} */ vert) => {
      el('line', { x1, y1, x2, y2, stroke: '#7b8794', 'stroke-width': 1 });
      for (const [px, py] of [[x1, y1], [x2, y2]]) el('line', vert ? { x1: px - 4, y1: py, x2: px + 4, y2: py } : { x1: px, y1: py - 4, x2: px, y2: py + 4 }).setAttribute('stroke', '#7b8794');
      const t = el('text', vert
        ? { x: x1 - 8, y: (y1 + y2) / 2, 'text-anchor': 'middle', transform: `rotate(-90 ${x1 - 8} ${(y1 + y2) / 2})` }
        : { x: (x1 + x2) / 2, y: y1 - 7, 'text-anchor': 'middle' });
      t.setAttribute('font-size', '12'); t.setAttribute('fill', '#4a5560'); t.setAttribute('font-family', 'Roboto, Arial, sans-serif');
      t.textContent = label;
    };
    dim(x, y - 14 - topPad, x + bw, y - 14 - topPad, fmtSize((real ?? input).width, cfg.units), false);
    dim(x - 14 - leftPad, y, x - 14 - leftPad, y + bh, fmtSize((real ?? input).height, cfg.units), true);
    const cap = real ?? input; $('bc-scale').textContent = `Drawn to scale: ${fmtSize(cap.width, cfg.units)} x ${fmtSize(cap.height, cfg.units)}`;
  }

  /** A calm, faceless figure for scale: head, shoulders, body and legs, standing on the floor line. */
  function person(/** @type {number} */ px, /** @type {number} */ floor, /** @type {number} */ h) {
    const g = el('g', { fill: '#4f5d6b', opacity: 0.82 });
    const u = h / 8; // eight heads tall
    el('circle', { cx: px + 1.5 * u, cy: floor - h + 0.55 * u, r: 0.5 * u }, g);
    el('path', { d: `M${px + 0.35 * u} ${floor - h + 1.35 * u} q${1.15 * u} -0.35 ${2.3 * u} 0 l${0.2 * u} ${2.9 * u} l${-0.55 * u} 0 l0 ${3.75 * u} l${-0.7 * u} 0 l0 ${-3.1 * u} l${-0.2 * u} 0 l0 ${3.1 * u} l${-0.7 * u} 0 l0 ${-3.75 * u} l${-0.55 * u} 0 z` }, g);
    const t = el('text', { x: px + 1.5 * u, y: floor + 14, 'text-anchor': 'middle', 'font-size': 10.5, fill: '#7b8794', 'font-family': 'Roboto, Arial, sans-serif' });
    t.textContent = metric ? '175 cm' : "5' 9\"";
  }

  /** Grommet positions in base units, same counting as the price (pieceCount). */
  function grommets(/** @type {string} */ edges, /** @type {number} */ w, /** @type {number} */ h, /** @type {number} */ sp) {
    /** @type {[number, number][]} */ const pts = [];
    const corners = /** @type {[number, number][]} */ ([[0, 0], [w, 0], [0, h], [w, h]]);
    if (edges === 'corners') return corners;
    if (sp <= 0) return pts;
    const along = (/** @type {number} */ len) => Math.ceil(len / sp);
    const row = (/** @type {number} */ yy) => { const n = along(w); for (let i = 0; i <= n; i++) pts.push([(w * i) / n, yy]); };
    const col = (/** @type {number} */ xx, /** @type {boolean} */ ends) => { const n = along(h); for (let i = ends ? 0 : 1; i <= (ends ? n : n - 1); i++) pts.push([xx, (h * i) / n]); };
    if (edges === 'all') { row(0); row(h); col(0, false); col(w, false); }
    if (edges === 'top_bottom') { row(0); row(h); }
    if (edges === 'top') row(0);
    if (edges === 'left_right') { col(0, true); col(w, true); }
    return pts;
  }

  // ---- artwork file --------------------------------------------------------------

  function checkFile() {
    const f = fileInput.files?.[0];
    const msg = $('err-artwork');
    if (artUrl) { URL.revokeObjectURL(artUrl); artUrl = null; }
    artPx = null;
    fileError = null;
    if (!f) { $('bc-file-name').textContent = 'Choose a file or drop it here'; msg.hidden = true; update(); return; }
    const ext = (f.name.split('.').pop() ?? '').toLowerCase();
    if (!cfg.upload.types.includes(ext)) {
      fileError = `That file type is not accepted. Allowed: ${cfg.upload.types.join(', ').toUpperCase()}.`;
    } else if (f.size > cfg.upload.max_mb * 1048576) {
      fileError = `The file is ${(f.size / 1048576).toFixed(1)} MB; the limit is ${cfg.upload.max_mb} MB.`;
    } else if (f.size === 0) {
      fileError = 'The file is empty.';
    }
    $('bc-file-name').textContent = f.name + ' · ' + (f.size / 1048576).toFixed(1) + ' MB';
    $('bc-drop').classList.toggle('is-bad', fileError !== null);
    $('bc-drop').classList.toggle('is-ok', fileError === null);
    msg.textContent = fileError ?? '';
    msg.hidden = fileError === null;
    if (!fileError && /^image\/(png|jpeg)$/.test(f.type)) {
      artUrl = URL.createObjectURL(f);
      const url = artUrl;
      const img = new Image();
      img.onload = () => { if (artUrl === url) { artPx = { w: img.naturalWidth, h: img.naturalHeight }; update(); } };
      img.src = url;
    }
    update();
  }

  // ---- events ----------------------------------------------------------------------

  form.addEventListener('input', (e) => { if (e.target !== fileInput) update(); });
  form.addEventListener('change', (e) => { if (e.target === fileInput) checkFile(); });
  for (const b of form.querySelectorAll('[data-step]')) {
    b.addEventListener('click', () => {
      const q = /** @type {HTMLInputElement} */ (field('qty'));
      const n = (parseInt(q.value, 10) || 1) + Number(/** @type {HTMLElement} */ (b).dataset.step);
      q.value = String(Math.min(999, Math.max(1, n)));
      update();
    });
  }
  // Popular sizes: one tap fills width and height.
  for (const c of form.querySelectorAll('.bc-chip')) {
    c.addEventListener('click', () => {
      const w = Number(/** @type {HTMLElement} */ (c).dataset.w); const h = Number(/** @type {HTMLElement} */ (c).dataset.h);
      const set = (/** @type {string} */ n, /** @type {number} */ v) => { /** @type {HTMLInputElement} */ (field(n)).value = String(v); };
      if (metric) { set('width_cm', w); set('height_cm', h); } else {
        set('width_ft', Math.floor(w / 12)); set('width_in', w % 12); set('height_ft', Math.floor(h / 12)); set('height_in', h % 12);
      }
      update();
    });
  }
  const drop = $('bc-drop');
  drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('is-over'); });
  drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
  drop.addEventListener('drop', (e) => {
    e.preventDefault(); drop.classList.remove('is-over');
    if (e.dataTransfer?.files.length) { fileInput.files = e.dataTransfer.files; checkFile(); }
  });
  form.addEventListener('submit', (e) => {
    const job = /** @type {HTMLInputElement} */ (field('job_name'));
    const jobErr = $('err-job_name');
    const artErr = $('err-artwork');
    let bad = false;
    if (!job.value.trim()) { jobErr.textContent = 'Please give the job a name or PO number.'; jobErr.hidden = false; job.classList.add('is-bad'); bad = true; }
    else { jobErr.hidden = true; job.classList.remove('is-bad'); }
    if (!fileInput.files?.length && !val('artwork_notes')) { artErr.textContent = 'Please upload your artwork, or write guidelines for it.'; artErr.hidden = false; bad = true; }
    if (bad || fileError) { e.preventDefault(); (bad ? job : fileInput).focus(); }
  });

  // Desktop: a small total card floats in the corner while the price box is scrolled out of view.
  const priceBox = document.querySelector('.bc-total');
  const root = $('bc');
  if (priceBox && root && 'IntersectionObserver' in window) {
    new IntersectionObserver(([entry]) => root.classList.toggle('bc-price-away', !entry.isIntersecting))
      .observe(priceBox);
  }

  update();
}
