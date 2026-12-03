// ══════════════════════════════════════════════════════════════════
//  operationsPages2.test.js   (batch 3b-2)
//
//    Animals   / Index, Show, BornCreate
//    Weight    / Index
//    Feed      / Items
//    Users     / Index, CreateEdit
//    Breeding  / Index        Calvings / Index        Slaughter / Index
//
//  Every expected value is worked out by hand beside its test.
//  The server (bcmath) stays the final judge; these tests protect
//  what the user SEES and what the screen SENDS.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import axios from 'axios'
import AnimalIndex from '../../resources/js/Pages/Animals/Index.vue'
import AnimalShow from '../../resources/js/Pages/Animals/Show.vue'
import BornCreate from '../../resources/js/Pages/Animals/BornCreate.vue'
import WeightIndex from '../../resources/js/Pages/Weight/Index.vue'
import FeedItems from '../../resources/js/Pages/Feed/Items/Index.vue'
import UsersIndex from '../../resources/js/Pages/Users/Index.vue'
import UserForm from '../../resources/js/Pages/Users/CreateEdit.vue'
import Breeding from '../../resources/js/Pages/Breeding/Index.vue'
import Calvings from '../../resources/js/Pages/Calvings/Index.vue'
import Slaughter from '../../resources/js/Pages/Slaughter/Index.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn() } }))

const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })
const router = inertiaMock.router
const asUser = (permissions = [], isSuper = false) =>
    setPageProps({ auth: { user: { name: 'T', is_super_admin: isSuper, permissions } } })
const settle = async () => { for (let i = 0; i < 5; i++) { await Promise.resolve(); await nextTick() } }
const fetchReturns = (data, ok = true) => {
    const f = vi.fn(async () => ({ ok, json: async () => data }))
    vi.stubGlobal('fetch', f)
    return f
}

beforeEach(async () => {
    resetPageWorld()
    asUser([], true)
    useLocale().setLocale('en')
    await nextTick()
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 5, 15, 12, 0, 0))     // 15 June 2026
})
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals() })

// ══════════════════════════════════════════════════════════════════
//  ANIMALS — register
// ══════════════════════════════════════════════════════════════════
const cow = (id, over = {}) => ({
    id, tag: `T${id}`, sex: 'female', status: 'active', purchase_date: '2026-05-01',
    purchase_weight_kg: 300, farm: { name_en: 'North' }, lot: { name: 'Lot A' }, ...over,
})
const aIdx = (rows = [], extra = {}) => ({
    animals: { data: rows, total: rows.length }, farms: [{ id: 1 }, { id: 2 }],
    lots: [{ id: 10, farm_id: 1 }, { id: 11, farm_id: 2 }], filters: {}, ...extra,
})

describe('Animals register — grouping by purchase date', () => {
    test('newest purchase date first; animals with no date go last', () => {
        const w = open(AnimalIndex, aIdx([
            cow(1, { purchase_date: '2026-03-01' }), cow(2, { purchase_date: null }),
            cow(3, { purchase_date: '2026-05-01' }), cow(4, { purchase_date: '2026-03-01' }),
        ]))
        const g = state(w).groupedAnimals
        expect(g.map((x) => x.date)).toEqual(['2026-05-01', '2026-03-01', '__no_date__'])
        expect(g[1].animals.map((a) => a.id)).toEqual([1, 4])
    })

    test('batch summary: heads, sexes, active, farms and lots (no repeats), total entry weight', () => {
        const w = open(AnimalIndex, aIdx([
            cow(1, { sex: 'male', purchase_weight_kg: '310.4' }),
            cow(2, { sex: 'female', status: 'quarantine', purchase_weight_kg: 289.3, farm: { name_en: 'South' } }),
            cow(3, { sex: 'castrated', purchase_weight_kg: null, lot: null }),
        ]))
        expect(state(w).groupedAnimals[0].summary).toEqual({
            total: 3, males: 1, females: 1, cast: 1, active: 2,
            farms: ['North', 'South'], lots: ['Lot A'], totalWt: '600',      // 310.4 + 289.3 + 0 = 599.7 → 600
        })
    })

    test('only the newest batch starts open; the rest start folded', () => {
        const w = open(AnimalIndex, aIdx([cow(1, { purchase_date: '2026-05-01' }), cow(2, { purchase_date: '2026-03-01' })]))
        expect(state(w).collapsed).toEqual({ '2026-05-01': false, '2026-03-01': true })
    })

    test('open / fold one, open all, fold all', () => {
        const w = open(AnimalIndex, aIdx([cow(1, { purchase_date: '2026-05-01' }), cow(2, { purchase_date: '2026-03-01' })]))
        state(w).toggleGroup('2026-03-01')
        expect(state(w).collapsed['2026-03-01']).toBe(false)
        expect(state(w).allExpanded).toBe(true)
        state(w).collapseAll()
        expect(state(w).allCollapsed).toBe(true)
        state(w).expandAll()
        expect(state(w).allExpanded).toBe(true)
    })

    test('counters: active and quarantine on this page, total from the server, number of batches', () => {
        const w = open(AnimalIndex, { ...aIdx([cow(1), cow(2, { status: 'quarantine' }), cow(3, { purchase_date: '2026-01-01' })]), animals: {
            data: [cow(1), cow(2, { status: 'quarantine' }), cow(3, { purchase_date: '2026-01-01' })], total: 120 } })
        expect(state(w).stats).toEqual({ active: 2, quarantine: 1, total: 120, groups: 2 })
    })
})

describe('Animals register — filters', () => {
    test('typing waits 350 ms and sends only once', () => {
        vi.useRealTimers(); vi.useFakeTimers()
        const w = open(AnimalIndex, aIdx())
        state(w).filterForm.tag = 'A'
        state(w).applyFilters(); vi.advanceTimersByTime(200)
        state(w).filterForm.tag = 'AB'
        state(w).applyFilters(); vi.advanceTimersByTime(349)
        expect(router.get).not.toHaveBeenCalled()
        vi.advanceTimersByTime(1)
        expect(router.get).toHaveBeenCalledTimes(1)
        expect(router.get.mock.calls[0][0]).toBe('/animals.index')
        expect(router.get.mock.calls[0][1].tag).toBe('AB')
    })

    test('changing the farm clears the lot; lots offered follow the farm', async () => {
        const w = open(AnimalIndex, aIdx())
        expect(state(w).filteredLots).toHaveLength(2)
        state(w).filterForm.lot_id = 10
        state(w).filterForm.farm_id = '2'
        await nextTick()
        expect(state(w).filterForm.lot_id).toBe('')
        expect(state(w).filteredLots.map((l) => l.id)).toEqual([11])
    })

    test('clear empties everything and asks for the full list at once', () => {
        const w = open(AnimalIndex, aIdx([], { filters: { tag: 'X', status: 'active' } }))
        expect(state(w).hasActiveFilters).toBe(true)
        state(w).clearFilters()
        expect(state(w).hasActiveFilters).toBe(false)
        expect(router.get.mock.calls[0][1]).toEqual({})
    })

    test('paging visits the link, and does nothing without one', () => {
        const w = open(AnimalIndex, aIdx())
        state(w).goToPage('/animals?page=2')
        state(w).goToPage(null)
        expect(router.visit).toHaveBeenCalledTimes(1)
        expect(router.visit.mock.calls[0][0]).toBe('/animals?page=2')
    })
})

describe('Animals register — delete, words, age', () => {
    test('delete asks first, sends that animal, closes on success; cancel forgets it', () => {
        const w = open(AnimalIndex, aIdx())
        state(w).confirmDelete(cow(7))
        expect(state(w).showDeleteModal).toBe(true)
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/animals.destroy/7')
        router.delete.mock.calls[0][1].onSuccess()
        expect([state(w).showDeleteModal, state(w).deleteTarget]).toEqual([false, null])
        state(w).confirmDelete(cow(8)); state(w).cancelDelete()
        expect(state(w).deleteTarget).toBeNull()
    })

    test('buttons follow the three animal permissions', () => {
        asUser(['create animals', 'delete animals'])
        const w = open(AnimalIndex, aIdx())
        const c = state(w).can
        expect([c.create.value, c.edit.value, c.delete.value]).toEqual([true, false, true])
    })

    test('words: sex short/full, status, source — English, Arabic, unknown as is', async () => {
        const w = open(AnimalIndex, aIdx())
        expect([state(w).sexLabel('male'), state(w).sexLabelFull('castrated'), state(w).statusLabel('quarantine'), state(w).sourceLabel('born_on_farm'), state(w).sourceLabel('x')])
            .toEqual(['M', 'Castrated', 'Quarantine', 'Born', 'Purchased'])
        expect(state(w).statusLabel('mystery')).toBe('mystery')
        useLocale().setLocale('ar')
        await nextTick()
        expect([state(w).sexLabel('female'), state(w).statusLabel('sold'), state(w).sourceLabel('born_on_farm')]).toEqual(['أنثى', 'مباع', 'مولود'])
    })

    test('colours: sold blue, dead red, quarantine amber, unknown grey', () => {
        const w = open(AnimalIndex, aIdx())
        expect(state(w).statusBadgeClass('sold')).toContain('info')
        expect(state(w).statusBadgeClass('dead')).toContain('danger')
        expect(state(w).statusBadgeClass('quarantine')).toContain('amber')
        expect(state(w).statusBadgeClass('?')).toContain('neutral')
        expect(state(w).sexBadgeClass('male')).toContain('info')
    })

    test('age: months under two years, then whole years; none → dash; Arabic suffix', async () => {
        const w = open(AnimalIndex, aIdx())
        expect(state(w).ageLabel(null)).toBe('—')
        expect(state(w).ageLabel('2026-03-15')).toBe('3mo')       // 92 days ÷ 30.44 = 3.0
        expect(state(w).ageLabel('2023-06-15')).toBe('3yr')       // 1,096 days ÷ 30.44 = 36 months → 3 years
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).ageLabel('2026-03-15')).toBe('3ش')
        expect(state(w).ageLabel('2023-06-15')).toBe('3س')
    })

    test('initials, avatar colours, no-date heading', async () => {
        const w = open(AnimalIndex, aIdx())
        expect(state(w).animalInitials('ab123')).toBe('AB')
        expect(state(w).animalInitials('')).toBe('??')
        expect(state(w).avatarPalette(7)).toEqual(state(w).avatarPalette(1))      // 6 colours, wraps round
        expect(state(w).formatDate('__no_date__')).toBe('No Purchase Date')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).formatDate(null)).toBe('بدون تاريخ شراء')
    })
})

describe('Animal page', () => {
    const animal = (over = {}) => ({ id: 1, tag: 'T1', sex: 'male', status: 'active', weight_records: [{ weight_kg: 410 }, { weight_kg: 380 }], ...over })

    test('latest weight is the first record; none → nothing', () => {
        expect(state(open(AnimalShow, { animal: animal() })).latestWeight.weight_kg).toBe(410)
        expect(state(open(AnimalShow, { animal: animal({ weight_records: [] }) })).latestWeight).toBeNull()
        expect(state(open(AnimalShow, { animal: animal({ weight_records: undefined }) })).latestWeight).toBeNull()
    })

    test('numbers: up to 2 decimals, missing → dash', () => {
        const w = open(AnimalShow, { animal: animal() })
        expect(state(w).num(1234.567)).toBe('1,234.57')
        expect(state(w).num(null)).toBe('—')
        expect(state(w).num('')).toBe('—')
        expect(state(w).num(0)).toBe('0')
    })

    test('status words and colours incl. reserved', () => {
        const w = open(AnimalShow, { animal: animal() })
        expect(state(w).statusLabel('reserved')).toBe('Reserved')
        expect(state(w).statusBadge('reserved')).toBe('cv-badge-amber')
        expect(state(w).statusBadge('sold')).toBe('cv-badge-neutral')
        expect(state(w).sexLabel('female')).toBe('Female')
    })

    test('edit button needs the "edit animals" permission', () => {
        asUser([])
        expect(state(open(AnimalShow, { animal: animal() })).canEdit).toBe(false)
        asUser(['edit animals'])
        expect(state(open(AnimalShow, { animal: animal() })).canEdit).toBe(true)
    })
})

describe('Born-on-farm form', () => {
    const bp = () => ({ farms: [{ id: 1 }, { id: 2 }], lots: [{ id: 10, farm_id: 1 }, { id: 11, farm_id: 2 }], breeds: [] })

    test('always saved as born on the farm and active', () => {
        const w = open(BornCreate, bp())
        expect([state(w).form.source, state(w).form.status]).toEqual(['born_on_farm', 'active'])
    })

    test('lots follow the farm, none without a farm; a farm change clears the lot', async () => {
        const w = open(BornCreate, bp())
        expect(state(w).filteredLots).toEqual([])
        state(w).form.farm_id = 1
        await nextTick()
        state(w).form.lot_id = 10
        expect(state(w).filteredLots.map((l) => l.id)).toEqual([10])
        state(w).form.farm_id = 2
        await nextTick()
        expect(state(w).form.lot_id).toBe('')
    })

    test('saves to the animal store with file upload on', () => {
        const w = open(BornCreate, bp())
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/animals.store' })
        expect(saved[0].options.forceFormData).toBe(true)
    })

    test('the picture can be removed again', () => {
        const w = open(BornCreate, bp())
        state(w).form.photo = { name: 'x.jpg' }
        state(w).photoPreview = 'data:...'
        state(w).clearPhoto()
        expect([state(w).form.photo, state(w).photoPreview]).toEqual([null, null])
    })

    test('avatar colour depends on the tag; blank tag has the default green', () => {
        const w = open(BornCreate, bp())
        expect(state(w).avatarColor).toEqual(['#0D3D20', '#3AAA58'])
        state(w).form.tag = 'A'                 // 65 % 4 = 1 → blue
        expect(state(w).avatarColor).toEqual(['#1a3a5c', '#60A8E0'])
    })
})

// ══════════════════════════════════════════════════════════════════
//  WEIGHT
// ══════════════════════════════════════════════════════════════════
const wProps = (sessions = [], extra = {}) => ({ sessions, lots: [{ id: 5 }, { id: 6 }], filters: {}, kpis: {}, ...extra })
const sess = (over = {}) => ({ key: 'k1', lot_name: 'Lot North', session_ref: 'WS-001', recorder: 'Ali', ...over })

describe('Weight — list and filters', () => {
    test('search matches lot name, session reference or recorder, any case', () => {
        const w = open(WeightIndex, wProps([sess(), sess({ key: 'k2', lot_name: 'Lot South', session_ref: 'WS-002', recorder: 'Mona' })]))
        const hit = (q) => { state(w).searchLot = q; return state(w).displaySessions.map((s) => s.key) }
        expect(hit('')).toEqual(['k1', 'k2'])
        expect(hit('south')).toEqual(['k2'])
        expect(hit('ws-001')).toEqual(['k1'])
        expect(hit('MONA')).toEqual(['k2'])
        expect(hit('nobody')).toEqual([])
        expect(hit('   ')).toEqual(['k1', 'k2'])            // spaces only = no search
    })

    test('search sends only filled filters; clear empties all and loads the full list', () => {
        const w = open(WeightIndex, wProps([], { filters: { lot_id: 5 } }))
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ lot_id: 5, date_from: undefined, date_to: undefined })
        state(w).searchLot = 'x'
        state(w).clearFilters()
        expect([state(w).filterLot, state(w).searchLot]).toEqual(['', ''])
        expect(router.get.mock.calls[1]).toEqual(['/weights.index'])
    })

    test('a session opens and closes', () => {
        const w = open(WeightIndex, wProps())
        state(w).toggleSession('k1')
        expect(state(w).isExpanded('k1')).toBe(true)
        state(w).toggleSession('k1')
        expect(state(w).isExpanded('k1')).toBe(false)
    })

    test.each([
        [null, 'neutral'], [0, 'neutral'], [0.69, 'danger'], [0.7, 'amber'], [1.19, 'amber'], [1.2, 'green'], ['1.5', 'green'],
    ])('daily gain %s kg → %s', (adg, colour) => {
        expect(state(open(WeightIndex, wProps())).adgClass(adg)).toContain(colour)
    })

    test('numbers: 2 decimals, Arabic digits in Arabic, bad or missing → dash', async () => {
        const w = open(WeightIndex, wProps())
        expect(state(w).fmt(1234.5)).toBe('1,234.50')
        expect(state(w).fmt('abc')).toBe('—')
        expect(state(w).fmt(null)).toBe('—')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).fmt(12.5)).not.toBe('12.50')
    })

    test('sold and slaughtered animals are locked', () => {
        const w = open(WeightIndex, wProps())
        expect([state(w).isLocked({ status: 'sold' }), state(w).isLocked({ status: 'slaughtered' }), state(w).isLocked({ status: 'active' }), state(w).isLocked(null)])
            .toEqual([true, true, false, false])
    })

    test('permissions', () => {
        asUser(['create weight'])
        const w = open(WeightIndex, wProps())
        expect([state(w).canCreate, state(w).canEdit, state(w).canDelete]).toEqual([true, false, false])
    })
})

describe('Weight — one animal', () => {
    test('choosing a lot loads that lot’s animals and clears the animal', async () => {
        axios.get.mockResolvedValue({ data: { animals: [{ id: 1, tag: 'A' }, { id: 2, tag: 'B' }] } })
        const w = open(WeightIndex, wProps())
        state(w).formA.animal_id = 9
        state(w).formA.lot_id = 5
        await settle()
        expect(axios.get.mock.calls[0][0]).toBe('/weights.lot-animals/5')
        expect(state(w).panelAAnimals.map((a) => a.tag)).toEqual(['A', 'B'])
        expect(state(w).formA.animal_id).toBe('')
    })

    test('an older, slower answer never overwrites a newer one', async () => {
        let first; axios.get.mockReturnValueOnce(new Promise((r) => { first = r }))
        axios.get.mockResolvedValueOnce({ data: { animals: [{ id: 2, tag: 'NEW' }] } })
        const w = open(WeightIndex, wProps())
        state(w).formA.lot_id = 5; await nextTick()
        state(w).formA.lot_id = 6; await settle()
        first({ data: { animals: [{ id: 1, tag: 'OLD' }] } }); await settle()
        expect(state(w).panelAAnimals.map((a) => a.tag)).toEqual(['NEW'])
    })

    test('a failed load leaves an empty list; clearing the lot empties it', async () => {
        axios.get.mockRejectedValue(new Error('x'))
        const w = open(WeightIndex, wProps())
        state(w).formA.lot_id = 5; await settle()
        expect(state(w).panelAAnimals).toEqual([])
        state(w).formA.lot_id = ''; await settle()
        expect(axios.get).toHaveBeenCalledTimes(1)
    })

    test('opening the panel starts clean, dated today; saving posts and closes', () => {
        const w = open(WeightIndex, wProps())
        state(w).formA.weight_kg = 400
        state(w).openPanelA()
        expect([state(w).formA.weight_kg, state(w).formA.date, state(w).panelA]).toEqual(['', '2026-06-15', true])
        state(w).submitA()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/weights.store' })
        saved[0].options.onSuccess()
        expect(state(w).panelA).toBe(false)
    })
})

describe('Weight — whole lot at once', () => {
    const loadLot = async (w) => {
        axios.get.mockResolvedValue({ data: { animals: [{ id: 1, tag: 'A', breed: 'Holstein' }, { id: 2, tag: 'B' }, { id: 3, tag: 'C' }] } })
        state(w).batchLotId = 5
        await settle()
    }

    test('one empty reading row per animal', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        expect(state(w).batchReadings).toEqual([
            { animal_id: 1, tag: 'A', breed: 'Holstein', weight_kg: '' },
            { animal_id: 2, tag: 'B', breed: '', weight_kg: '' },
            { animal_id: 3, tag: 'C', breed: '', weight_kg: '' },
        ])
    })

    test('choosing a second lot quickly: the older, slower answer is thrown away', async () => {
        let first; axios.get.mockReturnValueOnce(new Promise((r) => { first = r }))
        axios.get.mockResolvedValueOnce({ data: { animals: [{ id: 2, tag: 'NEW' }] } })
        const w = open(WeightIndex, wProps())
        state(w).batchLotId = 5; await nextTick()
        state(w).batchLotId = 6; await settle()
        first({ data: { animals: [{ id: 1, tag: 'OLD' }] } }); await settle()
        expect(state(w).batchReadings.map((r) => r.tag)).toEqual(['NEW'])
    })

    test('nothing typed → refused with a message, nothing sent', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        await state(w).submitBatch()
        expect(state(w).batchErrors.readings).toBe('Enter weight for at least one animal')
        expect(router.post).not.toHaveBeenCalled()
    })

    test('the refusal is Arabic in Arabic', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        useLocale().setLocale('ar'); await nextTick()
        await state(w).submitBatch()
        expect(state(w).batchErrors.readings).not.toContain('Enter')
    })

    test('only animals with a weight are sent', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        state(w).batchReadings[0].weight_kg = 420
        state(w).batchReadings[2].weight_kg = '395.5'
        state(w).batchSession = 'WS-9'
        await state(w).submitBatch()
        const [url, body] = router.post.mock.calls[0]
        expect(url).toBe('/weights.batch')
        expect(body.readings).toEqual([{ animal_id: 1, weight_kg: 420 }, { animal_id: 3, weight_kg: '395.5' }])
        expect(body).toMatchObject({ lot_id: 5, date: '2026-06-15', session_ref: 'WS-9' })
        expect(state(w).batchLoading).toBe(true)
    })

    test('a second click while saving is ignored', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        state(w).batchReadings[0].weight_kg = 420
        await state(w).submitBatch()
        await state(w).submitBatch()
        expect(router.post).toHaveBeenCalledTimes(1)
    })

    test('success closes; errors are kept and shown once each; finishing frees the button', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        state(w).batchReadings[0].weight_kg = 420
        await state(w).submitBatch()
        const o = router.post.mock.calls[0][2]
        o.onError({ 'readings.0.weight_kg': 'Too heavy', 'readings.1.weight_kg': 'Too heavy', date: 'Bad date' })
        expect(state(w).batchErrorList).toEqual(['Too heavy', 'Bad date'])
        o.onSuccess(); o.onFinish()
        expect([state(w).panelB, state(w).batchLoading]).toEqual([false, false])
    })

    test('opening the panel again wipes the last session', async () => {
        const w = open(WeightIndex, wProps())
        await loadLot(w)
        state(w).batchSession = 'old'
        state(w).openPanelB()
        expect([state(w).batchLotId, state(w).batchSession, state(w).batchReadings, state(w).batchDate]).toEqual(['', '', [], '2026-06-15'])
    })
})

describe('Weight — correct and delete a record', () => {
    test('editing fills the form from the record (missing text → blank) and patches that record', () => {
        const w = open(WeightIndex, wProps())
        state(w).openEdit({ id: 8, date: '2026-06-01', weight_kg: 400, scale_reference: null, notes: 'ok' })
        expect(state(w).formC).toMatchObject({ date: '2026-06-01', weight_kg: 400, scale_reference: '', session_ref: '', notes: 'ok' })
        state(w).submitEdit()
        expect(saved[0]).toMatchObject({ method: 'patch', url: '/weights.update/8' })
        saved[0].options.onSuccess()
        expect(state(w).panelC).toBe(false)
    })

    test('delete asks first, sends that record, closes on success', () => {
        const w = open(WeightIndex, wProps())
        state(w).confirmDelete({ id: 3 })
        expect(state(w).deleteModal).toBe(true)
        state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/weights.destroy/3')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteModal).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
//  FEED ITEMS
// ══════════════════════════════════════════════════════════════════
const fProps = (items = [], extra = {}) => ({ items, suppliers: [], filters: {}, ...extra })

describe('Feed items', () => {
    test('search finds the name in either language', () => {
        const w = open(FeedItems, fProps([{ id: 1, name_en: 'Corn', name_ar: 'ذرة' }, { id: 2, name_en: 'Clover', name_ar: 'برسيم' }, { id: 3 }]))
        const hit = (q) => { state(w).search = q; return state(w).filteredItems.map((i) => i.id) }
        expect(hit('cor')).toEqual([1])
        expect(hit('برس')).toEqual([2])
        expect(hit('')).toEqual([1, 2, 3])
        expect(hit('zzz')).toEqual([])
    })

    test('the type filter asks the server, leaving it out when empty', () => {
        const w = open(FeedItems, fProps([], { filters: { type: 'mineral' } }))
        state(w).applyTypeFilter()
        expect(router.get.mock.calls[0][1]).toEqual({ type: 'mineral' })
        state(w).typeFilter = ''
        state(w).applyTypeFilter()
        expect(router.get.mock.calls[1][1]).toEqual({ type: undefined })
    })

    test('a new item starts as roughage in kg', () => {
        const w = open(FeedItems, fProps())
        state(w).openCreate()
        expect([state(w).form.type, state(w).form.unit, state(w).panelOpen, state(w).isEditMode]).toEqual(['roughage', 'kg', true, false])
    })

    test('quick-pick units follow the type, and changing type fixes an unsuitable unit', async () => {
        const w = open(FeedItems, fProps())
        expect(state(w).unitPresets).toEqual(['kg', 'ton', 'bale', 'bundle'])
        state(w).form.unit = 'bale'
        state(w).form.type = 'concentrate'
        await nextTick()
        expect([state(w).unitPresets, state(w).form.unit]).toEqual([['kg', 'ton', 'bag'], 'kg'])       // bale not sold as concentrate
        state(w).form.unit = 'bag'
        state(w).form.type = 'mineral'
        await nextTick()
        expect(state(w).form.unit).toBe('bag')                                                          // bag fits mineral: kept
        state(w).form.type = 'supplement'; state(w).form.unit = 'bag'
        await nextTick()
        expect(state(w).form.unit).toBe('kg')
    })

    test('editing loads the item (blanks for missing) and saves with PUT to that item', () => {
        const w = open(FeedItems, fProps())
        state(w).openEdit({ id: 4, name_en: 'Corn', name_ar: 'ذرة', type: 'concentrate', unit: 'bag', unit_cost: 12.5, cp_pct: 9 })
        expect(state(w).form).toMatchObject({ name_en: 'Corn', name_ar: 'ذرة', type: 'concentrate', unit_cost: 12.5, cp_pct: 9, tdn_pct: '', notes: '', supplier_id: '' })
        expect(state(w).isEditMode).toBe(true)
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/feed.items.update/4' })
        saved[0].options.onSuccess()
        expect([state(w).panelOpen, state(w).editTarget]).toEqual([false, null])
    })

    test('a new item saves with POST; both language names are always sent', () => {
        const w = open(FeedItems, fProps())
        state(w).openCreate()
        Object.assign(state(w).form, { name_en: 'Corn', name_ar: 'ذرة' })
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/feed.items.store' })
        expect(saved[0].data).toMatchObject({ name_en: 'Corn', name_ar: 'ذرة' })
    })

    test('removing asks first; success closes and forgets', () => {
        const w = open(FeedItems, fProps())
        state(w).confirmDeactivate({ id: 6 })
        state(w).doDeactivate()
        expect(router.delete.mock.calls[0][0]).toBe('/feed.items.destroy/6')
        router.delete.mock.calls[0][1].onSuccess()
        expect([state(w).deactivateModal, state(w).deactivateTarget]).toEqual([false, null])
    })

    test('numbers: nutrients one decimal (empty → nothing), cost two decimals, no cost → dash', () => {
        const w = open(FeedItems, fProps())
        expect(state(w).fmt(17.25, '%')).toBe('17.3%')       // toFixed(1)
        expect(state(w).fmt('', '%')).toBeNull()
        expect(state(w).fmt(null)).toBeNull()
        expect(state(w).fmtCost(1234)).toBe('1,234.00')
        expect(state(w).fmtCost(null)).toBe('—')
    })

    test('type names follow the language', async () => {
        const w = open(FeedItems, fProps())
        expect(state(w).typeConfig.mineral.label).toBe('Mineral')
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).typeConfig.mineral.label).toBe('معادن')
        expect(state(w).typeOptions).toHaveLength(5)
    })

    test('permissions use the "feed" module', () => {
        asUser(['edit feed'])
        expect(state(open(FeedItems, fProps())).can).toEqual({ create: false, edit: true, delete: false })
    })
})

// ══════════════════════════════════════════════════════════════════
//  USERS
// ══════════════════════════════════════════════════════════════════
const uIdx = (extra = {}) => ({ users: [], companies: [], filters: {}, myCompanyId: 1, quota: null, ...extra })

describe('Users list', () => {
    test('typing in search waits 350 ms; only one request goes out', async () => {
        vi.useRealTimers(); vi.useFakeTimers()
        const w = open(UsersIndex, uIdx())
        state(w).search = 'a'; await nextTick()
        vi.advanceTimersByTime(200)
        state(w).search = 'ab'; await nextTick()
        vi.advanceTimersByTime(349)
        expect(router.get).not.toHaveBeenCalled()
        vi.advanceTimersByTime(1)
        expect(router.get).toHaveBeenCalledTimes(1)
        expect(router.get.mock.calls[0][1].search).toBe('ab')
    })

    test('empty filters are left out; reset clears and searches', () => {
        const w = open(UsersIndex, uIdx({ filters: { role: 'Accountant' } }))
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ search: undefined, role: 'Accountant', status: undefined, company_id: undefined })
        expect(state(w).hasFilters).toBeTruthy()
        state(w).resetFilters()
        expect(state(w).hasFilters).toBeFalsy()
        expect(router.get).toHaveBeenCalledTimes(2)
    })

    test('delete asks first, then deletes that user and forgets them whatever happens', () => {
        const w = open(UsersIndex, uIdx())
        state(w).executeDelete()
        expect(router.delete).not.toHaveBeenCalled()                 // nobody chosen
        state(w).confirmDelete({ id: 4 })
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/users.destroy/4')
        router.delete.mock.calls[0][1].onFinish()
        expect(state(w).deleteTarget).toBeNull()
        state(w).confirmDelete({ id: 5 }); state(w).cancelDelete()
        expect(state(w).deleteTarget).toBeNull()
    })

    test('activate / deactivate patches that user and keeps the scroll place', () => {
        const w = open(UsersIndex, uIdx())
        state(w).toggleActive({ id: 9 })
        expect(router.patch.mock.calls[0][0]).toBe('/users.toggle-active/9')
        expect(router.patch.mock.calls[0][2]).toEqual({ preserveScroll: true })
    })

    test.each([[3, 10, 30], [12, 10, 100], [1, 3, 33], [0, 5, 0]])('seats used %s of %s → %s%%', (used, max, pct) => {
        expect(state(open(UsersIndex, uIdx({ quota: { used, max, remaining: max - used } }))).quotaPct).toBe(pct)
    })

    test('no limit on the plan → no bar and never "at limit"', () => {
        const w = open(UsersIndex, uIdx())
        expect(state(w).quotaPct).toBeNull()
        expect(state(w).quotaAtLimit).toBeFalsy()
        expect(state(open(UsersIndex, uIdx({ quota: { used: 1, max: null, remaining: null } }))).quotaAtLimit).toBeFalsy()
    })

    test('at limit when no seats remain', () => {
        expect(state(open(UsersIndex, uIdx({ quota: { used: 10, max: 10, remaining: 0 } }))).quotaAtLimit).toBeTruthy()
        expect(state(open(UsersIndex, uIdx({ quota: { used: 9, max: 10, remaining: 1 } }))).quotaAtLimit).toBeFalsy()
    })

    test('role names and colours; a custom role is shown as typed; initials', () => {
        const w = open(UsersIndex, uIdx())
        expect(state(w).roleInfo('Accountant')).toMatchObject({ labelAr: 'محاسب', type: 'blue' })
        expect(state(w).roleInfo('Auditor')).toEqual({ label: 'Auditor', type: 'muted' })
        expect(state(w).roleInfo(null)).toEqual({ label: 'Custom', type: 'muted' })
        expect(state(w).initials({ name_en: 'ahmed ali hassan' })).toBe('AA')
        expect(state(w).initials({ name: 'sara' })).toBe('S')
        expect(state(w).initials({})).toBe('?')
    })
})

const matrix = [
    { module: 'animals', view: true, create: true, edit: false, delete: false },
    { module: 'lots', view: true, create: false, edit: false, delete: false },
]
const uForm = (extra = {}) => ({ mode: 'create', farms: [], companies: [], myCompanyId: 1, permissionMatrix: matrix,
    templates: { Viewer: ['view animals', 'view lots', 'view ghosts'] }, ...extra })

describe('User form — permission matrix', () => {
    test('starts from the saved matrix; the list sent is only the ticked ones', () => {
        const w = open(UserForm, uForm())
        expect(state(w).permissionsArray).toEqual(['view animals', 'create animals', 'view lots'])
        expect(state(w).checkedCount).toBe(3)
    })

    test('a template replaces all ticks with its own (names not in the grid are ignored)', async () => {
        const w = open(UserForm, uForm())
        state(w).selectedTemplate = 'Viewer'
        await nextTick()
        expect(state(w).permissionsArray).toEqual(['view animals', 'view lots'])
        expect(state(w).perms['view ghosts']).toBeUndefined()
    })

    test('an unknown template changes nothing', () => {
        const w = open(UserForm, uForm())
        state(w).loadTemplate('Nope'); state(w).loadTemplate('')
        expect(state(w).checkedCount).toBe(3)
    })

    test('clear all / tick all also reset the template box', () => {
        const w = open(UserForm, uForm())
        state(w).selectedTemplate = 'x'
        state(w).checkAll()
        expect([state(w).checkedCount, state(w).selectedTemplate]).toEqual([8, ''])
        state(w).clearAll()
        expect(state(w).checkedCount).toBe(0)
    })

    test('a whole row: ticks all four when any is missing, unticks when all are on', () => {
        const w = open(UserForm, uForm())
        expect(state(w).isRowAllChecked('animals')).toBe(false)
        state(w).toggleRow('animals')
        expect(state(w).isRowAllChecked('animals')).toBe(true)
        state(w).toggleRow('animals')
        expect(['view', 'create', 'edit', 'delete'].some((a) => state(w).perms[`${a} animals`])).toBe(false)
    })

    test('a whole group follows the same rule', () => {
        const w = open(UserForm, uForm())
        state(w).toggleGroup(['animals', 'lots'])
        expect(state(w).isGroupAllChecked(['animals', 'lots'])).toBe(true)
        state(w).toggleGroup(['animals', 'lots'])
        expect(state(w).checkedCount).toBe(0)
    })

    test('one tick switches on and off', () => {
        const w = open(UserForm, uForm())
        state(w).togglePerm('delete', 'animals')
        expect(state(w).perms['delete animals']).toBe(true)
        state(w).togglePerm('delete', 'animals')
        expect(state(w).perms['delete animals']).toBe(false)
    })

    test('every module the grid shows has a name in both languages', () => {
        const w = open(UserForm, uForm())
        const grouped = state(w).moduleGroups.flatMap((g) => g.modules)
        for (const m of grouped) expect(state(w).moduleLabels[m], m).toBeTruthy()
        expect(grouped).toContain('analysis')
    })
})

describe('User form — saving', () => {
    test('create posts the user with files allowed and the ticked permissions', () => {
        const w = open(UserForm, uForm())
        Object.assign(state(w).form, { name_en: 'Sara', email: 's@x.com' })
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/users.store' })
        expect(saved[0].options.forceFormData).toBe(true)
        expect(saved[0].data.permissions).toEqual(['view animals', 'create animals', 'view lots'])
        expect(saved[0].data.company_id).toBe(1)
    })

    test('edit posts to the user with _method PUT (so the picture can upload)', () => {
        const w = open(UserForm, uForm({ mode: 'edit', user: { id: 7, name_en: 'Sara', company_id: 2 } }))
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/users.update/7' })
        expect(saved[0].data._method).toBe('PUT')
        expect(saved[0].data.company_id).toBe(2)
    })

    test('a company with no free seats cannot add a user (normal users only)', () => {
        asUser([], false)
        const w = open(UserForm, uForm({ quota: { used: 5, max: 5, remaining: 0 } }))
        expect(state(w).quotaFull).toBeTruthy()
        state(w).submit()
        expect(saved).toHaveLength(0)
    })

    test('super admin ignores the limit; editing is never blocked by it; free seats allowed', () => {
        const q = { used: 5, max: 5, remaining: 0 }
        expect(state(open(UserForm, uForm({ quota: q }))).quotaFull).toBeFalsy()          // super admin
        asUser([], false)
        expect(state(open(UserForm, uForm({ quota: q, mode: 'edit', user: { id: 1 } }))).quotaFull).toBe(false)
        expect(state(open(UserForm, uForm({ quota: { used: 4, max: 5, remaining: 1 } }))).quotaFull).toBeFalsy()
    })

    test('farms switch on and off', () => {
        const w = open(UserForm, uForm())
        state(w).toggleFarm(3); state(w).toggleFarm(4)
        expect(state(w).form.farm_ids).toEqual([3, 4])
        state(w).toggleFarm(3)
        expect(state(w).form.farm_ids).toEqual([4])
    })

    test.each([
        ['', null], ['abc', 'Weak'], ['abcdefgh', 'Weak'], ['Abcdefgh', 'Fair'], ['abcdefgh1234', 'Good'], ['Abcdefg1', 'Good'], ['Abcdefg1!', 'Strong'],
    ])('password "%s" → %s', (pw, label) => {
        const w = open(UserForm, uForm())
        state(w).form.password = pw
        expect(state(w).pwStrength?.label ?? null).toBe(label)
    })

    test('strength bar widths 25 / 50 / 75 / 100', () => {
        const w = open(UserForm, uForm())
        const width = (p) => { state(w).form.password = p; return state(w).pwStrength.width }
        expect([width('a'), width('Abcdefgh'), width('Abcdefg1'), width('Abcdefg1!')]).toEqual(['25%', '50%', '75%', '100%'])
    })

    test('initials follow the English name; roles have colours', () => {
        const w = open(UserForm, uForm())
        expect(state(w).displayInitials).toBe('?')
        state(w).form.name_en = 'sara el sayed'
        expect(state(w).displayInitials).toBe('SE')
        expect(state(w).roleColour('Accountant')).toBe('blue')
        expect(state(w).roleColour('Custom')).toBe('muted')
        expect(state(w).roleOptions).toHaveLength(6)
    })

    test('the picture can be picked and removed', () => {
        vi.stubGlobal('URL', { createObjectURL: () => 'blob:abc' })
        const w = open(UserForm, uForm())
        state(w).onAvatarChange({ target: { files: [{ name: 'a.png' }] } })
        expect([state(w).form.avatar.name, state(w).avatarPreview]).toEqual(['a.png', 'blob:abc'])
        state(w).onAvatarChange({ target: { files: [] } })
        expect(state(w).form.avatar).not.toBeNull()                 // no file picked → unchanged
        state(w).clearAvatar()
        expect([state(w).form.avatar, state(w).avatarPreview]).toEqual([null, null])
    })
})

// ══════════════════════════════════════════════════════════════════
//  BREEDING
// ══════════════════════════════════════════════════════════════════
const brec = (over = {}) => ({ id: 1, farm_id: 1, dam_id: 2, sire_id: 3, pregnancy_status: 'confirmed', expected_calving_date: '2026-06-25', ...over })
const bProps = (rows = [], extra = {}) => ({ records: { data: rows, meta: { total: rows.length } }, farms: [{ id: 1, name_en: 'North' }], filters: {}, ...extra })

describe('Breeding — due dates and counters', () => {
    test('expected calving = breeding date + 283 days', () => {
        const w = open(Breeding, bProps())
        expect(state(w).expectedCalving('2026-01-01')).toBe('2026-10-11')       // day 1 + 283 = day 284
        expect(state(w).expectedCalving('2028-01-01')).toBe('2028-10-10')       // leap year: one day earlier
        expect(state(w).expectedCalving('2026-12-31T00:00:00Z')).toBe('2027-10-10')
        expect(state(w).expectedCalving('')).toBe('—')
        expect(state(w).expectedCalving('garbage')).toBe('—')
    })

    test('days to go: overdue, today, in N days, far away = nothing', async () => {
        const w = open(Breeding, bProps())
        const c = state(w).countdownLabel
        expect(c('2026-06-10')).toBe('5d overdue')
        expect(c('2026-06-15')).toBe('Today')
        expect(c('2026-06-20')).toBe('in 5d')
        expect(c('2026-07-15')).toBe('in 30d')
        expect(c('2026-07-16')).toBeNull()
        expect(c(null)).toBeNull()
        useLocale().setLocale('ar'); await nextTick()
        expect(c('2026-06-15')).toBe('اليوم')
    })

    test('colour: late red, within a week amber, within a month blue, later none', () => {
        const w = open(Breeding, bProps())
        const k = state(w).countdownColor
        expect([k('2026-06-14'), k('2026-06-15'), k('2026-06-22'), k('2026-06-23'), k('2026-07-15'), k('2026-07-16'), k(null)])
            .toEqual(['danger', 'warning', 'warning', 'info', 'info', '', ''])
    })

    test('due-soon counts only CONFIRMED pregnancies due within 0–30 days', () => {
        const w = open(Breeding, bProps([
            brec({ id: 1, expected_calving_date: '2026-06-15' }),                      // today: counts
            brec({ id: 2, expected_calving_date: '2026-07-15' }),                      // 30 days: counts
            brec({ id: 3, expected_calving_date: '2026-07-16' }),                      // 31: no
            brec({ id: 4, expected_calving_date: '2026-06-14' }),                      // overdue: no
            brec({ id: 5, pregnancy_status: 'open' }),                                 // not confirmed: no
            brec({ id: 6, expected_calving_date: null }),                              // unknown: no
        ]))
        expect(state(w).dueSoonCount).toBe(2)
        expect(state(w).confirmedCount).toBe(5)
        expect(state(w).totalRecords).toBe(6)
    })

    test('total prefers the server number', () => {
        expect(state(open(Breeding, { ...bProps([brec()]), records: { data: [brec()], meta: { total: 40 } } })).totalRecords).toBe(40)
    })

    test('words and colours: status, method', async () => {
        const w = open(Breeding, bProps())
        expect([state(w).statusLabel('calved'), state(w).statusColor('lost'), state(w).statusColor('?'), state(w).methodLabel('ai'), state(w).methodLabel('x')])
            .toEqual(['Calved', 'danger', 'muted', 'Artificial', 'x'])
        useLocale().setLocale('ar'); await nextTick()
        expect([state(w).statusLabel('confirmed'), state(w).methodLabel('natural')]).toEqual(['مؤكد', 'طبيعي'])
    })

    test('farm name; unknown farm → dash', () => {
        const w = open(Breeding, bProps())
        expect(state(w).farmName(1)).toBe('North')
        expect(state(w).farmName(9)).toBe('—')
    })
})

describe('Breeding — filters and form', () => {
    test('each filter change searches at once; empty ones are left out', async () => {
        const w = open(Breeding, bProps())
        state(w).filterStatus = 'confirmed'
        await nextTick()
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: undefined, pregnancy_status: 'confirmed', calving_due_soon: undefined })
        state(w).filterDueSoon = true
        await nextTick()
        expect(router.get.mock.calls[1][1].calving_due_soon).toBe(true)
    })

    test('choosing a farm loads ACTIVE animals of that farm: dams = females, sires = males', async () => {
        const f = fetchReturns([{ id: 1, sex: 'female' }, { id: 2, sex: 'male' }, { id: 3, sex: 'female' }])
        const w = open(Breeding, bProps())
        state(w).openCreate()
        state(w).form.dam_id = 9
        state(w).form.farm_id = 1
        await settle()
        expect(f).toHaveBeenCalledWith('/api/lots-animals?farm_id=1&status=active')
        expect(state(w).damOptions.map((a) => a.id)).toEqual([1, 3])
        expect(state(w).sireOptions.map((a) => a.id)).toEqual([2])
        expect(state(w).form.dam_id).toBe('')
    })

    test('clearing the farm empties both lists; a failed load too', async () => {
        const w = open(Breeding, bProps())
        fetchReturns([{ id: 1, sex: 'female' }])
        state(w).form.farm_id = 1; await settle()
        state(w).form.farm_id = ''; await settle()
        expect([state(w).damOptions, state(w).sireOptions]).toEqual([[], []])
        vi.stubGlobal('fetch', vi.fn(async () => { throw new Error('x') }))
        state(w).form.farm_id = 1; await settle()
        expect(state(w).damOptions).toEqual([])
    })

    test('an older, slower answer never overwrites a newer one', async () => {
        let first
        const f = vi.fn()
            .mockReturnValueOnce(new Promise((r) => { first = r }))     // farm 1 dam list (slow)
            .mockReturnValueOnce(new Promise(() => {}))                 // farm 1 sire list (never)
            .mockResolvedValueOnce({ json: async () => [{ id: 20, sex: 'female' }] })   // farm 2 dams
            .mockResolvedValueOnce({ json: async () => [] })
        vi.stubGlobal('fetch', f)
        const w = open(Breeding, bProps())
        state(w).form.farm_id = 1; await nextTick()
        state(w).form.farm_id = 2; await settle()
        first({ json: async () => [{ id: 10, sex: 'female' }] }); await settle()
        expect(state(w).damOptions.map((a) => a.id)).toEqual([20])
    })

    test('editing fills the form, keeps the saved animals, and does not wipe them', async () => {
        fetchReturns([{ id: 2, sex: 'female' }, { id: 3, sex: 'male' }])
        const w = open(Breeding, bProps())
        state(w).openEdit(brec({ breeding_date: '2025-09-01', notes: null }))
        await settle()
        expect(state(w).form).toMatchObject({ farm_id: 1, dam_id: 2, sire_id: 3, breeding_date: '2025-09-01', notes: '' })
        expect([state(w).panelMode, state(w).panelOpen]).toEqual(['edit', true])
        expect(state(w).damOptions.map((a) => a.id)).toEqual([2])
    })

    test('a new record starts open (natural, not yet confirmed) and saves with POST', () => {
        const w = open(Breeding, bProps())
        state(w).openCreate()
        expect([state(w).form.method, state(w).form.pregnancy_status]).toEqual(['natural', 'open'])
        state(w).submitForm()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/breeding.store' })
        saved[0].options.onSuccess()
        expect(state(w).panelOpen).toBe(false)
    })

    test('an edited record saves with PUT to that record', async () => {
        fetchReturns([])
        const w = open(Breeding, bProps())
        state(w).openEdit(brec({ id: 12 }))
        state(w).submitForm()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/breeding.update/12' })
    })

    test('delete asks first; success closes and forgets', () => {
        const w = open(Breeding, bProps())
        state(w).confirmDelete({ id: 4 })
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/breeding.destroy/4')
        router.delete.mock.calls[0][1].onSuccess()
        expect([state(w).deleteModal, state(w).deleteTarget]).toEqual([false, null])
    })

    test('permissions', () => {
        asUser(['create breeding'])
        const w = open(Breeding, bProps())
        expect([state(w).canCreate, state(w).canEdit, state(w).canDelete]).toEqual([true, false, false])
    })
})

// ══════════════════════════════════════════════════════════════════
//  CALVINGS
// ══════════════════════════════════════════════════════════════════
const cProps = (rows = [], extra = {}) => ({ records: { data: rows, meta: { total: rows.length } }, farms: [{ id: 1, name_en: 'North' }], filters: {}, ...extra })

describe('Calvings', () => {
    test('counters by calf condition', () => {
        const w = open(Calvings, cProps([{ condition: 'healthy' }, { condition: 'healthy' }, { condition: 'weak' }, { condition: 'stillborn' }]))
        expect([state(w).totalRecords, state(w).healthyCount, state(w).weakCount, state(w).stillbornCount]).toEqual([4, 2, 1, 1])
    })

    test('words and colours; unknown shows as is', async () => {
        const w = open(Calvings, cProps())
        expect([state(w).conditionLabel('weak'), state(w).conditionColor('stillborn'), state(w).conditionColor('?'), state(w).conditionLabel('?')])
            .toEqual(['Weak', 'danger', 'muted', '?'])
        expect([state(w).sexLabel('male'), state(w).sexLabel(null), state(w).sexColor('female'), state(w).sexColor('castrated')])
            .toEqual(['Male', '—', 'success', 'muted'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).conditionLabel('healthy')).toBe('سليم')
    })

    test('birth difficulty 1–5 with words; none → dash', async () => {
        const w = open(Calvings, cProps())
        expect([1, 2, 3, 4, 5].map(state(w).difficultyLabel)).toEqual(['Easy', 'Minor assist', 'Needed help', 'Major help', 'Extreme'])
        expect([state(w).difficultyLabel(0), state(w).difficultyLabel(null)]).toEqual(['—', '—'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).difficultyLabel(1)).toBe('سهلة')
    })

    test('each filter change searches at once', async () => {
        const w = open(Calvings, cProps())
        state(w).filterCondition = 'weak'; await nextTick()
        state(w).filterDateFrom = '2026-01-01'; await nextTick()
        expect(router.get.mock.calls[1][1]).toEqual({ farm_id: undefined, condition: 'weak', date_from: '2026-01-01', date_to: undefined })
    })

    test('choosing a farm: dams are the females, the calf may be any active animal; the old picks clear', async () => {
        const f = fetchReturns([{ id: 1, sex: 'female' }, { id: 2, sex: 'male' }, { id: 3, sex: 'female' }])
        const w = open(Calvings, cProps())
        state(w).openCreate()
        state(w).form.dam_id = 9; state(w).form.calf_id = 8
        state(w).form.farm_id = 1
        await settle()
        expect(f).toHaveBeenCalledWith('/api/lots-animals?farm_id=1&status=active')
        expect(state(w).damOptions.map((a) => a.id)).toEqual([1, 3])
        expect(state(w).calfOptions.map((a) => a.id)).toEqual([1, 2, 3])
        expect([state(w).form.dam_id, state(w).form.calf_id]).toEqual(['', ''])
    })

    test('newest answer wins; failure and no farm give empty lists', async () => {
        let first
        const f = vi.fn()
            .mockReturnValueOnce(new Promise((r) => { first = r }))
            .mockResolvedValueOnce({ json: async () => [{ id: 20, sex: 'female' }] })
        vi.stubGlobal('fetch', f)
        const w = open(Calvings, cProps())
        state(w).form.farm_id = 1; await nextTick()
        state(w).form.farm_id = 2; await settle()
        first({ json: async () => [{ id: 10, sex: 'female' }] }); await settle()
        expect(state(w).damOptions.map((a) => a.id)).toEqual([20])
        state(w).form.farm_id = ''; await settle()
        expect([state(w).damOptions, state(w).calfOptions]).toEqual([[], []])
        vi.stubGlobal('fetch', vi.fn(async () => { throw new Error('x') }))
        state(w).form.farm_id = 1; await settle()
        expect(state(w).damOptions).toEqual([])
    })

    test('a new record starts healthy, difficulty 1, colostrum not given', () => {
        const w = open(Calvings, cProps())
        state(w).openCreate()
        expect([state(w).form.condition, state(w).form.difficulty_score, state(w).form.colostrum_fed]).toEqual(['healthy', 1, false])
    })

    test('editing fills the form (colostrum as yes/no) and keeps the saved animals', async () => {
        fetchReturns([{ id: 2, sex: 'female' }])
        const w = open(Calvings, cProps())
        state(w).openEdit({ id: 6, farm_id: 1, dam_id: 2, calf_id: 5, calving_date: '2026-05-01', condition: 'weak', difficulty_score: 3, colostrum_fed: 1, birth_weight_kg: 32 })
        await settle()
        expect(state(w).form).toMatchObject({ dam_id: 2, calf_id: 5, condition: 'weak', difficulty_score: 3, colostrum_fed: true, birth_weight_kg: 32, notes: '' })
        state(w).submitForm()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/calvings.update/6' })
    })

    test('a new record saves with POST and closes; delete asks first', () => {
        const w = open(Calvings, cProps())
        state(w).openCreate(); state(w).submitForm()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/calvings.store' })
        saved[0].options.onSuccess()
        expect(state(w).panelOpen).toBe(false)
        state(w).confirmDelete({ id: 3 }); state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/calvings.destroy/3')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteModal).toBe(false)
    })

    test('farm name; permissions', () => {
        asUser(['edit calvings'])
        const w = open(Calvings, cProps())
        expect([state(w).farmName(1), state(w).farmName(7), state(w).canCreate, state(w).canEdit]).toEqual(['North', '—', false, true])
    })
})

// ══════════════════════════════════════════════════════════════════
//  SLAUGHTER
// ══════════════════════════════════════════════════════════════════
const sProps = (rows = [], extra = {}) => ({
    records: { data: rows, meta: { total: rows.length } }, farms: [{ id: 1 }, { id: 2 }],
    lots: [{ id: 10, farm_id: 1 }, { id: 11, farm_id: 2 }], filters: {}, ...extra,
})

describe('Slaughter — dressing % while typing (#19)', () => {
    const dp = (live, dead) => {
        const w = open(Slaughter, sProps())
        state(w).form.liveweight_kg = live; state(w).form.deadweight_kg = dead
        return state(w).liveDressingPct
    }
    test('270 ÷ 450 = 60.0 %', () => expect(dp(450, 270)).toBe('60.0'))
    test('250 ÷ 430 = 58.14 → 58.1 %', () => expect(dp('430', '250')).toBe('58.1'))
    test('equal weights = 100.0 % (allowed here; the server blocks it)', () => expect(dp(400, 400)).toBe('100.0'))
    test('carcass heavier than live animal → nothing shown', () => expect(dp(400, 401)).toBeNull())
    test('zero or blank → nothing shown', () => {
        expect(dp(0, 100)).toBeNull(); expect(dp(450, '')).toBeNull(); expect(dp('', '')).toBeNull()
    })
})

describe('Slaughter — grades, totals, words', () => {
    test.each([['A+', 'success'], ['a', 'success'], ['1', 'success'], ['B', 'info'], ['2', 'info'], ['C', 'warning'], ['3', 'warning'], ['D', 'muted'], ['', 'muted'], [null, 'muted']])
    ('grade %s → %s', (g, c) => expect(state(open(Slaughter, sProps())).gradeClass(g)).toContain(c))

    test.each([[60, 'success'], [55, 'success'], [54.9, 'info'], [48, 'info'], [47.9, 'warning'], [42, 'warning'], [41.9, 'danger'], [0, 'muted'], [null, 'muted']])
    ('dressing %s → %s', (p, c) => expect(state(open(Slaughter, sProps())).dressingClass(p)).toContain(c))

    test('page totals: cost added up, average dressing over rows that have one', () => {
        const w = open(Slaughter, sProps([
            { slaughter_cost: '100.50', dressing_pct: 60 }, { slaughter_cost: 200, dressing_pct: '50' }, { slaughter_cost: null, dressing_pct: null },
        ]))
        expect(state(w).totalCost).toBe(300.5)
        expect(state(w).avgDressing).toBe('55.0')
        expect(state(w).totalRecords).toBe(3)
    })

    test('no dressing figures → no average', () => {
        expect(state(open(Slaughter, sProps([{ slaughter_cost: 5 }]))).avgDressing).toBeNull()
    })

    test('numbers: money 2 decimals, weight 1 decimal, missing → dash', () => {
        const w = open(Slaughter, sProps())
        expect([state(w).fmt(1234.5), state(w).fmtW(450.04), state(w).fmt(null), state(w).fmtW(undefined)]).toEqual(['1,234.50', '450.0', '—', '—'])
    })

    test('permissions', () => {
        asUser(['delete slaughter'])
        const w = open(Slaughter, sProps())
        expect([state(w).canCreate, state(w).canEdit, state(w).canDelete]).toEqual([false, false, true])
    })
})

describe('Slaughter — filters and form', () => {
    test('farm filter narrows the lots; empty filters are left out; clear searches empty', () => {
        const w = open(Slaughter, sProps([], { filters: { farm_id: 2 } }))
        expect(state(w).filteredLots.map((l) => l.id)).toEqual([11])
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: 2, lot_id: undefined, date_from: undefined, date_to: undefined })
        state(w).clearFilters()
        expect(router.get.mock.calls[1][1]).toEqual({ farm_id: undefined, lot_id: undefined, date_from: undefined, date_to: undefined })
    })

    test('a new record starts today in EGP; lots shown only after a farm is chosen', () => {
        const w = open(Slaughter, sProps())
        state(w).openCreate()
        expect([state(w).form.date, state(w).form.currency, state(w).panelMode, state(w).panelLots]).toEqual(['2026-06-15', 'EGP', 'create', []])
    })

    test('choosing a farm loads its animals; choosing a lot loads that lot’s; picks clear', async () => {
        const f = fetchReturns([{ id: 1 }, { id: 2 }])
        const w = open(Slaughter, sProps())
        state(w).openCreate()
        state(w).form.animal_id = 5
        state(w).form.farm_id = 1
        await settle()
        expect(f.mock.calls[0][0]).toBe('/slaughter.animals?farm_id=1')
        expect(state(w).panelAnimals).toHaveLength(2)
        expect(state(w).form.animal_id).toBe('')
        expect(state(w).panelLots.map((l) => l.id)).toEqual([10])
        state(w).form.lot_id = 10
        await settle()
        expect(f.mock.calls[1][0]).toBe('/slaughter.animals?farm_id=1&lot_id=10')
        expect(state(w).loadingAnimals).toBe(false)
    })

    test('a failed answer (or a server error) gives an empty list; newest answer wins', async () => {
        fetchReturns([], false)
        const w = open(Slaughter, sProps())
        state(w).form.farm_id = 1; await settle()
        expect(state(w).panelAnimals).toEqual([])

        let first
        const f = vi.fn()
            .mockReturnValueOnce(new Promise((r) => { first = r }))
            .mockResolvedValueOnce({ ok: true, json: async () => [{ id: 20 }] })
        vi.stubGlobal('fetch', f)
        const x = open(Slaughter, sProps())
        state(x).form.farm_id = 1; await nextTick()
        state(x).form.farm_id = 2; await settle()
        first({ ok: true, json: async () => [{ id: 10 }] }); await settle()
        expect(state(x).panelAnimals.map((a) => a.id)).toEqual([20])
    })

    test('editing keeps the saved animal and does not refetch or wipe the picks', async () => {
        const f = fetchReturns([{ id: 99 }])
        const w = open(Slaughter, sProps())
        await state(w).openEdit({ id: 7, animal_id: 4, animal: { id: 4, tag: 'T4' }, farm_id: 1, lot_id: 10, date: '2026-05-01', liveweight_kg: 450, deadweight_kg: 270, grade: 'A', slaughter_cost: 100, notes: null })
        await settle()
        expect(f).not.toHaveBeenCalled()
        expect(state(w).form).toMatchObject({ animal_id: 4, farm_id: 1, lot_id: 10, grade: 'A', currency: 'EGP', notes: '', brand_number: '' })
        expect(state(w).panelAnimals).toEqual([{ id: 4, tag: 'T4' }])
        expect(state(w).panelMode).toBe('edit')
    })

    test('after editing, changing the farm works normally again', async () => {
        const f = fetchReturns([])
        const w = open(Slaughter, sProps())
        await state(w).openEdit({ id: 7, animal_id: 4, farm_id: 1, date: '2026-05-01' })
        state(w).form.farm_id = 2; await settle()
        expect(f).toHaveBeenCalledTimes(1)
        expect(state(w).form.animal_id).toBe('')
    })

    test('new → POST store, closes on success; edit → PUT to that record', async () => {
        const w = open(Slaughter, sProps())
        state(w).openCreate(); state(w).submitForm()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/slaughter.store' })
        saved[0].options.onSuccess()
        expect(state(w).panelOpen).toBe(false)
        await state(w).openEdit({ id: 7, animal_id: 4, farm_id: 1, date: '2026-05-01' })
        state(w).submitForm()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/slaughter.show/7' })
    })

    test('refusals are listed once each', () => {
        const w = open(Slaughter, sProps())
        state(w).form.errors = { a: 'Too heavy', b: 'Too heavy', c: 'No date' }
        expect(state(w).formErrorList).toEqual(['Too heavy', 'No date'])
    })

    test('delete asks first, sends that record, closes on success', () => {
        const w = open(Slaughter, sProps())
        state(w).confirmDelete({ id: 2 }); state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/slaughter.show/2')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteModal).toBe(false)
    })
})
