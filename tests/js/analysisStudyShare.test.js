// ══════════════════════════════════════════════════════════════════
//  analysisStudyShare.test.js
//
//  Financial Studies, phase F8 — share links:
//    studyApi.js · usePlanDoc / useFinDoc / useVarDoc through a share link · Fields/SharePanel.vue · Shared.vue · Variance.vue (print)
//
//  Protects:
//   • a share link only READS: the loaders use the shared.* addresses with GET and never post, put or delete;
//     a signed-in study keeps the addresses it always had;
//   • the owner's panel: nothing is asked of the server without the right to edit; create sends exactly the choices made
//     (at least one part; Variance and printing off by default); the new address can be copied; an expired or deleted link
//     has no Copy; Delete asks twice; server refusals are shown at the field;
//   • the viewer page: only the pages the link allows, every step locked, the print button and the printing note follow the link,
//     one plain message for a link that does not work (also when it ends while the page is open), Arabic works.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import axios from 'axios'
import { openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import { openDoc, calcDoc, isShared } from '../../resources/js/Pages/Analysis/Studies/studyApi.js'
import { usePlanDoc } from '../../resources/js/Pages/Analysis/Studies/usePlanDoc.js'
import { useFinDoc } from '../../resources/js/Pages/Analysis/Studies/useFinDoc.js'
import { useVarDoc } from '../../resources/js/Pages/Analysis/Studies/useVarDoc.js'
import SharePanel from '../../resources/js/Pages/Analysis/Studies/Fields/SharePanel.vue'
import Shared from '../../resources/js/Pages/Analysis/Studies/Shared.vue'
import Variance from '../../resources/js/Pages/Analysis/Studies/Steps/Variance.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } }))

// every step screen is replaced by a small stand-in that shows what the page handed it
const { stub } = vi.hoisted(() => ({
    stub: (name) => ({ default: { name, props: ['doc', 'canEdit', 'scenario', 'canPrint'], emits: ['go'], template: `<div data-stub="${name}" :data-can-edit="String(canEdit)" :data-can-print="String(canPrint)"><button data-act="to-buy" @click="$emit('go', 'buy')">go</button><button data-act="to-man" @click="$emit('go', 'man')">go</button></div>` } }),
}))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/Assumptions.vue', () => stub('Assumptions'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/PurchasePlan.vue', () => stub('PurchasePlan'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/FeedStock.vue', () => stub('FeedStock'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/FeedingHealth.vue', () => stub('FeedingHealth'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/HerdFlow.vue', () => stub('HerdFlow'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/SellingPrices.vue', () => stub('SellingPrices'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/SalesCostOfSales.vue', () => stub('SalesCostOfSales'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/Manpower.vue', () => stub('Manpower'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/Expenses.vue', () => stub('Expenses'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/CapexAssets.vue', () => stub('CapexAssets'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/OpeningBalance.vue', () => stub('OpeningBalance'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/Statements.vue', () => stub('Statements'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/ScenariosSummary.vue', () => stub('ScenariosSummary'))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/VarianceIncome.vue', () => ({ default: { name: 'VarianceIncome', template: '<div data-stub="VarianceIncome"></div>' } }))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/VarianceActuals.vue', () => ({ default: { name: 'VarianceActuals', template: '<div data-stub="VarianceActuals"></div>' } }))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/VariancePriceVolume.vue', () => ({ default: { name: 'VariancePriceVolume', template: '<div data-stub="VariancePriceVolume"></div>' } }))

const TOKEN = 'T0KEN'
const PLAN = { start: '2026-01', n: 24, scen: 'base', types: [], open: [], basis: [], growth: {}, scenarios: {}, feed: { items: [] } }
const FIN = { man: [], exp: [], cap: [], loans: [], eq: [], fac: {}, tax: {} }
const VAR = { month: null, over: {}, notes: {}, sample: false, a2: {}, open: {}, view: 'month', entry: null, ln: {}, nl: {} }

const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
const reads = () => axios.get.mock.calls.map((c) => String(c[0]))
const writes = () => [...axios.post.mock.calls, ...axios.put.mock.calls, ...axios.delete.mock.calls]

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({})
    for (const f of [axios.get, axios.post, axios.put, axios.delete]) f.mockReset()
    axios.get.mockImplementation((u) => {
        const url = String(u)
        if (url.includes('shared.plan')) return Promise.resolve({ data: { plan: PLAN, version: 0, calc: { months: [] }, hasHistory: false, knownTypes: [] } })
        if (url.includes('shared.fin')) return Promise.resolve({ data: { fin: FIN, version: 0, calc: { ms: [] } } })
        if (url.includes('shared.var')) return Promise.resolve({ data: { var: VAR, version: 0, hasData: true, calc: { ms: [] } } })
        return Promise.resolve({ data: {} })
    })
    globalThis.route = (n, p) => `/${n}${p === undefined ? '' : '/' + (Array.isArray(p) ? p.join('/') : p)}`
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

// ══════════════════════════════════════════════════════════════════
describe('studyApi — one way in for a signed-in user, another for a link', () => {
    test('a study id keeps the addresses it always had', async () => {
        axios.get.mockResolvedValue({ data: {} }); axios.post.mockResolvedValue({ data: {} })
        await openDoc(7, 'plan'); await calcDoc(7, 'fin', { fin: { a: 1 }, parts: ['man'] })
        expect(axios.get).toHaveBeenCalledWith('/ap.studies.plan/7')
        expect(axios.post).toHaveBeenCalledWith('/ap.studies.fin.calc/7', { fin: { a: 1 }, parts: ['man'] })
    })

    test('a token reads through the shared addresses with GET only, and sends no document', async () => {
        axios.get.mockResolvedValue({ data: {} })
        await openDoc({ token: TOKEN }, 'var')
        await calcDoc({ token: TOKEN }, 'plan', { plan: { secret: 1 }, parts: ['stock', 'flow'] })
        expect(axios.get).toHaveBeenNthCalledWith(1, `/shared.var/${TOKEN}`)
        expect(axios.get).toHaveBeenNthCalledWith(2, `/shared.plan.calc/${TOKEN}`, { params: { parts: ['stock', 'flow'] } })
        expect(writes()).toHaveLength(0)
    })

    test('no parts means an empty list, and only a real token counts as shared', async () => {
        axios.get.mockResolvedValue({ data: {} })
        await calcDoc({ token: TOKEN }, 'fin', {})
        expect(axios.get).toHaveBeenCalledWith(`/shared.fin.calc/${TOKEN}`, { params: { parts: [] } })
        expect([isShared(5), isShared({ token: TOKEN }), isShared({ token: '' }), isShared(null), isShared(undefined), isShared({})]).toEqual([false, true, false, false, false, false])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('the three loaders through a link are read-only', () => {
    test('plan: load, figures for a page, and typing changes nothing on the server', async () => {
        const d = usePlanDoc({ token: TOKEN }, false)
        d.setParts(['stock'])
        await d.load(); await flush()
        expect(reads()).toContain(`/shared.plan/${TOKEN}`)
        expect(reads()).toContain(`/shared.plan.calc/${TOKEN}`)
        expect(d.status.value).toBe('view')
        d.set('capacity', 99); d.touch()
        await vi.advanceTimersByTimeAsync(5000); await flush()
        expect(writes()).toHaveLength(0)
    })

    test('finance: load, figures for a page, nothing saved', async () => {
        const d = useFinDoc({ token: TOKEN }, false)
        d.setParts(['stm'])
        await d.load(); await flush()
        expect(reads()).toEqual(expect.arrayContaining([`/shared.fin/${TOKEN}`, `/shared.fin.calc/${TOKEN}`]))
        expect(d.status.value).toBe('view')
        d.touch(); await vi.advanceTimersByTimeAsync(5000); await flush()
        expect(writes()).toHaveLength(0)
    })

    test('variance: load, figures for a page, no typing, no sample, nothing saved', async () => {
        const d = useVarDoc({ token: TOKEN }, false)
        d.setParts(['is'])
        await d.load(); await flush()
        expect(reads()).toEqual(expect.arrayContaining([`/shared.var/${TOKEN}`, `/shared.var.calc/${TOKEN}`]))
        expect(d.status.value).toBe('view')
        d.touch(); await vi.advanceTimersByTimeAsync(5000); await flush()
        expect(writes()).toHaveLength(0)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('SharePanel — the owner', () => {
    const LIST = [
        { id: 3, label: 'Bank Misr', status: 'active', sections: ['fc', 'fp'], allow_print: false, mode: 'live', expires_on: '2027-01-01', view_count: 4, last_viewed_at: '2026-12-05T10:00:00+00:00', url: '/shared/AAA' },
        { id: 2, label: 'Investor', status: 'expired', sections: ['fc', 'var'], allow_print: true, mode: 'live', expires_on: '2026-11-01', view_count: 0, last_viewed_at: null, url: null },
        { id: 1, label: null, status: 'deleted', sections: ['fp'], allow_print: false, mode: 'live', expires_on: '2026-12-31', view_count: 1, last_viewed_at: null, url: null },
    ]
    const panel = async (o = {}) => { const w = keep(openPage(SharePanel, { studyId: 1, studyName: 'Base', canEdit: true, ...o }, { attachTo: document.body })); await flush(); return w }
    const okList = (links = LIST) => axios.get.mockResolvedValue({ data: { links, defaults: { days: 30, max_days: 90 } } })
    const act = (w, a) => w.find(`[data-act="${a}"]`)

    test('without the right to edit it explains and asks the server for nothing', async () => {
        const w = await panel({ canEdit: false })
        expect(w.find('[data-part="no-rights"]').exists()).toBe(true)
        expect(w.find('[data-part="share-form"]').exists()).toBe(false)
        expect(axios.get).not.toHaveBeenCalled()
    })

    test('it lists the study’s links with their parts, last day, views and status', async () => {
        okList()
        const w = await panel()
        expect(axios.get).toHaveBeenCalledWith('/ap.studies.shares/1')
        const rows = w.findAll('[data-link]')
        expect(rows.map((r) => r.attributes('data-status'))).toEqual(['active', 'expired', 'deleted'])
        expect(rows[0].text()).toContain('Bank Misr')
        expect(rows[0].text()).toContain('Steps 1–7')
        expect(rows[0].text()).toContain('Steps 8–13')
        expect(rows[0].text()).not.toContain('Forecast')
        expect(rows[0].text()).not.toContain('Financial Planning')
        expect(rows[0].find('[data-part="link-status"]').text()).toBe('Active')
        expect(rows[1].text()).toContain('Variance and actuals')
        expect(rows[1].text()).toContain('Print')
        expect(rows[0].text()).toContain('4')
    })

    test('only an active link can be copied; a deleted one cannot be deleted again', async () => {
        okList()
        const w = await panel()
        const rows = w.findAll('[data-link]')
        expect(rows[0].find('[data-act="copy"]').exists()).toBe(true)
        expect(rows[1].find('[data-act="copy"]').exists()).toBe(false)
        expect(rows[2].find('[data-act="copy"]').exists()).toBe(false)
        expect(rows[2].find('[data-act="delete-link"]').exists()).toBe(false)
        expect(rows[1].find('[data-act="delete-link"]').exists()).toBe(true)
    })

    test('the form starts with steps 1–7 and steps 8–13 on, Variance and printing off, and 30 days', async () => {
        okList()
        const w = await panel()
        const on = (k) => w.find(`[data-part-check="${k}"]`).element.checked
        expect([on('fc'), on('fp'), on('var'), on('print')]).toEqual([true, true, false, false])
        const d = new Date(); d.setDate(d.getDate() + 30)
        const want = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
        expect(w.find('[data-field="expires_on"]').element.value).toBe(want)
        expect(w.find('[data-field="expires_on"]').attributes('max')).toBeDefined()
    })

    test('create sends exactly the choices made, shows the new address and reloads the list', async () => {
        okList([])
        axios.post.mockResolvedValue({ data: { token: 'NEW', link: { id: 9, label: 'Bank', url: '/shared/NEW' } } })
        const w = await panel()
        await w.find('[data-field="label"]').setValue('Bank')
        await w.find('[data-field="expires_on"]').setValue('2026-12-31')
        await w.find('[data-part-check="var"]').setValue(true)
        await w.find('[data-part-check="fp"]').setValue(false)
        await w.find('[data-part-check="print"]').setValue(true)
        await w.find('[data-part="share-form"]').trigger('submit'); await flush()
        expect(axios.post).toHaveBeenCalledTimes(1)
        expect(axios.post).toHaveBeenCalledWith('/ap.studies.shares.store/1', { label: 'Bank', expires_on: '2026-12-31', sections: ['fc', 'var'], allow_print: true })
        expect(w.find('[data-part="fresh-url"]').element.value).toBe('/shared/NEW')
        expect(axios.get).toHaveBeenCalledTimes(2)   // once on opening, once after the new link
        expect(w.find('[data-field="label"]').element.value).toBe('')
    })

    test('printing is sent as off when the box is not ticked', async () => {
        okList([])
        axios.post.mockResolvedValue({ data: { token: 'N', link: { id: 1, label: null, url: '/shared/N' } } })
        const w = await panel()
        await w.find('[data-part="share-form"]').trigger('submit'); await flush()
        expect(axios.post.mock.calls[0][1]).toMatchObject({ sections: ['fc', 'fp'], allow_print: false })
    })

    test('with no part ticked the button is off and nothing is sent', async () => {
        okList([])
        const w = await panel()
        for (const k of ['fc', 'fp', 'var']) await w.find(`[data-part-check="${k}"]`).setValue(false)
        expect(act(w, 'create-link').attributes('disabled')).toBeDefined()
        expect(w.find('[data-err="no-part"]').exists()).toBe(true)
        await w.find('[data-part="share-form"]').trigger('submit'); await flush()
        expect(axios.post).not.toHaveBeenCalled()
    })

    test('a refusal from the server is shown at its field and no address appears', async () => {
        okList([])
        axios.post.mockRejectedValue({ response: { status: 422, data: { errors: { expires_on: ['The last day cannot be in the past.'], label: ['Too long.'] } } } })
        const w = await panel()
        await w.find('[data-part="share-form"]').trigger('submit'); await flush()
        expect(w.find('[data-err="expires_on"]').text()).toBe('The last day cannot be in the past.')
        expect(w.find('[data-err="label"]').text()).toBe('Too long.')
        expect(w.find('[data-part="fresh"]').exists()).toBe(false)
    })

    test('Copy puts the address on the clipboard and says so', async () => {
        okList()
        const writeText = vi.fn(() => Promise.resolve())
        Object.defineProperty(globalThis.navigator, 'clipboard', { value: { writeText }, configurable: true })
        const w = await panel()
        await w.find('[data-link="3"] [data-act="copy"]').trigger('click'); await flush()
        expect(writeText).toHaveBeenCalledWith('/shared/AAA')
        expect(w.find('[data-link="3"] [data-act="copy"]').text()).toContain('Copied')
    })

    test('Delete asks a second time, then deletes and shows the list the server returns', async () => {
        okList()
        axios.delete.mockResolvedValue({ data: { links: [{ ...LIST[0], status: 'deleted', url: null }, LIST[1], LIST[2]] } })
        const w = await panel()
        const btn = () => w.find('[data-link="3"] [data-act="delete-link"]')
        await btn().trigger('click')
        expect(axios.delete).not.toHaveBeenCalled()
        expect(btn().text()).toContain('Really delete')
        await btn().trigger('click'); await flush()
        expect(axios.delete).toHaveBeenCalledWith('/ap.studies.shares.destroy/1/3')
        expect(w.find('[data-link="3"]').attributes('data-status')).toBe('deleted')
        expect(w.find('[data-link="3"] [data-act="copy"]').exists()).toBe(false)
    })

    test('Arabic', async () => {
        useLocale().setLocale('ar'); await nextTick()
        okList()
        const w = await panel()
        expect(w.find('[data-part="share-help"]').text()).toContain('كل من لديه الرابط')
        expect(w.find('[data-link="3"] [data-part="link-status"]').text()).toBe('ساري')
        expect(w.find('[data-link="2"] [data-part="link-status"]').text()).toBe('منتهٍ')
        expect(w.find('[data-link="1"] [data-part="link-status"]').text()).toBe('محذوف')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Shared — what the investor sees', () => {
    const study = { name: 'Plan A', start_ym: '2026-01', end_ym: '2027-12', months: 24, scenario: 'base' }
    const page = async (o = {}) => { const w = keep(openPage(Shared, { gone: false, token: TOKEN, study, sections: ['fc', 'fp'], allowPrint: false, expiresOn: '2027-01-01', ...o }, { attachTo: document.body })); await flush(); await vi.advanceTimersByTimeAsync(0); await flush(); return w }
    const tabs = (w) => w.findAll('[data-part="steps"] button').map((b) => b.attributes('data-step'))
    const KEYS = { fc: ['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales'], fp: ['man', 'exp', 'cap', 'open', 'stm', 'sum'] }

    test('a link that does not work shows one plain message and asks the server for nothing', async () => {
        const w = await page({ gone: true, token: '', study: {}, sections: [], expiresOn: '' })
        expect(w.find('[data-part="gone"]').text()).toContain('expired or was removed')
        expect(w.find('[data-part="steps"]').exists()).toBe(false)
        expect(w.find('[data-part="name"]').exists()).toBe(false)
        expect(axios.get).not.toHaveBeenCalled()
    })

    test('the pages follow the parts the link allows', async () => {
        expect(tabs(await page({ sections: ['fc'] }))).toEqual(KEYS.fc)
        expect(tabs(await page({ sections: ['fp'] }))).toEqual(KEYS.fp)
        expect(tabs(await page({ sections: ['var'] }))).toEqual(['var'])
        expect(tabs(await page({ sections: ['fc', 'fp', 'var'] }))).toEqual([...KEYS.fc, ...KEYS.fp, 'var'])
        expect(tabs(await page({ sections: ['fc', 'fp'] }))).not.toContain('var')
        expect(tabs(await page({ sections: ['fc', 'fp'] }))).not.toContain('share')
    })

    test('it opens on the first allowed page and shows the study, its period, the live note and the last day', async () => {
        const w = await page({ sections: ['fp'] })
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('man')
        expect(w.find('[data-part="name"]').text()).toBe('Plan A')
        expect(w.find('[data-part="lead"]').text()).toContain('Base scenario')
        expect(w.find('[data-part="live-note"]').text()).toContain('read-only')
        expect(w.find('[data-part="expires"]').text()).toMatch(/2027/)
    })

    test('the pages of the plan load the plan through the link and are locked; going to a page loads its own figures', async () => {
        const w = await page({ sections: ['fc', 'fp', 'var'] })
        expect(reads()).toContain(`/shared.plan/${TOKEN}`)
        expect(w.find('[data-stub="Assumptions"]').attributes('data-can-edit')).toBe('false')
        await w.find('[data-step="flow"]').trigger('click'); await flush()
        expect(w.find('[data-stub="HerdFlow"]').attributes('data-can-edit')).toBe('false')
        expect(axios.get.mock.calls.some((c) => String(c[0]).includes('shared.plan.calc') && JSON.stringify(c[1].params.parts) === '["flow"]')).toBe(true)
        expect(reads().filter((u) => u.includes('shared.fin') || u.includes('shared.var'))).toHaveLength(0)   // not asked for until those pages open
        await w.find('[data-step="stm"]').trigger('click'); await flush()
        expect(w.find('[data-stub="Statements"]').attributes('data-can-edit')).toBe('false')
        expect(reads()).toContain(`/shared.fin/${TOKEN}`)
        expect(axios.get.mock.calls.some((c) => String(c[0]).includes('shared.fin.calc') && JSON.stringify(c[1].params.parts) === '["stm"]')).toBe(true)
        await w.find('[data-step="var"]').trigger('click'); await flush()
        expect(reads()).toContain(`/shared.var/${TOKEN}`)
        expect(w.find('[data-part="variance"]').exists()).toBe(true)
    })

    test('whatever is opened and clicked, the page never writes anything', async () => {
        const w = await page({ sections: ['fc', 'fp', 'var'] })
        for (const k of [...KEYS.fc, ...KEYS.fp, 'var']) { await w.find(`[data-step="${k}"]`).trigger('click'); await flush() }
        await vi.advanceTimersByTimeAsync(5000); await flush()
        expect(writes()).toHaveLength(0)
        expect(axios.get.mock.calls.every((c) => String(c[0]).startsWith('/shared.'))).toBe(true)
    })

    test('no step is ever given the right to edit, and none has a plan bar, a rebuild button or a save status', async () => {
        const w = await page({ sections: ['fc', 'fp'] })
        for (const k of [...KEYS.fc, ...KEYS.fp]) {
            await w.find(`[data-step="${k}"]`).trigger('click'); await flush()
            expect(w.find('[data-stub]').attributes('data-can-edit'), k).toBe('false')
        }
        expect(w.find('[data-part="planbar"]').exists()).toBe(false)
        expect(w.find('[data-act="rebuild"]').exists()).toBe(false)
        expect(w.find('[data-part="save-status"]').exists()).toBe(false)
    })

    test('a button inside a step that points to a page the link does not include does nothing', async () => {
        const w = await page({ sections: ['fc'] })
        await w.find('[data-act="to-man"]').trigger('click'); await flush()   // step 8 is not in this link
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('assump')
        await w.find('[data-act="to-buy"]').trigger('click'); await flush()   // step 2 is
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('buy')
    })

    test('printing: the button and the Variance print button appear only when the link allows it, otherwise a note says it is off', async () => {
        let w = await page({ sections: ['fc', 'var'], allowPrint: false })
        expect(w.find('[data-act="print"]').exists()).toBe(false)
        expect(w.find('[data-part="print-off"]').exists()).toBe(true)
        expect(w.find('[data-part="shared-root"]').classes()).toContain('sh-noprint')
        await w.find('[data-step="var"]').trigger('click'); await flush()
        expect(w.find('[data-part="variance"] [data-act="print"]').exists()).toBe(false)

        w = await page({ sections: ['fc', 'var'], allowPrint: true })
        expect(w.find('[data-part="print-off"]').exists()).toBe(false)
        expect(w.find('[data-part="shared-root"]').classes()).not.toContain('sh-noprint')
        expect(w.find('[data-act="print"]').exists()).toBe(true)
        await w.find('[data-step="var"]').trigger('click'); await flush()
        expect(w.find('[data-part="variance"] [data-act="print"]').exists()).toBe(true)
    })

    test('Refresh asks again for the pages already loaded, nothing else', async () => {
        const w = await page({ sections: ['fc', 'fp'] })
        axios.get.mockClear()
        await w.find('[data-act="refresh"]').trigger('click'); await flush()
        expect(reads()).toContain(`/shared.plan/${TOKEN}`)
        expect(reads().some((u) => u.includes('shared.fin') || u.includes('shared.var'))).toBe(false)
    })

    test('a link that ends while the page is open turns into the same plain message', async () => {
        axios.get.mockImplementation(() => Promise.reject({ response: { status: 410, data: { gone: true, message: 'This link has expired or was removed.' } } }))
        const w = await page({ sections: ['fc'] })
        expect(w.find('[data-part="gone"]').exists()).toBe(true)
        expect(w.find('[data-part="steps"]').exists()).toBe(false)
    })

    test('some other failure is shown on the page, not as an ended link', async () => {
        axios.get.mockImplementation(() => Promise.reject({ response: { status: 500, data: { message: 'Something broke.' } } }))
        const w = await page({ sections: ['fc'] })
        expect(w.find('[data-part="gone"]').exists()).toBe(false)
        expect(w.find('[data-part="plan-error"]').text()).toBe('Something broke.')
    })

    test('the viewer can switch language; Arabic turns the tabs, the lead and the message', async () => {
        const w = await page({ sections: ['fc'] })
        await w.find('[data-act="lang"]').trigger('click'); await flush()
        expect(w.find('[data-step="assump"]').text()).toBe('1. الافتراضات')
        expect(w.find('[data-part="lead"]').text()).toContain('سيناريو')
        expect(w.find('[data-part="live-note"]').text()).toContain('للقراءة فقط')
        const g = await page({ gone: true, token: '', study: {}, sections: [], expiresOn: '' })
        expect(g.find('[data-part="gone"]').text()).toContain('انتهت صلاحية هذا الرابط')
    })

    test('nothing about the signed-in world appears: no company, no menu, no other studies', async () => {
        const w = await page({ sections: ['fc'] })
        expect(w.find('.tabbar').exists()).toBe(false)
        expect(w.find('.umenu').exists()).toBe(false)
        expect(w.find('.vbadge').exists()).toBe(false)
        expect(w.find('[data-act="back"]').exists()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Variance — the print button follows the link', () => {
    const doc = () => ({ status: { value: 'view' }, doc: { value: { sample: false } }, setParts: vi.fn(), reload: vi.fn() })
    test('shown by default, hidden when the link does not allow printing', () => {
        const a = keep(openPage(Variance, { doc: doc(), canEdit: false }, { attachTo: document.body }))
        expect(a.find('[data-act="print"]').exists()).toBe(true)
        const b = keep(openPage(Variance, { doc: doc(), canEdit: false, canPrint: false }, { attachTo: document.body }))
        expect(b.find('[data-act="print"]').exists()).toBe(false)
    })
})
