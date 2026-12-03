// ══════════════════════════════════════════════════════════════════
//  analysisReports.test.js
//
//  Cattle Analysis & Planning — the Reports tab (Stage 2c, Methodology #58):
//    Pages/Analysis/Reports.vue        groups, report list, options, period bar, result
//    Components/Analysis/ApChart.vue   the two new chart kinds (grouped columns, waterfall)
//
//  Protects:
//   • on opening it asks for the catalogue, then for the first report;
//   • groups and report buttons switch the report and send the report's defaults;
//   • an option change asks again with exactly that option;
//   • the period bar sends the preset / dates; the comparison row shows only for
//     reports that compare;
//   • tiles, tables (formats, signs, colours, badges, total row), notes and charts show;
//   • "needs a file" points to the Data tab; a server refusal is shown;
//   • a language change asks the server again in the other language;
//   • the Excel link carries the period and the options.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import axios from 'axios'
import { openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Reports from '../../resources/js/Pages/Analysis/Reports.vue'
import ApChart from '../../resources/js/Components/Analysis/ApChart.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn() } }))

const company = { id: 5, name_en: 'Delta Cattle', name_ar: 'دلتا' }
const period = (o = {}) => ({ preset: 'ytd', from: '2025-01-01', to: '2025-06-30', cmp_mode: 'ly', cmp_from: '2024-01-01', cmp_to: '2024-06-30', ...o })

const catalog = () => ({
    groups: [{ id: 'sales', label: 'Sales' }, { id: 'pur', label: 'Purchasing' }, { id: 'rat', label: 'Ratios' }],
    reports: [
        { id: 's1', group: 'sales', needs: ['sales'], cmp: false, title: 'Trend over time', desc: 'Sales month by month.', params: [{ k: 'metric', l: 'Measure', opts: [['sales', 'Sales'], ['head', 'Head sold']], def: 'sales' }, { k: 'gran', l: 'Period', opts: [['month', 'Monthly'], ['quarter', 'Quarterly']], def: 'month' }] },
        { id: 's2', group: 'sales', needs: ['sales'], cmp: true, title: 'Sales breakdown', desc: 'By type.', params: [] },
        { id: 'p1', group: 'pur', needs: ['purchases'], cmp: true, title: 'Purchases by supplier', desc: 'Suppliers.', params: [] },
        { id: 'r1', group: 'rat', needs: ['statements'], cmp: false, title: 'Liquidity ratios', desc: 'Short term.', params: [] },
    ],
})

const result = (o = {}) => ({
    missing: [],
    tiles: [{ l: 'Sales', v: '120,000', s: 'EGP', cls: '' }, { l: 'Margin', v: '17%', s: null, cls: 'ok' }, { l: 'Risk', v: 'High', s: 'watch out', cls: 'warn' }],
    charts: [{ title: 'Sales by month', kind: 'group', labels: ['Jan 25', 'Feb 25'], series: [{ name: 'Sales', v: [10, null] }], unit: 'EGP m', digits: 2 }],
    tables: [{
        title: 'Detail',
        cols: [{ k: 'g', l: 'Group', t: 'text' }, { k: 'sales', l: 'Sales', t: 'usd' }, { k: 'share', l: 'Share', t: 'pct' }, { k: 'vs', l: 'vs earlier', t: 'sp' }, { k: 'cost', l: 'Cost', t: 'sp', inv: true }, { k: 'fl', l: 'Latest', t: 'badge' }],
        rows: [{ g: 'Baladi', sales: 100000, share: 83.333, vs: 12.5, cost: 8, fl: { t: 'Good', c: 'good' } }, { g: 'Friesian', sales: 20000, share: 16.667, vs: -5, cost: -3, fl: { t: 'Weak', c: 'weak' } }, { g: 'Other', sales: null, share: null, vs: null, cost: null, fl: null }],
        total: { sales: 120000, share: 100 }, note: null,
    }],
    notes: [{ cls: 'ok', text: 'Reading: all fine.' }, { cls: '', text: 'Plain note.' }],
    ...o,
})

const answer = (id = 's1', o = {}) => ({ report: catalog().reports.find((r) => r.id === id), period: period(), params: Object.fromEntries((catalog().reports.find((r) => r.id === id).params).map((p) => [p.k, p.def])), result: result(), ...o })

let runAnswer
const settle = async () => { for (let i = 0; i < 4; i++) await nextTick(); await new Promise((r) => setTimeout(r, 0)); await nextTick() }
const mounted = []
const open = async () => {
    axios.get.mockImplementation((url) => Promise.resolve({ data: url === '/ap.reports.catalog' ? catalog() : runAnswer(url) }))
    const w = openPage(Reports, { company, multiple: false, launcherUrl: '/launcher' }, { attachTo: document.body })
    mounted.push(w)
    await settle()
    return w
}
const calls = (name) => axios.get.mock.calls.filter((c) => c[0].startsWith('/ap.reports.' + name))
const lastRun = () => calls('run').at(-1)

beforeEach(async () => {
    mounted.splice(0).forEach((w) => w.unmount())      // the language is shared, so old pages must stop listening
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr' } } })
    useLocale().setLocale('en')
    axios.get.mockReset()
    runAnswer = (url) => answer(url.split('/').pop())
    await nextTick()
})

// ══════════════════════════════════════════════════════════════════
describe('Reports — opening', () => {
    test('asks for the catalogue, then for the first report in the language of the page', async () => {
        await open()
        expect(calls('catalog')[0][1]).toEqual({ params: { lang: 'en' } })
        expect(lastRun()[0]).toBe('/ap.reports.run/s1')
        expect(lastRun()[1].params.lang).toBe('en')
    })

    test('shows the groups, the reports of the first group and the report description', async () => {
        const w = await open()
        expect(w.findAll('[data-group]').map((b) => b.text())).toEqual(['Sales', 'Purchasing', 'Ratios'])
        expect(w.findAll('[data-report]').map((b) => b.attributes('data-report'))).toEqual(['s1', 's2'])
        expect(w.find('[data-part="desc"]').text()).toBe('Sales month by month.')
        expect(w.find('[data-report="s1"]').classes()).not.toContain('btn-line')
        expect(w.find('[data-report="s2"]').classes()).toContain('btn-line')
    })

    test('the server period is shown in the period bar', async () => {
        const w = await open()
        expect(w.find('[data-date="from"]').element.value).toBe('2025-01-01')
        expect(w.find('[data-date="to"]').element.value).toBe('2025-06-30')
        expect(w.find('.pnote').text()).toBe('2025-01-01 → 2025-06-30')
    })

    test('a server refusal is shown', async () => {
        axios.get.mockImplementation((url) => url === '/ap.reports.catalog' ? Promise.resolve({ data: catalog() }) : Promise.reject({ response: { data: { errors: { from: ['The start date is after the end date.'] } } } }))
        const w = openPage(Reports, { company }, { attachTo: document.body })
        mounted.push(w)
        await settle()
        expect(w.find('[data-part="error"]').text()).toBe('The start date is after the end date.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Reports — choosing', () => {
    test('a group button shows that group and opens its first report', async () => {
        const w = await open()
        await w.find('[data-group="pur"]').trigger('click')
        await settle()
        expect(lastRun()[0]).toBe('/ap.reports.run/p1')
        expect(w.findAll('[data-report]').map((b) => b.attributes('data-report'))).toEqual(['p1'])
    })

    test('a report button opens that report with its default options', async () => {
        const w = await open()
        await w.find('[data-report="s2"]').trigger('click')
        await settle()
        expect(lastRun()[0]).toBe('/ap.reports.run/s2')
        expect(lastRun()[1].params.params).toEqual({})
    })

    test('options are listed and a change asks again with exactly that option', async () => {
        const w = await open()
        expect(w.findAll('[data-param]').map((s) => s.attributes('data-param'))).toEqual(['metric', 'gran'])
        const sel = w.find('[data-param="metric"]')
        sel.element.value = 'head'
        await sel.trigger('change')
        await settle()
        expect(lastRun()[1].params.params).toEqual({ metric: 'head', gran: 'month' })
    })

    test('the comparison row shows only for reports that compare', async () => {
        const w = await open()
        expect(w.find('[data-part="cmp"]').exists()).toBe(false)
        await w.find('[data-report="s2"]').trigger('click')
        await settle()
        expect(w.find('[data-part="cmp"]').exists()).toBe(true)
        expect(w.find('.pnote').text()).toContain('compared with 2024-01-01 → 2024-06-30')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Reports — period bar', () => {
    test('a preset asks for that preset and keeps the comparison mode', async () => {
        const w = await open()
        await w.find('[data-preset="l12"]').trigger('click')
        await settle()
        expect(lastRun()[1].params.preset).toBe('l12')
        expect(lastRun()[1].params.cmp_mode).toBe('ly')
    })

    test('a preset after a custom comparison goes back to "one year earlier"', async () => {
        runAnswer = (url) => answer(url.split('/').pop(), { period: period({ cmp_mode: 'custom' }) })
        const w = await open()
        await w.find('[data-preset="all"]').trigger('click')
        await settle()
        expect(lastRun()[1].params).toEqual(expect.objectContaining({ preset: 'all', cmp_mode: 'ly' }))
    })

    test('typing a start date sends both dates', async () => {
        const w = await open()
        const el = w.find('[data-date="from"]')
        el.element.value = '2025-02-01'
        await el.trigger('change')
        await settle()
        expect(lastRun()[1].params).toMatchObject({ from: '2025-02-01', to: '2025-06-30' })
    })

    test('an unfinished date is ignored', async () => {
        const w = await open()
        const before = calls('run').length
        const el = w.find('[data-date="from"]')
        el.element.value = ''
        await el.trigger('change')
        await settle()
        expect(calls('run').length).toBe(before)
    })

    test('the comparison buttons and dates send the comparison', async () => {
        const w = await open()
        await w.find('[data-report="s2"]').trigger('click')
        await settle()
        await w.find('[data-cmpmode="prev"]').trigger('click')
        await settle()
        expect(lastRun()[1].params).toMatchObject({ from: '2025-01-01', to: '2025-06-30', cmp_mode: 'prev' })
        const el = w.find('[data-date="cmp_from"]')
        el.element.value = '2023-01-01'
        await el.trigger('change')
        await settle()
        expect(lastRun()[1].params).toMatchObject({ cmp_mode: 'custom', cmp_from: '2023-01-01', cmp_to: '2024-06-30' })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Reports — the result', () => {
    test('tiles show label, value, small text and the ok / warn colour', async () => {
        const w = await open()
        const t = w.findAll('[data-tile]')
        expect(t).toHaveLength(3)
        expect(t[0].text()).toContain('120,000')
        expect(t[1].classes()).toContain('ok')
        expect(t[2].classes()).toContain('warn')
        expect(t[2].text()).toContain('watch out')
    })

    test('table cells are formatted by column type; empty cells show a dash', async () => {
        const w = await open()
        const cells = w.findAll('[data-row]')[0].findAll('td').map((c) => c.text())
        expect(cells).toEqual(['Baladi', '100,000', '83.3%', '+12.5%', '+8.0%', 'Good'])
        expect(w.findAll('[data-row]')[2].findAll('td').map((c) => c.text()).slice(1, 5)).toEqual(['–', '–', '–', '–'])
    })

    test('every number type is shown with its own decimals and sign', async () => {
        const cols = [['int', 'n'], ['n1', 'n'], ['n2', 'n'], ['sg', 'n'], ['sgi', 'n'], ['pct', 'n'], ['date', 'd']].map(([t], i) => ({ k: 'c' + i, l: t, t }))
        runAnswer = () => answer('s1', { result: result({ tables: [{ title: 'Formats', cols, rows: [{ c0: 1234.56, c1: 1234.56, c2: 1234.567, c3: 2.345, c4: 7.6, c5: 12.34, c6: '2025-01-01' }, { c0: 0, c1: 0, c2: 0, c3: -2.345, c4: -7.6, c5: 0, c6: null }], total: null, note: null }] }) })
        const w = await open()
        const [a, b] = w.findAll('[data-row]').map((r) => r.findAll('td').map((c) => c.text()))
        expect(a).toEqual(['1,235', '1,234.6', '1,234.57', '+2.35', '+8', '12.3%', '2025-01-01'])
        expect(b).toEqual(['0', '0.0', '0.00', '-2.35', '-8', '0.0%', '–'])
    })

    test('a rise is green, a fall is red; for a cost column (inv) it is the other way round', async () => {
        const w = await open()
        const [a, b] = w.findAll('[data-row]')
        expect(a.findAll('td')[3].classes()).toContain('pos')
        expect(b.findAll('td')[3].classes()).toContain('neg')
        expect(a.findAll('td')[4].classes()).toContain('neg')     // cost rose → bad
        expect(b.findAll('td')[4].classes()).toContain('pos')     // cost fell → good
    })

    test('the badge cell shows the text with the good / watch / weak colour', async () => {
        const w = await open()
        const [a, b, c] = w.findAll('[data-row]')
        expect(a.find('.badge').classes()).toContain('b-green')
        expect(b.find('.badge').classes()).toContain('b-red')
        expect(c.find('.badge').exists()).toBe(false)
    })

    test('the total row says Total and shows only the totals it has', async () => {
        const w = await open()
        const cells = w.find('[data-total]').findAll('td').map((c) => c.text())
        expect(cells[0]).toBe('Total')
        expect(cells[1]).toBe('120,000')
        expect(cells[2]).toBe('100.0%')
        expect(cells[3]).toBe('')
    })

    test('a table without totals has no total row; notes show with their colour', async () => {
        runAnswer = () => answer('s1', { result: result({ tables: [{ ...result().tables[0], total: null }] }) })
        const w = await open()
        expect(w.find('[data-total]').exists()).toBe(false)
        const n = w.findAll('[data-note]')
        expect(n.map((x) => x.text())).toEqual(['Reading: all fine.', 'Plain note.'])
        expect(n[0].classes()).toContain('ok')
    })

    test('every chart gets a card with its title', async () => {
        const w = await open()
        expect(w.findAll('[data-chart] h3').map((h) => h.text())).toEqual(['Sales by month'])
        expect(w.find('[data-chart] svg').exists()).toBe(true)
    })

    test('a report that needs a missing file points to the Data tab', async () => {
        runAnswer = () => answer('p1', { result: { missing: ['purchases', 'expenses'], tiles: [], charts: [], tables: [], notes: [] } })
        const w = await open()
        const m = w.find('[data-part="missing"]')
        expect(m.text()).toContain('purchases file, expenses file')
        expect(m.find('a').attributes('data-href')).toBe('/ap.data.index')
        expect(w.find('[data-tile]').exists()).toBe(false)
        expect(w.find('[data-act="export"]').exists()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Reports — export, print and language', () => {
    test('the Excel link carries the period and the chosen options', async () => {
        const w = await open()
        const href = w.find('[data-act="export"]').attributes('href')
        const [path, qs] = href.split('?')
        expect(path).toBe('/ap.reports.export/s1')
        const q = new URLSearchParams(qs)
        expect(q.get('from')).toBe('2025-01-01')
        expect(q.get('cmp_from')).toBe('2024-01-01')
        expect(q.get('params[metric]')).toBe('sales')
        expect(q.get('lang')).toBe('en')
    })

    test('Print opens the print dialog', async () => {
        const spy = vi.spyOn(window, 'print').mockImplementation(() => {})
        const w = await open()
        await w.find('[data-act="print"]').trigger('click')
        expect(spy).toHaveBeenCalled()
    })

    test('switching to Arabic asks the server again, in Arabic', async () => {
        await open()
        useLocale().setLocale('ar')
        await settle()
        expect(calls('catalog').at(-1)[1].params.lang).toBe('ar')
        expect(lastRun()[1].params.lang).toBe('ar')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('ApChart — grouped columns and waterfall', () => {
    const mount = (props) => openPage(ApChart, props)

    test('group: one bar per value, a gap for a missing one, negative bars red, legend with 2+ series', () => {
        const w = mount({ kind: 'group', plain: true, labels: ['Jan 25', 'Feb 25'], series: [{ name: 'A', v: [10, null] }, { name: 'B', v: [-4, 6] }], unit: 'EGP', digits: 0 })
        const bars = w.findAll('rect')
        expect(bars).toHaveLength(3)
        expect(bars.map((b) => b.attributes('fill'))).toEqual(['var(--c1)', 'var(--neg)', 'var(--c2)'])
        expect(w.find('rect title').text()).toContain('Jan 25 · A: 10 EGP')
        expect(w.findAll('.apc-legend li').map((l) => l.text())).toEqual(['A', 'B'])
        expect(w.findAll('.apc-x').map((t) => t.text())).toContain('Jan 25')     // plain labels are not cut
    })

    test('group: the negative bar hangs below the zero line', () => {
        const w = mount({ kind: 'group', labels: ['a'], series: [{ name: 'A', v: [-5] }] })
        const zero = +w.find('.apc-axis').attributes('y1')
        const bar = w.find('rect')
        expect(+bar.attributes('y')).toBeGreaterThanOrEqual(zero - 0.01)
    })

    test('a single series has no legend', () => {
        expect(mount({ kind: 'group', labels: ['a'], series: [{ name: 'A', v: [1] }] }).find('.apc-legend').exists()).toBe(false)
    })

    test('waterfall: totals blue, drops red, one bar per step, hover text with the value', () => {
        const w = mount({ kind: 'waterfall', unit: 'EGP m', steps: [{ name: 'Sales', v: 120, total: true }, { name: 'Costs', v: -95 }, { name: 'Profit', v: 25, total: true }] })
        const bars = w.findAll('rect')
        expect(bars.map((b) => b.attributes('fill'))).toEqual(['var(--c1)', 'var(--neg)', 'var(--c1)'])
        expect(w.findAll('rect title')[1].text()).toBe('Costs: -95.00 EGP m')
        // the drop starts at the top of "Sales" and ends where "Profit" begins
        const [s, c, p] = bars.map((b) => [+b.attributes('y'), +b.attributes('height')])
        expect(c[0]).toBeCloseTo(s[0], 1)
        expect(c[0] + c[1]).toBeCloseTo(p[0], 1)
    })

    test('waterfall: a rise after a drop is green and starts where the drop ended', () => {
        const w = mount({ kind: 'waterfall', steps: [{ name: 'A', v: 100, total: true }, { name: 'B', v: -60 }, { name: 'C', v: 30 }] })
        const bars = w.findAll('rect')
        expect(bars[2].attributes('fill')).toBe('var(--pos)')
        const b = [+bars[1].attributes('y'), +bars[1].attributes('height')]
        const c = [+bars[2].attributes('y'), +bars[2].attributes('height')]
        expect(c[0] + c[1]).toBeCloseTo(b[0] + b[1], 1)
    })
})
