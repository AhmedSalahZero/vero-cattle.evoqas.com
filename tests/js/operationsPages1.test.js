// ══════════════════════════════════════════════════════════════════
//  operationsPages1.test.js   (batch 3b-1)
//
//    Procurement  / Index, CreateEdit, Show    (purchase orders)
//    Inventory    / Transactions               (receive, transfer, reverse)
//    Inventory    / Index, CreateEdit, Locations (list, form)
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
import PoIndex from '../../resources/js/Pages/Procurement/Index.vue'
import PoForm from '../../resources/js/Pages/Procurement/CreateEdit.vue'
import PoShow from '../../resources/js/Pages/Procurement/Show.vue'
import Tx from '../../resources/js/Pages/Inventory/Transactions.vue'
import InvIndex from '../../resources/js/Pages/Inventory/Index.vue'
import InvForm from '../../resources/js/Pages/Inventory/CreateEdit.vue'
import LocIndex from '../../resources/js/Pages/Inventory/Locations/Index.vue'
import LocForm from '../../resources/js/Pages/Inventory/Locations/CreateEdit.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })
const router = inertiaMock.router
const asUser = (permissions = [], isSuper = false) =>
    setPageProps({ auth: { user: { name: 'T', is_super_admin: isSuper, permissions } } })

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
//  PROCUREMENT — list
// ══════════════════════════════════════════════════════════════════
const po = (over = {}) => ({ id: 1, po_type: 'cattle', po_status: 'open', max_head: 10, received_head: 0, ...over })
const poIdx = (rows = [], extra = {}) => ({ records: { data: rows, total: rows.length }, filters: {}, ...extra })

describe('Procurement list — receipt progress bar', () => {
    test.each([
        [10, 3, 30],
        [10, 10, 100],
        [10, 12, 100],        // over-received is drawn as full, never above 100
        [3, 1, 33],           // 1 ÷ 3 = 33.3 → 33
        [3, 2, 67],           // 2 ÷ 3 = 66.7 → 67
        [10, 0, 0],
    ])('cattle: max %s head, received %s → %s%%', (max, got, pct) => {
        const w = open(PoIndex, poIdx())
        expect(state(w).receiptProgress(po({ max_head: max, received_head: got }))).toBe(pct)
    })

    test('inventory orders count quantity, not head: 40 ordered, 10 received → 25%', () => {
        const w = open(PoIndex, poIdx())
        expect(state(w).receiptProgress(po({ po_type: 'inventory', ordered_qty: 40, received_qty: 10 }))).toBe(25)
        expect(state(w).receiptProgress(po({ po_type: 'inventory', ordered_qty: 40, received_qty: 90 }))).toBe(100)
    })

    test('an inventory order with nothing ordered shows 0%, not an error', () => {
        const w = open(PoIndex, poIdx())
        expect(state(w).receiptProgress(po({ po_type: 'inventory', ordered_qty: 0, received_qty: 0 }))).toBe(0)
    })

    test('bar colour: over-received red, fully received green, on track blue, otherwise amber', () => {
        const w = open(PoIndex, poIdx())
        expect(state(w).progressColor(po({ is_over_received: true, po_status: 'fully_received' }))).toContain('danger')
        expect(state(w).progressColor(po({ po_status: 'fully_received' }))).toContain('green')
        expect(state(w).progressColor(po({ po_status: 'on_track' }))).toContain('blue')
        expect(state(w).progressColor(po({ po_status: 'open' }))).toContain('amber')
    })
})

describe('Procurement list — counters, filters, buttons', () => {
    test('counters: draft / open (open, partial, on track) / complete / over; total from the server', () => {
        const rows = [
            po({ po_status: 'draft' }), po({ po_status: 'open' }), po({ po_status: 'partially_received' }),
            po({ po_status: 'on_track' }), po({ po_status: 'fully_received' }), po({ po_status: 'over_received' }),
            po({ po_status: 'force_closed' }),
        ]
        const w = open(PoIndex, { records: { data: rows, total: 48 }, filters: {} })
        expect(state(w).stats).toEqual({ total: 48, draft: 1, open: 3, complete: 1, over: 1 })
    })

    test('without a server total the page length is used', () => {
        const w = open(PoIndex, { records: { data: [po(), po()] }, filters: {} })
        expect(state(w).stats.total).toBe(2)
    })

    test('filters start from the server answer; "active" means any is filled', () => {
        const w = open(PoIndex, poIdx([], { filters: { po_status: 'draft' } }))
        expect(state(w).filterForm.po_status).toBe('draft')
        expect(state(w).hasActiveFilters).toBe(true)
        expect(state(open(PoIndex, poIdx())).hasActiveFilters).toBe(false)
    })

    test('search sends all six filters; reset empties them and searches', () => {
        const w = open(PoIndex, poIdx([], { filters: { farm_id: 2 } }))
        state(w).applyFilters()
        expect(router.get.mock.calls[0][0]).toBe('/procurement.index')
        expect(router.get.mock.calls[0][1]).toEqual({ farm_id: 2, supplier_id: '', po_status: '', po_type: '', date_from: '', date_to: '' })
        state(w).resetFilters()
        expect(state(w).hasActiveFilters).toBe(false)
        expect(router.get).toHaveBeenCalledTimes(2)
    })

    test('permissions: normal users need each one; receiving animals needs "create animals"', () => {
        asUser(['create procurement', 'create animals'])
        const w = open(PoIndex, poIdx())
        expect([state(w).canCreate, state(w).canEdit, state(w).canDelete, state(w).canReceive]).toEqual([true, false, false, true])
        asUser([])
        const x = open(PoIndex, poIdx())
        expect([state(x).canCreate, state(x).canReceive]).toEqual([false, false])
    })

    test('confirming a cattle order and an inventory order use different routes', () => {
        const w = open(PoIndex, poIdx())
        state(w).openConfirmPo(po({ id: 5 }))
        state(w).executeConfirmPo()
        expect(router.patch.mock.calls[0][0]).toBe('/procurement.confirm-po/5')
        router.patch.mock.calls[0][2].onFinish()
        expect(state(w).confirmPoModal).toBe(false)
        expect(state(w).confirmPoTarget).toBeNull()

        state(w).openConfirmPo(po({ id: 6, po_type: 'inventory' }))
        state(w).executeConfirmPo()
        expect(router.patch.mock.calls[1][0]).toBe('/procurement.confirm-inventory-po/6')
    })

    test('confirm with nothing chosen does nothing', () => {
        const w = open(PoIndex, poIdx())
        state(w).executeConfirmPo()
        expect(router.patch).not.toHaveBeenCalled()
    })

    test('delete asks first, then deletes that order and closes whatever happens', () => {
        const w = open(PoIndex, poIdx())
        state(w).confirmDelete(po({ id: 9 }))
        expect(state(w).deleteModal).toBe(true)
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/procurement.destroy/9')
        expect(state(w).deleteLoading).toBe(true)
        router.delete.mock.calls[0][1].onFinish()
        expect([state(w).deleteLoading, state(w).deleteModal, state(w).deleteTarget]).toEqual([false, false, null])
    })

    test('status words follow the language; unknown shows as is', async () => {
        const w = open(PoIndex, poIdx())
        expect(state(w).poStatusLabel('draft')).toBe('Draft')
        expect(state(w).poStatusLabel('mystery')).toBe('mystery')
        expect(state(w).poStatusBadgeClass('mystery')).toBe('cv-badge-neutral')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).poStatusLabel('draft')).not.toBe('Draft')
    })

    test('money shows two decimals, missing shows a dash', () => {
        const w = open(PoIndex, poIdx())
        expect(state(w).fmt(1234.5)).toBe('1,234.50')
        expect(state(w).fmt(null)).toBe('—')
    })
})

// ══════════════════════════════════════════════════════════════════
//  PROCUREMENT — form
// ══════════════════════════════════════════════════════════════════
const poFormProps = (extra = {}) => ({
    mode: 'create', po_type: 'cattle', farms: [{ id: 1, name_en: 'F1' }, { id: 2, name_en: 'F2' }],
    lots: [{ id: 10, farm_id: 1 }, { id: 11, farm_id: 2 }, { id: 12, farm_id: 1 }],
    suppliers: [{ id: 5, name_en: 'Sup' }], inventoryItems: [], locations: [{ id: 1 }, { id: 2 }], ...extra,
})

describe('Procurement form — estimates', () => {
    test('cattle: 10 head × 400 kg × 55.5 per kg = 222,000 (and 12 head = 266,400)', () => {
        const w = open(PoForm, poFormProps())
        Object.assign(state(w).form, { min_head: 10, max_head: 12, estimated_avg_weight_kg: 400, estimated_price_per_kg: 55.5 })
        expect(state(w).estimatedMin).toBe(222000)
        expect(state(w).estimatedMax).toBe(266400)
    })

    test('blank fields count as zero', () => {
        const w = open(PoForm, poFormProps())
        expect(state(w).estimatedMin).toBe(0)
        Object.assign(state(w).form, { min_head: 10, estimated_avg_weight_kg: 400 })
        expect(state(w).estimatedMin).toBe(0)       // price missing
    })

    test('inventory lines: 3 × 33.33 + 2 × 10 = 119.99', () => {
        const w = open(PoForm, poFormProps({ po_type: 'inventory' }))
        state(w).addItemLine(); state(w).addItemLine()
        Object.assign(state(w).form.item_lines[0], { qty_ordered: 3, unit_cost_estimated: 33.33 })
        Object.assign(state(w).form.item_lines[1], { qty_ordered: 2, unit_cost_estimated: 10 })
        expect(state(w).itemLineTotal).toBe(119.99)
    })

    test('a line with no quantity adds nothing', () => {
        const w = open(PoForm, poFormProps({ po_type: 'inventory' }))
        state(w).addItemLine()
        state(w).form.item_lines[0].unit_cost_estimated = 50
        expect(state(w).itemLineTotal).toBe(0)
    })
})

describe('Procurement form — due date follows date + payment terms', () => {
    const due = async (w, date, days) => {
        state(w).form.date = date
        state(w).form.payment_terms_days = days
        await nextTick()
        return state(w).form.due_date
    }

    test('15 June + 45 days = 30 July (the form starts at 30 days, so 45 is a real change)', async () => {
        expect(await due(open(PoForm, poFormProps()), '2026-06-15', 45)).toBe('2026-07-30')
    })

    test('crosses a year end: 20 Dec 2026 + 30 = 19 Jan 2027', async () => {
        expect(await due(open(PoForm, poFormProps()), '2026-12-20', 30)).toBe('2027-01-19')
    })

    test('crosses a leap February: 15 Feb 2028 + 30 = 16 Mar 2028', async () => {
        expect(await due(open(PoForm, poFormProps()), '2028-02-15', 30)).toBe('2028-03-16')
    })

    test('0 days means due the same day', async () => {
        expect(await due(open(PoForm, poFormProps()), '2026-06-15', 0)).toBe('2026-06-15')
    })

    test('blank terms leave the due date alone', async () => {
        const w = open(PoForm, poFormProps())
        state(w).form.due_date = '2026-09-01'
        expect(await due(w, '2026-06-15', '')).toBe('2026-09-01')
    })

    test('a new order starts with 30 days terms and today’s date', () => {
        const w = open(PoForm, poFormProps())
        expect(state(w).form.payment_terms_days).toBe(30)
        expect(state(w).form.date).toBe('2026-06-15')
    })
})

describe('Procurement form — head counts, farm and lot', () => {
    test('raising the minimum above the maximum lifts the maximum', async () => {
        const w = open(PoForm, poFormProps())
        Object.assign(state(w).form, { max_head: 10 })
        state(w).form.min_head = 15
        await nextTick()
        expect(state(w).form.max_head).toBe(15)
    })

    test('a minimum below the maximum leaves it alone; an empty maximum stays empty', async () => {
        const w = open(PoForm, poFormProps())
        state(w).form.max_head = 20
        state(w).form.min_head = 5
        await nextTick()
        expect(state(w).form.max_head).toBe(20)
        const x = open(PoForm, poFormProps())
        x.vm.$.setupState.form.min_head = 5
        await nextTick()
        expect(x.vm.$.setupState.form.max_head).toBe('')
    })

    test('lots offered are the chosen farm’s lots only; no farm → none', () => {
        const w = open(PoForm, poFormProps())
        expect(state(w).filteredLots).toEqual([])
        state(w).form.farm_id = 1
        expect(state(w).filteredLots.map((l) => l.id)).toEqual([10, 12])
        state(w).form.farm_id = '2'                   // a text id from a select box works too
        expect(state(w).filteredLots.map((l) => l.id)).toEqual([11])
    })

    test('changing the farm clears the chosen lot', async () => {
        const w = open(PoForm, poFormProps())
        state(w).form.farm_id = 1
        await nextTick()
        state(w).form.lot_id = 10
        state(w).form.farm_id = 2
        await nextTick()
        expect(state(w).form.lot_id).toBe('')
    })

    test('opening an existing order does not wipe its lot', async () => {
        const w = open(PoForm, poFormProps({ mode: 'edit', procurement: { id: 3, po_status: 'draft', farm_id: 1, lot_id: 10 } }))
        await nextTick()
        expect(state(w).form.lot_id).toBe(10)
    })
})

describe('Procurement form — lines and items', () => {
    test('add and remove cattle lines', () => {
        const w = open(PoForm, poFormProps())
        state(w).addLine(); state(w).addLine()
        state(w).form.lines[1].breed = 'Holstein'
        state(w).removeLine(0)
        expect(state(w).form.lines).toHaveLength(1)
        expect(state(w).form.lines[0].breed).toBe('Holstein')
    })

    test('choosing an item fills its cost; one storage place is chosen for you', () => {
        const w = open(PoForm, poFormProps({ po_type: 'inventory', inventoryItems: [
            { id: 7, unit_cost: 12.5, location_stocks: [{ location_id: 2 }] },
            { id: 8, unit_cost: 3, location_stocks: [{ location_id: 1 }, { location_id: 2 }] },
        ] }))
        state(w).addItemLine()
        const line = state(w).form.item_lines[0]
        line.inventory_item_id = '7'
        state(w).onItemSelect(line)
        expect([line.unit_cost_estimated, line.location_id]).toEqual([12.5, 2])
        line.inventory_item_id = 8
        state(w).onItemSelect(line)
        expect([line.unit_cost_estimated, line.location_id]).toEqual([3, ''])        // two places: user must choose
    })

    test('an unknown item changes nothing', () => {
        const w = open(PoForm, poFormProps({ po_type: 'inventory' }))
        state(w).addItemLine()
        const line = state(w).form.item_lines[0]
        line.unit_cost_estimated = 9
        line.inventory_item_id = 99
        state(w).onItemSelect(line)
        expect(line.unit_cost_estimated).toBe(9)
    })

    test('an item with no saved cost leaves the cost blank', () => {
        const w = open(PoForm, poFormProps({ po_type: 'inventory', inventoryItems: [{ id: 7 }] }))
        state(w).addItemLine()
        const line = state(w).form.item_lines[0]
        line.inventory_item_id = 7
        state(w).onItemSelect(line)
        expect(line.unit_cost_estimated).toBe('')
    })
})

describe('Procurement form — saving and locking', () => {
    test.each([
        ['create', 'cattle', 'post', '/procurement.store'],
        ['create', 'inventory', 'post', '/procurement.store-inventory-po'],
    ])('%s %s → %s %s', (mode, type, method, url) => {
        const w = open(PoForm, poFormProps({ mode, po_type: type }))
        state(w).submit()
        expect(saved[0]).toMatchObject({ method, url })
    })

    test('editing uses the update route of its type with the order id', () => {
        const cattle = open(PoForm, poFormProps({ mode: 'edit', procurement: { id: 4, po_status: 'draft', po_type: 'cattle' } }))
        state(cattle).submit()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/procurement.update/4' })
        const inv = open(PoForm, poFormProps({ mode: 'edit', procurement: { id: 5, po_status: 'draft', po_type: 'inventory' } }))
        state(inv).submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/procurement.update-inventory-po/5' })
    })

    test('the type of an existing order wins over the page default', () => {
        const w = open(PoForm, poFormProps({ po_type: 'cattle', mode: 'edit', procurement: { id: 5, po_type: 'inventory', po_status: 'draft' } }))
        expect([state(w).isInventory, state(w).isCattle, state(w).form.po_type]).toEqual([true, false, 'inventory'])
    })

    test('an order is locked once it is no longer a draft', () => {
        const mk = (mode, status) => state(open(PoForm, poFormProps({ mode, procurement: { id: 1, po_status: status } }))).isLocked
        expect(mk('edit', 'draft')).toBe(false)
        expect(mk('edit', 'open')).toBe(true)
        expect(mk('create', 'open')).toBe(false)
    })

    test('the summary picks the chosen supplier and farm', () => {
        const w = open(PoForm, poFormProps())
        expect(state(w).previewSupplier).toBeNull()
        Object.assign(state(w).form, { supplier_id: '5', farm_id: 2 })
        expect(state(w).previewSupplier.id).toBe(5)
        expect(state(w).previewFarm.id).toBe(2)
    })

    test('numbers: whole numbers for counts, two decimals for money, dash when empty', () => {
        const w = open(PoForm, poFormProps())
        expect(state(w).fmt(1234.6)).toBe('1,235')
        expect(state(w).fmtDec(1234.6)).toBe('1,234.60')
        expect(state(w).fmt(0)).toBe('0')
        expect(state(w).fmt('')).toBe('—')
    })
})

// ══════════════════════════════════════════════════════════════════
//  PROCUREMENT — order page
// ══════════════════════════════════════════════════════════════════
const poPage = (over = {}) => ({
    procurement: {
        id: 12, po_type: 'cattle', po_status: 'open', max_head: 10, received_head: 4, can_receive: true,
        lines: [], item_lines: [], receipt_batches: [], inventory_receipt_batches: [], ...over,
    },
    linkedInvoices: [],
})

describe('Procurement page — force close needs a real reason', () => {
    test('under 10 characters is refused with a message and nothing is sent', () => {
        const w = open(PoShow, poPage())
        state(w).openForceClose()
        state(w).forceCloseReason = 'too short'
        state(w).executeForceClose()
        expect(state(w).forceCloseError).toBe('Reason must be at least 10 characters')
        expect(router.patch).not.toHaveBeenCalled()
    })

    test('spaces do not count towards the 10', () => {
        const w = open(PoShow, poPage())
        state(w).forceCloseReason = '   short    '
        state(w).executeForceClose()
        expect(router.patch).not.toHaveBeenCalled()
    })

    test('exactly 10 characters is accepted', () => {
        const w = open(PoShow, poPage())
        state(w).forceCloseReason = '0123456789'
        state(w).executeForceClose()
        expect(router.patch).toHaveBeenCalledTimes(1)
    })

    test('a cattle order closes through its own route, an inventory order through another', () => {
        const w = open(PoShow, poPage())
        state(w).forceCloseReason = 'Supplier cancelled the rest'
        state(w).executeForceClose()
        expect(router.patch.mock.calls[0][0]).toBe('/procurement.force-close/12')
        expect(router.patch.mock.calls[0][1]).toEqual({ closure_reason: 'Supplier cancelled the rest' })
        router.patch.mock.calls[0][2].onFinish()
        expect([state(w).forceCloseLoading, state(w).forceCloseModal]).toEqual([false, false])

        const x = open(PoShow, poPage({ po_type: 'inventory' }))
        x.vm.$.setupState.forceCloseReason = 'Supplier cancelled the rest'
        x.vm.$.setupState.executeForceClose()
        expect(router.patch.mock.calls[1][0]).toBe('/procurement.force-close-inventory/12')
    })

    test('opening the box clears an earlier reason and error; the message is Arabic in Arabic', async () => {
        const w = open(PoShow, poPage())
        state(w).forceCloseReason = 'old'; state(w).forceCloseError = 'old'
        state(w).openForceClose()
        expect([state(w).forceCloseReason, state(w).forceCloseError]).toEqual(['', ''])
        useLocale().setLocale('ar')
        await nextTick()
        state(w).executeForceClose()
        expect(state(w).forceCloseError).toContain('10')
        expect(state(w).forceCloseError).not.toContain('Reason')
    })
})

describe('Procurement page — progress and totals', () => {
    test.each([[10, 4, 40], [10, 15, 100], [0, 3, 100], [3, 1, 33]])('head: max %s, received %s → %s%%', (max, got, pct) => {
        const w = open(PoShow, poPage({ max_head: max, received_head: got }))
        expect(state(w).progressPct).toBe(pct)
    })

    test('inventory lines: (10+10 ordered) vs (4+6 received) → 50%', () => {
        const w = open(PoShow, poPage({ po_type: 'inventory', item_lines: [
            { qty_ordered: 10, qty_received: 4 }, { qty_ordered: 10, qty_received: 6 },
        ] }))
        expect(state(w).itemLinesProgress).toEqual({ pct: 50, orderedTotal: 20, receivedTotal: 10 })
    })

    test('inventory lines: over-received is capped at 100%; no lines is zero; nothing ordered is 0%', () => {
        expect(state(open(PoShow, poPage({ item_lines: [{ qty_ordered: 5, qty_received: 9 }] }))).itemLinesProgress.pct).toBe(100)
        expect(state(open(PoShow, poPage())).itemLinesProgress).toEqual({ pct: 0, orderedTotal: 0, receivedTotal: 0 })
        expect(state(open(PoShow, poPage({ item_lines: [{ qty_ordered: 0, qty_received: 0 }] }))).itemLinesProgress.pct).toBe(0)
    })

    test('items subtotal adds each line’s estimate (missing counts as 0)', () => {
        const w = open(PoShow, poPage({ item_lines: [{ total_estimated: 100.5 }, { total_estimated: '49.5' }, {}] }))
        expect(state(w).inventoryItemsSubtotal).toBe(150)
    })

    test('bar colour follows the status', () => {
        expect(state(open(PoShow, poPage({ is_over_received: true }))).progressColor).toContain('danger')
        expect(state(open(PoShow, poPage({ po_status: 'fully_received' }))).progressColor).toContain('green')
        expect(state(open(PoShow, poPage({ po_status: 'on_track' }))).progressColor).toContain('blue')
        expect(state(open(PoShow, poPage())).progressColor).toContain('amber')
    })

    test('each item line opens ITS item’s page with this order attached', () => {
        const w = open(PoShow, poPage({ po_type: 'inventory' }))
        expect(state(w).inventoryLineReceiveUrl({ inventory_item_id: 34 })).toBe('/inventory.transactions/34?po_id=12')
        expect(state(w).inventoryLineReceiveUrl({})).toBe('/procurement.show/12')
        expect(state(w).inventoryLineReceiveUrl(null)).toBe('/procurement.show/12')
    })
})

describe('Procurement page — buttons and words', () => {
    test('type and state', () => {
        const c = state(open(PoShow, poPage()))
        expect([c.isCattle, c.isInventory, c.isDraft, c.canReceiveNow]).toEqual([true, false, false, true])
        const i = state(open(PoShow, poPage({ po_type: 'inventory', po_status: 'draft', can_receive: false })))
        expect([i.isCattle, i.isInventory, i.isDraft, i.canReceiveNow]).toEqual([false, true, true, false])
        expect(state(open(PoShow, poPage({ po_type: undefined }))).isCattle).toBe(true)     // old orders count as cattle
    })

    test('permissions come from the signed-in user', () => {
        asUser(['edit procurement'])
        const w = open(PoShow, poPage())
        expect([state(w).canEdit, state(w).canDelete, state(w).canReceive]).toEqual([true, false, false])
    })

    test('confirming picks the route by type and closes when finished', () => {
        const w = open(PoShow, poPage({ po_status: 'draft' }))
        state(w).confirmPoModal = true
        state(w).executeConfirmPo()
        expect(router.patch.mock.calls[0][0]).toBe('/procurement.confirm-po/12')
        router.patch.mock.calls[0][2].onFinish()
        expect(state(w).confirmPoModal).toBe(false)
        const x = open(PoShow, poPage({ po_type: 'inventory' }))
        x.vm.$.setupState.executeConfirmPo()
        expect(router.patch.mock.calls[1][0]).toBe('/procurement.confirm-inventory-po/12')
    })

    test('delete sends this order', () => {
        const w = open(PoShow, poPage())
        state(w).executeDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/procurement.destroy/12')
    })

    test('words and colours', async () => {
        const w = open(PoShow, poPage())
        expect(state(w).poStatusLabel('force_closed')).toBe('Force Closed')
        expect(state(w).receiptModeBadge('bulk_range')).toBe('Per Unit')
        expect(state(w).lineStatusBadgeClass('over_received')).toBe('cv-badge-danger')
        expect(state(w).invoiceStatusBadgeClass('paid')).toBe('cv-badge-green')
        expect(state(w).invoiceStatusBadgeClass('???')).toBe('cv-badge-neutral')
        expect(state(w).fmt(null)).toBe('—')
        expect(state(w).fmt('')).toBe('—')
        expect(state(w).fmt(5, 0)).toBe('5')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).poStatusLabel('draft')).toBe('مسودة')
    })
})

// ══════════════════════════════════════════════════════════════════
//  INVENTORY — item ledger (Transactions)
// ══════════════════════════════════════════════════════════════════
const stock = (id, loc, extra = {}) => ({ stock_id: id, location_id: loc, location_name_en: `Loc${loc}`, qty_on_hand: 10, unit_cost: 5, ...extra })
const txProps = (extra = {}) => ({
    item: { id: 34, name_en: 'Clover', unit: 'kg', category: 'feed' },
    po: null,
    locationStocks: [stock(100, 1), stock(101, 2, { unit_cost: 7 })],
    transactions: { data: [] }, locations: [{ id: 1 }, { id: 2 }], suppliers: [], accrualSummary: [], filters: {}, ...extra,
})
const poCtx = { id: 12, supplier_id: 5, po_reference: 'PO-2026-0012' }
const poLine = { id: 77, location_id: 2, remaining_qty: 6, unit_cost_estimated: 4.5 }

describe('Item ledger — filters', () => {
    test('searching keeps the item in the address', () => {
        const w = open(Tx, txProps({ filters: { type: 'receipt' } }))
        state(w).applyFilters()
        expect(router.get.mock.calls[0][0]).toBe('/inventory.transactions/34')
        expect(router.get.mock.calls[0][1]).toEqual({ location_id: '', type: 'receipt', date_from: '', date_to: '', unmatched_only: '' })
    })

    test('"unmatched only" switches on and off and searches each time', () => {
        const w = open(Tx, txProps())
        state(w).toggleUnmatched()
        expect(state(w).filters.unmatched_only).toBe('1')
        state(w).toggleUnmatched()
        expect(state(w).filters.unmatched_only).toBe('')
        expect(router.get).toHaveBeenCalledTimes(2)
    })
})

describe('Item ledger — recording a movement', () => {
    test('a new movement starts as a receipt dated today', () => {
        const w = open(Tx, txProps())
        state(w).openTxModal()
        expect([state(w).txForm.type, state(w).txForm.date, state(w).txModal]).toEqual(['receipt', '2026-06-15', true])
        expect(state(w).poLineBeingReceived).toBeNull()
    })

    test('choosing a location picks its stock row and its cost (no order attached)', async () => {
        const w = open(Tx, txProps())
        state(w).txForm.location_id = 2
        await nextTick()
        expect([state(w).txForm.stock_id, state(w).txForm.unit_cost]).toEqual([101, 7])
        expect(state(w).selectedLocationStock.location_id).toBe(2)
    })

    test('with an order attached, the cost fixed by the order is NOT overwritten', async () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal(poLine)
        await nextTick()
        state(w).txForm.location_id = 1
        await nextTick()
        expect(state(w).txForm.stock_id).toBe(100)
        expect(state(w).txForm.unit_cost).toBe(4.5)
    })

    test('receiving a line of an order fills location, remaining quantity, cost, supplier and reference', () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal(poLine)
        expect(state(w).txForm).toMatchObject({
            type: 'receipt', location_id: 2, qty: 6, unit_cost: 4.5, supplier_id: 5, ref_no: 'PO-2026-0012', stock_id: 101,
        })
        expect(state(w).poLineBeingReceived).toEqual(poLine)
    })

    test('a line with no saved place or cost leaves them blank', () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal({ id: 77, remaining_qty: 3 })
        expect([state(w).txForm.location_id, state(w).txForm.unit_cost]).toEqual(['', ''])
    })

    test('order attached but no line chosen: supplier and reference are still prefilled', () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal()
        expect([state(w).txForm.supplier_id, state(w).txForm.ref_no]).toEqual([5, 'PO-2026-0012'])
    })

    test('without an order, a normal movement goes to the record route', () => {
        const w = open(Tx, txProps())
        state(w).openTxModal()
        state(w).submitTx()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/inventory.record-transaction' })
        saved[0].options.onSuccess()
        expect(state(w).txModal).toBe(false)
    })

    test('receiving an order line sends the receipt to the order, one line, with the typed values', () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal(poLine)
        state(w).txForm.qty = 5
        state(w).txForm.notes = 'Dry'
        state(w).submitTx()
        expect(saved).toHaveLength(0)                         // not the normal route
        const [url, body] = router.post.mock.calls[0]
        expect(url).toBe('/procurement.confirm-inventory-receipt/12')
        expect(body).toEqual({
            batch_date: '2026-06-15', batch_notes: 'Dry',
            lines: [{ procurement_item_line_id: 77, qty_received: 5, unit_cost_actual: 4.5, location_id: 2, notes: 'Dry' }],
        })
        expect(state(w).txSubmitting).toBe(true)
    })

    test('success closes the box and forgets the line', () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal(poLine)
        state(w).submitTx()
        router.post.mock.calls[0][2].onSuccess()
        expect([state(w).txModal, state(w).poLineBeingReceived, state(w).txSubmitting]).toEqual([false, null, false])
    })

    test('a date refused by the fiscal year shows next to the date, not as a pop-up', () => {
        const alert = vi.fn(); vi.stubGlobal('alert', alert)
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal(poLine)
        state(w).submitTx()
        router.post.mock.calls[0][2].onError({ batch_date: 'No open fiscal year for this date' })
        expect(state(w).txDateError).toBe('No open fiscal year for this date')
        expect(alert).not.toHaveBeenCalled()
        expect(state(w).txSubmitting).toBe(false)
    })

    test('any other refusal is shown once as a pop-up, unless the red banner already shows it', () => {
        const alert = vi.fn(); vi.stubGlobal('alert', alert)
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).openTxModal(poLine)
        state(w).submitTx()
        router.post.mock.calls[0][2].onError({ qty_received: 'Too much' })
        expect(alert).toHaveBeenCalledWith('Too much')
        router.post.mock.calls[0][2].onError({ _error: 'Server banner', other: 'x' })
        expect(alert).toHaveBeenCalledTimes(1)
    })

    test('opening the box again clears the old date error', () => {
        const w = open(Tx, txProps({ po: poCtx }))
        state(w).txDateError = 'old'
        state(w).openTxModal(poLine)
        expect(state(w).txDateError).toBe('')
    })
})

describe('Item ledger — transfers between locations', () => {
    test('the destination list never includes the source', () => {
        const w = open(Tx, txProps({ locationStocks: [stock(100, 1), stock(101, 2), stock(102, 3)] }))
        state(w).trfForm.source_location_id = 2
        expect(state(w).destLocOptions.map((s) => s.location_id)).toEqual([1, 3])
        expect(state(w).sourceStock.stock_id).toBe(101)
    })

    test('before a source is chosen every place is offered', () => {
        const w = open(Tx, txProps())
        expect(state(w).destLocOptions).toHaveLength(2)
        expect(state(w).sourceStock).toBeNull()
    })

    test('the form starts for this item, dated today', () => {
        const w = open(Tx, txProps())
        state(w).openTrfModal()
        expect([state(w).trfForm.master_item_id, state(w).trfForm.date, state(w).trfModal]).toEqual([34, '2026-06-15', true])
    })

    test('saving goes to the transfer route and closes on success', () => {
        const w = open(Tx, txProps())
        state(w).openTrfModal()
        state(w).submitTrf()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/inventory.record-transfer' })
        saved[0].options.onSuccess()
        expect(state(w).trfModal).toBe(false)
    })
})

describe('Item ledger — reversing a movement', () => {
    test('reversing a RECEIPT of 8 takes 8 out (−8), as an adjustment at that location', () => {
        const w = open(Tx, txProps())
        state(w).openReversal({ id: 7, type: 'receipt', qty: 8, unit_cost: 5, location_id: 2 })
        expect(state(w).reversalModal).toBe(true)
        state(w).confirmReversal()
        expect(state(w).txForm).toMatchObject({ type: 'adjustment', qty: -8, stock_id: 101, location_id: 2, unit_cost: 5, date: '2026-06-15' })
        expect(state(w).txForm.notes).toBe('Reversal of tx #7')
        expect([state(w).reversalModal, state(w).txModal]).toEqual([false, true])
    })

    test('reversing a CONSUMPTION of 3 puts 3 back (+3)', () => {
        const w = open(Tx, txProps())
        state(w).openReversal({ id: 9, type: 'consumption', qty: '3', unit_cost: 5, location_id: 1 })
        state(w).confirmReversal()
        expect(state(w).txForm.qty).toBe(3)
        expect(state(w).txForm.stock_id).toBe(100)
    })

    test('if the stock place no longer exists nothing happens', () => {
        const w = open(Tx, txProps())
        state(w).openReversal({ id: 9, type: 'receipt', qty: 3, location_id: 99 })
        state(w).confirmReversal()
        expect(state(w).txModal).toBe(false)
    })

    test('the note is Arabic in Arabic', async () => {
        const w = open(Tx, txProps())
        useLocale().setLocale('ar')
        await nextTick()
        state(w).openReversal({ id: 7, type: 'receipt', qty: 8, unit_cost: 5, location_id: 2 })
        state(w).confirmReversal()
        expect(state(w).txForm.notes).toBe('عكس حركة #7')
    })
})

describe('Item ledger — supplier fix, labels, categories', () => {
    test('editing a receipt’s supplier loads it and saves to that movement', () => {
        const w = open(Tx, txProps())
        state(w).openSupplierEdit({ id: 55, supplier_id: 5, ref_no: null })
        expect(state(w).supplierForm).toMatchObject({ supplier_id: 5, ref_no: '' })
        state(w).submitSupplierEdit()
        expect(saved[0]).toMatchObject({ method: 'patch', url: '/inventory.patch-supplier/55' })
        saved[0].options.onSuccess()
        expect(state(w).supplierModal).toBe(false)
    })

    test('place labels: central 🏢, farm 🏠 with farm name, missing shows a dash', () => {
        const w = open(Tx, txProps())
        expect(state(w).locLabel({ location_name_en: 'Main', is_central: true })).toBe('🏢 Main')
        expect(state(w).locLabel({ location_name_en: 'Barn', farm_name_en: 'North', is_central: false })).toBe('🏠 North — Barn')
        expect(state(w).locLabel({ location_name_en: 'Barn', is_central: false })).toBe('🏠 Barn')
        expect(state(w).locLabel(null)).toBe('—')
    })

    test('labels use Arabic names in Arabic and fall back to English', async () => {
        const w = open(Tx, txProps())
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).locLabel({ location_name_en: 'Main', location_name_ar: 'الرئيسي', is_central: true })).toBe('🏢 الرئيسي')
        expect(state(w).locLabel({ location_name_en: 'Main', is_central: true })).toBe('🏢 Main')
        expect(state(w).itemName({ name_en: 'Clover', name_ar: 'برسيم' })).toBe('برسيم')
    })

    test('movement place and counterpart', () => {
        const w = open(Tx, txProps())
        expect(state(w).txLocLabel({ location_name_en: 'Barn' })).toBe('Barn')
        expect(state(w).txLocLabel({})).toBe('—')
        expect(state(w).counterpartLabel({})).toBeNull()
        expect(state(w).counterpartLabel({ counterpart_location_id: 2, counterpart_name_en: 'Silo' })).toBe('Silo')
    })

    test('feed, medicine and vaccine count as operational stock', () => {
        for (const c of ['feed', 'medicine', 'vaccine'])
            expect(state(open(Tx, txProps({ item: { id: 1, category: c } }))).isOperationalCategory).toBe(true)
        expect(state(open(Tx, txProps({ item: { id: 1, category: 'equipment' } }))).isOperationalCategory).toBe(false)
    })

    test('signs by type: receipt +, consumption −, transfers by direction', () => {
        const w = open(Tx, txProps())
        const c = state(w).typeConfig
        expect([c.receipt.sign, c.consumption.sign, c.transfer_in.sign, c.transfer_out.sign, c.mix_in.sign, c.mix_out.sign, c.adjustment.sign])
            .toEqual(['+', '-', '+', '-', '+', '-', '±'])
    })

    test('numbers: money 2 decimals, quantity up to 3, missing a dash', () => {
        const w = open(Tx, txProps())
        expect(state(w).fmt(12.5)).toBe('12.50')
        expect(state(w).fmtQty(1.23456)).toBe('1.235')
        expect(state(w).fmtQty(4)).toBe('4')
        expect(state(w).fmt(null)).toBe('—')
        expect(state(w).fmtQty(undefined)).toBe('—')
    })
})

// ══════════════════════════════════════════════════════════════════
//  INVENTORY — list, form, locations
// ══════════════════════════════════════════════════════════════════
const invProps = (extra = {}) => ({
    items: [], farms: [{ id: 1 }, { id: 2 }],
    locations: [{ id: 1, farm_id: 1 }, { id: 2, farm_id: 2 }, { id: 3, farm_id: 1 }, { id: 4, farm_id: null }],
    filters: {}, ...extra,
})

describe('Inventory list', () => {
    test('picking a farm narrows the locations; without a farm all are shown', () => {
        const w = open(InvIndex, invProps())
        expect(state(w).filteredLocations).toHaveLength(4)
        state(w).filters.farm_id = 1
        expect(state(w).filteredLocations.map((l) => l.id)).toEqual([1, 3])
        state(w).filters.farm_id = '2'
        expect(state(w).filteredLocations.map((l) => l.id)).toEqual([2])
    })

    test('search sends the filters; reset clears them (low stock back to off) and searches', () => {
        const w = open(InvIndex, invProps({ filters: { category: 'feed', low_stock: true } }))
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toMatchObject({ category: 'feed', low_stock: true })
        state(w).resetFilters()
        expect(state(w).filters).toEqual({ company_id: '', category: '', farm_id: '', location_id: '', low_stock: false, search: '' })
        expect(router.get).toHaveBeenCalledTimes(2)
    })

    test('expanding a row opens it, again closes it', () => {
        const w = open(InvIndex, invProps())
        state(w).toggleExpand(5)
        expect(state(w).expandedIds.has(5)).toBe(true)
        state(w).toggleExpand(5)
        expect(state(w).expandedIds.has(5)).toBe(false)
    })

    test('delete asks first; success closes the box', () => {
        const w = open(InvIndex, invProps())
        state(w).confirmDelete({ id: 8 })
        state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/inventory.destroy/8')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteModal).toBe(false)
    })

    test('activate / deactivate sends a patch for that item', () => {
        const w = open(InvIndex, invProps())
        state(w).toggleActive({ id: 8 })
        expect(router.patch.mock.calls[0][0]).toBe('/inventory.toggle-active/8')
    })

    test('buttons follow the three inventory permissions', () => {
        asUser(['create inventory', 'edit inventory'])
        expect(state(open(InvIndex, invProps())).can).toEqual({ create: true, edit: true, delete: false })
    })

    test('names and place labels follow the language', async () => {
        const w = open(InvIndex, invProps())
        expect(state(w).itemName({ name_en: 'Clover', name_ar: 'برسيم' })).toBe('Clover')
        expect(state(w).itemName({})).toBe('—')
        expect(state(w).locName({ is_central: true })).toBe('🏢 Central')
        expect(state(w).locName({ is_central: false, farm_name_en: 'North', location_name_en: 'Barn' })).toBe('🏠 North — Barn')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).locName({ is_central: true })).toBe('🏢 مركزي')
    })

    test('quantity of nothing is "0", money of nothing is a dash', () => {
        const w = open(InvIndex, invProps())
        expect(state(w).fmtQty(null)).toBe('0')
        expect(state(w).fmt(null)).toBe('—')
        expect(state(w).fmtQty(1234.5678)).toBe('1,234.568')
    })
})

describe('Inventory item form', () => {
    test('a new item starts as medicine', () => {
        const w = open(InvForm, { mode: 'create', itemTemplates: [] })
        expect([state(w).form.category, state(w).form.is_active, state(w).isEdit]).toEqual(['medicine', true, false])
    })

    test('choosing a category on a NEW item picks its first unit and clears the feed link unless feed', async () => {
        const w = open(InvForm, { mode: 'create', itemTemplates: [] })
        state(w).form.feed_item_id = 3
        state(w).form.category = 'feed'
        await nextTick()
        expect([state(w).form.unit, state(w).form.feed_item_id]).toEqual(['kg', 3])
        state(w).form.category = 'vaccine'
        await nextTick()
        expect([state(w).form.unit, state(w).form.feed_item_id]).toEqual(['ml', ''])
    })

    test('editing never changes the unit or the link just because the category is looked at', async () => {
        const w = open(InvForm, { mode: 'edit', item: { id: 2, category: 'feed', unit: 'bale', feed_item_id: 3 }, itemTemplates: [] })
        state(w).form.category = 'medicine'
        await nextTick()
        expect([state(w).form.unit, state(w).form.feed_item_id]).toEqual(['bale', 3])
    })

    test('quick-pick units by category; unknown category falls back to "other"', () => {
        const w = open(InvForm, { mode: 'create', itemTemplates: [] })
        state(w).form.category = 'equipment'
        expect(state(w).unitPresets).toEqual(['unit', 'set', 'piece'])
        state(w).form.category = 'mystery'
        expect(state(w).unitPresets).toEqual(['unit', 'kg', 'litre'])
    })

    test('choosing a template fills the names and category; an unknown one changes nothing', async () => {
        const w = open(InvForm, { mode: 'create', itemTemplates: [{ id: 4, name_en: 'Vit B12', name_ar: 'ب12', category: 'medicine' }] })
        state(w).selectedTemplateId = '4'
        await nextTick()
        expect(state(w).form).toMatchObject({ name_en: 'Vit B12', name_ar: 'ب12', category: 'medicine' })
        state(w).form.name_en = 'Mine'
        state(w).selectedTemplateId = '99'
        await nextTick()
        expect(state(w).form.name_en).toBe('Mine')
    })

    test('create posts; edit puts to the item', () => {
        const w = open(InvForm, { mode: 'create', itemTemplates: [] })
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/inventory.store' })
        const e = open(InvForm, { mode: 'edit', item: { id: 6 }, itemTemplates: [] })
        state(e).submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/inventory.update/6' })
    })

    test('both language names are always sent', () => {
        const w = open(InvForm, { mode: 'create', itemTemplates: [] })
        Object.assign(state(w).form, { name_en: 'Clover', name_ar: 'برسيم' })
        state(w).submit()
        expect(saved[0].data).toMatchObject({ name_en: 'Clover', name_ar: 'برسيم' })
    })
})

describe('Inventory locations', () => {
    const locs = [
        { id: 1, is_central: true, farm_id: null },
        { id: 2, is_central: false, farm_id: 5, farm: { name_en: 'North' } },
        { id: 3, is_central: false, farm_id: 6, farm: { name_en: 'South' } },
        { id: 4, is_central: false, farm_id: 5, farm: { name_en: 'North' } },
    ]

    test('central places are listed apart; farm places are grouped by farm', () => {
        const w = open(LocIndex, { locations: locs, farms: [], filters: {}, canManage: true })
        expect(state(w).grouped.central.map((l) => l.id)).toEqual([1])
        expect(state(w).grouped.byFarm.map((g) => g.items.map((l) => l.id))).toEqual([[2, 4], [3]])
        expect(state(w).grouped.byFarm[0].farm.name_en).toBe('North')
    })

    test('type words; unknown types show as "Other"', () => {
        const w = open(LocIndex, { locations: [], farms: [], filters: {}, canManage: true })
        expect(state(w).typeLabel('cold_storage').label).toBe('Cold Storage')
        expect(state(w).typeLabel('weird').label).toBe('Other')
    })

    test('delete and activate / deactivate', () => {
        const w = open(LocIndex, { locations: locs, farms: [], filters: {}, canManage: true })
        state(w).confirmDelete(locs[1])
        state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/inventory.locations.destroy/2')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteModal).toBe(false)
        state(w).toggleActive(locs[2])
        expect(router.patch.mock.calls[0][0]).toBe('/inventory.locations.toggle-active/3')
    })

    test('location form: new → post store; edit → PATCH update', () => {
        const w = open(LocForm, { mode: 'create', farms: [] })
        expect(state(w).form.type).toBe('warehouse')
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/inventory.locations.store' })
        const e = open(LocForm, { mode: 'edit', location: { id: 4, name_en: 'Barn', name_ar: 'حظيرة', type: 'shed' }, farms: [] })
        state(e).submit()
        expect(saved[1]).toMatchObject({ method: 'patch', url: '/inventory.locations.update/4' })
        expect(saved[1].data).toMatchObject({ name_en: 'Barn', name_ar: 'حظيرة', type: 'shed' })
    })
})
