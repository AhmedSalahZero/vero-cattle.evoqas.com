// ══════════════════════════════════════════════════════════════════
//  analysisStudyExport.test.js
//
//  Financial Studies, phase F9 — Excel and the Board pack:
//    studyApi.downloadFile · useVarDoc (applyCells, uploadTemplate, download) · Steps/VarianceActuals.vue (template, upload) ·
//    Steps/Variance.vue (Excel) · Fields/ExportPanel.vue · Pack.vue · Show.vue (Share page)
//
//  Protects:
//   • a filled template puts its figures in the document under the JSON key the server reads, replaces what was typed, leaves blank
//     cells alone, clears the sample flag and is saved ONCE like typed figures; the server is never asked to save them;
//   • a file is downloaded from the SAVED figures: what is typed is saved first, and the address carries the page language;
//   • nobody on a share link can reach a file or an upload; a viewer may download but not upload; a conflict stops the upload;
//   • each refusal of the server is shown as the server's own plain message; the counts of what was left out are shown;
//   • the Board pack asks the server only for the sections ticked, again when the language changes, shows text and numbers as
//     the server sent them (no arithmetic), prints, and says plainly when nothing is ticked or something fails; Arabic works.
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
import * as studyApi from '../../resources/js/Pages/Analysis/Studies/studyApi.js'
import VarianceActuals from '../../resources/js/Pages/Analysis/Studies/Steps/VarianceActuals.vue'
import Variance from '../../resources/js/Pages/Analysis/Studies/Steps/Variance.vue'
import ExportPanel from '../../resources/js/Pages/Analysis/Studies/Fields/ExportPanel.vue'
import Pack from '../../resources/js/Pages/Analysis/Studies/Pack.vue'
import Statements from '../../resources/js/Pages/Analysis/Studies/Steps/Statements.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() } }))
vi.mock('../../resources/js/Pages/Analysis/Studies/studyApi.js', async (orig) => ({ ...(await orig()), downloadFile: vi.fn() }))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/VarianceIncome.vue', () => ({ default: { name: 'VarianceIncome', template: '<div data-stub="VarianceIncome"></div>' } }))
vi.mock('../../resources/js/Pages/Analysis/Studies/Steps/VariancePriceVolume.vue', () => ({ default: { name: 'VariancePriceVolume', template: '<div data-stub="VariancePriceVolume"></div>' } }))

const MS = ['2026-01', '2026-02', '2026-03']
const mkAct = () => ({
    entry: '2026-01', entered: [false, false, false], done: 0, types: ['Calves'], exps: [], feed: [], fallback: {}, herd: { Calves: { avg: null, ppk: null } },
})
const mkVar = (o = {}) => ({ month: null, over: [], notes: [], sample: false, a2: [], open: [], view: 'month', entry: null, ln: [], nl: [], ...o })

let state
const flush = async () => { await flushPromises(); await nextTick() }
const mounted = []
const keep = (w) => { mounted.push(w); return w }
const saves = () => axios.put.mock.calls
const uploads = () => axios.post.mock.calls.filter((c) => String(c[0]).includes('var.upload'))

beforeEach(async () => {
    vi.useFakeTimers()
    mounted.splice(0).forEach((w) => w.unmount())
    resetPageWorld()
    setPageProps({})
    studyApi.downloadFile.mockReset()
    state = { var: mkVar() }
    for (const f of [axios.get, axios.post, axios.put]) f.mockReset()
    axios.get.mockImplementation(() => Promise.resolve({ data: { var: state.var, version: 0, hasData: true, calc: { ms: MS } } }))
    axios.post.mockImplementation((u) => Promise.resolve({ data: String(u).includes('var.calc') ? { ms: MS, act: mkAct() } : {} }))
    axios.put.mockResolvedValue({ data: { version: 1 } })
    globalThis.route = (n, p) => {
        if (p === undefined) return `/${n}`
        if (typeof p !== 'object') return `/${n}/${p}`
        if (Array.isArray(p)) return `/${n}/${p.join('/')}`
        const { study, ...rest } = p
        const q = new URLSearchParams(Object.entries(rest).flatMap(([k, v]) => (Array.isArray(v) ? v.map((x) => [`${k}[]`, x]) : [[k, v]]))).toString()
        return `/${n}${study !== undefined ? '/' + study : ''}${q ? '?' + q : ''}`
    }
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.useRealTimers() })

async function loaded(id = 1, canEdit = true) {
    const d = useVarDoc(id, canEdit)
    d.setParts(['act'])
    await d.load(); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
    return d
}
const file = (name = 'filled.xlsx') => new File(['x'], name)
const cell = (path, ym, value) => ({ path, ym, value })

// ══════════════════════════════════════════════════════════════════
describe('applyCells — a filled template goes into the document', () => {
    test('figures land under the JSON key of their path, replace typed ones, and clear the sample flag', async () => {
        state.var = mkVar({ sample: true, a2: { [a2key(['c', 'med'])]: { '2026-01': 5 } } })
        const d = await loaded()
        const n = d.applyCells([cell(['c', 'med'], '2026-01', '700'), cell(['h', 'Calves', 'sh'], '2026-02', '8'), cell(['t', 'oth'], '2026-03', '-1200.5')])
        expect(n).toBe(3)
        expect(d.doc.value.a2['["c","med"]']).toEqual({ '2026-01': 700 })
        expect(d.doc.value.a2['["h","Calves","sh"]']).toEqual({ '2026-02': 8 })
        expect(d.doc.value.a2['["t","oth"]']).toEqual({ '2026-03': -1200.5 })
        expect(d.doc.value.sample).toBe(false)
        expect(d.status.value).toBe('unsaved')
    })

    test('a figure of another month in the same row is kept, and nothing at all changes for an empty list', async () => {
        state.var = mkVar({ a2: { [a2key(['c', 'med'])]: { '2026-02': 9 } } })
        const d = await loaded()
        d.applyCells([cell(['c', 'med'], '2026-01', '1')])
        expect(d.doc.value.a2['["c","med"]']).toEqual({ '2026-02': 9, '2026-01': 1 })
        const before = JSON.stringify(d.doc.value)
        expect(d.applyCells([])).toBe(0)
        expect(d.applyCells(null)).toBe(0)
        expect(JSON.stringify(d.doc.value)).toBe(before)
    })

    test('all the figures are saved in ONE save, like typed figures, with the version they were based on', async () => {
        const d = await loaded()
        d.applyCells(Array.from({ length: 40 }, (_, i) => cell(['h', 'Calves', 'bh'], MS[i % 3], String(i))))
        await vi.advanceTimersByTimeAsync(2000); await flush()
        expect(saves()).toHaveLength(1)
        expect(saves()[0][0]).toBe('/ap.studies.doc.save/1/var')
        expect(saves()[0][1].version).toBe(0)
        expect(Object.keys(saves()[0][1].payload.a2['["h","Calves","bh"]'])).toHaveLength(3)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('uploadTemplate', () => {
    test('sends the file to the study, puts the figures in the document and reports the counts', async () => {
        const d = await loaded()
        axios.post.mockImplementation((u) => Promise.resolve({ data: String(u).includes('var.upload') ? { ok: true, cells: [cell(['t', 'tax'], '2026-01', '15000')], applied: 1, left: 2, outside: 1, bad: 3 } : { ms: MS, act: mkAct() } }))
        const r = await d.uploadTemplate(file())
        expect(r).toEqual({ ok: true, applied: 1, left: 2, outside: 1, bad: 3 })
        expect(uploads()).toHaveLength(1)
        expect(uploads()[0][0]).toBe('/ap.studies.var.upload/1')
        expect(uploads()[0][1]).toBeInstanceOf(FormData)
        expect(uploads()[0][1].get('file').name).toBe('filled.xlsx')
        expect(d.doc.value.a2['["t","tax"]']).toEqual({ '2026-01': 15000 })
    })

    test('typed figures not saved yet are saved first, so the server reads the same figures as the screen', async () => {
        const d = await loaded()
        d.a2set(['c', 'med'], '2026-01', 5)
        axios.post.mockImplementation(() => Promise.resolve({ data: { ok: true, cells: [], applied: 0, left: 0, outside: 0, bad: 0 } }))
        await d.uploadTemplate(file())
        expect(saves()).toHaveLength(1)
        expect(saves()[0][1].payload.a2['["c","med"]']).toEqual({ '2026-01': 5 })
    })

    test('a refusal is returned with the server message and code, and the document is untouched', async () => {
        const d = await loaded()
        axios.post.mockRejectedValue({ response: { status: 422, data: { message: 'This is not the Actual figures template.', code: 'notTemplate' } } })
        const before = JSON.stringify(d.doc.value)
        expect(await d.uploadTemplate(file())).toEqual({ ok: false, message: 'This is not the Actual figures template.', code: 'notTemplate' })
        expect(JSON.stringify(d.doc.value)).toBe(before)
        axios.post.mockRejectedValue(new Error('offline'))
        expect((await d.uploadTemplate(file())).ok).toBe(false)
    })

    test('a viewer cannot upload and the server is not asked', async () => {
        const d = await loaded(1, false)
        const r = await d.uploadTemplate(file())
        expect(r.ok).toBe(false); expect(r.code).toBe('forbidden')
        expect(uploads()).toHaveLength(0)
    })

    test('after a conflict the upload is stopped before the server is asked', async () => {
        const d = await loaded()
        d.a2set(['c', 'med'], '2026-01', 5)
        axios.put.mockRejectedValue({ response: { status: 409, data: { version: 4 } } })
        const r = await d.uploadTemplate(file())
        expect(r.ok).toBe(false); expect(r.code).toBe('conflict')
        expect(uploads()).toHaveLength(0)
    })

    test('through a share link there are no files at all', async () => {
        const d = useVarDoc({ token: 'TOK' }, false)
        expect(d.canFile).toBe(false)
        expect((await d.uploadTemplate(file())).ok).toBe(false)
        expect(await d.download('template')).toBe(false)
        expect(uploads()).toHaveLength(0)
        expect(studyApi.downloadFile).not.toHaveBeenCalled()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('download', () => {
    test('the template and the variance workbook come from the study address with the page language', async () => {
        const d = await loaded(5)
        await d.download('template', 'ar')
        await d.download('book', 'en')
        expect(studyApi.downloadFile).toHaveBeenNthCalledWith(1, '/ap.studies.var.template/5?lang=ar')
        expect(studyApi.downloadFile).toHaveBeenNthCalledWith(2, '/ap.studies.var.book/5?lang=en')
    })

    test('what is typed is saved before the file is asked for (the file is made from the saved figures)', async () => {
        const d = await loaded(5)
        const order = []
        axios.put.mockImplementation(() => { order.push('save'); return Promise.resolve({ data: { version: 1 } }) })
        studyApi.downloadFile.mockImplementation(() => order.push('download'))
        d.a2set(['c', 'med'], '2026-01', 5)
        await d.download('template')
        expect(order).toEqual(['save', 'download'])
    })

    test('a viewer downloads without saving anything', async () => {
        const d = await loaded(5, false)
        await d.download('book')
        expect(studyApi.downloadFile).toHaveBeenCalledTimes(1)
        expect(saves()).toHaveLength(0)
    })
})

describe('downloadFile', () => {
    test('clicks a hidden link to the address and removes it', async () => {
        const real = (await vi.importActual('../../resources/js/Pages/Analysis/Studies/studyApi.js')).downloadFile
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () { this.dataset.clicked = this.getAttribute('href') })
        real('/some/file.xlsx?lang=en')
        expect(click).toHaveBeenCalledTimes(1)
        expect(document.querySelector('a[href="/some/file.xlsx?lang=en"]')).toBeNull()
        click.mockRestore()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('VarianceActuals — template and upload buttons', () => {
    const mount = async (canEdit = true, id = 1) => {
        const doc = await loaded(id, canEdit)
        const w = keep(openPage(VarianceActuals, { doc, canEdit }, { attachTo: document.body })); await flush()
        return { w, doc }
    }
    const act = (w, a) => w.find(`[data-act="${a}"]`)

    test('an editor sees both, a viewer only the template', async () => {
        const e = await mount(true)
        expect(act(e.w, 'template').exists()).toBe(true); expect(act(e.w, 'upload').exists()).toBe(true)
        const v = await mount(false)
        expect(act(v.w, 'template').exists()).toBe(true); expect(act(v.w, 'upload').exists()).toBe(false)
        expect(v.w.find('[data-field="template-file"]').exists()).toBe(false)
    })

    test('through a share link neither is there', async () => {
        const doc = useVarDoc({ token: 'TOK' }, false)
        doc.setParts(['act'])
        axios.get.mockImplementation(() => Promise.resolve({ data: { var: mkVar(), version: 0, hasData: true, calc: { ms: MS, act: mkAct() } } }))
        await doc.load(); await flush(); await vi.advanceTimersByTimeAsync(0); await flush()
        const w = keep(openPage(VarianceActuals, { doc, canEdit: false }, { attachTo: document.body })); await flush()
        expect(act(w, 'template').exists()).toBe(false); expect(act(w, 'upload').exists()).toBe(false)
    })

    test('the template button downloads in the page language', async () => {
        const { w } = await mount(true, 3)
        await act(w, 'template').trigger('click'); await flush()
        expect(studyApi.downloadFile).toHaveBeenLastCalledWith('/ap.studies.var.template?study=3&lang=en')
        useLocale().setLocale('ar'); await nextTick()
        await act(w, 'template').trigger('click'); await flush()
        expect(studyApi.downloadFile).toHaveBeenLastCalledWith('/ap.studies.var.template?study=3&lang=ar')
    })

    test('a chosen file is uploaded, its figures are shown as loaded, and what was left out is counted', async () => {
        const { w, doc } = await mount(true)
        axios.post.mockImplementation((u) => Promise.resolve({ data: String(u).includes('var.upload') ? { ok: true, cells: [cell(['t', 'tax'], '2026-01', '9')], applied: 1, left: 2, outside: 1, bad: 1 } : { ms: MS, act: mkAct() } }))
        const input = w.find('[data-field="template-file"]')
        Object.defineProperty(input.element, 'files', { value: [file()], configurable: true })
        await input.trigger('change'); await flush()
        expect(uploads()).toHaveLength(1)
        expect(doc.doc.value.a2['["t","tax"]']).toEqual({ '2026-01': 9 })
        const msg = w.find('[data-part="toast"]').text()
        expect(msg).toContain('1 figures loaded')
        expect(msg).toContain('4 left out')
    })

    test('a refused file shows the server message and changes nothing', async () => {
        const { w, doc } = await mount(true)
        axios.post.mockImplementation((u) => String(u).includes('var.upload') ? Promise.reject({ response: { status: 422, data: { message: 'The file is too big (2 MB at most).', code: 'tooBig' } } }) : Promise.resolve({ data: { ms: MS, act: mkAct() } }))
        const input = w.find('[data-field="template-file"]')
        Object.defineProperty(input.element, 'files', { value: [file()], configurable: true })
        await input.trigger('change'); await flush()
        expect(w.find('[data-part="toast"]').text()).toBe('The file is too big (2 MB at most).')
        expect(doc.doc.value.a2).toEqual({})
    })

    test('choosing no file does nothing, and the Arabic message works', async () => {
        const { w } = await mount(true)
        const input = w.find('[data-field="template-file"]')
        Object.defineProperty(input.element, 'files', { value: [], configurable: true })
        await input.trigger('change'); await flush()
        expect(uploads()).toHaveLength(0)
        useLocale().setLocale('ar'); await nextTick()
        axios.post.mockImplementation((u) => Promise.resolve({ data: String(u).includes('var.upload') ? { ok: true, cells: [], applied: 0, left: 1, outside: 0, bad: 0 } : { ms: MS, act: mkAct() } }))
        Object.defineProperty(input.element, 'files', { value: [file()], configurable: true })
        await input.trigger('change'); await flush()
        expect(w.find('[data-part="toast"]').text()).toContain('تم تحميل 0 رقماً من القالب')
        expect(w.find('[data-act="template"]').text()).toContain('قالب')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Variance — Download in Excel', () => {
    const mount = async (id = 1, canEdit = true) => {
        const doc = await loaded(id, canEdit)
        return keep(openPage(Variance, { doc, canEdit, scenario: 'base' }, { attachTo: document.body }))
    }

    test('a signed-in user downloads the variance workbook in the page language', async () => {
        const w = await mount(4); await flush()
        await w.find('[data-act="xlsx"]').trigger('click'); await flush()
        expect(studyApi.downloadFile).toHaveBeenCalledWith('/ap.studies.var.book?study=4&lang=en')
    })

    test('on a share link there is no Excel button, whether or not printing is allowed', async () => {
        const doc = useVarDoc({ token: 'TOK' }, false)
        axios.get.mockImplementation(() => Promise.resolve({ data: { var: mkVar(), version: 0, hasData: true, calc: { ms: MS } } }))
        await doc.load(); await flush()
        const w = keep(openPage(Variance, { doc, canEdit: false, scenario: 'base', canPrint: true }, { attachTo: document.body })); await flush()
        expect(w.find('[data-act="xlsx"]').exists()).toBe(false)
        expect(w.find('[data-act="print"]').exists()).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('ExportPanel', () => {
    test('the workbook button downloads with the page language and the pack link goes to the study pack', async () => {
        const w = keep(openPage(ExportPanel, { studyId: 6, studyName: 'Base' }, { attachTo: document.body })); await flush()
        await w.find('[data-act="book"]').trigger('click')
        expect(studyApi.downloadFile).toHaveBeenLastCalledWith('/ap.studies.book?study=6&lang=en')
        expect(w.find('[data-act="pack"]').attributes('data-href')).toBe('/ap.studies.pack/6')
        useLocale().setLocale('ar'); await nextTick()
        await w.find('[data-act="book"]').trigger('click')
        expect(studyApi.downloadFile).toHaveBeenLastCalledWith('/ap.studies.book?study=6&lang=ar')
        expect(w.text()).toContain('مصنف Excel')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Pack — the Board pack page', () => {
    const SECTIONS = [['key', 'Key figures and scenario', 'الأرقام الرئيسية'], ['stm', 'Financial statements', 'القوائم المالية'], ['var', 'Variance', 'الانحراف']].map(([key, en, ar]) => ({ key, en, ar }))
    const mkSec = (key, title, rows) => ({ key, title, tables: [{ title: `${title} table`, head: ['Line', 'A', 'B'], fmt: ['text', 'int', 'pct'], rows }] })
    const PACK = (lang = 'en') => ({
        sections: [
            mkSec('key', lang === 'ar' ? 'الأرقام الرئيسية' : 'Key figures', [{ k: 'line', c: ['Revenue', 1234567.8, 28.46] }, { k: 'head', c: ['Costs'] }, { k: 'total', c: ['Net income', -5000, null] }, { k: 'line', c: ['Study', 'Base plan', null], f: 'text' }]),
            mkSec('stm', lang === 'ar' ? 'القوائم' : 'Statements', [{ k: 'line', c: ['Price per kg', 131.5, 0], f: 'd2' }]),
        ],
    })
    let pack
    const mount = async (o = {}) => {
        const w = keep(openPage(Pack, { study: { id: 9, name: 'Bank study' }, sections: SECTIONS, can: {}, company: {}, multiple: false, launcherUrl: '', ...o }, { attachTo: document.body })); await flush()
        return w
    }
    const asked = () => axios.get.mock.calls.filter((c) => String(c[0]).includes('pack.data'))

    beforeEach(() => {
        pack = PACK
        axios.get.mockImplementation((u, o) => Promise.resolve({ data: String(u).includes('pack.data') ? pack(o?.params?.lang) : {} }))
    })

    test('asks for all the sections in the page language, once, and shows each as its own page', async () => {
        const w = await mount()
        expect(asked()).toHaveLength(1)
        expect(asked()[0][0]).toBe('/ap.studies.pack.data/9')
        expect(asked()[0][1].params).toEqual({ lang: 'en', sections: ['key', 'stm', 'var'] })
        expect(w.findAll('section.pack-sec').map((s) => s.attributes('data-sec'))).toEqual(['key', 'stm'])
        expect(w.find('[data-table="key-0"] h3').text()).toBe('Key figures table')
    })

    test('numbers are shown as the server sent them: rounded, with a percent sign where it says percent, and text as text', async () => {
        const w = await mount()
        const rows = w.findAll('[data-table="key-0"] tbody tr').map((r) => r.findAll('td').map((c) => c.text()))
        expect(rows[0]).toEqual(['Revenue', '1,234,568', '28.5%'])
        expect(rows[1]).toEqual(['Costs'])
        expect(rows[2]).toEqual(['Net income', '-5,000', ''])
        expect(rows[3]).toEqual(['Study', 'Base plan', ''])
        expect(w.find('[data-table="stm-0"] tbody').text()).toContain('131.50')
        expect(w.find('[data-table="key-0"] tr[data-kind="head"] td').attributes('colspan')).toBe('3')
        expect(w.find('[data-table="key-0"] tr[data-kind="total"]').classes()).toContain('tot')
        expect(w.find('[data-table="key-0"] tr[data-kind="total"] td.neg').exists()).toBe(true)
    })

    test('unticking a section asks again without it; unticking all says so and prints nothing', async () => {
        const w = await mount()
        await w.find('[data-section="var"]').setValue(false); await flush()
        expect(asked().at(-1)[1].params.sections).toEqual(['key', 'stm'])
        await w.find('[data-section="key"]').setValue(false); await w.find('[data-section="stm"]').setValue(false); await flush()
        expect(w.find('[data-part="pack-empty"]').exists()).toBe(true)
        expect(w.find('[data-act="print"]').attributes('disabled')).toBeDefined()
    })

    test('changing the language asks again in that language and the page follows it', async () => {
        const w = await mount()
        useLocale().setLocale('ar'); await flush()
        expect(asked().at(-1)[1].params.lang).toBe('ar')
        expect(w.find('section[data-sec="key"] h2').text()).toBe('الأرقام الرئيسية')
        expect(w.text()).toContain('الأقسام المراد تضمينها')
        expect(w.find('[data-table="key-0"] tbody').text()).toContain('١')   // Arabic digits
    })

    test('Print opens the print window; Excel downloads the sections ticked', async () => {
        const w = await mount()
        const p = vi.spyOn(window, 'print').mockImplementation(() => {})
        await w.find('[data-act="print"]').trigger('click')
        expect(p).toHaveBeenCalledTimes(1)
        await w.find('[data-section="var"]').setValue(false); await flush()
        await w.find('[data-act="book"]').trigger('click')
        expect(studyApi.downloadFile).toHaveBeenLastCalledWith('/ap.studies.book?study=9&lang=en&sections=key%2Cstm')
        expect(w.find('[data-act="back"]').attributes('data-href')).toBe('/ap.studies.show?study=9&step=share')
        p.mockRestore()
    })

    test('a failure is shown plainly, and a late answer of an old question never replaces a newer one', async () => {
        axios.get.mockRejectedValue({ response: { data: { message: 'Not allowed.' } } })
        const w = await mount()
        expect(w.find('[data-part="pack-error"]').text()).toBe('Not allowed.')

        let slow
        axios.get.mockImplementation((u, o) => (o.params.sections.length === 3 ? new Promise((r) => { slow = () => r({ data: { sections: [mkSec('key', 'OLD', [])] } }) }) : Promise.resolve({ data: { sections: [mkSec('stm', 'NEW', [])] } })))
        const w2 = await mount()
        await w2.find('[data-section="var"]').setValue(false); await flush()
        slow(); await flush()
        expect(w2.text()).toContain('NEW')
        expect(w2.text()).not.toContain('OLD')
    })

    test('the pack page needs no step components and shows the study name in the print header', async () => {
        const w = await mount()
        expect(w.find('section[data-sec="key"] .pack-h').text()).toContain('Bank study')
    })
})

// ═════════════════════════════════════════════════════════════════
describe('Statements step — download the three statements as Excel', () => {
    const doc = () => ({ stm: { value: { kpi: [], ms: MS, years: ['2026'], IS: [], BS: [], CF: [] } } })
    const page = (o = {}) => keep(openPage(Statements, { doc: doc(), canEdit: true, ...o }, { attachTo: document.body }))

    test('the button is on the Statements page and downloads only the statements section, in the page language', async () => {
        const w = page({ studyId: 5 })
        await flush()
        const b = w.find('[data-act="stm-xlsx"]')
        expect(b.exists()).toBe(true)
        expect(b.text()).toBe('Download the three statements as Excel')
        await b.trigger('click')
        expect(studyApi.downloadFile).toHaveBeenCalledTimes(1)
        const url = decodeURIComponent(studyApi.downloadFile.mock.calls[0][0])
        expect(url).toContain('ap.studies.book')
        expect(url).toMatch(/\b5\b/)
        expect(url).toContain('lang=en')
        expect(url).toContain('stm')
        expect(url).not.toContain('herd')
    })

    test('on a share link (no study id of the owner) there is no button', async () => {
        const w = page()
        await flush()
        expect(w.find('[data-act="stm-xlsx"]').exists()).toBe(false)
    })
})
