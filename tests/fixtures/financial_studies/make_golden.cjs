// Builds the golden numbers for the Financial Studies parity tests by running the V8 prototype's OWN code.
// Usage:  node make_golden.js <path to Financial_Studio_Vero_Cattle_V8.html> <output folder>
// Nothing here is part of the application; it only produces tests/fixtures/financial_studies/*.json
const fs = require('fs'), vm = require('vm'), path = require('path');
const [, , htmlPath, outDir] = process.argv;
const L = fs.readFileSync(htmlPath, 'utf8').split('\n');
const rng = (a, b) => L.slice(a - 1, b).join('\n');
const state = JSON.parse(L[809].match(/<script id="fs-state" type="application\/json">(.*)<\/script>/)[1]);

// the V8 helpers and planning code, exactly as written in the prototype
const code = [
  rng(843, 852), rng(916, 923), rng(1445, 1445), rng(1529, 1545), rng(1629, 1631),
  rng(1941, 1962 + 12),            // DUR/WB bands, timeKeys, enrichSales
  rng(2008, 2017),                 // SM (price, adg)
  rng(2676, 2872),                 // model, seed, price series, engine, unitEcon
  rng(2893, 2893),                 // noOpenNote
  rng(2979, 3008),                 // fcFlowRes, fcSalesRes (phase F3 parity)
].join('\n')
  // F3: let the result functions return raw numbers (the real fmt only formats them for the screen)
  .replace(/const fmt = (.*)\n/, (m, body) => `const fmtReal = ${body}\nconst fmt = (n, d) => globalThis.__raw ? n : fmtReal(n, d);\n`)
  .replace(/const fmtM = (.*)\n/, (m, body) => `const fmtMReal = ${body}\nconst fmtM = n => globalThis.__raw ? n : fmtMReal(n);\n`);
const pre = `
const App = { D: { sales: [], purchases: [], mortality: [], expenses: [] }, sub: {}, asOf: null, dataFrom: null };
const store = { get: () => null, set: () => {} };
function setPreset() {}
function colChart() { return ''; } function dashLines() { return ''; }
`;
const post = `
function ensureDerived() { App.D.sales.forEach(enrichSales); const S = App.D.sales; App.asOf = S.length ? S.reduce((m, r) => r.sd > m ? r.sd : m, '0000') : null; App.dataFrom = S.length ? S.reduce((m, r) => r.sd < m ? r.sd : m, '9999') : null; }
globalThis.__api = { fcFlowRes, fcSalesRes, noOpenNote, App, planSeed, planFillMonths, planRun, priceArr, pxOf, fitPhases, specFromRows, ensureDerived, scenF, planMonths, unitEcon, feedRefDay, cycleOf };
`;
const ctx = { console, Date, Math, JSON, Intl, Number, String, Array, Object, Set, Map, isFinite, parseFloat, RegExp, globalThis: null };
ctx.globalThis = ctx; vm.createContext(ctx);
vm.runInContext(pre + code + post, ctx);
const api = ctx.__api;

// the real fmt only formats numbers for the screen; for flow/sales parity the numbers are wanted raw
const raw = (fn) => { ctx.__raw = true; try { return fn(); } finally { ctx.__raw = false; } };
const fresh = rows => JSON.parse(JSON.stringify(rows));
const sales = state.data.sales.map(r => ({ sd: r.sd, pd: r.pd, type: r.type, pw: r.pw, sw: r.sw, days: r.days, sp: r.sp, pp: r.pp, med: r.med, feed: r.feed, cust: r.cust }));
fs.mkdirSync(outDir, { recursive: true });
fs.writeFileSync(path.join(outDir, 'sales.json'), JSON.stringify(sales));

function scenario(name, salesRows, purchases, mortality, today) {
  api.App.D.sales = fresh(salesRows).map(r => Object.assign({}, r)); api.App.D.purchases = purchases.map(p => Object.assign({}, p, { date: p.d, ym: p.d.slice(0, 7), _e: 1 })); api.App.D.mortality = mortality.map(m => Object.assign({}, m));
  api.ensureDerived();
  const P = api.planSeed();
  const R = api.planRun(P);
  return { name, asOf: api.App.asOf, plan: P, run: { bought: R.bought, purch: R.purch, vacc: R.vacc }, px: [...api.pxOf(P).entries()].map(([k, v]) => ({ name: k, buy: v.buy.slice(0, P.n), sell: v.sell.slice(0, P.n) })) };
}
const purchases = [
  { d: '2022-03-01', type: 'Mixed-breed bull calves', head: 400, weight: 140000, price: 5000000, supplier: 'x' },
  { d: '2022-06-01', type: 'Mixed-breed bull calves', head: 300, weight: 105000, price: 4000000, supplier: 'x' },
];
const mortality = [{ ym: '2022-04', type: 'Mixed-breed bull calves', count: 20 }, { ym: '2022-07', type: 'Mixed-breed bull calves', count: 15 }];
const out = {
  sample: scenario('sample', sales, [], [], null),
  withMortality: scenario('withMortality', sales, purchases, mortality, null),
};
// a user who edited the plan: typed prices, growth, scenario low, a changed cycle
{
  const P = out.sample.plan; const t = P.types[0];
  api.App.D.sales = fresh(sales); api.ensureDerived();
  const Q = JSON.parse(JSON.stringify(P)); const q = Q.types[0];
  Q.scen = 'low'; Q.growth.buy = 8; Q.growth.sell = 12; q.vacc = 40; q.buys.ppk = { [Q.start]: 55, [api.planMonths(Q)[4]]: 60, [api.planMonths(Q)[14]]: 70 };
  q.sells.ppk = { [api.planMonths(Q)[2]]: 80 };
  api.planFillMonths(Q); const R = api.planRun(Q);
  out.edited = { plan: Q, run: { bought: R.bought, purch: R.purch, vacc: R.vacc }, px: [...api.pxOf(Q).entries()].map(([k, v]) => ({ name: k, buy: v.buy.slice(0, Q.n), sell: v.sell.slice(0, Q.n) })) };
  // cycle fit cases
  const fits = [];
  for (const [ph, D] of [[[3, 3], 7], [[3, 3], 1], [[3, 3], 6], [[2, 3, 1], 10], [[1, 1, 1, 1], 2], [[5, 1], 36], [[5, 1], 40], [[4, 4], 9]]) {
    const spec = { phases: ph.map(m => ({ m, adg: 1, ration: {} })), pbase: ph.map(m => ({ m, adg: 1, ration: {} })) };
    api.fitPhases(spec, D); fits.push({ base: ph, D, result: spec.phases.map(p => p.m) });
  }
  out.fits = fits;
  // price series cases
  const cases = [
    { tbl: {}, start: '2027-01', L: 24, g: 5 },
    { tbl: { '2027-05': 50 }, start: '2027-01', L: 24, g: 10 },
    { tbl: { '2027-01': 40, '2027-04': 45, '2028-02': 70 }, start: '2027-01', L: 36, g: 10 },
    { tbl: { '2027-01': 0, '2027-02': '', '2027-03': 'abc', '2027-04': -5, '2027-06': '12.5' }, start: '2027-01', L: 14, g: -5 },
    { tbl: { '2027-01': 40 }, start: '2027-01', L: 8, g: 20 },
    { tbl: { '2027-03': 30 }, start: '2027-03', L: 48, g: 7.5 },
  ];
  out.price = cases.map(c => Object.assign({}, c, { result: api.priceArr(c.tbl, c.start, c.L, c.g) }));
}
// a blank company: today is fixed by the test, so only the shape is stored
{
  api.App.D.sales = []; api.App.D.purchases = []; api.App.D.mortality = []; api.ensureDerived();
  const P = api.planSeed(); out.blank = { plan: P };
}
fs.writeFileSync(path.join(outDir, 'golden.json'), JSON.stringify(out));

// ── phase F2: the whole herd engine (batches, feed stock, cash) ──
{
  api.App.D.sales = fresh(sales); api.App.D.purchases = []; api.App.D.mortality = []; api.ensureDerived();
  const keep = R => JSON.parse(JSON.stringify(R, (k, v) => (k === 'px' ? undefined : typeof v === 'number' && !isFinite(v) ? null : v)));
  const pack = (name, P0) => {
    const P = JSON.parse(JSON.stringify(P0)); api.planFillMonths(P);
    const runs = {}; for (const k of ['low', 'base', 'high']) runs[k] = keep(api.planRun(P, k));
    const ue = P.types.map(t => { const u = api.unitEcon(P, t, t.w0); return u ? keep(u) : null; });
    const fd = P.types.map(t => t.phases.map(p => api.feedRefDay(P, p)));
    const R0 = api.planRun(P);
    const slim = res => ({ tiles: res.tiles.map(t => ({ l: t.l, v: t.v, cls: t.cls || '' })), tables: res.tables.map(t => ({ title: t.title, keys: t.cols.map(c => c.k), rows: keep(t.rows), total: t.total ? keep(t.total) : null })), notes: res.notes.map(n => n.cls) });
    return { name, plan: P, runs, ue, fd, flow: raw(() => slim(api.fcFlowRes(P, R0))), sales: raw(() => slim(api.fcSalesRes(P, R0))) };
  };
  const cases = [];
  // 1 the sample plan as seeded, with an opening herd on every type
  { const P = JSON.parse(JSON.stringify(out.sample.plan)); P.open.forEach((o, i) => { o.head = 40 + i * 10; o.fed = 2 + i; o.cost = (40 + i * 10) * (2000 + i * 300); }); P.capacity = 250; P.custDays = 45; P.suppDays = 30; cases.push(pack('sample', P)); }
  // 2 the plan with two feed items (a ton and a liter), minimum purchase, coverage, other mortality timings, low scenario growth
  { const P = JSON.parse(JSON.stringify(out.sample.plan)); const ms = api.planMonths(P);
    P.feed.items[0].openQty = 12; P.feed.items[0].openValue = 90000; P.feed.items[0].cover = 20; P.feed.items[0].moq = 8;
    const pr = {}; ms.forEach((ym, i) => { pr[ym] = 8000 + i * 55; }); P.feed.items[0].prices = pr;
    const pr2 = {}; ms.forEach((ym, i) => { if (i % 3 === 0) pr2[ym] = 24 + i; }); P.feed.items.push({ id: 'f2', name: 'Molasses', uom: 'liter', rUom: 'liter', conv: 1, openQty: 100, openValue: 2000, cover: 30, moq: 500, prices: pr2 }); P.feed.nid = 3;
    P.types.forEach((t, i) => { t.phases.forEach((p, j) => { p.ration.f2 = 0.2 + i * 0.1 + j * 0.05; }); t.mortWhen = ['last', 'even', 'early', 'even', 'early', 'last'][i % 6]; t.mort = 3 + i; t.med = 40 + i * 5; t.vacc = 100 + i; });
    P.scen = 'low'; P.growth.feed = 12; P.growth.buy = 9; P.growth.sell = 6; P.custDays = 20; P.suppDays = 65;
    P.open.forEach((o, i) => { o.head = i % 2 ? 0 : 60; o.fed = i; o.cost = o.head * 2500; });
    P.open.push({ type: P.types[0].name, head: 25, w: 310, fed: 4, cost: 90000 });
    cases.push(pack('twoFeedItems', P)); }
  // 3 no feed item, an item with no price, a type with no phases, an inactive type
  { const P = JSON.parse(JSON.stringify(out.sample.plan)); P.feed.items = []; P.feed.cleared = true; P.types[1].active = false; P.types[2].phases = []; cases.push(pack('noFeed', P)); }
  { const P = JSON.parse(JSON.stringify(out.sample.plan)); P.feed.items[0].prices = {}; P.feed.items[0].openQty = 0; P.feed.items[0].openValue = 0; cases.push(pack('noFeedPrice', P)); }
  // 4 a short plan and a long cycle, so batches are sold after the plan
  { const P = JSON.parse(JSON.stringify(out.sample.plan)); P.n = 6; api.planFillMonths(P); cases.push(pack('short', P)); }
  fs.writeFileSync(path.join(outDir, 'engine.json'), JSON.stringify(cases));
  console.log('engine cases:', cases.map(c => c.name + ' tot=' + Math.round(c.runs.base.tot.revenue)).join(' | '));
}
console.log('golden written. types:', out.sample.plan.types.map(t => t.name + ':' + t.w0 + '/' + t.buyPpk + '/' + t.sellPpk).join(' | '));
console.log('growth', out.sample.plan.growth, 'capacity', out.sample.plan.capacity, 'start', out.sample.plan.start);
