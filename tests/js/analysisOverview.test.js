// ══════════════════════════════════════════════════════════════════
//  analysisOverview.test.js
//
//  Cattle Analysis & Planning — the Overview (Stage 2b, Methodology #57):
//    Components/Analysis/AnalysisOverview.vue   period bar, tiles, charts, attention list
//    Components/Analysis/ApChart.vue            the four small SVG charts
//
//  Protects:
//   • it asks the server on opening and shows the period it gets back;
//   • preset buttons, the two date pairs and the comparison buttons each
//     ask the server for exactly what was chosen;
//   • tiles show value and change, coloured good/bad (gross margin shows points);
//   • the largest-customer tile warns from 40 %;
//   • the attention list is worded from the server's codes, in English
//     and Arabic, with the right icon and the "Open data checks" link;
//   • no data at all → points to the Data tab; no sales in the period → says so;
//   • a server refusal is shown and the old page stays;
//   • the charts draw what they are given (bars, gaps in lines, donut shares,
//     negative bars) and name the series in a legend only when there are 2+.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import axios from 'axios'
import { openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import AnalysisOverview from '../../resources/js/Components/Analysis/AnalysisOverview.vue'
import ApChart from '../../resources/js/Components/Analysis/ApChart.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn() } }))

const period = (o = {}) => ({ preset: 'ytd', from: '2025-01-01', to: '2025-06-30', cmp_mode: 'ly', cmp_from: '2024-01-01', cmp_to: '2024-06-30', data_from: '2024-03-10', as_of: '2025-06-20', ...o })
const tile = (value, change = null) => ({ value, change })
const answer = (o = {}) => ({
    period: period(), has_sales: true,
    tiles: {
        sales: tile(120000, 20), head: tile(3, 50), avgw: tile(383.3, -23.3), price: tile(104.35, 4.3), mph: tile(8333.3, -33.3),
        gm: { value: 20.8, points: -4.2 }, adg: tile(2.0, -20), top_customer: { share: 83.3, name: 'Delta Farm' },
    },
    charts: {
        months: ['2025-01', '2025-02', '2025-03'],
        stack: [{ name: 'Baladi', v: [0, 0.06, 0.04] }, { name: 'Friesian', v: [0, 0, 0.02] }],
        price: { sale: [null, 120, 92.31], purchase: [null, 150, 128.57] },
        customers: [{ name: 'Delta Farm', value: 0.1 }, { name: 'Nile', value: 0.02 }],
        types: [{ name: 'Baladi', head: 8, value: 8000 }, { name: 'Friesian', head: 5, value: -2000 }],
    },
    insights: [
        { cls: 'attn', code: 'customer_concentrated', p: { name: 'Delta Farm', share: 83 }, open: 's7', goto: null },
        { cls: 'attn', code: 'gm_fell', p: { points: 4.2, now: 20.8, before: 25, cmp_from: '2024-01-01', cmp_to: '2024-06-30' }, open: 's2', goto: null },
        { cls: 'done', code: 'best_duration', p: { name: '4 to 6 months', mph: 30000, head: 20 }, open: 's6', goto: null },
        { cls: 'attn', code: 'checks_bad', p: { count: 2 }, open: null, goto: 'checks' },
    ],
    ...o,
})

const open = async (res = answer()) => {
    axios.get.mockResolvedValue({ data: res })
    const w = openPage(AnalysisOverview, {}, { attachTo: document.body })
    await settle()
    return w
}
const settle = async () => { for (let i = 0; i < 4; i++) await nextTick(); await new Promise((r) => setTimeout(r, 0)); await nextTick() }
const lastParams = () => axios.get.mock.calls.at(-1)[1].params

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr' } } })
    useLocale().setLocale('en')
    axios.get.mockReset()
    await nextTick()
})

// ══════════════════════════════════════════════════════════════════
describe('Overview — loading and period bar', () => {
    test('asks the server on opening and shows the period it returns', async () => {
        const w = await open()
        expect(axios.get.mock.calls[0][0]).toBe('/ap.overview.data')
        expect(axios.get.mock.calls[0][1]).toEqual({ params: {} })
        expect(w.find('.lead').text()).toBe('2025-01-01 → 2025-06-30 · EGP')
        expect(w.find('[data-date="from"]').element.value).toBe('2025-01-01')
        expect(w.find('[data-date="cmp_to"]').element.value).toBe('2024-06-30')
        expect(w.find('[data-part="covers"]').text()).toContain('2024-03-10 → 2025-06-20')
        expect(w.find('.pnote').text()).toContain('2024-01-01 → 2024-06-30')
    })

    test('shows "Loading" until the server answers', () => {
        axios.get.mockReturnValue(new Promise(() => {}))
        const w = openPage(AnalysisOverview, {})
        expect(w.find('[data-part="loading"]').exists()).toBe(true)
    })

    test('the active preset and comparison are marked; the others are outlined', async () => {
        const w = await open()
        const on = (sel) => w.findAll(sel).filter((b) => !b.classes().includes('btn-line')).map((b) => b.attributes(sel.includes('preset') ? 'data-preset' : 'data-cmpmode'))
        expect(on('[data-preset]')).toEqual(['ytd'])
        expect(on('[data-cmpmode]')).toEqual(['ly'])
    })

    test('clicking a preset asks for that preset and keeps the comparison mode', async () => {
        const w = await open(answer({ period: period({ cmp_mode: 'prev' }) }))
        await w.find('[data-preset="l12"]').trigger('click')
        expect(lastParams()).toEqual({ preset: 'l12', cmp_mode: 'prev' })
    })

    test('a preset after a custom comparison goes back to "one year earlier"', async () => {
        const w = await open(answer({ period: period({ cmp_mode: 'custom' }) }))
        await w.find('[data-preset="all"]').trigger('click')
        expect(lastParams()).toEqual({ preset: 'all', cmp_mode: 'ly' })
    })

    test('changing the period dates asks for those dates', async () => {
        const w = await open()
        const el = w.find('[data-date="from"]')
        el.element.value = '2025-02-01'
        await el.trigger('change')
        expect(lastParams()).toEqual({ from: '2025-02-01', to: '2025-06-30', cmp_mode: 'ly' })
        const to = w.find('[data-date="to"]')
        to.element.value = '2025-05-31'
        await to.trigger('change')
        expect(lastParams()).toEqual({ from: '2025-01-01', to: '2025-05-31', cmp_mode: 'ly' })
    })

    test('changing a comparison date makes the comparison custom', async () => {
        const w = await open()
        const el = w.find('[data-date="cmp_from"]')
        el.element.value = '2024-02-01'
        await el.trigger('change')
        expect(lastParams()).toEqual({ from: '2025-01-01', to: '2025-06-30', cmp_mode: 'custom', cmp_from: '2024-02-01', cmp_to: '2024-06-30' })
    })

    test('a cleared or half-typed date asks nothing', async () => {
        const w = await open()
        const before = axios.get.mock.calls.length
        const el = w.find('[data-date="from"]')
        el.element.value = ''
        await el.trigger('change')
        expect(axios.get.mock.calls.length).toBe(before)
    })

    test('the comparison buttons ask for that mode with the same period', async () => {
        const w = await open()
        await w.find('[data-cmpmode="prev"]').trigger('click')
        expect(lastParams()).toEqual({ from: '2025-01-01', to: '2025-06-30', cmp_mode: 'prev' })
    })

    test('a server refusal is shown and the previous numbers stay', async () => {
        const w = await open()
        axios.get.mockRejectedValue({ response: { data: { errors: { from: ['The start date is after the end date.'] } } } })
        await w.find('[data-preset="ly"]').trigger('click')
        await settle()
        expect(w.find('[data-part="error"]').text()).toBe('The start date is after the end date.')
        expect(w.find('[data-part="tiles"]').exists()).toBe(true)
    })

    test('an unreadable failure shows a general message', async () => {
        axios.get.mockRejectedValue(new Error('offline'))
        const w = openPage(AnalysisOverview, {})
        await settle()
        expect(w.find('[data-part="error"]').text()).toContain('could not be loaded')
    })

    test('Print calls the browser print', async () => {
        window.print = vi.fn()
        const w = await open()
        await w.find('[data-act="print"]').trigger('click')
        expect(window.print).toHaveBeenCalledTimes(1)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Overview — empty states', () => {
    test('no sales loaded at all: points to the Data tab', async () => {
        const w = await open(answer({ has_sales: false, tiles: null, charts: null, insights: [], period: period({ data_from: null, as_of: null }) }))
        expect(w.find('[data-part="nodata"]').text()).toContain('No sales data is loaded yet')
        expect(w.find('[data-part="nodata"] a').attributes('data-href')).toBe('/ap.data.index')
        expect(w.find('[data-part="pbar"]').exists()).toBe(false)
    })

    test('no sales in this period: says so, keeps the period bar, shows the data range', async () => {
        const w = await open(answer({ has_sales: false, tiles: null, charts: null, insights: [] }))
        expect(w.find('[data-part="nosales"]').text()).toContain('No sales in this period')
        expect(w.find('[data-part="nosales"]').text()).toContain('2024-03-10 → 2025-06-20')
        expect(w.find('[data-part="pbar"]').exists()).toBe(true)
        expect(w.find('[data-part="tiles"]').exists()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Overview — tiles', () => {
    test('eight tiles in order with their values', async () => {
        const w = await open()
        const t = w.findAll('[data-tile]')
        expect(t.map((x) => x.attributes('data-tile'))).toEqual(['sales', 'head', 'avgw', 'price', 'mph', 'gm', 'adg', 'top'])
        expect(t[0].find('b').text()).toBe('120,000')
        expect(t[1].find('b').text()).toBe('3')
        expect(t[2].find('b').text()).toBe('383 kg')
        expect(t[3].find('b').text()).toBe('104.35')
        expect(t[4].find('b').text()).toBe('8,333')
        expect(t[5].find('b').text()).toBe('20.8%')
        expect(t[6].find('b').text()).toBe('2.00 kg')
    })

    test('amounts of a million or more are shown as "m"', async () => {
        const res = answer(); res.tiles.sales = tile(2345678, 5)
        const w = await open(res)
        expect(w.find('[data-tile="sales"] b').text()).toBe('2.35 m')
    })

    test('change chips: green for up, red for down, with the sign', async () => {
        const w = await open()
        const chip = (id) => w.find(`[data-tile="${id}"] [data-chip]`)
        expect(chip('sales').text()).toBe('+20.0%')
        expect(chip('sales').classes()).toContain('pos')
        expect(chip('avgw').text()).toBe('-23.3%')
        expect(chip('avgw').classes()).toContain('neg')
        expect(w.find('[data-tile="sales"]').text()).toContain('vs earlier period')
    })

    test('no change at all counts as good (green), not bad', async () => {
        const res = answer(); res.tiles.head.change = 0
        const w = await open(res)
        expect(w.find('[data-tile="head"] [data-chip]').text()).toBe('0.0%')
        expect(w.find('[data-tile="head"] [data-chip]').classes()).toContain('pos')
    })

    test('gross margin shows points, not percent', async () => {
        const w = await open()
        const g = w.find('[data-tile="gm"]')
        expect(g.find('[data-chip]').text()).toBe('-4.2')
        expect(g.text()).toContain('points vs earlier period')
        expect(g.find('[data-chip]').classes()).toContain('neg')
    })

    test('no earlier period: no chips', async () => {
        const res = answer(); res.tiles.sales.change = null; res.tiles.gm.points = null
        const w = await open(res)
        expect(w.find('[data-tile="sales"] [data-chip]').exists()).toBe(false)
        expect(w.find('[data-tile="gm"] [data-chip]').exists()).toBe(false)
    })

    test('units and unavailable values', async () => {
        const res = answer(); res.tiles.price = tile(null); res.tiles.gm.value = null
        const w = await open(res)
        expect(w.find('[data-tile="price"] b').text()).toBe('n/a')
        expect(w.find('[data-tile="gm"] b').text()).toBe('n/a')
        expect(w.find('[data-tile="mph"]').text()).toContain('EGP')
    })

    test('largest customer: share and name; warns from 40 %', async () => {
        const w = await open()
        const t = w.find('[data-tile="top"]')
        expect(t.find('b').text()).toBe('83%')
        expect(t.text()).toContain('Delta Farm')
        expect(t.classes()).toContain('warn')

        const res = answer(); res.tiles.top_customer = { share: 39.9, name: 'X' }
        expect((await open(res)).find('[data-tile="top"]').classes()).not.toContain('warn')
        res.tiles.top_customer = { share: 40, name: 'X' }
        expect((await open(res)).find('[data-tile="top"]').classes()).toContain('warn')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Overview — attention list', () => {
    test('words each code and marks it with the right icon', async () => {
        const w = await open()
        const li = w.findAll('[data-insight]')
        expect(li.map((x) => x.attributes('data-insight'))).toEqual(['customer_concentrated', 'gm_fell', 'best_duration', 'checks_bad'])
        expect(li[0].text()).toContain('One customer is 83% of sales')
        expect(li[0].text()).toContain('Delta Farm buys 83% of sales')
        expect(li[0].find('.fin-ico').text()).toBe('!')
        expect(li[1].text()).toContain('Gross margin fell 4.2 points')
        expect(li[1].text()).toContain('20.8% against 25.0% in 2024-01-01 → 2024-06-30')
        expect(li[2].classes()).toContain('done')
        expect(li[2].find('.fin-ico').text()).toBe('✓')
        expect(li[2].text()).toContain('Best feeding duration: 4 to 6 months')
        expect(li[3].text()).toContain('2 data checks need a look')
    })

    test('only the data-checks line has a button, and it opens the Data tab', async () => {
        const w = await open()
        const links = w.findAll('[data-insight] a')
        expect(links).toHaveLength(1)
        expect(links[0].attributes('data-href')).toBe('/ap.data.index')
    })

    test('every other code is worded', async () => {
        const codes = [
            ['customer_spread', { name: 'N', share: 20, top3: 55 }, 'Sales are spread across customers'],
            ['gm_up', { points: 1.5, now: 26, before: 24.5 }, 'Gross margin is up 1.5 points'],
            ['gm_stable', { points: 0.5, now: 24.5, before: 25 }, 'Gross margin is stable'],
            ['adg_dropped', { pct: 12, now: 2.2, before: 2.5 }, 'Daily gain dropped 12%'],
            ['adg_steady', { now: 2.5, before: 2.5 }, 'Daily gain is steady'],
            ['customers_lost', { count: 1, sales: 50000, pct: 50, cmp_from: 'a', cmp_to: 'b' }, '1 customer did not buy this period'],
            ['customers_lost', { count: 3, sales: 50000, pct: 50, cmp_from: 'a', cmp_to: 'b' }, '3 customers did not buy this period'],
            ['types_losing', { count: 1, types: [{ name: 'Loser', mph: -20000 }] }, '1 cattle type loses money per head'],
            ['types_losing', { count: 2, types: [{ name: 'A', mph: -1 }, { name: 'B', mph: -2 }] }, '2 cattle types lose money per head'],
            ['checks_bad', { count: 1 }, '1 data check needs a look'],
        ]
        const res = answer({ insights: codes.map(([code, p]) => ({ cls: 'attn', code, p, open: null, goto: null })) })
        const w = await open(res)
        const heads = w.findAll('[data-insight] b').map((b) => b.text())
        expect(heads).toEqual(codes.map((c) => c[2]))
        expect(w.find('[data-insight="types_losing"]').text()).toContain('Loser (-20,000 EGP)')
        expect(w.find('[data-insight="customers_lost"]').text()).toContain('50,000 EGP (50% of sales)')
    })

    test('the same list in Arabic', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const w = await open()
        expect(w.find('[data-insight="customer_concentrated"]').text()).toContain('عميل واحد يمثل')
        expect(w.find('h2').text()).toBe('نظرة عامة')
        expect(w.find('[data-tile="sales"]').text()).toContain('المبيعات')
        expect(w.find('[data-act="print"]').text()).toBe('طباعة')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('ApChart', () => {
    const mount = (props) => openPage(ApChart, props)

    test('stacked columns: one rect per non-zero piece, legend with 2+ series', () => {
        const w = mount({ kind: 'stack', labels: ['2025-01', '2025-02', '2025-03'], series: [{ name: 'Baladi', v: [0, 0.06, 0.04] }, { name: 'Friesian', v: [0, 0, 0.02] }], unit: 'EGP m', digits: 2 })
        expect(w.findAll('rect')).toHaveLength(3)
        expect(w.findAll('.apc-legend li').map((l) => l.text())).toEqual(['Baladi', 'Friesian'])
        expect(w.find('rect title').text()).toContain('Baladi: 0.06 EGP m')
        const heights = w.findAll('rect').map((r) => +r.attributes('height'))
        expect(heights[1]).toBeLessThan(heights[0])
    })

    test('a single series has no legend', () => {
        const w = mount({ kind: 'stack', labels: ['2025-01'], series: [{ name: 'Only', v: [1] }] })
        expect(w.find('.apc-legend').exists()).toBe(false)
    })

    test('the "other" series is grey', () => {
        const w = mount({ kind: 'stack', labels: ['2025-01'], series: [{ name: 'A', v: [1] }, { name: 'Rest', other: true, v: [1] }] })
        expect(w.findAll('rect').map((r) => r.attributes('fill'))).toEqual(['var(--c1)', 'var(--c6)'])
    })

    test('lines: a gap where a month has no value, one dot per value', () => {
        const w = mount({ kind: 'lines', labels: ['2025-01', '2025-02', '2025-03', '2025-04'], series: [{ name: 'Sale', v: [null, 120, 92, null], color: 'var(--c1)' }, { name: 'Buy', v: [null, 150, null, 130] }] })
        expect(w.findAll('circle')).toHaveLength(4)
        const paths = w.findAll('path').map((p) => p.attributes('d'))
        expect(paths[0].startsWith('M')).toBe(true)
        expect((paths[1].match(/M/g) || []).length).toBe(2)          // 150 … gap … 130 = two separate strokes
        expect(w.find('circle title').text()).toContain('2025-02 · Sale: 120.00')
    })

    test('donut: one arc per item, legend with shares', () => {
        const w = mount({ kind: 'donut', items: [{ name: 'A', value: 3 }, { name: 'B', value: 1 }, { name: 'Zero', value: 0 }], unit: 'EGP m' })
        expect(w.findAll('path')).toHaveLength(2)
        expect(w.findAll('.apc-legend li').map((l) => l.text())).toEqual(['A75%', 'B25%'])
        expect(w.find('path title').text()).toContain('A: 3.00 EGP m (75%)')
    })

    test('a donut with a single item is a full ring', () => {
        const w = mount({ kind: 'donut', items: [{ name: 'Solo', value: 5 }] })
        expect(w.findAll('path')).toHaveLength(1)
        expect(w.find('path').attributes('d')).not.toContain('NaN')
    })

    test('horizontal bars: negative values are red and go left of the axis', () => {
        const w = mount({ kind: 'hbar', labels: ['Baladi', 'Friesian'], series: [{ name: 'm', v: [8000, -2000] }], unit: 'EGP' })
        const r = w.findAll('rect')
        expect(r.map((x) => x.attributes('fill'))).toEqual(['var(--c3)', 'var(--neg)'])
        const axis = +w.find('.apc-axis').attributes('x1')
        expect(+r[0].attributes('x')).toBeGreaterThanOrEqual(axis)
        expect(+r[1].attributes('x') + +r[1].attributes('width')).toBeLessThanOrEqual(axis + 0.01)
        expect(w.findAll('.apc-val').map((t) => t.text())).toEqual(['8,000', '-2,000'])
    })

    test('empty or all-zero data draws without errors', () => {
        expect(() => mount({ kind: 'stack', labels: [], series: [] })).not.toThrow()
        expect(() => mount({ kind: 'lines', labels: ['a'], series: [{ name: 'x', v: [null] }] })).not.toThrow()
        expect(() => mount({ kind: 'donut', items: [] })).not.toThrow()
        expect(() => mount({ kind: 'hbar', labels: [], series: [{ name: 'x', v: [] }] })).not.toThrow()
    })
})
