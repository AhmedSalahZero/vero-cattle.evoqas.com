// ══════════════════════════════════════════════════════════════════
//  analysisStudyFinanceF5.test.js
//
//  Financial Studies, phase F5 — steps 11 (Opening Balance & Fundings) and 12 (Financial Statements):
//    finEdit.js (F5 helpers) · useFinDoc.js (setOb / confirmOb / obFill) · Steps/OpeningBalance.vue · Steps/Statements.vue · Fields/KpiStrip.vue · Fields/SettlementEditor.vue · Show.vue
//
//  Protects:
//   • every opening-balance input V8 had can be typed and reaches the document; any opening-balance edit un-confirms the balance;
//   • the balance sheet can be confirmed only when it balances and has no problem; "Fill from statements" is off without statements;
//   • the settlement popup saves, resets and cancels; the button words follow the saved schedule or say "Suggested";
//   • new loans, facility, equity movements and tax are editable, and a view-only user changes nothing;
//   • the statements show the server's rows, month/year, totals only on flows, and the balance badge; nothing is calculated in the browser;
//   • Arabic and English both work.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import axios from 'axios'
import { openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import { useFinDoc } from '../../resources/js/Pages/Analysis/Studies/useFinDoc.js'
import * as E from '../../resources/js/Pages/Analysis/Studies/finEdit.js'
import OpeningBalance from '../../resources/js/Pages/Analysis/Studies/Steps/OpeningBalance.vue'
import Statements from '../../resources/js/Pages/Analysis/Studies/Steps/Statements.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))
vi.mock('../../resources/js/Components/Analysis/ApChart.vue', () => ({
    default: { name: 'ApChart', props: ['kind', 'labels', 'series', 'unit', 'digits', 'plain'], template: '<div class="chart-stub" :data-kind="kind"></div>' },
}))

const MONTHS = ['2026-01', '2026-02', '2026-03']
const mkOb = (o = {}) => ({
    ok: false, cash: 100000, inv: 5000, items: { recv: { amt: 60000 }, supPay: { amt: 30000 }, vatPay: { amt: 0 } }, free: { oca: [{ id: 101, label: 'Deposit', amt: 1000 }], onc: [], ocl: [], eq: [] },
    fa: [{ id: 102, name: 'Tractor', cat: 'machines', gross: 500000, acc: 100000, rem: 100, dep: null }],
    loans: [{ id: 103, name: 'Bank A', bal: 200000, rate: 0.18, inst: 20000, iv: 'm', next: '2026-01', incl: true, acc: 0 }],
    eq: { paid: 100000, legal: 0, re: 0 }, nextId: 110, ...o,
})
const mkFin = (o = {}) => ({
    v: 2, man: [], exp: [], cap: [], loans: [{ name: 'New', amount: 500000, start: '2026-02', rate: 18, months: 12, grace: 0, method: 'equal' }],
    eq: [{ ym: '2026-02', amt: 50000 }], fac: { limit: 100000, rate: 20, minCash: 10000, open: 0 }, tax: { rate: 22.5, payMonth: 4 },
    ob: mkOb(), basis: [{ en: 'From your statements', ar: 'من قوائمك' }], ...o,
})
const mkOpen = (o = {}) => ({
    O: { cash: 100000, stock: 300000, feedStock: 20000, inv: 5000, assets0: 886000, liab0: 230000, eqT: 100000, eqOther: 0, diff: 556000, fa0: 400000, onc: 0, fac0: 0, loans0: 200000, accInt0: 0 },
    problems: [], sched: [{ ref: 'items|recv', amt: 60000, user: true, s: { mode: 'one', m: '2026-02' }, a: {}, left: 0 }], balances: false,
    fa: [{ id: 102, monthly: 4000, nbv: 400000 }], loans: [{ id: 103, state: 'repaid', doneYm: '2026-03' }],
    res: {
        years: ['2026'], ms: MONTHS,
        settle: [{ id: 'collRecv', m: [0, 10, 20], y: [30] }, { id: 'loanPrin', m: [-1, -2, -3], y: [-6] }], release: [{ id: 'relPre', m: [1, 1, 1], y: [3] }],
        loanStmt: [{ id: 'beg', cls: '', m: [9, 8, 7], y: [9] }, { id: 'end', cls: 'tot', m: [8, 7, 6], y: [6] }], loanInt: [{ id: 'ie', cls: '', m: [1, 1, 1], y: [3] }],
    }, ...o,
})
const mkFund = () => ({
    ms: MONTHS, lb: [100, 200, 300], cur: [0, 0, 0], fac: [0, 50, 0], need: [0, 0, 0], gap: [0, 0, 5], draw: [0, 500000, 0], repay: [1, 2, 3], interest: [1, 1, 1], intFac: [0, 0, 0], cash: [100, 90, -10],
    peakNeed: 55, peakIdx: 2, minCash: -10, minIdx: 2, finCost: [1, 2, 3], kpi: { rev: 1e6, ebitda: 2e5, ni: 1e5, closeCash: -10, minCash: -10, minIdx: 2, peakNeed: 55, peakIdx: 2, balanced: true }, closingDebt: 300, totInterest: 6, totTax: 0,
})
const mkRows = (ids, kinds = {}) => ids.map((id) => ({ id, kind: kinds[id] || 'line', m: [1, -2, 3], y: [2], t: (kinds[id] === 'pct' || ['open', 'close'].includes(id)) ? null : 2 }))
const mkStm = (o = {}) => ({
    ms: MONTHS, years: ['2026'],
    IS: mkRows(['rev', 'cos', 'gp', 'gm', 'ni'], { cos: 'sub', gp: 'total', gm: 'pct', ni: 'total' }),
    BS: mkRows(['cash', 'tca', 'assets', 'check'], { tca: 'sub', assets: 'total', check: 'total' }),
    CF: mkRows(['coll', 'cfo', 'open', 'close'], { cfo: 'sub', close: 'total' }),
    kpi: mkFund().kpi, check: [0, 0, 0], ...o,
})
let fin = mkFin(); let openB = mkOpen(); let stm = mkStm(); let hasStatements = true
const loadBody = () => ({ fin, version: 3, seeded: false, hasExpenses: true, hasStatements, calc: { meta: { months: MONTHS, scen: 'base' } } })
const calcBody = (b) => ({ meta: { months: MONTHS, scen: 'base' }, ...(b?.parts?.includes('open') ? { open: openB } : {}), ...(b?.parts?.includes('fund') ? { fund: mkFund() } : {}), ...(b?.parts?.includes('stm') ? { stm } : {}) })

const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    fin = mkFin(); openB = mkOpen(); stm = mkStm(); hasStatements = true
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockImplementation(() => Promise.resolve({ data: loadBody() }))
    axios.post.mockImplementation((u, b) => Promise.resolve({ data: u.includes('obfill') ? { fin: mkFin({ ob: mkOb({ cash: 777 }) }), version: 5, hasStatements: true } : calcBody(b) }))
    axios.put.mockResolvedValue({ data: { version: 4 } })
    globalThis.route = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

const loaded = async (canEdit, parts) => { const d = useFinDoc(1, canEdit); d.setParts(parts); await d.load(); await flush(); return d }
const mount = async (Comp, parts, canEdit = true) => {
    const doc = await loaded(canEdit, parts)
    await vi.advanceTimersByTimeAsync(0); await flush()
    const w = keep(openPage(Comp, { doc, canEdit }, { attachTo: document.body }))
    await flush()
    return { w, doc }
}
const typeInto = async (el, v) => { el.element.value = v; await el.trigger('input'); await el.trigger('change'); await flush() }
const go = async (w, sub) => { await w.find(`[data-sub="${sub}"]`).trigger('click'); await flush() }

describe('finEdit.js — the F5 editing rules', () => {
    test('new rows get V8 defaults and unique ids', () => {
        const f = { ob: mkOb(), loans: [], eq: [] }
        E.addFree(f, 'ocl'); E.addFa(f); E.addExistingLoan(f, '2026-01'); E.addNewLoan(f, '2026-01'); E.addEquityMove(f, '2026-01')
        expect(f.ob.free.ocl[0]).toMatchObject({ label: '', amt: 0 })
        expect(f.ob.fa[1]).toMatchObject({ cat: 'machines', rem: 120, dep: null })
        expect(f.ob.loans[1]).toMatchObject({ iv: 'm', next: '2026-01', incl: true })
        expect(f.loans[0]).toMatchObject({ rate: 18, months: 12, method: 'equal' })
        expect(f.eq[0]).toEqual({ ym: '2026-01', amt: 0 })
        expect(new Set([f.ob.free.ocl[0].id, f.ob.fa[1].id, f.ob.loans[1].id]).size).toBe(3)
    })
    test('changing an asset category fills the remaining months when empty; delete removes the row', () => {
        const r = { cat: 'land', rem: 0 }
        E.setFaCat(r, 'vehicles'); expect(r.rem).toBe(60)
        const keepRem = { cat: 'land', rem: 7 }; E.setFaCat(keepRem, 'building'); expect(keepRem.rem).toBe(7)
        const f = { ob: mkOb() }; E.delFa(f, 102); expect(f.ob.fa).toEqual([])
        E.delExistingLoan(f, 103); expect(f.ob.loans).toEqual([])
    })
    test('a settlement schedule is kept on its item and removed on reset; fractions show as percent', () => {
        const f = mkFin()
        E.setSched(f, 'items|recv', { mode: 'one', m: '2026-02' }); expect(f.ob.items.recv.s).toEqual({ mode: 'one', m: '2026-02' })
        E.setSched(f, 'free|oca|101', { mode: 'one', m: '2026-03' }); expect(f.ob.free.oca[0].s.m).toBe('2026-03')
        E.setSched(f, 'items|recv', null); expect(f.ob.items.recv.s).toBeUndefined()
        expect(E.pctOf3(0.18)).toBe(18); expect(E.pctOf3(0.12345)).toBe(12.345)
    })
})

describe('useFinDoc.js — opening balance', () => {
    test('asks for the open + fund parts together and keeps hasStatements', async () => {
        const d = await loaded(true, ['open', 'fund']); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(d.open.value.O.assets0).toBe(886000); expect(d.fund.value.peakNeed).toBe(55); expect(d.hasStatements.value).toBe(true)
        expect(axios.post.mock.calls.at(-1)[1].parts).toEqual(['fund', 'open'])
    })
    test('any opening-balance edit un-confirms; confirm sets it; a changed value is saved', async () => {
        const d = await loaded(true, ['open']); d.confirmOb(); expect(d.fin.value.ob.ok).toBe(true)
        d.setOb('ob.cash', 5); expect(d.fin.value.ob.ok).toBe(false); expect(d.fin.value.ob.cash).toBe(5)
        await vi.advanceTimersByTimeAsync(800); await flush()
        expect(axios.put).toHaveBeenCalledTimes(1); expect(axios.put.mock.calls[0][1].payload.ob.cash).toBe(5)
    })
    test('a viewer cannot change or save anything', async () => {
        const d = await loaded(false, ['open']); d.setOb('ob.cash', 9); await vi.advanceTimersByTimeAsync(2000); await flush()
        expect(axios.put).not.toHaveBeenCalled()
    })
    test('fill from statements replaces the document with the server one', async () => {
        const d = await loaded(true, ['open']); await d.obFill(); await flush()
        expect(axios.post.mock.calls.some((c) => c[0].includes('obfill'))).toBe(true)
        expect(d.fin.value.ob.cash).toBe(777)
    })
})

describe('Steps/OpeningBalance.vue — page 1', () => {
    test('shows the totals, the not-confirmed note, the basis notes and the server figures; herd and feed stock are read-only', async () => {
        const { w } = await mount(OpeningBalance, ['open', 'fund'])
        expect(w.find('[data-v="assets0"]').text()).toBe('886,000')
        expect(w.find('[data-v="diff"]').text()).toBe('556,000')
        expect(w.find('[data-note="not-confirmed"]').exists()).toBe(true)
        expect(w.find('[data-part="basis"]').text()).toContain('From your statements')
        expect(w.find('[data-v="stock"]').text()).toBe('300,000'); expect(w.find('[data-v="feedStock"]').text()).toBe('20,000')
        expect(w.find('[data-part="balance-chip"]').text()).toContain('must equal')
        expect(w.find('[data-v="fa-nbv"]').text()).toBe('400,000')
    })
    test('typing cash, an item, an extra row, an equity figure reaches the document and un-confirms', async () => {
        fin.ob.ok = true
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        await typeInto(w.find('[data-field="cash"]'), '123,000'); expect(doc.fin.value.ob.cash).toBe(123000)
        await typeInto(w.find('[data-item="recv"] [data-field="item-recv"]'), '70000'); expect(doc.fin.value.ob.items.recv.amt).toBe(70000)
        await typeInto(w.find('[data-row="oca-0"] [data-field="amt"]'), '2500'); expect(doc.fin.value.ob.free.oca[0].amt).toBe(2500)
        await typeInto(w.find('[data-field="eq-paid"]'), '1'); expect(doc.fin.value.ob.eq.paid).toBe(1)
        await typeInto(w.find('[data-field="fac-open"]'), '900'); expect(doc.fin.value.fac.open).toBe(900)
        expect(doc.fin.value.ob.ok).toBe(false)
    })
    test('existing loans: rate is typed in percent and kept as a fraction; includes-interest and interval are editable', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        expect(w.find('[data-loan="0"] [data-field="loan-rate"]').element.value).toBe('18')
        await typeInto(w.find('[data-loan="0"] [data-field="loan-rate"]'), '20'); expect(doc.fin.value.ob.loans[0].rate).toBe(0.2)
        await typeInto(w.find('[data-loan="0"] [data-field="loan-inst"]'), '25000'); expect(doc.fin.value.ob.loans[0].inst).toBe(25000)
        await w.find('[data-loan="0"] [data-field="loan-incl"]').setValue(false); expect(doc.fin.value.ob.loans[0].incl).toBe(false)
        await w.find('[data-loan="0"] [data-field="loan-iv"]').setValue('q'); expect(doc.fin.value.ob.loans[0].iv).toBe('q')
        expect(w.find('[data-v="loan-done"]').text()).toContain('repaid by')
        await w.find('[data-act="add-loan"]').trigger('click'); expect(doc.fin.value.ob.loans.length).toBe(2)
        await w.find('[data-loan="1"] [data-act="del-loan"]').trigger('click'); expect(doc.fin.value.ob.loans.length).toBe(1)
    })
    test('assets you own: add, edit, category change, delete; land has no depreciation fields', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        await typeInto(w.find('[data-fa="0"] [data-field="fa-gross"]'), '600000'); expect(doc.fin.value.ob.fa[0].gross).toBe(600000)
        await typeInto(w.find('[data-fa="0"] [data-field="fa-dep"]'), '3000'); expect(doc.fin.value.ob.fa[0].dep).toBe(3000)
        await typeInto(w.find('[data-fa="0"] [data-field="fa-dep"]'), '0'); expect(doc.fin.value.ob.fa[0].dep).toBeNull()
        await w.find('[data-fa="0"] [data-field="fa-cat"]').setValue('land')
        expect(w.find('[data-fa="0"] [data-field="fa-rem"]').exists()).toBe(false)
        await w.find('[data-act="add-fa"]').trigger('click'); expect(doc.fin.value.ob.fa.length).toBe(2)
        await w.find('[data-fa="1"] [data-act="del-fa"]').trigger('click'); expect(doc.fin.value.ob.fa.length).toBe(1)
    })
    test('extra rows can be added and deleted in every group', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        for (const g of ['oca', 'onc', 'ocl', 'eq']) await w.find(`[data-free="${g}"] [data-act="add-free"]`).trigger('click')
        expect(doc.fin.value.ob.free.onc.length).toBe(1); expect(doc.fin.value.ob.free.ocl.length).toBe(1); expect(doc.fin.value.ob.free.eq.length).toBe(1); expect(doc.fin.value.ob.free.oca.length).toBe(2)
        await w.find('[data-row="ocl-0"] [data-act="del-free"]').trigger('click'); expect(doc.fin.value.ob.free.ocl.length).toBe(0)
    })
    test('"Make the sheet balance" sets retained earnings so equity closes the gap', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        await w.find('[data-act="plug-re"]').trigger('click')
        expect(doc.fin.value.ob.eq.re).toBe(886000 - 230000 - 100000 - 0 - 0)
    })
    test('confirm works only when balanced and without problems', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        expect(w.find('[data-note="must-balance"]').exists()).toBe(true)
        await w.find('[data-act="confirm-ob"]').trigger('click'); expect(doc.fin.value.ob.ok).toBe(false)
        openB = mkOpen({ O: { ...mkOpen().O, diff: 0 }, problems: [{ code: 'instNeeded', name: 'Bank A' }] })
        await doc.runCalc(); await flush()
        expect(w.find('[data-part="problems"]').text()).toContain('Bank A')
        await w.find('[data-act="confirm-ob"]').trigger('click'); expect(doc.fin.value.ob.ok).toBe(false)
        openB = mkOpen({ O: { ...mkOpen().O, diff: 0 }, problems: [] })
        await doc.runCalc(); await flush()
        expect(w.find('[data-part="balance-chip"]').text()).toContain('balances')
        await w.find('[data-act="confirm-ob"]').trigger('click'); expect(doc.fin.value.ob.ok).toBe(true)
        expect(w.find('[data-part="confirmed"]').exists()).toBe(true)
    })
    test('"Fill from statements" is off when there are none', async () => {
        hasStatements = false
        const { w } = await mount(OpeningBalance, ['open', 'fund'])
        expect(w.find('[data-act="ob-fill"]').element.disabled).toBe(true); expect(w.find('[data-note="no-statements"]').exists()).toBe(true)
    })
    test('"Fill from statements" calls the server', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        await w.find('[data-act="ob-fill"]').trigger('click'); await flush()
        expect(doc.fin.value.ob.cash).toBe(777)
    })
    test('settlement button shows the saved schedule; the popup saves, resets and cancels', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund'])
        const btn = () => w.find('[data-item="recv"] [data-act="settle"]')
        expect(btn().text()).toContain('All in')
        expect(w.find('[data-item="supPay"] [data-act="settle"]').text()).toContain('Suggested')
        await btn().trigger('click'); expect(w.find('[data-part="settle-modal"]').exists()).toBe(true)
        await w.find('[data-field="mode"]').setValue('equal')
        await w.find('[data-act="save"]').trigger('click'); await flush()
        expect(doc.fin.value.ob.items.recv.s.mode).toBe('equal'); expect(w.find('[data-part="settle-modal"]').exists()).toBe(false)
        await btn().trigger('click'); await w.find('[data-act="reset"]').trigger('click'); await flush()
        expect(doc.fin.value.ob.items.recv.s).toBeUndefined()
        await btn().trigger('click'); await w.find('[data-act="cancel"]').trigger('click'); expect(w.find('[data-part="settle-modal"]').exists()).toBe(false)
    })
    test('items that are not scheduled say so', async () => {
        const { w } = await mount(OpeningBalance, ['open', 'fund'])
        expect(w.find('[data-item="whtRecv"]').text()).toContain('Stays on the balance sheet')
        expect(w.find('[data-item="netPay"]').text()).toContain('first plan month')
    })
    test('a viewer sees disabled inputs and no action buttons', async () => {
        const { w } = await mount(OpeningBalance, ['open', 'fund'], false)
        expect(w.find('[data-field="cash"]').element.disabled).toBe(true)
        for (const a of ['add-loan', 'add-fa', 'ob-fill', 'confirm-ob', 'plug-re']) expect(w.find(`[data-act="${a}"]`).exists()).toBe(false)
        expect(w.find('[data-item="recv"] [data-act="settle"]').element.disabled).toBe(true)
    })
})

describe('Steps/OpeningBalance.vue — pages 2 and 3', () => {
    test('page 2: new loans, facility, equity moves and tax are editable', async () => {
        const { w, doc } = await mount(OpeningBalance, ['open', 'fund']); await go(w, 'fund')
        await typeInto(w.find('[data-nloan="0"] [data-field="nl-amount"]'), '800000'); expect(doc.fin.value.loans[0].amount).toBe(800000)
        await typeInto(w.find('[data-nloan="0"] [data-field="nl-rate"]'), '15'); expect(doc.fin.value.loans[0].rate).toBe(15)
        await w.find('[data-nloan="0"] [data-field="nl-method"]').setValue('annuity'); expect(doc.fin.value.loans[0].method).toBe('annuity')
        expect(w.find('[data-nloan="0"] [data-field="nl-method"]').findAll('option').map(o => o.element.value)).toEqual(['equal', 'annuity'])
        await w.find('[data-nloan="0"] [data-field="nl-iv"]').setValue('s'); expect(doc.fin.value.loans[0].iv).toBe('s')
        await w.find('[data-nloan="0"] [data-field="nl-start"]').setValue('2026-03'); expect(doc.fin.value.loans[0].start).toBe('2026-03')
        await w.find('[data-act="add-new-loan"]').trigger('click'); expect(doc.fin.value.loans.length).toBe(2)
        await w.find('[data-nloan="1"] [data-act="del-new-loan"]').trigger('click'); expect(doc.fin.value.loans.length).toBe(1)
        await typeInto(w.find('[data-field="fac-limit"]'), '250000'); expect(doc.fin.value.fac.limit).toBe(250000)
        await typeInto(w.find('[data-field="fac-min"]'), '5000'); expect(doc.fin.value.fac.minCash).toBe(5000)
        await w.find('[data-act="add-eq"]').trigger('click'); expect(doc.fin.value.eq.length).toBe(2)
        await typeInto(w.find('[data-eq="1"] [data-field="eq-amt"]'), '-30000'); expect(doc.fin.value.eq[1].amt).toBe(-30000)
        await w.find('[data-eq="1"] [data-act="del-eq"]').trigger('click'); expect(doc.fin.value.eq.length).toBe(1)
        await typeInto(w.find('[data-field="tax-rate"]'), '25'); expect(doc.fin.value.tax.rate).toBe(25)
        await w.find('[data-field="tax-month"]').setValue('6'); expect(doc.fin.value.tax.payMonth).toBe(6)
    })
    test('page 2 results come from the server: tiles, charts, month table, totals', async () => {
        const { w } = await mount(OpeningBalance, ['open', 'fund']); await go(w, 'fund')
        expect(w.find('[data-tile="debt"]').text()).toContain('0.00')
        expect(w.find('[data-tile="drawn"]').text()).toContain('0.50')
        expect(w.find('[data-tile="peak"]').text()).toContain('0.00')
        expect(w.findAll('.chart-stub').length).toBe(2)
        expect(w.findAll('[data-part="fund-table"] tbody tr').length).toBe(4)
        expect(w.find('[data-part="fund-total"]').text()).toContain('6')
    })
    test('page 3: opening sheet totals, turning into cash by month / year, loan statements', async () => {
        const { w } = await mount(OpeningBalance, ['open', 'fund']); await go(w, 'res')
        expect(w.find('[data-v="sheet-assets"]').text()).toBe('886,000')
        expect(w.find('[data-part="sheet-note"]').text()).toContain('Difference')
        expect(w.find('[data-line="collRecv"]').findAll('td').length).toBe(4)
        await w.find('[data-per="year"]').trigger('click'); await flush()
        expect(w.find('[data-line="collRecv"]').findAll('td').length).toBe(2)
        expect(w.find('[data-part="loan-stmt"]').exists()).toBe(true); expect(w.find('[data-part="loan-int"]').exists()).toBe(true)
        expect(w.find('[data-line="end"]').classes()).toContain('tot')
    })
    test('page 3 has no loan statements without loans', async () => {
        fin.ob.loans = []
        const { w } = await mount(OpeningBalance, ['open', 'fund']); await go(w, 'res')
        expect(w.find('[data-part="loan-stmt"]').exists()).toBe(false)
    })
    test('Arabic labels and right-to-left months', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mount(OpeningBalance, ['open', 'fund'])
        expect(w.text()).toContain('الميزانية الافتتاحية')
        expect(w.find('[data-item="recv"]').text()).toContain('ذمم العملاء')
    })
})

describe('Steps/Statements.vue', () => {
    test('income statement by month with totals; pct row has no total; sub and total rows are marked', async () => {
        const { w } = await mount(Statements, ['stm'])
        expect(w.find('[data-line="rev"]').findAll('td').length).toBe(5)
        expect(w.find('[data-line="gm"]').text()).toContain('%'); expect(w.find('[data-line="gm"] [data-v="total"]').text()).toBe('')
        expect(w.find('[data-line="gp"]').classes()).toContain('tot'); expect(w.find('[data-line="cos"]').classes()).toContain('sub')
        expect(w.find('[data-line="rev"] [data-v="total"]').text()).toBe('2')
        expect(w.find('[data-line="rev"]').text()).toContain('-2')
        expect(w.find('[data-part="stm-head"]').exists()).toBe(true)
    })
    test('balance sheet and cash flow switch; the balance sheet has no total column', async () => {
        const { w } = await mount(Statements, ['stm'])
        await w.find('[data-which="BS"]').trigger('click'); await flush()
        expect(w.find('[data-stm="BS"]').exists()).toBe(true); expect(w.find('[data-line="cash"] [data-v="total"]').exists()).toBe(false)
        await w.find('[data-which="CF"]').trigger('click'); await flush()
        expect(w.find('[data-line="coll"] [data-v="total"]').exists()).toBe(true); expect(w.find('[data-line="open"] [data-v="total"]').text()).toBe('')
    })
    test('by year shows the yearly columns', async () => {
        const { w } = await mount(Statements, ['stm'])
        await w.find('[data-per="year"]').trigger('click'); await flush()
        expect(w.find('[data-line="rev"]').findAll('td').length).toBe(3)
        expect(w.findAll('thead th')[1].text()).toBe('2026')
    })
    test('the balance badge turns red with the biggest difference', async () => {
        stm = mkStm({ check: [0, 5000, 0] })
        const { w } = await mount(Statements, ['stm'])
        expect(w.find('[data-part="balance-badge"]').classes()).toContain('b-red'); expect(w.find('[data-part="balance-badge"]').text()).toContain('5,000')
    })
    test('KPI strip shows the whole-plan figures and flags a funding need', async () => {
        const { w } = await mount(Statements, ['stm'])
        expect(w.find('[data-tile="rev"]').text()).toContain('1.00'); expect(w.find('[data-tile="peak"]').classes()).toContain('warn')
        expect(w.find('[data-tile="check"]').text()).toContain('Balances')
    })
    test('Arabic names', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mount(Statements, ['stm'])
        expect(w.find('[data-line="rev"]').text()).toContain('الإيرادات')
    })
})

describe('Show.vue — steps 11 and 12', () => {
    const mountShow = async (step) => {
        const w = keep(openPage(Show, { study: { id: 1, name: 'S', scenario: 'base', start_ym: '2026-01', months: 3, status: 'active' }, can: { edit: true }, step }, { attachTo: document.body }))
        await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        return w
    }
    test('step 11 asks for open + fund and shows the opening balance', async () => {
        const w = await mountShow('open')
        expect(w.find('[data-part="opening"]').exists()).toBe(true)
        expect(axios.post.mock.calls.some((c) => JSON.stringify(c[1].parts) === JSON.stringify(['fund', 'open']))).toBe(true)
    })
    test('step 12 asks only for stm and shows the statements', async () => {
        const w = await mountShow('stm')
        expect(w.find('[data-part="statements"]').exists()).toBe(true)
        expect(axios.post.mock.calls.some((c) => JSON.stringify(c[1].parts) === JSON.stringify(['stm']))).toBe(true)
    })
})
