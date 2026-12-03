// ══════════════════════════════════════════════════════════════════
//  analysisStudyVariance.test.js
//
//  Financial Studies, phase F7 — the Variance page:
//    useVarDoc.js · Fields/VarGrid.vue · Fields/ActInput.vue · Steps/Variance.vue, VarianceIncome.vue, VarianceActuals.vue, VariancePriceVolume.vue · Show.vue
//
//  Protects:
//   • the page asks the server only for the figures of the open sub-page, sends the document as it is on the screen and saves what is typed;
//   • a typed actual figure is stored under the JSON key of its path (the key the server reads) and an empty box removes it;
//   • "fill from the Data tab" copies only the grey hints into empty boxes; "clear this month" removes only that month;
//   • the grids, tiles and effects show the server's figures as they are: the page calculates nothing (year columns, volume effect, averages);
//   • favorable is green and unfavorable red by the line's direction; an empty month shows the way to the Actual figures page;
//   • a viewer sees the same figures and cannot type or save; a conflict is shown; Arabic works.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import axios from 'axios'
import { openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import { useVarDoc, a2key } from '../../resources/js/Pages/Analysis/Studies/useVarDoc.js'
import Variance from '../../resources/js/Pages/Analysis/Studies/Steps/Variance.vue'
import VarianceIncome from '../../resources/js/Pages/Analysis/Studies/Steps/VarianceIncome.vue'
import VarianceActuals from '../../resources/js/Pages/Analysis/Studies/Steps/VarianceActuals.vue'
import VariancePriceVolume from '../../resources/js/Pages/Analysis/Studies/Steps/VariancePriceVolume.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'
import { EXTRA } from '../../resources/js/Pages/Analysis/Studies/steps.js'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))
vi.mock('../../resources/js/Components/Analysis/ApChart.vue', () => ({
    default: { name: 'ApChart', props: ['kind', 'labels', 'series', 'unit', 'digits', 'plain'], template: '<div class="chart-stub" :data-kind="kind" :data-v="JSON.stringify(series.map((x) => x.v))"></div>' },
}))

const MS = ['2026-01', '2026-02', '2026-03']
const row = (id, o = {}) => ({ id, parent: null, label: id, lvl: 0, good: 1, tot: 0, grp: false, noacc: false, d: 0, empty: false,
    plan: [100, 100, 100], act: [120, null, null], v: [20, null, null], acc: [null, null, null],
    yr: [{ y: '2026', n: 1, fp: 300, pa: 100, a: 120, v: 20, pct: 20 }], ...o })
const mkIs = (o = {}) => ({
    rows: [row('rev', { label: 'Revenue: cattle sales', tot: 1, grp: true }), row('rev|Calves', { parent: 'rev', lvl: 1, label: 'Calves' }), row('cos', { good: -1, tot: 1, grp: true, act: [130, null, null], v: [30, null, null], yr: [{ y: '2026', n: 1, fp: 300, pa: 100, a: 130, v: 30, pct: 30 }] })],
    hb: [row('hs', { label: 'Head sold', tot: 1, grp: true, d: 'h' }), row('hw', { label: 'Average sale weight', noacc: true, yr: [{ y: '2026', n: 1, fp: null, pa: 100, a: 110, v: 10, pct: null }] })],
    fb: [row('fe', { label: 'Feed purchased (EGP)', tot: 1, grp: true, good: -1 })],
    isA: [true, false, false], hA: [true, false, false],
    tops: { rev: { a: 120, p: 100, v: 20, pct: 20, eff: 1 }, cos: { a: 130, p: 100, v: 30, pct: 30, eff: -1 }, ebitda: null, ni: { a: 5e6, p: 4e6, v: 1e6, pct: 25, eff: 1 } },
    monthsWithActual: 1, ...o,
})
const mkAct = (o = {}) => ({
    entry: '2026-01', entered: [true, false, false], done: 1, types: ['Calves'], exps: [{ key: 'COGS|Vet|Medicine', etype: 'COGS', label: 'Vet - Medicine' }, { key: 'General|Rent|Office', etype: 'General', label: 'Rent - Office' }, { key: 'Marketing|Ads|Radio', etype: 'Marketing', label: 'Ads - Radio' }],
    feed: [{ id: 'f1', name: 'Hay', uom: 'ton' }], fallback: { [a2key(['h', 'Calves', 'sh'])]: 8, [a2key(['h', 'Calves', 'skg'])]: 3200 }, herd: { Calves: { avg: 400, ppk: 125.5 } }, ...o,
})
const mkLine = (k, m, y) => ({ k, m, y })
const eff = (a, p, v, pct, e, n = 1) => ({ a, p, v, pct, eff: e, n })
const mkAn = (o = {}) => ({
    has: true, first: '2026-01', last: '2026-03', monthsWithActual: 2, mi: 1, month: '2026-02', ytd: [0, 1], months: ['2026-01', '2026-02'], mark: [true, true, false],
    lines: ['bought', 'sold', 'saleW', 'adg', 'died', 'mortRate', 'sellPpk', 'buyPpk', 'feed', 'rev', 'cos', 'gp', 'sm', 'ga', 'ebitda', 'ni', 'cash'].map((k) => mkLine(k, eff(110, 100, 10, 10, k === 'cos' ? -1 : 1), eff(210, 200, 10, 5, k === 'cos' ? -1 : 1))),
    pvm: { m: { plan: 1000, head: 50, weight: -20, price: 30, act: 1060, volume: 30, n: 1 }, y: { plan: 2000, head: 80, weight: 10, price: -40, act: 2050, volume: 90, n: 2 } },
    byMonth: ['sold', 'rev', 'gp', 'ebitda', 'ni', 'cash'].map((k) => ({ k, cells: [{ v: 5, eff: 1 }, { v: -7, eff: -1 }] })),
    series: { rev: { months: ['2026-01', '2026-02'], act: [1e6, 2e6], plan: [9e5, 2.1e6] }, ni: null }, ...o,
})
const mkVar = (o = {}) => ({ month: null, over: [], notes: [], sample: false, a2: [], open: [], view: 'month', entry: null, ln: [], nl: [], ...o })

let state
const calcOf = (b) => {
    const parts = b?.parts || []
    return { ms: MS, ...(parts.includes('is') ? { is: state.is } : {}), ...(parts.includes('act') ? { act: state.act } : {}), ...(parts.includes('an') ? { an: state.an } : {}) }
}
const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    state = { is: mkIs(), act: mkAct(), an: mkAn(), var: mkVar(), hasData: true }
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockImplementation(() => Promise.resolve({ data: { var: state.var, version: 0, hasData: state.hasData, calc: { ms: MS } } }))
    axios.post.mockImplementation((u, b) => Promise.resolve({ data: calcOf(b) }))
    axios.put.mockResolvedValue({ data: { version: 1 } })
    globalThis.route = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

async function loaded(parts, canEdit = true) {
    const d = useVarDoc(1, canEdit)
    d.setParts(parts)
    await d.load(); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
    return d
}
const mountPage = async (C, parts, canEdit = true) => {
    const doc = await loaded(parts, canEdit)
    const w = keep(openPage(C, { doc, canEdit }, { attachTo: document.body })); await flush()
    return { w, doc }
}
const calcBodies = () => axios.post.mock.calls.filter((c) => String(c[0]).includes('var.calc')).map((c) => c[1])
const saves = () => axios.put.mock.calls

describe('the Variance page in the step list', () => {
    test('is built from the variance document and still phase F7', () => {
        expect(EXTRA[0].built).toBe('var'); expect(EXTRA[0].doc).toBe('var'); expect(EXTRA[0].phase).toBe('F7')
    })
})

describe('useVarDoc', () => {
    test('loads the document, turns PHP empty lists into maps and asks only for the parts wanted', async () => {
        const d = await loaded(['is'])
        expect(d.doc.value.a2).toEqual({}); expect(Array.isArray(d.doc.value.notes)).toBe(false)
        expect(d.ms.value).toEqual(MS)
        expect(d.is.value.tops.rev.v).toBe(20)
        expect(d.an.value).toBe(null); expect(d.act.value).toBe(null)
        expect(calcBodies().at(-1).parts).toEqual(['is'])
        expect(axios.get).toHaveBeenCalledWith('/ap.studies.var/1')
    })

    test('changing the parts drops the old figures and asks again', async () => {
        const d = await loaded(['is'])
        d.setParts(['an']); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(d.is.value).toBe(null); expect(d.an.value.month).toBe('2026-02')
    })

    test('a typed figure is stored under the JSON key of its path, sent to the server as it is on the screen and saved after a pause', async () => {
        const d = await loaded(['act'])
        d.a2set(['h', 'Calves', 'sh'], '2026-01', 8)
        expect(d.doc.value.a2['["h","Calves","sh"]']).toEqual({ '2026-01': 8 })
        expect(d.status.value).toBe('unsaved')
        await vi.advanceTimersByTimeAsync(300); await flush()
        expect(calcBodies().at(-1).var.a2['["h","Calves","sh"]']['2026-01']).toBe(8)
        expect(saves()).toHaveLength(0)
        await vi.advanceTimersByTimeAsync(800); await flush()
        expect(saves()).toHaveLength(1)
        expect(saves()[0][0]).toBe('/ap.studies.doc.save/1/var')
        expect(saves()[0][1].version).toBe(0)
        expect(saves()[0][1].payload.a2['["h","Calves","sh"]']['2026-01']).toBe(8)
        expect(d.status.value).toBe('saved')
    })

    test('an empty figure removes the entry (and the path when nothing is left)', async () => {
        const d = await loaded(['act'])
        d.a2set(['c', 'med'], '2026-01', 5); d.a2set(['c', 'med'], '2026-02', 6)
        d.a2set(['c', 'med'], '2026-01', null)
        expect(d.doc.value.a2['["c","med"]']).toEqual({ '2026-02': 6 })
        d.a2set(['c', 'med'], '2026-02', '')
        expect(d.doc.value.a2['["c","med"]']).toBeUndefined()
    })

    test('typing a figure turns the sample flag off', async () => {
        state.var = mkVar({ sample: true })
        const d = await loaded(['act'])
        expect(d.doc.value.sample).toBe(true)
        d.a2set(['t', 'dep'], '2026-01', 1)
        expect(d.doc.value.sample).toBe(false)
    })

    test('fill from the Data tab copies only the grey hints and keeps what was typed', async () => {
        state.var = mkVar({ a2: { [a2key(['h', 'Calves', 'sh'])]: { '2026-01': 9 } } })
        const d = await loaded(['act'])
        const n = d.fillFromData()
        expect(n).toBe(1)
        expect(d.doc.value.a2[a2key(['h', 'Calves', 'sh'])]['2026-01']).toBe(9)
        expect(d.doc.value.a2[a2key(['h', 'Calves', 'skg'])]['2026-01']).toBe(3200)
        expect(d.fillFromData()).toBe(0)
    })

    test('clear this month removes only that month; clear all removes every typed figure', async () => {
        state.var = mkVar({ a2: { [a2key(['c', 'med'])]: { '2026-01': 1, '2026-02': 2 }, [a2key(['t', 'tax'])]: { '2026-01': 3 } }, over: { rev: { '2026-01': 5 } } })
        const d = await loaded(['act'])
        d.clearMonth()
        expect(d.doc.value.a2).toEqual({ [a2key(['c', 'med'])]: { '2026-02': 2 } })
        d.clearTyped()
        expect(d.doc.value.a2).toEqual({}); expect(d.doc.value.over).toEqual({})
    })

    test('a viewer cannot save and nothing is marked unsaved', async () => {
        const d = await loaded(['act'], false)
        d.a2set(['c', 'med'], '2026-01', 5)
        await vi.advanceTimersByTimeAsync(2000); await flush()
        expect(saves()).toHaveLength(0)
        expect(d.status.value).toBe('view')
    })

    test('a stale save is a conflict and the next change does not try again', async () => {
        axios.put.mockRejectedValueOnce({ response: { status: 409, data: { version: 4 } } })
        const d = await loaded(['act'])
        d.setNote('2026-01', 'late'); await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(d.status.value).toBe('conflict'); expect(d.version.value).toBe(4)
        d.setNote('2026-01', 'later'); await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(saves()).toHaveLength(1)
    })

    test('sample puts the server sample into the document and marks it', async () => {
        axios.post.mockImplementation((u, b) => Promise.resolve({ data: String(u).includes('var.sample') ? { over: { rev: { '2026-01': 7 } }, month: '2026-02' } : calcOf(b) }))
        const d = await loaded(['is'])
        expect(await d.sample()).toBe(true)
        expect(d.doc.value.over).toEqual({ rev: { '2026-01': 7 } }); expect(d.doc.value.month).toBe('2026-02'); expect(d.doc.value.sample).toBe(true)
    })

    test('the back-test says when there are no sales', async () => {
        axios.post.mockImplementation((u, b) => (String(u).includes('var.backtest') ? Promise.reject({ response: { status: 422, data: { code: 'noSales' } } }) : Promise.resolve({ data: calcOf(b) })))
        const d = await loaded(['is'])
        expect(await d.backtest()).toBe('noSales')
    })

    test('the back-test clears the chosen month before asking the server', async () => {
        state.var = mkVar({ month: '2026-02' })
        const d = await loaded(['is'])
        const r = await d.backtest()
        expect(r).toBe('ok')
        expect(d.doc.value.month).toBe(null)
        expect(axios.post.mock.calls.some((c) => String(c[0]).includes('var.backtest'))).toBe(true)
    })
})

describe('1. Income statement variance', () => {
    test('with no month that has actual figures it points to the Actual figures page', async () => {
        state.is = mkIs({ isA: [false, false, false], hA: [false, false, false], monthsWithActual: 0 })
        const { w } = await mountPage(VarianceIncome, ['is'])
        expect(w.find('[data-part="no-actual"]').exists()).toBe(true)
        expect(w.find('[data-part="income-grid"]').exists()).toBe(false)
        expect(w.find('[data-act="backtest"]').exists()).toBe(true)
        await w.find('[data-act="go-actual"]').trigger('click')
        expect(w.emitted('sub')[0]).toEqual(['act'])
    })

    test('the back-test button needs edit rights and data', async () => {
        state.is = mkIs({ isA: [false, false, false], hA: [false, false, false] })
        expect((await mountPage(VarianceIncome, ['is'], false)).w.find('[data-act="backtest"]').exists()).toBe(false)
        state.hasData = false
        expect((await mountPage(VarianceIncome, ['is'])).w.find('[data-act="backtest"]').exists()).toBe(false)
    })

    test('tiles show the server tops with their direction and say n/a when there is nothing', async () => {
        const { w } = await mountPage(VarianceIncome, ['is'])
        expect(w.find('[data-tile="rev"]').text()).toContain('+0.00')
        expect(w.find('[data-tile="rev"]').classes()).toContain('ok')
        expect(w.find('[data-tile="cos"]').classes()).toContain('warn')
        expect(w.find('[data-tile="ebitda"]').text()).toContain('n/a')
        expect(w.find('[data-tile="n"]').text()).toContain('1')
    })

    test('the grid shows plan, actual, variance and accumulated by month, with colours by direction', async () => {
        const { w } = await mountPage(VarianceIncome, ['is'])
        const rev = w.find('[data-part="income-grid"] [data-row="rev"]')
        const cells = rev.findAll('td').map((t) => t.text())
        expect(cells[1]).toBe('100'); expect(cells[2]).toBe('120'); expect(cells[3]).toBe('+20')
        expect(rev.find('[data-cell="v"]').classes()).toContain('pos')
        expect(w.find('[data-part="income-grid"] [data-row="cos"] [data-cell="v"]').classes()).toContain('neg')
    })

    test('children are hidden until their total is opened; expand all and collapse all work', async () => {
        const { w, doc } = await mountPage(VarianceIncome, ['is'])
        const g = () => w.find('[data-part="income-grid"]')
        expect(g().find('[data-row="rev|Calves"]').exists()).toBe(false)
        await g().find('[data-row="rev"] [data-act="toggle"]').trigger('click')
        expect(g().find('[data-row="rev|Calves"]').exists()).toBe(true)
        expect(doc.doc.value.open.rev).toBe(true)
        await w.find('[data-act="collapse-all"]').trigger('click')
        expect(g().find('[data-row="rev|Calves"]').exists()).toBe(false)
        await w.find('[data-act="expand-all"]').trigger('click')
        expect(g().find('[data-row="rev|Calves"]').exists()).toBe(true)
    })

    test('the year view shows the server year columns as they are, including the average rows', async () => {
        const { w, doc } = await mountPage(VarianceIncome, ['is'])
        await w.find('[data-act="view-year"]').trigger('click')
        expect(doc.doc.value.view).toBe('year')
        const rev = w.find('[data-part="income-grid"] [data-row="rev"]').findAll('td').map((t) => t.text())
        expect(rev.slice(1)).toEqual(['300', '100', '120', '+20', '+20.0%'])
        const hw = w.find('[data-part="herd-grid"] [data-row="hw"]').findAll('td').map((t) => t.text())
        expect(hw.slice(1)).toEqual(['', '100', '110', '+10', ''])
        await w.find('[data-act="view-month"]').trigger('click')
        expect(doc.doc.value.view).toBe('month')
    })

    test('head rows show decimals only when needed', async () => {
        state.is = mkIs({ hb: [row('hs', { label: 'Head sold', d: 'h', plan: [10.5, 10, 10], act: [12, null, null], v: [1.5, null, null] })] })
        const { w } = await mountPage(VarianceIncome, ['is'])
        const c = w.find('[data-part="herd-grid"] [data-row="hs"]').findAll('td').map((t) => t.text())
        expect(c.slice(1, 4)).toEqual(['10.5', '12', '+1.5'])
    })

    test('a note on a line and month is saved in the document and marked on the variance', async () => {
        const { w, doc } = await mountPage(VarianceIncome, ['is'])
        await w.find('[data-field="note-month"]').setValue('2026-01')
        const ta = w.find('[data-field="line-note"]')
        await ta.setValue('Late delivery'); await ta.trigger('change')
        expect(doc.doc.value.ln['rev|2026-01']).toBe('Late delivery')
        await flush()
        expect(w.find('[data-part="income-grid"] [data-row="rev"] [data-mark="note"]').exists()).toBe(true)
        expect(w.find('[data-part="note-item"]').text()).toContain('Late delivery')
    })

    test('a viewer sees the figures but cannot write notes', async () => {
        const { w } = await mountPage(VarianceIncome, ['is'], false)
        expect(w.find('[data-part="income-grid"]').exists()).toBe(true)
        expect(w.find('[data-field="line-note"]').element.disabled).toBe(true)
    })
})

describe('2. Actual figures', () => {
    test('shows the typed figure, the grey hint where nothing is typed and the server averages', async () => {
        state.var = mkVar({ a2: { [a2key(['h', 'Calves', 'bh'])]: { '2026-01': 5 } } })
        const { w } = await mountPage(VarianceActuals, ['act'])
        const bh = w.find('[data-field="h|Calves|bh"]'); expect(bh.element.value).toBe('5')
        const sh = w.find('[data-field="h|Calves|sh"]'); expect(sh.element.value).toBe(''); expect(sh.element.placeholder).toBe('8')
        expect(w.find('[data-cell="avg"]').text()).toBe('400')
        expect(w.find('[data-cell="ppk"]').text()).toBe('125.50')
        expect(w.find('[data-part="progress"]').text()).toContain('1 of 3')
    })

    test('typing commits the figure when the box is left, a bad figure is marked and not stored, empty clears', async () => {
        const { w, doc } = await mountPage(VarianceActuals, ['act'])
        const i = w.find('[data-field="c|med"]')
        await i.setValue('1,250'); await i.trigger('change')
        expect(doc.doc.value.a2[a2key(['c', 'med'])]['2026-01']).toBe(1250)
        await i.setValue('abc'); await i.trigger('change')
        expect(i.classes()).toContain('sf-bad'); expect(doc.doc.value.a2[a2key(['c', 'med'])]['2026-01']).toBe(1250)
        await i.setValue(''); await i.trigger('change')
        expect(doc.doc.value.a2[a2key(['c', 'med'])]).toBeUndefined()
    })

    test('Arabic digits are read', async () => {
        const { w, doc } = await mountPage(VarianceActuals, ['act'])
        const i = w.find('[data-field="t|dep"]')
        await i.setValue('١٢٥'); await i.trigger('change')
        expect(doc.doc.value.a2[a2key(['t', 'dep'])]['2026-01']).toBe(125)
    })

    test('every kind of line has its box: feed by item, direct costs, salaries, expense lines of each kind and below EBITDA', async () => {
        const { w } = await mountPage(VarianceActuals, ['act'])
        for (const f of ['f|f1|q', 'f|f1|e', 'c|cPur', 'c|feed', 'c|med', 'c|mloss', 's|Operations', 'x|COGS|Vet|Medicine', 's|Sales & Marketing', 'x|Marketing|Ads|Radio', 's|General', 'x|General|Rent|Office', 't|dep', 't|oth', 't|fin', 't|tax']) {
            expect(w.find(`[data-field="${f}"]`).exists(), f).toBe(true)
        }
        expect(w.find('[data-part="opex-4"]').text()).toContain('Ads - Radio')
        expect(w.find('[data-part="opex-5"]').text()).toContain('Rent - Office')
        expect(w.find('[data-part="opex-4"]').text()).not.toContain('Rent - Office')
    })

    test('the month picker changes the month in view and marks the months entered', async () => {
        const { w, doc } = await mountPage(VarianceActuals, ['act'])
        expect(w.find('[data-field="entry-month"] option').text()).toContain('entered')
        await w.find('[data-field="entry-month"]').setValue('2026-02')
        expect(doc.doc.value.entry).toBe('2026-02')
    })

    test('the buttons fill, clear the month, clear all and load the sample', async () => {
        axios.post.mockImplementation((u, b) => Promise.resolve({ data: String(u).includes('var.sample') ? { over: { rev: { '2026-01': 7 } }, month: '2026-02' } : calcOf(b) }))
        const { w, doc } = await mountPage(VarianceActuals, ['act'])
        await w.find('[data-act="fill"]').trigger('click')
        expect(doc.doc.value.a2[a2key(['h', 'Calves', 'sh'])]['2026-01']).toBe(8)
        expect(w.find('[data-part="toast"]').text()).toContain('2 figures')
        await w.find('[data-act="clear-month"]').trigger('click')
        expect(doc.doc.value.a2).toEqual({})
        await w.find('[data-act="sample"]').trigger('click'); await flush()
        expect(doc.doc.value.sample).toBe(true); expect(w.emitted('sub')[0]).toEqual(['is'])
        await w.find('[data-act="clear-all"]').trigger('click')
        expect(doc.doc.value.over).toEqual({}); expect(doc.doc.value.sample).toBe(false)
    })

    test('a viewer sees the figures, with the boxes and buttons off', async () => {
        const { w } = await mountPage(VarianceActuals, ['act'], false)
        expect(w.find('[data-field="c|med"]').element.disabled).toBe(true)
        expect(w.find('[data-act="fill"]').exists()).toBe(false)
    })
})

describe('3. Price and volume analysis', () => {
    test('without actual figures it says so and points to the Actual figures page', async () => {
        state.an = { has: false, first: '2026-01', last: '2026-03', monthsWithActual: 0 }
        const { w } = await mountPage(VariancePriceVolume, ['an'])
        expect(w.find('[data-part="no-actual"]').text()).toContain('2026')
        expect(w.find('[data-part="variance-table"]').exists()).toBe(false)
        await w.find('[data-act="go-actual"]').trigger('click')
        expect(w.emitted('sub')[0]).toEqual(['act'])
    })

    test('shows the server tiles, the month picker with the months that have no actual', async () => {
        const { w, doc } = await mountPage(VariancePriceVolume, ['an'])
        expect(w.find('[data-tile="rev-m"]').classes()).toContain('ok')
        expect(w.find('[data-tile="months"]').text()).toContain('2')
        const opts = w.findAll('[data-field="month"] option').map((o) => o.text())
        expect(opts[2]).toContain('no actual'); expect(opts[0]).not.toContain('no actual')
        await w.find('[data-field="month"]').setValue('2026-01')
        expect(doc.doc.value.month).toBe('2026-01')
    })

    test('the table gives every line and says favorable or unfavorable by the server effect', async () => {
        const { w } = await mountPage(VariancePriceVolume, ['an'])
        expect(w.findAll('[data-part="variance-table"] tbody tr[data-row]')).toHaveLength(17)
        const rev = w.find('[data-row="rev"]')
        expect(rev.find('[data-eff="fav"]').exists()).toBe(true)
        expect(rev.find('[data-cell="mv"]').text()).toBe('+10')
        expect(w.find('[data-row="cos"] [data-eff="unf"]').exists()).toBe(true)
        expect(w.find('[data-row="mortRate"]').text()).toContain('%')
    })

    test('the revenue explanation shows the server effects and the server volume effect, not a sum made in the page', async () => {
        state.an = mkAn({ pvm: { m: { plan: 1000, head: 50, weight: -20, price: 30, act: 1060, volume: 999, n: 1 }, y: { plan: 2000, head: 80, weight: 10, price: -40, act: 2050, volume: 777, n: 2 } } })
        const { w } = await mountPage(VariancePriceVolume, ['an'])
        const t = (id) => w.find(`[data-part="pvm"] [data-row="${id}"]`).findAll('td').map((x) => x.text())
        expect(t('plan')).toEqual(['Plan revenue', '1,000', '2,000'])
        expect(t('head').slice(1)).toEqual(['+50', '+80'])
        expect(t('weight').slice(1)).toEqual(['-20', '+10'])
        expect(t('price').slice(1)).toEqual(['+30', '-40'])
        expect(t('act').slice(1)).toEqual(['1,060', '2,050'])
        expect(t('volume').slice(1)).toEqual(['+999', '+777'])
        expect(w.find('[data-part="pvm"] [data-row="weight"] td:nth-child(2)').classes()).toContain('neg')
    })

    test('draws the actual-and-plan charts and the effects chart; the by-month table keeps the server order', async () => {
        const { w } = await mountPage(VariancePriceVolume, ['an'])
        const kinds = w.findAll('.chart-stub').map((c) => c.attributes('data-kind'))
        expect(kinds).toEqual(['group', 'hbar'])
        expect(JSON.parse(w.findAll('.chart-stub')[0].attributes('data-v'))).toEqual([[1, 2], [0.9, 2.1]])
        expect(JSON.parse(w.findAll('.chart-stub')[1].attributes('data-v'))).toEqual([[0.00008, 0.00001, -0.00004]])
        expect(w.findAll('[data-part="by-month"] tbody tr').map((r) => r.attributes('data-row'))).toEqual(['sold', 'rev', 'gp', 'ebitda', 'ni', 'cash'])
        expect(w.find('[data-part="by-month"] [data-row="rev"]').findAll('td')[2].classes()).toContain('neg')
    })

    test('the meeting note is saved for the month in view and other months are listed', async () => {
        state.var = mkVar({ notes: { '2026-01': 'Delivery was late' } })
        const { w, doc } = await mountPage(VariancePriceVolume, ['an'])
        expect(w.find('[data-part="other-note"]').text()).toContain('Delivery was late')
        const ta = w.find('[data-field="month-note"]')
        await ta.setValue('Prices fell'); await ta.trigger('change')
        expect(doc.doc.value.notes['2026-02']).toBe('Prices fell')
    })
})

describe('the Variance page as a whole', () => {
    test('opens on the income statement variance and asks only for its figures; the other pages ask for theirs', async () => {
        const { w, doc } = await mountPage(Variance, ['is'])
        expect(w.find('[data-part="variance-income"]').exists()).toBe(true)
        expect(calcBodies().at(-1).parts).toEqual(['is'])
        await w.find('[data-sub="act"]').trigger('click'); await flush(); await vi.advanceTimersByTimeAsync(300); await flush()
        expect(calcBodies().at(-1).parts).toEqual(['act'])
        expect(w.find('[data-part="variance-actuals"]').exists()).toBe(true)
        await w.find('[data-sub="an"]').trigger('click'); await flush(); await vi.advanceTimersByTimeAsync(300); await flush()
        expect(calcBodies().at(-1).parts).toEqual(['an'])
        expect(w.find('[data-part="variance-analysis"]').exists()).toBe(true)
        expect(doc.act.value).toBe(null)
    })

    test('warns when sample figures are loaded and names the plan scenario', async () => {
        state.var = mkVar({ sample: true })
        const doc = await loaded(['is'])
        const w = keep(openPage(Variance, { doc, canEdit: true, scenario: 'high' }, { attachTo: document.body })); await flush()
        expect(w.find('[data-part="sample-note"]').exists()).toBe(true)
        expect(w.find('[data-part="lead"]').text()).toContain('High')
    })

    test('shows a conflict with a way to load the latest', async () => {
        axios.put.mockRejectedValueOnce({ response: { status: 409, data: { version: 3 } } })
        const { w, doc } = await mountPage(Variance, ['is'])
        doc.setNote('2026-01', 'x'); await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(w.find('[data-part="conflict"]').exists()).toBe(true)
        await w.find('[data-act="reload"]').trigger('click'); await flush()
        expect(axios.get.mock.calls.length).toBeGreaterThanOrEqual(2)
    })

    test('Arabic names the tabs, lines and grid headings', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(Variance, ['is'])
        expect(w.findAll('[data-part="var-tabs"] button').map((b) => b.text())).toEqual(['١. انحراف قائمة الدخل', '٢. الأرقام الفعلية', '٣. تحليل السعر والكمية'])
        expect(w.find('[data-part="income-grid"] [data-row="rev"]').text()).toContain('الإيرادات')
        expect(w.find('[data-part="income-grid"] thead').text()).toContain('الخطة')
    })
})

describe('Show.vue with the Variance page', () => {
    const SHOW = { study: { id: 1, name: 'S', notes: '', status: 'draft', scenario: 'base', start_ym: '2026-01', end_ym: '2026-03', months: 3, docs: {} }, can: { create: true, edit: true, delete: true }, lengths: [12, 24], company: { name: 'D' }, multiple: false, launcherUrl: '/' }
    const mountShow = async (o = {}) => {
        const w = keep(openPage(Show, { ...SHOW, ...o }, { attachTo: document.body })); await flush(); await vi.advanceTimersByTimeAsync(0); await flush(); return w
    }

    test('opening Variance loads its document once and shows the page', async () => {
        const w = await mountShow({ step: 'var' })
        expect(axios.get.mock.calls.filter((c) => String(c[0]).includes('ap.studies.var'))).toHaveLength(1)
        expect(w.find('[data-part="variance"]').exists()).toBe(true)
        expect(w.find('[data-part="page"] h3').text()).toBe('Variance')
        expect(w.text()).not.toContain('not built yet')
    })

    test('a study opened elsewhere does not load the variance until the page is opened', async () => {
        const w = await mountShow({ step: 'share' })
        expect(axios.get.mock.calls.filter((c) => String(c[0]).includes('ap.studies.var'))).toHaveLength(0)
        await w.find('[data-step="var"]').trigger('click'); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(axios.get.mock.calls.filter((c) => String(c[0]).includes('ap.studies.var'))).toHaveLength(1)
    })

    test('coming back to the page loads the figures again, so they follow the plan', async () => {
        const w = await mountShow({ step: 'var' })
        await w.find('[data-step="share"]').trigger('click'); await flush()
        await w.find('[data-step="var"]').trigger('click'); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(axios.get.mock.calls.filter((c) => String(c[0]).includes('ap.studies.var'))).toHaveLength(2)
    })

    test('a load error is shown instead of an empty page', async () => {
        axios.get.mockRejectedValue({ response: { data: { message: 'No company selected.' } } })
        const w = await mountShow({ step: 'var' })
        expect(w.find('[data-part="var-error"]').text()).toContain('No company selected.')
    })
})
