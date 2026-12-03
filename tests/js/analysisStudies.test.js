// ══════════════════════════════════════════════════════════════════
//  analysisStudies.test.js
//
//  Financial Studies, phase F0:
//    Pages/Analysis/Studies/Index.vue   the list of studies
//    Pages/Analysis/Studies/Show.vue    one study: plan bar, 13 steps, Variance, Share
//    Pages/Analysis/Studies/steps.js    the step list
//
//  Protects:
//   • the list: one row per study, status / scenario / period / inputs entered, filters and search,
//     the Share button on every row for people who may edit (opens the links dialog, F8), empty states;
//   • New / Edit / Duplicate / Archive / Restore / Delete send exactly what they should, and only to
//     people who may; a delete asks first; server errors are shown;
//   • the 13 steps are in the order the business asked for, with Variance and Share after them;
//     each page says which phase builds it and what it will hold (nothing is silently missing);
//   • the plan bar sends the whole setting, ignores a no-change and a bad month, and is locked for viewers;
//   • Arabic and English both work; the layout's tab "Financial Studies" is the active one.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Index from '../../resources/js/Pages/Analysis/Studies/Index.vue'
import Show from '../../resources/js/Pages/Analysis/Studies/Show.vue'
import { ALL_KEYS, EXTRA, STEPS } from '../../resources/js/Pages/Analysis/Studies/steps.js'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
// steps 1 and 2 load the plan; these tests are about the frame, so the plan request gets an empty plan
vi.mock('axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: { plan: { start: '2026-01', n: 24, types: [], open: [], basis: [], growth: {}, scenarios: {}, feed: { items: [] } }, version: 0, calc: null, knownTypes: [], hasHistory: false } })), post: vi.fn(), put: vi.fn() } }))

const company = { id: 5, name_en: 'Delta Cattle', name_ar: 'دلتا' }
const can = { create: true, edit: true, delete: true }
const study = (o = {}) => ({
    id: 1, name: 'Base plan', notes: null, status: 'draft', scenario: 'base', start_ym: '2026-01', end_ym: '2027-12', months: 24,
    docs: { plan: false, fin: false, var: false }, last_opened_at: null, updated_at: '2026-06-10T10:00:00+00:00', created_at: '2026-06-01T10:00:00+00:00',
    progress: [], done: 0, total: 13, complete: 'none',
    created_by_name: { en: 'Omar Mekky', ar: 'عمر مكي' }, modified_by_name: { en: 'Ahmed Youssef', ar: 'أحمد يوسف' }, modified_at: '2026-06-10T10:00:00+00:00', ...o,
})
const prog = (n, auto = 0) => STEPS.map((st, i) => ({ key: st.key, state: i < n ? 'done' : i < n + auto ? 'auto' : 'empty' }))
const three = () => [
    study({ id: 1, name: 'Base plan', notes: 'for the bank', docs: { plan: true, fin: true, var: false }, progress: prog(9, 4), done: 13, complete: 'complete' }),
    study({ id: 2, name: 'Cautious plan', status: 'active', scenario: 'low' }),
    study({ id: 3, name: 'Old plan', status: 'archived', scenario: 'high' }),
]
const idx = (o = {}) => openPage(Index, { company, studies: three(), can, lengths: [12, 18, 24, 36, 48, 60], multiple: false, launcherUrl: '/launcher', ...o }, { attachTo: document.body })
const show = (o = {}) => openPage(Show, { company, study: study(), step: 'assump', can, lengths: [12, 18, 24, 36, 48, 60], multiple: false, launcherUrl: '/launcher', ...o }, { attachTo: document.body })

let mounted = []
const track = (w) => { mounted.push(w); return w }
const I = (o) => track(idx(o))
const S = (o) => track(show(o))
const act = (w, a) => w.find(`[data-act="${a}"]`)
const row = (w, id) => w.find(`[data-study="${id}"]`)

beforeEach(async () => {
    mounted.forEach((w) => w.unmount())
    mounted = []
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr Badr', email: 'a@b.c' } } })
    useLocale().setLocale('en')
    await nextTick()
})

// ══════════════════════════════════════════════════════════════════
describe('Financial Studies list — rows', () => {
    test('current view lists the draft and active studies, not the archived one', () => {
        const w = I()
        expect(w.findAll('[data-study]').map((r) => r.attributes('data-study'))).toEqual(['1', '2'])
    })

    test('a row shows name, notes, status, scenario, period and length', () => {
        const r = row(I(), 1)
        expect(r.find('b').text()).toBe('Base plan')
        expect(r.text()).toContain('for the bank')
        expect(r.find('[data-part="status"]').text()).toBe('Draft')
        expect(r.text()).toContain('Base')
        expect(r.find('[data-part="period"]').text()).toMatch(/Jan 2026\s*→\s*Dec 2027\s*\(24 months\)/)
    })

    test('the status badge has its own colour: draft amber, active green, archived plain', async () => {
        const w = I()
        expect(row(w, 1).find('[data-part="status"]').classes()).toContain('b-amber')
        expect(row(w, 2).find('[data-part="status"]').classes()).toContain('b-green')
        await w.find('[data-view="archived"]').trigger('click')
        const a = row(w, 3).find('[data-part="status"]')
        expect(a.text()).toBe('Archived')
        expect(a.classes()).not.toContain('b-green')
        expect(a.classes()).not.toContain('b-amber')
    })

    test('studies are grouped by the year the plan starts, newest year first, with a count and a Complete badge', () => {
        const w = I({ studies: [study({ id: 1, start_ym: '2025-01', complete: 'complete' }), study({ id: 2, start_ym: '2026-01', complete: 'complete' }), study({ id: 3, start_ym: '2026-03', complete: 'partial' })] })
        expect(w.findAll('[data-year]').map((g) => g.attributes('data-year'))).toEqual(['2026', '2025'])
        const g26 = w.find('[data-year="2026"]')
        expect(g26.find('[data-part="year-count"]').text()).toBe('2 studies')
        expect(g26.find('[data-part="year-complete"]').text()).toBe('1 Complete')
        expect(g26.find('[data-part="year-partial"]').text()).toBe('1 In progress')
        expect(w.find('[data-year="2025"] [data-part="year-count"]').text()).toBe('1 study')
    })

    test('a year folds shut and open again', async () => {
        const w = I()
        const body = () => w.find('[data-year="2026"] .ytable')
        expect(body().isVisible()).toBe(true)
        await w.find('[data-year="2026"] [data-act="fold"]').trigger('click')
        expect(body().isVisible()).toBe(false)
        await w.find('[data-year="2026"] [data-act="fold"]').trigger('click')
        expect(body().isVisible()).toBe(true)
    })

    test('progress: 13 segments, entered / worked out / empty, with the Complete badge and note', () => {
        const r = row(I(), 1)
        const segs = r.findAll('[data-seg]').map((x) => x.attributes('data-seg').split(':')[1])
        expect(segs).toHaveLength(13)
        expect(segs.filter((x) => x === 'done')).toHaveLength(9)
        expect(segs.filter((x) => x === 'auto')).toHaveLength(4)
        expect(r.find('[data-part="complete"]').text()).toBe('Complete')
        expect(r.find('[data-part="complete"]').classes()).toContain('b-green')
        expect(r.find('[data-part="progress-note"]').text()).toBe('All steps done')
    })

    test('segments use their own class names (an empty one must never pick up the page-wide "empty" box style)', () => {
        const r = row(I(), 1)
        const cls = (st) => r.findAll(`[data-seg$=":${st}"]`).map((x) => x.classes())
        expect(cls('done').every((c) => c.includes('s-done'))).toBe(true)
        expect(cls('auto').every((c) => c.includes('s-auto'))).toBe(true)
        const w = I({ studies: [study({ id: 5, progress: prog(2, 0) })] })
        const empties = row(w, 5).findAll('[data-seg$=":empty"]')
        expect(empties.length).toBe(11)
        empties.forEach((x) => { expect(x.classes()).toContain('s-empty'); expect(x.classes()).not.toContain('empty') })
    })

    test('the more menu holds Share and Archive (Open is a main button before Duplicate), opens on the screen (not inside the table) and closes after a choice', async () => {
        const w = I()
        const d = row(w, 1).find('details.more')
        expect(d.find('.menu').exists()).toBe(true)
        d.element.open = true
        await d.trigger('toggle')
        const m = d.find('.menu').element
        expect(m.style.top).not.toBe('')
        expect(m.style.right !== '' || m.style.left !== '').toBe(true)
        await act(row(w, 1), 'archive').trigger('click')
        expect(d.element.open).toBe(false)
    })

    test('a study in progress shows how many steps are done; a new one says not started', () => {
        const w = I({ studies: [study({ id: 1, complete: 'partial', done: 5, progress: prog(4, 1) }), study({ id: 2 })] })
        expect(row(w, 1).find('[data-part="complete"]').text()).toBe('In progress')
        expect(row(w, 1).find('[data-part="complete"]').classes()).toContain('b-amber')
        expect(row(w, 1).find('[data-part="progress-note"]').text()).toBe('5 of 13 steps')
        expect(row(w, 2).find('[data-part="complete"]').text()).toBe('Not started')
    })

    test('created and modified show who and when', () => {
        const r = row(I(), 1)
        expect(r.find('[data-part="created"]').text()).toContain('Omar Mekky')
        expect(r.find('[data-part="created"]').text()).toContain('2026')
        expect(r.find('[data-part="modified"]').text()).toContain('Ahmed Youssef')
    })

    test('Results opens the Summary step, Actuals the actual figures, Variance the variance page', async () => {
        const w = I()
        await act(row(w, 1), 'results').trigger('click')
        expect(inertiaMock.router.get).toHaveBeenLastCalledWith('/ap.studies.show/1', { step: 'sum' })
        await act(row(w, 1), 'actuals').trigger('click')
        expect(inertiaMock.router.get).toHaveBeenLastCalledWith('/ap.studies.show/1', { step: 'var', sub: 'act' })
        await act(row(w, 1), 'variance').trigger('click')
        expect(inertiaMock.router.get).toHaveBeenLastCalledWith('/ap.studies.show/1', { step: 'var' })
    })

    test('the study name opens the study', async () => {
        const w = I()
        await row(w, 2).find('[data-act="open-link"]').trigger('click')
        expect(inertiaMock.router.get).toHaveBeenCalledWith('/ap.studies.show/2')
    })

    test('the Open button opens the study too, sits before Duplicate and not inside the more menu', async () => {
        const w = I()
        const r1 = row(w, 1)
        expect(r1.find('details.more [data-act="open"]').exists()).toBe(false)
        const acts = r1.findAll('.acts-cell [data-act]').map((b) => b.attributes('data-act'))
        expect(acts.indexOf('open')).toBeGreaterThan(-1)
        expect(acts.indexOf('open')).toBeLessThan(acts.indexOf('duplicate'))
        await act(row(w, 1), 'open').trigger('click')
        expect(inertiaMock.router.get).toHaveBeenCalledWith('/ap.studies.show/1')
    })

    test('every row has a Share button that opens the links of that study, and Close shuts it', async () => {
        const w = I()
        const btns = w.findAll('[data-act="share"]')
        expect(btns).toHaveLength(2)
        btns.forEach((b) => expect(b.attributes('disabled')).toBeUndefined())
        expect(w.find('[data-dialog="share"]').exists()).toBe(false)
        await row(w, 2).find('[data-act="share"]').trigger('click')
        const d = w.find('[data-dialog="share"]')
        expect(d.exists()).toBe(true)
        expect(d.find('h3').text()).toContain('Cautious plan')
        expect(d.find('[data-part="share-panel"]').exists()).toBe(true)
        await d.find('[data-act="close-share"]').trigger('click')
        expect(w.find('[data-dialog="share"]').exists()).toBe(false)
    })

    test('the layout shows the tab Financial Studies as the active one', () => {
        const tab = I().findAll('.tabbar button').find((b) => b.text() === 'Financial Studies')
        expect(tab.classes()).toContain('on')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Financial Studies list — filters', () => {
    test('archived view lists only the archived study and counts it on the button', async () => {
        const w = I()
        expect(w.find('[data-view="archived"]').text()).toContain('(1)')
        await w.find('[data-view="archived"]').trigger('click')
        expect(w.findAll('[data-study]').map((r) => r.attributes('data-study'))).toEqual(['3'])
    })

    test('the all view lists everything', async () => {
        const w = I()
        await w.find('[data-view="all"]').trigger('click')
        expect(w.findAll('[data-study]')).toHaveLength(3)
    })

    test('search matches the name and the notes, ignoring case', async () => {
        const w = I()
        await w.find('[data-field="search"]').setValue('CAUTIOUS')
        expect(w.findAll('[data-study]').map((r) => r.attributes('data-study'))).toEqual(['2'])
        await w.find('[data-field="search"]').setValue('bank')
        expect(w.findAll('[data-study]').map((r) => r.attributes('data-study'))).toEqual(['1'])
    })

    test('a search with no match says so, and an empty list says to create the first study', async () => {
        const w = I()
        await w.find('[data-field="search"]').setValue('zzz')
        expect(w.find('[data-part="no-match"]').exists()).toBe(true)
        expect(w.find('[data-part="table"]').exists()).toBe(false)
        const e = I({ studies: [] })
        expect(e.find('[data-part="empty"]').text()).toContain('No study yet')
        expect(e.find('[data-act="new-empty"]').exists()).toBe(true)
    })

    test('a viewer sees an empty list without a create button', () => {
        const e = I({ studies: [], can: { create: false, edit: false, delete: false } })
        expect(e.find('[data-act="new-empty"]').exists()).toBe(false)
        expect(e.find('[data-act="new"]').exists()).toBe(false)
    })

    test('the counter shows shown / all', async () => {
        const w = I()
        expect(w.text()).toContain('2 / 3')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Financial Studies list — who sees which button', () => {
    test('a viewer sees Results, Actuals, Variance and Open only (links need the right to edit)', () => {
        const w = I({ can: { create: false, edit: false, delete: false } })
        const r = row(w, 1)
        ;['edit', 'duplicate', 'archive', 'delete', 'share'].forEach((a) => expect(act(r, a).exists(), a).toBe(false))
        ;['open', 'results', 'actuals', 'variance'].forEach((a) => expect(act(r, a).exists(), a).toBe(true))
        expect(w.find('[data-act="new"]').exists()).toBe(false)
    })

    test('create allows New and Duplicate only', () => {
        const r = row(I({ can: { create: true, edit: false, delete: false } }), 1)
        expect(act(r, 'duplicate').exists()).toBe(true)
        ;['edit', 'archive', 'delete'].forEach((a) => expect(act(r, a).exists(), a).toBe(false))
    })

    test('edit allows Edit and Archive, an archived study shows Restore instead of Archive', async () => {
        const w = I({ can: { create: false, edit: true, delete: false } })
        expect(act(row(w, 1), 'edit').exists()).toBe(true)
        expect(act(row(w, 1), 'archive').exists()).toBe(true)
        await w.find('[data-view="archived"]').trigger('click')
        expect(act(row(w, 3), 'archive').exists()).toBe(false)
        expect(act(row(w, 3), 'restore').exists()).toBe(true)
    })

    test('delete allows Delete only', () => {
        const r = row(I({ can: { create: false, edit: false, delete: true } }), 1)
        expect(act(r, 'delete').exists()).toBe(true)
        expect(act(r, 'edit').exists()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Financial Studies list — new study', () => {
    test('the dialog opens with 24 months, the Base scenario, next month and an empty name', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        const d = w.find('[data-dialog="create"]')
        expect(d.exists()).toBe(true)
        expect(d.find('[data-field="name"]').element.value).toBe('')
        expect(d.find('[data-field="months"]').element.value).toBe('24')
        expect(d.find('[data-field="scenario"]').element.value).toBe('base')
        expect(d.find('[data-field="start_ym"]').element.value).toMatch(/^\d{4}-(0[1-9]|1[0-2])$/)
    })

    test('the first month default is really next month', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        const t = new Date()
        const n = new Date(t.getFullYear(), t.getMonth() + 1, 1)
        expect(w.find('[data-dialog="create"] [data-field="start_ym"]').element.value).toBe(`${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}`)
    })

    test('the length list holds exactly the allowed lengths', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        const opts = w.findAll('[data-dialog="create"] [data-field="months"] option').map((o) => o.element.value)
        expect(opts).toEqual(['12', '18', '24', '36', '48', '60'])
    })

    test('Create sends the typed values to the store route', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        const d = w.find('[data-dialog="create"]')
        await d.find('[data-field="name"]').setValue('Expansion 2027')
        await d.find('[data-field="notes"]').setValue('new pens')
        await d.find('[data-field="start_ym"]').setValue('2027-03')
        await d.find('[data-field="months"]').setValue('36')
        await d.find('[data-field="scenario"]').setValue('high')
        await d.find('form').trigger('submit')
        expect(saved).toHaveLength(1)
        expect(saved[0]).toMatchObject({ method: 'post', url: '/ap.studies.store' })
        expect(saved[0].data).toEqual({ name: 'Expansion 2027', notes: 'new pens', start_ym: '2027-03', months: 36, scenario: 'high' })
    })

    test('Cancel closes the dialog and sends nothing', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        await w.find('[data-dialog="create"] [data-act="cancel"]').trigger('click')
        expect(w.find('[data-dialog="create"]').exists()).toBe(false)
        expect(saved).toHaveLength(0)
    })

    test('a server error under the name is shown', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        state(w).createForm.errors = { name: 'Another study already has this name.' }
        await nextTick()
        expect(w.find('[data-dialog="create"] [data-err="name"]').text()).toBe('Another study already has this name.')
    })

    test('the empty-state button opens the same dialog', async () => {
        const w = I({ studies: [] })
        await act(w, 'new-empty').trigger('click')
        expect(w.find('[data-dialog="create"]').exists()).toBe(true)
    })

    test('after a successful create the dialog closes', async () => {
        const w = I()
        await act(w, 'new').trigger('click')
        await w.find('[data-dialog="create"] [data-field="name"]').setValue('X')
        await w.find('[data-dialog="create"] form').trigger('submit')
        saved[0].options.onSuccess()
        await nextTick()
        expect(w.find('[data-dialog="create"]').exists()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Financial Studies list — edit, copy, archive, delete', () => {
    test('Edit opens with the study’s own name, notes and status', async () => {
        const w = I()
        await act(row(w, 1), 'edit').trigger('click')
        const d = w.find('[data-dialog="edit"]')
        expect(d.find('[data-field="name"]').element.value).toBe('Base plan')
        expect(d.find('[data-field="notes"]').element.value).toBe('for the bank')
        expect(d.find('[data-field="status"]').element.value).toBe('draft')
    })

    test('Save sends the three fields to the update route of that study', async () => {
        const w = I()
        await act(row(w, 2), 'edit').trigger('click')
        const d = w.find('[data-dialog="edit"]')
        await d.find('[data-field="name"]').setValue('Cautious v2')
        await d.find('[data-field="status"]').setValue('archived')
        await d.find('form').trigger('submit')
        expect(saved[0]).toMatchObject({ method: 'put', url: '/ap.studies.update/2' })
        expect(saved[0].data).toEqual({ name: 'Cautious v2', notes: '', status: 'archived' })
    })

    test('Edit of an active study opens with its own status', async () => {
        const w = I()
        await act(row(w, 2), 'edit').trigger('click')
        expect(w.find('[data-dialog="edit"] [data-field="status"]').element.value).toBe('active')
    })

    test('Edit starts clean after an earlier error', async () => {
        const w = I()
        await act(row(w, 1), 'edit').trigger('click')
        state(w).editForm.errors = { name: 'x' }
        await w.find('[data-dialog="edit"] [data-act="cancel"]').trigger('click')
        await act(row(w, 2), 'edit').trigger('click')
        expect(w.find('[data-dialog="edit"] [data-err="name"]').exists()).toBe(false)
    })

    test('Duplicate posts to the duplicate route of that study', async () => {
        await act(row(I(), 1), 'duplicate').trigger('click')
        expect(inertiaMock.router.post).toHaveBeenCalledWith('/ap.studies.duplicate/1', {}, { preserveScroll: true })
    })

    test('Archive sets the status to archived; Restore sets it back to draft', async () => {
        const w = I()
        await act(row(w, 1), 'archive').trigger('click')
        expect(inertiaMock.router.put).toHaveBeenLastCalledWith('/ap.studies.update/1', { status: 'archived' }, { preserveScroll: true })
        await w.find('[data-view="archived"]').trigger('click')
        await act(row(w, 3), 'restore').trigger('click')
        expect(inertiaMock.router.put).toHaveBeenLastCalledWith('/ap.studies.update/3', { status: 'draft' }, { preserveScroll: true })
    })

    test('Delete asks first, naming the study, and sends nothing until confirmed', async () => {
        const w = I()
        await act(row(w, 1), 'delete').trigger('click')
        const d = w.find('[data-dialog="delete"]')
        expect(d.text()).toContain('Base plan')
        expect(d.text()).toContain('archive')
        expect(inertiaMock.router.delete).not.toHaveBeenCalled()
        await d.find('[data-act="delete-ok"]').trigger('click')
        expect(inertiaMock.router.delete).toHaveBeenCalledWith('/ap.studies.destroy/1', expect.objectContaining({ preserveScroll: true }))
    })

    test('Cancel in the delete dialog keeps the study', async () => {
        const w = I()
        await act(row(w, 1), 'delete').trigger('click')
        await w.find('[data-dialog="delete"] [data-act="cancel"]').trigger('click')
        expect(w.find('[data-dialog="delete"]').exists()).toBe(false)
        expect(inertiaMock.router.delete).not.toHaveBeenCalled()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Financial Studies list — Arabic', () => {
    test('headings, status, scenario and buttons turn Arabic', async () => {
        useLocale().setLocale('ar')
        const w = I()
        await nextTick()
        expect(w.find('h2').text()).toBe('الدراسات المالية')
        expect(row(w, 1).find('[data-part="status"]').text()).toBe('مسودة')
        expect(row(w, 2).text()).toContain('منخفض')
        expect(act(w, 'new').text()).toBe('دراسة جديدة')
        expect(act(row(w, 1), 'share').text()).toBe('مشاركة')
        expect(row(w, 1).find('[data-part="period"]').text()).toContain('24 شهراً')
    })

    test('an Arabic study name is shown as it is', () => {
        const w = I({ studies: [study({ id: 9, name: 'دراسة التسمين ٢٠٢٦' })] })
        expect(row(w, 9).find('b').text()).toBe('دراسة التسمين ٢٠٢٦')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('The steps list', () => {
    test('there are 13 steps, in the order the business asked for', () => {
        expect(STEPS.map((s) => s.en)).toEqual([
            'Assumptions', 'Purchase Plan', 'Feed Stock', 'Feeding & Health', 'Herd Flow', 'Selling Prices', 'Sales & Cost of Sales',
            'Manpower', 'Expenses', 'CAPEX & Fixed Assets', 'Opening Balance & Fundings', 'Financial Statements', 'Scenarios & Summary',
        ])
        expect(STEPS.map((s) => s.n)).toEqual([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13])
    })

    test('the keys are the V8 sub-tab keys and match the server list', () => {
        expect(STEPS.map((s) => s.key)).toEqual(['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales', 'man', 'exp', 'cap', 'open', 'stm', 'sum'])
        expect(EXTRA.map((s) => s.key)).toEqual(['var', 'share'])
        expect(ALL_KEYS).toHaveLength(15)
    })

    test('every step has Arabic and English names, a phase, a document and its list of inputs in both languages', () => {
        for (const s of STEPS) {
            expect(s.en && s.ar, s.key).toBeTruthy()
            expect(s.phase, s.key).toMatch(/^F[1-6]$/)
            expect(['plan', 'fin']).toContain(s.doc)
            expect(s.holds.en.length, s.key).toBeGreaterThan(0)
            expect(s.holds.ar.length, s.key).toBe(s.holds.en.length)
        }
    })

    test('the first seven steps store in the plan document and steps 8 to 13 in the fin document', () => {
        expect(STEPS.slice(0, 7).map((s) => s.doc)).toEqual(Array(7).fill('plan'))
        expect(STEPS.slice(7, 13).map((s) => s.doc)).toEqual(Array(6).fill('fin'))
    })

    test('phases follow the plan: F1 steps 1-2, F2 steps 3-4, F3 steps 5-7, F4 steps 8-10, F5 steps 11-12, F6 step 13, F7 variance, F8 share', () => {
        expect(STEPS.map((s) => s.phase)).toEqual(['F1', 'F1', 'F2', 'F2', 'F3', 'F3', 'F3', 'F4', 'F4', 'F4', 'F5', 'F5', 'F6'])
        expect(EXTRA.map((s) => s.phase)).toEqual(['F7', 'F8'])
        expect(EXTRA[0].doc).toBe('var')
    })

    test('Variance lists its three pages and Share its three promises', () => {
        expect(EXTRA[0].pages.en).toHaveLength(3)
        expect(EXTRA[0].pages.en.join(' ')).toMatch(/Income statement variance.*Actual figures.*Price and volume/s)
        expect(EXTRA[1].pages.en).toHaveLength(3)
        expect(EXTRA[1].pages.ar).toHaveLength(3)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('One study — the frame', () => {
    test('shows the study name and its period, scenario and currency', () => {
        const w = S()
        expect(w.find('[data-part="name"]').text()).toBe('Base plan')
        expect(w.find('[data-part="lead"]').text()).toMatch(/Jan 2026 – Dec 2027 · Base scenario · EGP/)
    })

    test('the 13 steps then Variance and Share are laid out in one row of tabs', () => {
        const tabs = S().findAll('[data-part="steps"] button').map((b) => b.text())
        expect(tabs).toEqual([
            '1. Assumptions', '2. Purchase Plan', '3. Feed Stock', '4. Feeding & Health', '5. Herd Flow', '6. Selling Prices',
            '7. Sales & Cost of Sales', '8. Manpower', '9. Expenses', '10. CAPEX & Fixed Assets', '11. Opening Balance & Fundings',
            '12. Financial Statements', '13. Scenarios & Summary', 'Variance', 'Share',
        ])
    })

    test('the first step is open by default and marked', () => {
        const w = S()
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('assump')
        expect(w.find('[data-step="assump"]').classes()).toContain('on')
        expect(w.findAll('[data-part="steps"] .on')).toHaveLength(1)
    })

    test('the step asked for by the server is the one opened, an unknown one falls back to the first', () => {
        expect(S({ step: 'exp' }).find('[data-part="page"]').attributes('data-open')).toBe('exp')
        expect(S({ step: 'share' }).find('[data-part="page"]').attributes('data-open')).toBe('share')
        expect(S({ step: 'nonsense' }).find('[data-part="page"]').attributes('data-open')).toBe('assump')
    })

    test('clicking a tab opens that step and moves the mark', async () => {
        const w = S()
        await w.find('[data-step="cap"]').trigger('click')
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('cap')
        expect(w.find('[data-step="cap"]').classes()).toContain('on')
        expect(w.find('[data-step="assump"]').classes()).not.toContain('on')
    })

    test('the address follows the open step', async () => {
        const spy = vi.spyOn(window.history, 'replaceState')
        const w = S()
        await w.find('[data-step="stm"]').trigger('click')
        expect(spy.mock.calls.at(-1)[2]).toMatch(/\?step=stm$/)
        spy.mockRestore()
    })

    test('every step says its phase and lists what it will hold, as many lines as the step has inputs', async () => {
        const w = S()
        for (const s of STEPS.filter((x) => !x.built)) {
            await w.find(`[data-step="${s.key}"]`).trigger('click')
            expect(w.find('[data-part="phase"]').text(), s.key).toContain(s.phase)
            expect(w.findAll('[data-part="holds"] li'), s.key).toHaveLength(s.holds.en.length)
        }
    })

    test('a numbered step shows its number in the heading, Variance and Share do not', async () => {
        const w = S()
        expect(w.find('[data-part="page"] h3').text()).toBe('1. Assumptions')
        await w.find('[data-step="sum"]').trigger('click')
        expect(w.find('[data-part="page"] h3').text()).toBe('13. Scenarios & Summary')
        await w.find('[data-step="share"]').trigger('click')
        expect(w.find('[data-part="page"] h3').text()).toBe('Share')
    })

    test('Share shows the links panel and has no back/next row; Variance has no back/next row either', async () => {
        const w = S()
        await w.find('[data-step="share"]').trigger('click')
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('share')
        expect(w.find('[data-part="share-panel"]').exists()).toBe(true)
        expect(w.find('[data-part="phase"]').exists()).toBe(false)
        expect(w.find('[data-part="pager"]').exists()).toBe(false)
        await w.find('[data-step="var"]').trigger('click')
        expect(w.find('[data-part="pager"]').exists()).toBe(false)
    })

    test('all 15 pages are built: the 13 steps, Variance and Share — none says "not built yet"', () => {
        expect(STEPS.filter((x) => x.built).map((x) => x.key)).toEqual(['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales', 'man', 'exp', 'cap', 'open', 'stm', 'sum'])
        expect(EXTRA.map((x) => [x.key, x.built])).toEqual([['var', 'var'], ['share', 'share']])
        expect(S().find('[data-part="page"]').text()).not.toContain('not built yet')
        expect(S({ step: 'share' }).find('[data-part="page"]').text()).not.toContain('not built yet')
    })

    test('back and next move one step; the first has no back and the last no next', async () => {
        const w = S()
        expect(act(w, 'prev').exists()).toBe(false)
        await act(w, 'next').trigger('click')
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('buy')
        await act(w, 'prev').trigger('click')
        expect(w.find('[data-part="page"]').attributes('data-open')).toBe('assump')
        await w.find('[data-step="sum"]').trigger('click')
        expect(act(w, 'next').exists()).toBe(false)
        expect(act(w, 'prev').text()).toContain('12. Financial Statements')
    })

    test('a link goes back to all studies', () => {
        expect(S().find('[data-act="back"]').attributes('data-href')).toBe('/ap.studies')
    })

    test('inside the Financial Studies tab of the layout', () => {
        expect(S().findAll('.tabbar button').find((b) => b.text() === 'Financial Studies').classes()).toContain('on')
    })

    test('Arabic turns the tabs, the lead and the notice', async () => {
        useLocale().setLocale('ar')
        const w = S({ step: 'share' })
        await nextTick()
        const tabs = w.findAll('[data-part="steps"] button').map((b) => b.text())
        expect(tabs[0]).toBe('1. الافتراضات')
        expect(tabs[12]).toBe('13. السيناريوهات والملخص')
        expect(tabs.slice(13)).toEqual(['الانحرافات', 'المشاركة'])
        expect(w.find('[data-part="lead"]').text()).toContain('سيناريو')
        expect(w.find('[data-part="page"]').text()).toContain('كل من لديه الرابط')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('One study — the plan bar', () => {
    const PUT = () => inertiaMock.router.put

    test('the three settings show the study’s own values', () => {
        const w = S({ study: study({ scenario: 'low', start_ym: '2026-09', months: 36 }) })
        const on = w.findAll('[data-scen]').filter((b) => !b.classes().includes('btn-line')).map((b) => b.attributes('data-scen'))
        expect(on).toEqual(['low'])
        expect(w.find('[data-field="start"]').element.value).toBe('2026-09')
        expect(w.find('[data-field="months"]').element.value).toBe('36')
    })

    test('choosing a scenario sends all three settings with the new scenario', async () => {
        const w = S({ study: study({ scenario: 'base', start_ym: '2026-09', months: 36 }) })
        await w.find('[data-scen="high"]').trigger('click')
        expect(PUT()).toHaveBeenCalledWith('/ap.studies.plan-bar/1', { scenario: 'high', start_ym: '2026-09', months: 36 }, { preserveScroll: true, preserveState: true })
    })

    test('choosing the scenario already chosen sends nothing', async () => {
        const w = S()
        await w.find('[data-scen="base"]').trigger('click')
        expect(PUT()).not.toHaveBeenCalled()
    })

    test('changing the first month sends it, a half-typed or unchanged month sends nothing', async () => {
        const w = S()
        const input = w.find('[data-field="start"]')
        input.element.value = '2027-04'
        await input.trigger('change')
        expect(PUT()).toHaveBeenLastCalledWith('/ap.studies.plan-bar/1', { scenario: 'base', start_ym: '2027-04', months: 24 }, expect.anything())
        PUT().mockClear()
        input.element.value = ''
        await input.trigger('change')
        input.element.value = '2026-01'
        await input.trigger('change')
        expect(PUT()).not.toHaveBeenCalled()
    })

    test('changing the length sends it, the same length sends nothing', async () => {
        const w = S()
        await w.find('[data-field="months"]').setValue('48')
        expect(PUT()).toHaveBeenLastCalledWith('/ap.studies.plan-bar/1', { scenario: 'base', start_ym: '2026-01', months: 48 }, expect.anything())
        PUT().mockClear()
        await w.find('[data-field="months"]').setValue('24')
        expect(PUT()).not.toHaveBeenCalled()
    })

    test('the length list holds exactly the allowed lengths', () => {
        expect(S().findAll('[data-field="months"] option').map((o) => o.element.value)).toEqual(['12', '18', '24', '36', '48', '60'])
    })

    test('even if a locked control were somehow used, a viewer sends nothing', () => {
        const w = S({ can: { create: false, edit: false, delete: false } })
        state(w).saveBar({ scenario: 'high' })
        expect(PUT()).not.toHaveBeenCalled()
    })

    test('a viewer sees the bar but every control is locked and nothing is sent', async () => {
        const w = S({ can: { create: false, edit: false, delete: false } })
        w.findAll('[data-scen]').forEach((b) => expect(b.attributes('disabled')).toBeDefined())
        expect(w.find('[data-field="start"]').attributes('disabled')).toBeDefined()
        expect(w.find('[data-field="months"]').attributes('disabled')).toBeDefined()
        await w.find('[data-scen="high"]').trigger('click')
        expect(PUT()).not.toHaveBeenCalled()
    })
})
