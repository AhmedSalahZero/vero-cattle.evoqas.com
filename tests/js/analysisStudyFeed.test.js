// ══════════════════════════════════════════════════════════════════
//  analysisStudyFeed.test.js
//
//  Financial Studies, phase F2 — steps 3 (Feed Stock) and 4 (Feeding & Health):
//    feedPlan.js · usePlanDoc.js (parts) · Steps/FeedStock.vue · Steps/FeedingHealth.vue · and how Show.vue loads them
//
//  Protects:
//   • the edits of the prototype: ton means kg and 1,000; a typed ration unit is kept; adding and removing an item and a phase;
//     the "…" price copy; phases limited to 1–4; months 0–24 whole; mortality 0–100; every phase edit sets the base;
//   • each page asks the server only for the figures it shows, and shows them as they come (nothing is calculated here);
//   • the notes and chips of V8 appear when they should (no price, minimum purchase, no feed item, mixed units, no phase);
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
import { FEED_REF_PRICE, MAX_PHASES, addFeedItem, addPhase, clampMort, clampPhaseMonths, feedUnitDefaults, fillPriceRight, isTonUnit, removeFeedItem, removePhase, setItemField, syncPhaseBase } from '../../resources/js/Pages/Analysis/Studies/feedPlan.js'
import FeedStock from '../../resources/js/Pages/Analysis/Studies/Steps/FeedStock.vue'
import FeedingHealth from '../../resources/js/Pages/Analysis/Studies/Steps/FeedingHealth.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))

// ── fixtures ──────────────────────────────────────────────────────
const MONTHS = ['2026-01', '2026-02', '2026-03']
const item = (id, o = {}) => ({ id, name: `Item ${id}`, uom: 'ton', rUom: 'kg', conv: 1000, openQty: 12, openValue: 90000, cover: 15, moq: 8, prices: Object.fromEntries(MONTHS.map((m, i) => [m, 8000 + i * 100])), ...o })
const mkPlan = (o = {}) => ({
    v: 1, start: '2026-01', n: 3, scen: 'base', capacity: 0, custDays: 0, suppDays: 0,
    growth: { sell: 0, buy: 0, feed: 0 }, scenarios: {},
    feed: { nid: 2, items: [item('f1'), item('f2')] },
    types: [
        { name: 'Mixed', active: true, w0: 166, vacc: 100, med: 40, mort: 3, mortWhen: 'last', bh: 0, phases: [{ m: 5, adg: 1.29, ration: { f1: 8.59, f2: 0.2 } }, { m: 4, adg: 0.95, ration: { f1: 11.62, f2: 0.25 } }], pbase: [], buys: { head: {}, w: {}, ppk: {} }, sells: { ppk: {} } },
        { name: 'Idle', active: false, w0: 100, phases: [{ m: 3, adg: 1, ration: {} }], pbase: [], buys: { head: {}, w: {}, ppk: {} }, sells: { ppk: {} } },
    ],
    open: [], basis: [], ...o,
})
const mkCalc = () => ({ months: MONTHS, bought: [0, 0, 0], purch: [], vacc: [], cost: [0, 0, 0], totals: { bought: 0, purch: 0, vacc: 0, cost: 0 }, factor: 1, types: [], open: [] })
const det = (id, name, o = {}) => ({
    id, name, uom: 'ton', openQty: [12, 9, 6], purchQty: [8, 8, 8], cons: [11, 11, 11], closeQty: [9, 6, 3], cover: [20, 15, null], price: [8000, 8100, 8200], wac: [7500, 7900, 8000],
    purchCost: [64000, 64800, 65600], consCost: [82500, 86900, 88000], closeVal: [67500, 47400, 24000], minUsed: [0, 1, 0], openCostPerUnit: 7500, ...o,
})
const mkStock = (o = {}) => ({
    months: MONTHS, commonUom: 'ton',
    tiles: { purchased: 3000000, purchasedQty: 48, eaten: 2500000, openStock: 180000, endStock: 700000, costPerHeadDay: 61.5, paidMinusEaten: 500000 },
    rows: MONTHS.map((ym, i) => ({ ym, qty: 8 + i, pur: 1000000, con: 800000, stock: 300000 + i * 1000, fpd: i === 2 ? null : 60.25 })),
    items: [det('f1', 'Item f1'), det('f2', 'Item f2', { openCostPerUnit: null })],
    notes: { noItems: false, noPrice: [], minMonths: 0, mixedUnits: false }, ...o,
})
const ue = (o = {}) => ({ D: 9, saleW: 420.4, sold: 0.97, cost: 52000, rev: 60000, margin: 8000, perSold: 8247, perMonth: 889, buyCost: 30000, feedCost: 20000, medCost: 2000, costPerSold: 53608, revPerSold: 61855, ...o })
const mkFeed = (o = {}) => ({
    noItems: false, noActive: false,
    types: [
        { index: 0, active: true, ue: ue(), phases: [{ feedPerDay: 69.9, gain: 193.5 }, { feedPerDay: 91.2, gain: 114 }], gain: 307.5 },
        { index: 1, active: false, ue: null, phases: [{ feedPerDay: 0, gain: 90 }], gain: 90 },
    ], ...o,
})
const payload = (o = {}) => ({ plan: mkPlan(), version: 1, seeded: false, hasHistory: true, knownTypes: [], calc: mkCalc(), ...o })

const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
const ROUTE = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockResolvedValue({ data: payload() })
    // like the server: only the parts asked for come back
    axios.post.mockImplementation((u, b) => Promise.resolve({ data: { calc: mkCalc(), ...(b?.parts?.includes('stock') ? { stock: mkStock() } : {}), ...(b?.parts?.includes('feed') ? { feed: mkFeed() } : {}) } }))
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
const q = (w, sel) => w.find(sel)

// ══════════════════════════════════════════════════════════════════
describe('feedPlan.js — the edits of the V8 screens', () => {
    test.each([['t', true], ['Ton', true], [' tons ', true], ['tonne', true], ['MT', true], ['kg', false], ['bag', false], ['', false], [null, false]])('%s is a ton unit: %s', (u, e) => expect(isTonUnit(u)).toBe(e))

    test('a ton unit means kg and 1,000; any other unit starts as one ration unit per stock unit', () => {
        const a = { uom: 'ton' }; feedUnitDefaults(a); expect(a).toMatchObject({ rUom: 'kg', conv: 1000 })
        const b = { uom: ' bag ' }; feedUnitDefaults(b); expect(b).toMatchObject({ rUom: 'bag', conv: 1 })
        const c = { uom: null }; feedUnitDefaults(c); expect(c).toMatchObject({ rUom: '', conv: 1 })
    })

    test('typing the unit resets the ration unit unless the user typed one; typing the ration unit or the conversion keeps it', () => {
        const it = { uom: 'ton', rUom: 'kg', conv: 1000 }
        setItemField(it, 'uom', 'liter')
        expect(it).toMatchObject({ uom: 'liter', rUom: 'liter', conv: 1 }); expect(it.rCustom).toBeUndefined()
        setItemField(it, 'conv', 5)
        expect(it.rCustom).toBe(true)
        setItemField(it, 'uom', 'bag')
        expect(it).toMatchObject({ uom: 'bag', rUom: 'liter', conv: 5 })                                   // kept
        const j = { uom: 'ton', rUom: 'kg', conv: 1000 }
        setItemField(j, 'rUom', 'lb')
        expect(j.rCustom).toBe(true)
        const k = { uom: 'ton', rUom: 'kg', conv: 1000 }
        setItemField(k, 'name', 'x'); expect(k.rCustom).toBeUndefined()
    })

    test('a new item has an id, a price in every month, 15 days of coverage and a place in every ration', () => {
        const p = mkPlan(); p.feed.cleared = true; p.feed.items = []; p.feed.nid = 5
        const id = addFeedItem(p, MONTHS)
        expect(id).toBe('f6'); expect(p.feed.nid).toBe(6); expect(p.feed.cleared).toBe(false)
        expect(p.feed.items[0]).toMatchObject({ id: 'f6', name: 'New feed item', uom: 'ton', rUom: 'kg', conv: 1000, openQty: 0, openValue: 0, cover: 15, moq: 0 })
        expect(p.feed.items[0].prices).toEqual({ '2026-01': FEED_REF_PRICE, '2026-02': FEED_REF_PRICE, '2026-03': FEED_REF_PRICE })
        const q2 = { feed: { items: [] }, types: [{ phases: [{ m: 1 }], pbase: [{ m: 1 }] }] }
        addFeedItem(q2, MONTHS); expect(q2.feed.nid).toBe(3); expect(q2.types[0].phases[0].ration).toEqual({}); expect(q2.types[0].pbase[0].ration).toEqual({})
    })

    test('removing an item takes it out of every ration, and the last one marks the list as cleared', () => {
        const p = mkPlan(); p.types[0].pbase = [{ m: 5, adg: 1, ration: { f1: 1, f2: 2 } }]
        removeFeedItem(p, 0)
        expect(p.feed.items.map((i) => i.id)).toEqual(['f2']); expect(p.feed.cleared).toBeFalsy()
        expect(p.types[0].phases[0].ration).toEqual({ f2: 0.2 }); expect(p.types[0].pbase[0].ration).toEqual({ f2: 2 })
        removeFeedItem(p, 0)
        expect(p.feed.items).toEqual([]); expect(p.feed.cleared).toBe(true)
    })

    test('the dots copy a price to every month on its right and never to the left', () => {
        const it = item('f1', { prices: { '2026-01': 1, '2026-02': 2, '2026-03': 3 } })
        fillPriceRight(it, MONTHS, 1)
        expect(it.prices).toEqual({ '2026-01': 1, '2026-02': 2, '2026-03': 2 })
        fillPriceRight(it, MONTHS, 2); expect(it.prices['2026-03']).toBe(2)
        fillPriceRight(it, MONTHS, 0); expect(it.prices).toEqual({ '2026-01': 1, '2026-02': 1, '2026-03': 1 })
    })

    test('a phase is added as a copy of the last, up to four, and removed down to one; the base follows', () => {
        const t = mkPlan().types[0]
        expect(addPhase(t)).toBe(true)
        expect(t.phases).toHaveLength(3); expect(t.phases[2]).toEqual({ m: 3, adg: 0.95, ration: { f1: 11.62, f2: 0.25 } })
        t.phases[2].ration.f1 = 99; expect(t.phases[1].ration.f1).toBe(11.62)                              // a copy, not a link
        expect(t.pbase).toHaveLength(3)
        expect(addPhase(t)).toBe(true); expect(t.phases).toHaveLength(MAX_PHASES)
        expect(addPhase(t)).toBe(false); expect(t.phases).toHaveLength(4)
        expect(removePhase(t, 0)).toBe(true); expect(t.phases).toHaveLength(3); expect(t.pbase).toHaveLength(3)
        removePhase(t, 0); removePhase(t, 0)
        expect(removePhase(t, 0)).toBe(false); expect(t.phases).toHaveLength(1)
    })

    test('the base is an independent copy of the phases', () => {
        const t = mkPlan().types[0]; syncPhaseBase(t)
        t.phases[0].ration.f1 = 1
        expect(t.pbase[0].ration.f1).toBe(8.59)
    })

    test('phase months are whole numbers from 0 to 24; mortality is from 0 to 100', () => {
        expect([clampPhaseMonths(-3), clampPhaseMonths(2.6), clampPhaseMonths(40)]).toEqual([0, 3, 24])
        expect([clampMort(-1), clampMort(2.5), clampMort(180)]).toEqual([0, 2.5, 100])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('usePlanDoc — asking for the figures of the open page', () => {
    test('with no parts the live figures request is the F1 one', async () => {
        const d = await loaded(); axios.post.mockClear()
        await d.runCalc()
        expect(calcs()[0][1]).toEqual({ plan: d.plan.value })
        expect(d.stock.value).toBeNull(); expect(d.feed.value).toBeNull()
    })

    test('setting a part asks for it at once and keeps what comes back', async () => {
        const d = await loaded(); axios.post.mockClear()
        d.setParts(['stock']); await flush()
        expect(calcs()).toHaveLength(1); expect(calcs()[0][1].parts).toEqual(['stock'])
        expect(d.stock.value.tiles.eaten).toBe(2500000)
        d.setParts(['feed']); await flush()
        expect(calcs()[1][1].parts).toEqual(['feed'])
        expect(d.stock.value).toBeNull(); expect(d.feed.value.types).toHaveLength(2)                       // the old page's figures are dropped
    })

    test('asking for the same parts again asks nothing; going back to none stops sending parts', async () => {
        const d = await loaded(); d.setParts(['stock']); await flush(); axios.post.mockClear()
        d.setParts(['stock']); await flush()
        expect(calcs()).toHaveLength(0)
        d.setParts([]); await flush()
        expect(calcs()).toHaveLength(0)
        await d.runCalc(); expect(calcs()[0][1].parts).toBeUndefined()
    })

    test('a typed change asks again with the parts, and the plan is loaded with its figures when the parts were set first', async () => {
        const d = usePlanDoc(1, true); d.setParts(['feed']); axios.post.mockClear()
        expect(calcs()).toHaveLength(0)                                                                    // no plan yet: nothing to ask
        await d.load(); await flush()
        expect(calcs()).toHaveLength(1); expect(d.feed.value).not.toBeNull()
        d.set('types.0.mort', 4); await vi.advanceTimersByTimeAsync(300); await flush()
        expect(calcs()).toHaveLength(2); expect(calcs()[1][1].parts).toEqual(['feed'])
    })

    test('a late answer never replaces a newer one', async () => {
        const d = await loaded(); d.setParts(['stock']); await flush()
        let slow; axios.post.mockImplementationOnce(() => new Promise((r) => { slow = r }))
        const first = d.runCalc()
        axios.post.mockResolvedValueOnce({ data: { calc: mkCalc(), stock: mkStock({ commonUom: 'newer' }) } })
        await d.runCalc()
        slow({ data: { calc: mkCalc(), stock: mkStock({ commonUom: 'older' }) } }); await first; await flush()
        expect(d.stock.value.commonUom).toBe('newer')
    })

    test('the plan being rebuilt asks again for the figures of the open page', async () => {
        const d = await loaded(); d.setParts(['stock']); await flush(); axios.post.mockClear()
        axios.post.mockImplementation((u) => Promise.resolve({ data: u.includes('reseed') ? { plan: mkPlan(), version: 5, calc: mkCalc() } : { calc: mkCalc(), stock: mkStock() } }))
        await d.reseed(); await flush()
        expect(calcs().some((c) => c[1].parts?.[0] === 'stock')).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Feed Stock page', () => {
    test('every item has its row, and the opening cost per unit is the server\'s figure', async () => {
        const { w } = await mountPage(FeedStock, true, ['stock'])
        expect(w.findAll('[data-item]').map((r) => r.attributes('data-item'))).toEqual(['f1', 'f2'])
        expect(q(w, '[data-item="f1"] [data-part="open-cost"]').text()).toContain('7,500')
        expect(q(w, '[data-item="f2"] [data-part="open-cost"]').text()).toBe('')                            // no opening quantity, nothing to show
        for (const f of ['name', 'uom', 'rUom', 'conv', 'openQty', 'openValue', 'cover', 'moq']) expect(w.find(`[data-item="f1"] [data-field="${f}"]`).exists(), f).toBe(true)
    })

    test('typing in a field changes the plan, and the plan is saved', async () => {
        const { w, doc } = await mountPage(FeedStock, true, ['stock'])
        await typeInto(q(w, '[data-item="f1"] [data-field="openQty"]'), '20')
        expect(doc.plan.value.feed.items[0].openQty).toBe(20)
        await typeInto(q(w, '[data-item="f1"] [data-field="name"]'), 'Silage')
        expect(doc.plan.value.feed.items[0].name).toBe('Silage')
        await vi.advanceTimersByTimeAsync(800); await flush()
        expect(axios.put).toHaveBeenCalled()
        expect(axios.put.mock.calls.at(-1)[1].payload.feed.items[0].openQty).toBe(20)
    })

    test('typing the unit of measure resets the ration unit; typing the ration unit stops that', async () => {
        const { w, doc } = await mountPage(FeedStock, true, ['stock'])
        await typeInto(q(w, '[data-item="f1"] [data-field="uom"]'), 'bag')
        expect(doc.plan.value.feed.items[0]).toMatchObject({ uom: 'bag', rUom: 'bag', conv: 1 })
        await typeInto(q(w, '[data-item="f1"] [data-field="rUom"]'), 'kg')
        await typeInto(q(w, '[data-item="f1"] [data-field="uom"]'), 'sack')
        expect(doc.plan.value.feed.items[0]).toMatchObject({ uom: 'sack', rUom: 'kg' })
    })

    test('Add and Remove an item', async () => {
        const { w, doc } = await mountPage(FeedStock, true, ['stock'])
        await q(w, '[data-act="add-item"]').trigger('click'); await flush()
        expect(doc.plan.value.feed.items).toHaveLength(3); expect(doc.plan.value.feed.items[2].id).toBe('f3')
        expect(Object.keys(doc.plan.value.feed.items[2].prices)).toEqual(MONTHS)
        await w.findAll('[data-act="remove-item"]')[0].trigger('click'); await flush()
        expect(doc.plan.value.feed.items.map((i) => i.id)).toEqual(['f2', 'f3'])
        expect(doc.plan.value.types[0].phases[0].ration.f1).toBeUndefined()
    })

    test('the price grid has a cell for every month and the dots copy to the right', async () => {
        const { w, doc } = await mountPage(FeedStock, true, ['stock'])
        const row = q(w, '[data-price-row="f1"]')
        expect(row.findAll('[data-cell="price"]')).toHaveLength(3)
        await typeInto(row.findAll('[data-cell="price"]')[0], '9000')
        expect(doc.plan.value.feed.items[0].prices['2026-01']).toBe(9000)
        await row.findAll('[data-act="price-fill"]')[0].trigger('click'); await flush()
        expect(Object.values(doc.plan.value.feed.items[0].prices)).toEqual([9000, 9000, 9000])
        expect(doc.plan.value.feed.items[1].prices['2026-03']).toBe(8200)                                  // the other item is untouched
    })

    test('the six tiles, the month table and the detail table show the server\'s figures', async () => {
        const { w } = await mountPage(FeedStock, true, ['stock'])
        const t = (k) => q(w, `[data-tile="${k}"]`).text()
        expect(t('purchased')).toContain('3.00'); expect(t('purchased')).toContain('48 ton')
        expect(t('eaten')).toContain('2.50'); expect(t('open')).toContain('0.18'); expect(t('end')).toContain('0.70')
        expect(t('perday')).toContain('61.5'); expect(t('diff')).toContain('0.50')
        expect(w.findAll('[data-part="month-table"] [data-month]')).toHaveLength(3)
        expect(q(w, '[data-month="2026-03"]').text()).toContain('—')                                       // no head-days: no cost per head per day
        expect(q(w, '[data-part="detail-table"]').attributes('data-detail')).toBe('f1')
        expect(q(w, '[data-part="detail-table"]').text()).toContain('Item f1')
    })

    test('the month with the minimum purchase is marked', async () => {
        const { w } = await mountPage(FeedStock, true, ['stock'])
        const cells = w.findAll('[data-part="detail-table"] [data-min-used]').map((c) => c.attributes('data-min-used'))
        expect(cells).toEqual(['0', '1', '0'])
    })

    test('the item selector shows the other item\'s detail', async () => {
        const { w } = await mountPage(FeedStock, true, ['stock'])
        await w.findAll('[data-act="pick-item"]')[1].trigger('click'); await flush()
        expect(q(w, '[data-part="detail-table"]').attributes('data-detail')).toBe('f2')
    })

    test('after the picked item is removed and another is added, the first item is the one shown', async () => {
        const { w, doc } = await mountPage(FeedStock, true, ['stock'])
        await w.findAll('[data-act="pick-item"]')[1].trigger('click'); await flush()
        await w.findAll('[data-act="remove-item"]')[1].trigger('click'); await flush()
        await q(w, '[data-act="add-item"]').trigger('click'); await flush()
        expect(doc.plan.value.feed.items).toHaveLength(2)
        const btns = w.findAll('[data-act="pick-item"]')
        expect(btns[0].classes()).not.toContain('btn-line'); expect(btns[1].classes()).toContain('btn-line')
    })

    test('with one item there is no selector', async () => {
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ feed: { nid: 2, items: [item('f1')] } }) }) })
        const { w } = await mountPage(FeedStock, true, ['stock'])
        expect(w.find('[data-part="item-selector"]').exists()).toBe(false)
    })

    test('no total quantity when the units differ, with the note; the common unit shows otherwise', async () => {
        axios.post.mockResolvedValue({ data: { calc: mkCalc(), stock: mkStock({ commonUom: '', tiles: { ...mkStock().tiles, purchasedQty: null }, rows: mkStock().rows.map((r) => ({ ...r, qty: null })), notes: { noItems: false, noPrice: [], minMonths: 0, mixedUnits: true } }) } })
        const { w } = await mountPage(FeedStock, true, ['stock'])
        expect(q(w, '[data-note="mixed-units"]').exists()).toBe(true)
        expect(q(w, '[data-tile="purchased"]').text()).toContain('all feed items')
        expect(w.findAll('[data-part="month-table"] thead th')).toHaveLength(5)
    })

    test('the warnings are shown only when they apply', async () => {
        const { w } = await mountPage(FeedStock, true, ['stock'])
        for (const n of ['no-price', 'min-purchase', 'no-items', 'mixed-units']) expect(w.find(`[data-note="${n}"]`).exists(), n).toBe(false)
        const r = await mountPage(FeedStock, true, ['stock'])
        r.doc.stock.value = mkStock({ notes: { noItems: true, noPrice: ['Item f1', 'Item f2'], minMonths: 2, mixedUnits: false } }); await flush()
        expect(r.w.find('[data-note="no-price"]').text()).toContain('Item f1, Item f2')
        expect(r.w.find('[data-note="min-purchase"]').text()).toContain('2')
        expect(r.w.find('[data-note="no-items"]').exists()).toBe(true)
    })

    test('a plan with no feed item says so and shows no price grid', async () => {
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ feed: { nid: 2, items: [], cleared: true } }) }) })
        axios.post.mockResolvedValue({ data: { calc: mkCalc(), stock: mkStock({ items: [], notes: { noItems: true, noPrice: [], minMonths: 0, mixedUnits: false } }) } })
        const { w } = await mountPage(FeedStock, true, ['stock'])
        expect(w.find('[data-part="no-items"]').exists()).toBe(true)
        expect(w.find('[data-part="prices"]').exists()).toBe(false)
        expect(w.find('[data-part="detail-table"]').exists()).toBe(false)
    })

    test('before the figures arrive a waiting line shows', async () => {
        axios.post.mockImplementation(() => new Promise(() => {}))
        const { w } = await mountPage(FeedStock, true, ['stock'])
        expect(w.find('[data-part="stock-loading"]').exists()).toBe(true); expect(w.find('[data-part="tiles"]').exists()).toBe(false)
    })

    test('a viewer sees everything, can change nothing, and nothing is sent', async () => {
        const { w } = await mountPage(FeedStock, false, ['stock'])
        expect(w.find('[data-act="add-item"]').exists()).toBe(false); expect(w.find('[data-act="remove-item"]').exists()).toBe(false); expect(w.find('[data-act="price-fill"]').exists()).toBe(false)
        for (const i of w.findAll('input.in')) expect(i.attributes('disabled'), i.attributes('data-field') || i.attributes('data-cell')).toBeDefined()
        expect(axios.put).not.toHaveBeenCalled()
    })

    test('Arabic labels, and the charts are drawn', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(FeedStock, true, ['stock'])
        expect(w.text()).toContain('أصناف العلف والمخزون الافتتاحي'); expect(w.text()).toContain('العلف المشتَرى')
        expect(w.findAll('[data-part="charts"] svg').length).toBe(2)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Feeding & Health page', () => {
    test('only the cattle types in the plan have a card, each with a row for every phase and a box for every feed item', async () => {
        const { w } = await mountPage(FeedingHealth, true, ['feed'])
        expect(w.findAll('[data-type]').map((c) => c.attributes('data-type'))).toEqual(['Mixed'])
        expect(w.findAll('[data-phase]')).toHaveLength(2)
        expect(q(w, '[data-phase="0"] [data-field="ration-f1"]').element.value).toBe('8.59')
        expect(q(w, '[data-phase="1"] [data-field="ration-f2"]').element.value).toBe('0.25')
    })

    test('the chips come from the server and a loss shows red', async () => {
        const { w } = await mountPage(FeedingHealth, true, ['feed'])
        expect(q(w, '[data-chip="cycle"]').text()).toContain('9'); expect(q(w, '[data-chip="saleW"]').text()).toContain('420')
        expect(q(w, '[data-chip="cost"]').text()).toContain('53,608'); expect(q(w, '[data-chip="rev"]').text()).toContain('61,855')
        expect(q(w, '[data-chip="margin"]').text()).toContain('8,247'); expect(q(w, '[data-chip="margin"]').classes()).toContain('b-green')
        const r = await mountPage(FeedingHealth, true, ['feed'])
        r.doc.feed.value = mkFeed({ types: [{ ...mkFeed().types[0], ue: ue({ margin: -5, perSold: -5, perMonth: -1 }) }, mkFeed().types[1]] }); await flush()
        expect(r.w.find('[data-chip="margin"]').classes()).toContain('b-red'); expect(r.w.find('[data-chip="month"]').classes()).toContain('b-red')
    })

    test('a type with no phase says to add one', async () => {
        axios.post.mockResolvedValue({ data: { calc: mkCalc(), feed: mkFeed({ types: [{ index: 0, active: true, ue: null, phases: [], gain: 0 }, mkFeed().types[1]] }) } })
        const { w } = await mountPage(FeedingHealth, true, ['feed'])
        expect(q(w, '[data-chip="none"]').text()).toContain('Add at least one feeding phase')
    })

    test('the feed cost per day, the weight gained and the whole-cycle row are the server\'s', async () => {
        const { w } = await mountPage(FeedingHealth, true, ['feed'])
        expect(q(w, '[data-phase="0"] [data-part="feed-day"]').text()).toBe('69.9'); expect(q(w, '[data-phase="1"] [data-part="gain"]').text()).toBe('114')
        expect(q(w, '[data-part="gain-total"]').text()).toBe('308'); expect(q(w, '[data-part="cycle"]').text()).toContain('9')
    })

    test('typing in a phase changes the plan and sets the base; the months are limited to 0–24', async () => {
        const { w, doc } = await mountPage(FeedingHealth, true, ['feed'])
        await typeInto(q(w, '[data-phase="0"] [data-field="phase-adg"]'), '1.4')
        expect(doc.plan.value.types[0].phases[0].adg).toBe(1.4)
        expect(doc.plan.value.types[0].pbase[0].adg).toBe(1.4); expect(doc.plan.value.types[0].pbase).toHaveLength(2)
        await typeInto(q(w, '[data-phase="0"] [data-field="phase-m"]'), '30')
        expect(doc.plan.value.types[0].phases[0].m).toBe(24)
        await typeInto(q(w, '[data-phase="1"] [data-field="ration-f2"]'), '0.5')
        expect(doc.plan.value.types[0].phases[1].ration.f2).toBe(0.5); expect(doc.plan.value.types[0].pbase[1].ration.f2).toBe(0.5)
    })

    test('Add a phase is limited to four and Remove keeps one', async () => {
        const { w, doc } = await mountPage(FeedingHealth, true, ['feed'])
        await q(w, '[data-act="phase-add"]').trigger('click'); await q(w, '[data-act="phase-add"]').trigger('click'); await flush()
        expect(doc.plan.value.types[0].phases).toHaveLength(4)
        expect(q(w, '[data-act="phase-add"]').attributes('disabled')).toBeDefined()
        for (let i = 0; i < 3; i++) { await q(w, '[data-act="phase-del"]').trigger('click'); await flush() }
        expect(doc.plan.value.types[0].phases).toHaveLength(1)
        expect(w.find('[data-act="phase-del"]').exists()).toBe(false)
    })

    test('vaccination, medicine, mortality (0–100) and the timing of deaths can be typed', async () => {
        const { w, doc } = await mountPage(FeedingHealth, true, ['feed'])
        await typeInto(q(w, '[data-field="vacc"]'), '150'); await typeInto(q(w, '[data-field="med"]'), '55')
        await typeInto(q(w, '[data-field="mort"]'), '250')
        const t = doc.plan.value.types[0]
        expect([t.vacc, t.med, t.mort]).toEqual([150, 55, 100])
        const sel = q(w, '[data-field="mortWhen"]')
        expect(sel.findAll('option').map((o) => o.attributes('value'))).toEqual(['last', 'even', 'early'])
        await sel.setValue('early'); await flush()
        expect(t.mortWhen).toBe('early')
    })

    test('a type with no timing set shows "last month"', async () => {
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ types: [{ ...mkPlan().types[0], mortWhen: undefined }] }) }) })
        axios.post.mockResolvedValue({ data: { calc: mkCalc(), feed: mkFeed() } })
        const { w } = await mountPage(FeedingHealth, true, ['feed'])
        expect(q(w, '[data-field="mortWhen"]').element.value).toBe('last')
    })

    test('no feed item: a warning with a button to step 3; no type in the plan: a warning', async () => {
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ feed: { nid: 2, items: [], cleared: true } }) }) })
        const a = await mountPage(FeedingHealth, true, ['feed'])
        expect(a.w.find('[data-part="no-items"]').exists()).toBe(true)
        await a.w.find('[data-act="go-stock"]').trigger('click'); expect(a.w.emitted('go')[0]).toEqual(['stock'])
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ types: [{ ...mkPlan().types[1] }] }) }) })
        const b = await mountPage(FeedingHealth, true, ['feed'])
        expect(b.w.find('[data-part="no-types"]').exists()).toBe(true); expect(b.w.find('[data-part="no-items"]').exists()).toBe(false)
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ feed: { nid: 2, items: [], cleared: true }, types: [{ ...mkPlan().types[1] }] }) }) })
        const c = await mountPage(FeedingHealth, true, ['feed'])
        expect(c.w.find('[data-part="no-types"]').exists()).toBe(true); expect(c.w.find('[data-part="no-items"]').exists()).toBe(false)   // one warning, not two
    })

    test('a viewer can change nothing', async () => {
        const { w } = await mountPage(FeedingHealth, false, ['feed'])
        expect(w.find('[data-act="phase-add"]').exists()).toBe(false); expect(w.find('[data-act="phase-del"]').exists()).toBe(false)
        for (const i of w.findAll('input.in')) expect(i.attributes('disabled')).toBeDefined()
        expect(q(w, '[data-field="mortWhen"]').attributes('disabled')).toBeDefined()
        expect(axios.put).not.toHaveBeenCalled()
    })

    test('Arabic labels', async () => {
        useLocale().setLocale('ar'); await nextTick()
        const { w } = await mountPage(FeedingHealth, true, ['feed'])
        expect(w.text()).toContain('الدورة كاملة'); expect(w.text()).toContain('النفوق خلال الدورة كاملة')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Show.vue — steps 3 and 4 inside the study', () => {
    const study = (o = {}) => ({ id: 1, name: 'Base plan', notes: null, status: 'draft', scenario: 'base', start_ym: '2026-01', end_ym: '2026-03', months: 3, docs: {}, ...o })
    const props = (o = {}) => ({ company: { id: 5, name_en: 'D', name_ar: 'د' }, study: study(), step: 'assump', can: { create: true, edit: true, delete: true }, lengths: [12, 24], multiple: false, launcherUrl: '/l', ...o })
    const mountShow = async (o) => { const w = keep(openPage(Show, props(o), { attachTo: document.body })); await flush(); return w }

    test('step 3 loads the plan, asks for the stock figures and shows the page', async () => {
        const w = await mountShow({ step: 'stock' })
        expect(w.find('[data-part="feed-stock"]').exists()).toBe(true)
        expect(calcs().some((c) => JSON.stringify(c[1].parts) === '["stock"]')).toBe(true)
        expect(w.find('[data-part="tiles"]').exists()).toBe(true)
    })

    test('step 4 asks for the feeding figures only', async () => {
        const w = await mountShow({ step: 'feed' })
        expect(w.find('[data-part="feeding-health"]').exists()).toBe(true)
        expect(calcs().every((c) => !c[1].parts || JSON.stringify(c[1].parts) === '["feed"]')).toBe(true)
        expect(q(w, '[data-chip="cycle"]').exists()).toBe(true)
    })

    test('moving between steps changes what is asked for: steps 1 and 2 ask for nothing extra', async () => {
        const w = await mountShow({ step: 'stock' })
        axios.post.mockClear()
        await w.find('[data-step="buy"]').trigger('click'); await flush()
        expect(w.find('[data-part="purchase-plan"]').exists()).toBe(true)
        await vi.advanceTimersByTimeAsync(300)
        expect(calcs().every((c) => c[1].parts === undefined)).toBe(true)
        await w.find('[data-step="feed"]').trigger('click'); await flush()
        expect(calcs().some((c) => JSON.stringify(c[1].parts) === '["feed"]')).toBe(true)
        expect(axios.get).toHaveBeenCalledTimes(1)                                                         // the plan is loaded once
    })

    test('from the feeding page the button goes to step 3', async () => {
        axios.get.mockResolvedValue({ data: payload({ plan: mkPlan({ feed: { nid: 2, items: [], cleared: true } }) }) })
        const w = await mountShow({ step: 'feed' })
        await w.find('[data-act="go-stock"]').trigger('click'); await flush()
        expect(w.find('[data-part="feed-stock"]').exists()).toBe(true)
    })

    test('a viewer opening step 3 sends no save', async () => {
        const w = await mountShow({ step: 'stock', can: { edit: false } })
        expect(w.find('[data-act="add-item"]').exists()).toBe(false)
        await vi.advanceTimersByTimeAsync(2000)
        expect(axios.put).not.toHaveBeenCalled()
    })

    test('the Share page is the links panel, no longer a placeholder', async () => {
        const w = await mountShow({ step: 'share' })
        expect(w.find('[data-part="share-panel"]').exists()).toBe(true)
        expect(w.find('[data-part="page"]').text()).not.toContain('not built yet')
    })
})
