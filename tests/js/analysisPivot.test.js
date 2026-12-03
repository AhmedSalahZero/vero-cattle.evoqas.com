// ══════════════════════════════════════════════════════════════════
//  analysisPivot.test.js
//
//  Cattle Analysis & Planning — More Analysis (Stage 2d, Methodology #59):
//    Pages/Analysis/Pivot.vue
//
//  Protects:
//   • on opening it asks for the field list, then builds the first table with the view's defaults;
//   • view tabs and quick views change the request; a view without data points to the Data tab;
//   • double-click / Enter / drag-and-drop put fields in the right zone (a field is used once,
//     measures only go to Values, at most 3 dimensions a side and 6 values);
//   • chips: remove, value picker (search, select all, clear, apply; everything chosen = no filter);
//   • a value's measure and "as % of total" are sent; ratio measures have no % choice;
//   • the table: headers, row labels, subtotal and grand lines, number formats, empty cells,
//     negatives, click a number → the lines behind it (and nothing for an empty cell);
//   • empty and long-table messages; a server refusal is shown;
//   • a language change asks again; the Excel link carries the table; the layout tab is active.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import axios from 'axios'
import { openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Pivot from '../../resources/js/Pages/Analysis/Pivot.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const company = { id: 5, name_en: 'Delta Cattle', name_ar: 'دلتا' }
const v = (m, as = 'n') => ({ m, as })

const timeDims = [{ k: 'y', l: 'Year' }, { k: 'h', l: 'Half-year' }, { k: 'q', l: 'Quarter' }, { k: 'ym', l: 'Month' }]
const meta = (o = {}) => ({
    modes: [
        {
            id: 'sales', label: 'Sales', lines: 5,
            dims: [...timeDims, { k: 'type', l: 'Cattle type' }, { k: 'cust', l: 'Customer' }, { k: 'dur', l: 'Feeding duration' }],
            meas: [{ k: 'sales', l: 'Sales (EGP)', kind: 'amt' }, { k: 'head', l: 'Head sold', kind: 'qty' }, { k: 'price', l: 'Sale price per kg (EGP)', kind: 'ratio' }],
            def: { rows: ['type'], cols: ['y'], vals: [v('sales')] },
            presets: [{ l: 'Sales by cattle type and year', rows: ['type'], cols: ['y'], vals: [v('sales')] }, { l: 'Type mix by quarter', rows: ['type'], cols: ['q'], vals: [v('sales', 'ct')] }],
        },
        {
            id: 'purchases', label: 'Purchases', lines: 0,
            dims: [...timeDims, { k: 'supplier', l: 'Supplier' }], meas: [{ k: 'spend', l: 'Spend (EGP)', kind: 'amt' }],
            def: { rows: ['supplier'], cols: ['y'], vals: [v('spend')] }, presets: [],
        },
        {
            id: 'profit', label: 'Profitability (sales + expenses)', lines: 5,
            dims: timeDims, meas: [{ k: 'sales', l: 'Sales (EGP)', kind: 'amt' }, { k: 'gm', l: 'Gross margin %', kind: 'ratio' }],
            def: { rows: [], cols: ['q'], vals: [v('sales')] }, presets: [],
        },
    ],
    ...o,
})

const valMeta = (m = 'sales', as = 'n', o = {}) => ({ m, as, l: 'Sales (EGP)', kind: 'amt', d: 0, pc: false, ...o })
const cell = (x, n = 1) => ({ v: x, n })
const table = (o = {}) => ({
    state: { mode: 'sales', rows: ['type'], cols: ['y'], vals: [v('sales')], filters: {}, sel: {}, totals: true, subtotals: true, chart: true },
    empty: null, truncated: false, lineCount: 5,
    rowDims: ['Cattle type'],
    colHeads: [{ label: '2024', key: ['2024'], total: false }, { label: '2025', key: ['2025'], total: false }, { label: 'Total', key: [], total: true }],
    vals: [valMeta()],
    lines: [
        { kind: 'row', labels: ['Baladi'], r: ['Baladi'], cells: [cell(100000, 2), cell(100000, 2), cell(200000, 4)] },
        { kind: 'row', labels: ['Friesian'], r: ['Friesian'], cells: [cell(null, 0), cell(-5000), cell(-5000)] },
        { kind: 'total', labels: ['Grand total'], r: [], cells: [cell(100000, 2), cell(95000, 3), cell(195000, 5)] },
    ],
    chart: { kind: 'lines', title: 'Sales (EGP) by Cattle type and Year', unit: 'EGP m', digits: 1, labels: ['2024', '2025'], series: [{ name: 'Baladi', v: [0.1, 0.1] }] },
    ...o,
})

const values = (k) => ({ type: [{ v: 'Baladi', l: 'Baladi' }, { v: 'Friesian', l: 'Friesian' }, { v: 'Goat', l: 'Goat' }], ym: [{ v: '2025-02', l: 'Feb 25' }] }[k] ?? [])
const drillAnswer = () => ({
    cols: [{ k: 'date', l: 'Sale date', t: 'text' }, { k: 'cust', l: 'Customer', t: 'text' }, { k: 'sp', l: 'Sale price', t: 'int' }],
    rows: [{ date: '2025-02-10', cust: 'Ann', sp: 60000 }, { date: '2025-03-15', cust: 'Bob', sp: 40000 }],
    count: 250, shown: 2, sum: 100000, unit: 'EGP',
})

let metaAnswer
let runAnswer
const settle = async () => { for (let i = 0; i < 4; i++) await nextTick(); await new Promise((r) => setTimeout(r, 0)); await nextTick() }
const mounted = []
const open = async (props = {}) => {
    const w = openPage(Pivot, { company, multiple: false, launcherUrl: '/launcher', ...props }, { attachTo: document.body })
    mounted.push(w)
    await settle()
    return w
}
const gets = (name) => axios.get.mock.calls.filter((c) => c[0].startsWith('/ap.pivot.' + name))
const runs = () => axios.post.mock.calls.filter((c) => c[0] === '/ap.pivot.run')
const lastBody = () => runs().at(-1)[1]
const click = async (w, sel) => { await w.find(sel).trigger('click'); await settle() }
const dbl = async (w, sel) => { await w.find(sel).trigger('dblclick'); await settle() }
const dropOn = async (w, zone, payload) => {
    const e = { dataTransfer: { getData: () => JSON.stringify(payload) } }
    await w.find(`[data-zone="${zone}"]`).trigger('drop', e)
    await settle()
}
const chips = (w, zone) => w.findAll(`[data-chip="${zone}"]`)

beforeEach(async () => {
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr' } } })
    useLocale().setLocale('en')
    axios.get.mockReset()
    axios.post.mockReset()
    metaAnswer = () => meta()
    runAnswer = () => table()
    axios.get.mockImplementation((url) => Promise.resolve({ data: url === '/ap.pivot.meta' ? metaAnswer() : values(url.split('/').pop()) }))
    axios.post.mockImplementation((url) => Promise.resolve({ data: url === '/ap.pivot.run' ? runAnswer() : drillAnswer() }))
    await nextTick()
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — opening', () => {
    test('asks for the field list, then builds the first table with the defaults of the view', async () => {
        await open()
        expect(gets('meta')[0][1]).toEqual({ params: { lang: 'en' } })
        expect(runs()).toHaveLength(1)
        expect(lastBody()).toEqual({ mode: 'sales', rows: ['type'], cols: ['y'], vals: [v('sales')], filters: {}, sel: {}, totals: true, subtotals: true, chart: true })
        expect(runs()[0][2]).toEqual({ params: { lang: 'en' } })
    })

    test('shows the view tabs, the quick views and the fields (blue groups, green measures)', async () => {
        const w = await open()
        expect(w.findAll('[data-mode]').map((b) => b.text())).toEqual(['Sales', 'Purchases', 'Profitability (sales + expenses)'])
        expect(w.find('[data-mode="sales"]').classes()).toContain('on')
        expect(w.find('[data-mode="purchases"]').classes()).toContain('warn')
        expect(w.findAll('[data-preset]').map((b) => b.text())).toEqual(['Sales by cattle type and year', 'Type mix by quarter'])
        expect(w.findAll('.fitem.d').map((f) => f.text())).toEqual(['Year', 'Half-year', 'Quarter', 'Month', 'Cattle type', 'Customer', 'Feeding duration'])
        expect(w.findAll('.fitem.m').map((f) => f.text())).toEqual(['Sales (EGP)', 'Head sold', 'Sale price per kg (EGP)'])
    })

    test('the defaults appear as chips in their zones', async () => {
        const w = await open()
        expect(chips(w, 'rows').map((c) => c.text())).toEqual(['Cattle type: all×'])
        expect(chips(w, 'cols').map((c) => c.text())).toEqual(['Year: all×'])
        expect(chips(w, 'vals')).toHaveLength(1)
        expect(w.find('[data-vm="0"]').element.value).toBe('sales')
        expect(w.find('[data-va="0"]').element.value).toBe('n')
    })

    test('is wrapped in the Analysis layout (tab "More Analysis" active)', async () => {
        const w = await open()
        const tabs = w.findAll('.tabbar button')
        expect(tabs[2].text()).toBe('More Analysis')
        expect(tabs[2].classes()).toContain('on')
    })

    test('a server refusal is shown', async () => {
        axios.post.mockImplementation(() => Promise.reject({ response: { data: { message: 'No company selected.' } } }))
        const w = await open()
        expect(w.find('[data-part="error"]').text()).toBe('No company selected.')
    })

    test('when the field list cannot be loaded a message is shown', async () => {
        axios.get.mockImplementation(() => Promise.reject({}))
        const w = await open()
        expect(w.find('[data-part="error"]').text()).toBe('The pivot could not be loaded. Please try again.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — views and quick views', () => {
    test('a quick view replaces rows, columns and values and clears the filters', async () => {
        const w = await open()
        await dropOn(w, 'filters', { k: 'cust', ft: 'd' })
        await click(w, '[data-preset="1"]')
        expect(lastBody()).toMatchObject({ rows: ['type'], cols: ['q'], vals: [v('sales', 'ct')], filters: {}, sel: {} })
        expect(chips(w, 'filters')).toHaveLength(0)
        expect(w.find('[data-va="0"]').element.value).toBe('ct')
    })

    test('a quick view also forgets the chosen values of a row or column', async () => {
        const w = await open()
        await click(w, '[data-chip="rows"] [data-pick="type"]')
        await w.find('[data-pv="Goat"]').setValue(false)
        await click(w, '[data-papply]')
        expect(lastBody().sel).toEqual({ type: ['Baladi', 'Friesian'] })
        await click(w, '[data-preset="0"]')
        expect(lastBody().sel).toEqual({})
    })

    test('a view tab starts that view from its own defaults', async () => {
        const w = await open()
        await click(w, '[data-mode="profit"]')
        expect(lastBody()).toMatchObject({ mode: 'profit', rows: [], cols: ['q'], vals: [v('sales')] })
        expect(w.find('[data-part="profit-note"]').exists()).toBe(true)
        expect(w.findAll('.fitem.d').map((f) => f.text())).toEqual(['Year', 'Half-year', 'Quarter', 'Month'])
    })

    test('a view without data points to the Data tab and asks nothing', async () => {
        const w = await open()
        const before = runs().length
        await click(w, '[data-mode="purchases"]')
        expect(w.find('[data-part="nodata"]').text()).toContain('No data is loaded for this view yet.')
        expect(w.find('[data-part="nodata"] a, [data-part="nodata"] [data-href]').attributes('data-href')).toBe('/ap.data.index')
        expect(runs().length).toBe(before)
        expect(w.find('[data-part="zones"]').exists()).toBe(false)
    })

    test('Reset restores the defaults and the switches', async () => {
        const w = await open()
        await dbl(w, '[data-field="cust"]')
        await w.find('[data-sw="totals"]').setValue(false)
        await settle()
        await click(w, '[data-act="reset"]')
        expect(lastBody()).toMatchObject({ rows: ['type'], cols: ['y'], totals: true, subtotals: true, chart: true })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — putting fields in zones', () => {
    test('double-click puts a group field in Rows and a measure in Values', async () => {
        const w = await open()
        await dbl(w, '[data-field="cust"]')
        expect(lastBody().rows).toEqual(['type', 'cust'])
        await dbl(w, '[data-field="head"]')
        expect(lastBody().vals).toEqual([v('sales'), v('head')])
    })

    test('Enter on a field does the same as a double-click', async () => {
        const w = await open()
        await w.find('[data-field="cust"]').trigger('keydown.enter')
        await settle()
        expect(lastBody().rows).toEqual(['type', 'cust'])
    })

    test('dropping on Columns moves a field out of Rows (a field is used once)', async () => {
        const w = await open()
        await dropOn(w, 'cols', { k: 'type', ft: 'd' })
        expect(lastBody()).toMatchObject({ rows: [], cols: ['y', 'type'] })
        await dropOn(w, 'rows', { k: 'y', ft: 'd' })
        expect(lastBody()).toMatchObject({ rows: ['y'], cols: ['type'] })
    })

    test('dropping a group field on Values, or a measure on Rows, does nothing', async () => {
        const w = await open()
        const n = runs().length
        await dropOn(w, 'vals', { k: 'cust', ft: 'd' })
        await dropOn(w, 'rows', { k: 'head', ft: 'm' })
        await dropOn(w, 'cols', { k: 'head', ft: 'm' })
        expect(runs().length).toBe(n)
    })

    test('a dropped thing that is not one of our fields is ignored', async () => {
        const w = await open()
        const n = runs().length
        await w.find('[data-zone="rows"]').trigger('drop', { dataTransfer: { getData: () => 'plain text' } })
        await w.find('[data-zone="rows"]').trigger('drop', { dataTransfer: { getData: () => '' } })
        await settle()
        expect(runs().length).toBe(n)
    })

    test('dropping on Filters adds a filter chip that does not restrict anything yet', async () => {
        const w = await open()
        const n = runs().length
        await dropOn(w, 'filters', { k: 'cust', ft: 'd' })
        expect(chips(w, 'filters').map((c) => c.text())).toEqual(['Customer: all×'])
        expect(lastBody().filters).toEqual({})
        expect(runs().length).toBe(n)                     // nothing changed in the request: no needless call
    })

    test('at most three dimensions a side and six values', async () => {
        const w = await open()
        for (const k of ['cust', 'dur', 'q', 'ym']) await dbl(w, `[data-field="${k}"]`)
        expect(lastBody().rows).toEqual(['type', 'cust', 'dur'])
        for (let i = 0; i < 8; i++) await dbl(w, '[data-field="head"]')
        expect(lastBody().vals).toHaveLength(6)
    })

    test('the drag start carries the field', async () => {
        const w = await open()
        const set = vi.fn()
        await w.find('[data-field="cust"]').trigger('dragstart', { dataTransfer: { setData: set } })
        expect(set).toHaveBeenCalledWith('text/plain', JSON.stringify({ k: 'cust', ft: 'd' }))
    })

    test('a zone lights up while a field is dragged over it', async () => {
        const w = await open()
        await w.find('[data-zone="rows"]').trigger('dragover')
        expect(w.find('[data-zone="rows"]').classes()).toContain('over')
        await w.find('[data-zone="rows"]').trigger('dragleave')
        expect(w.find('[data-zone="rows"]').classes()).not.toContain('over')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — chips and values', () => {
    test('the × removes a chip from rows, columns and values', async () => {
        const w = await open()
        await click(w, '[data-rm="cols|0"]')
        expect(lastBody().cols).toEqual([])
        await click(w, '[data-rm="rows|0"]')
        expect(lastBody().rows).toEqual([])
        await click(w, '[data-rm="vals|0"]')
        expect(lastBody().vals).toEqual([])
    })

    test('the × removes a filter chip and its chosen values', async () => {
        const w = await open()
        await dropOn(w, 'filters', { k: 'type', ft: 'd' })
        await click(w, '[data-pick="type"][data-pz="filters"]')
        await w.find('[data-pv="Goat"]').setValue(false)
        await click(w, '[data-papply]')
        expect(lastBody().filters).toEqual({ type: ['Baladi', 'Friesian'] })
        await click(w, '[data-rm="filters|type"]')
        expect(lastBody().filters).toEqual({})
    })

    test('changing a value\'s measure and "show as" is sent', async () => {
        const w = await open()
        await w.find('[data-vm="0"]').setValue('head')
        await settle()
        expect(lastBody().vals).toEqual([v('head')])
        await w.find('[data-va="0"]').setValue('rt')
        await settle()
        expect(lastBody().vals).toEqual([v('head', 'rt')])
    })

    test('a ratio measure has no "show as" choice and goes back to Value', async () => {
        const w = await open()
        await w.find('[data-va="0"]').setValue('gt')
        await w.find('[data-vm="0"]').setValue('price')
        await settle()
        expect(w.find('[data-va="0"]').exists()).toBe(false)
        expect(lastBody().vals).toEqual([v('price')])
        await w.find('[data-vm="0"]').setValue('sales')
        await settle()
        expect(w.find('[data-va="0"]').exists()).toBe(true)
    })

    test('the switches are sent', async () => {
        const w = await open()
        for (const k of ['totals', 'subtotals', 'chart']) await w.find(`[data-sw="${k}"]`).setValue(false)
        await settle()
        expect(lastBody()).toMatchObject({ totals: false, subtotals: false, chart: false })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — the value picker', () => {
    const openType = async (w) => {
        await click(w, '[data-chip="rows"] [data-pick="type"]')
    }

    test('asks for the values of the field in the current view and lists them all, all ticked', async () => {
        const w = await open()
        await openType(w)
        expect(gets('values').at(-1)).toEqual(['/ap.pivot.values/sales/type', { params: { lang: 'en' } }])
        expect(w.findAll('[data-pv]').map((c) => c.attributes('data-pv'))).toEqual(['Baladi', 'Friesian', 'Goat'])
        expect(w.findAll('[data-pv]').every((c) => c.element.checked)).toBe(true)
    })

    test('choosing some values restricts the rows (a selection) and the chip says how many', async () => {
        const w = await open()
        await openType(w)
        await w.find('[data-pv="Goat"]').setValue(false)
        await click(w, '[data-papply]')
        expect(lastBody().sel).toEqual({ type: ['Baladi', 'Friesian'] })
        expect(chips(w, 'rows')[0].text()).toBe('Cattle type: 2 of 3×')
        expect(w.find('[data-part="picker"]').exists()).toBe(false)
    })

    test('ticking everything again means "no restriction"', async () => {
        const w = await open()
        await openType(w)
        await w.find('[data-pv="Goat"]').setValue(false)
        await click(w, '[data-papply]')
        await openType(w)
        expect(w.find('[data-pv="Goat"]').element.checked).toBe(false)         // remembers the choice
        await click(w, '[data-pall]')
        await click(w, '[data-papply]')
        expect(lastBody().sel).toEqual({})
        expect(chips(w, 'rows')[0].text()).toBe('Cattle type: all×')
    })

    test('Clear unticks all (which also means no restriction when applied); Cancel changes nothing', async () => {
        const w = await open()
        await openType(w)
        await click(w, '[data-pnone]')
        expect(w.findAll('[data-pv]').some((c) => c.element.checked)).toBe(false)
        await click(w, '[data-pcancel]')
        expect(w.find('[data-part="picker"]').exists()).toBe(false)
        expect(lastBody().sel).toEqual({})
    })

    test('the search narrows the list', async () => {
        const w = await open()
        await openType(w)
        await w.find('[data-pq]').setValue('fri')
        expect(w.findAll('[data-pv]').map((c) => c.attributes('data-pv'))).toEqual(['Friesian'])
        await w.find('[data-pq]').setValue('zzz')
        expect(w.find('.excp-list').text()).toContain('Nothing matches.')
    })

    test('removing a field from the rows forgets its selection', async () => {
        const w = await open()
        await openType(w)
        await w.find('[data-pv="Goat"]').setValue(false)
        await click(w, '[data-papply]')
        await click(w, '[data-rm="rows|0"]')
        expect(lastBody().sel).toEqual({})
    })

    test('a filter chip says "n selected" and a month shows its readable label', async () => {
        const w = await open()
        await dropOn(w, 'filters', { k: 'type', ft: 'd' })
        await click(w, '[data-pick="type"][data-pz="filters"]')
        await w.find('[data-pv="Baladi"]').setValue(false)
        await click(w, '[data-papply]')
        expect(chips(w, 'filters')[0].text()).toBe('Cattle type: 2 selected×')
        await dropOn(w, 'filters', { k: 'ym', ft: 'd' })
        await click(w, '[data-pick="ym"]')
        expect(w.find('.excp-row').text()).toBe('Feb 25')
    })

    test('a failure to load the values is shown', async () => {
        const w = await open()
        axios.get.mockImplementation(() => Promise.reject({}))
        await openType(w)
        expect(w.find('[data-part="error"]').text()).toBe('The values could not be loaded.')
        expect(w.find('[data-part="picker"]').exists()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — the table', () => {
    test('headers, rows, empty cells and the grand total line', async () => {
        const w = await open()
        const t = w.find('[data-part="table"]')
        expect(t.findAll('thead th').map((h) => h.text())).toEqual(['Cattle type', '2024', '2025', 'Total'])
        const rows = t.findAll('tbody tr')
        expect(rows.map((r) => r.attributes('data-line'))).toEqual(['row', 'row', 'total'])
        expect(rows[0].findAll('td').map((c) => c.text())).toEqual(['Baladi', '100,000', '100,000', '200,000'])
        expect(rows[1].findAll('td').map((c) => c.text())).toEqual(['Friesian', '–', '-5,000', '-5,000'])
        expect(rows[2].classes()).toContain('tot')
        expect(rows[2].findAll('td')[1].text()).toBe('100,000')
    })

    test('negative amounts are marked, ratios and percentages are not', async () => {
        const w = await open()
        const cells = w.findAll('[data-line="row"]')[1].findAll('td')
        expect(cells[2].classes()).toContain('neg')
        expect(cells[1].classes()).not.toContain('neg')
        runAnswer = () => table({ vals: [valMeta('gm', 'n', { kind: 'ratio', d: 1, pc: true })], lines: [{ kind: 'row', labels: ['A'], r: ['A'], cells: [cell(-3.5), cell(20.8333), cell(1)] }] })
        await click(await open(), '[data-sw="chart"]')
        const w2 = mounted.at(-1)
        const c2 = w2.findAll('[data-line="row"]')[0].findAll('td')
        expect(c2.map((c) => c.text()).slice(1)).toEqual(['-3.5%', '20.8%', '1.0%'])
        expect(c2[1].classes()).not.toContain('neg')
    })

    test('numbers follow the formats of the value: ratios with their decimals, percentages with one', async () => {
        runAnswer = () => table({
            vals: [valMeta('price', 'n', { kind: 'ratio', d: 2 }), valMeta('sales', 'ct')],
            colHeads: [{ label: '2025', key: ['2025'], total: false }],
            lines: [{ kind: 'row', labels: ['A'], r: ['A'], cells: [cell(111.1111), cell(83.3333)] }],
        })
        const w = await open()
        expect(w.find('[data-line="row"]').findAll('td').map((c) => c.text()).slice(1)).toEqual(['111.11', '83.3%'])
    })

    test('several values put a second header line with the value names under every column', async () => {
        runAnswer = () => table({
            vals: [valMeta('sales'), valMeta('head', 'n', { l: 'Head sold', kind: 'qty' })],
            colHeads: [{ label: '2025', key: ['2025'], total: false }],
            lines: [{ kind: 'row', labels: ['A'], r: ['A'], cells: [cell(100), cell(2)] }],
        })
        const w = await open()
        const heads = w.findAll('thead tr')
        expect(heads).toHaveLength(2)
        expect(heads[0].find('[data-colhead]').attributes('colspan')).toBe('2')
        expect(heads[1].findAll('th').map((h) => h.text())).toEqual(['', 'Sales (EGP)', 'Head sold'])
    })

    test('a long value name is shortened in the second header line', async () => {
        const long = 'Cost: purchase, feed, medicine (EGP)'
        runAnswer = () => table({
            vals: [valMeta('sales', 'n', { l: long }), valMeta('head', 'n', { l: 'Head sold', kind: 'qty' })],
            colHeads: [{ label: '2025', key: ['2025'], total: false }],
            lines: [{ kind: 'row', labels: ['A'], r: ['A'], cells: [cell(100), cell(2)] }],
        })
        const w = await open()
        expect(w.findAll('thead tr')[1].findAll('th')[1].text()).toBe('Cost: purchase, feed, …')
    })

    test('with no columns every value is its own column', async () => {
        runAnswer = () => table({
            state: { ...table().state, cols: [] }, vals: [valMeta('sales'), valMeta('head', 'n', { l: 'Head sold', kind: 'qty' })],
            colHeads: [{ label: '', key: [], total: false }],
            lines: [{ kind: 'row', labels: ['A'], r: ['A'], cells: [cell(100), cell(2)] }],
        })
        const w = await open()
        expect(w.findAll('thead th').map((h) => h.text())).toEqual(['Cattle type', 'Sales (EGP)', 'Head sold'])
        expect(w.findAll('thead tr')).toHaveLength(1)
    })

    test('subtotal lines span the label columns', async () => {
        runAnswer = () => table({
            rowDims: ['Cattle type', 'Customer'],
            lines: [
                { kind: 'row', labels: ['Baladi', 'A'], r: ['Baladi', 'A'], cells: [cell(1, 1), cell(2, 1), cell(3, 2)] },
                { kind: 'row', labels: ['', 'C'], r: ['Baladi', 'C'], cells: [cell(1, 1), cell(2, 1), cell(3, 2)] },
                { kind: 'sub', labels: ['Baladi total'], r: ['Baladi'], cells: [cell(2, 2), cell(4, 2), cell(6, 4)] },
            ],
        })
        const w = await open()
        const sub = w.find('[data-line="sub"]')
        expect(sub.classes()).toContain('sub')
        expect(sub.find('td').attributes('colspan')).toBe('2')
        expect(sub.find('td').text()).toBe('Baladi total')
        expect(w.findAll('[data-line="row"]')[1].findAll('td')[0].text()).toBe('')           // repeated first label is blank
    })

    test('the footnote counts rows and columns', async () => {
        const w = await open()
        expect(w.find('[data-part="note"]').text()).toBe('2 rows × 2 columns. Click a number to see the lines behind it.')
    })

    test('the chart is drawn from the server\'s chart and can be absent', async () => {
        const w = await open()
        expect(w.find('[data-part="chart"] h3').text()).toBe('Sales (EGP) by Cattle type and Year')
        expect(w.find('[data-part="chart"] svg').exists()).toBe(true)
        runAnswer = () => table({ chart: null })
        await w.find('[data-sw="chart"]').setValue(false)
        await settle()
        expect(w.find('[data-part="chart"]').exists()).toBe(false)
    })

    test('nothing chosen under Values and nothing matching have their own messages', async () => {
        runAnswer = () => table({ empty: 'novalues', lines: [], colHeads: [], vals: [], chart: null })
        const w = await open()
        expect(w.find('[data-part="novalues"]').text()).toContain('Drag a measure into Values.')
        runAnswer = () => table({ empty: 'norows', lines: [], chart: null })
        await dbl(w, '[data-field="cust"]')
        expect(w.find('[data-part="norows"]').text()).toContain('No lines match these filters.')
        expect(w.find('[data-part="table"]').exists()).toBe(false)
    })

    test('a long table says it was cut', async () => {
        runAnswer = () => table({ truncated: true })
        const w = await open()
        expect(w.find('[data-part="truncated"]').text()).toContain('only the first rows and columns are shown')
    })

    test('an answer that arrives late for an older request is ignored', async () => {
        let release
        const slow = new Promise((r) => { release = r })
        let n = 0
        axios.post.mockImplementation(() => (++n === 2 ? slow : Promise.resolve({ data: table() })))
        const w = await open()
        await dbl(w, '[data-field="cust"]')                       // slow request #2
        runAnswer = () => table({ rowDims: ['NEW'] })
        axios.post.mockImplementation(() => Promise.resolve({ data: table({ rowDims: ['NEW'] }) }))
        await dbl(w, '[data-field="dur"]')                        // fast request #3
        release({ data: table({ rowDims: ['OLD'] }) })
        await settle()
        expect(w.find('thead th').text()).toBe('NEW')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — the lines behind a number', () => {
    test('clicking a number asks for its lines with the row and column of that cell', async () => {
        const w = await open()
        await click(w, '[data-line="row"] td:nth-child(3)')                   // Baladi · 2025
        const call = axios.post.mock.calls.find((c) => c[0] === '/ap.pivot.drill')
        expect(call[1]).toMatchObject({ mode: 'sales', rows: ['type'], row: ['Baladi'], col: ['2025'] })
        expect(call[2]).toEqual({ params: { lang: 'en' } })
        expect(w.find('[data-part="drill"] h3').text()).toBe('Lines behind this number')
        expect(w.findAll('[data-drill-row]')).toHaveLength(2)
        expect(w.find('[data-drill-row]').findAll('td').map((t) => t.text())).toEqual(['2025-02-10', 'Ann', '60,000'])
    })

    test('the total column and the grand line send a shorter key', async () => {
        const w = await open()
        await click(w, '[data-line="total"] td:nth-child(4)')
        const call = axios.post.mock.calls.filter((c) => c[0] === '/ap.pivot.drill').at(-1)
        expect(call[1]).toMatchObject({ row: [], col: [] })
    })

    test('shows the count, the sum and that only the first lines are listed', async () => {
        const w = await open()
        await click(w, '[data-line="row"] td:nth-child(2)')
        expect(w.find('[data-drill-sum]').text()).toBe('250 lines · 100,000 EGP · showing the first 2')
    })

    test('an empty cell cannot be opened', async () => {
        const w = await open()
        await click(w, '[data-line="row"]:nth-child(2) td:nth-child(2)')       // Friesian · 2024: no lines
        expect(axios.post.mock.calls.some((c) => c[0] === '/ap.pivot.drill')).toBe(false)
        expect(w.find('[data-part="drill"]').exists()).toBe(false)
    })

    test('Close and a click outside both close it', async () => {
        const w = await open()
        await click(w, '[data-line="row"] td:nth-child(2)')
        await click(w, '[data-drill-close]')
        expect(w.find('[data-part="drill"]').exists()).toBe(false)
        await click(w, '[data-line="row"] td:nth-child(2)')
        await w.find('[data-part="drill"]').trigger('click')
        expect(w.find('[data-part="drill"]').exists()).toBe(false)
    })

    test('a failure is shown', async () => {
        const w = await open()
        axios.post.mockImplementation(() => Promise.reject({}))
        await click(w, '[data-line="row"] td:nth-child(2)')
        expect(w.find('[data-part="error"]').text()).toBe('The lines could not be loaded.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pivot — language and Excel', () => {
    test('a language change asks the server again in the other language', async () => {
        const w = await open()
        useLocale().setLocale('ar')
        await settle()
        expect(gets('meta').at(-1)[1]).toEqual({ params: { lang: 'ar' } })
        expect(runs().at(-1)[2]).toEqual({ params: { lang: 'ar' } })
        expect(w.find('h2').text()).toBe('تحليل إضافي')
        expect(w.find('[data-act="reset"]').text()).toBe('إعادة ضبط')
    })

    test('the Excel link carries the language and the exact table', async () => {
        const w = await open()
        await dbl(w, '[data-field="cust"]')
        const href = w.find('[data-act="export"]').attributes('href')
        const [base, qs] = href.split('?')
        expect(base).toBe('/ap.pivot.export')
        const q = new URLSearchParams(qs)
        expect(q.get('lang')).toBe('en')
        expect(JSON.parse(q.get('state'))).toMatchObject({ mode: 'sales', rows: ['type', 'cust'], cols: ['y'], vals: [v('sales')] })
    })
})
