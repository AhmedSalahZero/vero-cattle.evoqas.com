// ══════════════════════════════════════════════════════════════════
//  analysisStudyFlowSales.test.js
//
//  Financial Studies, phase F3 — steps 5 (Herd Flow), 6 (Selling Prices) and 7 (Sales & Cost of Sales):
//    usePlanDoc.js (flow / sales parts) · Steps/HerdFlow.vue · Steps/SellingPrices.vue · Steps/SalesCostOfSales.vue · Show.vue
//
//  Protects:
//   • each page asks the server only for the figures it shows (flow / sales; Selling Prices asks for nothing extra);
//   • the tiles, tables, charts, notes and buttons of V8 appear when they should, and nothing is calculated in the browser;
//   • Selling Prices: typing a price, the grey worked-out price, "set the first 12 months to", the yearly growth, no-type note;
//   • a user who may only view can change nothing and nothing is sent;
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
import { usePlanDoc } from '../../resources/js/Pages/Analysis/Studies/usePlanDoc.js'
import HerdFlow from '../../resources/js/Pages/Analysis/Studies/Steps/HerdFlow.vue'
import SellingPrices from '../../resources/js/Pages/Analysis/Studies/Steps/SellingPrices.vue'
import SalesCostOfSales from '../../resources/js/Pages/Analysis/Studies/Steps/SalesCostOfSales.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))
vi.mock('../../resources/js/Components/Analysis/ApChart.vue', () => ({
    default: { name: 'ApChart', props: ['kind', 'labels', 'series', 'unit', 'digits', 'plain'], template: '<div class="chart-stub" :data-kind="kind"></div>' },
}))

// ── fixtures ──────────────────────────────────────────────────────
const MONTHS = Array.from({ length: 14 }, (_, i) => `${2026 + Math.floor(i / 12)}-${String((i % 12) + 1).padStart(2, '0')}`)
const sellMap = (o = {}) => ({ ppk: { ...o } })
const mkPlan = (o = {}) => ({
    v: 1, start: '2026-01', n: 14, scen: 'base', capacity: 0, custDays: 0, suppDays: 0,
    growth: { sell: 5, buy: 0, feed: 0 }, scenarios: {}, feed: { nid: 1, items: [] },
    types: [
        { name: 'Mixed', active: true, w0: 166, phases: [], pbase: [], buys: { head: {}, w: {}, ppk: {} }, sells: sellMap({ '2026-01': 75 }) },
        { name: 'Idle', active: false, w0: 100, phases: [], pbase: [], buys: { head: {}, w: {}, ppk: {} }, sells: sellMap() },
        { name: 'Second', active: true, w0: 200, phases: [], pbase: [], buys: { head: {}, w: {}, ppk: {} }, sells: sellMap() },
    ],
    open: [], basis: [], ...o,
})
const eff = (base) => MONTHS.map((_, i) => base + i)
const ty = (index, name, base) => ({ index, name, active: index !== 1, cycle: 6, head: MONTHS.map(() => 0), headTotal: 0, buyEff: MONTHS.map(() => 200), sellEff: eff(base), buyPpk: 200, sellPpk: base })
const mkCalc = () => ({ months: MONTHS, bought: MONTHS.map(() => 0), purch: [], vacc: [], cost: MONTHS.map(() => 0), totals: { bought: 0, purch: 0, vacc: 0, cost: 0 }, factor: 1, open: [],
    types: [ty(0, 'Mixed', 75.5), ty(1, 'Idle', 70), ty(2, 'Second', 80.25)] })
const mkFlow = (o = {}) => ({
    months: ['2026-01', '2026-02', '2026-03'], capacity: 0,
    tiles: { bought: 120.5, sold: 98, died: 2.5, diedPct: 2.1, peak: 110, peakYm: '2026-02', avg: 80, over: 0 },
    rows: [
        { ym: '2026-01', open: 0, bought: 60, died: 0, sold: 0, close: 60, use: 60 },
        { ym: '2026-02', open: 60, bought: 50.5, died: 1.5, sold: 0, close: 109, use: 110 },
        { ym: '2026-03', open: 109, bought: 10, died: 1, sold: 98, close: 20, use: 20 },
    ],
    byType: [{ name: 'Mixed', cycle: 6, bought: 100, sold: 80, saleW: 412.5 }, { name: 'Second', cycle: 9, bought: 20.5, sold: 18, saleW: null }],
    totals: { bought: 120.5, sold: 98, died: 2.5 }, notes: { noOpen: false, over: 0 }, ...o,
})
const mkSales = (o = {}) => ({
    months: ['2026-01', '2026-02'],
    tiles: { revenue: 12500000, cogs: 9000000, mloss: 250000, gp: 3250000, gm: 26, mph: 33163, peakNeed: 4500000, peakYm: '2026-02' },
    rows: [
        { ym: '2026-01', rev: 0, cogs: 0, ml: 0, gp: 0, gm: null, buy: 3000000, fbuy: 500000, feed: 400000, med: 10000, inv: 3410000, net: -3500000, cum: -3500000 },
        { ym: '2026-02', rev: 12500000, cogs: 9000000, ml: 250000, gp: 3250000, gm: 26, buy: 1000000, fbuy: 600000, feed: 700000, med: 20000, inv: 1000000, net: 10900000, cum: 7400000 },
    ],
    totals: { rev: 12500000, cogs: 9000000, ml: 250000, gp: 3250000, gm: 26, buy: 4000000, fbuy: 1100000, feed: 1100000, med: 30000, net: 7400000 },
    batches: [
        { type: 'Mixed', opening: true, fromYm: '2026-01', head: 20.5, w0: 300, cycle: 4, soldYm: '2026-02', soldHead: 20, saleW: 410, costPerHead: 50000, rev: 600000, gp: -100, mph: -5 },
        { type: 'Mixed', opening: false, fromYm: '2026-01', head: 60, w0: 166, cycle: 6, soldYm: null, soldHead: null, saleW: 420, costPerHead: 52000, rev: 0, gp: 0, mph: 0 },
    ],
    scenarios: [
        { key: 'low', selected: false, rev: 1, cogs: 2, ml: 3, gp: -4, gm: null, sold: 5, peak: 6, peakYm: null },
        { key: 'base', selected: true, rev: 12500000, cogs: 9000000, ml: 250000, gp: 3250000, gm: 26, sold: 98, peak: 4500000, peakYm: '2026-02' },
        { key: 'high', selected: false, rev: 7, cogs: 8, ml: 9, gp: 10, gm: 11, sold: 12, peak: 13, peakYm: '2026-03' },
    ],
    notes: { noOpen: false }, ...o,
})
const payload = (o = {}) => ({ plan: mkPlan(), version: 1, seeded: false, hasHistory: true, knownTypes: [], calc: mkCalc(), ...o })

const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
const ROUTE = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`
let flowFig = mkFlow(); let salesFig = mkSales()

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    flowFig = mkFlow(); salesFig = mkSales()
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockResolvedValue({ data: payload() })
    axios.post.mockImplementation((u, b) => Promise.resolve({ data: { calc: mkCalc(), ...(b?.parts?.includes('flow') ? { flow: flowFig } : {}), ...(b?.parts?.includes('sales') ? { sales: salesFig } : {}) } }))
    axios.put.mockResolvedValue({ data: { version: 2 } })
    globalThis.route = ROUTE
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

const calcs = () => axios.post.mock.calls.filter((c) => c[0].includes('plan.calc'))
const loaded = async (canEdit = true, parts = []) => { const d = usePlanDoc(1, canEdit); d.setParts(parts); await d.load(); await flush(); return d }
const mountPage = async (Comp, canEdit = true, parts = []) => {
    const doc = await loaded(canEdit, parts)
    await vi.advanceTimersByTimeAsync(0); await flush()
    const w = keep(openPage(Comp, { doc, canEdit }, { attachTo: document.body }))
    await flush()
    return { w, doc }
}
const typeInto = async (el, v) => { el.element.value = v; await el.trigger('input'); await el.trigger('change'); await flush() }
const txt = (w, sel) => w.find(sel).text()

// ══════════════════════════════════════════════════════════════════
describe('usePlanDoc.js — the flow and sales parts', () => {
    test('asking for flow brings the flow figures and sends only that part', async () => {
        const d = await loaded(true, ['flow']); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(d.flow.value.tiles.bought).toBe(120.5)
        expect(d.sales.value).toBeNull()
        expect(calcs()[0][1].parts).toEqual(['flow'])
    })

    test('asking for sales brings the sales figures', async () => {
        const d = await loaded(true, ['sales']); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(d.sales.value.tiles.revenue).toBe(12500000)
        expect(d.flow.value).toBeNull()
    })

    test('leaving a part drops its figures', async () => {
        const d = await loaded(true, ['flow']); await vi.advanceTimersByTimeAsync(0); await flush()
        d.setParts(['sales']); await vi.advanceTimersByTimeAsync(300); await flush()
        expect(d.flow.value).toBeNull(); expect(d.sales.value).not.toBeNull()
        d.setParts([]); await flush()
        expect(d.sales.value).toBeNull()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Steps/HerdFlow.vue', () => {
    test('shows a waiting line until the figures arrive', async () => {
        const doc = await loaded(true, [])
        const w = keep(openPage(HerdFlow, { doc, canEdit: true }, { attachTo: document.body }))
        expect(w.find('[data-part="flow-loading"]').exists()).toBe(true)
    })

    test('shows the five tiles, with no capacity tile when no capacity is set, and the two charts', async () => {
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(txt(w, '[data-tile="bought"]')).toContain('120.5')
        expect(txt(w, '[data-tile="sold"]')).toContain('98')
        expect(txt(w, '[data-tile="died"]')).toContain('2.5'); expect(txt(w, '[data-tile="died"]')).toContain('2.1%')
        expect(txt(w, '[data-tile="peak"]')).toContain('110')
        expect(txt(w, '[data-tile="avg"]')).toContain('80')
        expect(w.find('[data-tile="over"]').exists()).toBe(false)
        const kinds = w.findAll('.chart-stub').map((c) => c.attributes('data-kind'))
        expect(kinds).toEqual(['group', 'lines'])
    })

    test('whole head show with no decimals and fractions with one', async () => {
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        const r = w.find('[data-month="2026-02"]').findAll('td').map((t) => t.text())
        expect(r.slice(1, 6)).toEqual(['60', '50.5', '1.5', '0', '109'])
    })

    test('the month table has a total row and no pen-use column without a capacity', async () => {
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(w.findAll('[data-part="month-table"] tbody tr')).toHaveLength(4)
        expect(w.find('[data-part="use"]').exists()).toBe(false)
        expect(w.find('.tot').text()).toContain('120.5')
    })

    test('with a capacity: the tile, the pen use column and the over-capacity note appear; use above 100 is red', async () => {
        flowFig = mkFlow({ capacity: 100, tiles: { ...mkFlow().tiles, over: 1 }, notes: { noOpen: false, over: 1 } })
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(txt(w, '[data-tile="over"]')).toContain('1')
        expect(w.findAll('[data-part="use"]').map((c) => c.text())).toEqual(['60%', '110%', '20%'])
        expect(w.findAll('[data-part="use"]')[1].classes()).toContain('neg')
        expect(w.findAll('[data-part="use"]')[0].classes()).not.toContain('neg')
        expect(txt(w, '[data-note="over"]')).toContain('1 month')
    })

    test('the by-type table shows a dash when there was no sale weight', async () => {
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        const cells = w.find('[data-type="Second"]').findAll('td').map((t) => t.text())
        expect(cells).toEqual(['Second', '9', '20.5', '18', '—'])
        expect(w.find('[data-type="Mixed"]').text()).toContain('413')                        // 412.5 is shown rounded, never with decimals
    })

    test('an empty plan says nothing is bought or sold', async () => {
        flowFig = mkFlow({ byType: [] })
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(txt(w, '[data-part="by-type"]')).toContain('Nothing is bought or sold')
    })

    test('no opening herd: the note offers a button to the Purchase Plan', async () => {
        flowFig = mkFlow({ notes: { noOpen: true, over: 0 } })
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(w.find('[data-note="no-open"]').exists()).toBe(true)
        await w.find('[data-act="go-buy"]').trigger('click')
        expect(w.emitted('go')[0]).toEqual(['buy'])
    })

    test('with an opening herd there is no such note; the explanation note is always there', async () => {
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(w.find('[data-note="no-open"]').exists()).toBe(false)
        expect(w.find('[data-note="over"]').exists()).toBe(false)
        expect(w.find('[data-note="how"]').exists()).toBe(true)
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(HerdFlow, true, ['flow'])
        expect(txt(w, '[data-tile="bought"]')).toContain('رؤوس مشتراة')
        expect(txt(w, '[data-part="by-type"]')).toContain('حسب نوع الماشية')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Steps/SellingPrices.vue', () => {
    const cells = (w, name) => w.find(`[data-row="${name}"]`).findAll('[data-cell="sell"]')

    test('one price row per active type, with a box for every month', async () => {
        const { w } = await mountPage(SellingPrices)
        expect(w.find('[data-row="Mixed"]').exists()).toBe(true)
        expect(w.find('[data-row="Second"]').exists()).toBe(true)
        expect(w.find('[data-row="Idle"]').exists()).toBe(false)
        expect(cells(w, 'Mixed')).toHaveLength(14)
    })

    test('a typed price shows; a blank month shows the price worked out by the server in grey', async () => {
        const { w } = await mountPage(SellingPrices)
        const c = cells(w, 'Mixed')
        expect(c[0].element.value).toBe('75')
        expect(c[1].element.value).toBe('')
        expect(c[1].attributes('placeholder')).toBe('76.50')
        expect(cells(w, 'Second')[3].attributes('placeholder')).toBe('83.25')
    })

    test('typing a price stores it in that type and month and saves the plan', async () => {
        const { w, doc } = await mountPage(SellingPrices)
        await typeInto(cells(w, 'Second')[2], '91.5')
        expect(doc.plan.value.types[2].sells.ppk['2026-03']).toBe(91.5)
        expect(doc.plan.value.types[0].sells.ppk['2026-03']).toBeUndefined()
        await vi.advanceTimersByTimeAsync(800); await flush()
        expect(axios.put).toHaveBeenCalled()
    })

    test('clearing a price goes back to the worked-out price (0)', async () => {
        const { w, doc } = await mountPage(SellingPrices)
        await typeInto(cells(w, 'Mixed')[0], '')
        expect(doc.plan.value.types[0].sells.ppk['2026-01']).toBe(0)
    })

    test('a negative or text price is refused and nothing is stored', async () => {
        const { w, doc } = await mountPage(SellingPrices)
        await typeInto(cells(w, 'Mixed')[4], '-5'); await typeInto(cells(w, 'Mixed')[5], 'abc')
        expect(doc.plan.value.types[0].sells.ppk['2026-05']).toBeUndefined()
        expect(doc.plan.value.types[0].sells.ppk['2026-06']).toBeUndefined()
    })

    test('"set the first 12 months to" fills exactly the first 12 months of that type only', async () => {
        const { w, doc } = await mountPage(SellingPrices)
        const box = w.find('[data-type="Mixed"] [data-field="fill-sell"]')
        await box.setValue('88')
        await w.find('[data-type="Mixed"] [data-act="apply-sell"]').trigger('click'); await flush()
        const ppk = doc.plan.value.types[0].sells.ppk
        for (const ym of MONTHS.slice(0, 12)) expect(ppk[ym]).toBe(88)
        expect(ppk[MONTHS[12]]).toBeUndefined()
        expect(doc.plan.value.types[2].sells.ppk['2026-01']).toBeUndefined()
        expect(cells(w, 'Mixed')[11].element.value).toBe('88')
    })

    test('Apply does nothing for an empty, zero or negative price', async () => {
        const { w, doc } = await mountPage(SellingPrices)
        const box = w.find('[data-type="Mixed"] [data-field="fill-sell"]'); const btn = w.find('[data-type="Mixed"] [data-act="apply-sell"]')
        for (const v of ['', '0', '-3', 'x']) { await box.setValue(v); await btn.trigger('click') }
        expect(doc.plan.value.types[0].sells.ppk['2026-02']).toBeUndefined()
        expect(doc.plan.value.types[0].sells.ppk['2026-01']).toBe(75)
    })

    test('the yearly growth is shown and changes the plan', async () => {
        const { w, doc } = await mountPage(SellingPrices)
        const g = w.find('[data-field="growth-sell"]')
        expect(g.element.value).toBe('5')
        await typeInto(g, '7.5')
        expect(doc.plan.value.growth.sell).toBe(7.5)
    })

    test('no active type: a note and no table', async () => {
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ types: mkPlan().types.map((t) => ({ ...t, active: false })) }) }) })
        const { w } = await mountPage(SellingPrices)
        expect(w.find('[data-part="no-types"]').exists()).toBe(true)
        expect(w.find('[data-part="price-table"]').exists()).toBe(false)
    })

    test('a viewer sees the prices but cannot change anything: boxes disabled, no Apply, nothing sent', async () => {
        const { w } = await mountPage(SellingPrices, false)
        expect(cells(w, 'Mixed')[0].element.disabled).toBe(true)
        expect(w.find('[data-field="growth-sell"]').element.disabled).toBe(true)
        expect(w.find('[data-act="apply-sell"]').exists()).toBe(false)
        await vi.advanceTimersByTimeAsync(2000)
        expect(axios.put).not.toHaveBeenCalled()
    })

    test('asks for no extra figures', async () => {
        await mountPage(SellingPrices)
        expect(calcs().every((c) => c[1].parts === undefined)).toBe(true)
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(SellingPrices)
        expect(txt(w, '[data-part="sell-growth"]')).toContain('أسعار البيع')
        expect(w.find('[data-act="apply-sell"]').text()).toBe('تطبيق')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Steps/SalesCostOfSales.vue', () => {
    test('shows a waiting line until the figures arrive', async () => {
        const doc = await loaded(true, [])
        const w = keep(openPage(SalesCostOfSales, { doc, canEdit: true }, { attachTo: document.body }))
        expect(w.find('[data-part="sales-loading"]').exists()).toBe(true)
    })

    test('the seven tiles show the server figures in millions where V8 does', async () => {
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        expect(txt(w, '[data-tile="revenue"]')).toContain('12.50')
        expect(txt(w, '[data-tile="cogs"]')).toContain('9.00')
        expect(txt(w, '[data-tile="mloss"]')).toContain('0.25')
        expect(txt(w, '[data-tile="gp"]')).toContain('3.25')
        expect(txt(w, '[data-tile="gm"]')).toContain('26.0%')
        expect(txt(w, '[data-tile="mph"]')).toContain('33,163')
        expect(txt(w, '[data-tile="peak"]')).toContain('4.50')
        expect(w.findAll('.chart-stub').map((c) => c.attributes('data-kind'))).toEqual(['group', 'lines'])
    })

    test('a loss shows the gross-profit tile as a warning; a profit as fine', async () => {
        let { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        expect(w.find('[data-tile="gp"]').classes()).toContain('ok')
        salesFig = mkSales({ tiles: { ...mkSales().tiles, gp: -100, gm: null, mph: null, peakNeed: 0, peakYm: null } })
        ;({ w } = await mountPage(SalesCostOfSales, true, ['sales']))
        expect(w.find('[data-tile="gp"]').classes()).toContain('warn')
        expect(txt(w, '[data-tile="gm"]')).toContain('n/a')
        expect(txt(w, '[data-tile="mph"]')).toContain('n/a')
        expect(txt(w, '[data-tile="peak"]')).toContain('cash never goes negative')
        expect(w.find('[data-tile="peak"]').classes()).toContain('ok')
    })

    test('month table: a month without sales shows a dash for the margin; negative cash is red; there is a total row', async () => {
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        const jan = w.find('[data-month="2026-01"]').findAll('td')
        expect(jan[5].text()).toBe('—')
        expect(jan[11].classes()).toContain('neg'); expect(jan[12].classes()).toContain('neg')
        expect(w.find('[data-month="2026-02"]').findAll('td')[11].classes()).not.toContain('neg')
        expect(txt(w, '[data-part="month-total"]')).toContain('12,500,000')
    })

    test('batch table: opening herd is labelled, a batch not yet sold says "After the plan"', async () => {
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        const a = w.find('[data-batch="0"]'); const b = w.find('[data-batch="1"]')
        expect(a.attributes('data-opening')).toBe('1'); expect(a.text()).toContain('Opening herd'); expect(a.text()).toContain('20.5')
        expect(a.find('[data-part="sold-in"]').text()).toContain('Feb')           // the month it is sold, not the month it was bought
        expect(b.attributes('data-opening')).toBe('0'); expect(b.find('[data-part="sold-in"]').text()).toBe('After the plan')
        expect(b.findAll('td')[5].text()).toBe('—')
        expect(a.findAll('td')[9].classes()).toContain('neg')
    })

    test('batch table shows one cattle type at a time with a toggle and a total', async () => {
        salesFig = mkSales({ batches: [
            { type: 'Holstein', opening: false, fromYm: '2026-01', head: 10, w0: 200, cycle: 6, soldYm: '2026-02', soldHead: 10, saleW: 400, costPerHead: 100, rev: 1000, gp: 100, mph: 10 },
            { type: 'Baladi', opening: false, fromYm: '2026-01', head: 5, w0: 150, cycle: 6, soldYm: '2026-02', soldHead: 5, saleW: 300, costPerHead: 100, rev: 500, gp: 50, mph: 10 },
            { type: 'Holstein', opening: false, fromYm: '2026-02', head: 4, w0: 200, cycle: 6, soldYm: null, soldHead: null, saleW: 400, costPerHead: 100, rev: 0, gp: 0, mph: 0 },
        ] })
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        expect(w.findAll('[data-part="type-toggle"] button').map((b) => b.text())).toEqual(['Holstein', 'Baladi'])
        expect(w.findAll('[data-batch]').map((r) => r.attributes('data-batch'))).toEqual(['0', '2'])
        expect(w.find('[data-part="batch-total"]').text()).toContain('1,000')
        await w.find('[data-type="Baladi"]').trigger('click')
        expect(w.findAll('[data-batch]').map((r) => r.attributes('data-batch'))).toEqual(['1'])
    })

    test('the three scenarios appear in order with the selected one marked', async () => {
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        const rows = w.findAll('[data-scenario]')
        expect(rows.map((r) => r.attributes('data-scenario'))).toEqual(['low', 'base', 'high'])
        expect(rows.map((r) => r.attributes('data-selected'))).toEqual(['0', '1', '0'])
        expect(rows[1].text()).toContain('Base (selected)'); expect(rows[0].text()).toContain('Low'); expect(rows[0].text()).not.toContain('selected')
        expect(rows[0].findAll('td')[5].text()).toBe('—')
        expect(rows[2].findAll('td')[8].text()).toContain('Mar')
    })

    test('no batches: a plain line', async () => {
        salesFig = mkSales({ batches: [] })
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        expect(txt(w, '[data-part="batch-table"]')).toContain('No batch in the plan')
    })

    test('notes: the how-it-is-worked-out note is always there; the no-opening-herd note has a button to step 2', async () => {
        let { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        expect(w.find('[data-note="how"]').exists()).toBe(true); expect(w.find('[data-note="no-open"]').exists()).toBe(false)
        salesFig = mkSales({ notes: { noOpen: true } })
        ;({ w } = await mountPage(SalesCostOfSales, true, ['sales']))
        await w.find('[data-act="go-buy"]').trigger('click')
        expect(w.emitted('go')[0]).toEqual(['buy'])
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(SalesCostOfSales, true, ['sales'])
        expect(txt(w, '[data-tile="revenue"]')).toContain('الإيراد')
        expect(txt(w, '[data-part="scenario-table"]')).toContain('أساسي (المحدد)')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Show.vue — steps 5, 6 and 7 inside the study', () => {
    const study = (o = {}) => ({ id: 1, name: 'Base plan', notes: null, status: 'draft', scenario: 'base', start_ym: '2026-01', end_ym: '2027-02', months: 14, docs: {}, ...o })
    const props = (o = {}) => ({ company: { id: 5, name_en: 'D', name_ar: 'د' }, study: study(), step: 'assump', can: { create: true, edit: true, delete: true }, lengths: [12, 24], multiple: false, launcherUrl: '/l', ...o })
    const mountShow = async (o) => { const w = keep(openPage(Show, props(o), { attachTo: document.body })); await flush(); return w }

    test('step 5 asks for the flow figures and shows the page', async () => {
        const w = await mountShow({ step: 'flow' })
        expect(w.find('[data-part="herd-flow"]').exists()).toBe(true)
        expect(calcs().some((c) => JSON.stringify(c[1].parts) === '["flow"]')).toBe(true)
        expect(w.find('[data-tile="bought"]').exists()).toBe(true)
    })

    test('step 6 shows the price table and asks for no extra figures', async () => {
        const w = await mountShow({ step: 'price' })
        expect(w.find('[data-part="selling-prices"]').exists()).toBe(true)
        expect(calcs().every((c) => c[1].parts === undefined)).toBe(true)
    })

    test('step 7 asks for the sales figures only', async () => {
        const w = await mountShow({ step: 'sales' })
        expect(w.find('[data-part="sales-cogs"]').exists()).toBe(true)
        expect(calcs().every((c) => !c[1].parts || JSON.stringify(c[1].parts) === '["sales"]')).toBe(true)
        expect(w.find('[data-tile="revenue"]').exists()).toBe(true)
    })

    test('the button in the no-opening-herd note takes the user to step 2', async () => {
        flowFig = mkFlow({ notes: { noOpen: true, over: 0 } })
        const w = await mountShow({ step: 'flow' })
        await w.find('[data-act="go-buy"]').trigger('click'); await flush()
        expect(w.find('[data-part="purchase-plan"]').exists()).toBe(true)
        expect(w.find('[data-part="herd-flow"]').exists()).toBe(false)
    })

    test('moving from step 5 to 7 changes the part asked for', async () => {
        const w = await mountShow({ step: 'flow' })
        await w.find('[data-step="sales"]').trigger('click'); await flush(); await vi.advanceTimersByTimeAsync(300); await flush()
        expect(calcs().some((c) => JSON.stringify(c[1].parts) === '["sales"]')).toBe(true)
        expect(w.find('[data-part="herd-flow"]').exists()).toBe(false)
        expect(w.find('[data-part="sales-cogs"]').exists()).toBe(true)
    })

    test('the Share page is the links panel, no longer a placeholder', async () => {
        const w = await mountShow({ step: 'share' })
        expect(w.find('[data-part="share-panel"]').exists()).toBe(true)
        expect(w.find('[data-part="page"]').text()).not.toContain('not built yet')
    })

    test('a viewer opening step 6 cannot type', async () => {
        const w = await mountShow({ step: 'price', can: { create: false, edit: false, delete: false } })
        expect(w.find('[data-cell="sell"]').element.disabled).toBe(true)
    })
})
