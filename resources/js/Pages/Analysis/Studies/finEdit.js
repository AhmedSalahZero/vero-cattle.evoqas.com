// finEdit.js — the editing rules of steps 8, 9 and 10 (taken from the V8 prototype). No calculation: the server works out every figure.
import { parseNum } from './planFormat.js'

export const CCS = ['Operations', 'Sales & Marketing', 'General']
export const CC_NAMES = { Operations: ['Operations', 'التشغيل'], 'Sales & Marketing': ['Sales & Marketing', 'المبيعات والتسويق'], General: ['General', 'عام'] }
export const ETYPES = ['COGS', 'Marketing', 'Sales', 'General']
export const ETYPE_NAMES = { COGS: ['Cost of sales', 'تكلفة المبيعات'], Marketing: ['Marketing', 'التسويق'], Sales: ['Sales', 'المبيعات'], General: ['General & admin', 'عمومية وإدارية'] }
export const METHODS = ['fixed', 'pctSales', 'perHead', 'once']
export const METHOD_NAMES = { fixed: ['Fixed per month', 'ثابت شهرياً'], pctSales: ['% of sales', '٪ من المبيعات'], perHead: ['Per head sold', 'للرأس المباع'], once: ['One-time', 'مرة واحدة'] }
export const EXP_TERMS = ['monthly', 'q', 's', 'a', 'custom']
export const TERM_NAMES = { monthly: ['Monthly', 'شهري'], q: ['Quarterly in advance', 'ربع سنوي مقدماً'], s: ['Semi-annual in advance', 'نصف سنوي مقدماً'], a: ['Annual in advance', 'سنوي مقدماً'], custom: ['Customized', 'مخصص'] }
export const CLASSES = ['Land', 'Buildings and pens', 'Machinery and vehicles']
export const CLASS_NAMES = { Land: ['Land', 'أراضٍ'], 'Buildings and pens': ['Buildings and pens', 'مبانٍ وحظائر'], 'Machinery and vehicles': ['Machinery and vehicles', 'آلات ومركبات'] }
export const CAP_TERMS = ['cash', 'custom', 'inst', 'loan']
export const CAP_TERM_NAMES = { cash: ['Cash', 'نقداً'], custom: ['Customized', 'مخصص'], inst: ['Installments', 'أقساط'], loan: ['Against a loan', 'بقرض'] }
export const INTERVALS = { m: ['Monthly', 'شهري'], q: ['Quarterly', 'ربع سنوي'], s: ['Semi-annual', 'نصف سنوي'], a: ['Annual', 'سنوي'] }
export const LOAN_METHOD_NAMES = { equal: ['Equal principal', 'أصل متساوٍ'], annuity: ['Annuity (equal payment)', 'قسط ثابت'] }

export const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v))

// ── Manpower ──
export function addPosition(fin, cc = 'Operations') {
    fin.man.push({ cc, title: '', head: 0, sal: 0, hire: {} })
}
/** Hires of a month: a blank or 0 removes the month. */
export function setHire(row, ym, v) {
    const n = parseNum(v)
    row.hire = row.hire && !Array.isArray(row.hire) ? row.hire : {}
    if (n === null || n === 0) delete row.hire[ym]
    else row.hire[ym] = Math.round(n)
}

// ── Expenses ──
export function addExpense(fin) {
    fin.exp.push({ etype: 'General', cat: '', name: '', method: 'fixed', amt: 0, ym: '', n: 1, terms: 'monthly', custom: [{ p: 1, d: 30 }] })
}
/** Changing the method: a one-time cost has no advance terms, and advance terms need a fixed amount (V8). */
export function setExpMethod(e, method, firstYm) {
    e.method = method
    if (method !== 'fixed' && ['q', 's', 'a'].includes(e.terms)) e.terms = 'monthly'
    if (method === 'once') { e.ym = e.ym || firstYm || ''; e.n = e.n || 1 }
}
/** Advance terms are offered only to a fixed monthly amount. */
export const termsFor = (e) => (e.method === 'fixed' ? EXP_TERMS : ['monthly', 'custom'])

// ── Assets ──
export function addAsset(fin, firstYm) {
    fin.cap.push({ name: '', cls: 'Machinery and vehicles', ym: firstYm || '', cost: 0, life: 5, method: 'sl', salv: 0, terms: 'cash', custom: [{ p: 1, d: 30 }],
        inst: { down: 0.2, n: 4, iv: 'q', int: 0 }, loan: { rate: 18, months: 36, grace: 0, method: 'equal', iv: 'm' }, eqPct: 20, disp: '', proceeds: 0 })
}
/** Land is never depreciated. */
export function setAssetClass(a, cls) {
    a.cls = cls
    if (cls === 'Land') { a.method = 'none'; a.salv = 0 }
}
export const shareTotal = (rows) => Math.round((rows || []).reduce((t, r) => t + (Number(r.p) || 0), 0) * 10000) / 100
export function addShare(rows) { rows.push({ p: 0, d: 30 }) }
export function removeAt(list, i) { list.splice(i, 1) }

// ══════════════ F5: opening balance, loans, funding facility, equity and tax (steps 11 and 12) ══════════════
export const FA_CATS = [
    ['land', ['Land', 'أراضٍ'], 0], ['building', ['Buildings and pens', 'مبانٍ وحظائر'], 240], ['plant', ['Facilities and plant', 'منشآت ومصانع'], 180],
    ['machines', ['Machines and equipment', 'آلات ومعدات'], 120], ['vehicles', ['Vehicles', 'مركبات'], 60], ['computers', ['Computers and IT', 'حواسيب وتقنية'], 36], ['furniture', ['Furniture', 'أثاث'], 120],
]
/** Opening-balance lines: key, names, hints, and whether the balance turns into cash through a settlement schedule (true) or stays / is paid in the first month (note) */
export const OB_CA = [
    { key: 'recv', en: 'Trade receivables (customers)', ar: 'ذمم العملاء المدينة', hen: 'Unpaid invoices to customers at the date. They are collected as you schedule.', har: 'فواتير العملاء غير المسددة في التاريخ. تُحصَّل حسب الجدول الذي تضعه.', sched: true },
    { key: 'whtRecv', en: 'Withholding tax deducted by customers', ar: 'ضريبة الخصم والإضافة المخصومة من العملاء', hen: 'Tax credit with the tax office. It stays on the balance sheet.', har: 'رصيد ضريبي لدى مصلحة الضرائب. يبقى في الميزانية.', sched: false, note: 'stays' },
    { key: 'vatRecv', en: 'VAT receivable', ar: 'ضريبة القيمة المضافة المدينة', hen: 'Input VAT you can still recover. It stays on the balance sheet.', har: 'ضريبة المدخلات التي يمكنك استردادها. تبقى في الميزانية.', sched: false, note: 'stays' },
    { key: 'prepaid', en: 'Prepaid expenses', ar: 'مصروفات مدفوعة مقدماً', hen: 'Paid in advance. It is released to expense as you schedule.', har: 'مدفوعة مقدماً. تُحمَّل كمصروف حسب الجدول الذي تضعه.', sched: true },
]
export const OB_CL = [
    { key: 'supPay', en: 'Suppliers: operating costs', ar: 'الموردون: تكاليف التشغيل', hen: 'Unpaid supplier invoices for feed, medicine, farm and office costs, with VAT.', har: 'فواتير موردين غير مسددة للعلف والدواء وتكاليف المزرعة والمكتب شاملة الضريبة.', sched: true },
    { key: 'expPay', en: 'Expenses payable', ar: 'مصروفات مستحقة الدفع', hen: 'Unpaid invoices for services and other expenses.', har: 'فواتير غير مسددة لخدمات ومصروفات أخرى.', sched: true },
    { key: 'faPay', en: 'Suppliers: fixed assets', ar: 'الموردون: أصول ثابتة', hen: 'Unpaid invoices for buildings, equipment and vehicles.', har: 'فواتير غير مسددة للمباني والمعدات والمركبات.', sched: true },
    { key: 'salaryTax', en: 'Salary tax owed', ar: 'ضريبة مرتبات مستحقة', hen: 'Deducted from last month’s salaries. Paid in the first plan month.', har: 'مخصومة من مرتبات الشهر الماضي. تُسدد في أول شهر من الخطة.', sched: false, note: 'first' },
    { key: 'siPay', en: 'Social insurance owed', ar: 'تأمينات اجتماعية مستحقة', hen: 'Employees’ and company’s share for last month. Paid in the first plan month.', har: 'حصة العاملين والشركة عن الشهر الماضي. تُسدد في أول شهر من الخطة.', sched: false, note: 'first' },
    { key: 'netPay', en: 'Net salaries owed', ar: 'صافي مرتبات مستحقة', hen: 'Salaries earned but not yet paid. Paid in the first plan month.', har: 'مرتبات مستحقة لم تُصرف. تُسدد في أول شهر من الخطة.', sched: false, note: 'first' },
    { key: 'vatPay', en: 'VAT payable', ar: 'ضريبة القيمة المضافة المستحقة', hen: 'VAT owed to the tax office.', har: 'ضريبة قيمة مضافة مستحقة لمصلحة الضرائب.', sched: true },
    { key: 'whtPay', en: 'Withholding tax owed to the tax office', ar: 'ضريبة خصم وإضافة مستحقة للمصلحة', hen: 'Held back from suppliers and not yet paid over.', har: 'محتجزة من الموردين ولم تُورَّد بعد.', sched: true },
    { key: 'citPay', en: 'Income tax owed', ar: 'ضريبة دخل مستحقة', hen: 'Income tax not yet paid.', har: 'ضريبة دخل لم تُسدد بعد.', sched: true },
]
/** Extra rows you can add: group → [English, Arabic, has a settlement schedule] */
export const OB_FREE = { oca: ['Other current assets', 'أصول متداولة أخرى', true], onc: ['Other non-current assets', 'أصول غير متداولة أخرى', false], ocl: ['Other current liabilities', 'التزامات متداولة أخرى', true], eq: ['Other equity items', 'بنود حقوق ملكية أخرى', false] }
export const OB_ALL = [...OB_CA, ...OB_CL]
export const SCHED_MODES = { one: ['All in one month', 'كلها في شهر واحد'], equal: ['Equally over several months', 'بالتساوي على عدة أشهر'], pct: ['By % and days from the opening date', 'بنسب وأيام من تاريخ الافتتاح'], months: ['Month by month', 'شهراً بشهر'] }
export const LOAN_METHODS = LOAN_METHOD_NAMES
export const pctOf3 = (v) => Math.round((Number(v) || 0) * 100000) / 1000

const nextId = (fin) => { fin.ob.nextId = (fin.ob.nextId || 100) + 1; return fin.ob.nextId }
export function addFree(fin, g) { fin.ob.free[g].push({ id: nextId(fin), label: '', amt: 0 }) }
export function delFree(fin, g, id) { fin.ob.free[g] = fin.ob.free[g].filter((r) => r.id !== id) }
export function addFa(fin) { fin.ob.fa.push({ id: nextId(fin), name: '', cat: 'machines', gross: 0, acc: 0, rem: 120, dep: null }) }
export function delFa(fin, id) { fin.ob.fa = fin.ob.fa.filter((r) => r.id !== id) }
/** Choosing a category fills the remaining months when none are set (V8). */
export function setFaCat(r, cat) { r.cat = cat; if (!(Number(r.rem) > 0)) r.rem = (FA_CATS.find((c) => c[0] === cat) || FA_CATS[1])[2] }
export function addExistingLoan(fin, firstYm) { fin.ob.loans.push({ id: nextId(fin), name: '', bal: 0, rate: 0, inst: 0, iv: 'm', next: firstYm || '', incl: true, acc: 0 }) }
export function delExistingLoan(fin, id) { fin.ob.loans = fin.ob.loans.filter((r) => r.id !== id) }
export function addNewLoan(fin, firstYm) { fin.loans.push({ name: 'New loan', amount: 0, start: firstYm || '', rate: 18, months: 12, grace: 0, method: 'equal', iv: 'm' }) }
export function addEquityMove(fin, firstYm) { fin.eq = fin.eq || []; fin.eq.push({ ym: firstYm || '', amt: 0 }) }

/** Where a settlement schedule is stored: 'items|recv' or 'free|oca|3' */
export function itemOf(fin, ref) {
    const s = ref.split('|')
    if (s[0] === 'items') return fin.ob.items[s[1]]
    return (fin.ob.free[s[1]] || []).find((r) => String(r.id) === s[2])
}
/** The schedule being edited: a copy of the saved one (or the suggested one) with every field the editor needs. */
export function schedDraft(s, months) {
    const d = JSON.parse(JSON.stringify(s || { mode: 'equal', m: months[0], n: 3 }))
    d.rows = d.rows && d.rows.length ? d.rows : [{ p: 1, d: 30 }]
    d.a = d.a && !Array.isArray(d.a) ? d.a : {}
    if (!d.m || !months.includes(d.m)) d.m = months[0]
    if (!d.n) d.n = 3
    return d
}
/** What is saved for a mode: only the fields that mode uses (as V8 reads the popup). */
export function schedClean(d) {
    const s = { mode: d.mode, m: d.m, n: Math.max(1, Math.round(Number(d.n) || 1)), rows: d.rows, a: {} }
    for (const k of Object.keys(d.a || {})) { const v = Number(d.a[k]); if (v) s.a[k] = v }
    return s
}
export function setSched(fin, ref, s) { const it = itemOf(fin, ref); if (it) { if (s) it.s = s; else delete it.s } }
