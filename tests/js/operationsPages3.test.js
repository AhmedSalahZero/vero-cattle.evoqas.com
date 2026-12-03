// ══════════════════════════════════════════════════════════════════
//  operationsPages3.test.js   (batch 3b-3 — the rest of the operations screens)
//
//    Tasks · Health list · Sales list/page · Suppliers · Customers
//    Settings · Companies · Lots · Farms · Fixed assets list
//    Feed mixing · Farm cost allocation · Dashboard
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
import Tasks from '../../resources/js/Pages/Tasks/Index.vue'
import HealthIndex from '../../resources/js/Pages/Health/Index.vue'
import SalesIndex from '../../resources/js/Pages/Sales/Index.vue'
import SalesShow from '../../resources/js/Pages/Sales/Show.vue'
import SupIndex from '../../resources/js/Pages/Suppliers/Index.vue'
import SupForm from '../../resources/js/Pages/Suppliers/CreateEdit.vue'
import CusIndex from '../../resources/js/Pages/Customers/Index.vue'
import CusForm from '../../resources/js/Pages/Customers/CreateEdit.vue'
import Settings from '../../resources/js/Pages/Settings/Index.vue'
import CoIndex from '../../resources/js/Pages/Companies/Index.vue'
import CoForm from '../../resources/js/Pages/Companies/CreateEdit.vue'
import LotIndex from '../../resources/js/Pages/Lots/Index.vue'
import LotForm from '../../resources/js/Pages/Lots/CreateEdit.vue'
import LotShow from '../../resources/js/Pages/Lots/Show.vue'
import FarmIndex from '../../resources/js/Pages/Farms/Index.vue'
import FarmForm from '../../resources/js/Pages/Farms/CreateEdit.vue'
import FarmShow from '../../resources/js/Pages/Farms/Show.vue'
import AssetIndex from '../../resources/js/Pages/FixedAssets/Index.vue'
import MixIndex from '../../resources/js/Pages/FeedMixing/Index.vue'
import MixForm from '../../resources/js/Pages/FeedMixing/CreateEdit.vue'
import MixShow from '../../resources/js/Pages/FeedMixing/Show.vue'
import AllocIndex from '../../resources/js/Pages/FarmCostAllocation/Index.vue'
import AllocForm from '../../resources/js/Pages/FarmCostAllocation/CreateEdit.vue'
import OverheadTypes from '../../resources/js/Pages/FarmCostAllocation/OverheadTypes.vue'
import Dashboard from '../../resources/js/Pages/Dashboard/Index.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })
const router = inertiaMock.router
const asUser = (permissions = [], isSuper = false, extra = {}) =>
    setPageProps({ auth: { user: { name: 'T', is_super_admin: isSuper, permissions, ...extra } } })
const settle = async () => { for (let i = 0; i < 5; i++) { await Promise.resolve(); await nextTick() } }
const reply = (body, ok = true, status = 200) => ({ ok, status, json: async () => body, clone() { return this } })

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
//  TASKS
// ══════════════════════════════════════════════════════════════════
const task = (id, over = {}) => ({
    id, title: `Task ${id}`, description: '', status: 'not_started', priority: 'medium',
    expected_end_date: null, is_overdue: false, is_due_today: false, ...over,
})
const tProps = (tasks = []) => ({ tasks, companies: [], counts: {} })

describe('Tasks — filters and counters', () => {
    const list = [
        task(1, { title: 'Feed the calves', priority: 'high', status: 'in_progress' }),
        task(2, { title: 'Vet visit', description: 'Check the herd', status: 'completed', priority: 'low' }),
        task(3, { title: 'Pay supplier', is_overdue: true, expected_end_date: '2026-06-01' }),
        task(4, { title: 'Order feed', expected_end_date: '2026-06-15', is_due_today: true }),
        task(5, { title: 'Cancelled thing', status: 'cancelled', expected_end_date: '2026-06-15' }),
    ]
    const ids = (w) => state(w).filteredTasks.map((t) => t.id)

    test('everything shows at first', () => expect(ids(open(Tasks, tProps(list)))).toEqual([1, 2, 3, 4, 5]))

    test('by status; "overdue" uses the server flag; "due today" = ends today and still open', () => {
        const w = open(Tasks, tProps(list))
        state(w).filterStatus = 'in_progress'; expect(ids(w)).toEqual([1])
        state(w).filterStatus = 'overdue';     expect(ids(w)).toEqual([3])
        state(w).filterStatus = 'due_today';   expect(ids(w)).toEqual([4])        // cancelled one ending today is NOT listed
    })

    test('by priority and by words in the title or the description (any case)', () => {
        const w = open(Tasks, tProps(list))
        state(w).filterPriority = 'high'; expect(ids(w)).toEqual([1])
        state(w).filterPriority = 'all'
        state(w).search = 'HERD'; expect(ids(w)).toEqual([2])
        state(w).search = 'feed';  expect(ids(w)).toEqual([1, 4])
    })

    test('counters are rebuilt from the list', () => {
        const w = open(Tasks, tProps(list))
        state(w).rebuildCounts()
        expect(state(w).counts).toEqual({ total: 5, not_started: 2, in_progress: 1, completed: 1, overdue: 1, due_today: 1 })
    })

    test('the user company list: a company user sees only their own', () => {
        setPageProps({ auth: { user: { company_id: 2, permissions: [] } } })
        const w = open(Tasks, { tasks: [], companies: [{ id: 1 }, { id: 2 }], counts: {} })
        expect(state(w).userCompanies.map((c) => c.id)).toEqual([2])
    })
})

describe('Tasks — dates', () => {
    test('end date counts the first day: 1 June + 10 days → 10 June; 1 day → same day', () => {
        const w = open(Tasks, tProps())
        expect(state(w).addDays('2026-06-01', 10)).toBe('2026-06-10')
        expect(state(w).addDays('2026-06-01', 1)).toBe('2026-06-01')
        expect(state(w).addDays('2026-06-01', 31)).toBe('2026-07-01')
        expect(state(w).addDays('2026-12-25', 10)).toBe('2027-01-03')
        expect(state(w).addDays('', 5)).toBe('')
        expect(state(w).addDays('2026-06-01', 0)).toBe('')
    })

    test('typing a start and a duration fills the end date (expected and actual)', () => {
        const w = open(Tasks, tProps())
        Object.assign(state(w).form, { expected_start_date: '2026-06-01', expected_duration_days: 5, actual_start_date: '2026-06-02', actual_duration_days: 3 })
        state(w).calcExpectedEnd(); state(w).calcActualEnd()
        expect([state(w).form.expected_end_date, state(w).form.actual_end_date]).toEqual(['2026-06-05', '2026-06-04'])
    })

    test('an incomplete pair leaves the end date alone', () => {
        const w = open(Tasks, tProps())
        state(w).form.expected_end_date = '2026-07-01'
        state(w).form.expected_start_date = '2026-06-01'
        state(w).calcExpectedEnd()
        expect(state(w).form.expected_end_date).toBe('2026-07-01')
    })

    test('delay in days: late +2, early −3, unknown → nothing', () => {
        const w = open(Tasks, tProps())
        Object.assign(state(w).form, { expected_end_date: '2026-06-10', actual_end_date: '2026-06-12' })
        expect(state(w).computedDelay).toBe(2)
        state(w).form.actual_end_date = '2026-06-07'
        expect(state(w).computedDelay).toBe(-3)
        state(w).form.actual_end_date = ''
        expect(state(w).computedDelay).toBeNull()
    })

    test('the cycle: not started → in progress → completed → not started; cancelled → not started', () => {
        expect(state(open(Tasks, tProps())).statusCycle).toEqual({ not_started: 'in_progress', in_progress: 'completed', completed: 'not_started', cancelled: 'not_started' })
    })
})

describe('Tasks — saving, deleting, changing status', () => {
    const fetchSpy = (...replies) => {
        const f = vi.fn()
        replies.forEach((r) => (r instanceof Error ? f.mockRejectedValueOnce(r) : f.mockResolvedValueOnce(r)))
        vi.stubGlobal('fetch', f)
        return f
    }

    test('a task needs a name — nothing is sent without one (spaces are not a name)', async () => {
        const f = fetchSpy()
        const w = open(Tasks, tProps())
        state(w).openModal()
        state(w).form.title = '   '
        await state(w).saveTask()
        expect(state(w).errors.title).toBe('Task name is required.')
        expect(f).not.toHaveBeenCalled()
    })

    test('a new task is POSTed as JSON to /tasks, joins the top of the list and closes the window', async () => {
        document.cookie = 'XSRF-TOKEN=abc%3D'
        const f = fetchSpy(reply({ success: true, task: task(9, { title: 'New one' }) }))
        const w = open(Tasks, tProps([task(1)]))
        state(w).openModal()
        state(w).form.title = 'New one'
        await state(w).saveTask()
        expect(f.mock.calls[0][0]).toBe('/tasks')
        expect(f.mock.calls[0][1].method).toBe('POST')
        expect(f.mock.calls[0][1].headers['X-XSRF-TOKEN']).toBe('abc=')
        expect(JSON.parse(f.mock.calls[0][1].body).title).toBe('New one')
        expect(state(w).tasks.map((t) => t.id)).toEqual([9, 1])
        expect([state(w).modal.open, state(w).saving, state(w).counts.total]).toEqual([false, false, 2])
    })

    test('editing PUTs to that task and replaces it in the list', async () => {
        const f = fetchSpy(reply({ success: true, task: task(1, { title: 'Changed' }) }))
        const w = open(Tasks, tProps([task(1), task(2)]))
        state(w).openModal(task(1))
        expect([state(w).modal.editing, state(w).modal.id]).toEqual([true, 1])
        await state(w).saveTask()
        expect([f.mock.calls[0][0], f.mock.calls[0][1].method]).toEqual(['/tasks/1', 'PUT'])
        expect(state(w).tasks.map((t) => t.title)).toEqual(['Changed', 'Task 2'])
    })

    test('a refused save shows each field’s first message and a summary; the window stays open', async () => {
        fetchSpy(reply({ errors: { title: ['Too long', 'x'], priority: 'Bad' } }, false, 422))
        const w = open(Tasks, tProps())
        state(w).openModal(); state(w).form.title = 'X'
        await state(w).saveTask()
        expect([state(w).errors.title, state(w).errors.priority]).toEqual(['Too long', 'Bad'])
        expect(state(w).errors._form).toBe('Too long x Bad')
        expect([state(w).modal.open, state(w).saving]).toEqual([true, false])
    })

    test('a second click while saving is ignored', async () => {
        const f = fetchSpy(reply({ success: true, task: task(9) }))
        const w = open(Tasks, tProps())
        state(w).openModal(); state(w).form.title = 'X'
        const a = state(w).saveTask(); const b = state(w).saveTask()
        await Promise.all([a, b])
        expect(f).toHaveBeenCalledTimes(1)
    })

    test('opening the window again clears the old error messages', () => {
        const w = open(Tasks, tProps())
        state(w).errors.title = 'old'; state(w).errors._form = 'old'
        state(w).openModal()
        expect(Object.keys(state(w).errors)).toEqual([])
    })

    test('opening for a new task starts empty: medium priority, not started, reminder on', () => {
        const w = open(Tasks, tProps())
        state(w).openModal(task(1, { title: 'x' }))
        state(w).openModal()
        expect(state(w).form).toMatchObject({ title: '', priority: 'medium', status: 'not_started', reminder_enabled: true })
        expect(state(w).modal.editing).toBe(false)
    })

    test('delete: success removes it and updates counters', async () => {
        const f = fetchSpy(reply({}))
        const w = open(Tasks, tProps([task(1), task(2, { status: 'completed' })]))
        state(w).confirmDelete(task(2))
        await state(w).deleteTask()
        expect([f.mock.calls[0][0], f.mock.calls[0][1].method]).toEqual(['/tasks/2', 'DELETE'])
        expect(state(w).tasks.map((t) => t.id)).toEqual([1])
        expect([state(w).counts.total, state(w).counts.completed, state(w).deleteTarget]).toEqual([1, 0, null])
    })

    test.each([
        [419, 'Your session has expired. Please reload the page and try again.'],
        [403, 'You do not have permission to do this.'],
        [500, 'The server could not complete this action (500).'],
    ])('delete refused with %s → task stays, message says why', async (status, message) => {
        const bad = { ok: false, status, json: async () => { throw new Error('not json') } }
        fetchSpy(bad)
        const w = open(Tasks, tProps([task(1)]))
        state(w).confirmDelete(task(1))
        await state(w).deleteTask()
        expect(state(w).tasks).toHaveLength(1)
        expect(state(w).actionError).toBe(message)
    })

    test('delete with the server unreachable → task stays, clear message', async () => {
        fetchSpy(new Error('offline'))
        const w = open(Tasks, tProps([task(1)]))
        state(w).confirmDelete(task(1))
        await state(w).deleteTask()
        expect(state(w).tasks).toHaveLength(1)
        expect(state(w).actionError).toBe('The server could not be reached. The task was NOT deleted.')
    })

    test('the message from the server is used when it sends one; it disappears after 8 seconds', async () => {
        vi.useRealTimers(); vi.useFakeTimers()
        fetchSpy(reply({ message: 'Nope' }, false, 422))
        const w = open(Tasks, tProps([task(1)]))
        state(w).confirmDelete(task(1))
        await state(w).deleteTask()
        expect(state(w).actionError).toBe('Nope')
        vi.advanceTimersByTime(7999); expect(state(w).actionError).toBe('Nope')
        vi.advanceTimersByTime(1);    expect(state(w).actionError).toBe('')
    })

    test('clicking the circle moves a task along the cycle and updates counters', async () => {
        const f = fetchSpy(reply({}), reply({}))
        const t = task(1)
        const w = open(Tasks, tProps([t]))
        await state(w).cycleStatus(state(w).tasks[0])
        expect([f.mock.calls[0][0], f.mock.calls[0][1].method, JSON.parse(f.mock.calls[0][1].body)]).toEqual(['/tasks/1/status', 'PATCH', { status: 'in_progress' }])
        expect([state(w).tasks[0].status, state(w).counts.in_progress]).toEqual(['in_progress', 1])
        await state(w).cycleStatus(state(w).tasks[0])
        expect([state(w).tasks[0].status, state(w).counts.completed]).toEqual(['completed', 1])
    })

    test('a refused status change leaves the status as it was', async () => {
        fetchSpy(reply({}, false, 403))
        const w = open(Tasks, tProps([task(1)]))
        await state(w).cycleStatus(state(w).tasks[0])
        expect(state(w).tasks[0].status).toBe('not_started')
        expect(state(w).actionError).toBe('You do not have permission to do this.')
    })

    test('words and colours', () => {
        const w = open(Tasks, tProps())
        expect([state(w).priorityLabel('high'), state(w).priorityLabel('low'), state(w).statusLabel('cancelled'), state(w).statusLabel('whatever')])
            .toEqual(['🔴 High', '🟢 Low', '❌ Cancelled', '⭕ Not Started'])
        expect(state(w).priorityBadge('high')).toContain('red')
        expect(state(w).statusBadge('completed')).toContain('green')
        expect(state(w).formatDate('')).toBe('')
    })
})

// ══════════════════════════════════════════════════════════════════
//  HEALTH — list
// ══════════════════════════════════════════════════════════════════
const hProps = (extra = {}) => ({ records: { data: [] }, farms: [{ id: 1, name_en: 'North' }], lots: [{ id: 10, farm_id: 1 }, { id: 11, farm_id: 2 }], filters: {}, ...extra })

describe('Health list', () => {
    test('lots follow the farm filter; with no farm all lots show', () => {
        const w = open(HealthIndex, hProps())
        expect(state(w).filteredLots).toHaveLength(2)
        state(w).filters.farm_id = '2'
        expect(state(w).filteredLots.map((l) => l.id)).toEqual([11])
    })

    test('search sends the filters; reset clears them (withdrawal off) and searches', () => {
        const w = open(HealthIndex, hProps({ filters: { type: 'surgery', withdrawal_active: true } }))
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toMatchObject({ type: 'surgery', withdrawal_active: true })
        state(w).resetFilters()
        expect(state(w).filters).toEqual({ farm_id: '', lot_id: '', animal_id: '', type: '', date_from: '', date_to: '', withdrawal_active: false })
        expect(router.get).toHaveBeenCalledTimes(2)
    })

    test('"in withdrawal" = the clear date is still ahead; none or past = no', () => {
        const w = open(HealthIndex, hProps())
        expect(state(w).isInWithdrawal({ withdrawal_clear_date: '2026-06-20' })).toBe(true)
        expect(state(w).isInWithdrawal({ withdrawal_clear_date: '2026-06-10' })).toBe(false)
        expect(state(w).isInWithdrawal({})).toBe(false)
    })

    test('medicine name: the inventory item in the user’s language, else the typed name, else a dash', async () => {
        const w = open(HealthIndex, hProps())
        const r = { inventory_item: { name_en: 'Oxy', name_ar: 'أوكسي' } }
        expect(state(w).medName(r)).toBe('Oxy')
        expect(state(w).medName({ inventory_item: { name_ar: 'أوكسي' } })).toBe('أوكسي')
        expect(state(w).medName({ medicine_name: 'Typed' })).toBe('Typed')
        expect(state(w).medName({})).toBe('—')
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).medName(r)).toBe('أوكسي')
    })

    test('farm name, number format, type and outcome words', async () => {
        const w = open(HealthIndex, hProps())
        expect([state(w).farmName(1), state(w).farmName(9), state(w).fmt(1234.5), state(w).fmt(null)]).toEqual(['North', '—', '1,234.50', '—'])
        expect([state(w).typeConfig.vet_visit.label, state(w).outcomeConfig.died.label]).toEqual(['Vet Visit', 'Died'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).outcomeConfig.recovered.label).toBe('تعافى')
    })

    test('delete asks first; success closes and forgets', () => {
        const w = open(HealthIndex, hProps())
        state(w).confirmDelete({ id: 4 }); state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/health.destroy/4')
        router.delete.mock.calls[0][1].onSuccess()
        expect([state(w).deleteModal, state(w).deleteTarget]).toEqual([false, null])
    })

    test('permissions use the "health" module', () => {
        asUser(['edit health'])
        expect(state(open(HealthIndex, hProps())).can).toEqual({ create: false, edit: true, delete: false })
    })
})

// ══════════════════════════════════════════════════════════════════
//  SALES — list
// ══════════════════════════════════════════════════════════════════
const sale = (id, status, total = 100, over = {}) => ({ id, status, total_amount: total, due_date: null, ...over })
const sIdx = (rows = [], extra = {}) => ({ records: { data: rows, meta: { total: rows.length } }, farms: [], customers: [], filters: {}, revenueAccounts: [], ...extra })

describe('Sales list — counters', () => {
    test('confirmed = confirmed, part-paid and paid; revenue adds only those; drafts counted apart', () => {
        const w = open(SalesIndex, sIdx([
            sale(1, 'draft', 50), sale(2, 'confirmed', '100.50'), sale(3, 'partially_paid', 200), sale(4, 'paid', 300), sale(5, 'cancelled', 999),
        ]))
        expect([state(w).kpiConfirmed, state(w).kpiRevenue, state(w).kpiDraft, state(w).kpiTotal]).toEqual([3, 600.5, 1, 5])
    })

    test('the server total is used when it sends one', () => {
        expect(state(open(SalesIndex, { ...sIdx([sale(1, 'draft')]), records: { data: [sale(1, 'draft')], meta: { total: 77 } } })).kpiTotal).toBe(77)
    })

    test('status words and colours; unknown as is', async () => {
        const w = open(SalesIndex, sIdx())
        expect([state(w).statusLabel('partially_paid'), state(w).statusBadge('paid'), state(w).statusLabel('?'), state(w).statusBadge('?')])
            .toEqual(['Part. Paid', 'cv-badge-info', '?', 'cv-badge-muted'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).statusLabel('draft')).toBe('مسودة')
    })
})

describe('Sales list — filters and money', () => {
    test('filters: empty ones are left out; clear searches empty', () => {
        const w = open(SalesIndex, sIdx([], { filters: { status: 'draft' } }))
        expect(state(w).hasActiveFilters).toBeTruthy()
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: undefined, customer_id: undefined, status: 'draft', date_from: undefined, date_to: undefined })
        state(w).clearFilters()
        expect(state(w).hasActiveFilters).toBeFalsy()
    })

    test('overdue: due date passed and not paid', () => {
        const w = open(SalesIndex, sIdx())
        expect(state(w).isDue({ due_date: '2026-06-01', status: 'confirmed' })).toBe(true)
        expect(state(w).isDue({ due_date: '2026-06-01', status: 'paid' })).toBe(false)
        expect(state(w).isDue({ due_date: '2026-07-01', status: 'confirmed' })).toBe(false)
        expect(state(w).isDue({ status: 'confirmed' })).toBe(false)
    })

    test('money and date text; account label in the user’s language', async () => {
        const w = open(SalesIndex, sIdx())
        expect([state(w).fmtMoney(1234.5), state(w).fmtMoney(null), state(w).fmtDate(null)]).toEqual(['1,234.50', '—', '—'])
        expect(state(w).accountLabel({ code: '4100', name_en: 'Sales', name_ar: 'مبيعات' })).toBe('4100 — Sales')
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).accountLabel({ code: '4100', name_en: 'Sales', name_ar: 'مبيعات' })).toBe('4100 — مبيعات')
    })

    test('permissions: confirming needs the "edit sales" permission', () => {
        asUser(['edit sales'])
        const w = open(SalesIndex, sIdx())
        expect([state(w).canCreate, state(w).canEdit, state(w).canConfirm, state(w).canDelete]).toEqual([false, true, true, false])
    })
})

describe('Sales list — confirming needs a revenue account', () => {
    test('with one account it is chosen for you; with several you must choose', () => {
        const one = open(SalesIndex, sIdx([], { revenueAccounts: [{ id: 7 }] }))
        one.vm.$.setupState.openConfirm({ id: 1 })
        expect(state(one).confirmAccountId).toBe(7)
        const many = open(SalesIndex, sIdx([], { revenueAccounts: [{ id: 7 }, { id: 8 }] }))
        many.vm.$.setupState.openConfirm({ id: 1 })
        expect(state(many).confirmAccountId).toBeNull()
    })

    test('without an account: refused with a message (Arabic in Arabic), nothing sent', async () => {
        const w = open(SalesIndex, sIdx([], { revenueAccounts: [{ id: 7 }, { id: 8 }] }))
        state(w).openConfirm({ id: 1 })
        state(w).doConfirm()
        expect(state(w).confirmError).toBe('Please select a revenue account first')
        expect(router.patch).not.toHaveBeenCalled()
        useLocale().setLocale('ar'); await nextTick()
        state(w).doConfirm()
        expect(state(w).confirmError).not.toContain('Please')
    })

    test('with an account it patches that sale; success closes; finish frees the button', () => {
        const w = open(SalesIndex, sIdx([], { revenueAccounts: [{ id: 7 }] }))
        state(w).openConfirm({ id: 3 })
        state(w).doConfirm()
        expect(router.patch.mock.calls[0][0]).toBe('/sales.confirm/3')
        expect(router.patch.mock.calls[0][1]).toEqual({ revenue_account_id: 7 })
        expect(state(w).confirmProcessing).toBe(true)
        router.patch.mock.calls[0][2].onSuccess(); router.patch.mock.calls[0][2].onFinish()
        expect([state(w).confirmModal, state(w).confirmProcessing]).toEqual([false, false])
    })

    test('a refusal shows the server’s message for the account, else its message, else a default', () => {
        const w = open(SalesIndex, sIdx([], { revenueAccounts: [{ id: 7 }] }))
        state(w).openConfirm({ id: 3 }); state(w).doConfirm()
        const o = router.patch.mock.calls[0][2]
        o.onError({ revenue_account_id: 'Bad account', message: 'm' }); expect(state(w).confirmError).toBe('Bad account')
        o.onError({ message: 'm' });                                    expect(state(w).confirmError).toBe('m')
        o.onError({});                                                  expect(state(w).confirmError).toBe('An error occurred, please try again')
    })

    test('cancel posts to cancel; delete deletes; each closes on success', () => {
        const w = open(SalesIndex, sIdx())
        state(w).openCancel({ id: 4 }); state(w).doCancel()
        expect(router.post.mock.calls[0][0]).toBe('/sales.cancel/4')
        router.post.mock.calls[0][2].onSuccess(); router.post.mock.calls[0][2].onFinish()
        expect([state(w).cancelModal, state(w).cancelProcessing]).toEqual([false, false])
        state(w).openDelete({ id: 5 }); state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/sales.destroy/5')
        router.delete.mock.calls[0][1].onSuccess()
        expect([state(w).deleteModal, state(w).deletingRecord]).toEqual([false, null])
    })
})

// ══════════════════════════════════════════════════════════════════
//  SALES — one sale
// ══════════════════════════════════════════════════════════════════
const sh = (over = {}) => ({ sale: { id: 12, status: 'draft', total_amount: 10000, lines: [], due_date: null, ...over }, revenueAccounts: [] })

describe('Sale page — margin', () => {
    test('gross margin adds the lines that have one; 1,500 on 10,000 = 15.0 %', () => {
        const w = open(SalesShow, sh({ lines: [{ gross_margin: 1000 }, { gross_margin: '500' }, { gross_margin: null }] }))
        expect([state(w).totalGrossMargin, state(w).marginPct]).toEqual([1500, '15.0'])
    })

    test('a loss shows as negative', () => {
        const w = open(SalesShow, sh({ lines: [{ gross_margin: -250 }] }))
        expect(state(w).marginPct).toBe('-2.5')
    })

    test('no lines, no margins, or no total → nothing / dash', () => {
        expect(state(open(SalesShow, sh())).totalGrossMargin).toBeNull()
        expect(state(open(SalesShow, sh({ lines: [{ gross_margin: null }] }))).totalGrossMargin).toBeNull()
        expect(state(open(SalesShow, sh({ lines: [{ gross_margin: 5 }], total_amount: 0 }))).marginPct).toBe('—')
        expect(state(open(SalesShow, sh())).marginPct).toBe('—')
    })

    test('carcass section only for carcass lines that have a slaughter record', () => {
        const w = open(SalesShow, sh({ lines: [
            { sale_type: 'carcass', slaughter_record: { id: 1 } }, { sale_type: 'carcass' }, { sale_type: 'live', slaughter_record: { id: 2 } },
        ] }))
        expect([state(w).carcassLines.length, state(w).hasCarcassLines]).toEqual([1, true])
        expect(state(open(SalesShow, sh())).hasCarcassLines).toBe(false)
    })
})

describe('Sale page — progress steps and words', () => {
    const steps = (status) => state(open(SalesShow, sh({ status }))).statusSteps.map((s) => (s.active ? 'A' : s.done ? 'D' : '-')).join('')
    test.each([['draft', 'A--'], ['confirmed', 'DA-'], ['paid', 'DDA'], ['partially_paid', 'DA-'], ['cancelled', '---']])('%s → %s', (st, shape) => expect(steps(st)).toBe(shape))

    test('overdue: past due date and not paid', () => {
        expect(state(open(SalesShow, sh({ due_date: '2026-06-01' }))).isDue).toBe(true)
        expect(state(open(SalesShow, sh({ due_date: '2026-06-01', status: 'paid' }))).isDue).toBe(false)
        expect(state(open(SalesShow, sh({ due_date: '2026-07-01' }))).isDue).toBe(false)
        expect(state(open(SalesShow, sh())).isDue).toBe(false)
    })

    test('words, colours, numbers', async () => {
        const w = open(SalesShow, sh())
        expect([state(w).statusLabel('cancelled'), state(w).statusClass('paid'), state(w).statusClass('?'), state(w).formatDate(null), state(w).fmtNum(''), state(w).fmtMoney(1234.5)])
            .toEqual(['Cancelled', 'cv-badge-blue', 'cv-badge-muted', '—', '—', '1,234.50'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).statusLabel('draft')).toBe('مسودة')
    })
})

describe('Sale page — confirming (needs a revenue account, like the list)', () => {
    test('no account chosen → refused with a message, nothing sent', () => {
        const w = open(SalesShow, { ...sh(), revenueAccounts: [{ id: 7 }, { id: 8 }] })
        state(w).openConfirmModal()
        state(w).confirmSale()
        expect(state(w).confirmError).toBe('Please select a revenue account first')
        expect(router.patch).not.toHaveBeenCalled()
    })

    test('a single account is chosen for you and is sent with the confirmation', () => {
        const w = open(SalesShow, { ...sh(), revenueAccounts: [{ id: 7 }] })
        state(w).openConfirmModal()
        expect(state(w).confirmAccountId).toBe(7)
        state(w).confirmSale()
        expect(router.patch.mock.calls[0][0]).toBe('/sales.confirm/12')
        expect(router.patch.mock.calls[0][1]).toEqual({ revenue_account_id: 7 })
        router.patch.mock.calls[0][2].onSuccess(); router.patch.mock.calls[0][2].onFinish()
        expect([state(w).showConfirmModal, state(w).processing]).toEqual([false, false])
    })

    test('a refusal keeps the window open and shows why', () => {
        const w = open(SalesShow, { ...sh(), revenueAccounts: [{ id: 7 }] })
        state(w).openConfirmModal(); state(w).confirmSale()
        router.patch.mock.calls[0][2].onError({ revenue_account_id: 'No open fiscal year' })
        expect([state(w).confirmError, state(w).showConfirmModal]).toEqual(['No open fiscal year', true])
    })

    test('delete sends this sale', () => {
        const w = open(SalesShow, sh())
        state(w).deleteSale()
        expect(router.delete.mock.calls[0][0]).toBe('/sales.destroy/12')
    })

    test('the edit and delete buttons follow the permissions', () => {
        asUser(['edit sales'])
        const w = open(SalesShow, sh())
        expect([state(w).canEdit, state(w).canDelete]).toEqual([true, false])
    })
})

// ══════════════════════════════════════════════════════════════════
//  SUPPLIERS & CUSTOMERS
// ══════════════════════════════════════════════════════════════════
describe('Suppliers list', () => {
    test('empty filters are left out; "inactive" (0) is a real filter and is sent', () => {
        const w = open(SupIndex, {})
        state(w).statusFilter = '0'
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ search: undefined, type: undefined, is_active: '0' })
        state(w).statusFilter = ''
        state(w).applyFilters()
        expect(router.get.mock.calls[1][1].is_active).toBeUndefined()
    })

    test('filters come back from the server; clearing loads the full list without keeping state', () => {
        const w = open(SupIndex, { filters: { search: 'x', type: 'feed', is_active: 1 } })
        expect([state(w).search, state(w).typeFilter, state(w).statusFilter]).toEqual(['x', 'feed', '1'])
        state(w).clearFilters()
        expect(router.get.mock.calls[0][1]).toEqual({})
        expect(router.get.mock.calls[0][2]).toEqual({ preserveState: false })
    })

    test('delete asks first and closes on success; activate patches and keeps scroll', () => {
        const w = open(SupIndex, {})
        state(w).confirmDelete()
        expect(router.delete).not.toHaveBeenCalled()
        state(w).openDelete({ id: 3 }); state(w).confirmDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/suppliers.destroy/3')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteTarget).toBeNull()
        state(w).toggleActive({ id: 4 })
        expect(router.patch.mock.calls[0]).toEqual(['/suppliers.toggle-active/4', {}, { preserveScroll: true }])
    })

    test('type words and colours; unknown as is; initials', async () => {
        const w = open(SupIndex, {})
        expect([state(w).typeLabel('medicine'), state(w).typeLabel('x'), state(w).typeBadgeClass('feed'), state(w).stripeClass('?'), state(w).initials({ name_en: 'Green Feed Co' })])
            .toEqual(['Medicine', 'x', 'cv-badge-amber', 'cv-card-stripe-muted', 'GF'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).typeLabel('animal')).toBe('مواشي')
    })
})

describe('Supplier form', () => {
    test('a new supplier starts as "other", Egypt, 30 days, active', () => {
        const w = open(SupForm, { mode: 'create' })
        expect(state(w).form).toMatchObject({ type: 'other', country: 'EG', payment_terms_days: 30, is_active: true })
    })

    test('save: create posts, edit PATCHes that supplier', () => {
        state(open(SupForm, { mode: 'create' })).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/suppliers.store' })
        state(open(SupForm, { mode: 'edit', supplier: { id: 8 } })).submit()
        expect(saved[1]).toMatchObject({ method: 'patch', url: '/suppliers.update/8' })
    })

    test('card preview: name in the user’s language with fallback, initials, company picker only for super admin', async () => {
        const w = open(SupForm, { mode: 'create' })
        expect([state(w).previewName, state(w).previewInitials]).toEqual(['—', '?'])
        state(w).form.name_ar = 'مورد أول'
        expect(state(w).previewName).toBe('مورد أول')              // English empty → falls back to Arabic
        state(w).form.name_en = 'Green Feed'
        expect([state(w).previewName, state(w).previewInitials]).toEqual(['Green Feed', 'GF'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).previewName).toBe('مورد أول')
        expect(state(w).showCompanyPicker).toBe(true)
        asUser([], false)
        expect(state(open(SupForm, { mode: 'create' })).showCompanyPicker).toBe(false)
    })

    test('the colour band follows the type', () => {
        const w = open(SupForm, { mode: 'create' })
        const other = state(w).typeStripe
        state(w).form.type = 'animal'
        expect(state(w).typeStripe).not.toBe(other)
    })
})

describe('Customers', () => {
    test('list: filters, clear, delete, activate', () => {
        const w = open(CusIndex, { filters: { is_active: 0 } })
        expect(state(w).statusFilter).toBe('0')
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ search: undefined, is_active: '0' })
        state(w).clearFilters()
        expect(router.get.mock.calls[1][2]).toEqual({ preserveState: false })
        state(w).openDelete({ id: 2 }); state(w).confirmDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/customers.destroy/2')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteTarget).toBeNull()
        state(w).toggleActive({ id: 5 })
        expect(router.patch.mock.calls[0][0]).toBe('/customers.toggle-active/5')
        expect(state(w).initials({ name_en: 'Al Noor Meat' })).toBe('AN')
    })

    test('form: new customer defaults; switching "also a supplier" off clears the link', async () => {
        const w = open(CusForm, { mode: 'create', suppliers: [{ id: 3, name_en: 'Sup3' }] })
        expect(state(w).form).toMatchObject({ country: 'EG', payment_terms_days: 30, is_active: true, is_supplier: false })
        state(w).form.is_supplier = true
        state(w).form.supplier_id = 3
        await nextTick()
        expect(state(w).linkedSupplierName).toBe('Sup3')
        state(w).form.is_supplier = false
        await nextTick()
        expect([state(w).form.supplier_id, state(w).linkedSupplierName]).toEqual(['', null])
    })

    test('form: linked supplier found even when the id is text; colour band by supplier flag; save routes', () => {
        const w = open(CusForm, { mode: 'create', suppliers: [{ id: 3, name_en: 'Sup3' }] })
        state(w).form.supplier_id = '3'
        expect(state(w).linkedSupplierName).toBe('Sup3')
        const plain = state(w).avatarGradient
        state(w).form.is_supplier = true
        expect(state(w).avatarGradient).not.toBe(plain)
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/customers.store' })
        state(open(CusForm, { mode: 'edit', customer: { id: 9 } })).submit()
        expect(saved[1]).toMatchObject({ method: 'patch', url: '/customers.update/9' })
    })
})

// ══════════════════════════════════════════════════════════════════
//  SETTINGS
// ══════════════════════════════════════════════════════════════════
const stProps = (extra = {}) => ({ breeds: [{ id: 1, name_en: 'Holstein', name_ar: 'هولشتاين' }], templates: [{ id: 5, name_en: 'Oxy', name_ar: 'أوكسي', category: 'medicine' }], ...extra })

describe('Settings — breeds', () => {
    test('start with the lists from the server; tab counts follow', () => {
        const w = open(Settings, stProps())
        expect(state(w).tabs.map((t) => [t.key, t.count])).toEqual([['breeds', 1], ['templates', 1]])
    })

    test('adding opens a blank row, posts both names, closes on success, keeps errors on refusal', () => {
        const w = open(Settings, stProps())
        state(w).startAddBreed()
        Object.assign(state(w).breedForm, { name_en: 'Angus', name_ar: 'أنجوس' })
        state(w).submitBreed()
        expect(router.post.mock.calls[0][0]).toBe('/settings.breeds.store')
        expect(router.post.mock.calls[0][1]).toEqual({ name_en: 'Angus', name_ar: 'أنجوس' })
        router.post.mock.calls[0][2].onError({ name_en: 'Exists' })
        expect(state(w).breedErrors).toEqual({ name_en: 'Exists' })
        router.post.mock.calls[0][2].onSuccess()
        expect([state(w).addingBreed, state(w).breedForm]).toEqual([false, { name_en: '', name_ar: '' }])
    })

    test('editing loads the row and patches that breed; cancel stops editing', () => {
        const w = open(Settings, stProps())
        state(w).startEditBreed({ id: 1, name_en: 'Holstein', name_ar: null })
        expect([state(w).editingBreedId, state(w).breedEditForm]).toEqual([1, { name_en: 'Holstein', name_ar: '' }])
        state(w).saveBreed({ id: 1 })
        expect(router.patch.mock.calls[0][0]).toBe('/settings.breeds.update/1')
        router.patch.mock.calls[0][2].onSuccess()
        expect(state(w).editingBreedId).toBeNull()
        state(w).startEditBreed({ id: 1 }); state(w).cancelEditBreed()
        expect(state(w).editingBreedId).toBeNull()
    })

    test('starting to add closes any open edit (and the reverse)', () => {
        const w = open(Settings, stProps())
        state(w).startEditBreed({ id: 1 })
        state(w).startAddBreed()
        expect([state(w).editingBreedId, state(w).addingBreed]).toEqual([null, true])
        state(w).startEditBreed({ id: 1 })
        expect(state(w).addingBreed).toBe(false)
    })

    test('activate / deactivate patches that breed', () => {
        const w = open(Settings, stProps())
        state(w).toggleBreed({ id: 1 })
        expect(router.patch.mock.calls[0][0]).toBe('/settings.breeds.toggle-active/1')
    })

    test('delete asks with the breed’s name (Arabic in Arabic), then deletes the right kind', async () => {
        const w = open(Settings, stProps())
        state(w).confirmDeleteBreed({ id: 1, name_en: 'Holstein', name_ar: 'هولشتاين' })
        expect(state(w).deleteConfirm).toMatchObject({ show: true, type: 'breed', id: 1, message: 'Are you sure you want to delete breed "Holstein"?' })
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/settings.breeds.destroy/1')
        expect(state(w).deleteConfirm.show).toBe(false)
        useLocale().setLocale('ar'); await nextTick()
        state(w).confirmDeleteBreed({ id: 1, name_en: 'Holstein', name_ar: 'هولشتاين' })
        expect(state(w).deleteConfirm.message).toContain('هولشتاين')
    })
})

describe('Settings — inventory templates', () => {
    test('adding posts name, name and category; success clears', () => {
        const w = open(Settings, stProps())
        state(w).startAddTemplate()
        Object.assign(state(w).templateForm, { name_en: 'Vit', name_ar: 'ف', category: 'vaccine' })
        state(w).submitTemplate()
        expect(router.post.mock.calls[0]).toEqual(['/settings.item-templates.store', { name_en: 'Vit', name_ar: 'ف', category: 'vaccine' }, expect.any(Object)])
        router.post.mock.calls[0][2].onSuccess()
        expect(state(w).templateForm).toEqual({ name_en: '', name_ar: '', category: '' })
    })

    test('editing loads the row (names may be empty) and patches that template', () => {
        const w = open(Settings, stProps())
        state(w).startEditTemplate({ id: 5, name_en: 'Oxy', category: 'medicine' })
        expect(state(w).templateEditForm).toEqual({ name_en: 'Oxy', name_ar: '', category: 'medicine' })
        state(w).saveTemplate({ id: 5 })
        expect(router.patch.mock.calls[0][0]).toBe('/settings.item-templates.update/5')
        state(w).toggleTemplate({ id: 5 })
        expect(router.patch.mock.calls[1][0]).toBe('/settings.item-templates.toggle-active/5')
    })

    test('deleting a template uses the template route', () => {
        const w = open(Settings, stProps())
        state(w).confirmDeleteTemplate({ id: 5, name_en: 'Oxy' })
        expect(state(w).deleteConfirm.message).toBe('Are you sure you want to delete template "Oxy"?')
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/settings.item-templates.destroy/5')
    })

    test('category words and colours; unknown as is', async () => {
        const w = open(Settings, stProps())
        expect([state(w).categoryLabel('vaccine'), state(w).categoryLabel('zzz'), state(w).categoryBadgeClass('feed'), state(w).categoryBadgeClass('zzz')])
            .toEqual(['Vaccine', 'zzz', 'cv-badge-green', 'cv-badge-muted'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).categoryLabel('feed')).toBe('علف')
    })

    test('view needs super admin or the "view settings" permission', () => {
        asUser([], false)
        expect(state(open(Settings, stProps())).canView).toBe(false)
        asUser(['view settings'], false)
        expect(state(open(Settings, stProps())).canView).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  COMPANIES
// ══════════════════════════════════════════════════════════════════
const co = (id, over = {}) => ({ id, name_en: `Company ${id}`, name_ar: null, is_active: true, subscription_ends_at: null, ...over })
const coIdx = (companies = [], extra = {}) => ({ companies, warningDays: 30, activeCompanyId: null, ...extra })

describe('Companies — subscription status (today = 15 June 2026, warning = 30 days)', () => {
    const sub = (ends) => state(open(CoIndex, coIdx())).subStatus(co(1, { subscription_ends_at: ends }))
    const label = (ends) => state(open(CoIndex, coIdx())).subLabel(co(1, { subscription_ends_at: ends }))

    test.each([
        [null, 'none'], ['2026-06-14', 'expired'], ['2026-06-15', 'expiring'], ['2026-07-15', 'expiring'], ['2026-07-16', 'active'],
    ])('ends %s → %s', (ends, status) => expect(sub(ends)).toBe(status))

    test.each([
        [null, 'Unrestricted'], ['2026-06-10', 'Expired 5d ago'], ['2026-06-15', 'Expires today'], ['2026-06-16', '1 day left'],
        ['2026-06-20', '5 days left'], ['2026-07-15', '30 days left'], ['2026-07-16', '1 month left'], ['2026-09-13', '3 months left'],
    ])('ends %s → "%s"', (ends, text) => expect(label(ends)).toBe(text))

    test('the warning period is the server’s setting', () => {
        const w = open(CoIndex, coIdx([], { warningDays: 7 }))
        expect(state(w).subStatus(co(1, { subscription_ends_at: '2026-06-22' }))).toBe('expiring')
        expect(state(w).subStatus(co(1, { subscription_ends_at: '2026-06-23' }))).toBe('active')
    })
})

describe('Companies — search and filters', () => {
    const list = [
        co(1, { name_en: 'Delta Farms', country: 'Egypt', email: 'info@delta.com' }),
        co(2, { name_en: 'Nile', name_ar: 'النيل', is_active: false, subscription_ends_at: '2026-06-01' }),
        co(3, { name_en: 'Giza', subscription_ends_at: '2026-06-20' }),
        co(4, { name_en: 'Aswan', subscription_ends_at: '2026-12-01' }),
    ]
    const ids = (w) => state(w).filtered.map((c) => c.id)

    test('search in name (either language), country and email', () => {
        const w = open(CoIndex, coIdx(list))
        state(w).search = 'delta'; expect(ids(w)).toEqual([1])
        state(w).search = 'نيل';   expect(ids(w)).toEqual([2])
        state(w).search = 'egypt'; expect(ids(w)).toEqual([1])
        state(w).search = 'info@'; expect(ids(w)).toEqual([1])
    })

    test('by status and by subscription', () => {
        const w = open(CoIndex, coIdx(list))
        state(w).filterStatus = 'inactive'; expect(ids(w)).toEqual([2])
        state(w).filterStatus = 'active';   expect(ids(w)).toEqual([1, 3, 4])
        state(w).filterStatus = ''
        state(w).filterSubscription = 'expired';  expect(ids(w)).toEqual([2])
        state(w).filterSubscription = 'expiring'; expect(ids(w)).toEqual([3])
        state(w).filterSubscription = 'active';   expect(ids(w)).toEqual([4])
    })
})

describe('Companies — enter, delete, copy', () => {
    test('enter and exit post to their routes; activate patches', () => {
        const w = open(CoIndex, coIdx())
        state(w).enterCompany({ id: 3 }); state(w).exitCompany(); state(w).toggleActive({ id: 3 })
        expect([router.post.mock.calls[0][0], router.post.mock.calls[1][0], router.patch.mock.calls[0][0]])
            .toEqual(['/companies.enter/3', '/companies.exit', '/companies.toggle-active/3'])
    })

    test('deleting a company needs its name typed (any case, spaces ignored); nothing is sent before that', () => {
        const w = open(CoIndex, coIdx())
        state(w).confirmDelete(co(5, { name_en: 'Delta Farms' }))
        expect(state(w).canConfirmDelete).toBe(false)
        state(w).executeDelete()
        expect(router.delete).not.toHaveBeenCalled()
        state(w).deleteConfirmText = '  delta FARMS '
        expect(state(w).canConfirmDelete).toBe(true)
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/companies.destroy/5')
        router.delete.mock.calls[0][1].onFinish()
        expect([state(w).deleteLoading, state(w).deleteTarget]).toEqual([false, null])
    })

    test('a partly typed name is not enough; reopening clears the typed text', () => {
        const w = open(CoIndex, coIdx())
        state(w).confirmDelete(co(5, { name_en: 'Delta Farms' }))
        state(w).deleteConfirmText = 'Delta'
        expect(state(w).canConfirmDelete).toBe(false)
        state(w).confirmDelete(co(6, { name_en: 'Nile' }))
        expect(state(w).deleteConfirmText).toBe('')
    })

    test('a company with only an Arabic name is confirmed by that name', () => {
        const w = open(CoIndex, coIdx())
        state(w).confirmDelete({ id: 7, name_en: '', name_ar: 'النيل' })
        state(w).deleteConfirmText = 'النيل'
        expect(state(w).canConfirmDelete).toBe(true)
    })

    test('copy to dev: success shows the server’s message and frees the button', async () => {
        axios.post.mockResolvedValue({ data: { message: 'Copied 12 tables' } })
        const w = open(CoIndex, coIdx())
        state(w).copyToDev(co(3))
        await state(w).executeCopyToDev()
        expect(axios.post.mock.calls[0][0]).toBe('/companies.copy-to-dev/3')
        expect(state(w).resultModal).toEqual({ show: true, type: 'success', message: 'Copied 12 tables' })
        expect([state(w).copyLoadingCompanyId, state(w).copyConfirmTarget]).toEqual([null, null])
    })

    test('copy to dev: failure shows the server’s reason, else a default', async () => {
        axios.post.mockRejectedValueOnce({ response: { data: { message: 'Dev DB offline' } } })
        const w = open(CoIndex, coIdx())
        state(w).copyToDev(co(3)); await state(w).executeCopyToDev()
        expect(state(w).resultModal).toEqual({ show: true, type: 'error', message: 'Dev DB offline' })
        axios.post.mockRejectedValueOnce(new Error('x'))
        state(w).copyToDev(co(3)); await state(w).executeCopyToDev()
        expect(state(w).resultModal.message).toBe('Failed to copy company data to dev.')
        state(w).closeResultModal()
        expect(state(w).resultModal.show).toBe(false)
    })

    test('with nothing chosen, copy does nothing; initials; avatar colours repeat every six', async () => {
        const w = open(CoIndex, coIdx())
        await state(w).executeCopyToDev()
        expect(axios.post).not.toHaveBeenCalled()
        expect([state(w).initials({ name_en: 'Delta Farms Egypt' }), state(w).avatarGrad({ id: 7 }), state(w).formatDate(null)]).toEqual(['DF', state(w).avatarGrad({ id: 1 }), '—'])
    })
})

describe('Company form', () => {
    test('a new company: Cattle ERP on, Analysis & Planning off, standalone accounting, EGP', () => {
        const w = open(CoForm, { mode: 'create' })
        expect(state(w).form).toMatchObject({ currency: 'EGP', accounting_mode: 'standalone', fiscal_year_start_month: 1 })
        expect([state(w).form.products.cattle_erp.enabled, state(w).form.products.cattle_ap.enabled]).toEqual([true, false])
    })

    test('save: create posts with file upload on; edit posts _method PUT to that company', () => {
        state(open(CoForm, { mode: 'create' })).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/companies.store' })
        expect(saved[0].options.forceFormData).toBe(true)
        state(open(CoForm, { mode: 'edit', company: { id: 4 } })).submit()
        expect(saved[1]).toMatchObject({ method: 'post', url: '/companies.update/4' })
        expect(saved[1].data._method).toBe('PUT')
    })

    test.each([
        [null, null],
        ['2026-06-14', ['Expired 1 days ago', 'danger']],
        ['2026-06-15', ['Expires today', 'danger']],
        ['2026-06-16', ['1 days remaining', 'warning']],
        ['2026-06-29', ['14 days remaining', 'warning']],
        ['2026-06-30', ['15 days remaining', 'success']],
    ])('product ends %s → %j', (ends, expected) => {
        const w = open(CoForm, { mode: 'create' })
        state(w).form.products.cattle_erp.ends_at = ends
        const r = state(w).expiryOf('cattle_erp')
        expect(r ? [r.label, r.type] : null).toEqual(expected)
    })

    test('a product that is switched off has no expiry line', () => {
        const w = open(CoForm, { mode: 'create' })
        state(w).form.products.cattle_ap.ends_at = '2026-07-01'
        expect(state(w).expiryOf('cattle_ap')).toBeNull()
    })

    test('user seats: none → no bar; 3 of 10 = 30 %; 12 of 10 = 100 % and over', () => {
        const w = open(CoForm, { mode: 'edit', company: { id: 1, users_count: 3 } })
        expect(state(w).quotaInfo).toBeNull()
        state(w).form.max_users = 10
        expect(state(w).quotaInfo).toEqual({ used: 3, cap: 10, pct: 30, over: false })
        state(w).form.max_users = 2
        expect(state(w).quotaInfo).toEqual({ used: 3, cap: 2, pct: 100, over: true })
    })

    test('logo can be picked and removed', () => {
        vi.stubGlobal('URL', { createObjectURL: () => 'blob:logo' })
        const w = open(CoForm, { mode: 'create' })
        state(w).onLogoChange({ target: { files: [{ name: 'l.png' }] } })
        expect([state(w).form.logo.name, state(w).logoPreview]).toEqual(['l.png', 'blob:logo'])
        state(w).clearLogo()
        expect([state(w).form.logo, state(w).logoPreview]).toEqual([null, null])
        expect(state(w).initials({ name_en: 'Nile Delta' })).toBe('ND')
        expect(state(w).initials(null)).toBe('?')
    })
})

// ══════════════════════════════════════════════════════════════════
//  LOTS
// ══════════════════════════════════════════════════════════════════
const lot = (id, over = {}) => ({ id, name: `Lot ${id}`, lot_number: `LN-${id}`, pen: 'P1', status: 'active', ...over })

describe('Lots list', () => {
    test('search in name, number, pen; counters by status', () => {
        const w = open(LotIndex, { lots: [lot(1), lot(2, { pen: 'Barn Z', status: 'completed' }), lot(3, { status: 'archived', name: 'Winter' })] })
        state(w).search = 'barn'; expect(state(w).filteredLots.map((l) => l.id)).toEqual([2])
        state(w).search = 'ln-3'; expect(state(w).filteredLots.map((l) => l.id)).toEqual([3])
        state(w).search = 'WINTER'; expect(state(w).filteredLots.map((l) => l.id)).toEqual([3])
        expect(state(w).stats).toEqual({ total: 3, active: 1, completed: 1, archived: 1 })
    })

    test('server filters leave empty ones out', () => {
        const w = open(LotIndex, { filters: { status: 'active' } })
        state(w).applyServerFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: undefined, status: 'active' })
    })

    test('delete asks first, sends that lot, closes whatever happens; cancel forgets', () => {
        const w = open(LotIndex, {})
        state(w).confirmDelete(lot(4)); state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/lots.destroy/4')
        router.delete.mock.calls[0][1].onFinish()
        expect([state(w).showDeleteModal, state(w).deleteTarget]).toEqual([false, null])
    })

    test.each([
        ['2026-06-14', '1d overdue', 'days-overdue'],
        ['2026-06-15', 'Today', 'days-ok'],
        ['2026-06-25', '10d left', 'days-soon'],
        ['2026-06-29', '14d left', 'days-soon'],
        ['2026-06-30', '15d left', 'days-ok'],
    ])('planned sale %s → "%s" (%s)', (date, text, cls) => {
        const w = open(LotIndex, {})
        expect(state(w).daysLabel({ target_sale_date: date })).toBe(text)
        expect(state(w).daysClass({ target_sale_date: date })).toBe(date === '2026-06-15' ? 'days-soon' : cls)
    })

    test('no planned date → no label', () => {
        const w = open(LotIndex, {})
        expect([state(w).daysLabel({}), state(w).daysClass({})]).toEqual([null, ''])
    })

    test('words, colours, farm label', async () => {
        const w = open(LotIndex, {})
        expect([state(w).statusLabel('archived'), state(w).lotBadgeClass('completed'), state(w).cardStripeClass('?'), state(w).farmLabel({}), state(w).formatDate(null)])
            .toEqual(['Archived', 'cv-badge cv-badge-lot-completed', 'cv-card cv-card-stripe-muted', '—', '—'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).daysLabel({ target_sale_date: '2026-06-25' })).toContain('10')
    })
})

describe('Lot form and page', () => {
    test('a new lot starts active; edit mode when a lot is given; save routes', () => {
        const w = open(LotForm, { farms: [] })
        expect([state(w).isEdit, state(w).form.status]).toEqual([false, 'active'])
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/lots.store' })
        const e = open(LotForm, { farms: [], lot: { id: 6, name: 'Summer', lot_number: 'X1', target_sale_date: '2026-09-01' } })
        expect(state(e).isEdit).toBe(true)
        expect(state(e).form.target_sale_date).toBe('2026-09-01')
        state(e).submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/lots.update/6' })
    })

    test('card preview', () => {
        const w = open(LotForm, { farms: [] })
        expect([state(w).previewName, state(w).previewNumber]).toEqual(['New Lot', ''])
        Object.assign(state(w).form, { name: 'Summer', lot_number: 'X1' })
        expect([state(w).previewName, state(w).previewNumber]).toEqual(['Summer', '#X1'])
    })

    test('lot page: active head count, note in the user’s language with fallback, words', async () => {
        const w = open(LotShow, { lot: { animals: [{ status: 'active' }, { status: 'sold' }, { status: 'active' }], notes_en: 'EN note', notes_ar: null } })
        expect([state(w).activeCount, state(w).note]).toEqual([2, 'EN note'])
        expect([state(w).statusLabel('completed'), state(w).statusBadge('active'), state(w).animalStatus('sold'), state(w).animalBadge('reserved'), state(w).animalBadge('?')])
            .toEqual(['Completed', 'cv-badge-green', 'Sold', 'cv-badge-amber', 'cv-badge-neutral'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).note).toBe('EN note')                      // no Arabic note → English shown
        expect(state(open(LotShow, { lot: {} })).activeCount).toBe(0)
    })
})

// ══════════════════════════════════════════════════════════════════
//  FARMS
// ══════════════════════════════════════════════════════════════════
const farm = (id, over = {}) => ({ id, company_id: 1, name_en: `Farm ${id}`, name_ar: null, city: '', region: '', country: '', is_active: true, ...over })

describe('Farms list', () => {
    const list = [farm(1, { name_en: 'North Ranch', city: 'Giza' }), farm(2, { name_ar: 'مزرعة النيل', company_id: 2, is_active: false, region: 'Delta' }), farm(3, { name_en: 'South' })]
    const ids = (w) => state(w).filtered.map((f) => f.id)

    test('search: name in either language, city, region', () => {
        const w = open(FarmIndex, { farms: list })
        state(w).search = 'ranch'; expect(ids(w)).toEqual([1])
        state(w).search = 'النيل'; expect(ids(w)).toEqual([2])
        state(w).search = 'giza';  expect(ids(w)).toEqual([1])
        state(w).search = 'delta'; expect(ids(w)).toEqual([2])
    })

    test('company filter (the select gives text) and status filter', () => {
        const w = open(FarmIndex, { farms: list })
        state(w).filterCompany = '2'; expect(ids(w)).toEqual([2])
        state(w).filterCompany = ''
        state(w).filterStatus = 'inactive'; expect(ids(w)).toEqual([2])
        state(w).filterStatus = 'active';   expect(ids(w)).toEqual([1, 3])
    })

    test('names follow the user’s language set on the account', () => {
        asUser([], true, { language: 'ar' })
        const w = open(FarmIndex, { farms: list })
        expect([state(w).isRtl, state(w).farmName(list[1]), state(w).farmName(list[0])]).toEqual([true, 'مزرعة النيل', 'North Ranch'])
        expect(state(w).initials(list[1])).toBe('ما')
    })

    test('location text, company name, initials, activate and delete', () => {
        const w = open(FarmIndex, { farms: list })
        expect(state(w).locationLabel({ city: 'Giza', region: '', country: 'Egypt' })).toBe('Giza, Egypt')
        expect(state(w).locationLabel({})).toBe('—')
        expect(state(w).companyName({})).toBe('—')
        expect(state(w).companyName({ company: { name_en: 'Delta' } })).toBe('Delta')
        expect(state(w).initials(list[0])).toBe('NR')
        state(w).toggleActive({ id: 3 })
        expect(router.patch.mock.calls[0][0]).toBe('/farms.toggle-active/3')
        state(w).doDelete()
        expect(router.delete).not.toHaveBeenCalled()
        state(w).openDelete({ id: 3 }); state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/farms.destroy/3')
        router.delete.mock.calls[0][1].onFinish()
        expect([state(w).deleting, state(w).confirmDelete]).toEqual([false, null])
    })

    test('manage buttons need "edit farms"', () => {
        asUser(['edit farms'])
        expect(state(open(FarmIndex, { farms: [] })).canManage).toBe(true)
    })
})

describe('Farm form', () => {
    test('a company user can open the form: their company is filled in (this used to crash)', () => {
        asUser(['create farms'], false)
        const w = open(FarmForm, { mode: 'create', myCompanyId: 7, companies: [] })
        expect(state(w).form.company_id).toBe(7)
    })

    test('save: create posts; edit PUTs that farm; activate patches then flips the switch', () => {
        const w = open(FarmForm, { mode: 'create' })
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/farms.store' })
        const e = open(FarmForm, { mode: 'edit', farm: { id: 5, is_active: true } })
        state(e).submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/farms.update/5' })
        state(e).toggleActive()
        router.patch.mock.calls[0][2].onSuccess()
        expect(state(e).form.is_active).toBe(false)
        state(e).deleteFarm()
        expect(router.delete.mock.calls[0][0]).toBe('/farms.destroy/5')
    })

    test('delete button only when editing and allowed', () => {
        asUser(['delete farms'], false)
        expect(state(open(FarmForm, { mode: 'create' })).canDelete).toBe(false)
        expect(state(open(FarmForm, { mode: 'edit', farm: { id: 1 } })).canDelete).toBe(true)
    })

    test('page titles', () => {
        expect(state(open(FarmForm, { mode: 'create' })).pageTitle).toBe('Add New Farm')
        expect(state(open(FarmForm, { mode: 'edit', farm: { id: 1 } })).pageTitle).toBe('Edit Farm')
    })

    test('farm page: users and numbers', async () => {
        const w = open(FarmShow, { farm: { notes_en: 'E', notes_ar: 'ع' } })
        expect([state(w).userName({ name_en: 'Sara', name_ar: 'سارة' }), state(w).userName({ email: 'a@b.c' }), state(w).num(1234.567), state(w).num(null), state(w).note]).toEqual(['Sara', 'a@b.c', '1,234.57', '—', 'E'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).note).toBe('ع')
    })
})

// ══════════════════════════════════════════════════════════════════
//  FIXED ASSETS — list
// ══════════════════════════════════════════════════════════════════
const aIdx = () => ({ assets: { data: [] }, farms: [], filters: {}, summary: {} })

describe('Fixed assets list', () => {
    test.each([[0, 10000, 0], [5000, 10000, 50], [3333, 10000, 33], [20000, 10000, 100]])('depreciated %s of %s → %s %%', (acc, base, pct) => {
        expect(state(open(AssetIndex, aIdx())).depPct({ accumulated_depreciation: acc, depreciable_base: base })).toBe(pct)
    })

    test('nothing to depreciate (land, or zero base) shows a full bar', () => {
        const w = open(AssetIndex, aIdx())
        expect([state(w).depPct({ depreciable_base: 0 }), state(w).depPct({})]).toEqual([100, 100])
    })

    test('bar colour: green below 70, amber from 70, blue at 100', () => {
        const w = open(AssetIndex, aIdx())
        expect([state(w).depBarColor(69), state(w).depBarColor(70), state(w).depBarColor(99), state(w).depBarColor(100)])
            .toEqual(['var(--cv-green)', 'var(--cv-amber)', 'var(--cv-amber)', 'var(--cv-blue)'])
    })

    test('short money: 1,500,000 → 1.5M; 2,500 → 2.5K; 999 → 999; Arabic suffixes', async () => {
        const w = open(AssetIndex, aIdx())
        expect([state(w).fmtShort(1500000), state(w).fmtShort(2500), state(w).fmtShort(999), state(w).fmtShort(null)]).toEqual(['1.5M', '2.5K', '999', '0'])
        expect(state(w).fmt(1234567)).toBe('1,234,567')
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).fmtShort(1500000)).toBe('1.5 م')
        expect(state(w).fmtShort(2500)).toBe('2.5 ك')
    })

    test('filters: empty ones left out; reset clears and searches', () => {
        const w = open(AssetIndex, { ...aIdx(), filters: { category: 'land' } })
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: undefined, category: 'land', status: undefined })
        state(w).resetFilters()
        expect(router.get.mock.calls[1][1]).toEqual({ farm_id: undefined, category: undefined, status: undefined })
    })

    test('delete asks first, closes whatever happens; nothing chosen → nothing sent', () => {
        const w = open(AssetIndex, aIdx())
        state(w).doDelete()
        expect(router.delete).not.toHaveBeenCalled()
        state(w).confirmDelete({ id: 6 }); state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/fixed-assets.destroy/6')
        router.delete.mock.calls[0][1].onFinish()
        expect([state(w).deleting, state(w).deleteTarget]).toEqual([false, null])
    })

    test('words and colours: category, status, method; unknown as is', async () => {
        const w = open(AssetIndex, aIdx())
        expect([state(w).categoryLabel('vehicle'), state(w).categoryLabel('zzz'), state(w).statusLabel('fully_depreciated'), state(w).statusBadgeClass('impaired'), state(w).stripeClass('?'), state(w).methodLabel('declining_balance'), state(w).categoryGradient('zzz')])
            .toEqual(['Vehicle', 'zzz', 'Fully Dep.', 'cv-badge-amber', 'cv-card-stripe-muted', 'Declining Balance', state(w).categoryGradient('other')])
        useLocale().setLocale('ar'); await nextTick()
        expect([state(w).categoryLabel('land'), state(w).methodLabel('none')]).toEqual(['أرض', 'لا يوجد'])
    })

    test('permissions use "fixed_assets"', () => {
        asUser(['create fixed_assets'])
        expect(state(open(AssetIndex, aIdx())).canCreate).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  FEED MIXING
// ══════════════════════════════════════════════════════════════════
describe('Feed mixing — list', () => {
    test('filters start from the server; changing sends both', () => {
        const w = open(MixIndex, { filters: { status: 'draft' } })
        expect(state(w).filterState).toEqual({ status: 'draft', farm_id: '' })
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ status: 'draft', farm_id: '' })
    })

    test('numbers, names and colours', async () => {
        const w = open(MixIndex, {})
        expect([state(w).fmtNum(1234.5), state(w).fmtNum(null), state(w).fmtNum(3, 0), state(w).pick('Corn', ''), state(w).pick('', 'ذرة')]).toEqual(['1,234.50', '—', '3', 'Corn', 'ذرة'])
        expect([state(w).badgeClass('completed'), state(w).badgeClass('in_progress'), state(w).badgeClass('?')]).toEqual(['cv-badge-green', 'cv-badge-amber', 'cv-badge-neutral'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).pick('Corn', 'ذرة')).toBe('ذرة')
        expect(state(w).t.title).toBe('خلط الأعلاف')
    })

    test('delete: nothing chosen → nothing sent; success path frees the button', () => {
        const w = open(MixIndex, {})
        state(w).doDelete()
        expect(router.delete).not.toHaveBeenCalled()
        state(w).deleteTarget = { id: 3 }; state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/feed.mixing.destroy/3')
        router.delete.mock.calls[0][1].onFinish()
        expect([state(w).deleting, state(w).deleteTarget]).toEqual([false, null])
    })
})

const mixItems = [
    { id: 1, unit: 'kg', stocks: [{ location_id: 10, qty: 500, unit_cost: 4.5 }, { location_id: 11, qty: 50, unit_cost: 5 }] },
    { id: 2, unit: 'kg', stocks: [{ location_id: 10, qty: 100, unit_cost: 12 }] },
    { id: 3, unit: 'bag', stocks: [{ location_id: 10, qty: 20, unit_cost: 100 }] },
    { id: 9, unit: 'kg', stocks: [] },
]
const mf = (extra = {}) => ({ mode: 'create', farms: [{ id: 1 }, { id: 2 }], locations: [], items: mixItems, mixItems: [], ...extra })

describe('Feed mixing — form: stock and cost per line', () => {
    test('a single farm is chosen for you; a new batch starts today with one empty line', () => {
        const one = open(MixForm, mf({ farms: [{ id: 5 }] }))
        expect(state(one).form.farm_id).toBe(5)
        const w = open(MixForm, mf())
        expect([state(w).form.farm_id, state(w).form.start_date, state(w).form.lines]).toEqual(['', '2026-06-15', [{ item_id: '', qty: '' }]])
    })

    test('stock shown is the one at the chosen location', () => {
        const w = open(MixForm, mf())
        expect(state(w).stockFor(1)).toBeNull()                                 // no location yet
        state(w).form.location_id = 11
        expect(state(w).stockFor(1)).toEqual({ location_id: 11, qty: 50, unit_cost: 5 })
        expect(state(w).stockFor(2)).toBeNull()                                 // not stocked there
        expect(state(w).stockFor(99)).toBeNull()
    })

    test('cost of a line = quantity × stock cost; 100 kg × 4.50 = 450', () => {
        const w = open(MixForm, mf())
        state(w).form.location_id = 10
        expect(state(w).lineCost({ item_id: 1, qty: 100 })).toBe(450)
        expect(state(w).lineCost({ item_id: 1, qty: '' })).toBe(0)
        expect(state(w).lineCost({ item_id: 9, qty: 5 })).toBe(0)
    })

    test('"more than available" only when the quantity is above the stock', () => {
        const w = open(MixForm, mf())
        state(w).form.location_id = 10
        expect([state(w).overStock({ item_id: 2, qty: 100 }), state(w).overStock({ item_id: 2, qty: 100.5 }), state(w).overStock({ item_id: 2, qty: '' })]).toEqual([false, true, false])
    })

    test('totals: weight counts only items kept in kg; cost adds every line', () => {
        const w = open(MixForm, mf())
        state(w).form.location_id = 10
        state(w).form.lines = [{ item_id: 1, qty: 100 }, { item_id: 2, qty: 20 }, { item_id: 3, qty: 2 }]
        expect(state(w).totalKg).toBe(120)                                      // the 2 bags are not kg
        expect(state(w).totalCost).toBe(890)                                    // 450 + 240 + 200
    })

    test('the pick list hides the finished mix and items already used on another line', () => {
        const w = open(MixForm, mf())
        state(w).form.output_item_id = 9
        state(w).form.lines = [{ item_id: 1, qty: '' }, { item_id: '', qty: '' }]
        expect(state(w).optionsFor(0).map((i) => i.id)).toEqual([1, 2, 3])      // own pick stays, 9 hidden
        expect(state(w).optionsFor(1).map((i) => i.id)).toEqual([2, 3])         // 1 is taken above
    })

    test('lines: add, remove; removing the last line leaves one empty line', () => {
        const w = open(MixForm, mf())
        state(w).addLine()
        expect(state(w).form.lines).toHaveLength(2)
        state(w).form.lines[0] = { item_id: 1, qty: 5 }
        state(w).removeLine(1)
        state(w).removeLine(0)
        expect(state(w).form.lines).toEqual([{ item_id: '', qty: '' }])
    })
})

describe('Feed mixing — form: saving and copying', () => {
    test('save: create posts; edit PUTs the draft', () => {
        state(open(MixForm, mf())).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/feed.mixing.store' })
        state(open(MixForm, mf({ mode: 'edit', batch: { id: 4, farm_id: 1, lines: [{ item_id: 1, qty: 3 }] } }))).submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/feed.mixing.update/4' })
    })

    test('editing starts from the batch lines and its dates', () => {
        const w = open(MixForm, mf({ mode: 'edit', batch: { id: 4, farm_id: 1, location_id: 10, reference: 'MX-1', start_date: '2026-05-01', lines: [{ item_id: 1, qty: 3 }] } }))
        expect(state(w).form).toMatchObject({ reference: 'MX-1', start_date: '2026-05-01', location_id: 10, lines: [{ item_id: 1, qty: 3 }] })
        expect(state(w).isEdit).toBe(true)
    })

    test('copying keeps farm, location, mix and lines, but not the reference or the date', () => {
        const w = open(MixForm, mf({ copy: { farm_id: 1, location_id: 10, output_item_id: 9, reference: 'OLD', start_date: '2026-01-01', lines: [{ item_id: 1, qty: 3, extra: 'x' }] } }))
        expect(state(w).form).toMatchObject({ farm_id: 1, location_id: 10, output_item_id: 9, reference: '', start_date: '2026-06-15', lines: [{ item_id: 1, qty: 3 }] })
    })

    test('general messages come from lines, accounts and status errors only', () => {
        const w = open(MixForm, mf())
        state(w).form.errors = { lines: 'No lines', status: 'Wrong state', farm_id: 'ignored here' }
        expect(state(w).generalErrors).toEqual(['No lines', 'Wrong state'])
        expect(state(w).errorFor('farm_id')).toBe('ignored here')
    })

    test('numbers and words', async () => {
        const w = open(MixForm, mf())
        expect([state(w).fmt(1234.5), state(w).fmt(null), state(w).pick('a', 'ب')]).toEqual(['1,234.50', '0.00', 'a'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).pick('a', 'ب')).toBe('ب')
    })
})

const batch = (over = {}) => ({ id: 8, status: 'in_progress', total_cost: 1000, total_ingredient_kg: 400, ...over })

describe('Feed mixing — batch page', () => {
    test('cost per kg while finishing: 1,000 ÷ 380 kg = 2.6316; nothing typed → none', () => {
        const w = open(MixShow, { batch: batch(), today: '2026-06-15' })
        expect(state(w).previewCpk).toBeNull()
        state(w).finishQty = 380
        expect(state(w).previewCpk).toBeCloseTo(2.6316, 4)
        state(w).finishQty = 0
        expect(state(w).previewCpk).toBeNull()
    })

    test('a warning when the finished weight is above the ingredients (water added)', () => {
        const w = open(MixShow, { batch: batch(), today: '2026-06-15' })
        state(w).finishQty = 400; expect(state(w).moreThanIngredients).toBe(false)
        state(w).finishQty = 420; expect(state(w).moreThanIngredients).toBe(true)
        const none = open(MixShow, { batch: batch({ total_ingredient_kg: 0 }), today: '2026-06-15' })
        state(none).finishQty = 10
        expect(state(none).moreThanIngredients).toBe(false)
    })

    test('start patches the batch and frees the button', () => {
        const w = open(MixShow, { batch: batch({ status: 'draft' }), today: '2026-06-15' })
        state(w).startBatch()
        expect(router.patch.mock.calls[0][0]).toBe('/feed.mixing.start/8')
        expect(state(w).busy).toBe(true)
        router.patch.mock.calls[0][2].onFinish()
        expect(state(w).busy).toBe(false)
    })

    test('finish sends the weight and date (today by default) and closes on success', () => {
        const w = open(MixShow, { batch: batch(), today: '2026-06-15' })
        state(w).finishQty = 380
        state(w).doFinish()
        expect(router.patch.mock.calls[0][0]).toBe('/feed.mixing.finish/8')
        expect(router.patch.mock.calls[0][1]).toEqual({ finished_qty_kg: 380, finish_date: '2026-06-15' })
        router.patch.mock.calls[0][2].onSuccess()
        expect(state(w).finishOpen).toBe(false)
    })

    test('cancel sends today’s date; the window stays open if it fails', () => {
        const w = open(MixShow, { batch: batch(), today: '2026-06-15' })
        state(w).cancelOpen = true
        state(w).doCancel()
        expect(router.patch.mock.calls[0][0]).toBe('/feed.mixing.cancel/8')
        expect(router.patch.mock.calls[0][1]).toEqual({ cancel_date: '2026-06-15' })
        expect(state(w).cancelOpen).toBe(true)
        router.patch.mock.calls[0][2].onSuccess()
        expect(state(w).cancelOpen).toBe(false)
    })

    test('server messages are collected from the page errors', () => {
        setPageProps({ errors: { a: 'Not enough stock', b: '' } })
        const w = open(MixShow, { batch: batch(), today: '2026-06-15' })
        expect(state(w).serverErrors).toEqual(['Not enough stock'])
    })
})

// ══════════════════════════════════════════════════════════════════
//  FARM COST ALLOCATION
// ══════════════════════════════════════════════════════════════════
const alloc = (id, over = {}) => ({ id, status: 'draft', labor_estimated: '1000', ...over })

describe('Farm costs — list', () => {
    test('years offered: this year and four before', () => {
        expect(state(open(AllocIndex, {})).yearOptions).toEqual([2026, 2025, 2024, 2023, 2022])
    })

    test('filters: empty left out; clear searches empty', () => {
        const w = open(AllocIndex, { filters: { year: 2025 } })
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: undefined, year: 2025, status: undefined })
        state(w).clearFilters()
        expect(router.get.mock.calls[1][1]).toEqual({ farm_id: undefined, year: undefined, status: undefined })
    })

    test('labour difference while settling: actual 1,200 vs estimated 1,000 = +200; saved less = negative; blank = 0', () => {
        const w = open(AllocIndex, {})
        state(w).openSettleModal(alloc(1))
        expect(state(w).laborVariance).toBe(0)
        state(w).settleForm.labor_actual = '1200'; expect(state(w).laborVariance).toBe(200)
        state(w).settleForm.labor_actual = '900.5'; expect(state(w).laborVariance).toBe(-99.5)
    })

    test('posting asks first; success and failure both close the window', () => {
        const w = open(AllocIndex, {})
        state(w).confirmPost()
        expect(router.post).not.toHaveBeenCalled()
        state(w).openPostModal(alloc(3)); state(w).confirmPost()
        expect(router.post.mock.calls[0][0]).toBe('/farm-cost-allocations.post/3')
        expect(state(w).acting).toBe(true)
        router.post.mock.calls[0][2].onError()
        expect([state(w).acting, state(w).postTarget]).toEqual([false, null])
    })

    test('settling sends the actual labour and payment account; refusals are kept for display', () => {
        const w = open(AllocIndex, {})
        state(w).openSettleModal(alloc(4))
        Object.assign(state(w).settleForm, { labor_actual: '1100', payment_account_id: 9 })
        state(w).confirmSettle()
        expect(router.post.mock.calls[0][0]).toBe('/farm-cost-allocations.settle/4')
        expect(router.post.mock.calls[0][1]).toEqual({ labor_actual: '1100', payment_account_id: 9, overhead_actuals: {} })
        router.post.mock.calls[0][2].onError({ payment_account_id: 'Required' })
        expect([state(w).settleErrors, state(w).acting, state(w).settleTarget?.id]).toEqual([{ payment_account_id: 'Required' }, false, 4])
        router.post.mock.calls[0][2].onSuccess()
        expect(state(w).settleTarget).toBeNull()
    })

    test('opening settle starts blank', () => {
        const w = open(AllocIndex, {})
        state(w).settleForm.labor_actual = '5'; state(w).settleErrors = { a: 1 }
        state(w).openSettleModal(alloc(1))
        expect([state(w).settleForm, state(w).settleErrors]).toEqual([{ labor_actual: '', payment_account_id: '' }, {}])
    })

    test('delete asks first', () => {
        const w = open(AllocIndex, {})
        state(w).openDeleteModal(alloc(6)); state(w).confirmDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/farm-cost-allocations.destroy/6')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteTarget).toBeNull()
    })

    test('words, colours, money', async () => {
        const w = open(AllocIndex, {})
        expect([state(w).statusLabel('settled'), state(w).statusBadgeClass('posted'), state(w).stripeClass('locked'), state(w).stripeClass('?'), state(w).formatMoney(null), state(w).formatMoney(1234.5)])
            .toEqual(['Settled', 'cv-badge-info', 'cv-card-stripe-muted', '', '0', '1,234.50'])
        useLocale().setLocale('ar'); await nextTick()
        expect(state(w).statusLabel('draft')).toBe('مسودة')
    })
})

const types = [{ id: 1, name_en: 'Electricity', name_ar: 'كهرباء', accrued_account_code: '2271' }, { id: 2, name_en: 'Water', name_ar: 'مياه', accrued_account_code: '2272' }]
const FULL = { active_animal_count: 10, total_animal_days: 300, daily_rate: 33.33, rate_per_animal_day: 3.33, projected_per_animal_month: 100 }
const af = (extra = {}) => ({ mode: 'create', farms: [], fiscalYears: [], overheadTypes: types, paymentAccounts: [], ...extra })

describe('Farm costs — form', () => {
    test('a new allocation has one zero line per overhead type and this year', () => {
        const w = open(AllocForm, af())
        expect(state(w).form.overhead_lines).toEqual([{ overhead_type_id: 1, estimated_amount: 0 }, { overhead_type_id: 2, estimated_amount: 0 }])
        expect(state(w).form.year).toBe(2026)
    })

    test('an existing allocation starts from its own lines', () => {
        const w = open(AllocForm, af({ mode: 'edit', allocation: { id: 3, overhead_lines: [{ overhead_type_id: 2, estimated_amount: 75.5 }] } }))
        expect(state(w).form.overhead_lines).toEqual([{ overhead_type_id: 2, estimated_amount: 75.5 }])
    })

    test('years offered: next year back to four years ago', () => {
        expect(state(open(AllocForm, af())).yearOptions).toEqual([2027, 2026, 2025, 2024, 2023])
    })

    test('total overhead adds typed amounts; blanks count as 0: 100.50 + 200.25 = 300.75', () => {
        const w = open(AllocForm, af())
        state(w).form.overhead_lines[0].estimated_amount = '100.50'
        state(w).form.overhead_lines[1].estimated_amount = 200.25
        expect(state(w).totalOverhead).toBe(300.75)
        state(w).form.overhead_lines[1].estimated_amount = ''
        expect(state(w).totalOverhead).toBe(100.5)
    })

    test('type names and account codes', () => {
        const w = open(AllocForm, af())
        expect([state(w).overheadTypeNameEn(2), state(w).overheadTypeNameAr(1), state(w).overheadAccrualCode(1), state(w).overheadTypeNameEn(99)]).toEqual(['Water', 'كهرباء', '2271', ''])
    })

    test('money: 2 to 4 decimals; empty → 0.00', () => {
        const w = open(AllocForm, af())
        expect([state(w).formatMoney(1234.5), state(w).formatMoney(0.12345), state(w).formatMoney(null)]).toEqual(['1,234.50', '0.1235', '0.00'])
    })

    test('preview rates: needs farm, month, year and labour; asks the server and shows the answer', async () => {
        const f = vi.fn(async () => reply(FULL)); vi.stubGlobal('fetch', f)
        const w = open(AllocForm, af())
        await state(w).fetchPreview()
        expect(f).not.toHaveBeenCalled()
        Object.assign(state(w).form, { farm_id: 1, month: 6, labor_estimated: 1000 })
        await state(w).fetchPreview()
        expect(f.mock.calls[0][0]).toBe('/farm-cost-allocations.preview-rates?farm_id=1&month=6&year=2026&labor_estimated=1000')
        expect([state(w).preview, state(w).loadingPreview, state(w).previewError]).toEqual([FULL, false, false])
    })

    test('a failed preview shows the error state and clears the old answer', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => reply({}, false, 500)))
        const w = open(AllocForm, af())
        state(w).preview = FULL
        Object.assign(state(w).form, { farm_id: 1, month: 6, labor_estimated: 1000 })
        await state(w).fetchPreview()
        expect([state(w).previewError, state(w).preview]).toEqual([true, null])
    })

    test('typing labour waits 600 ms and asks once', async () => {
        vi.useRealTimers(); vi.useFakeTimers()
        const f = vi.fn(async () => reply(FULL)); vi.stubGlobal('fetch', f)
        const w = open(AllocForm, af())
        Object.assign(state(w).form, { farm_id: 1, month: 6, labor_estimated: 1 })
        state(w).onLaborChange(); vi.advanceTimersByTime(300)
        state(w).onLaborChange(); vi.advanceTimersByTime(599)
        expect(f).not.toHaveBeenCalled()
        vi.advanceTimersByTime(1)
        expect(f).toHaveBeenCalledTimes(1)
    })

    test('save: create posts; edit PUTs that allocation', () => {
        state(open(AllocForm, af())).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/farm-cost-allocations.store' })
        state(open(AllocForm, af({ mode: 'edit', allocation: { id: 8 } }))).submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/farm-cost-allocations.update/8' })
    })
})

describe('Farm costs — overhead types', () => {
    const ot = (extra = {}) => ({ types, accrualAccounts: [], varianceAccounts: [], ...extra })

    test('a new type opens blank and active', () => {
        const w = open(OverheadTypes, ot())
        state(w).form.name_en = 'old'
        state(w).openCreate()
        expect([state(w).form.name_en, state(w).form.is_active, state(w).editingType, state(w).showPanel]).toEqual(['', true, null, true])
    })

    test('creating sends the names (empty → nothing) and accounts; success closes, refusal keeps messages', () => {
        const w = open(OverheadTypes, ot())
        state(w).openCreate()
        Object.assign(state(w).form, { name_en: 'Fuel', name_ar: '', accrued_account_id: 5, variance_account_id: 6 })
        state(w).submitPanel()
        expect(router.post.mock.calls[0][0]).toBe('/farm-cost-allocations.overhead-types.store')
        expect(router.post.mock.calls[0][1]).toEqual({ name_en: 'Fuel', name_ar: null, accrued_account_id: 5, variance_account_id: 6, is_active: true })
        router.post.mock.calls[0][2].onError({ name_en: 'Taken' })
        expect([state(w).errors, state(w).saving, state(w).showPanel]).toEqual([{ name_en: 'Taken' }, false, true])
        router.post.mock.calls[0][2].onSuccess()
        expect(state(w).showPanel).toBe(false)
    })

    test('editing loads the type and PUTs that one', () => {
        const w = open(OverheadTypes, ot())
        state(w).openEdit({ id: 2, name_en: 'Water', name_ar: null, accrued_account_id: 5, variance_account_id: 6, is_active: false })
        expect(state(w).form).toMatchObject({ name_en: 'Water', name_ar: '', is_active: false })
        state(w).submitPanel()
        expect(router.put.mock.calls[0][0]).toBe('/farm-cost-allocations.overhead-types.update/2')
    })

    test('delete: success closes; refusal shows the server’s reason as a message', () => {
        const alert = vi.fn(); vi.stubGlobal('alert', alert)
        const w = open(OverheadTypes, ot())
        state(w).confirmDelete()
        expect(router.delete).not.toHaveBeenCalled()
        state(w).openDelete({ id: 1 }); state(w).confirmDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/farm-cost-allocations.overhead-types.destroy/1')
        router.delete.mock.calls[0][1].onError({ type: 'In use by 3 allocations' })
        expect(alert).toHaveBeenCalledWith('In use by 3 allocations')
        expect(state(w).deleteTarget).toBeNull()
        state(w).openDelete({ id: 1 }); state(w).confirmDelete()
        router.delete.mock.calls[1][1].onSuccess()
        expect(state(w).deleteTarget).toBeNull()
    })
})

// ══════════════════════════════════════════════════════════════════
//  DASHBOARD
// ══════════════════════════════════════════════════════════════════
const dash = (over = {}) => ({ dashboard: { operational: {}, financial: {}, alerts: {}, charts: {}, ...over }, farms: [], can_view_reports: false })

describe('Dashboard — bars and shares', () => {
    test('bars are scaled to the biggest value; tiny values still show (minimum 2 %)', () => {
        const w = open(Dashboard, dash({ charts: { monthly_revenue_cogs: [{ revenue: 1000, cogs: 250 }, { revenue: 500, cogs: 0 }] } }))
        expect(state(w).chartMax).toBe(1000)
        expect([state(w).barHeight(1000), state(w).barHeight(500), state(w).barHeight(250), state(w).barHeight(0)]).toEqual(['100%', '50%', '25%', '2%'])
    })

    test('empty chart: scale is 1 and nothing divides by zero', () => {
        const w = open(Dashboard, dash())
        expect(state(w).chartMax).toBe(1)
        expect(state(w).barHeight(0)).toBe('2%')
    })

    test('lot share of the herd: 30 + 10 head → 75 % and 25 %; no animals → 0', () => {
        const w = open(Dashboard, dash({ charts: { head_count_by_lot: [{ head_count: 30 }, { head_count: '10' }] } }))
        expect([state(w).lotTotal, state(w).lotPct(30), state(w).lotPct(10)]).toEqual([40, 75, 25])
        expect(state(open(Dashboard, dash())).lotPct(5)).toBe(0)
    })

    test('alert total adds the five alert kinds; missing ones count as 0', () => {
        const w = open(Dashboard, dash({ alerts: { lots_due_for_sale_30d: 2, vaccinations_due_7d: 3, animals_in_quarantine: 1, withdrawal_pending: 4, overdue_ap_invoices: 5, other: 99 } }))
        expect(state(w).totalAlerts).toBe(15)
        expect(state(open(Dashboard, dash({ alerts: { vaccinations_due_7d: 1 } }))).totalAlerts).toBe(1)
    })

    test('the old "slaughter due" alert no longer counts (it was renamed)', () => {
        expect(state(open(Dashboard, dash({ alerts: { slaughter_due_30d: 9 } }))).totalAlerts).toBe(0)
    })

    test.each([[null, 'blue'], [25, 'green'], [20, 'green'], [19.9, 'amber'], [0, 'amber'], [-0.1, 'red']])('margin %s → %s card', (pct, c) => {
        expect(state(open(Dashboard, dash())).marginCardClass(pct)).toBe(`cv-stat-card-${c}`)
    })
})

describe('Dashboard — numbers, language, farm', () => {
    test('numbers: whole by default, chosen decimals, percent one decimal, bad → dash', () => {
        const w = open(Dashboard, dash())
        expect([state(w).fmt(1234.6), state(w).fmt(1234.567, 2), state(w).fmt(null), state(w).fmt('abc'), state(w).fmtPct(12.345), state(w).fmtPct(null)])
            .toEqual(['1,235', '1,234.57', '—', '—', '12.3%', '—'])
        expect(state(w).fmtCurrency(1234567)).toContain('1,234,567')
        expect(state(w).fmtCurrency(undefined)).toBe('—')
    })

    test('the language comes from the signed-in user’s setting', () => {
        asUser([], true, { language: 'ar' })
        const w = open(Dashboard, dash())
        expect([state(w).isAr, state(w).t('Hello', 'مرحبا')]).toEqual([true, 'مرحبا'])
        asUser([], true, { language: 'en' })
        expect(state(open(Dashboard, dash())).t('Hello', 'مرحبا')).toBe('Hello')
    })

    test('choosing a farm reloads the dashboard for it; "all farms" sends empty', () => {
        const w = open(Dashboard, { ...dash(), active_farm: 3 })
        state(w).applyFarmFilter()
        expect(router.get.mock.calls[0][0]).toBe('/dashboard')
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: 3 })
        state(w).selectedFarm = ''
        state(w).applyFarmFilter()
        expect(router.get.mock.calls[1][1]).toEqual({ farm_id: '' })
    })

    test('"generated at" is blank when the server sent none', () => {
        expect(state(open(Dashboard, dash())).generatedAt).toBe('')
        expect(state(open(Dashboard, dash({ generated_at: '2026-06-15T10:00:00Z' }))).generatedAt).not.toBe('')
    })
})
