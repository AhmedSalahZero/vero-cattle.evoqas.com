// ══════════════════════════════════════════════════════════════════
//  accountingPages2.test.js   (batch 3a-2, part 1)
//
//  Invoice and journal screens — what each button may do, what the
//  filters send, and the small calculations behind the numbers:
//
//    AP Invoices   / Index, Show     (match status, match / unmatch)
//    AR Invoices   / Index, Show     (collection status)
//    Journal Entries / Index         (who may post / reverse / delete,
//                                     Journal Book date range)
//    Journal Entries / Report        (methodology #52 — balance check)
//
//  Every expected value is worked out by hand beside its test.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import ApIndex from '../../resources/js/Pages/Accounting/ApInvoices/Index.vue'
import ApShow from '../../resources/js/Pages/Accounting/ApInvoices/Show.vue'
import ArIndex from '../../resources/js/Pages/Accounting/ArInvoices/Index.vue'
import ArShow from '../../resources/js/Pages/Accounting/ArInvoices/Show.vue'
import JeIndex from '../../resources/js/Pages/Accounting/JournalEntries/Index.vue'
import JeReport from '../../resources/js/Pages/Accounting/JournalEntries/Report.vue'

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
    // "today" is fixed: 15 June 2026 (midday, so no time-zone edge)
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 5, 15, 12, 0, 0))
})
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals() })

// ══════════════════════════════════════════════════════════════════
//  AP INVOICES — index
// ══════════════════════════════════════════════════════════════════
const apInv = (over = {}) => ({
    id: 1, invoice_type: 'cattle', status: 'open', paid: '0', matched_accruals_count: 0,
    due_date: '2026-07-01', ...over,
})
const apProps = (rows = [], filters = {}) => ({ invoices: { data: rows }, aging: {}, filters })

describe('AP Invoices — match status', () => {
    test('a cattle invoice with no matched receipts is Unmatched', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).matchStatus(apInv())).toBe('unmatched')
        expect(state(w).matchLabel(apInv())).toBe('Unmatched')
    })

    test('one or more matched receipts → Matched (inventory too)', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).matchStatus(apInv({ matched_accruals_count: 1 }))).toBe('matched')
        expect(state(w).matchStatus(apInv({ invoice_type: 'inventory', matched_accruals_count: 3 }))).toBe('matched')
    })

    test('an "other" invoice has no receipts to match: always Direct', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).matchStatus(apInv({ invoice_type: 'other' }))).toBe('direct')
        expect(state(w).matchStatus(apInv({ invoice_type: 'other', matched_accruals_count: 5 }))).toBe('direct')
    })

    test('a missing count counts as zero', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).matchStatus({ invoice_type: 'cattle' })).toBe('unmatched')
    })

    test('the match filter works on the loaded page only and is never sent to the server', () => {
        const rows = [
            apInv({ id: 1 }),
            apInv({ id: 2, matched_accruals_count: 2 }),
            apInv({ id: 3, invoice_type: 'other' }),
        ]
        const w = open(ApIndex, apProps(rows))
        expect(state(w).filteredRows).toHaveLength(3)
        state(w).af.match_status = 'matched'
        expect(state(w).filteredRows.map((r) => r.id)).toEqual([2])
        state(w).af.match_status = 'direct'
        expect(state(w).filteredRows.map((r) => r.id)).toEqual([3])
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).not.toHaveProperty('match_status')
    })
})

describe('AP Invoices — buttons and filters', () => {
    test('reference is AP- plus the number padded to 5 digits', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).apRef(7)).toBe('AP-00007')
        expect(state(w).apRef(12345)).toBe('AP-12345')
    })

    test('past-due is a strict comparison with today (15 Jun 2026)', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).isPastDue('2026-06-14')).toBe(true)
        expect(state(w).isPastDue('2026-06-15')).toBeFalsy()   // due today is not late yet
        expect(state(w).isPastDue('2026-06-16')).toBeFalsy()
        expect(state(w).isPastDue(null)).toBeFalsy()
    })

    test('edit: needs permission, and not on paid or cancelled invoices', () => {
        asUser(['edit ap_invoices'])
        const w = open(ApIndex, apProps())
        expect(state(w).canEdit(apInv({ status: 'open' }))).toBe(true)
        expect(state(w).canEdit(apInv({ status: 'partially_paid' }))).toBe(true)
        expect(state(w).canEdit(apInv({ status: 'paid' }))).toBe(false)
        expect(state(w).canEdit(apInv({ status: 'cancelled' }))).toBe(false)
        asUser([])
        expect(state(open(ApIndex, apProps())).canEdit(apInv())).toBe(false)
    })

    test('delete: permission AND open AND nothing paid yet', () => {
        asUser(['delete ap_invoices'])
        const w = open(ApIndex, apProps())
        expect(state(w).canDelete(apInv({ status: 'open', paid: '0' }))).toBe(true)
        expect(state(w).canDelete(apInv({ status: 'open', paid: '0.00' }))).toBe(true)
        expect(state(w).canDelete(apInv({ status: 'open', paid: '10' }))).toBe(false)
        expect(state(w).canDelete(apInv({ status: 'partially_paid', paid: '0' }))).toBe(false)
        asUser([])
        expect(state(open(ApIndex, apProps())).canDelete(apInv())).toBe(false)
    })

    test('a super admin has every permission', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).canCreate).toBe(true)
        expect(state(w).canEdit(apInv())).toBe(true)
        expect(state(w).canDelete(apInv())).toBe(true)
    })

    test('search sends only the filled filters', () => {
        const w = open(ApIndex, apProps([], { status: 'open' }))
        Object.assign(state(w).af, { supplier_id: 4, date_from: '2026-01-01' })
        state(w).applyFilters()
        expect(router.get.mock.calls[0][0]).toBe('/ap-invoices.index')
        expect(router.get.mock.calls[0][1]).toEqual({ supplier_id: 4, status: 'open', date_from: '2026-01-01' })
    })

    test('clear empties every filter, including the match one, and reloads the plain list', () => {
        const w = open(ApIndex, apProps([], { status: 'open' }))
        state(w).af.match_status = 'matched'
        state(w).clearFilters()
        expect(Object.values(state(w).af).every((v) => v === '')).toBe(true)
        expect(router.get.mock.calls[0]).toEqual(['/ap-invoices.index'])
    })

    test('delete asks first, then deletes that invoice; success closes the box', () => {
        const w = open(ApIndex, apProps())
        state(w).openDelete(apInv({ id: 9 }))
        state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/ap-invoices.destroy/9')
        expect(state(w).deleting).toBe(true)
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteTarget).toBeNull()
        expect(state(w).deleting).toBe(false)
    })

    test('a refused delete keeps the box and stops the spinner', () => {
        const w = open(ApIndex, apProps())
        state(w).openDelete(apInv({ id: 9 }))
        state(w).doDelete()
        router.delete.mock.calls[0][1].onError()
        expect(state(w).deleteTarget).not.toBeNull()
        expect(state(w).deleting).toBe(false)
    })

    test('doDelete with nothing chosen does nothing', () => {
        const w = open(ApIndex, apProps())
        state(w).doDelete()
        expect(router.delete).not.toHaveBeenCalled()
    })

    test('amounts show two decimals; blank is 0.00', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).fmt('1234.5')).toBe('1,234.50')
        expect(state(w).fmt(null)).toBe('0.00')
    })

    test('badge colours: paid green, overdue red, unknown grey', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).statusBadgeClass('paid')).toBe('cv-badge-green')
        expect(state(w).statusBadgeClass('overdue')).toBe('cv-badge-danger')
        expect(state(w).statusBadgeClass('???')).toBe('cv-badge-neutral')
        expect(state(w).typeBadgeClass('cattle')).toBe('cv-badge-green')
        expect(state(w).typeBadgeClass('zzz')).toBe('cv-badge-neutral')
    })

    test('the aging bar has the five buckets in order', () => {
        const w = open(ApIndex, apProps())
        expect(state(w).agingBuckets.map((b) => b.key)).toEqual(['current', '1_30', '31_60', '61_90', 'over_90'])
    })
})

// ══════════════════════════════════════════════════════════════════
//  AP INVOICES — detail (matching receipts)
// ══════════════════════════════════════════════════════════════════
const apShowProps = (extra = {}) => ({
    invoice: { id: 5, reference: '', date: '2026-06-01', due_date: null, total: '1500.5', paid: '500', balance: '1000.5', currency: 'EGP', status: 'open' },
    pendingAccruals: {
        matched: [],
        unmatched: [{ id: 1, total: 100.25 }, { id: 2, total: 200.5 }, { id: 3, total: 50 }],
    },
    ...extra,
})

describe('AP Invoice page — matching receipts', () => {
    test('selected total adds only the ticked receipts: 100.25 + 50 = 150.25', () => {
        const w = open(ApShow, apShowProps())
        state(w).selectedTxIds = [1, 3]
        expect(state(w).selectedTotal).toBe(150.25)
    })

    test('nothing ticked → 0', () => {
        expect(state(open(ApShow, apShowProps())).selectedTotal).toBe(0)
    })

    test('opening the confirm box copies the ticked ids into the form', () => {
        const w = open(ApShow, apShowProps())
        state(w).selectedTxIds = [2, 3]
        state(w).openMatchConfirm()
        expect(state(w).matchForm.transaction_ids).toEqual([2, 3])
        expect(state(w).showMatchModal).toBe(true)
    })

    test('confirming sends a PATCH with the ids to this invoice; success clears the ticks', () => {
        const w = open(ApShow, apShowProps())
        state(w).selectedTxIds = [1, 2]
        state(w).confirmMatch()
        expect(saved[0]).toMatchObject({ method: 'patch', url: '/ap-invoices.match-accruals/5' })
        expect(saved[0].data.transaction_ids).toEqual([1, 2])
        saved[0].options.onSuccess()
        expect(state(w).showMatchModal).toBe(false)
        expect(state(w).selectedTxIds).toEqual([])
    })

    test('un-matching targets this invoice AND that receipt', () => {
        const w = open(ApShow, apShowProps())
        state(w).openUnmatch({ id: 77 })
        expect(state(w).showUnmatchModal).toBe(true)
        state(w).confirmUnmatch()
        expect(saved[0]).toMatchObject({ method: 'patch', url: '/ap-invoices.unmatch-accrual/5/77' })
        saved[0].options.onSuccess()
        expect(state(w).showUnmatchModal).toBe(false)
        expect(state(w).unmatchTarget).toBeNull()
    })

    test('header: reference falls back to AP-00005; amounts carry the currency', () => {
        const w = open(ApShow, apShowProps())
        const f = Object.fromEntries(state(w).headerFields.map((x) => [x.label, x]))
        const values = state(w).headerFields.map((x) => x.value)
        expect(values[0]).toBe('AP-00005')
        expect(values[2]).toBe('—')                    // no due date
        expect(values[3]).toBe('1,500.50 EGP')
        expect(values[4]).toBe('500.00 EGP')
        expect(values[5]).toBe('1,000.50 EGP')
        expect(f).toBeTruthy()
    })

    test('an own reference wins over the generated one', () => {
        const w = open(ApShow, apShowProps({ invoice: { ...apShowProps().invoice, reference: 'SUP-77' } }))
        expect(state(w).headerFields[0].value).toBe('SUP-77')
    })

    test('balance is red while something is owed, green when settled', () => {
        const owed = state(open(ApShow, apShowProps())).headerFields[5].color
        const settled = state(open(ApShow, apShowProps({ invoice: { ...apShowProps().invoice, balance: '0' } }))).headerFields[5].color
        expect(owed).toContain('danger')
        expect(settled).toContain('success')
    })

    test('exchange rate shows 4 to 6 decimals; blank means 1', () => {
        const w = open(ApShow, apShowProps())
        expect(state(w).fmtRate('48.5')).toBe('48.5000')
        expect(state(w).fmtRate('48.123456')).toBe('48.123456')
        expect(state(w).fmtRate(null)).toBe('1.0000')
    })

    test('edit permission', () => {
        expect(state(open(ApShow, apShowProps())).canEdit).toBe(true)
        asUser([])
        expect(state(open(ApShow, apShowProps())).canEdit).toBe(false)
        asUser(['edit ap_invoices'])
        expect(state(open(ApShow, apShowProps())).canEdit).toBe(true)
    })

    test('status words and colours', () => {
        const w = open(ApShow, apShowProps())
        expect(state(w).statusLabel('partially_paid')).toBe('Partial')
        expect(state(w).statusLabel('weird')).toBe('weird')
        expect(state(w).badgeClass('open')).toBe('cv-badge-info')
        expect(state(w).stripeClass('overdue')).toBe('cv-card-stripe-red')
    })
})

// ══════════════════════════════════════════════════════════════════
//  AR INVOICES
// ══════════════════════════════════════════════════════════════════
const arInv = (over = {}) => ({ id: 1, status: 'open', paid: '0', payment_count: 0, ...over })
const arProps = (rows = [], filters = {}) => ({ invoices: { data: rows }, aging: {}, filters })

describe('AR Invoices — collection filter', () => {
    const rows = [
        arInv({ id: 1 }),                                                        // nothing received
        arInv({ id: 2, status: 'partially_paid', payment_count: 1 }),            // part received
        arInv({ id: 3, status: 'paid', payment_count: 2 }),                      // fully received
        arInv({ id: 4, status: 'paid', payment_count: 0 }),                      // paid with no payment record (e.g. credit)
        arInv({ id: 5, status: 'open', payment_count: 3 }),                      // received, still open
    ]

    test('no filter shows everything', () => {
        expect(state(open(ArIndex, arProps(rows))).visibleRows).toHaveLength(5)
    })

    test('Collected = status paid, whatever the payment count', () => {
        const w = open(ArIndex, arProps(rows))
        state(w).matchFilter = 'collected'
        expect(state(w).visibleRows.map((r) => r.id)).toEqual([3, 4])
    })

    test('Partial = at least one payment AND not paid', () => {
        const w = open(ArIndex, arProps(rows))
        state(w).matchFilter = 'partial'
        expect(state(w).visibleRows.map((r) => r.id)).toEqual([2, 5])
    })

    test('Uncollected = no payments AND not paid', () => {
        const w = open(ArIndex, arProps(rows))
        state(w).matchFilter = 'open'
        expect(state(w).visibleRows.map((r) => r.id)).toEqual([1])
    })

    test('every invoice falls in exactly one of the three groups', () => {
        const w = open(ArIndex, arProps(rows))
        const seen = []
        for (const f of ['collected', 'partial', 'open']) {
            state(w).matchFilter = f
            seen.push(...state(w).visibleRows.map((r) => r.id))
        }
        expect(seen.sort()).toEqual([1, 2, 3, 4, 5])
    })

    test('the collection filter is not part of what the server receives', () => {
        const w = open(ArIndex, arProps(rows))
        state(w).matchFilter = 'partial'
        state(w).af.customer_id = 3
        state(w).applyFilters()
        expect(router.get.mock.calls[0][1]).toEqual({ customer_id: 3 })
    })

    test('clear also resets the collection filter', () => {
        const w = open(ArIndex, arProps(rows))
        state(w).matchFilter = 'partial'
        state(w).clearFilters()
        expect(state(w).matchFilter).toBe('')
        expect(router.get.mock.calls[0]).toEqual(['/ar-invoices.index'])
    })
})

describe('AR Invoices — buttons', () => {
    test('reference AR-00042; past due is strict', () => {
        const w = open(ArIndex, arProps())
        expect(state(w).arRef(42)).toBe('AR-00042')
        expect(state(w).isPastDue('2026-06-14')).toBe(true)
        expect(state(w).isPastDue('2026-06-15')).toBeFalsy()
    })

    test('edit and delete follow the same rules as AP, with ar_invoices permissions', () => {
        asUser(['edit ar_invoices', 'delete ar_invoices'])
        const w = open(ArIndex, arProps())
        expect(state(w).canEdit(arInv())).toBe(true)
        expect(state(w).canEdit(arInv({ status: 'paid' }))).toBe(false)
        expect(state(w).canDelete(arInv())).toBe(true)
        expect(state(w).canDelete(arInv({ paid: '1' }))).toBe(false)
        asUser(['edit ap_invoices', 'delete ap_invoices'])       // the AP permissions must not leak in
        const x = open(ArIndex, arProps())
        expect(x.vm.$.setupState.canEdit(arInv())).toBe(false)
        expect(x.vm.$.setupState.canDelete(arInv())).toBe(false)
    })

    test('delete calls the AR route for that invoice', () => {
        const w = open(ArIndex, arProps())
        state(w).openDelete(arInv({ id: 4 }))
        state(w).doDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/ar-invoices.destroy/4')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteTarget).toBeNull()
    })

    test('money and rate formats', () => {
        const w = open(ArIndex, arProps())
        expect(state(w).fmt('99.9')).toBe('99.90')
        expect(state(w).fmtRate('')).toBe('1.0000')
        expect(state(w).statusLabel('partially_paid')).toBe('Partial')
    })

    test('an open AR invoice is green (an asset), unlike AP where it is blue', () => {
        expect(state(open(ArIndex, arProps())).statusBadgeClass('open')).toBe('cv-badge-green')
    })
})

describe('AR Invoice page', () => {
    const inv = { id: 3, reference: '', date: '2026-06-01', due_date: '2026-06-30', total: '2500', paid: '1000', balance: '1500', currency: 'USD' }

    test('header: AR-00003 fallback, due date shown, amounts with currency', () => {
        const w = open(ArShow, { invoice: inv })
        const v = state(w).headerFields.map((x) => x.value)
        expect(v).toEqual(['AR-00003', '2026-06-01', '2026-06-30', '2,500.00 USD', '1,000.00 USD', '1,500.00 USD'])
    })

    test('no due date shows a dash; own reference wins', () => {
        const w = open(ArShow, { invoice: { ...inv, due_date: null, reference: 'CUS-9' } })
        expect(state(w).headerFields[0].value).toBe('CUS-9')
        expect(state(w).headerFields[2].value).toBe('—')
    })

    test('permission to edit', () => {
        expect(state(open(ArShow, { invoice: inv })).canEdit).toBe(true)
        asUser(['edit ap_invoices'])
        expect(state(open(ArShow, { invoice: inv })).canEdit).toBe(false)
        asUser(['edit ar_invoices'])
        expect(state(open(ArShow, { invoice: inv })).canEdit).toBe(true)
    })

    test('Arabic status words', async () => {
        const w = open(ArShow, { invoice: inv })
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).statusLabel('paid')).toBe('مدفوعة')
    })
})

// ══════════════════════════════════════════════════════════════════
//  JOURNAL ENTRIES — index
// ══════════════════════════════════════════════════════════════════
const je = (over = {}) => ({ id: 1, status: 'draft', entry_type: 'manual', source_type: null, is_balanced: true, ...over })
const jeProps = (rows = [], filters = {}, total = rows.length) => ({ entries: { data: rows, total }, fiscalYears: [], filters })

describe('Journal Entries — which buttons appear', () => {
    test('a manual draft: edit, post and delete — not reverse', () => {
        const w = open(JeIndex, jeProps())
        const e = je()
        expect([state(w).canEdit(e), state(w).canPost(e), state(w).canDelete(e), state(w).canReverse(e)])
            .toEqual([true, true, true, false])
    })

    test('a posted entry can only be reversed', () => {
        const w = open(JeIndex, jeProps())
        const e = je({ status: 'posted' })
        expect([state(w).canEdit(e), state(w).canPost(e), state(w).canDelete(e), state(w).canReverse(e)])
            .toEqual([false, false, false, true])
    })

    test('a reversed entry has no buttons', () => {
        const w = open(JeIndex, jeProps())
        const e = je({ status: 'reversed' })
        expect([state(w).canEdit(e), state(w).canPost(e), state(w).canDelete(e), state(w).canReverse(e)])
            .toEqual([false, false, false, false])
    })

    test('an automatic draft (from a sale, say) can be posted but never edited or deleted', () => {
        const w = open(JeIndex, jeProps())
        const e = je({ entry_type: 'sale', source_type: 'App\\Models\\SalesRecord' })
        expect(state(w).isAutoEntry(e)).toBe(true)
        expect([state(w).canEdit(e), state(w).canPost(e), state(w).canDelete(e)]).toEqual([false, true, false])
    })

    test('opening-balance entries count as manual even though they have a source', () => {
        const w = open(JeIndex, jeProps())
        const e = je({ entry_type: 'opening_balance', source_type: 'App\\Models\\OpeningBalance' })
        expect(state(w).isAutoEntry(e)).toBe(false)
        expect(state(w).canEdit(e)).toBe(true)
    })

    test('an entry with no source is manual whatever its type', () => {
        const w = open(JeIndex, jeProps())
        expect(state(w).isAutoEntry(je({ entry_type: 'sale', source_type: null }))).toBe(false)
    })
})

describe('Journal Entries — counters and words', () => {
    test('counters count the page shown; total comes from the server', () => {
        const rows = [je({ id: 1, status: 'posted' }), je({ id: 2, status: 'posted' }), je({ id: 3 }), je({ id: 4, is_balanced: false })]
        const w = open(JeIndex, jeProps(rows, {}, 57))
        expect(state(w).totalEntries).toBe(57)
        expect(state(w).postedCount).toBe(2)
        expect(state(w).draftCount).toBe(2)
        expect(state(w).unbalancedCount).toBe(1)
    })

    test('no data at all gives zeros', () => {
        const w = open(JeIndex, { entries: null, fiscalYears: [], filters: null })
        expect(state(w).totalEntries).toBe(0)
        expect(state(w).allEntries).toEqual([])
    })

    test('type words; unknown types show as they are', () => {
        const w = open(JeIndex, jeProps())
        expect(state(w).typeLabel('opening_balance')).toBe('Opening Balance')
        expect(state(w).typeLabel('labor_overhead_accrual')).toBe('Labor Accrual')
        expect(state(w).typeLabel('brand_new')).toBe('brand_new')
        expect(state(w).statusLabel('reversed')).toBe('Reversed')
    })

    test('amounts have two decimals; blank is 0.00', () => {
        const w = open(JeIndex, jeProps())
        expect(state(w).formatAmount('1234.5')).toBe('1,234.50')
        expect(state(w).formatAmount(undefined)).toBe('0.00')
    })
})

describe('Journal Entries — filters', () => {
    test('starting filters come from the server answer', () => {
        const w = open(JeIndex, jeProps([], { status: 'posted', reference: 'JE-1' }))
        expect(state(w).localFilters.status).toBe('posted')
        expect(state(w).localFilters.entry_type).toBe('')
        expect(state(w).hasActiveFilters).toBe(true)
    })

    test('no filters → not active', () => {
        expect(state(open(JeIndex, jeProps())).hasActiveFilters).toBe(false)
    })

    test('search sends the filter box as it is', () => {
        const w = open(JeIndex, jeProps())
        state(w).localFilters.status = 'draft'
        state(w).applyFilters()
        expect(router.get.mock.calls[0][0]).toBe('/journal-entries.index')
        expect(router.get.mock.calls[0][1]).toMatchObject({ status: 'draft', entry_type: '' })
    })

    test('clear empties the box and searches again', () => {
        const w = open(JeIndex, jeProps([], { status: 'posted' }))
        state(w).clearFilters()
        expect(state(w).hasActiveFilters).toBe(false)
        expect(router.get).toHaveBeenCalledTimes(1)
    })

    test('paging goes to the given address; a missing address does nothing', () => {
        const w = open(JeIndex, jeProps())
        state(w).goToPage('/journal-entries?page=2')
        expect(router.get.mock.calls[0][0]).toBe('/journal-entries?page=2')
        state(w).goToPage(null)
        expect(router.get).toHaveBeenCalledTimes(1)
    })
})

describe('Journal Entries — post, reverse, delete', () => {
    test('post sends PATCH for that entry; success closes the box', () => {
        const w = open(JeIndex, jeProps())
        state(w).openPost(je({ id: 8 }))
        expect(state(w).postModal).toBe(true)
        state(w).confirmPost()
        expect(router.patch.mock.calls[0][0]).toBe('/journal-entries.post/8')
        router.patch.mock.calls[0][2].onSuccess()
        expect(state(w).postModal).toBe(false)
        expect(state(w).postTarget).toBeNull()
    })

    test('reversal date starts as TODAY (15 Jun 2026) with an empty description', () => {
        const w = open(JeIndex, jeProps())
        state(w).openRev(je({ id: 3, status: 'posted' }))
        expect(state(w).revForm).toEqual({ reversal_date: '2026-06-15', reversal_description: '' })
    })

    test('reverse posts the date and description for that entry', () => {
        const w = open(JeIndex, jeProps())
        state(w).openRev(je({ id: 3, status: 'posted' }))
        state(w).revForm.reversal_description = 'Wrong account'
        state(w).confirmRev()
        const [url, body] = router.post.mock.calls[0]
        expect(url).toBe('/journal-entries.reverse/3')
        expect(body).toEqual({ reversal_date: '2026-06-15', reversal_description: 'Wrong account' })
        router.post.mock.calls[0][2].onSuccess()
        expect(state(w).revModal).toBe(false)
    })

    test('delete calls DELETE for that entry and closes on success', () => {
        const w = open(JeIndex, jeProps())
        state(w).openDel(je({ id: 5 }))
        state(w).confirmDel()
        expect(router.delete.mock.calls[0][0]).toBe('/journal-entries.destroy/5')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).delModal).toBe(false)
    })
})

describe('Journal Entries — Journal Book date range', () => {
    test('the box starts with the dates already in the filter', () => {
        const w = open(JeIndex, jeProps([], { date_from: '2026-01-01', date_to: '2026-03-31' }))
        state(w).openReport()
        expect(state(w).reportModal).toBe(true)
        expect(state(w).reportForm).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
    })

    test('valid only with both dates and from ≤ to (same day is fine)', () => {
        const w = open(JeIndex, jeProps())
        const ok = (a, b) => { Object.assign(state(w).reportForm, { date_from: a, date_to: b }); return state(w).reportFormValid }
        expect(ok('', '')).toBe(false)
        expect(ok('2026-01-01', '')).toBe(false)
        expect(ok('', '2026-01-31')).toBe(false)
        expect(ok('2026-02-01', '2026-01-31')).toBe(false)
        expect(ok('2026-01-31', '2026-01-31')).toBe(true)
        expect(ok('2026-01-01', '2026-12-31')).toBe(true)
    })

    test('an invalid range sends nothing; a valid one asks for the report', () => {
        const w = open(JeIndex, jeProps())
        Object.assign(state(w).reportForm, { date_from: '2026-02-01', date_to: '2026-01-01' })
        state(w).submitReport()
        expect(router.get).not.toHaveBeenCalled()
        Object.assign(state(w).reportForm, { date_from: '2026-01-01', date_to: '2026-01-31' })
        state(w).submitReport()
        expect(router.get.mock.calls[0]).toEqual(['/journal-entries.report', { date_from: '2026-01-01', date_to: '2026-01-31' }])
    })
})

// ══════════════════════════════════════════════════════════════════
//  JOURNAL BOOK REPORT (#52)
// ══════════════════════════════════════════════════════════════════
const book = (d, c, extra = {}) => ({ report: [], grandDebit: d, grandCredit: c, filters: { date_from: '2026-01-01', date_to: '2026-01-31' }, entryCount: 0, ...extra })

describe('Journal Book — balance check (|Dr − Cr| ≤ 0.005)', () => {
    test.each([
        ['1000.00', '1000.00', true],
        ['1000.005', '1000.00', true],      // exactly half a piaster: allowed
        ['1000.00', '1000.005', true],
        ['1000.006', '1000.00', false],
        ['1000.01', '1000.00', false],
        ['0', '0', true],
        ['0.005', '0', true],               // exactly 0.005 is still inside the tolerance
        ['0', '0.005', true],
        ['0.0051', '0', false],
    ])('Dr %s vs Cr %s → balanced = %s', (d, c, expected) => {
        expect(state(open(JeReport, book(d, c))).isBalanced).toBe(expected)
    })

    test('0.015 vs 0.01 differ by exactly 0.005 and count as balanced', () => {
        expect(state(open(JeReport, book('0.015', '0.01'))).isBalanced).toBe(true)
    })

    test('0.016 vs 0.01 differ by 0.006 → not balanced', () => {
        expect(state(open(JeReport, book('0.016', '0.01'))).isBalanced).toBe(false)
    })
})

describe('Journal Book — numbers and words', () => {
    test('a zero amount shows a dash in lines, but 0.00 in totals', () => {
        const w = open(JeReport, book('0', '0'))
        expect(state(w).fmt(0)).toBe('—')
        expect(state(w).fmt('0.00')).toBe('—')
        expect(state(w).fmt(null)).toBe('—')
        expect(state(w).fmtTotal(0)).toBe('0.00')
        expect(state(w).fmt('12345.6')).toBe('12,345.60')
    })

    test('the type word follows the language', async () => {
        const w = open(JeReport, book('1', '1'))
        expect(state(w).typeLabel('feed_consumption')).toBe('Feed Consumption')
        expect(state(w).typeLabel('mystery')).toBe('mystery')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).typeLabel('sale')).toBe('مبيعات')
    })

    test('the print date is today (15 June 2026)', () => {
        expect(state(open(JeReport, book('1', '1'))).printedOn).toContain('2026')
        expect(state(open(JeReport, book('1', '1'))).printedOn).toContain('June')
    })
})
