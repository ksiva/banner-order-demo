// @ts-check
// The price engine for the browser. A line-for-line mirror of src/Pricing.php and src/Format.php:
// integer cents, whole inches or centimetres. tests/run.php checks both give the same cents.

/** @typedef {{id:number,label:string,charge_type:string,amount_cents:number,edges:string,spacing:number,is_default:boolean,only_materials?:number[]}} Option */
/** @typedef {{id:number,name:string,help:string,advise_area?:number,options:Option[]}} Group */
/** @typedef {{id:number,name:string,description:string,rate_cents:number}} Material */
/** @typedef {{units:string,currency:string,limits:{min_w:number,max_w:number,min_h:number,max_h:number},min_price_cents:number,materials:Material[],groups:Group[]}} Config */
/** @typedef {{width:number,height:number,material:number,options:Record<string,number>,qty:number}} Input */
/** @typedef {{label:string,detail:string,cents:number}} Line */
/** @typedef {{ok:boolean,errors:Record<string,string>,lines:Line[],area:number,unit_cents:number,total_cents:number,qty:number}} Quote */

/** @param {string} units */
export const perUnit = (units) => (units === 'metric' ? 100 : 12);

/** a / b rounded half up, a >= 0, b > 0 (exact for the sizes and rates used here). */
export const divRound = (/** @type {number} */ a, /** @type {number} */ b) => Math.floor((2 * a + b) / (2 * b));

/** @param {string} edges @param {number} w @param {number} h */
export function edgeLength(edges, w, h) {
  switch (edges) {
    case 'all': return 2 * w + 2 * h;
    case 'top_bottom': return 2 * w;
    case 'left_right': return 2 * h;
    case 'top': return w;
    default: return 0;
  }
}

/** @param {string} edges @param {number} w @param {number} h @param {number} spacing */
export function pieceCount(edges, w, h, spacing) {
  if (edges === 'corners') return 4;
  if (spacing <= 0) return 0;
  const along = (/** @type {number} */ len) => Math.floor((len + spacing - 1) / spacing);
  switch (edges) {
    case 'all': return 2 * along(w) + 2 * along(h);
    case 'top_bottom': return 2 * (along(w) + 1);
    case 'left_right': return 2 * (along(h) + 1);
    case 'top': return along(w) + 1;
    default: return 0;
  }
}

/** @param {number} cents @param {string} symbol */
export function fmtMoney(cents, symbol = '$') {
  const sign = cents < 0 ? '-' : '';
  const c = Math.abs(cents);
  const whole = Math.floor(c / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return sign + symbol + whole + '.' + String(c % 100).padStart(2, '0');
}

/** @param {number} h hundredths */
export function fmtHundredths(h) {
  const s = Math.floor(h / 100) + '.' + String(h % 100).padStart(2, '0');
  return s.replace(/0+$/, '').replace(/\.$/, '');
}

export const areaUnit = (/** @type {string} */ u) => (u === 'metric' ? 'm²' : 'ft²');
export const lengthUnit = (/** @type {string} */ u) => (u === 'metric' ? 'm' : 'ft');
export const fmtArea = (/** @type {number} */ a, /** @type {string} */ u) => fmtHundredths(divRound(a * 100, u === 'metric' ? 10000 : 144)) + ' ' + areaUnit(u);
export const fmtLength = (/** @type {number} */ l, /** @type {string} */ u) => fmtHundredths(divRound(l * 100, u === 'metric' ? 100 : 12)) + ' ' + lengthUnit(u);
export const fmtSize = (/** @type {number} */ v, /** @type {string} */ u) => (u === 'metric' ? v + ' cm' : Math.floor(v / 12) + "' " + (v % 12) + '"');
export const fmtDims = (/** @type {number} */ w, /** @type {number} */ h, /** @type {string} */ u) =>
  (u === 'metric' ? `${w} x ${h} cm = ` : `${w}" x ${h}" = `) + fmtArea(w * h, u);

/** Mirror of Pricing::materialNames: "A", or "A, B or C". @param {Config} cfg @param {number[]} ids */
export function materialNames(cfg, ids) {
  const names = cfg.materials.filter((m) => ids.includes(m.id)).map((m) => m.name);
  const last = names.pop();
  return names.length ? `${names.join(', ')} or ${last}` : String(last);
}

/**
 * @param {Config} cfg
 * @param {Input} input
 * @returns {Quote}
 */
export function quote(cfg, input) {
  /** @type {Record<string,string>} */
  const errors = {};
  const units = cfg.units;
  const per = perUnit(units);
  const lim = cfg.limits;
  const { width: w, height: h, qty } = input;

  if (!Number.isInteger(w) || w < lim.min_w || w > lim.max_w) {
    errors.width = `Width must be between ${fmtSize(lim.min_w, units)} and ${fmtSize(lim.max_w, units)}.`;
  }
  if (!Number.isInteger(h) || h < lim.min_h || h > lim.max_h) {
    errors.height = `Height must be between ${fmtSize(lim.min_h, units)} and ${fmtSize(lim.max_h, units)}.`;
  }
  if (!Number.isInteger(qty) || qty < 1 || qty > 999) errors.qty = 'Quantity must be 1 to 999.';

  const material = cfg.materials.find((m) => m.id === input.material) ?? null;
  if (!material) errors.material = 'Please choose a material.';

  /** @type {[Group, Option][]} */
  const chosen = [];
  for (const g of cfg.groups) {
    const o = g.options.find((x) => x.id === input.options[String(g.id)]);
    if (!o) { errors['group_' + g.id] = 'Please choose ' + g.name.toLowerCase() + '.'; continue; }
    const only = o.only_materials ?? [];
    if (material && only.length && !only.includes(material.id)) {
      errors['group_' + g.id] = `${o.label} is available on ${materialNames(cfg, only)} only.`;
      continue;
    }
    chosen.push([g, o]);
  }

  if (Object.keys(errors).length || !material) {
    return { ok: false, errors, lines: [], area: 0, unit_cents: 0, total_cents: 0, qty: Number.isInteger(qty) ? qty : 1 };
  }

  const area = w * h;
  const areaDiv = per * per;
  /** @type {Line[]} */
  const lines = [{
    label: material.name,
    detail: `${fmtArea(area, units)} × ${fmtMoney(material.rate_cents, cfg.currency)}/${areaUnit(units)}`,
    cents: divRound(material.rate_cents * area, areaDiv),
  }];

  for (const [g, o] of chosen) {
    const amt = o.amount_cents;
    const money = fmtMoney(amt, cfg.currency);
    let cents = 0;
    let detail = 'included';
    if (o.charge_type === 'flat') {
      cents = amt; detail = 'per banner';
    } else if (o.charge_type === 'per_length') {
      const len = edgeLength(o.edges, w, h);
      cents = divRound(amt * len, per);
      detail = `${fmtLength(len, units)} × ${money}/${lengthUnit(units)}`;
    } else if (o.charge_type === 'per_piece') {
      const n = pieceCount(o.edges, w, h, o.spacing);
      cents = amt * n; detail = `${n} × ${money}`;
    } else if (o.charge_type === 'per_area') {
      cents = divRound(amt * area, areaDiv);
      detail = `${fmtArea(area, units)} × ${money}/${areaUnit(units)}`;
    }
    lines.push({ label: `${g.name}: ${o.label}`, detail, cents });
  }

  let unit = lines.reduce((s, l) => s + l.cents, 0);
  if (unit < cfg.min_price_cents) {
    lines.push({ label: 'Minimum price top-up', detail: `minimum ${fmtMoney(cfg.min_price_cents, cfg.currency)} per banner`, cents: cfg.min_price_cents - unit });
    unit = cfg.min_price_cents;
  }
  return { ok: true, errors: {}, lines, area, unit_cents: unit, total_cents: unit * qty, qty };
}
