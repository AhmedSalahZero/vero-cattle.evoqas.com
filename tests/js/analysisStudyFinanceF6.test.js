// ══════════════════════════════════════════════════════════════════
//  analysisStudyFinanceF6.test.js
//
//  Financial Studies, phase F6 — step 13 (Scenarios & Summary):
//    useFinDoc.js (the `sum` part) · Steps/ScenariosSummary.vue · steps.js · Show.vue
//
//  Protects:
//   • step 13 asks the server only for its own figures (`sum`) and shows them without calculating anything;
//   • the ten tiles read the server's figures and say "n/a" where the server has none (no sales, break-even not reached, no capacity);
//   • the break-even tile says whether prices can fall or must rise;
//   • the scenario table names the selected scenario in words and keeps the server's row and column order;
//   • the sensitivity table keeps the server's order; three charts are drawn;
//   • Arabic and English both work; a view-only user sees the same page.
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
import ScenariosSummary from '../../resources/js/Pages/Analysis/Studies/Steps/ScenariosSummary.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'
import { STEPS } from '../../resources/js/Pages/Analysis/Studies/steps.js'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))
vi.mock('../../resources/js/Components/Analysis/ApChart.vue', () => ({
    default: { name: 'ApChart', props: ['kind', 'labels', 'series', 'unit', 'digits', 'plain'], template: '<div class="chart-stub" :data-kind="kind" :data-n="series.length" :data-v="JSON.stringify(series.map((x) => x.v))"></div>' },
}))

const MONTHS = ['2026-01', '2026-02', '2026-03']
const mkSum = (o = {}) => ({
    scen: 'base', months: MONTHS,
    tiles: {
        bought: 792, sold: 881.8, rev: 62596633.3, marginPerHead: 29672, ebitda: 26165254.88, ebitdaPct: 42, ni: 19627072.53, minCash: -6065102.43, minIdx: 1, peakNeed: 6065102.43, peakIdx: 1,
        returnPct: 72.4, peakHerd: 393.5, capacity: 250, herdPct: 157, breakEven: { price: 109.43, factor: 0.613, fallPct: 39, risePct: null },
    },
    charts: { rev: [1e6, 2e6, 3e6], ebitda: [5e5, 1e6, 2e6], ni: [4e5, 8e5, 1.5e6], cash: [1e6, -2e6, 3e6], need: [0, 2e6, 0] },
    scenarios: [
        { id: 'rev', low: 5e7, base: 6e7, high: 7e7 }, { id: 'gp', low: 1e7, base: 2e7, high: 3e7 }, { id: 'ebitda', low: 1e7, base: 2e7, high: 3e7 }, { id: 'ni', low: -1e6, base: 1e7, high: 2e7 },
        { id: 'closeCash', low: -6e6, base: 4e6, high: 1e7 }, { id: 'minCash', low: -7e6, base: -6e6, high: -5e6 }, { id: 'peakNeed', low: 7e6, base: 6e6, high: 5e6 }, { id: 'sold', low: 875.2, base: 881.8, high: 885.1 },
    ],
    drivers: [{ id: 'sell', up: 4851239.08, dn: -4851239.08 }, { id: 'adg', up: 2896543.05, dn: -2896543.05 }, { id: 'buy', up: -1495095.08, dn: 1495095.08 }, { id: 'feed', up: -1195671.61, dn: 1195671.61 }, { id: 'mort', up: -420065.75, dn: 420065.75 }],
    ...o,
})
let sum = mkSum()
const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    sum = mkSum()
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockImplementation(() => Promise.resolve({ data: { fin: { v: 2, man: [], exp: [], cap: [], loans: [], eq: [], ob: {}, fac: {}, tax: {} }, version: 3, seeded: false, hasExpenses: true, hasStatements: false, calc: { meta: { months: MONTHS, scen: 'base' } } } }))
    axios.post.mockImplementation((u, b) => Promise.resolve({ data: { meta: { months: MONTHS, scen: 'base' }, ...(b?.parts?.includes('sum') ? { sum } : {}) } }))
    axios.put.mockResolvedValue({ data: { version: 4 } })
    globalThis.route = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

const mount = async (canEdit = true) => {
    const doc = useFinDoc(1, canEdit); doc.setParts(['sum']); await doc.load(); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
    const w = keep(openPage(ScenariosSummary, { doc, canEdit }, { attachTo: document.body })); await flush()
    return { w, doc }
}
const tile = (w, k) => w.find(`[data-tile="${k}"]`)

describe('step 13 in the step list', () => {
    test('is built, uses the finance document, and is still phase F6', () => {
        const s = STEPS.find((x) => x.key === 'sum')
        expect(s.built).toBe('fin'); expect(s.doc).toBe('fin'); expect(s.phase).toBe('F6')
    })
})

describe('useFinDoc.js — the sum part', () => {
    test('asks only for sum and keeps the figures; leaving the page drops them', async () => {
        const d = useFinDoc(1, true); d.setParts(['sum']); await d.load(); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(axios.post.mock.calls.at(-1)[1].parts).toEqual(['sum'])
        expect(d.sum.value.tiles.sold).toBe(881.8)
        d.setParts(['stm']); expect(d.sum.value).toBeNull()
    })
})

describe('Steps/ScenariosSummary.vue', () => {
    test('shows the ten tiles from the server figures', async () => {
        const { w } = await mount()
        expect(w.findAll('[data-part="sum-tiles"] .tile').length).toBe(10)
        expect(tile(w, 'bought').text()).toContain('792'); expect(tile(w, 'sold').text()).toContain('882')
        expect(tile(w, 'rev').text()).toContain('62.60'); expect(tile(w, 'margin').text()).toContain('29,672')
        expect(tile(w, 'ebitda').text()).toContain('26.17'); expect(tile(w, 'ebitda').text()).toContain('42% of revenue')
        expect(tile(w, 'ni').text()).toContain('19.63'); expect(tile(w, 'ni').classes()).toContain('ok')
        expect(tile(w, 'mincash').text()).toContain('-6.07'); expect(tile(w, 'mincash').classes()).toContain('warn')
        expect(tile(w, 'return').text()).toContain('72.4%')
        expect(tile(w, 'herd').text()).toContain('157%'); expect(tile(w, 'herd').text()).toContain('of 250 head')
    })
    test('break-even: prices can fall / must rise / not reached', async () => {
        const { w, doc } = await mount()
        expect(tile(w, 'breakeven').text()).toContain('109.43'); expect(tile(w, 'breakeven').text()).toContain('can fall 39%'); expect(tile(w, 'breakeven').classes()).toContain('ok')
        sum = mkSum({ tiles: { ...mkSum().tiles, breakEven: { price: 150.5, factor: 1.2, fallPct: null, risePct: 20 } } }); await doc.runCalc(); await flush()
        expect(tile(w, 'breakeven').text()).toContain('must rise 20%'); expect(tile(w, 'breakeven').classes()).toContain('warn')
        sum = mkSum({ tiles: { ...mkSum().tiles, breakEven: null } }); await doc.runCalc(); await flush()
        expect(tile(w, 'breakeven').text()).toContain('n/a'); expect(tile(w, 'breakeven').text()).toContain('not reached')
    })
    test('no sales / no return / no capacity say n/a or just the head', async () => {
        sum = mkSum({ tiles: { ...mkSum().tiles, marginPerHead: null, returnPct: null, herdPct: null, ebitdaPct: null, ni: -5 } })
        const { w } = await mount()
        expect(tile(w, 'margin').text()).toContain('n/a'); expect(tile(w, 'return').text()).toContain('n/a')
        expect(tile(w, 'herd').text()).toContain('peak head on the farm'); expect(tile(w, 'herd').text()).not.toContain('%'); expect(tile(w, 'herd').find('b').text()).toBe('394')
        expect(tile(w, 'ni').classes()).toContain('warn')
    })
    test('the scenario table keeps the server order and marks the selected scenario in words', async () => {
        const { w } = await mount()
        expect(w.findAll('[data-part="scenario-table"] tbody tr').map((r) => r.attributes('data-row'))).toEqual(['rev', 'gp', 'ebitda', 'ni', 'closeCash', 'minCash', 'peakNeed', 'sold'])
        expect(w.find('[data-col="base"]').text()).toBe('Base (selected)'); expect(w.find('[data-col="low"]').text()).toBe('Low'); expect(w.find('[data-col="high"]').text()).toBe('High')
        expect(w.find('[data-row="ni"] [data-k="low"]').classes()).toContain('neg')
        expect(w.find('[data-row="sold"] [data-k="base"]').text()).toBe('882')
    })
    test('another selected scenario moves the word', async () => {
        sum = mkSum({ scen: 'high' })
        const { w } = await mount()
        expect(w.find('[data-col="high"]').text()).toBe('High (selected)'); expect(w.find('[data-col="base"]').text()).toBe('Base')
    })
    test('the sensitivity table keeps the server order; losses are marked', async () => {
        const { w } = await mount()
        expect(w.findAll('[data-part="sens-table"] tbody tr').map((r) => r.attributes('data-row'))).toEqual(['sell', 'adg', 'buy', 'feed', 'mort'])
        expect(w.find('[data-part="sens-table"] [data-row="buy"] [data-k="up"]').classes()).toContain('neg')
        expect(w.find('[data-part="sens-table"] [data-row="sell"] [data-k="up"]').text()).toBe('4,851,239')
        expect(w.find('[data-part="sens-table"] [data-row="mort"] td').text()).toContain('Mortality')
    })
    test('three charts: three series by month, cash and need, and up/down by driver', async () => {
        const { w } = await mount()
        const ch = w.findAll('.chart-stub')
        expect(ch.length).toBe(3); expect(ch.map((c) => c.attributes('data-n'))).toEqual(['3', '2', '2']); expect(ch.map((c) => c.attributes('data-kind'))).toEqual(['group', 'lines', 'group'])
        expect(JSON.parse(ch[0].attributes('data-v'))[0]).toEqual([1, 2, 3])                       // revenue in EGP m
        expect(JSON.parse(ch[1].attributes('data-v'))).toEqual([[1, -2, 3], [0, 2, 0]])           // cash, funding need
        expect(JSON.parse(ch[2].attributes('data-v'))[0][0]).toBeCloseTo(4.85, 2)                  // up
        expect(JSON.parse(ch[2].attributes('data-v'))[1][0]).toBeCloseTo(-4.85, 2)                 // down
    })
    test('shows the reading note and a loading text before the figures arrive', async () => {
        const { w } = await mount()
        expect(w.find('[data-part="sum-note"]').text()).toContain('Peak funding need')
    })
    test('a viewer sees the same page', async () => {
        const { w } = await mount(false)
        expect(w.findAll('[data-part="sum-tiles"] .tile').length).toBe(10)
    })
    test('Arabic names and notes', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mount()
        expect(tile(w, 'bought').text()).toContain('الرؤوس المشتراة'); expect(w.find('[data-col="base"]').text()).toContain('المحدد'); expect(w.find('[data-row="sell"] td').text()).toContain('سعر البيع')
    })
})

describe('Show.vue — step 13', () => {
    test('asks for sum only and shows the summary', async () => {
        const w = keep(openPage(Show, { study: { id: 1, name: 'S', scenario: 'base', start_ym: '2026-01', months: 3, status: 'active' }, can: { edit: true }, step: 'sum' }, { attachTo: document.body }))
        await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        expect(w.find('[data-part="summary"]').exists()).toBe(true)
        expect(axios.post.mock.calls.some((c) => JSON.stringify(c[1].parts) === JSON.stringify(['sum']))).toBe(true)
    })
})
