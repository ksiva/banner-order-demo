// @ts-check
// Admin price tester: prices a test banner with the values typed on this page, before they are saved.
// Uses the same engine as the order page (pricing.js), so what it shows is what shoppers will be charged.
import { quote, fmtMoney } from './pricing.js';

const box = document.getElementById('ad-tester');
const saved = JSON.parse(document.getElementById('ad-tester-config')?.textContent ?? '{}');
if (box && saved.units) start();

function start() {
  const $ = (/** @type {string} */ id) => /** @type {any} */ (document.getElementById(id));
  const metric = saved.units === 'metric';
  const notes = $('adt-notes');

  /** Mirror of Admin::cents: "1.25", "$1,250.50" → cents; null when it is not a money amount. Whole cents, no floats. */
  const cents = (/** @type {string} */ s) => {
    const t = (s ?? '').trim().replace(/[, ]/g, '').replace(/^[$€£₹]+/, '');
    const m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(t);
    return m ? Number(m[1]) * 100 + Number((m[2] ?? '0').padEnd(2, '0')) : null;
  };
  const val = (/** @type {Element} */ root, /** @type {string} */ name) => /** @type {HTMLInputElement|null} */ (root.querySelector(`[name="${name}"]`));

  /** Materials and groups as typed on this page; whatever this page does not edit comes from the saved settings. */
  function liveConfig() {
    const problems = [];
    let materials = saved.materials;
    const rows = [...document.querySelectorAll('input[name^="m["][name$="][rate]"]')];
    if (rows.length) {
      materials = [];
      for (const r of rows) {
        const id = Number(/m\[(\d+)\]/.exec(r.getAttribute('name') ?? '')?.[1]);
        const form = r.closest('form');
        if (!form || !val(form, `m[${id}][active]`)?.checked || val(form, `m[${id}][delete]`)?.checked) continue;
        const name = val(form, `m[${id}][name]`)?.value.trim() || 'Material ' + id;
        const c = cents(/** @type {HTMLInputElement} */ (r).value);
        if (c === null) { problems.push(`${name}: the price is not a number`); continue; }
        materials.push({ id, name, description: '', rate_cents: c });
      }
      const newName = val(document, 'new[name]')?.value.trim() ?? '';
      if (newName !== '') { // a material not saved yet
        const c = cents(val(document, 'new[rate]')?.value || '0');
        if (c === null) problems.push(`${newName}: the price is not a number`);
        else materials.push({ id: -1, name: newName, description: '', rate_cents: c });
      }
    }
    let groups = saved.groups;
    const forms = [...document.querySelectorAll('form[id^="g"]')].filter((f) => val(f, 'gid'));
    if (forms.length) {
      groups = [];
      for (const f of forms) {
        if (!val(f, 'g[active]')?.checked) continue;
        const gid = Number(val(f, 'gid')?.value);
        const gname = val(f, 'g[name]')?.value.trim() || 'Group ' + gid;
        const def = Number(/** @type {HTMLInputElement|null} */ (f.querySelector('[name="default"]:checked'))?.value ?? 0);
        const options = [];
        for (const lab of f.querySelectorAll('input[name^="o["][name$="][label]"]')) {
          const oid = Number(/o\[(\d+)\]/.exec(lab.getAttribute('name') ?? '')?.[1]);
          if (!val(f, `o[${oid}][active]`)?.checked || val(f, `o[${oid}][delete]`)?.checked) continue;
          const o = readOption(f, `o[${oid}]`, oid, gname, problems);
          if (o) options.push({ ...o, is_default: oid === def });
        }
        if ((val(f, 'new[label]')?.value.trim() ?? '') !== '' && val(f, 'new[active]')?.checked) {
          const o = readOption(f, 'new', -gid, gname, problems); // a choice not saved yet
          if (o) options.push({ ...o, is_default: false });
        }
        // Like Store::config(): a limit keeps only active materials, and a choice limited to none of them is not offered.
        const activeIds = new Set(materials.map((m) => m.id));
        const offered = options.flatMap((o) => {
          const only = (o.only_materials ?? []).filter((i) => activeIds.has(i));
          return (o.only_materials ?? []).length && !only.length ? [] : [{ ...o, only_materials: only }];
        });
        if (offered.length) groups.push({ id: gid, name: gname, help: '', options: offered });
      }
    }
    return { cfg: { ...saved, materials, groups }, problems };
  }

  /** @param {Element} f @param {string} p @param {number} id @param {string} gname @param {string[]} problems */
  function readOption(f, p, id, gname, problems) {
    const label = val(f, `${p}[label]`)?.value.trim() ?? '';
    const amount = cents(val(f, `${p}[amount]`)?.value || '0');
    if (amount === null) { problems.push(`${gname} / ${label}: the amount is not a number`); return null; }
    const spacing = Number.parseInt(val(f, `${p}[spacing]`)?.value || '0', 10) || 0;
    const only = [...f.querySelectorAll(`input[name="${p}[only][]"]:checked`)].map((c) => Number(/** @type {HTMLInputElement} */ (c).value));
    return { id, label, charge_type: val(f, `${p}[type]`)?.value ?? 'free', amount_cents: amount, edges: val(f, `${p}[edges]`)?.value ?? 'none', spacing, only_materials: only };
  }

  /** Keep a select's choices in step with the config, keeping the shopper's pick when it still exists. */
  function fill(/** @type {HTMLSelectElement} */ sel, /** @type {{id:number,label:string}[]} */ items, /** @type {number|null} */ fallback) {
    const keep = Number(sel.value);
    sel.replaceChildren(...items.map((i) => new Option(i.label, String(i.id))));
    const pick = items.some((i) => i.id === keep) ? keep : fallback ?? items[0]?.id;
    if (pick !== undefined) sel.value = String(pick);
  }

  /** Mirror of the order page (banner.js toInt): '' → 0, digits only, else NaN. */
  const toInt = (/** @type {string} */ s) => (s.trim() === '' ? 0 : /^\d{1,6}$/.test(s.trim()) ? Number(s.trim()) : NaN);
  /** Total inches (or cm); NaN for anything the order page would refuse, such as 12 in or 20.5 ft. */
  const size = (/** @type {string} */ a, /** @type {string} */ b) => {
    const big = toInt($(a).value);
    if (metric) return big;
    const inch = toInt($(b).value);
    return Number.isNaN(big) || Number.isNaN(inch) || inch > 11 ? NaN : big * 12 + inch;
  };

  function update() {
    const { cfg, problems } = liveConfig();
    fill($('adt-material'), cfg.materials.map((/** @type {any} */ m) => ({ id: m.id, label: m.name })), null);
    const wrap = $('adt-groups');
    const have = new Map([...wrap.querySelectorAll('select')].map((s) => [Number(s.dataset.gid), s]));
    const sels = cfg.groups.map((/** @type {any} */ g) => {
      let s = have.get(g.id);
      if (!s) {
        s = document.createElement('select');
        s.dataset.gid = String(g.id);
      }
      s.setAttribute('aria-label', g.name);
      fill(s, g.options, g.options.find((/** @type {any} */ o) => o.is_default)?.id ?? null);
      const lab = document.createElement('label');
      lab.append(g.name, s);
      return lab;
    });
    wrap.replaceChildren(...sels);

    /** @type {Record<string,number>} */
    const options = {};
    for (const s of wrap.querySelectorAll('select')) options[s.dataset.gid] = Number(s.value);
    const width = size('adt-w', 'adt-wi');
    const height = size('adt-h', 'adt-hi');
    const qty = toInt($('adt-qty').value || '1');
    const body = $('adt-lines');
    const bad = Number.isNaN(width) ? (metric ? 'Width must be a whole number of cm.' : 'Width: whole feet, and inches 0 to 11.')
      : Number.isNaN(height) ? (metric ? 'Height must be a whole number of cm.' : 'Height: whole feet, and inches 0 to 11.')
      : Number.isNaN(qty) || qty < 1 ? 'Qty must be a whole number, 1 or more.' : null;
    const q = bad ? null : quote(cfg, { width, height, material: Number($('adt-material').value), options, qty });
    if (!q) {
      body.replaceChildren(row(bad ?? '', '', ''));
      $('adt-total').textContent = '—';
    } else if (!q.ok) {
      body.replaceChildren(row(Object.values(q.errors)[0] ?? 'Check the test size.', '', ''));
      $('adt-total').textContent = '—';
    } else {
      body.replaceChildren(...q.lines.map((l) => row(l.label, l.detail, fmtMoney(l.cents, cfg.currency))));
      $('adt-total').textContent = fmtMoney(q.total_cents, cfg.currency) + (q.qty > 1 ? ` (${q.qty} x ${fmtMoney(q.unit_cents, cfg.currency)})` : '');
    }
    notes.textContent = problems.join(' · ');
    box?.classList.toggle('is-changed', isDirty());
  }

  function row(/** @type {string} */ a, /** @type {string} */ b, /** @type {string} */ c) {
    const tr = document.createElement('tr');
    const td1 = document.createElement('td');
    td1.textContent = a;
    if (b) { const s = document.createElement('small'); s.textContent = ' ' + b; td1.append(s); }
    const td2 = document.createElement('td');
    td2.textContent = c;
    tr.append(td1, td2);
    return tr;
  }

  /** True once anything on the page differs from what was loaded (the tester then says it is using unsaved values). */
  const initial = snapshot();
  function snapshot() {
    return [...document.querySelectorAll('main form input, main form select')]
      .filter((e) => !(/** @type {HTMLElement} */ (e).closest('#ad-tester')))
      .map((e) => (/** @type {HTMLInputElement} */ (e).type === 'checkbox' || /** @type {HTMLInputElement} */ (e).type === 'radio' ? String(/** @type {HTMLInputElement} */ (e).checked) : /** @type {HTMLInputElement} */ (e).value)).join('\u0001');
  }
  const isDirty = () => snapshot() !== initial;

  document.addEventListener('input', update);
  document.addEventListener('change', update);
  update();
}
