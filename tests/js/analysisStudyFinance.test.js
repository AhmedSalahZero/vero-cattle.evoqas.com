// ══════════════════════════════════════════════════════════════════
//  analysisStudyFinance.test.js
//
//  Financial Studies, phase F4 — steps 8 (Manpower), 9 (Expenses) and 10 (CAPEX & Fixed Assets):
//    finEdit.js · useFinDoc.js · Steps/Manpower.vue · Steps/Expenses.vue · Steps/CapexAssets.vue · Fields/ScheduleEditor.vue · FinToolbar.vue · Show.vue
//
//  Protects:
//   • the finance document loads, is calculated by the server (only the parts the open page shows), saves as the user types, and reports a conflict;
//   • V8's editing rules: hires blank/0 delete, method change resets advance terms, one-time gets a month, land is never depreciated, add/remove rows;
//   • each page shows its settings, rows, tiles, charts, month table and totals, and nothing is calculated in the browser;
//   • a user who may only view can change nothing and nothing is sent; Arabic and English both work.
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
import Manpower from '../../resources/js/Pages/Analysis/Studies/Steps/Manpower.vue'
import Expenses from '../../resources/js/Pages/Analysis/Studies/Steps/Expenses.vue'
import CapexAssets from '../../resources/js/Pages/Analysis/Studies/Steps/CapexAssets.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))
vi.mock('../../resources/js/Components/Analysis/ApChart.vue', () => ({
    default: { name: 'ApChart', props: ['kind', 'labels', 'series', 'unit', 'digits', 'plain'], template: '<div class="chart-stub" :data-kind="kind"></div>' },
}))

// ── fixtures ──────────────────────────────────────────────────────
const MONTHS = ['2026-01', '2026-02', '2026-03']
const mkFin = (o = {}) => ({
    v: 2, infl: 5, sal: { oncost: 20, raise: 10, raiseMonth: 3 },
    man: [{ cc: 'Operations', title: 'Worker', head: 4, sal: 8000, hire: { '2026-02': 2 } }, { cc: 'General', title: 'Manager', head: 1, sal: 20000, hire: [] }],
    exp: [
        { etype: 'General', cat: 'Rent', name: 'Office', method: 'fixed', amt: 6000, ym: '', n: 1, terms: 'monthly', custom: [{ p: 1, d: 30 }] },
        { etype: 'Marketing', cat: 'Ads', name: 'Launch', method: 'once', amt: 30000, ym: '2026-02', n: 3, terms: 'monthly', custom: [{ p: 1, d: 30 }] },
    ],
    cap: [
        { name: 'Pen', cls: 'Buildings and pens', ym: '2026-01', cost: 900000, life: 10, method: 'sl', salv: 10, terms: 'inst', custom: [{ p: 1, d: 30 }],
          inst: { down: 0.2, n: 4, iv: 'q', int: 12 }, loan: { rate: 18, months: 36, grace: 0, method: 'equal' }, eqPct: 20, disp: '', proceeds: 0 },
        { name: 'Plot', cls: 'Land', ym: '2026-02', cost: 2000000, life: 0, method: 'none', salv: 0, terms: 'custom', custom: [{ p: 0.4, d: 10 }, { p: 0.6, d: 40 }],
          inst: { down: 0.2, n: 4, iv: 'q', int: 0 }, loan: { rate: 18, months: 36, grace: 0, method: 'equal' }, eqPct: 20, disp: '', proceeds: 0 },
    ],
    loans: [], eq: [], ob: {}, fac: {}, tax: {}, basis: [], ...o,
})
const mkMeta = (o = {}) => ({ months: MONTHS, scen: 'base', noOpen: false, onceInfo: { 1: { state: 'ok', perMonth: 10000, from: '2026-02', to: '2026-04', months: 3, spills: true } }, ...o })
const mkMan = () => ({
    tiles: { pay: 1500000, first: 5, last: 7, delta: 2, payPct: 12.5 },
    rows: MONTHS.map((ym, i) => ({ ym, hc: 5 + i, o: 40000 + i, s: 0, g: 24000, t: 64000 + i, pos: 8.5 })),
    totals: { o: 120003, s: 0, g: 72000, t: 192003 }, pay: {}, headsBy: {},
})
const mkExp = () => ({
    tiles: { total: 2400000, byType: { COGS: 1000000, Marketing: 400000, Sales: 0, General: 1000000 }, paid: 2300000, preEnd: 50000, apEnd: 60000 },
    rows: MONTHS.map((ym, i) => ({ ym, c: 1, m: 2, s: 3, g: 4, t: 10 + i, pd: 9, pre: 8, ap: 7, bl: 6, pos: null })),
    totals: { c: 3, m: 6, s: 9, g: 12, t: 33, pd: 27 },
})
const mkCap = () => ({
    tiles: { capex: 2900000, paid: 1000000, owedEnd: 1900000, dep: 70000, proceeds: 0, nbvEnd: 2830000 },
    rows: MONTHS.map((ym, i) => ({ ym, cx: 100 + i, pd: 50, ap: 40, ii: i ? 5 : null, pr: 0, gl: i === 2 ? -7 : null, dp: 9, gr: 1000, ad: 20, nb: 980 })),
    totals: { cx: 303, pd: 150, ii: 10, pr: 0, gl: -7, dp: 27 },
})
let fin = mkFin(); let meta = mkMeta()
const loadBody = (o = {}) => ({ fin, version: 3, seeded: false, hasExpenses: true, calc: { meta }, ...o })

const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
const ROUTE = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    fin = mkFin(); meta = mkMeta()
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockImplementation((u) => Promise.resolve({ data: u.includes('ap.studies.fin') ? loadBody() : { plan: { v: 1, types: [], growth: {}, scenarios: {}, feed: { items: [] }, open: [], basis: [] }, version: 1, calc: { months: MONTHS, types: [], totals: {}, cost: [], bought: [] } } }))
    axios.post.mockImplementation((u, b) => Promise.resolve({ data: { meta, ...(b?.parts?.includes('man') ? { man: mkMan() } : {}), ...(b?.parts?.includes('exp') ? { exp: mkExp() } : {}), ...(b?.parts?.includes('cap') ? { cap: mkCap() } : {}) } }))
    axios.put.mockResolvedValue({ data: { version: 4 } })
    globalThis.route = ROUTE
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

const calcs = () => axios.post.mock.calls.filter((c) => c[0].includes('fin.calc'))
const loaded = async (canEdit = true, parts = []) => { const d = useFinDoc(1, canEdit); d.setParts(parts); await d.load(); await flush(); return d }
const mountPage = async (Comp, part, canEdit = true) => {
    const doc = await loaded(canEdit, [part])
    await vi.advanceTimersByTimeAsync(0); await flush()
    const w = keep(openPage(Comp, { doc, canEdit }, { attachTo: document.body }))
    await flush()
    return { w, doc }
}
const typeInto = async (el, v) => { el.element.value = v; await el.trigger('input'); await el.trigger('change'); await flush() }
const txt = (w, sel) => w.find(sel).text()

// ══════════════════════════════════════════════════════════════════
describe('finEdit.js — the V8 editing rules', () => {
    test('a hire of 0 or blank removes the month; a number is kept as whole people', () => {
        const r = { hire: { '2026-02': 2 } }
        E.setHire(r, '2026-03', '3.4'); expect(r.hire['2026-03']).toBe(3)
        E.setHire(r, '2026-02', 0); expect(r.hire['2026-02']).toBeUndefined()
        E.setHire(r, '2026-03', ''); expect(r.hire).toEqual({})
    })

    test('a hire list that came as [] from the server can take months', () => {
        const r = { hire: [] }
        E.setHire(r, '2026-01', 2)
        expect(r.hire['2026-01']).toBe(2)
    })

    test('changing an expense to one-time or per-head drops advance terms to monthly; one-time gets the first month', () => {
        const e = { method: 'fixed', terms: 'q', ym: '', n: 0 }
        E.setExpMethod(e, 'once', '2026-01')
        expect(e).toMatchObject({ method: 'once', terms: 'monthly', ym: '2026-01', n: 1 })
        const g = { method: 'fixed', terms: 'a' }
        E.setExpMethod(g, 'perHead', '2026-01')
        expect(g.terms).toBe('monthly')
        const h = { method: 'fixed', terms: 'custom' }
        E.setExpMethod(h, 'pctSales'); expect(h.terms).toBe('custom')
    })

    test('advance terms are offered to fixed amounts only', () => {
        expect(E.termsFor({ method: 'fixed' })).toEqual(['monthly', 'q', 's', 'a', 'custom'])
        expect(E.termsFor({ method: 'once' })).toEqual(['monthly', 'custom'])
    })

    test('land is never depreciated: depreciation none, salvage 0', () => {
        const a = { cls: 'Machinery and vehicles', method: 'sl', salv: 10 }
        E.setAssetClass(a, 'Land')
        expect(a).toMatchObject({ cls: 'Land', method: 'none', salv: 0 })
        const b = { cls: 'Land', method: 'none', salv: 0 }
        E.setAssetClass(b, 'Buildings and pens'); expect(b.method).toBe('none')   // switching away does not invent a method
    })

    test('new rows start with V8 defaults', () => {
        const f = { man: [], exp: [], cap: [] }
        E.addPosition(f); E.addExpense(f); E.addAsset(f, '2026-01')
        expect(f.man[0]).toEqual({ cc: 'Operations', title: '', head: 0, sal: 0, hire: {} })
        expect(f.exp[0]).toMatchObject({ etype: 'General', method: 'fixed', terms: 'monthly', n: 1 })
        expect(f.cap[0]).toMatchObject({ cls: 'Machinery and vehicles', ym: '2026-01', life: 5, method: 'sl', terms: 'cash', eqPct: 20, inst: { down: 0.2, n: 4, iv: 'q', int: 0 }, loan: { rate: 18, months: 36, grace: 0, method: 'equal' } })
    })

    test('share totals are in percent', () => {
        expect(E.shareTotal([{ p: 0.4 }, { p: 0.6 }])).toBe(100)
        expect(E.shareTotal([{ p: 0.333 }])).toBe(33.3)
        expect(E.shareTotal([])).toBe(0)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('useFinDoc.js', () => {
    test('loads the document, keeps empty hire maps usable and shows it as saved', async () => {
        const d = await loaded()
        expect(d.fin.value.man[1].hire).toEqual({})
        expect(Array.isArray(d.fin.value.man[1].hire)).toBe(false)
        expect(d.version.value).toBe(3)
        expect(d.hasExpenses.value).toBe(true)
        expect(d.status.value).toBe('saved')
        expect(d.meta.value.months).toEqual(MONTHS)
    })

    test('asks the server only for the parts the page shows and sends the document as it is on the screen', async () => {
        const d = await loaded(true, ['exp']); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(d.exp.value.tiles.total).toBe(2400000)
        expect(d.man.value).toBeNull()
        expect(calcs()[0][1].parts).toEqual(['exp'])
        expect(calcs()[0][1].fin.exp[0].name).toBe('Office')
    })

    test('leaving a part drops its figures', async () => {
        const d = await loaded(true, ['man']); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(d.man.value).not.toBeNull()
        d.setParts(['cap']); await vi.advanceTimersByTimeAsync(300); await flush()
        expect(d.man.value).toBeNull(); expect(d.cap.value).not.toBeNull()
    })

    test('a change is calculated after 250 ms and saved after 700 ms with the version it was loaded at', async () => {
        const d = await loaded(true, ['man']); await vi.advanceTimersByTimeAsync(0); await flush()
        const before = calcs().length
        d.set('sal.oncost', 25)
        expect(d.status.value).toBe('unsaved')
        await vi.advanceTimersByTimeAsync(260); await flush()
        expect(calcs().length).toBe(before + 1)
        expect(axios.put).not.toHaveBeenCalled()
        await vi.advanceTimersByTimeAsync(500); await flush()
        expect(axios.put).toHaveBeenCalledTimes(1)
        expect(axios.put.mock.calls[0][0]).toBe('/ap.studies.doc.save/1/fin')
        expect(axios.put.mock.calls[0][1]).toMatchObject({ version: 3, payload: { sal: { oncost: 25 } } })
        expect(d.version.value).toBe(4)
        expect(d.status.value).toBe('saved')
    })

    test('a viewer changes nothing and sends nothing', async () => {
        const d = await loaded(false)
        d.set('infl', 9); await vi.advanceTimersByTimeAsync(2000); await flush()
        expect(axios.put).not.toHaveBeenCalled()
        expect(d.status.value).toBe('view')
    })

    test('a 409 marks a conflict and stops saving', async () => {
        axios.put.mockRejectedValueOnce({ response: { status: 409, data: { version: 9 } } })
        const d = await loaded()
        d.set('infl', 9); await vi.advanceTimersByTimeAsync(800); await flush()
        expect(d.status.value).toBe('conflict')
        expect(d.version.value).toBe(9)
        d.set('infl', 10); await vi.advanceTimersByTimeAsync(800); await flush()
        expect(axios.put).toHaveBeenCalledTimes(1)
    })

    test('rebuild replaces the document and the version', async () => {
        const d = await loaded()
        axios.post.mockResolvedValueOnce({ data: { fin: mkFin({ exp: [] }), version: 5, calc: { meta } } })
        await d.reseed()
        expect(d.fin.value.exp).toEqual([])
        expect(d.version.value).toBe(5)
        expect(d.seeded.value).toBe(true)
        expect(axios.post.mock.calls.at(-1)[0]).toBe('/ap.studies.fin.reseed/1')
    })

    test('a load failure shows the message', async () => {
        axios.get.mockRejectedValueOnce({ response: { data: { message: 'Nope' } } })
        const d = useFinDoc(1, true); await d.load()
        expect(d.error.value).toBe('Nope')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Steps/Manpower.vue', () => {
    test('shows pay settings, positions, hires grid and results from the server', async () => {
        const { w } = await mountPage(Manpower, 'man')
        expect(w.find('[data-field="oncost"]').element.value).toBe('20')
        expect(w.find('[data-field="raise-month"]').element.value).toBe('3')
        expect(w.findAll('[data-part="positions"] tbody tr')).toHaveLength(2)
        expect(w.findAll('[data-part="hires"] tbody tr')).toHaveLength(2)
        expect(w.find('[data-part="hires"] [data-cell="hire"]').element.value).toBe('0')
        expect(w.findAll('[data-part="hires"] [data-cell="hire"]')[1].element.value).toBe('2')
        expect(txt(w, '[data-tile="pay"]')).toContain('1.50')
        expect(txt(w, '[data-tile="paypct"]')).toContain('12.5%')
        expect(w.findAll('[data-part="month-table"] tbody tr[data-month]')).toHaveLength(3)
        expect(txt(w, '[data-part="month-total"]')).toContain('192,003')
        expect(w.find('.chart-stub').exists()).toBe(true)
    })

    test('typing a salary or the on-cost updates the document and asks for new figures', async () => {
        const { w, doc } = await mountPage(Manpower, 'man')
        await typeInto(w.find('[data-row="0"] [data-field="sal"]'), '9,500')
        expect(doc.fin.value.man[0].sal).toBe(9500)
        await typeInto(w.find('[data-field="oncost"]'), '30')
        expect(doc.fin.value.sal.oncost).toBe(30)
        await typeInto(w.find('[data-field="oncost"]'), '250')                       // above 200 is refused
        expect(doc.fin.value.sal.oncost).toBe(30)
        await w.find('[data-field="raise-month"]').setValue('5')
        expect(doc.fin.value.sal.raiseMonth).toBe(5)
        await vi.advanceTimersByTimeAsync(300)
        expect(calcs().length).toBeGreaterThan(1)
    })

    test('a hire is typed per month and 0 removes it', async () => {
        const { w, doc } = await mountPage(Manpower, 'man')
        await typeInto(w.find('[data-hire-row="0"] [data-cell="hire"]'), '3')
        expect(doc.fin.value.man[0].hire['2026-01']).toBe(3)
        await typeInto(w.find('[data-hire-row="0"] [data-cell="hire"]'), '0')
        expect(doc.fin.value.man[0].hire['2026-01']).toBeUndefined()
    })

    test('add and remove a position', async () => {
        const { w, doc } = await mountPage(Manpower, 'man')
        await w.find('[data-act="add-position"]').trigger('click')
        expect(doc.fin.value.man).toHaveLength(3)
        await w.findAll('[data-act="remove-position"]')[0].trigger('click')
        expect(doc.fin.value.man).toHaveLength(2)
        expect(doc.fin.value.man[0].title).toBe('Manager')
    })

    test('no positions shows the plain note and no hires grid', async () => {
        fin = mkFin({ man: [] })
        const { w } = await mountPage(Manpower, 'man')
        expect(w.find('[data-part="no-positions"]').exists()).toBe(true)
        expect(w.find('[data-part="hires"]').exists()).toBe(false)
    })

    test('a viewer: every box is disabled, no add or remove', async () => {
        const { w } = await mountPage(Manpower, 'man', false)
        expect(w.findAll('input,select').every((el) => el.element.disabled)).toBe(true)
        expect(w.find('[data-act="add-position"]').exists()).toBe(false)
        expect(w.find('[data-act="remove-position"]').exists()).toBe(false)
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(Manpower, 'man')
        expect(txt(w, '[data-part="pay-settings"]')).toContain('إعدادات الأجور')
        expect(txt(w, '[data-tile="pay"]')).toContain('إجمالي الأجور')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Steps/Expenses.vue', () => {
    test('shows the lines, the one-time panel with the server wording, tiles and totals', async () => {
        const { w } = await mountPage(Expenses, 'exp')
        expect(w.find('[data-field="infl"]').element.value).toBe('5')
        expect(w.findAll('[data-part="lines"] tr[data-row]')).toHaveLength(2)
        expect(w.find('[data-once="1"]').exists()).toBe(true)
        expect(w.find('[data-once="0"]').exists()).toBe(false)
        expect(txt(w, '[data-once="1"] [data-part="once-info"]')).toContain('10,000 per month')
        expect(txt(w, '[data-once="1"] [data-part="once-info"]')).toContain('continues after the plan')
        expect(txt(w, '[data-tile="total"]')).toContain('2.40')
        expect(w.findAll('[data-part="month-table"] tbody tr[data-month]')).toHaveLength(3)
        expect(txt(w, '[data-part="month-total"]')).toContain('33')
    })

    test('a one-time line with no month asks to choose one', async () => {
        meta = mkMeta({ onceInfo: { 1: { state: 'choose' } } })
        const { w } = await mountPage(Expenses, 'exp')
        expect(txt(w, '[data-part="once-info"]')).toContain('Choose the month')
    })

    test('advance terms are listed for a fixed line only', async () => {
        const { w } = await mountPage(Expenses, 'exp')
        expect(w.findAll('[data-row="0"] [data-field="terms"] option')).toHaveLength(5)
        expect(w.findAll('[data-row="1"] [data-field="terms"] option')).toHaveLength(2)
    })

    test('changing the method resets advance terms and opens a one-time month', async () => {
        const { w, doc } = await mountPage(Expenses, 'exp')
        await w.find('[data-row="0"] [data-field="terms"]').setValue('q')
        expect(doc.fin.value.exp[0].terms).toBe('q')
        await w.find('[data-row="0"] [data-field="method"]').setValue('once')
        expect(doc.fin.value.exp[0]).toMatchObject({ method: 'once', terms: 'monthly', ym: '2026-01' })
        await flush()
        expect(w.find('[data-once="0"]').exists()).toBe(true)
    })

    test('typing amount, name and the one-time month and spread', async () => {
        const { w, doc } = await mountPage(Expenses, 'exp')
        await typeInto(w.find('[data-row="0"] [data-field="amt"]'), '7000')
        expect(doc.fin.value.exp[0].amt).toBe(7000)
        await typeInto(w.find('[data-row="0"] [data-field="name"]'), 'Head office')
        expect(doc.fin.value.exp[0].name).toBe('Head office')
        await w.find('[data-once="1"] [data-field="once-ym"]').setValue('2026-03')
        expect(doc.fin.value.exp[1].ym).toBe('2026-03')
        await typeInto(w.find('[data-once="1"] [data-field="once-n"]'), '6')
        expect(doc.fin.value.exp[1].n).toBe(6)
    })

    test('customized terms open a schedule that can be edited, grown and shrunk', async () => {
        const { w, doc } = await mountPage(Expenses, 'exp')
        await w.find('[data-row="0"] [data-field="terms"]').setValue('custom')
        expect(w.find('[data-schedule="0"]').exists()).toBe(true)
        expect(txt(w, '[data-part="share-total"]')).toContain('100%')
        await typeInto(w.find('[data-schedule="0"] [data-field="share-p"]'), '50')
        expect(doc.fin.value.exp[0].custom[0].p).toBe(0.5)
        expect(txt(w, '[data-part="share-total"]')).toContain('should be 100%')
        await w.find('[data-act="add-share"]').trigger('click')
        expect(doc.fin.value.exp[0].custom).toHaveLength(2)
        await w.findAll('[data-act="remove-share"]')[0].trigger('click')
        expect(doc.fin.value.exp[0].custom).toHaveLength(1)
        expect(w.find('[data-act="remove-share"]').exists()).toBe(false)           // the last line stays
    })

    test('add and remove an expense', async () => {
        const { w, doc } = await mountPage(Expenses, 'exp')
        await w.find('[data-act="add-expense"]').trigger('click')
        expect(doc.fin.value.exp).toHaveLength(3)
        await w.findAll('[data-act="remove-expense"]')[0].trigger('click')
        expect(doc.fin.value.exp[0].name).toBe('Launch')
    })

    test('a viewer cannot change anything', async () => {
        const { w } = await mountPage(Expenses, 'exp', false)
        expect(w.findAll('input,select').every((el) => el.element.disabled)).toBe(true)
        expect(w.find('[data-act="add-expense"]').exists()).toBe(false)
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(Expenses, 'exp')
        expect(txt(w, '[data-tile="total"]')).toContain('إجمالي المصروفات')
        expect(txt(w, '[data-part="once-info"]')).toContain('شهرياً')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Steps/CapexAssets.vue', () => {
    test('shows the assets, tiles, month table and totals', async () => {
        const { w } = await mountPage(CapexAssets, 'cap')
        expect(w.findAll('[data-part="assets"] tr[data-row]')).toHaveLength(2)
        expect(txt(w, '[data-tile="capex"]')).toContain('2.90')
        expect(txt(w, '[data-tile="nbv"]')).toContain('2.83')
        expect(w.findAll('[data-part="month-table"] tbody tr[data-month]')).toHaveLength(3)
        expect(txt(w, '[data-part="month-total"]')).toContain('303')
    })

    test('land has no life, depreciation or salvage to type', async () => {
        const { w } = await mountPage(CapexAssets, 'cap')
        for (const f of ['life', 'method', 'salv']) expect(w.find(`[data-row="1"] [data-field="${f}"]`).element.disabled).toBe(true)
        expect(w.find('[data-row="0"] [data-field="life"]').element.disabled).toBe(false)
    })

    test('choosing Land switches depreciation off', async () => {
        const { w, doc } = await mountPage(CapexAssets, 'cap')
        await w.find('[data-row="0"] [data-field="cls"]').setValue('Land')
        expect(doc.fin.value.cap[0]).toMatchObject({ cls: 'Land', method: 'none', salv: 0 })
    })

    test('typing cost, life and the sale month and proceeds', async () => {
        const { w, doc } = await mountPage(CapexAssets, 'cap')
        await typeInto(w.find('[data-row="0"] [data-field="cost"]'), '1,000,000')
        expect(doc.fin.value.cap[0].cost).toBe(1000000)
        await typeInto(w.find('[data-row="0"] [data-field="life"]'), '8')
        expect(doc.fin.value.cap[0].life).toBe(8)
        expect(w.find('[data-row="0"] [data-field="proceeds"]').element.disabled).toBe(true)     // no sale month yet
        await w.find('[data-row="0"] [data-field="disp"]').setValue('2026-03')
        await flush()
        expect(w.find('[data-row="0"] [data-field="proceeds"]').element.disabled).toBe(false)
        await typeInto(w.find('[data-row="0"] [data-field="proceeds"]'), '400000')
        expect(doc.fin.value.cap[0].proceeds).toBe(400000)
    })

    test('installment terms: down payment shows in percent and is kept as a fraction', async () => {
        const { w, doc } = await mountPage(CapexAssets, 'cap')
        await w.find('[data-row="0"] [data-act="edit-terms"]').trigger('click')
        expect(w.find('[data-terms="0"] [data-part="terms-inst"]').exists()).toBe(true)
        expect(w.find('[data-field="inst-down"]').element.value).toBe('20')
        await typeInto(w.find('[data-field="inst-down"]'), '30')
        expect(doc.fin.value.cap[0].inst.down).toBe(0.3)
        await typeInto(w.find('[data-field="inst-n"]'), '6')
        expect(doc.fin.value.cap[0].inst.n).toBe(6)
        await w.find('[data-field="inst-iv"]').setValue('m')
        expect(doc.fin.value.cap[0].inst.iv).toBe('m')
        await typeInto(w.find('[data-field="inst-int"]'), '15')
        expect(doc.fin.value.cap[0].inst.int).toBe(15)
    })

    test('customized terms edit the schedule', async () => {
        const { w, doc } = await mountPage(CapexAssets, 'cap')
        await w.find('[data-row="1"] [data-act="edit-terms"]').trigger('click')
        expect(w.findAll('[data-terms="1"] [data-row="share"]')).toHaveLength(2)
        expect(txt(w, '[data-part="share-total"]')).toContain('100%')
        await typeInto(w.findAll('[data-terms="1"] [data-field="share-d"]')[1], '60')
        expect(doc.fin.value.cap[1].custom[1].d).toBe(60)
    })

    test('loan terms: equity %, rate, months, grace, method, and the note that the loan comes in a later step', async () => {
        const { w, doc } = await mountPage(CapexAssets, 'cap')
        await w.find('[data-row="0"] [data-field="terms"]').setValue('loan')
        await flush()
        expect(w.find('[data-terms="0"] [data-part="terms-loan"]').exists()).toBe(true)
        expect(w.find('[data-note="loan-later"]').exists()).toBe(true)
        await typeInto(w.find('[data-field="eq-pct"]'), '35')
        expect(doc.fin.value.cap[0].eqPct).toBe(35)
        await typeInto(w.find('[data-field="loan-rate"]'), '21')
        await typeInto(w.find('[data-field="loan-months"]'), '48')
        await typeInto(w.find('[data-field="loan-grace"]'), '6')
        await w.find('[data-field="loan-method"]').setValue('annuity')
        // installment interval: monthly unless chosen, and "bullet at the end" is not offered any more
        const methods = w.find('[data-field="loan-method"]').findAll('option').map(o => o.element.value)
        expect(methods).toEqual(['equal', 'annuity'])
        await w.find('[data-field="loan-iv"]').setValue('q')
        expect(doc.fin.value.cap[0].loan).toEqual({ rate: 21, months: 48, grace: 6, method: 'annuity', iv: 'q' })
    })

    test('cash terms have no terms panel', async () => {
        const { w } = await mountPage(CapexAssets, 'cap')
        await w.find('[data-row="0"] [data-field="terms"]').setValue('cash')
        await flush()
        expect(w.find('[data-terms="0"]').exists()).toBe(false)
    })

    test('add opens its terms row and starts with V8 defaults; remove drops it', async () => {
        const { w, doc } = await mountPage(CapexAssets, 'cap')
        await w.find('[data-act="add-asset"]').trigger('click')
        expect(doc.fin.value.cap).toHaveLength(3)
        expect(doc.fin.value.cap[2]).toMatchObject({ ym: '2026-01', terms: 'cash', life: 5 })
        await w.findAll('[data-act="remove-asset"]')[0].trigger('click')
        expect(doc.fin.value.cap[0].name).toBe('Plot')
    })

    test('a viewer cannot change anything', async () => {
        const { w } = await mountPage(CapexAssets, 'cap', false)
        expect(w.findAll('input,select').every((el) => el.element.disabled)).toBe(true)
        expect(w.find('[data-act="add-asset"]').exists()).toBe(false)
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(CapexAssets, 'cap')
        expect(txt(w, '[data-tile="capex"]')).toContain('أصول مشتراة')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Show.vue — steps 8, 9 and 10 inside the study', () => {
    const study = (o = {}) => ({ id: 1, name: 'Base plan', notes: null, status: 'draft', scenario: 'base', start_ym: '2026-01', end_ym: '2026-03', months: 3, docs: {}, ...o })
    const props = (o = {}) => ({ company: { id: 5, name_en: 'D', name_ar: 'د' }, study: study(), step: 'assump', can: { create: true, edit: true, delete: true }, lengths: [12, 24], multiple: false, launcherUrl: '/l', ...o })
    const mountShow = async (o) => { const w = keep(openPage(Show, props(o), { attachTo: document.body })); await flush(); return w }

    test.each([['man', 'manpower', 'man'], ['exp', 'expenses', 'exp'], ['cap', 'capex', 'cap']])('step %s shows its page and asks only for its figures', async (step, part, key) => {
        const w = await mountShow({ step })
        expect(w.find(`[data-part="${part}"]`).exists()).toBe(true)
        expect(calcs().some((c) => JSON.stringify(c[1].parts) === JSON.stringify([key]))).toBe(true)
        expect(w.find('[data-part="fin-toolbar"]').exists()).toBe(true)
    })

    test('the plan is not loaded for a finance step and the finance document is not loaded for a plan step', async () => {
        await mountShow({ step: 'man' })
        expect(axios.get.mock.calls.map((c) => c[0])).toEqual(['/ap.studies.fin/1'])
        axios.get.mockClear()
        await mountShow({ step: 'assump' })
        expect(axios.get.mock.calls.map((c) => c[0])).toEqual(['/ap.studies.plan/1'])
    })

    test('opening a finance step later loads the document once', async () => {
        const w = await mountShow({ step: 'assump' })
        await w.find('[data-step="exp"]').trigger('click'); await flush()
        await w.find('[data-step="cap"]').trigger('click'); await flush()
        expect(axios.get.mock.calls.filter((c) => c[0].includes('ap.studies.fin'))).toHaveLength(1)
    })

    test('the no-opening-herd note leads to the Purchase Plan', async () => {
        meta = mkMeta({ noOpen: true })
        const w = await mountShow({ step: 'man' })
        expect(w.find('[data-note="no-open-herd"]').exists()).toBe(true)
        await w.find('[data-act="go-buy"]').trigger('click'); await flush()
        expect(w.find('[data-part="purchase-plan"]').exists()).toBe(true)
    })

    test('rebuild asks first and then rebuilds', async () => {
        const w = await mountShow({ step: 'exp' })
        await w.find('[data-act="rebuild"]').trigger('click')
        expect(w.find('[data-part="rebuild-confirm"]').exists()).toBe(true)
        expect(axios.post.mock.calls.some((c) => c[0].includes('reseed'))).toBe(false)
        axios.post.mockResolvedValueOnce({ data: { fin: mkFin({ exp: [] }), version: 6, calc: { meta } } })
        await w.find('[data-act="confirm"]').trigger('click'); await flush()
        expect(axios.post.mock.calls.some((c) => c[0] === '/ap.studies.fin.reseed/1')).toBe(true)
    })

    test('a viewer has no rebuild button and the page is read only', async () => {
        const w = await mountShow({ step: 'exp', can: { create: false, edit: false, delete: false } })
        expect(w.find('[data-act="rebuild"]').exists()).toBe(false)
        expect(w.find('[data-part="lines"] [data-field="amt"]').element.disabled).toBe(true)
    })

    test('changing the plan bar reloads the finance document, as the months have changed', async () => {
        const w = await mountShow({ step: 'man' })
        axios.get.mockClear()
        await w.setProps({ study: study({ months: 6 }) }); await flush()
        expect(axios.get.mock.calls.map((c) => c[0])).toEqual(['/ap.studies.fin/1'])
    })

    test('a load error is shown', async () => {
        axios.get.mockRejectedValue({ response: { data: { message: 'Broken' } } })
        const w = await mountShow({ step: 'man' })
        expect(w.find('[data-part="fin-error"]').text()).toBe('Broken')
    })

    test('the pager moves between 8, 9 and 10', async () => {
        const w = await mountShow({ step: 'exp' })
        await w.find('[data-act="next"]').trigger('click'); await flush()
        expect(w.find('[data-part="capex"]').exists()).toBe(true)
        await w.find('[data-act="prev"]').trigger('click'); await w.find('[data-act="prev"]').trigger('click'); await flush()
        expect(w.find('[data-part="manpower"]').exists()).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  Two charts side by side on Manpower, Expenses and CAPEX (as in V8)
// ══════════════════════════════════════════════════════════════════
describe('Manpower, Expenses and CAPEX — two charts beside each other', () => {
    const charts = (w) => w.findAllComponents({ name: 'ApChart' })
    const names = (c) => c.props('series').map((s) => s.name)

    test('Manpower: pay by cost centre, then people on the payroll, in one two-column grid', async () => {
        const { w } = await mountPage(Manpower, 'man')
        expect(w.findAll('[data-part="charts"].dgrid.two > .card')).toHaveLength(2)
        expect(w.find('[data-chart="pay"]').exists()).toBe(true)
        expect(w.find('[data-chart="people"] h4').text()).toBe('People on the payroll')
        const [a, b] = charts(w)
        expect(a.props('kind')).toBe('group')
        expect(b.props('kind')).toBe('lines')
        expect(names(b)).toEqual(['Operations', 'Sales & Marketing', 'General'])
        expect(b.props('unit')).toBe('people')
    })

    test('Expenses: expenses by type, then expensed against paid in cash', async () => {
        const { w } = await mountPage(Expenses, 'exp')
        expect(w.findAll('[data-part="charts"].dgrid.two > .card')).toHaveLength(2)
        const [a, b] = charts(w)
        expect(a.props('kind')).toBe('group')
        expect(b.props('kind')).toBe('lines')
        expect(names(b)).toEqual(['Expensed', 'Paid in cash'])
        expect(b.props('series')[0].v).toEqual([0.01, 0.011, 0.012])
        expect(b.props('series')[1].v).toEqual([0.009, 0.009, 0.009])
    })

    test('CAPEX: bought, paid and depreciation, then fixed assets at month end (cost and net book value)', async () => {
        const { w } = await mountPage(CapexAssets, 'cap')
        expect(w.findAll('[data-part="charts"].dgrid.two > .card')).toHaveLength(2)
        const [a, b] = charts(w)
        expect(names(a)).toEqual(['Assets bought', 'Paid in cash', 'Depreciation'])
        expect(b.props('kind')).toBe('lines')
        expect(names(b)).toEqual(['Gross cost', 'Net book value'])
        expect(b.props('series')[0].v).toEqual([1, 1, 1])
        expect(b.props('series')[1].v).toEqual([0.98, 0.98, 0.98])
    })

    test('the titles turn Arabic', async () => {
        useLocale().setLocale('ar')
        const { w } = await mountPage(CapexAssets, 'cap')
        await nextTick()
        expect(w.find('[data-chart="at-end"] h4').text()).toContain('الأصول الثابتة في نهاية الشهر')
    })
})
