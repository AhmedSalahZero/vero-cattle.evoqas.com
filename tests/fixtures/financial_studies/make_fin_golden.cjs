// Builds fin.json: the finance engine figures of V8 (Manpower, Expenses, CAPEX and fixed assets) for hand-made finance documents,
// by running the prototype's OWN finRun. Usage: node make_fin_golden.cjs <V8 html> <output folder>   (needs engine.json from make_golden.cjs)
const fs = require('fs'), vm = require('vm'), path = require('path');
const [, , htmlPath, outDir] = process.argv;
const L = fs.readFileSync(htmlPath, 'utf8').split('\n');
const rng = (a, b) => L.slice(a - 1, b).join('\n');
const code = [
  rng(843, 852), rng(916, 923), rng(1445, 1445), rng(1529, 1545), rng(1629, 1631), rng(1941, 1962 + 12), rng(2008, 2017),
  rng(2676, 2872),
  rng(3082, 3324),          // finance constants, defaults, opening balance helpers, loans, payment terms, finRun
  rng(3545, 3549),          // breakEvenSell
].join('\n');
const pre = `
const App = { D: { sales: [], purchases: [], mortality: [], expenses: [], statements: [] }, sub: {}, asOf: null, dataFrom: null, plan: null, fin: null };
const store = { get: () => null, set: () => {} };
function setPreset() {}
function ensureDerived() {}
const planFeedEnsure0 = 0;
`;
const post = `globalThis.__api = { App, planRun, planMonths, planFillMonths, finRun, newFinBase, capDefaults, obState, finSeed, obFromStatements, obCalcF, breakEvenSell, SCEN_KEYS };`;
const ctx = { console, Date, Math, JSON, Intl, Number, String, Array, Object, Set, Map, isFinite, parseFloat, RegExp, globalThis: null };
ctx.globalThis = ctx; vm.createContext(ctx);
vm.runInContext(pre + code + post, ctx);
const api = ctx.__api;
const cases = JSON.parse(fs.readFileSync(path.join(outDir, 'engine.json'), 'utf8'));
const clone = o => JSON.parse(JSON.stringify(o));
const num = a => a.map(v => (typeof v === 'number' && isFinite(v) ? v : 0));
const pack = X => {
  const o = {};
  for (const k of ['heads', 'payAll', 'exAll', 'expBill', 'expPaid', 'expPre', 'expAP', 'dep', 'depOpen', 'depNew', 'accDep', 'capex', 'assetBill', 'assetPaid', 'assetAP', 'instInt', 'proceeds', 'gainLoss']) o[k] = num(X[k]);
  o.pay = {}; o.headsBy = {}; for (const c of Object.keys(X.pay)) { o.pay[c] = num(X.pay[c]); o.headsBy[c] = num(X.headsBy[c]); }
  o.ex = {}; for (const c of Object.keys(X.ex)) o.ex[c] = num(X.ex[c]);
  o.gross = {}; for (const c of Object.keys(X.gross)) o.gross[c] = num(X.gross[c]);
  o.revenue = num(X.R.revenue); o.sold = num(X.R.sold);
  o.gross0 = X.O.gross; o.acc0 = X.O.acc0;
  return o;
};
const out = [];
const run = (name, P0, F0) => {
  const P = clone(P0); api.planFillMonths(P); api.App.plan = P;
  const F = clone(F0); api.obState(F); (F.cap || []).forEach(api.capDefaults); F.exp.forEach(e => { e.n = e.n || 1; e.terms = e.terms || 'monthly'; e.custom = e.custom && e.custom.length ? e.custom : [{ p: 1, d: 30 }]; }); api.App.fin = F;
  const X = api.finRun(P.scen);
  out.push({ name, plan: P, fin: F, X: pack(X) });
};
const base = () => api.newFinBase();
const ms = P => { const Q = clone(P); api.planFillMonths(Q); return api.planMonths(Q); };

// sample plan with an opening herd and a capacity so revenue and head sold are non-trivial
const P1 = clone(cases[0].plan); const M1 = ms(P1);
{ // 1 manpower: three cost centres, hires, raise in a chosen month, on-cost
  const F = base(); F.sal = { oncost: 22.5, raise: 12, raiseMonth: 4 };
  F.man = [
    { cc: 'Operations', title: 'Farm workers', head: 6, sal: 4500, hire: { [M1[2]]: 2, [M1[10]]: 1, [M1[20]]: 3 } },
    { cc: 'Sales & Marketing', title: 'Sales', head: 1, sal: 9000, hire: { [M1[5]]: 1 } },
    { cc: 'General', title: 'Admin', head: 2, sal: 7000.5, hire: {} },
    { cc: 'General', title: 'Vet', head: 0, sal: 12000, hire: { [M1[0]]: 1, [M1[1]]: '2', [M1[3]]: 'x' } },
  ];
  run('manpower', P1, F);
  const G = clone(F); G.sal.raiseMonth = 1; G.sal.raise = 0; G.sal.oncost = 0; run('manpowerNoRaise', P1, G);
}
{ // 2 expenses: every method and every payment term, with a cost increase
  const F = base(); F.infl = 8.5;
  F.exp = [
    { etype: 'General', cat: 'Utilities', name: 'Electricity', method: 'fixed', amt: 30000, terms: 'monthly' },
    { etype: 'General', cat: 'Insurance', name: 'Annual insurance', method: 'fixed', amt: 12000, terms: 'a' },
    { etype: 'Marketing', cat: 'Ads', name: 'Ads', method: 'fixed', amt: 5000.55, terms: 'q' },
    { etype: 'General', cat: 'Rent', name: 'Rent', method: 'fixed', amt: 20000, terms: 's' },
    { etype: 'Sales', cat: 'Commission', name: 'Commission', method: 'pctSales', amt: 1.75, terms: 'monthly' },
    { etype: 'Sales', cat: 'Commission', name: 'Commission quarterly (turns monthly)', method: 'pctSales', amt: 0.5, terms: 'q' },
    { etype: 'Sales', cat: 'Transport', name: 'Delivery', method: 'perHead', amt: 150, terms: 'custom', custom: [{ p: 0.5, d: 0 }, { p: 0.5, d: 45 }] },
    { etype: 'COGS', cat: 'Other direct', name: 'Water', method: 'fixed', amt: 8000, terms: 'custom', custom: [{ p: 0.3, d: 10 }, { p: 0.3, d: 40 }, { p: 0.4, d: 75 }] },
    { etype: 'Marketing', cat: 'Campaign', name: 'Launch campaign', method: 'once', amt: 120000, ym: M1[2], n: 3, terms: 'monthly' },
    { etype: 'Marketing', cat: 'Campaign', name: 'Fair', method: 'once', amt: 90000, ym: M1[6], n: 6, terms: 'custom', custom: [{ p: 1, d: 60 }] },
    { etype: 'General', cat: 'Legal', name: 'Late campaign', method: 'once', amt: 50000, ym: M1[M1.length - 2], n: 5, terms: 'monthly' },
    { etype: 'General', cat: 'Legal', name: 'No month', method: 'once', amt: 50000, ym: '1999-01', n: 2, terms: 'monthly' },
  ];
  run('expenses', P1, F);
  const G = clone(F); G.infl = 0; run('expensesNoInfl', P1, G);
}
{ // 3 capex: each class, each payment term, salvage, disposal, land, no depreciation, an asset before the plan, opening assets
  const F = base();
  F.ob.fa = [{ id: 11, name: 'Land', cat: 'land', gross: 5000000, acc: 0, rem: 0, dep: null }, { id: 12, name: 'Pens', cat: 'building', gross: 2400000, acc: 600000, rem: 90, dep: null }, { id: 13, name: 'Tractor', cat: 'vehicles', gross: 900000, acc: 300000, rem: 0, dep: 15000 }];
  F.cap = [
    { name: 'Land plot', cls: 'Land', ym: M1[1], cost: 3000000, life: 20, method: 'sl', salv: 10, terms: 'cash', disp: '', proceeds: 0 },
    { name: 'New pens', cls: 'Buildings and pens', ym: M1[2], cost: 1800000, life: 20, method: 'sl', salv: 5, terms: 'inst', inst: { down: 0.25, n: 6, iv: 'q', int: 0.18 } },
    { name: 'Feed mixer', cls: 'Machinery and vehicles', ym: M1[3], cost: 600000, life: 5, method: 'sl', salv: 10, terms: 'custom', custom: [{ p: 0.4, d: 0 }, { p: 0.6, d: 50 }] },
    { name: 'Truck', cls: 'Machinery and vehicles', ym: M1[4], cost: 1200000, life: 8, method: 'sl', salv: 20, terms: 'loan', eqPct: 30, loan: { rate: 20, months: 36, grace: 3, method: 'equal' }, disp: M1[16], proceeds: 700000 },
    { name: 'Fence', cls: 'Buildings and pens', ym: M1[5], cost: 250000, life: 10, method: 'none', salv: 0, terms: 'cash', disp: M1[10], proceeds: 300000 },
    { name: 'Too early', cls: 'Machinery and vehicles', ym: '1999-01', cost: 100000, life: 5, method: 'sl', salv: 0, terms: 'cash' },
    { name: 'Zero', cls: 'Machinery and vehicles', ym: M1[6], cost: 0, life: 5, method: 'sl', salv: 0, terms: 'cash' },
    { name: 'Unknown class', cls: 'Other', ym: M1[7], cost: 90000, life: 0, method: 'sl', salv: 120, terms: 'cash' },
    { name: 'Sold same month', cls: 'Machinery and vehicles', ym: M1[8], cost: 80000, life: 4, method: 'sl', salv: 0, terms: 'cash', disp: M1[8], proceeds: 70000 },
    { name: 'Installments past plan', cls: 'Machinery and vehicles', ym: M1[M1.length - 3], cost: 400000, life: 4, method: 'sl', salv: 0, terms: 'inst', inst: { down: 0, n: 8, iv: 'm', int: 0.12 } },
  ];
  run('capex', P1, F);
  const G = clone(F); G.ob.fa = []; run('capexNoOpeningAssets', P1, G);
}
{ // 4 everything together on the plan with two feed items and the low scenario, and a short plan
  const P2 = clone(cases[1].plan), M2 = ms(P2);
  const F = base(); F.infl = 5; F.man = [{ cc: 'Operations', title: 'W', head: 3, sal: 5000, hire: { [M2[1]]: 1 } }];
  F.exp = [{ etype: 'General', cat: 'a', name: 'a', method: 'fixed', amt: 10000, terms: 'monthly' }, { etype: 'Sales', cat: 'b', name: 'b', method: 'perHead', amt: 100, terms: 'monthly' }];
  F.cap = [{ name: 'x', cls: 'Machinery and vehicles', ym: M2[2], cost: 500000, life: 5, method: 'sl', salv: 10, terms: 'cash' }];
  run('together', P2, F);
  const P3 = clone(cases[4].plan), M3 = ms(P3); const G = clone(F); G.exp[0].ym = M3[0]; run('shortPlan', P3, G);
  run('empty', P1, base());
}
fs.writeFileSync(path.join(outDir, 'fin.json'), JSON.stringify(out));

// ── the opening balance, loans, funding facility, tax and the three statements (V8 finRun, whole result) ──
{
  const stm = [];
  const R2 = a => a.map(v => (typeof v === 'number' && isFinite(v) ? v : 0));
  const packStm = X => {
    const o = {};
    for (const k of ['assets', 'liab', 'equity', 'check', 'lb', 'cur', 'fac', 'need', 'gap', 'nd', 'lp', 'li', 'collRecv', 'relPre', 'payroll0']) o[k] = R2(X[k]);
    for (const k of ['IS', 'BS', 'CF']) { o[k] = {}; for (const c of Object.keys(X[k])) o[k][c] = R2(X[k][c]); }
    o.LR = {}; for (const c of ['beg', 'prin', 'end', 'cur', 'lt', 'ie', 'ip', 'accBeg', 'accEnd', 'cash']) o.LR[c] = R2(X.LR[c]);
    o.LR.rows = X.LR.rows.map(r => ({ name: r.L.name, done: r.done }));
    o.tot = X.tot; o.minCash = X.minCash; o.minIdx = X.minIdx; o.peakNeed = X.peakNeed; o.peakIdx = X.peakIdx; o.re0 = X.re0;
    o.O = X.O;
    o.openRows = X.openRows.map(r => ({ kind: r.kind, l: r.l, a: R2(r.a) }));
    return o;
  };
  const runS = (name, P0, F0) => {
    const P = clone(P0); api.planFillMonths(P); api.App.plan = P;
    const F = clone(F0); api.obState(F); (F.cap || []).forEach(api.capDefaults); F.exp.forEach(e => { e.n = e.n || 1; e.terms = e.terms || 'monthly'; e.custom = e.custom && e.custom.length ? e.custom : [{ p: 1, d: 30 }]; }); api.App.fin = F;
    const X = api.finRun(P.scen);
    stm.push({ name, plan: P, fin: F, X: packStm(X) });
  };
  const item = (F, k, amt, s) => { F.ob.items[k] = { amt }; if (s) F.ob.items[k].s = s; };
  {
    const F = base(); F.ob.cash = 800000; F.ob.inv = 150000;
    item(F, 'recv', 600000, { mode: 'equal', m: M1[0], n: 4 }); item(F, 'prepaid', 90000, { mode: 'one', m: M1[2] });
    item(F, 'whtRecv', 12000); item(F, 'vatRecv', 30000);
    item(F, 'supPay', 400000, { mode: 'pct', rows: [{ p: 0.5, d: 30 }, { p: 0.5, d: 75 }] }); item(F, 'expPay', 70000, { mode: 'months', a: { [M1[1]]: 20000, [M1[3]]: 50000 } });
    item(F, 'faPay', 250000); item(F, 'salaryTax', 40000); item(F, 'siPay', 15000); item(F, 'netPay', 120000);
    item(F, 'vatPay', 55000); item(F, 'whtPay', 8000, { mode: 'one', m: M1[1] }); item(F, 'citPay', 130000, { mode: 'one', m: '1990-01' });
    F.ob.free.oca = [{ id: 1, label: 'Staff advances', amt: 60000, s: { mode: 'equal', m: M1[1], n: 2 } }, { id: 2, label: 'Deposit', amt: 20000 }];
    F.ob.free.onc = [{ id: 3, label: 'Long deposit', amt: 100000 }]; F.ob.free.ocl = [{ id: 4, label: 'Customer advance', amt: 80000, s: { mode: 'one', m: M1[4] } }]; F.ob.free.eq = [{ id: 5, label: 'Reserve', amt: 50000 }];
    F.ob.fa = [{ id: 11, name: 'Land', cat: 'land', gross: 5000000, acc: 0, rem: 0, dep: null }, { id: 12, name: 'Pens', cat: 'building', gross: 2400000, acc: 600000, rem: 90, dep: null }, { id: 13, name: 'Tractor', cat: 'vehicles', gross: 900000, acc: 300000, rem: 0, dep: 15000 }];
    F.ob.eq = { paid: 5000000, legal: 100000, re: 0 }; F.fac.open = 0;
    runS('openingBalance', P1, F);
    const G = clone(F); G.ob.eq.re = 1234567; runS('openingBalanceWithRE', P1, G);
  }
  {
    const F = base(); F.ob.cash = 1500000;
    F.ob.loans = [
      { id: 1, name: 'Bank A', bal: 2000000, rate: 0.2, inst: 250000, iv: 'q', next: M1[2], incl: false, acc: 30000 },
      { id: 2, name: 'Bank B', bal: 900000, rate: 0.18, inst: 80000, iv: 'm', next: M1[0], incl: true, acc: 12000 },
      { id: 3, name: 'Bank C', bal: 500000, rate: 0, inst: 100000, iv: 's', next: M1[1], incl: false, acc: 0 },
      { id: 4, name: 'No next', bal: 300000, rate: 0.1, inst: 50000, iv: 'a', next: '', incl: false, acc: 5000 },
      { id: 5, name: 'Annual', bal: 700000, rate: 0.12, inst: 400000, iv: 'a', next: M1[5], incl: true, acc: 0 },
    ];
    F.ob.eq = { paid: 4000000, legal: 0, re: 0 }; F.ob.fa = [{ id: 11, name: 'Land', cat: 'land', gross: 6000000, acc: 0, rem: 0, dep: null }];
    runS('existingLoans', P1, F);
  }
  {
    const F = base(); F.ob.cash = 300000; F.ob.eq = { paid: 300000, legal: 0, re: 0 };
    F.loans = [
      { name: 'Equal', start: M1[0], amount: 1200000, rate: 18, months: 24, grace: 3, method: 'equal' },
      { name: 'Annuity', start: M1[1], amount: 2000000, rate: 15.5, months: 36, grace: 0, method: 'annuity' },
      { name: 'Bullet', start: M1[2], amount: 1000000, rate: 12, months: 18, grace: 2, method: 'bullet' },
      { name: 'Zero rate annuity', start: M1[3], amount: 600000, rate: 0, months: 12, grace: 0, method: 'annuity' },
      { name: 'Outside', start: '1999-01', amount: 100000, rate: 10, months: 12, grace: 0, method: 'equal' },
      { name: 'No months', start: M1[4], amount: 100000, rate: 10, months: 0, grace: 0, method: 'equal' },
    ];
    runS('newLoans', P1, F);
  }
  {
    const F = base(); F.ob.cash = 200000; F.ob.eq = { paid: 200000, legal: 0, re: 0 };
    F.fac = { limit: 3000000, rate: 22, minCash: 250000, open: 400000 }; F.ob.eq.paid = 600000;
    F.eq = [{ ym: M1[1], amt: 500000 }, { ym: M1[6], amt: -300000 }, { ym: M1[12], amt: 1000000 }, { ym: '1999-01', amt: 5 }];
    F.cap = [{ name: 'Truck', cls: 'Machinery and vehicles', ym: M1[3], cost: 1200000, life: 8, method: 'sl', salv: 20, terms: 'loan', eqPct: 30, loan: { rate: 20, months: 36, grace: 3, method: 'annuity' } },
      { name: 'Pens', cls: 'Buildings and pens', ym: M1[5], cost: 2500000, life: 20, method: 'sl', salv: 5, terms: 'inst', inst: { down: 0.25, n: 6, iv: 'q', int: 0.18 } }];
    F.man = [{ cc: 'Operations', title: 'W', head: 5, sal: 5000, hire: {} }];
    F.exp = [{ etype: 'General', cat: 'a', name: 'a', method: 'fixed', amt: 40000, terms: 'q' }];
    runS('facilityEquityAssetLoans', P1, F);
    const G = clone(F); G.fac.limit = 0; G.fac.open = 0; runS('noFacilityShortfall', P1, G);
  }
  {
    const F = base(); F.ob.cash = 5000000; F.ob.eq = { paid: 5000000, legal: 0, re: 0 }; F.tax = { rate: 22.5, payMonth: 4 };
    F.man = [{ cc: 'Operations', title: 'W', head: 40, sal: 20000, hire: {} }]; F.exp = [{ etype: 'General', cat: 'a', name: 'a', method: 'fixed', amt: 300000, terms: 'monthly' }];
    runS('taxWithLossesAndPayMonth', P1, F);
    const G = clone(F); G.tax = { rate: 30, payMonth: 1 }; G.man = [{ cc: 'Operations', title: 'W', head: 2, sal: 3000, hire: {} }]; G.exp = []; runS('taxProfitable', P1, G);
  }
  {
    const P2 = clone(cases[1].plan), M2 = ms(P2); const F = base(); F.ob.cash = 700000; F.ob.eq = { paid: 700000, legal: 0, re: 0 };
    F.loans = [{ name: 'L', start: M2[1], amount: 900000, rate: 14, months: 12, grace: 1, method: 'equal' }];
    F.ob.loans = [{ id: 1, name: 'Old', bal: 300000, rate: 0.12, inst: 60000, iv: 'q', next: M2[1], incl: true, acc: 3000 }]; F.ob.eq.paid = 400000;
    runS('shortPlan', P2, F);
    runS('empty', P1, base());
  }
  fs.writeFileSync(path.join(outDir, 'stm.json'), JSON.stringify(stm));
  console.log('statement cases:', stm.map(c => c.name + ' maxCheck=' + Math.max(...c.X.check.map(Math.abs)).toFixed(4)).join(' | '));
}

// ── the starting finance document from an expenses file (V8 finSeed) ──
{
  const P = clone(cases[0].plan); api.planFillMonths(P); api.App.plan = P;
  const mk = (date, etype, cat, name, amount) => ({ date, ym: date.slice(0, 7), etype, cat, name, amount });
  const rows = [];
  const months = []; for (let y = 2024, m = 1, i = 0; i < 26; i++) { months.push(y + '-' + String(m).padStart(2, '0')); if (++m > 12) { m = 1; y++; } }
  months.forEach((ym, i) => {
    const k = 1 + (i >= 14 ? 0.12 : 0.05) * (i % 3);
    rows.push(mk(ym + '-05', 'COGS', 'Labor', 'Farm labor salaries', 60000 + i * 100));
    rows.push(mk(ym + '-05', 'General', 'Admin', 'Staff payroll', 36000));
    rows.push(mk(ym + '-10', 'Sales', 'Marketing team', 'Sales staff wages', 18000));
    rows.push(mk(ym + '-12', 'COGS', 'Feed', 'Feed purchase', 500000));
    rows.push(mk(ym + '-12', 'COGS', 'Vet', 'Medicine', 12000));
    rows.push(mk(ym + '-15', 'General', 'Utilities', 'Electricity', 14000 * k));
    rows.push(mk(ym + '-15', 'General', 'Utilities', 'Water', 4000));
    rows.push(mk(ym + '-20', 'General', 'Rent', 'Office rent', 25000));
    rows.push(mk(ym + '-21', 'Marketing', 'Ads', 'Ads', 9000 + (i % 4) * 500));
    rows.push(mk(ym + '-22', 'Sales', 'Commission', 'Sales commission', 20000 + i * 50));
    rows.push(mk(ym + '-23', 'Sales', 'Transport', 'Delivery', 15000));
    rows.push(mk(ym + '-24', 'COGS', 'Other', 'Water for the herd', 7000));
  });
  const salesRows = [];
  for (let i = 0; i < 40; i++) { const d = new Date(Date.UTC(2025, 0, 10 + i * 17)); salesRows.push({ sd: d.toISOString().slice(0, 10), sp: 90000 + i * 700 }); }
  const seedCase = (name, rowsIn, salesIn) => { api.App.D.expenses = clone(rowsIn); api.App.D.sales = clone(salesIn); api.App.plan = P; const F = api.finSeed(); return { name, expenses: clone(rowsIn), sales: clone(salesIn), plan: { start: P.start, n: P.n }, fin: { infl: F.infl, man: F.man, exp: F.exp } }; };
  const seeds = [seedCase('full', rows, salesRows), seedCase('noExpenses', [], salesRows), seedCase('under12Months', rows.filter(r => r.date >= '2025-06-01' && r.date < '2025-12-01'), salesRows), seedCase('noSales', rows, [])];
  fs.writeFileSync(path.join(outDir, 'finseed.json'), JSON.stringify(seeds));
  console.log('seed cases:', seeds.map(s => s.name + ':' + s.fin.exp.length + ' lines/' + s.fin.man.length + ' pay/' + s.fin.infl).join(' | '));
}
// ── the opening balance from the statements the user uploaded (V8 obFromStatements) ──
{
  const P = clone(cases[0].plan); api.planFillMonths(P); P.feed = P.feed || {}; api.App.plan = P;
  const mk = (stmt, section, line, v) => ({ stmt, section, line, vals: { '2025-11': v * 0.9, '2025-12': v } });
  const base2 = [
    mk('Balance Sheet', 'Current assets', 'Cash and banks', 850000), mk('Balance Sheet', 'Current assets', 'Accounts receivable', 420000), mk('Balance Sheet', 'Current assets', 'Prepayments', 60000),
    mk('Balance Sheet', 'Current assets', 'Feed and medicine inventory', 0),
    mk('Balance Sheet', 'Non-current assets', 'Land', 4000000), mk('Balance Sheet', 'Non-current assets', 'Buildings and pens', 2000000), mk('Balance Sheet', 'Non-current assets', 'Machinery and vehicles', 900000), mk('Balance Sheet', 'Non-current assets', 'Accumulated depreciation', -700000),
    mk('Balance Sheet', 'Current liabilities', 'Accounts payable', 500000), mk('Balance Sheet', 'Current liabilities', 'Accrued expenses', 80000), mk('Balance Sheet', 'Current liabilities', 'Income tax payable', 90000), mk('Balance Sheet', 'Current liabilities', 'Short-term loans', 600000),
    mk('Balance Sheet', 'Non-current liabilities', 'Long-term loans', 1800000), mk('Balance Sheet', 'Equity', 'Paid-in capital', 3000000), mk('Balance Sheet', 'Equity', 'Retained earnings', 1000000),
    mk('Income Statement', 'Depreciation', 'Depreciation', 11000), mk('Income Statement', 'Finance cost', 'Interest expense', 38000),
  ];
  const seeds2 = [];
  const one = (name, rows) => { api.App.D.statements = clone(rows); const F = api.newFinBase(); F.ob.nextId = 100; const ok = api.obFromStatements(F); seeds2.push({ name, statements: rows.map(r => ({ statement: r.stmt, section: r.section, line: r.line, vals: r.vals })), plan: P, ok, ob: ok ? F.ob : null, basis: ok ? F.basis : [] }); };
  one('full', base2);
  one('noLoansNoDep', base2.filter(r => !/loan|Depreciation|Interest/i.test(r.line)));
  one('noInterest', base2.filter(r => !/Interest/i.test(r.line)));
  one('noMachinery', base2.filter(r => !/Machinery/i.test(r.line)));
  one('empty', []);
  fs.writeFileSync(path.join(outDir, 'obseed.json'), JSON.stringify(seeds2));
  console.log('ob seed cases:', seeds2.map(s => s.name + ':' + s.ok).join(' | '));
}
// ── scenarios and summary: the numbers V8's sumRes works out (the three scenarios, the sensitivity, break-even, the head and kg sold) ──
{
  const sumOut = [];
  const sumCase = (name, P0, F0) => {
    const P = clone(P0); api.planFillMonths(P); api.App.plan = P;
    const F = clone(F0); api.obState(F); (F.cap || []).forEach(api.capDefaults); F.exp.forEach(e => { e.n = e.n || 1; e.terms = e.terms || 'monthly'; e.custom = e.custom && e.custom.length ? e.custom : [{ p: 1, d: 30 }]; }); api.App.fin = F;
    const X = api.finRun(P.scen), T = X.tot, R = X.R, base = T.ni, sum = (a, f) => a.reduce((t, v) => t + f(v), 0);
    const runs = api.SCEN_KEYS.map(k => api.finRun(k)), sold = R.batches.filter(b => b.saleMi != null);
    const kg = sum(sold, b => b.soldHead * b.saleW), avgP = kg ? T.rev / kg : null, gpB = sum(sold, b => b.revenue - b.cogs - b.mloss), costB = sum(sold, b => b.cogs + b.mloss);
    const be = api.breakEvenSell(P);
    const drivers = [['sell', 'sell', 1.1, 0.9], ['buy', 'buy', 1.1, 0.9], ['feed', 'feed', 1.1, 0.9], ['adg', 'adg', 1.1, 0.9]].map(([l, k, up, dn]) => ({ id: l, up: api.finRun(P.scen, { [k]: up }).tot.ni - base, dn: api.finRun(P.scen, { [k]: dn }).tot.ni - base }));
    drivers.push({ id: 'mort', up: api.finRun(P.scen, { mort: 1 }).tot.ni - base, dn: api.finRun(P.scen, { mort: -1 }).tot.ni - base });
    drivers.sort((a, b) => Math.max(Math.abs(b.up), Math.abs(b.dn)) - Math.max(Math.abs(a.up), Math.abs(a.dn)));
    const byKey = Object.fromEntries(runs.map(x => [x.key, x]));
    const sc = [['rev', x => x.tot.rev], ['gp', x => x.tot.gp], ['ebitda', x => x.tot.ebitda], ['ni', x => x.tot.ni], ['closeCash', x => x.BS.cash[x.N - 1]], ['minCash', x => x.minCash], ['peakNeed', x => x.peakNeed], ['sold', x => x.tot.sold]].map(([id, f]) => { const r = { id }; api.SCEN_KEYS.forEach(k => { r[k] = f(byKey[k]); }); return r; });
    const peakHerd = Math.max(...R.close, 0);
    sumOut.push({ name, plan: P, fin: F, sel: P.scen, tiles: { bought: T.bought, sold: T.sold, rev: T.rev, gp: T.gp, ebitda: T.ebitda, ni: T.ni, minCash: X.minCash, minIdx: X.minIdx, peakNeed: X.peakNeed, peakIdx: X.peakIdx, returnPct: costB ? gpB / costB * 100 : null, peakHerd, capacity: P.capacity, avgP, be, bePrice: be != null && avgP ? avgP * be : null }, scenarios: sc, drivers });
  };
  const P1b = clone(cases[0].plan), M1b = ms(P1b);
  { const F = base(); F.ob.cash = 2000000; F.ob.eq = { paid: 2000000, legal: 0, re: 0 }; F.man = [{ cc: 'Operations', title: 'W', head: 6, sal: 5000, hire: { [M1b[3]]: 2 } }, { cc: 'General', title: 'A', head: 2, sal: 9000, hire: {} }];
    F.exp = [{ etype: 'General', cat: 'a', name: 'Rent', method: 'fixed', amt: 40000, terms: 'monthly' }, { etype: 'Sales', cat: 'c', name: 'Commission', method: 'pctSales', amt: 1.5, terms: 'monthly' }, { etype: 'Sales', cat: 'd', name: 'Delivery', method: 'perHead', amt: 120, terms: 'monthly' }];
    F.loans = [{ name: 'L', start: M1b[1], amount: 1500000, rate: 18, months: 24, grace: 2, method: 'equal' }]; F.fac = { limit: 3000000, rate: 22, minCash: 200000, open: 0 }; F.tax = { rate: 22.5, payMonth: 4 };
    sumCase('withCostsLoansTax', P1b, F);
    const G = clone(F); G.exp = []; G.man = [{ cc: 'Operations', title: 'W', head: 1, sal: 2000, hire: {} }]; G.loans = []; sumCase('lightCosts', P1b, G);
    const H = clone(F); H.man = [{ cc: 'Operations', title: 'W', head: 400, sal: 60000, hire: {} }]; sumCase('alwaysLoss', P1b, H);
    const H2 = clone(F); H2.man = [{ cc: 'Operations', title: 'W', head: 200, sal: 6000, hire: {} }]; sumCase('mustRise', P1b, H2);
    const Q = clone(P1b); Q.scen = 'low'; sumCase('lowSelected', Q, F);
    const Q2 = clone(P1b); Q2.scen = 'high'; Q2.capacity = 0; sumCase('highNoCapacity', Q2, F); }
  { const P2b = clone(cases[1].plan); sumCase('shortPlan', P2b, base()); sumCase('empty', P1b, base()); }
  fs.writeFileSync(path.join(outDir, 'sum.json'), JSON.stringify(sumOut));
  console.log('summary cases:', sumOut.map(c => c.name + ' be=' + (c.tiles.be == null ? 'null' : c.tiles.be.toFixed(4))).join(' | '));
}
console.log('fin golden written:', out.map(c => c.name).join(', '));
