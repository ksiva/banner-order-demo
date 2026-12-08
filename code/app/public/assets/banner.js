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

  const backdrop = 'data:image/jpeg;base64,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DAPPOENMNHDFLBNKiu85+w17+nlvy8zlsglGTcWtgigHLhGjHFGtjw0zcDqV9iqmgjuNNYe4Ermv25d15TQIFRQTJEKLNHKBOJByWat95bu73zzxgkrwwputlqiqNPGtlJmvoLCBPKR/8w16PQV2wukr837rp8e/WJg42xdWzpNKBHIJNDCJJHAFNAJxjnm534684wx+y2/49+oq5zlqIYFSmmvqDBMFIFLslnZNexunsnpmjwiTIYHaJYwVzzJLAJGONCNDMKCLEJMMBPNxqq37/wDKLdut3YoJ9NMfMdNMogfJvPJpbhgTDzDgb5iVSJpbqbIrb74ZLMByqPUYBJBihQ5SQTwjBDAZDSRjzD6r6Y8ssbYqahfyTyIwPO/O+vca4DM//wBfKo4g8UIcSqSVsaqOOamuO6yP617bg/8AufbmjMugJIFFc41okGDEHDKAMLNG/X2npIILAELKBCay72349tqhkUPMvshNBpJLJsjzDRgpiglt52tgvLT768p9bvYTfg5sHP7a0/10kKODHGMPINMzJDMAOPJDDDACKZ1EsF91p19qiAIDEhkkPFJGI1y5Wlhrm313nphs/AwvuTAo1QFdXw3d2Yz662/PPLDAPMMMCGHKKKIo/wANm3HCTwTixT+M/wDjHCGANnjKg88ck4U7vEcyOWmSOOaCuP8AA0Vo712V4QPAU6yyQwwy8xZfhCOEKlACPLOYZ61/cZ88SYWGDFGKqrvrw27gv9x+ygACKIDK6nVELstgrunlvmWA8sWs3QHt90zdMogz120b3/wV1FiDKDJGJaW76/YYZ39e58a5YAKHgFnj90/rheylhNOFAPLx5gIfXosooomgupdkPuB0mYWgD14nRYVBAki4V59x6z9UX/y07+6UVa1dA8TxT+605tKOBEF150t7oBHisKLCFywlPBUZlnrhiqo+kSwlfXQ1ylG5OQ1XUBad961pS1+z06x/4/xmksE02jul9QS42T4z+pELLOS4rq4nopJoBDIl2+uCOWTMpiplPmrPoYenQxD8cp8FVM0HIACONpm3mtsjorQQKIiHBKkmnw1jhEor06afTwANKP55PUuipFkENvjlCJGIdUlo4PppujN4rvcJgcEhhCdpttfmaJHHGKFp8kBLo63/AMvJdNSK+/P8N9dZ5OcP1vFCDhP+HV8IA97D6YbkUCxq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';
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
