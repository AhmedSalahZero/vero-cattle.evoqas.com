// Builds var.json: the Variance page of V8 (plan beside actual, by month, year to date, accumulated variance, head / weight / price effects,
// the typed actual figures, the sample actuals) for hand-made data, by running the prototype's OWN variance code.
// Usage: node make_var_golden.cjs <V8 html> <output folder>   (needs engine.json from make_golden.cjs)
const fs = require('fs'), vm = require('vm'), path = require('path');
const [, , htmlPath, outDir] = process.argv;
const L = fs.readFileSync(htmlPath, 'utf8').split('\n');
const rng = (a, b) => L.slice(a - 1, b).join('\n');
const code = [
  rng(843, 852), rng(916, 923), rng(1445, 1445), rng(1529, 1545), rng(1629, 1631), rng(1941, 1962 + 12), rng(2008, 2017),
  rng(2676, 2872),
  rng(3082, 3324),          // finance constants, defaults, loans, payment terms, finRun
  rng(1421, 1443), rng(1465, 1489),   // statement form helpers (SF, sfSections, sfCalc)
  rng(3708, 3981),          // Variance: data, build, rows, price/volume, income statement grid, notes
  rng(3982, 3983),          // a2In (not called)
  rng(4013, 4022), rng(4049, 4058),          // varA2Apply, varSample
].join('\n')
  // ONE deliberate correction of V8: the planned average weight and price (used when nothing was planned to sell) were always 0,
  // because the sum call passed no month index. Here the plan total is summed with the index, as the comment of the function intends.
  .replace('tk = sum(V.ms, (_, i) => (pl.sold[i] || 0) * (pl.saleW[i] || 0))', 'tk = V.ms.reduce((s, _, i) => s + (pl.sold[i] || 0) * (pl.saleW[i] || 0), 0)');
if (!code.includes('V.ms.reduce((s, _, i)')) throw new Error('the price/volume line was not found');
const pre = `
const App = { D: { sales: [], purchases: [], mortality: [], expenses: [], statements: [] }, sub: {}, asOf: null, dataFrom: null, plan: null, fin: null, src: {} };
const store = { get: () => null, set: () => {} };
function setPreset() {}
function ensureDerived() {}
const planFeedEnsure0 = 0;
`;
const post = `globalThis.__api = { App, planRun, planMonths, planFillMonths, finRun, newFinBase, capDefaults, obState, varBuild, varIsData, varPvm, varRow, ytdIdx, varDefaultMonth, varSample, varData,
  VAR_LINES, VAR_KEYS, a2IsAct, a2HerdAct, a2Types, a2Exp, a2Defs, a2Fallback, a2get, enrichSales, timeKeys, SCEN_KEYS };`;
const ctx = { console, Date, Math, JSON, Intl, Number, String, Array, Object, Set, Map, isFinite, parseFloat, RegExp, globalThis: null };
ctx.globalThis = ctx; vm.createContext(ctx);
vm.runInContext(pre + code + post, ctx);
const api = ctx.__api;
const cases = JSON.parse(fs.readFileSync(path.join(outDir, 'engine.json'), 'utf8'));
const clone = o => JSON.parse(JSON.stringify(o));
const fresh = () => ({ month: null, over: {}, notes: {}, sample: false, a2: {}, open: {}, view: 'month', entry: null, ln: {}, nl: {} });
const nz = v => (typeof v === 'number' && isFinite(v) ? v : (v === null || v === undefined ? null : (typeof v === 'boolean' ? v : null)));
const arr = a => a.map(v => (typeof v === 'number' && isFinite(v) ? v : null));

/* the company data, in the shape the database holds it; turned into V8's own shape here */
function loadData(D) {
  const A = api.App;
  A.D.sales = (D.sales || []).map(r => ({ sd: r.sd, pd: r.pd, type: r.type, pw: r.pw, sw: r.sw, days: r.days, sp: r.sp, pp: r.pp, med: 0, feed: 0, cust: '' }));
  A.D.sales.forEach(api.enrichSales);
  A.D.purchases = (D.purchases || []).map(r => { const o = { date: r.date, type: r.type, head: r.head, weight: r.weight, price: r.price }; api.timeKeys(o, r.date); return o; });
  A.D.mortality = (D.mortality || []).map(r => ({ ym: r.ym, type: r.type, count: r.count }));
  A.D.expenses = (D.expenses || []).map(r => { const o = { date: r.date, etype: r.etype, cat: r.cat, name: r.name, amount: r.amount }; api.timeKeys(o, r.date); return o; });
  const by = new Map(); const months = new Set();
  (D.stmt || []).forEach(r => { const k = r.statement + '|' + r.section + '|' + r.line; if (!by.has(k)) by.set(k, { stmt: r.statement, section: r.section, line: r.line, vals: {} }); by.get(k).vals[r.month] = (by.get(k).vals[r.month] || 0) + r.amount; months.add(r.month); });
  A.stmtForm = [...by.values()]; A.stmtMonths = [...months].sort();
}

const out = [];
const packRow = r => r ? { a: nz(r.a), p: nz(r.p), n: r.n, v: nz(r.v), pct: nz(r.pct), eff: r.eff } : null;
const packGrid = list => list.map(r => ({ id: r.id, parent: r.parent || null, lvl: r.lvl, good: r.good, tot: r.tot || 0, grp: r.grp ? 1 : 0, noacc: r.noacc ? 1 : 0, d: r.d, empty: r.empty ? 1 : 0, label: r.label, plan: arr(r.plan), act: arr(r.act), v: arr(r.v), acc: arr(r.acc) }));
const run = (name, P0, F0, data, varDoc, opt) => {
  opt = opt || {};
  const P = clone(P0); api.planFillMonths(P); api.App.plan = P;
  const F = clone(F0); api.obState(F); F.exp.forEach(e => { e.n = e.n || 1; e.terms = e.terms || 'monthly'; e.custom = e.custom && e.custom.length ? e.custom : [{ p: 1, d: 30 }]; }); api.App.fin = F;
  loadData(data); api.App.var = Object.assign(fresh(), clone(varDoc || {}));
  if (opt.sample) api.varSample(P);
  const sampleOver = opt.sample ? clone(api.App.var.over) : null, sampleMonth = opt.sample ? api.App.var.month : null;
  const V = api.varBuild(P), ms = V.ms, IS = api.varIsData(V, P), mi = ms.indexOf(api.varDefaultMonth(V)), ytd = api.ytdIdx(V, mi);
  const rows = api.VAR_LINES.map(l => ({ k: l.k, m: packRow(api.varRow(V, l, [mi])), y: packRow(api.varRow(V, l, ytd)) }));
  const get = id => IS.rows.find(r => r.id === id), ax = ms.map((m, i) => i).filter(i => IS.isA[i]);
  const tops = {}; ['rev', 'cos', 'ebitda', 'ni'].forEach(id => { const r = get(id); if (!ax.length) { tops[id] = null; return; } const a = ax.reduce((s, i) => s + (r.act[i] || 0), 0), p = ax.reduce((s, i) => s + (r.plan[i] || 0), 0), v = a - p; tops[id] = { a, p, v, pct: p ? v / Math.abs(p) * 100 : null, eff: Math.abs(v) < 1e-9 ? 0 : (v * r.good > 0 ? 1 : -1) }; });
  const entry = ms.includes(api.App.var.entry) ? api.App.var.entry : (ms.find(m => api.a2IsAct(m) || api.a2HerdAct(m)) || ms[0]);
  const defs = api.a2Defs(P), fb = {}; defs.filter(d => d.path[0] === 'h').forEach(d => { fb[JSON.stringify(d.path)] = nz(api.a2Fallback(d.path, ms[opt.fbMonth || 0])); });
  const pk = o => { const r = {}; api.VAR_KEYS.forEach(k => { r[k] = arr(o[k]); }); return r; };
  out.push({
    name, plan: P, fin: F, data, var: varDoc || {}, sample: opt.sample ? { over: sampleOver, month: sampleMonth } : null, fbMonth: ms[opt.fbMonth || 0],
    x: {
      ms, mi, ytd, any: V.any, isA: IS.isA, hA: IS.hA,
      planK: Object.assign(pk(V.plan), { kgBought: arr(V.plan.kgBought), avgHerd: arr(V.plan.avgHerd) }), actK: pk(V.act), kgBoughtA: arr(V.kgBoughtA),
      D: Object.assign(pk(V.data), { kgBought: arr(V.data.kgBought), revSales: arr(V.data.revSales), hasStm: V.data.hasStm, hasHerd: V.data.hasHerd }),
      rows, pvmM: api.varPvm(V, [mi]), pvmY: api.varPvm(V, ytd),
      is: packGrid(IS.rows), hb: packGrid(IS.hb), fb: packGrid(IS.fb), tops,
      types: api.a2Types(P), exps: api.a2Exp(), defsN: defs.length, defs: defs.map(d => ({ path: d.path, sec: d.sec, item: d.item, field: d.field, unit: d.unit })), fallback: fb, entry,
    },
  });
};

const base = () => api.newFinBase();
const monthsOf = P => { const Q = clone(P); api.planFillMonths(Q); return api.planMonths(Q); };
const P1 = clone(cases[0].plan), M1 = monthsOf(P1), T1 = P1.types.filter(t => t.active).map(t => t.name);
const finDoc = () => { const F = base(); F.man = [{ cc: 'Operations', title: 'W', head: 6, sal: 4500, hire: { [M1[2]]: 2 } }, { cc: 'General', title: 'A', head: 2, sal: 7000, hire: {} }, { cc: 'Sales & Marketing', title: 'S', head: 1, sal: 9000, hire: {} }];
  F.exp = [
    { etype: 'General', cat: 'Utilities', name: 'Electricity', method: 'fixed', amt: 30000, terms: 'monthly' },
    { etype: 'Marketing', cat: 'Ads', name: 'Ads', method: 'fixed', amt: 5000, terms: 'monthly' },
    { etype: 'Sales', cat: 'Commission', name: 'Commission', method: 'pctSales', amt: 1.5, terms: 'monthly' },
    { etype: 'Sales', cat: 'Transport', name: 'Delivery', method: 'perHead', amt: 150, terms: 'monthly' },
    { etype: 'COGS', cat: 'Other direct', name: 'Water', method: 'fixed', amt: 8000, terms: 'monthly' },
    { etype: 'General', cat: 'Utilities', name: 'Electricity', method: 'fixed', amt: 1000, terms: 'monthly' },   // same key as the first line: one row, plan adds both
  ]; return F; };
const mk = (ms, t0, t1) => {
  const sales = [], purchases = [], mortality = [], expenses = [], stmt = [];
  [0, 1, 2, 3].forEach(i => {
    const ym = ms[i]; [t0, t1].forEach((t, j) => {
      for (let k = 0; k < 3 + j + i; k++) sales.push({ sd: ym + '-' + String(5 + k).padStart(2, '0'), pd: ms[0].slice(0, 4) + '-01-02', type: t, pw: 180 + k * 3 + j * 20, sw: 410 + k * 7 + j * 30 + i * 4, days: 210 + k, sp: 52000 + k * 900 + j * 4000 + i * 700, pp: 31000 });
      purchases.push({ date: ym + '-10', type: t, head: 20 + i * 2 + j * 5, weight: 3600 + i * 120 + j * 400, price: 1100000 + i * 50000 + j * 160000 });
      mortality.push({ ym, type: t, count: i + j });
    });
    expenses.push({ date: ym + '-12', etype: 'COGS', cat: 'Feed', name: 'Feed purchase', amount: 480000 + i * 20000 });
    expenses.push({ date: ym + '-14', etype: 'COGS', cat: 'Vet', name: 'Medicine', amount: 11000 });
    expenses.push({ date: ym + '-15', etype: 'General', cat: 'Admin', name: 'Office', amount: 9000 });
  });
  [[1, 600000, 380000], [2, 720000, 450000]].forEach(([i, rev, cos]) => { const ym = ms[i];
    stmt.push({ statement: 'Income Statement', section: 'Revenue', line: 'Cattle sales', month: ym, amount: rev }, { statement: 'Income Statement', section: 'Cost of sales', line: 'Cost of cattle sold', month: ym, amount: cos },
      { statement: 'Income Statement', section: 'Selling and marketing expenses', line: 'Marketing', month: ym, amount: 24000 }, { statement: 'Income Statement', section: 'General and administrative expenses', line: 'Admin', month: ym, amount: 61000 },
      { statement: 'Income Statement', section: 'Depreciation', line: 'Depreciation', month: ym, amount: 15000 }, { statement: 'Income Statement', section: 'Other income / (expense)', line: 'Other', month: ym, amount: -2500 },
      { statement: 'Income Statement', section: 'Finance cost', line: 'Interest', month: ym, amount: 18000 }, { statement: 'Income Statement', section: 'Income tax', line: 'Tax', month: ym, amount: 9000 },
      { statement: 'Balance Sheet', section: 'Current assets', line: 'Cash at bank', month: ym, amount: 900000 + i * 55000 }, { statement: 'Balance Sheet', section: 'Current assets', line: 'Cash on hand', month: ym, amount: 10000 }); });
  return { sales, purchases, mortality, expenses, stmt };
};
const typed = (ms, t0, t1, feedIds) => {
  const a2 = {}, put = (p, ym, v) => { const k = JSON.stringify(p); (a2[k] = a2[k] || {})[ym] = v; };
  [3, 4].forEach((i, n) => { const ym = ms[i];
    [t0, t1].forEach((t, j) => { put(['h', t, 'bh'], ym, 18 + n + j); put(['h', t, 'bkg'], ym, 3200 + 100 * n + 300 * j); put(['h', t, 'be'], ym, 1000000 + 30000 * n + 100000 * j); put(['h', t, 'sh'], ym, 7 + n + j); put(['h', t, 'skg'], ym, (7 + n + j) * (430 + 10 * j)); put(['h', t, 'se'], ym, (7 + n + j) * (430 + 10 * j) * (118 + j * 3)); put(['h', t, 'd'], ym, n + j); });
    put(['f', 'f1', 'q'], ym, 120 + n); put(['f', 'f1', 'e'], ym, 480000 + 5000 * n);
    put(['c', 'cPur'], ym, 300000 + 10000 * n); put(['c', 'med'], ym, 9000); put(['c', 'mloss'], ym, 4000 * n); put(['s', 'Operations'], ym, 35000); put(['s', 'General'], ym, 20000); put(['s', 'Sales & Marketing'], ym, 8000);
    put(['x', 'General|Utilities|Electricity'], ym, 31500 + 100 * n); put(['x', 'Marketing|Ads|Ads'], ym, 5200); put(['x', 'Sales|Commission|Commission'], ym, 7000); put(['x', 'COGS|Other direct|Water'], ym, 8800);
    put(['t', 'dep'], ym, 12000); put(['t', 'oth'], ym, -1500); put(['t', 'fin'], ym, 17000); put(['t', 'tax'], ym, 6000 * n);
  });
  return a2;
};
const f1 = (P) => P.feed.items[0].id;
// 1 the data only (sales, purchases, mortality, expenses and two months of statements), nothing typed
run('dataOnly', P1, finDoc(), mk(M1, T1[0], T1[1]), {});
// 2 data and typed figures on top of it, with notes, a one-line override, a chosen month
{
  const D = mk(M1, T1[0], T1[1]); const a2 = typed(M1, T1[0], T1[1]); const id = f1(P1);
  Object.keys(a2).forEach(k => { if (k.startsWith('["f","f1"')) { const m = a2[k]; delete a2[k]; a2[k.replace('f1', id)] = m; } });
  run('dataAndTyped', P1, finDoc(), D, { a2, over: { cash: { [M1[4]]: 1450000 }, adg: { [M1[1]]: 0.85 } }, notes: { [M1[4]]: 'Late delivery' }, month: M1[4], entry: M1[4], open: { rev: true }, view: 'year' });
  run('typedOnly', P1, finDoc(), { sales: [], purchases: [], mortality: [], expenses: [], stmt: [] }, { a2, entry: M1[3] }, { fbMonth: 3 });
}
// 3 typed figures where the feed cost line is blank (the feed bought by item is used), one cattle type only, and a statement month with typed lines
{
  const a2 = {}, put = (p, ym, v) => { const k = JSON.stringify(p); (a2[k] = a2[k] || {})[ym] = v; };
  const id = f1(P1);
  put(['h', T1[0], 'sh'], M1[0], 5); put(['h', T1[0], 'skg'], M1[0], 2100); put(['h', T1[0], 'se'], M1[0], 250000); put(['f', id, 'e'], M1[0], 99000); put(['f', id, 'q'], M1[0], 30);
  put(['c', 'cPur'], M1[0], 150000); put(['x', 'General|Utilities|Electricity'], M1[0], 35000);
  put(['h', T1[0], 'sh'], M1[1], 6); put(['h', T1[0], 'skg'], M1[1], 2600); put(['h', T1[0], 'se'], M1[1], 310000); put(['c', 'feed'], M1[1], 120000); put(['c', 'cPur'], M1[1], 180000);
  run('feedFallbackAndStatements', P1, finDoc(), mk(M1, T1[0], T1[1]), { a2, entry: M1[1] });
}
// 4 nothing at all
run('empty', P1, finDoc(), { sales: [], purchases: [], mortality: [], expenses: [], stmt: [] }, {});
// 5 the invented sample actuals
run('sample', P1, finDoc(), { sales: [], purchases: [], mortality: [], expenses: [], stmt: [] }, {}, { sample: true });
// 6 low scenario with two feed items and a short plan
{
  const P2 = clone(cases[1].plan), M2 = monthsOf(P2), T2 = P2.types.filter(t => t.active).map(t => t.name), id0 = P2.feed.items[0].id, id1 = P2.feed.items[1].id;
  const a2 = {}, put = (p, ym, v) => { const k = JSON.stringify(p); (a2[k] = a2[k] || {})[ym] = v; };
  put(['h', T2[0], 'bh'], M2[2], 15); put(['h', T2[0], 'be'], M2[2], 800000); put(['h', T2[0], 'bkg'], M2[2], 2700); put(['f', id0, 'e'], M2[2], 50000); put(['f', id1, 'e'], M2[2], 70000); put(['f', id1, 'q'], M2[2], 25); put(['c', 'cPur'], M2[2], 100000);
  run('twoFeedItemsLow', P2, finDoc(), mk(M2, T2[0], T2[1]), { a2, month: M2[2], entry: M2[2] });
  const P3 = clone(cases[4].plan), M3 = monthsOf(P3), T3 = P3.types.filter(t => t.active).map(t => t.name);
  run('shortPlan', P3, finDoc(), mk(M3, T3[0], T3[1]), {});
}
fs.writeFileSync(path.join(outDir, 'var.json'), JSON.stringify(out));
console.log('var.json', out.length, 'cases');
