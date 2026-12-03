// ══════════════════════════════════════════════════════════════════
//  analysisStudyPlan.test.js
//
//  Financial Studies, phase F1 — steps 1 (Assumptions) and 2 (Purchase Plan):
//    planFormat.js · usePlanDoc.js · Fields/PlanInput.vue · PlanToolbar.vue ·
//    Steps/Assumptions.vue · Steps/PurchasePlan.vue · and how Show.vue loads them
//
//  Protects:
//   • typed numbers are read the same in Arabic and English digits; a bad figure is marked and never saved;
//   • the plan is saved a moment after the last change, with the version it was loaded at; one save at a time;
//     a change made during a save is saved next; a stale answer from the server never overwrites a newer one;
//   • a plan changed elsewhere (409) stops saving and offers to load the latest — nothing is overwritten;
//   • a user who may only view can change nothing and nothing is sent;
//   • every figure of V8's Assumptions and Purchase Plan can still be typed, and the totals come from the server;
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
import { basisLines, getPath, normalizePlan, parseNum, pfmt, setPath } from '../../resources/js/Pages/Analysis/Studies/planFormat.js'
import { usePlanDoc } from '../../resources/js/Pages/Analysis/Studies/usePlanDoc.js'
import PlanInput from '../../resources/js/Pages/Analysis/Studies/Fields/PlanInput.vue'
import Assumptions from '../../resources/js/Pages/Analysis/Studies/Steps/Assumptions.vue'
import PurchasePlan from '../../resources/js/Pages/Analysis/Studies/Steps/PurchasePlan.vue'
import PlanToolbar from '../../resources/js/Pages/Analysis/Studies/PlanToolbar.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))

// ── fixtures ──────────────────────────────────────────────────────
const MONTHS = Array.from({ length: 14 }, (_, i) => `${2026 + Math.floor(i / 12)}-${String((i % 12) + 1).padStart(2, '0')}`)
const mkType = (name, o = {}) => ({
    name, active: true, w0: 166, buyPpk: 219.33, sellPpk: 178.72,
    phases: [{ m: 5, adg: 1.29, ration: { f1: 8.59 } }, { m: 4, adg: 0.95, ration: { f1: 11.62 } }], pbase: {},
    vacc: 232, med: 77, mort: 2, bh: 21,
    buys: { head: Object.fromEntries(MONTHS.map((m) => [m, 21])), w: [], ppk: Object.fromEntries(MONTHS.map((m) => [m, 219.33])) },
    sells: { ppk: [] },
    basis: [`389 head in the history. Cycle 9 months.`, `Mortality 2% is a default.`, `The daily gain is split 15% faster.`],
    ...o,
})
const mkPlan = () => ({
    v: 1, start: '2026-01', n: 14, scen: 'base', capacity: 300, custDays: 30, suppDays: 0,
    growth: { sell: 7.7, buy: 17.8, feed: 8.4 },
    feed: { nid: 2, items: [{ id: 'f1', name: 'Mixed feed', prices: [] }] },
    scenarios: { low: { sell: -10, buy: 5, feed: 10, adg: -8, mort: 1 }, base: { sell: 0, buy: 0, feed: 0, adg: 0, mort: 0 }, high: { sell: 10, buy: -3, feed: -5, adg: 5, mort: -0.5 } },
    types: [mkType('Mixed-breed bull calves'), mkType('Gimmizi bull calves', { active: false })],
    open: [{ type: 'Mixed-breed bull calves', head: 10, w: 166, fed: 0, cost: 0 }, { type: 'Gimmizi bull calves', head: 0, w: 95, fed: 0, cost: 0 }],
    basis: ['History used: sales from 15 Dec 2023.', { en: 'General English line', ar: 'سطر عام' }],
})
const mkCalc = () => ({
    months: MONTHS, bought: MONTHS.map(() => 21), purch: [], vacc: [], cost: MONTHS.map(() => 5000.5),
    totals: { bought: 294, purch: 0, vacc: 0, cost: 70007 }, factor: 1,
    types: [{ index: 0, name: 'Mixed-breed bull calves', active: true, cycle: 9, head: MONTHS.map(() => 21), headTotal: 294, buyEff: MONTHS.map(() => 219.33), sellEff: [], buyPpk: 219.33, sellPpk: 178.72 }],
    open: [{ index: 0, weight: 1660 }, { index: 1, weight: 0 }],
})
const payload = (o = {}) => ({ plan: mkPlan(), version: 1, seeded: true, hasHistory: true, knownTypes: ['Baladi cows', 'Zebu cross'], calc: mkCalc(), ...o })

const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr', email: 'a@b.c' } } })
    axios.get.mockReset(); axios.post.mockReset(); axios.put.mockReset()
    axios.get.mockResolvedValue({ data: payload() })
    axios.post.mockResolvedValue({ data: { calc: mkCalc() } })
    axios.put.mockResolvedValue({ data: { version: 2 } })
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

const loaded = async (canEdit = true) => {
    globalThis.route = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`
    const d = usePlanDoc(1, canEdit)
    await d.load()
    return d
}
const puts = () => axios.put.mock.calls
const calcs = () => axios.post.mock.calls.filter((c) => c[0].includes('plan.calc'))

// ══════════════════════════════════════════════════════════════════
describe('planFormat — reading what was typed', () => {
    test.each([
        ['12', 12], ['12.5', 12.5], ['٣٠', 30], ['١٢٫٥', 12.5], ['۴۵', 45], ['1,250.5', 1250.5], ['١٬٢٥٠', 1250], [' 7 ', 7], ['-3', -3], ['.5', 0.5],
    ])('%s is read as %s', (v, n) => expect(parseNum(v)).toBe(n))

    test.each([[''], ['  '], ['abc'], ['1.2.3'], ['12kg'], [null], [undefined], [NaN], [Infinity]])('%s is not a number', (v) => expect(parseNum(v)).toBeNull())
    test('a real number passes through', () => expect(parseNum(4.25)).toBe(4.25))

    test('pfmt shows thousands, decimals and a dash for nothing', () => {
        expect(pfmt(1234567.891, 2)).toBe('1,234,567.89')
        expect(pfmt(null)).toBe('—')
        expect(pfmt('')).toBe('—')
        expect(pfmt(0)).toBe('0')
        expect(pfmt(1234, 0, 'ar-EG')).not.toBe('1,234')
    })

    test('getPath / setPath reach into lists and maps and build what is missing', () => {
        const o = { types: [{ buys: { head: {} } }] }
        setPath(o, 'types.0.buys.head.2026-01', 5)
        expect(getPath(o, 'types.0.buys.head.2026-01')).toBe(5)
        setPath(o, 'a.b.c', 1)
        expect(o.a.b.c).toBe(1)
        setPath(o, 'list.0.x', 2)
        expect(Array.isArray(o.list)).toBe(true)
        expect(getPath(o, 'nope.deeper')).toBeUndefined()
    })

    test('normalizePlan turns the empty lists PHP sends for empty maps into maps, and keeps filled maps', () => {
        const p = normalizePlan(mkPlan())
        expect(Array.isArray(p.types[0].buys.w)).toBe(false)
        expect(p.types[0].sells.ppk).toEqual({})
        expect(p.feed.items[0].prices).toEqual({})
        p.types[0].buys.w['2026-02'] = 150
        expect(p.types[0].buys.w).toEqual({ '2026-02': 150 })
        expect(p.types[0].buys.head['2026-01']).toBe(21)
        expect(p.types[0].phases[0].ration).toEqual({ f1: 8.59 })
        const q = normalizePlan({ growth: [], scenarios: [], types: [] })
        expect(q.growth).toEqual({})
        expect(q.scenarios.low).toEqual({})
    })

    test('basis lines: old text lines and bilingual lines, in the page language', () => {
        const p = mkPlan()
        expect(basisLines(p, false)).toEqual(['History used: sales from 15 Dec 2023.', 'General English line'])
        expect(basisLines(p, true)).toEqual(['History used: sales from 15 Dec 2023.', 'سطر عام'])
        expect(basisLines({}, false)).toEqual([])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('PlanInput — one typed figure', () => {
    const mountInput = (props, ) => keep(openPage(PlanInput, props))
    const type = async (w, text) => { const i = w.find('input'); await i.setValue(text); await i.trigger('change') }

    test('a good number is committed as a number', async () => {
        const w = mountInput({ modelValue: 5, kind: 'num' })
        await type(w, '٧٫٥')
        expect(w.emitted('update:modelValue').at(-1)).toEqual([7.5])
        expect(w.find('input').classes()).not.toContain('sf-bad')
    })

    test('a whole-number box rounds', async () => {
        const w = mountInput({ modelValue: 5, kind: 'int' })
        await type(w, '12.6')
        expect(w.emitted('update:modelValue').at(-1)).toEqual([13])
    })

    test('text that is not a number is marked and not committed', async () => {
        const w = mountInput({ modelValue: 5, kind: 'num' })
        await type(w, 'abc')
        expect(w.find('input').classes()).toContain('sf-bad')
        expect(w.emitted('update:modelValue')).toBeUndefined()
    })

    test('an empty box is marked for an ordinary number', async () => {
        const w = mountInput({ modelValue: 5, kind: 'num' })
        await type(w, '')
        expect(w.find('input').classes()).toContain('sf-bad')
        expect(w.emitted('update:modelValue')).toBeUndefined()
    })

    test('below the minimum and above the maximum are marked; the limits themselves are accepted', async () => {
        const w = mountInput({ modelValue: 5, kind: 'num', min: 0, max: 100 })
        await type(w, '-1'); expect(w.find('input').classes()).toContain('sf-bad')
        await type(w, '101'); expect(w.find('input').classes()).toContain('sf-bad')
        expect(w.emitted('update:modelValue')).toBeUndefined()
        await type(w, '0'); expect(w.emitted('update:modelValue').at(-1)).toEqual([0])
        await type(w, '100'); expect(w.emitted('update:modelValue').at(-1)).toEqual([100])
        expect(w.find('input').classes()).not.toContain('sf-bad')
    })

    test('a bad box is cleared once a good figure is typed', async () => {
        const w = mountInput({ modelValue: 5, kind: 'num' })
        await type(w, 'x'); await type(w, '9')
        expect(w.find('input').classes()).not.toContain('sf-bad')
    })

    test('a price of 0 or nothing shows blank with the worked-out price as the hint; emptying it commits 0', async () => {
        const w = mountInput({ modelValue: 0, kind: 'px', placeholder: '219.33' })
        expect(w.find('input').element.value).toBe('')
        expect(w.find('input').attributes('placeholder')).toBe('219.33')
        await w.setProps({ modelValue: 250 })
        expect(w.find('input').element.value).toBe('250')
        await type(w, '')
        expect(w.emitted('update:modelValue').at(-1)).toEqual([0])
        expect(w.find('input').classes()).not.toContain('sf-bad')
    })

    test('a text box commits whatever is typed', async () => {
        const w = mountInput({ modelValue: 'a', kind: 'text' })
        await type(w, 'Zebu')
        expect(w.emitted('update:modelValue').at(-1)).toEqual(['Zebu'])
    })

    test('it follows a value changed from outside, and can be locked', async () => {
        const w = mountInput({ modelValue: 5, kind: 'num', disabled: true })
        expect(w.find('input').attributes('disabled')).toBeDefined()
        await w.setProps({ modelValue: 8 })
        expect(w.find('input').element.value).toBe('8')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('usePlanDoc — loading, calculating, saving', () => {
    test('opening loads the plan with its version, the live figures and the type list', async () => {
        const d = await loaded()
        expect(axios.get).toHaveBeenCalledWith('/ap.studies.plan/1')
        expect(d.plan.value.types).toHaveLength(2)
        expect(d.version.value).toBe(1)
        expect(d.calc.value.totals.cost).toBe(70007)
        expect(d.knownTypes.value).toEqual(['Baladi cows', 'Zebu cross'])
        expect(d.hasHistory.value).toBe(true)
        expect(d.seeded.value).toBe(true)
        expect(d.status.value).toBe('saved')
        expect(Array.isArray(d.plan.value.types[0].buys.w)).toBe(false)
    })

    test('a failed load shows the server message', async () => {
        axios.get.mockRejectedValue({ response: { data: { message: 'No company selected.' } } })
        const d = await loaded()
        expect(d.error.value).toBe('No company selected.')
        expect(d.plan.value).toBeNull()
    })

    test('a change is not sent at once; one save goes out 0.7 s after the last change, with the loaded version', async () => {
        const d = await loaded()
        d.set('capacity', 400)
        expect(d.status.value).toBe('unsaved')
        await vi.advanceTimersByTimeAsync(600)
        d.set('capacity', 450)
        await vi.advanceTimersByTimeAsync(600)
        expect(puts()).toHaveLength(0)
        await vi.advanceTimersByTimeAsync(200)
        await flush()
        expect(puts()).toHaveLength(1)
        expect(puts()[0][0]).toBe('/ap.studies.doc.save/1/plan')
        expect(puts()[0][1].version).toBe(1)
        expect(puts()[0][1].payload.capacity).toBe(450)
        expect(d.version.value).toBe(2)
        expect(d.status.value).toBe('saved')
    })

    test('the next save uses the version the last save returned', async () => {
        const d = await loaded()
        d.set('capacity', 1); await vi.advanceTimersByTimeAsync(800); await flush()
        axios.put.mockResolvedValue({ data: { version: 3 } })
        d.set('capacity', 2); await vi.advanceTimersByTimeAsync(800); await flush()
        expect(puts().map((c) => c[1].version)).toEqual([1, 2])
        expect(d.version.value).toBe(3)
    })

    test('the live figures are asked for 0.25 s after a change, with the plan as it is on the screen', async () => {
        const d = await loaded()
        d.set('types.0.buys.head.2026-03', 40)
        await vi.advanceTimersByTimeAsync(250); await flush()
        expect(calcs()).toHaveLength(1)
        expect(calcs()[0][0]).toBe('/ap.studies.plan.calc/1')
        expect(calcs()[0][1].plan.types[0].buys.head['2026-03']).toBe(40)
    })

    test('an old calculation answer that arrives late does not replace a newer one', async () => {
        const d = await loaded()
        let first
        axios.post.mockImplementationOnce(() => new Promise((r) => { first = r }))
        d.set('capacity', 1); await vi.advanceTimersByTimeAsync(250)
        axios.post.mockResolvedValueOnce({ data: { calc: { ...mkCalc(), totals: { ...mkCalc().totals, cost: 222 } } } })
        d.set('capacity', 2); await vi.advanceTimersByTimeAsync(250); await flush()
        expect(d.calc.value.totals.cost).toBe(222)
        first({ data: { calc: { ...mkCalc(), totals: { ...mkCalc().totals, cost: 111 } } } })
        await flush()
        expect(d.calc.value.totals.cost).toBe(222)
    })

    test('a failed calculation keeps the last good figures', async () => {
        const d = await loaded()
        axios.post.mockRejectedValueOnce({ response: { status: 500 } })
        d.set('capacity', 1); await vi.advanceTimersByTimeAsync(250); await flush()
        expect(d.calc.value.totals.cost).toBe(70007)
    })

    test('only one save is in flight; a change made during it is saved right after', async () => {
        const d = await loaded()
        let finish
        axios.put.mockImplementationOnce(() => new Promise((r) => { finish = r }))
        d.set('capacity', 1); await vi.advanceTimersByTimeAsync(800)
        expect(puts()).toHaveLength(1)
        d.set('capacity', 2); await vi.advanceTimersByTimeAsync(800)
        expect(puts()).toHaveLength(1)
        expect(d.status.value).toBe('saving')
        axios.put.mockResolvedValue({ data: { version: 3 } })
        finish({ data: { version: 2 } }); await flush()
        await vi.advanceTimersByTimeAsync(10); await flush()
        expect(puts()).toHaveLength(2)
        expect(puts()[1][1].version).toBe(2)
        expect(puts()[1][1].payload.capacity).toBe(2)
        expect(d.version.value).toBe(3)
        expect(d.status.value).toBe('saved')
    })

    test('flush saves what is waiting at once and does nothing when nothing is waiting', async () => {
        const d = await loaded()
        await d.flush()
        expect(puts()).toHaveLength(0)
        d.set('capacity', 9)
        expect(d.hasPending()).toBe(true)
        await d.flush()
        expect(puts()).toHaveLength(1)
        expect(d.hasPending()).toBe(false)
    })

    test('a plan saved by someone else (409) stops saving and keeps the typed figures until the user chooses', async () => {
        const d = await loaded()
        axios.put.mockRejectedValue({ response: { status: 409, data: { version: 7 } } })
        d.set('capacity', 1); await vi.advanceTimersByTimeAsync(800); await flush()
        expect(d.conflict.value).toBe(true)
        expect(d.status.value).toBe('conflict')
        expect(d.version.value).toBe(7)
        expect(d.plan.value.capacity).toBe(1)
        d.set('capacity', 2); await vi.advanceTimersByTimeAsync(800); await flush()
        expect(puts()).toHaveLength(1)
        axios.get.mockResolvedValue({ data: payload({ version: 7, plan: { ...mkPlan(), capacity: 777 } }) })
        await d.reload()
        expect(d.conflict.value).toBe(false)
        expect(d.plan.value.capacity).toBe(777)
        expect(d.version.value).toBe(7)
        expect(d.status.value).toBe('saved')
    })

    test('another save error is shown and does not claim conflict', async () => {
        const d = await loaded()
        axios.put.mockRejectedValue({ response: { status: 500, data: { message: 'Server down' } } })
        d.set('capacity', 1); await vi.advanceTimersByTimeAsync(800); await flush()
        expect(d.error.value).toBe('Server down')
        expect(d.conflict.value).toBe(false)
    })

    test('a viewer can change nothing and nothing is sent', async () => {
        const d = await loaded(false)
        d.set('capacity', 1)
        await vi.advanceTimersByTimeAsync(2000); await flush()
        expect(d.status.value).toBe('view')
        expect(puts()).toHaveLength(0)
        expect(calcs()).toHaveLength(0)
        await d.flush()
        expect(puts()).toHaveLength(0)
    })

    test('rebuilding from data replaces the plan and the version and clears the unsaved mark', async () => {
        const d = await loaded()
        d.set('capacity', 1)
        axios.post.mockResolvedValueOnce({ data: { plan: { ...mkPlan(), capacity: 300 }, version: 5, calc: mkCalc() } })
        await d.reseed()
        expect(axios.post.mock.calls.at(-1)[0]).toBe('/ap.studies.plan.reseed/1')
        expect(d.plan.value.capacity).toBe(300)
        expect(d.version.value).toBe(5)
        expect(d.dirty.value).toBe(false)
        await vi.advanceTimersByTimeAsync(2000); await flush()
        expect(puts()).toHaveLength(0)
    })

    test('rebuilding against a newer plan reports the conflict instead of overwriting', async () => {
        const d = await loaded()
        axios.post.mockRejectedValueOnce({ response: { status: 409, data: {} } })
        await d.reseed()
        expect(d.conflict.value).toBe(true)
    })

    test('adding a type takes its starting figures from the server and saves the plan', async () => {
        const d = await loaded()
        axios.post.mockImplementation((url) => Promise.resolve({ data: url.includes('plan.type') ? { type: mkType('Zebu cross', { buys: { head: [], w: [], ppk: [] } }) } : { calc: mkCalc() } }))
        const spec = await d.addType('Zebu cross')
        expect(axios.post).toHaveBeenCalledWith('/ap.studies.plan.type/1', { name: 'Zebu cross' })
        expect(d.plan.value.types.at(-1).name).toBe('Zebu cross')
        expect(Array.isArray(spec.buys.head)).toBe(false)
        await vi.advanceTimersByTimeAsync(800); await flush()
        expect(puts().at(-1)[1].payload.types.map((t) => t.name)).toContain('Zebu cross')
    })

    test('a new cycle re-fits the feeding phases through the server', async () => {
        const d = await loaded()
        const phases = [{ m: 6, adg: 1.2, ration: { f1: 9 } }, { m: 6, adg: 1, ration: { f1: 10 } }]
        axios.post.mockImplementation((url) => Promise.resolve({ data: url.includes('plan.cycle') ? { phases, pbase: { a: 1 } } : { calc: mkCalc() } }))
        await d.setCycle(0, 12)
        const call = axios.post.mock.calls.find((c) => c[0].includes('plan.cycle'))
        expect(call[1].cycle).toBe(12)
        expect(call[1].phases).toHaveLength(2)
        expect(d.plan.value.types[0].phases.map((p) => p.m)).toEqual([6, 6])
        expect(d.dirty.value).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('PlanToolbar', () => {
    const tb = (p) => keep(openPage(PlanToolbar, { status: 'saved', seeded: true, hasHistory: true, canEdit: true, ...p }))

    test.each([['saved', 'Saved'], ['saving', 'Saving…'], ['unsaved', 'Not saved yet'], ['view', 'View only'], ['conflict', 'Changed elsewhere']])('status %s reads %s', (s, t) => {
        expect(tb({ status: s }).find('[data-part="save-status"]').text()).toBe(t)
    })

    test('the note says where the starting figures came from', () => {
        expect(tb({}).find('[data-part="origin"]').text()).toBe('Starting figures come from your data.')
        expect(tb({ seeded: false }).find('[data-part="origin"]').text()).toBe('You have changed the starting figures.')
        expect(tb({ hasHistory: false }).find('[data-part="origin"]').text()).toBe('Blank plan: type your own figures.')
    })

    test('rebuilding asks first; cancel changes nothing, confirm asks the page to rebuild', async () => {
        const w = tb({})
        expect(w.find('[data-part="rebuild-confirm"]').exists()).toBe(false)
        await w.find('[data-act="rebuild"]').trigger('click')
        expect(w.find('[data-part="rebuild-confirm"]').exists()).toBe(true)
        await w.find('[data-act="cancel"]').trigger('click')
        expect(w.emitted('rebuild')).toBeUndefined()
        await w.find('[data-act="rebuild"]').trigger('click')
        await w.find('[data-act="confirm"]').trigger('click')
        expect(w.emitted('rebuild')).toHaveLength(1)
        expect(w.find('[data-part="rebuild-confirm"]').exists()).toBe(false)
    })

    test('a viewer has no rebuild button', () => expect(tb({ canEdit: false, status: 'view' }).find('[data-act="rebuild"]').exists()).toBe(false))

    test('a conflict shows the message and a button to load the latest', async () => {
        const w = tb({ status: 'conflict' })
        expect(w.find('[data-part="conflict"]').exists()).toBe(true)
        await w.find('[data-act="reload"]').trigger('click')
        expect(w.emitted('reload')).toHaveLength(1)
        expect(tb({}).find('[data-part="conflict"]').exists()).toBe(false)
    })

    test('print asks the browser to print', async () => {
        const spy = vi.fn(); const old = window.print; window.print = spy
        await tb({}).find('[data-act="print"]').trigger('click')
        window.print = old
        expect(spy).toHaveBeenCalledTimes(1)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Assumptions (step 1)', () => {
    const open = async (canEdit = true) => {
        const doc = await loaded(canEdit)
        const w = keep(openPage(Assumptions, { doc, canEdit }))
        await flush()
        return { w, doc }
    }
    const typeIn = async (w, sel, v) => { const i = w.find(sel); await i.setValue(v); await i.trigger('change') }
    const saved = async () => { await vi.advanceTimersByTimeAsync(800); await flush(); return puts().at(-1)?.[1].payload }

    test('every V8 figure is there: pen, payment days, types, growth, scenarios and the basis', async () => {
        const { w } = await open()
        for (const f of ['capacity', 'custDays', 'suppDays', 'growth-sell', 'growth-buy', 'growth-feed', 'w0', 'cycle', 'active']) expect(w.find(`[data-field="${f}"]`).exists(), f).toBe(true)
        expect(w.findAll('[data-lever]').map((r) => r.attributes('data-lever'))).toEqual(['sell', 'buy', 'feed', 'adg', 'mort'])
        expect(w.findAll('[data-type]').map((r) => r.attributes('data-type'))).toEqual(['Mixed-breed bull calves', 'Gimmizi bull calves'])
        expect(w.find('[data-field="capacity"]').element.value).toBe('300')
        expect(w.find('[data-field="low-sell"]').element.value).toBe('-10')
        expect(w.find('[data-field="high-mort"]').element.value).toBe('-0.5')
    })

    test('the base scenario is shown as 0 and cannot be edited', async () => {
        const { w } = await open()
        expect(w.findAll('[data-part="base-zero"]').map((c) => c.text())).toEqual(['0', '0', '0', '0', '0'])
        expect(w.find('[data-field="base-sell"]').exists()).toBe(false)
    })

    test('pen capacity is saved as a whole number; a bad figure is marked and not saved', async () => {
        const { w } = await open()
        await typeIn(w, '[data-field="capacity"]', '٤٢٠')
        expect((await saved()).capacity).toBe(420)
        const n = puts().length
        await typeIn(w, '[data-field="capacity"]', '-5')
        expect(w.find('[data-field="capacity"]').classes()).toContain('sf-bad')
        await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(puts()).toHaveLength(n)
    })

    test('payment days are limited to 0–365', async () => {
        const { w } = await open()
        await typeIn(w, '[data-field="custDays"]', '400')
        expect(w.find('[data-field="custDays"]').classes()).toContain('sf-bad')
        await typeIn(w, '[data-field="custDays"]', '45')
        await typeIn(w, '[data-field="suppDays"]', '15')
        const p = await saved()
        expect([p.custDays, p.suppDays]).toEqual([45, 15])
    })

    test('the yearly price changes and the scenario drivers are saved where V8 keeps them', async () => {
        const { w } = await open()
        await typeIn(w, '[data-field="growth-buy"]', '12.5')
        await typeIn(w, '[data-field="low-adg"]', '-9')
        await typeIn(w, '[data-field="high-sell"]', '15')
        const p = await saved()
        expect(p.growth.buy).toBe(12.5)
        expect(p.scenarios.low.adg).toBe(-9)
        expect(p.scenarios.high.sell).toBe(15)
        expect(p.scenarios.base).toEqual({ sell: 0, buy: 0, feed: 0, adg: 0, mort: 0 })
    })

    test('a type can be taken in or out of the plan and its purchase weight changed', async () => {
        const { w } = await open()
        await w.find('[data-type="Gimmizi bull calves"] [data-field="active"]').setValue(true)
        await typeIn(w, '[data-type="Mixed-breed bull calves"] [data-field="w0"]', '180')
        const p = await saved()
        expect(p.types[1].active).toBe(true)
        expect(p.types[0].w0).toBe(180)
    })

    test('the purchase weight must be above zero', async () => {
        const { w } = await open()
        await typeIn(w, '[data-field="w0"]', '0')
        expect(w.find('[data-field="w0"]').classes()).toContain('sf-bad')
    })

    test('the cycle shows the sum of the phases; typing a new one asks the server to re-fit them', async () => {
        const { w, doc } = await open()
        expect(w.find('[data-type="Mixed-breed bull calves"] [data-field="cycle"]').element.value).toBe('9')
        axios.post.mockImplementation((url) => Promise.resolve({ data: url.includes('plan.cycle') ? { phases: [{ m: 12, adg: 1, ration: { f1: 9 } }], pbase: {} } : { calc: mkCalc() } }))
        await typeIn(w, '[data-type="Mixed-breed bull calves"] [data-field="cycle"]', '12')
        await flush()
        expect(doc.plan.value.types[0].phases).toHaveLength(1)
        expect(w.find('[data-type="Mixed-breed bull calves"] [data-field="cycle"]').element.value).toBe('12')
    })

    test('a type with missing prices carries an amber note', async () => {
        const { w, doc } = await open()
        expect(w.find('[data-type="Mixed-breed bull calves"] [data-part="no-prices"]').exists()).toBe(false)
        doc.plan.value.types[0].sellPpk = 0
        await nextTick()
        expect(w.find('[data-type="Mixed-breed bull calves"] [data-part="no-prices"]').exists()).toBe(true)
    })

    test('adding a type: the list offers the known types, the server gives the figures, an open-herd line is added', async () => {
        const { w, doc } = await open()
        expect(w.findAll('#known-types option').map((o) => o.attributes('value'))).toEqual(['Baladi cows', 'Zebu cross'])
        axios.post.mockImplementation((url) => Promise.resolve({ data: url.includes('plan.type') ? { type: mkType('Zebu cross', { w0: 300 }) } : { calc: mkCalc() } }))
        await w.find('[data-field="new-type"]').setValue('  Zebu   cross ')
        await w.find('[data-act="add-type"]').trigger('click')
        await flush()
        expect(axios.post).toHaveBeenCalledWith('/ap.studies.plan.type/1', { name: 'Zebu cross' })
        expect(doc.plan.value.types.at(-1).name).toBe('Zebu cross')
        expect(doc.plan.value.open.at(-1)).toEqual({ type: 'Zebu cross', head: 0, w: 300, fed: 0, cost: 0 })
        expect(w.find('[data-field="new-type"]').element.value).toBe('')
        expect(w.find('[data-type="Zebu cross"]').exists()).toBe(true)
    })

    test('the suggestions come only from the server list; with none, a hint says to type the name; the box is wide', async () => {
        const { w, doc } = await open()
        expect(w.find('[data-part="no-known"]').exists()).toBe(false)
        doc.knownTypes.value = []
        await nextTick()
        expect(w.findAll('#known-types option')).toHaveLength(0)
        expect(w.find('[data-part="no-known"]').exists()).toBe(true)
        expect(w.find('[data-field="new-type"]').attributes('style')).toContain('min-width: 260px')
    })

    test('a type already in the list is refused whatever its capitals, and the server is not asked', async () => {
        const { w, doc } = await open()
        await w.find('[data-field="new-type"]').setValue('mixed-BREED bull calves')
        await w.find('[data-act="add-type"]').trigger('click')
        await flush()
        expect(w.find('[data-part="add-error"]').text()).toContain('already')
        expect(doc.plan.value.types).toHaveLength(2)
        expect(axios.post.mock.calls.filter((c) => c[0].includes('plan.type'))).toHaveLength(0)
    })

    test('an empty name does nothing; a server refusal is shown', async () => {
        const { w } = await open()
        await w.find('[data-act="add-type"]').trigger('click')
        expect(axios.post.mock.calls.filter((c) => c[0].includes('plan.type'))).toHaveLength(0)
        axios.post.mockRejectedValueOnce({ response: { data: { message: 'Type a cattle type of up to 150 characters.' } } })
        await w.find('[data-field="new-type"]').setValue('x')
        await w.find('[data-act="add-type"]').trigger('click')
        await flush()
        expect(w.find('[data-part="add-error"]').text()).toContain('150')
    })

    test('removing a type also removes its opening-herd lines', async () => {
        const { w, doc } = await open()
        await w.find('[data-type="Gimmizi bull calves"] [data-act="remove"]').trigger('click')
        expect(doc.plan.value.types.map((t) => t.name)).toEqual(['Mixed-breed bull calves'])
        expect(doc.plan.value.open.map((o) => o.type)).toEqual(['Mixed-breed bull calves'])
        expect((await saved()).types).toHaveLength(1)
    })

    test('the basis shows each type\'s first and mortality lines with the type name, then the general lines once', async () => {
        const { w } = await open()
        const lines = w.findAll('[data-part="basis"] li').map((l) => l.text())
        expect(lines).toContain('Mixed-breed bull calves: 389 head in the history. Cycle 9 months.')
        expect(lines).toContain('Mixed-breed bull calves: Mortality 2% is a default.')
        expect(lines).toContain('The daily gain is split 15% faster.')
        expect(lines.filter((l) => l === 'The daily gain is split 15% faster.')).toHaveLength(1)
        expect(lines).toContain('General English line')
    })

    test('go-links ask the page to open the buy, price and stock steps', async () => {
        const { w } = await open()
        for (const k of ['buy', 'price', 'stock']) await w.find(`[data-go="${k}"]`).trigger('click')
        expect(w.emitted('go').map((e) => e[0])).toEqual(['buy', 'price', 'stock'])
    })

    test('a viewer sees the figures but every box is locked and there are no add/remove buttons', async () => {
        const { w } = await open(false)
        expect(w.findAll('input').every((i) => i.attributes('disabled') !== undefined)).toBe(true)
        expect(w.find('[data-act="remove"]').exists()).toBe(false)
        expect(w.find('[data-act="add-type"]').exists()).toBe(false)
    })

    test('Arabic labels', async () => {
        useLocale().setLocale('ar')
        const { w } = await open()
        await nextTick()
        const t = w.text()
        expect(t).toContain('أنواع المواشي')
        expect(t).toContain('السيناريوهات')
        expect(t).toContain('سعة الحظائر')
        expect(t).toContain('سطر عام')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Purchase Plan (step 2)', () => {
    const open = async (canEdit = true) => {
        const doc = await loaded(canEdit)
        const w = keep(openPage(PurchasePlan, { doc, canEdit }))
        await flush()
        return { w, doc }
    }
    const typeIn = async (w, sel, v) => { const i = w.find(sel); await i.setValue(v); await i.trigger('change') }
    const saved = async () => { await vi.advanceTimersByTimeAsync(800); await flush(); return puts().at(-1)?.[1].payload }
    const heads = (w) => w.findAll('[data-type="Mixed-breed bull calves"] [data-cell="head"]')
    const prices = (w) => w.findAll('[data-type="Mixed-breed bull calves"] [data-cell="price"]')

    test('only types that are in the plan with a cycle get a table; each has a head row, a price row and a month for every month', async () => {
        const { w } = await open()
        expect(w.findAll('[data-part="purchase-plan"] > .card[data-type]').map((c) => c.attributes('data-type'))).toEqual(['Mixed-breed bull calves'])
        expect(heads(w)).toHaveLength(14)
        expect(prices(w)).toHaveLength(14)
        expect(heads(w)[0].element.value).toBe('21')
        expect(w.find('[data-part="head-total"]').text()).toBe('294')
    })

    test('with no type in the plan it says so and points to step 1', async () => {
        const { w, doc } = await open()
        doc.plan.value.types.forEach((t) => { t.active = false })
        await doc.runCalc().then(() => {})
        axios.post.mockResolvedValue({ data: { calc: { ...mkCalc(), types: [] } } })
        await doc.runCalc(); await flush()
        expect(w.find('[data-part="no-types"]').exists()).toBe(true)
    })

    test('the price boxes show the worked-out price as a hint and stay empty when nothing was typed', async () => {
        const { w, doc } = await open()
        doc.plan.value.types[0].buys.ppk['2026-02'] = 0
        await nextTick()
        const second = prices(w)[1]
        expect(second.element.value).toBe('')
        expect(second.attributes('placeholder')).toBe('219.33')
        expect(prices(w)[0].element.value).toBe('219.33')
    })

    test('typing head or price of one month changes only that month', async () => {
        const { w } = await open()
        await heads(w)[2].setValue('40'); await heads(w)[2].trigger('change')
        await prices(w)[3].setValue('230.5'); await prices(w)[3].trigger('change')
        const p = await saved()
        expect(p.types[0].buys.head['2026-03']).toBe(40)
        expect(p.types[0].buys.head['2026-02']).toBe(21)
        expect(p.types[0].buys.ppk['2026-04']).toBe(230.5)
        expect(p.types[0].buys.ppk['2026-03']).toBe(219.33)
    })

    test('a negative or text head is marked and not saved', async () => {
        const { w } = await open()
        await heads(w)[0].setValue('-1'); await heads(w)[0].trigger('change')
        expect(heads(w)[0].classes()).toContain('sf-bad')
        await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(puts()).toHaveLength(0)
    })

    test('"set every month to" fills all months with a whole number and ignores bad input', async () => {
        const { w } = await open()
        await w.find('[data-field="bulk-head"]').setValue('٣٠')
        await w.find('[data-act="apply-head"]').trigger('click')
        const p = await saved()
        expect(Object.values(p.types[0].buys.head)).toHaveLength(14)
        expect(Object.values(p.types[0].buys.head).every((h) => h === 30)).toBe(true)
        const n = puts().length
        await w.find('[data-field="bulk-head"]').setValue('abc')
        await w.find('[data-act="apply-head"]').trigger('click')
        await w.find('[data-field="bulk-head"]').setValue('-4')
        await w.find('[data-act="apply-head"]').trigger('click')
        await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(puts()).toHaveLength(n)
    })

    test('"set every month to" rounds a figure with decimals to whole head', async () => {
        const { w } = await open()
        await w.find('[data-field="bulk-head"]').setValue('30.6')
        await w.find('[data-act="apply-head"]').trigger('click')
        expect((await saved()).types[0].buys.head['2026-05']).toBe(31)
    })

    test('a type that is out of the plan, or has no cycle, gets no table even though the server lists it', async () => {
        const { w, doc } = await open()
        const c = mkCalc()
        c.types.push({ ...c.types[0], index: 1, name: 'Gimmizi bull calves', cycle: 9 })
        doc.calc.value = c
        await nextTick()
        expect(w.findAll('[data-part="purchase-plan"] > .card[data-type]')).toHaveLength(1)
        doc.plan.value.types[1].active = true
        c.types[1].cycle = 0
        doc.calc.value = { ...c }
        await nextTick()
        expect(w.findAll('[data-part="purchase-plan"] > .card[data-type]')).toHaveLength(1)
    })

    test('"purchase price for the first 12 months" fills 12 months only', async () => {
        const { w } = await open()
        await w.find('[data-field="bulk-price"]').setValue('250')
        await w.find('[data-act="apply-price"]').trigger('click')
        const p = await saved()
        const ppk = p.types[0].buys.ppk
        expect(MONTHS.slice(0, 12).every((m) => ppk[m] === 250)).toBe(true)
        expect(MONTHS.slice(12).every((m) => ppk[m] === 219.33)).toBe(true)
    })

    test('a zero or empty bulk price is ignored', async () => {
        const { w } = await open()
        await w.find('[data-field="bulk-price"]').setValue('0')
        await w.find('[data-act="apply-price"]').trigger('click')
        await vi.advanceTimersByTimeAsync(1000); await flush()
        expect(puts()).toHaveLength(0)
    })

    test('the totals rows show the server\'s figures, not figures worked out on the page', async () => {
        const { w } = await open()
        expect(w.find('[data-row="bought-all"] .tot').text()).toBe('294')
        expect(w.find('[data-row="cost-all"] .tot').text()).toBe('70,007')
        expect(w.findAll('[data-row="cost-all"] td')[1].text()).toBe('5,001')
    })

    test('the yearly purchase price change is saved', async () => {
        const { w } = await open()
        await typeIn(w, '[data-field="growth-buy"]', '9')
        expect((await saved()).growth.buy).toBe(9)
    })

    test('opening herd: head, weight, months fed and cost are saved; the total weight comes from the server', async () => {
        const { w } = await open()
        expect(w.find('[data-open="0"] [data-part="open-weight"]').text()).toBe('1,660')
        await typeIn(w, '[data-open="0"] [data-field="open-head"]', '12')
        await typeIn(w, '[data-open="0"] [data-field="open-w"]', '170')
        await typeIn(w, '[data-open="0"] [data-field="open-fed"]', '3')
        await typeIn(w, '[data-open="0"] [data-field="open-cost"]', '90000')
        const o = (await saved()).open[0]
        expect([o.head, o.w, o.fed, o.cost]).toEqual([12, 170, 3, 90000])
    })

    test('another batch of a type can be added and removed; the first batch of a type cannot be removed', async () => {
        const { w, doc } = await open()
        expect(w.find('[data-open="0"] [data-act="remove-open"]').exists()).toBe(false)
        await w.find('[data-act="add-open"][data-type="Mixed-breed bull calves"]').trigger('click')
        expect(doc.plan.value.open).toHaveLength(3)
        expect(doc.plan.value.open[2]).toEqual({ type: 'Mixed-breed bull calves', head: 0, w: 166, fed: 0, cost: 0 })
        expect(w.find('[data-open="2"] [data-act="remove-open"]').exists()).toBe(true)
        await w.find('[data-open="2"] [data-act="remove-open"]').trigger('click')
        expect(doc.plan.value.open).toHaveLength(2)
    })

    test('a viewer sees everything and can change nothing', async () => {
        const { w } = await open(false)
        expect(w.findAll('input').every((i) => i.attributes('disabled') !== undefined)).toBe(true)
        expect(w.find('[data-act="apply-head"]').exists()).toBe(false)
        expect(w.find('[data-act="add-open"]').exists()).toBe(false)
    })

    test('Arabic labels and months', async () => {
        useLocale().setLocale('ar')
        const { w } = await open()
        await nextTick()
        expect(w.text()).toContain('القطيع الافتتاحي')
        expect(w.text()).toContain('الرؤوس المشتراة')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Show.vue — steps 1 and 2 inside the study', () => {
    const study = (o = {}) => ({ id: 1, name: 'Base plan', notes: null, status: 'draft', scenario: 'base', start_ym: '2026-01', end_ym: '2027-02', months: 14, docs: {}, ...o })
    const props = (o = {}) => ({ company: { id: 5, name_en: 'D', name_ar: 'د' }, study: study(), step: 'assump', can: { create: true, edit: true, delete: true }, lengths: [12, 24], multiple: false, launcherUrl: '/l', ...o })
    const mountShow = async (o) => { globalThis.route = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`; const w = keep(openPage(Show, props(o), { attachTo: document.body })); await flush(); return w }

    test('opening step 1 loads the plan once and shows the toolbar and the page', async () => {
        const w = await mountShow()
        expect(axios.get).toHaveBeenCalledTimes(1)
        expect(w.find('[data-part="plan-toolbar"]').exists()).toBe(true)
        expect(w.find('[data-part="assumptions"]').exists()).toBe(true)
        await w.find('[data-step="buy"]').trigger('click'); await flush()
        expect(w.find('[data-part="purchase-plan"]').exists()).toBe(true)
        expect(axios.get).toHaveBeenCalledTimes(1)
    })

    test('a study opened on a step that does not use the plan does not load it until step 1 to 4 is opened', async () => {
        const w = await mountShow({ step: 'share' })
        // the Share page asks only for the study's links, never for the plan
        expect(axios.get.mock.calls.map((c) => String(c[0]))).toEqual(['/ap.studies.shares/1'])
        axios.get.mockClear()
        await w.find('[data-step="buy"]').trigger('click'); await flush()
        expect(axios.get).toHaveBeenCalledTimes(1)
    })

    test('all 13 steps and Variance share one colour (no Forecast / Financial Planning split); Share is cyan', async () => {
        const w = await mountShow()
        const acc = () => w.find('[data-part="section"]').attributes('data-accent')
        expect(acc()).toBe('')
        for (const [k, a] of [['sales', ''], ['man', ''], ['sum', ''], ['var', ''], ['share', 'sec-ver']]) {
            await w.find(`[data-step="${k}"]`).trigger('click')
            expect(acc(), k).toBe(a)
        }
        expect(w.find('[data-part="section"]').classes()).toContain('sec-ver')
    })

    test('a load error is shown instead of an empty page', async () => {
        axios.get.mockRejectedValue({ response: { data: { message: 'No company selected.' } } })
        const w = await mountShow()
        expect(w.find('[data-part="plan-error"]').text()).toBe('No company selected.')
    })

    test('changing the plan bar first saves a typed figure that is waiting, then sends the bar', async () => {
        const { inertiaMock } = await import('./_pageHelpers.js')
        const w = await mountShow()
        await w.find('[data-field="capacity"]').setValue('500'); await w.find('[data-field="capacity"]').trigger('change')
        expect(puts()).toHaveLength(0)
        await w.find('[data-scen="low"]').trigger('click'); await flush()
        expect(puts()).toHaveLength(1)
        expect(puts()[0][1].payload.capacity).toBe(500)
        expect(inertiaMock.router.put).toHaveBeenCalledTimes(1)
        expect(inertiaMock.router.put.mock.calls[0][1].scenario).toBe('low')
    })

    test('when the plan bar changes on the server the plan is loaded again', async () => {
        const w = await mountShow()
        await w.setProps({ study: study({ months: 24 }) }); await flush()
        expect(axios.get).toHaveBeenCalledTimes(2)
    })

    test('leaving the page saves what is waiting', async () => {
        const w = await mountShow()
        await w.find('[data-field="capacity"]').setValue('500'); await w.find('[data-field="capacity"]').trigger('change')
        w.unmount()
        await flush()
        expect(puts()).toHaveLength(1)
    })

    test('a viewer sees the plan and no save is ever sent', async () => {
        const w = await mountShow({ can: { edit: false } })
        expect(w.find('[data-part="save-status"]').text()).toBe('View only')
        await vi.advanceTimersByTimeAsync(3000); await flush()
        expect(puts()).toHaveLength(0)
    })
})
