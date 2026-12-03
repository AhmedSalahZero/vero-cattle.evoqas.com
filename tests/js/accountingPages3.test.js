// ══════════════════════════════════════════════════════════════════
//  accountingPages3.test.js   (batch 3a-2, part 2)
//
//    Bank Statements   / Index   (filters, grouping by month, upload)
//    Fiscal Years      / Index   (counts, next year, close/lock/delete)
//    FX Rates          / Index   (how old a rate is, what is saved)
//    Journal Entries   / Show    (Dr / Cr balance, buttons)
//    Statements        / Index   (customer / supplier / stock / ledger)
//    Reports           / Index   (what each report asks the server)
//    Analytics         / Index   (ratio good / fair / weak)
//
//  Every expected value is worked out by hand beside its test.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Bank from '../../resources/js/Pages/Accounting/BankStatements/Index.vue'
import FiscalYears from '../../resources/js/Pages/Accounting/FiscalYears/Index.vue'
import FxRates from '../../resources/js/Pages/Accounting/FxRates/Index.vue'
import JeShow from '../../resources/js/Pages/Accounting/JournalEntries/Show.vue'
import Statements from '../../resources/js/Pages/Accounting/Statements/Index.vue'
import Reports from '../../resources/js/Pages/Accounting/Reports/Index.vue'
import Analytics from '../../resources/js/Pages/Accounting/Analytics/Index.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })
const router = inertiaMock.router
const asUser = (permissions = [], isSuper = false, extra = {}) =>
    setPageProps({ auth: { user: { name: 'T', is_super_admin: isSuper, permissions, ...extra } } })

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
//  BANK STATEMENTS
// ══════════════════════════════════════════════════════════════════
const bl = (id, date, over = {}) => ({ id, date, is_matched: false, is_reconciled: false, amount: 100, description: 'x', ...over })
const bankProps = (rows = [], extra = {}) => ({
    lines: { data: rows }, summary: null, accounts: [{ id: 3, code: '1510' }], filters: {}, companies: [], selectedCompanyId: 4, ...extra,
})

describe('Bank Statements — status of a line', () => {
    test('reconciled beats matched; matched beats unmatched', () => {
        const w = open(Bank, bankProps())
        expect(state(w).statusBadgeClass(bl(1, '2026-06-01', { is_reconciled: true, is_matched: true }))).toContain('success')
        expect(state(w).statusBadgeClass(bl(1, '2026-06-01', { is_matched: true }))).toContain('info')
        expect(state(w).statusBadgeClass(bl(1, '2026-06-01'))).toContain('warning')
        expect(state(w).statusLabel(bl(1, '2026-06-01', { is_reconciled: true }))).toBe(state(w).ui.badgeReconciled)
        expect(state(w).statusLabel(bl(1, '2026-06-01', { is_matched: true }))).toBe(state(w).ui.badgeMatched)
        expect(state(w).statusLabel(bl(1, '2026-06-01'))).toBe(state(w).ui.badgeUnmatched)
    })

    test('amounts show without sign (the column says in/out)', () => {
        const w = open(Bank, bankProps())
        expect(state(w).fmtAmount(-1234.5)).toBe('1,234.50')
        expect(state(w).fmtAmount('99')).toBe('99.00')
    })

    test('empty date shows a dash', () => {
        expect(state(open(Bank, bankProps())).fmtDate(null)).toBe('—')
    })

    test('with no summary from the server everything is zero', () => {
        expect(state(open(Bank, bankProps())).summaryData).toEqual({
            total_lines: 0, reconciled_lines: 0, unmatched_lines: 0, reconciled_pct: 0, total_in: 0, total_out: 0,
        })
    })
})

describe('Bank Statements — filters sent to the server', () => {
    const run = (set) => {
        const w = open(Bank, bankProps())
        Object.assign(state(w).filters, { company_id: '' }, set)
        state(w).applyFilters()
        return router.get.mock.calls.at(-1)[1]
    }

    test('only filled filters are sent', () => {
        expect(run({ account_id: 3, search: 'rent' })).toEqual({ account_id: 3, search: 'rent' })
    })

    test('"unmatched" asks for is_matched = 0', () => {
        expect(run({ status: 'unmatched' })).toEqual({ is_matched: 0 })
    })

    test('"matched" means matched but not yet reconciled', () => {
        expect(run({ status: 'matched' })).toEqual({ is_matched: 1, is_reconciled: 0 })
    })

    test('"reconciled" asks for is_reconciled = 1', () => {
        expect(run({ status: 'reconciled' })).toEqual({ is_reconciled: 1 })
    })

    test('dates and company are passed along', () => {
        expect(run({ date_from: '2026-01-01', date_to: '2026-01-31', company_id: 4 }))
            .toEqual({ date_from: '2026-01-01', date_to: '2026-01-31', company_id: 4 })
    })

    test('typing searches by itself, but only 450 ms after the last key', async () => {
        vi.useRealTimers()
        vi.useFakeTimers()
        const w = open(Bank, bankProps())
        state(w).filters.search = 'r'
        await nextTick()
        vi.advanceTimersByTime(300)
        state(w).filters.search = 're'
        await nextTick()
        vi.advanceTimersByTime(300)                  // 600 ms in total, but only 300 since the last key
        expect(router.get).not.toHaveBeenCalled()
        vi.advanceTimersByTime(200)
        expect(router.get).toHaveBeenCalledTimes(1)
        expect(router.get.mock.calls[0][1]).toEqual({ search: 're', company_id: 4 })
    })
})

describe('Bank Statements — grouped by month', () => {
    const rows = [
        bl(1, '2026-06-20', { is_reconciled: true }),
        bl(2, '2026-06-05'),
        bl(3, '2026-04-10', { is_reconciled: true }),
        bl(4, null),
        bl(5, 'not-a-date'),
        bl(6, '2026-05-12'),
    ]

    test('months run newest first, undated lines come last', () => {
        const w = open(Bank, bankProps(rows))
        expect(state(w).groupedLines.map((g) => g.key)).toEqual(['2026-06', '2026-05', '2026-04', '__no_date__'])
    })

    test('each group counts its lines and its reconciled lines', () => {
        const w = open(Bank, bankProps(rows))
        const june = state(w).groupedLines[0]
        expect(june.totalRows).toBe(2)
        expect(june.reconciledRows).toBe(1)
        const none = state(w).groupedLines.at(-1)
        expect(none.lines.map((l) => l.id)).toEqual([4, 5])
    })

    test('month names: June 2026; undated shows "No Date" (Arabic: بدون تاريخ)', async () => {
        const w = open(Bank, bankProps(rows))
        expect(state(w).monthLabel('2026-06')).toContain('June')
        expect(state(w).monthLabel('__no_date__')).toBe('No Date')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).monthLabel('__no_date__')).toBe('بدون تاريخ')
    })

    test('only the newest month starts open', () => {
        const w = open(Bank, bankProps(rows))
        expect(state(w).collapsedGroups).toEqual({ '2026-06': false, '2026-05': true, '2026-04': true, '__no_date__': true })
        expect(state(w).allGroupsExpanded).toBe(false)
    })

    test('open all / close all / one group', () => {
        const w = open(Bank, bankProps(rows))
        state(w).expandAllGroups()
        expect(state(w).allGroupsExpanded).toBe(true)
        state(w).collapseAllGroups()
        expect(Object.values(state(w).collapsedGroups).every(Boolean)).toBe(true)
        state(w).toggleGroup('2026-05')
        expect(state(w).collapsedGroups['2026-05']).toBe(false)
    })

    test('a new page of data keeps the choices the user made', async () => {
        const w = open(Bank, bankProps(rows))
        state(w).toggleGroup('2026-05')                          // user opens May
        await w.setProps({ lines: { data: [...rows, bl(7, '2026-03-02')] } })
        expect(state(w).collapsedGroups['2026-05']).toBe(false)  // still open
        expect(state(w).collapsedGroups['2026-03']).toBe(true)   // the new month starts closed
    })
})

describe('Bank Statements — add, edit, match, reconcile, delete', () => {
    test('a new line starts empty and dated today', () => {
        const w = open(Bank, bankProps())
        state(w).openAdd()
        expect(state(w).editingLine).toBeNull()
        expect(state(w).lineForm.date).toBe('2026-06-15')
        expect(state(w).showLineModal).toBe(true)
    })

    test('a reconciled line cannot be edited', () => {
        const w = open(Bank, bankProps())
        state(w).openEdit(bl(1, '2026-06-01', { is_reconciled: true }))
        expect(state(w).showLineModal).toBe(false)
    })

    test('editing loads the line into the form', () => {
        const w = open(Bank, bankProps())
        state(w).openEdit(bl(8, '2026-06-01', { account: { id: 3 }, amount: -250, description: 'Fee', reference: null }))
        expect(state(w).lineForm).toMatchObject({ account_id: 3, date: '2026-06-01', amount: -250, description: 'Fee', reference: '' })
    })

    test('saving: new line → POST store, edited line → PUT update with its id', () => {
        const w = open(Bank, bankProps())
        state(w).openAdd()
        state(w).submitLine()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/bank-statements.store' })
        saved[0].options.onSuccess()
        expect(state(w).showLineModal).toBe(false)

        saved.length = 0
        state(w).openEdit(bl(8, '2026-06-01'))
        state(w).submitLine()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/bank-statements.update/8' })
    })

    test('match sends the chosen journal entry; the box starts empty', () => {
        const w = open(Bank, bankProps())
        state(w).matchForm.journal_entry_id = 99      // left over from before
        state(w).openMatch(bl(5, '2026-06-01'))
        expect(state(w).matchForm.journal_entry_id).toBe('')
        state(w).matchForm.journal_entry_id = 12
        state(w).submitMatch()
        expect(saved[0]).toMatchObject({ method: 'patch', url: '/bank-statements.match/5' })
        expect(saved[0].data.journal_entry_id).toBe(12)
    })

    test('unmatch, reconcile and delete each hit their own route for that line', () => {
        const w = open(Bank, bankProps())
        state(w).openUnmatch(bl(5, '2026-06-01'));   state(w).submitUnmatch()
        state(w).openReconcile(bl(6, '2026-06-01')); state(w).submitReconcile()
        state(w).openDelete(bl(7, '2026-06-01'));    state(w).submitDelete()
        expect(saved.map((s) => [s.method, s.url])).toEqual([
            ['patch', '/bank-statements.unmatch/5'],
            ['patch', '/bank-statements.reconcile/6'],
            ['delete', '/bank-statements.destroy/7'],
        ])
        saved.forEach((s) => s.options.onSuccess())
        expect(state(w).showUnmatchModal).toBe(false)
        expect(state(w).showReconcileModal).toBe(false)
        expect(state(w).showDeleteModal).toBe(false)
    })

    test('permissions: each button has its own', () => {
        asUser(['create bank_statements'])
        const w = open(Bank, bankProps())
        expect([state(w).canCreate, state(w).canEdit, state(w).canDelete]).toEqual([true, false, false])
    })
})

describe('Bank Statements — upload from the template', () => {
    test('the first account is preselected', () => {
        expect(state(open(Bank, bankProps())).importForm.account_id).toBe(3)
    })

    test('no account → an error and the file picker does not open', () => {
        const w = open(Bank, bankProps([], { accounts: [] }))
        const click = vi.spyOn(state(w).uploadInputRef, 'click')
        state(w).pickUploadFile()
        expect(state(w).importForm.errors.account_id).toBe(state(w).ui.selectUploadAccount)
        expect(click).not.toHaveBeenCalled()
    })

    test('with an account the picker opens and any old error is cleared', () => {
        const w = open(Bank, bankProps())
        state(w).importForm.setError('account_id', 'old')
        const click = vi.spyOn(state(w).uploadInputRef, 'click').mockImplementation(() => {})
        state(w).pickUploadFile()
        expect(click).toHaveBeenCalledTimes(1)
        expect(state(w).importForm.errors.account_id).toBeUndefined()
    })

    test('choosing a file uploads it as a form with the account', () => {
        const w = open(Bank, bankProps())
        const file = { name: 'jan.xlsx' }
        state(w).onFilePicked({ target: { files: [file] } })
        expect(saved[0]).toMatchObject({ method: 'post', url: '/bank-statements.upload-template' })
        expect(saved[0].options.forceFormData).toBe(true)
        expect(saved[0].data.account_id).toBe(3)
    })

    test('cancelling the picker (no file) sends nothing', () => {
        const w = open(Bank, bankProps())
        state(w).onFilePicked({ target: { files: [] } })
        state(w).onFilePicked(null)
        expect(saved).toHaveLength(0)
    })

    test('upload errors from the last try are detected', () => {
        expect(state(open(Bank, bankProps())).hasLastUploadErrors).toBe(false)
        expect(state(open(Bank, bankProps([], { lastUploadErrors: { errors: ['row 3'] } }))).hasLastUploadErrors).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  FISCAL YEARS
// ══════════════════════════════════════════════════════════════════
const fy = (id, year, status = 'open') => ({ id, year, status })

describe('Fiscal Years', () => {
    test('counts by status', () => {
        const w = open(FiscalYears, { years: [fy(1, 2024, 'locked'), fy(2, 2025, 'closed'), fy(3, 2026), fy(4, 2027)] })
        expect([state(w).openCount, state(w).closedCount, state(w).lockedCount]).toEqual([2, 1, 1])
    })

    test('the next year to create is the highest + 1 (not the count)', () => {
        const w = open(FiscalYears, { years: [fy(1, 2024), fy(2, 2026), fy(3, 2025)] })
        expect(state(w).suggestYear).toBe(2027)
        expect(state(w).suggestStart).toBe('2027-01-01')
        expect(state(w).suggestEnd).toBe('2027-12-31')
    })

    test('with no years yet the suggestion is the current year (2026)', () => {
        expect(state(open(FiscalYears, { years: [] })).suggestYear).toBe(2026)
    })

    test('opening the panel fills the suggestion and clears the company', () => {
        const w = open(FiscalYears, { years: [fy(1, 2025)] })
        state(w).form.company_id = 9
        state(w).openPanel()
        expect(state(w).form).toMatchObject({ company_id: '', year: 2026, start_date: '2026-01-01', end_date: '2026-12-31' })
        expect(state(w).showPanel).toBe(true)
    })

    test('typing a year moves both dates; a silly year leaves them alone', () => {
        const w = open(FiscalYears, { years: [] })
        state(w).form.year = 2030
        state(w).onYearChange()
        expect([state(w).form.start_date, state(w).form.end_date]).toEqual(['2030-01-01', '2030-12-31'])
        state(w).form.year = 20
        state(w).onYearChange()
        expect(state(w).form.start_date).toBe('2030-01-01')
        state(w).form.year = 2100
        state(w).onYearChange()
        expect(state(w).form.start_date).toBe('2030-01-01')
        state(w).form.year = 2099
        state(w).onYearChange()
        expect(state(w).form.start_date).toBe('2099-01-01')
    })

    test('creating posts the form and closes the panel', () => {
        const w = open(FiscalYears, { years: [] })
        state(w).openPanel()
        state(w).submitCreate()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/fiscal-years.store' })
        saved[0].options.onSuccess()
        expect(state(w).showPanel).toBe(false)
    })

    test.each([
        ['close', 'patch', '/fiscal-years.close/7'],
        ['reopen', 'patch', '/fiscal-years.reopen/7'],
        ['lock', 'patch', '/fiscal-years.lock/7'],
        ['destroy', 'delete', '/fiscal-years.destroy/7'],
    ])('%s → %s %s', (action, method, url) => {
        const w = open(FiscalYears, { years: [] })
        state(w).doAction(action, 7)
        expect(router[method].mock.calls[0][0]).toBe(url)
        expect(state(w).processingId).toBe(7)
        expect(state(w).processingAct).toBe(action)
        router[method].mock.calls[0][2].onFinish()
        expect(state(w).processingId).toBeNull()
    })

    test('close / lock / delete ask first; nothing is sent until confirmed', () => {
        const w = open(FiscalYears, { years: [] })
        state(w).askConfirm('lock', fy(7, 2025))
        expect(state(w).confirmModal.show).toBe(true)
        expect(router.patch).not.toHaveBeenCalled()
        expect(state(w).confirmBody).toContain('irreversible')
        expect(state(w).confirmBody).toContain('2025')
        state(w).runConfirm()
        expect(state(w).confirmModal.show).toBe(false)
        expect(router.patch.mock.calls[0][0]).toBe('/fiscal-years.lock/7')
    })

    test('each warning says what it will do', () => {
        const w = open(FiscalYears, { years: [] })
        state(w).askConfirm('close', fy(1, 2025))
        expect(state(w).confirmBody).toContain('can be reopened')
        state(w).askConfirm('destroy', fy(1, 2025))
        expect(state(w).confirmBody).toContain('cannot be undone')
        expect(state(w).confirmTitle).toContain('Delete')
    })

    test('words and colours by status', async () => {
        const w = open(FiscalYears, { years: [] })
        expect(state(w).statusLabel('locked')).toBe('Locked')
        expect(state(w).statusLabel('weird')).toBe('weird')
        expect(state(w).fmtDate(null)).toBe('—')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).statusLabel('closed')).toBe('مغلقة')
    })
})

// ══════════════════════════════════════════════════════════════════
//  FX RATES
// ══════════════════════════════════════════════════════════════════
const fxProps = (extra = {}) => ({
    currencies: ['USD', 'EUR'],
    currentRates: [{ currency: 'USD', rate: 48.5, days_ago: 0 }],
    history: [], companies: [], selectedCompanyId: 4, filters: {}, ...extra,
})

describe('FX Rates — how old is a rate', () => {
    test('badge: today green, yesterday amber, older red, never set grey', () => {
        const w = open(FxRates, fxProps())
        expect(state(w).staleClass({ rate: 1, days_ago: 0 })).toBe('cv-badge-green')
        expect(state(w).staleClass({ rate: 1, days_ago: 1 })).toBe('cv-badge-amber')
        expect(state(w).staleClass({ rate: 1, days_ago: 2 })).toBe('cv-badge-danger')
        expect(state(w).staleClass({ rate: null })).toBe('cv-badge-neutral')
        expect(state(w).staleClass(null)).toBe('cv-badge-neutral')
    })

    test('words: Today / Yesterday / "5 days ago" / not set', () => {
        const w = open(FxRates, fxProps())
        expect(state(w).staleLabel({ rate: 1, days_ago: 0 })).toBe(state(w).ui.today)
        expect(state(w).staleLabel({ rate: 1, days_ago: 1 })).toBe(state(w).ui.yesterday)
        expect(state(w).staleLabel({ rate: 1, days_ago: 5 })).toBe('5 days ago')
        expect(state(w).staleLabel({ rate: null })).toBe(state(w).ui.notSet)
    })

    test('Arabic wording for the age', async () => {
        const w = open(FxRates, fxProps())
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).staleLabel({ rate: 1, days_ago: 5 })).toBe('منذ 5 أيام')
    })
})

describe('FX Rates — entering rates', () => {
    test('one row per currency; today’s rate is prefilled, others blank', () => {
        const w = open(FxRates, fxProps())
        expect(state(w).form.rates).toEqual([{ currency: 'USD', rate: 48.5, notes: '' }, { currency: 'EUR', rate: '', notes: '' }])
        expect(state(w).form.rate_date).toBe('2026-06-15')
    })

    test('opening the panel resets to today and the current rates', () => {
        const w = open(FxRates, fxProps())
        state(w).form.rate_date = '2020-01-01'
        state(w).form.rates[0].rate = 1
        state(w).openPanel()
        expect(state(w).panelOpen).toBe(true)
        expect(state(w).form.rate_date).toBe('2026-06-15')
        expect(state(w).form.rates[0].rate).toBe(48.5)
    })

    test('only the filled rows are saved', () => {
        const w = open(FxRates, fxProps())
        state(w).form.rates[1].rate = '52.1'
        state(w).submitRates()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/fx-rates.store' })
        expect(saved[0].data.rates).toEqual([{ currency: 'USD', rate: 48.5, notes: '' }, { currency: 'EUR', rate: '52.1', notes: '' }])
    })

    test('a blank row is left out; with all rows blank nothing is sent', () => {
        const w = open(FxRates, fxProps({ currentRates: [] }))
        state(w).form.rates[1].rate = '52.1'
        state(w).submitRates()
        expect(saved[0].data.rates).toEqual([{ currency: 'EUR', rate: '52.1', notes: '' }])
        saved.length = 0
        const x = open(FxRates, fxProps({ currentRates: [] }))
        x.vm.$.setupState.submitRates()
        expect(saved).toHaveLength(0)
    })

    test('a super admin also sends the company being worked on', () => {
        const w = open(FxRates, fxProps())
        state(w).submitRates()
        expect(saved[0].data.company_id).toBe(4)
    })

    test('a normal user never sends a company (the server decides)', () => {
        asUser(['edit fx_rates'], false)
        const w = open(FxRates, fxProps())
        state(w).submitRates()
        expect(saved[0].data).not.toHaveProperty('company_id')
    })

    test('success closes the panel', () => {
        const w = open(FxRates, fxProps())
        state(w).openPanel()
        state(w).submitRates()
        saved[0].options.onSuccess()
        expect(state(w).panelOpen).toBe(false)
    })
})

describe('FX Rates — company, delete, permissions', () => {
    test('switching company asks for that company', () => {
        const w = open(FxRates, fxProps())
        state(w).selectedCompany = 8
        state(w).applyCompanyFilter()
        expect(router.get.mock.calls[0]).toEqual(['/fx-rates.index', { company_id: 8 }, expect.any(Object)])
    })

    test('delete asks first, then removes that rate', () => {
        const w = open(FxRates, fxProps())
        state(w).openDelete({ id: 31 })
        expect(state(w).deleteModal).toBe(true)
        state(w).confirmDelete()
        expect(router.delete.mock.calls[0][0]).toBe('/fx-rates.destroy/31')
        router.delete.mock.calls[0][1].onSuccess()
        expect(state(w).deleteModal).toBe(false)
        expect(state(w).deleteTarget).toBeNull()
    })

    test('needs the "edit fx_rates" permission', () => {
        asUser([], false)
        expect(state(open(FxRates, fxProps())).canEdit).toBe(false)
        asUser(['edit fx_rates'], false)
        expect(state(open(FxRates, fxProps())).canEdit).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  JOURNAL ENTRY — detail page
// ══════════════════════════════════════════════════════════════════
const jeEntry = (over = {}) => ({
    id: 4, status: 'draft', entry_type: 'manual', source_type: null,
    lines: [{ debit: '100.10', credit: 0 }, { debit: 0, credit: '100.10' }], ...over,
})

describe('Journal Entry page — balance footer (|Dr − Cr| ≤ 0.005)', () => {
    test('totals add every line', () => {
        const w = open(JeShow, { entry: jeEntry({ lines: [{ debit: '10.5' }, { debit: '4.5' }, { credit: '15' }] }) })
        expect(state(w).totalDebit).toBe(15)
        expect(state(w).totalCredit).toBe(15)
        expect(state(w).isBalanced).toBe(true)
    })

    test('0.1 + 0.2 against 0.3 is balanced (no floating-point noise)', () => {
        const w = open(JeShow, { entry: jeEntry({ lines: [{ debit: '0.1' }, { debit: '0.2' }, { credit: '0.3' }] }) })
        expect(state(w).isBalanced).toBe(true)
    })

    test.each([
        ['100', '100.004', true],
        ['100', '100.005', true],
        ['100', '100.006', false],
        ['100', '101', false],
        ['0', '0.005', true],      // exactly half a piaster is still inside the tolerance
        ['0.005', '0', true],
    ])('Dr %s vs Cr %s → balanced = %s', (d, c, expected) => {
        const w = open(JeShow, { entry: jeEntry({ lines: [{ debit: d }, { credit: c }] }) })
        expect(state(w).isBalanced).toBe(expected)
    })

    test('the difference shown is positive whichever side is bigger', () => {
        const w = open(JeShow, { entry: jeEntry({ lines: [{ debit: '50' }, { credit: '80' }] }) })
        expect(state(w).difference).toBe(30)
    })

    test('an entry without lines is balanced at zero', () => {
        const w = open(JeShow, { entry: jeEntry({ lines: undefined }) })
        expect([state(w).totalDebit, state(w).totalCredit, state(w).isBalanced]).toEqual([0, 0, true])
    })
})

describe('Journal Entry page — buttons and posting', () => {
    test('draft: edit and post; posted: reverse; reversed: nothing', () => {
        const d = state(open(JeShow, { entry: jeEntry() }))
        expect([d.canEdit, d.canPost, d.canReverse]).toEqual([true, true, false])
        const p = state(open(JeShow, { entry: jeEntry({ status: 'posted' }) }))
        expect([p.canEdit, p.canPost, p.canReverse]).toEqual([false, false, true])
        const r = state(open(JeShow, { entry: jeEntry({ status: 'reversed' }) }))
        expect([r.canEdit, r.canPost, r.canReverse]).toEqual([false, false, false])
    })

    test('an automatic draft cannot be edited, but opening balances can', () => {
        expect(state(open(JeShow, { entry: jeEntry({ entry_type: 'health', source_type: 'X' }) })).canEdit).toBe(false)
        expect(state(open(JeShow, { entry: jeEntry({ entry_type: 'opening_balance', source_type: 'X' }) })).canEdit).toBe(true)
    })

    test('posting uses this entry; success closes the box', () => {
        const w = open(JeShow, { entry: jeEntry() })
        state(w).confirmPost()
        expect(router.patch.mock.calls[0][0]).toBe('/journal-entries.post/4')
        router.patch.mock.calls[0][2].onSuccess()
        expect(state(w).postModal).toBe(false)
    })

    test('reversal starts today with an empty reason, then sends both', () => {
        const w = open(JeShow, { entry: jeEntry({ status: 'posted' }) })
        state(w).openRev()
        expect(state(w).revForm).toEqual({ reversal_date: '2026-06-15', reversal_description: '' })
        state(w).revForm.reversal_description = 'Typo'
        state(w).confirmRev()
        expect(router.post.mock.calls[0][0]).toBe('/journal-entries.reverse/4')
        expect(router.post.mock.calls[0][1]).toEqual({ reversal_date: '2026-06-15', reversal_description: 'Typo' })
    })

    test('procurement, sale, feed and health entries show the WIP reference; others do not', () => {
        for (const t of ['procurement', 'sale', 'feed_consumption', 'health'])
            expect(state(open(JeShow, { entry: jeEntry({ entry_type: t }) })).isWipEntry).toBe(true)
        for (const t of ['manual', 'payment', 'depreciation'])
            expect(state(open(JeShow, { entry: jeEntry({ entry_type: t }) })).isWipEntry).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
//  STATEMENTS
// ══════════════════════════════════════════════════════════════════
const stProps = (extra = {}) => ({
    accounts: [], customers: [], suppliers: [], inventoryItems: [], locations: [], companies: [{ id: 2 }], filters: {}, ...extra,
})

describe('Statements — what each button asks for', () => {
    test('the company defaults to the first one offered', () => {
        const w = open(Statements, stProps())
        expect(state(w).glFilters.company_id).toBe(2)
        expect(state(w).custFilters.company_id).toBe(2)
    })

    test('without a company list it uses the user’s own company', () => {
        asUser([], false, { company_id: 9 })
        const w = open(Statements, stProps({ companies: [] }))
        expect(state(w).defaultCompany).toBe(9)
    })

    test('filters coming back from the server are kept', () => {
        const w = open(Statements, stProps({ filters: { company_id: 5, account_id: 12, date_from: '2026-01-01' } }))
        expect(state(w).glFilters).toEqual({ company_id: 5, account_id: 12, date_from: '2026-01-01', date_to: '' })
    })

    test('each statement goes to its own address with its own filters', () => {
        const w = open(Statements, stProps())
        Object.assign(state(w).glFilters, { account_id: 1, date_from: 'a', date_to: 'b' })
        state(w).runGl()
        Object.assign(state(w).custFilters, { customer_id: 2 })
        state(w).runCustomer()
        Object.assign(state(w).suppFilters, { supplier_id: 3 })
        state(w).runSupplier()
        const urls = router.get.mock.calls.map((c) => c[0])
        expect(urls).toEqual(['/statements.account-ledger', '/statements.customer-statement', '/statements.supplier-statement'])
        expect(router.get.mock.calls[0][1]).toMatchObject({ account_id: 1, date_from: 'a', date_to: 'b' })
        expect(router.get.mock.calls[1][1].customer_id).toBe(2)
        expect(router.get.mock.calls[2][1].supplier_id).toBe(3)
    })

    test('stock statement: "all locations" sends no location at all', () => {
        const w = open(Statements, stProps())
        state(w).invFilters.item_id = 7
        state(w).runInventory()
        expect(router.get.mock.calls[0][1]).not.toHaveProperty('location_id')
        state(w).invFilters.location_id = 3
        state(w).runInventory()
        expect(router.get.mock.calls[1][1].location_id).toBe(3)
    })

    test('switching tab asks for that tab and keeps the page', () => {
        const w = open(Statements, stProps())
        state(w).switchTab('supplier-statement')
        expect(state(w).activeTab).toBe('supplier-statement')
        expect(router.get.mock.calls[0][1]).toEqual({ tab: 'supplier-statement' })
    })
})

describe('Statements — pick lists and numbers', () => {
    test('accounts are grouped in accounting order and empty types are left out', () => {
        const w = open(Statements, stProps({ accounts: [
            { id: 1, type: 'expense' }, { id: 2, type: 'asset' }, { id: 3, type: 'revenue' }, { id: 4, type: 'asset' },
        ] }))
        expect(state(w).accountGroups.map((g) => g.type)).toEqual(['asset', 'revenue', 'expense'])
        expect(state(w).accountGroups[0].items.map((a) => a.id)).toEqual([2, 4])
    })

    test('stock items are grouped by category; no category means "other"', () => {
        const w = open(Statements, stProps({ inventoryItems: [
            { id: 1, category: 'feed' }, { id: 2, category: null }, { id: 3, category: 'feed' },
        ] }))
        const g = state(w).inventoryGroups
        expect(g.map((x) => x.category)).toEqual(['feed', 'other'])
        expect(g[0].items).toHaveLength(2)
        expect(g[1].labelEn).toBeTruthy()
    })

    test('numbers: 2 decimals, quantities up to 3, rates 4; missing is a dash', () => {
        const w = open(Statements, stProps())
        expect(state(w).fmt(1234.5)).toBe('1,234.50')
        expect(state(w).fmt(null)).toBe('—')
        expect(state(w).fmtQty(12.3456)).toBe('12.346')
        expect(state(w).fmtQty(5)).toBe('5')
        expect(state(w).fmtFx(48.5)).toBe('48.5000')
        expect(state(w).formatDate(null)).toBe('—')
    })

    test('movement types have words; unknown types show as they are', async () => {
        const w = open(Statements, stProps())
        expect(state(w).txTypeLabel('transfer_in')).toBe('Transfer In')
        expect(state(w).txTypeLabel('brand_new')).toBe('brand_new')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).txTypeLabel('receipt')).toBe('استلام')
    })
})

describe('Statements — customer / supplier statement view', () => {
    const stmt = (over = {}) => ({
        type: 'supplier-statement',
        partner: { code: 'S-1', name_en: 'Delta Feed', name_ar: 'دلتا', phone: '0100', payment_terms_days: 30 },
        date_from: '2026-01-01', date_to: '2026-03-31',
        opening: 100, total_invoiced: 1000, total_paid: 400, closing: 700,
        rows: [
            { row_type: 'invoice', date: '2026-01-10', reference: 'AP-1', memo: 'Hay', due_date: '2026-02-10', invoice_amount: 1000, running_balance: 1100 },
            { row_type: 'payment', date: '2026-02-01', reference: 'PAY-1', method: 'Bank', payment_amount: 400, running_balance: 700 },
        ],
        ...over,
    })
    const supplierPage = (s, extra = {}) => open(Statements, stProps({ statement: s, activeTab: 'supplier-statement', ...extra }))

    test('shows opening, invoiced, paid and closing, and one line per movement', () => {
        const w = supplierPage(stmt())
        const text = w.text()
        expect(text).toContain('Delta Feed')
        expect(text).toContain('Opening Balance')
        expect(text).toContain('Total Invoiced')
        expect(text).toContain('Total Paid')
        expect(text).toContain('1,000.00')
        expect(text).toContain('400.00')
        expect(text).toContain('700.00')
        expect(text).toContain('AP-1')
        expect(text).toContain('PAY-1')
        expect(text).toContain('Payment terms: 30 days')
    })

    test('a customer statement says Collected, not Paid', () => {
        const w = open(Statements, stProps({ statement: stmt({ type: 'customer-statement' }), activeTab: 'customer-statement' }))
        expect(w.text()).toContain('Total Collected')
    })

    test('closing balance colour: owed = amber, zero = green, negative = red', () => {
        expect(supplierPage(stmt({ closing: 700 })).html()).toContain('stmt-summary-value amber')
        expect(supplierPage(stmt({ closing: 0 })).html()).toContain('stmt-summary-value green')
        expect(supplierPage(stmt({ closing: -50 })).html()).toContain('stmt-summary-value danger')
    })

    test('no movements shows a clear message', () => {
        expect(supplierPage(stmt({ rows: [] })).text()).toContain('No transactions in this period')
    })

    test('in Arabic the statement is in Arabic too', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const text = supplierPage(stmt()).text()
        expect(text).toContain('الرصيد الافتتاحي')
        expect(text).toContain('الرصيد الختامي')
        expect(text).toContain('دلتا')
    })

    test('in Arabic the table reads right-to-left; in English left-to-right', async () => {
        expect(supplierPage(stmt()).find('table.cv-table').attributes('dir')).toBe('ltr')
        useLocale().setLocale('ar')
        await nextTick()
        expect(supplierPage(stmt()).find('table.cv-table').attributes('dir')).toBe('rtl')
    })
})

// ══════════════════════════════════════════════════════════════════
//  REPORTS
// ══════════════════════════════════════════════════════════════════
const repProps = (extra = {}) => ({ report: null, filters: {}, companies: [], fiscalYears: [], farms: [], lots: [], ...extra })
const lastGet = () => router.get.mock.calls.at(-1)

describe('Reports — what each tab asks the server', () => {
    test('trial balance: period start / end (starts 1 Jan, ends today)', () => {
        const w = open(Reports, repProps({ activeTab: 'trial-balance' }))
        state(w).runReport()
        expect(lastGet()[0]).toBe('/reports.trial-balance')
        expect(lastGet()[1]).toEqual({ period_start: '2026-01-01', period_end: '2026-06-15' })
    })

    test('profit & loss without comparison sends no comparison dates', () => {
        const w = open(Reports, repProps())
        state(w).activeTab = 'profit-loss'
        state(w).plCmpFrom = '2025-01-01'; state(w).plCmpTo = '2025-06-15'
        state(w).runReport()
        expect(lastGet()[1]).toEqual({ date_from: '2026-01-01', date_to: '2026-06-15' })
    })

    test('profit & loss with comparison needs BOTH comparison dates', () => {
        const w = open(Reports, repProps())
        state(w).activeTab = 'profit-loss'
        state(w).plShowCompare = true
        state(w).plCmpFrom = '2025-01-01'
        state(w).runReport()
        expect(lastGet()[1]).not.toHaveProperty('compare_from')
        state(w).plCmpTo = '2025-06-15'
        state(w).runReport()
        expect(lastGet()[1]).toMatchObject({ compare_from: '2025-01-01', compare_to: '2025-06-15' })
    })

    test('balance sheet: as-of date, and a fiscal year only when picked', () => {
        const w = open(Reports, repProps())
        state(w).activeTab = 'balance-sheet'
        state(w).runReport()
        expect(lastGet()[0]).toBe('/reports.balance-sheet')
        expect(lastGet()[1]).toEqual({ as_of_date: '2026-06-15' })
        state(w).bsFyId = 3
        state(w).runReport()
        expect(lastGet()[1].fiscal_year_id).toBe(3)
    })

    test('cash flow, gross margin and ADG/FCR use their own routes and filters', () => {
        const w = open(Reports, repProps())
        state(w).activeTab = 'cash-flow'; state(w).runReport()
        expect([lastGet()[0], lastGet()[1]]).toEqual(['/reports.cash-flow', { date_from: '2026-01-01', date_to: '2026-06-15' }])
        state(w).activeTab = 'gross-margin'; state(w).gmFarm = 2; state(w).runReport()
        expect(lastGet()[0]).toBe('/reports.gross-margin')
        expect(lastGet()[1]).toEqual({ farm_id: 2, date_from: '2026-01-01', date_to: '2026-06-15' })
        state(w).activeTab = 'adg-fcr'; state(w).adgLot = 8; state(w).runReport()
        expect([lastGet()[0], lastGet()[1]]).toEqual(['/reports.adg-fcr', { lot_id: 8 }])
    })

    test('the company chosen is sent along; none means none', () => {
        const w = open(Reports, repProps({ filters: { company_id: 6 } }))
        state(w).runReport()
        expect(lastGet()[1].company_id).toBe('6')
        const x = open(Reports, repProps())
        x.vm.$.setupState.runReport()
        expect(lastGet()[1].company_id).toBeUndefined()
    })

    test('filters from the server override the default dates', () => {
        const w = open(Reports, repProps({ filters: { period_start: '2026-02-01', period_end: '2026-02-28' } }))
        expect([state(w).tbStart, state(w).tbEnd]).toEqual(['2026-02-01', '2026-02-28'])
        expect(state(w).plShowCompare).toBe(false)
        const c = open(Reports, repProps({ filters: { compare_from: '2025-01-01' } }))
        expect(state(c).plShowCompare).toBe(true)
    })

    test('the user’s own company is the default company', () => {
        asUser([], false, { company_id: 12 })
        expect(state(open(Reports, repProps())).selectedCompanyId).toBe('12')
    })

    test('the six tabs, in order', () => {
        expect(state(open(Reports, repProps())).tabs.map((t) => t.key))
            .toEqual(['trial-balance', 'profit-loss', 'balance-sheet', 'cash-flow', 'gross-margin', 'adg-fcr'])
    })
})

describe('Reports — reading the answer', () => {
    test('a report is shown only on the tab it belongs to', () => {
        const w = open(Reports, repProps({ report: { a: 1 }, activeTab: 'profit-loss' }))
        expect(state(w).showReport).toBe(true)
        state(w).switchTab('cash-flow')
        expect(state(w).showReport).toBe(false)
    })

    test('no report → nothing shown', () => {
        expect(state(open(Reports, repProps())).showReport).toBe(false)
    })

    test('numbers: decimals as asked; missing or text shows N/A', () => {
        const w = open(Reports, repProps())
        expect(state(w).fmt(1234.567)).toBe('1,235')
        expect(state(w).fmtAmt(1234.567)).toBe('1,234.57')
        expect(state(w).fmt(null)).toBe('N/A')
        expect(state(w).fmt('abc')).toBe('N/A')
        expect(state(w).fmt(0)).toBe('0')
    })

    test('negative amounts get the "neg" colour; zero and text do not', () => {
        const w = open(Reports, repProps())
        expect(state(w).amtClass(-5)).toBe('neg')
        expect(state(w).amtClass(5)).toBe('')
        expect(state(w).amtClass(0)).toBe('')
        expect(state(w).amtClass('x')).toBe('')
    })

    test('variance colour: revenue up is good; cost up is bad', () => {
        const w = open(Reports, repProps())
        expect(state(w).varianceClass(10, 'revenue')).toBe('pos')
        expect(state(w).varianceClass(-10, 'revenue')).toBe('neg')
        expect(state(w).varianceClass(10)).toBe('neg')           // an expense went up
        expect(state(w).varianceClass(-10, 'cogs')).toBe('pos')  // a cost went down
        expect(state(w).varianceClass(0, 'revenue')).toBe('')
    })

    test('balance sheet / trial balance flags and the P&L halves', () => {
        const w = open(Reports, repProps({ report: { balanced: true, imbalance: 0, current: { net: 5 }, compare: { net: 3 } } }))
        expect(state(w).bsBalanced).toBe(true)
        expect(state(w).tbBalanced).toBe(true)
        expect(state(w).plCurrent).toEqual({ net: 5 })
        expect(state(w).plCompare).toEqual({ net: 3 })
        const none = open(Reports, repProps())
        expect([state(none).bsBalanced, state(none).bsImbalance, state(none).plCurrent]).toEqual([null, 0, null])
    })

    test('gross margin wants a list; ADG/FCR accepts a list or one lot', () => {
        const rows = [{ lot: 1 }, { lot: 2 }]
        expect(state(open(Reports, repProps({ report: rows }))).gmRows).toEqual(rows)
        expect(state(open(Reports, repProps({ report: { lot: 1 } }))).gmRows).toEqual([])
        expect(state(open(Reports, repProps({ report: rows }))).adgData).toEqual(rows)
        expect(state(open(Reports, repProps({ report: { lot: 1 } }))).adgData).toEqual([{ lot: 1 }])
        expect(state(open(Reports, repProps())).adgData).toBeNull()
    })

    test('server error messages are shown once each', () => {
        setPageProps({ auth: { user: { is_super_admin: true } }, errors: { a: 'Bad date', b: 'Bad date', c: 'No company' } })
        expect(state(open(Reports, repProps())).pageErrors).toEqual(['Bad date', 'No company'])
    })

    test('viewing needs "view reports" (or super admin)', () => {
        asUser([], false)
        expect(state(open(Reports, repProps())).canView).toBe(false)
        asUser(['view reports'], false)
        expect(state(open(Reports, repProps())).canView).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  ANALYTICS
// ══════════════════════════════════════════════════════════════════
const anProps = (extra = {}) => ({ report: null, filters: {}, companies: [], fiscalYears: [], selectedCompanyId: 4, ...extra })

describe('Analytics — is a ratio good, fair or weak?', () => {
    // Higher is better, e.g. current ratio: good from 1.5, weak below 1.0
    const higher = (value) => ({ key: 'current', value, higher_is: 'better', benchmark: { good_above: 1.5, warning_below: 1.0 } })
    // Lower is better, e.g. debt ratio: good up to 0.5, weak above 0.8
    const lower = (value) => ({ key: 'debt', value, higher_is: 'worse', benchmark: { good_below: 0.5, warning_above: 0.8 } })

    test.each([
        [2.0, 'ratio-good'], [1.5, 'ratio-good'],           // 1.5 itself is good
        [1.49, 'ratio-warning'], [1.0, 'ratio-warning'],    // 1.0 itself is fair
        [0.99, 'ratio-bad'], [0, 'ratio-bad'],
    ])('higher is better: %s → %s', (v, cls) => {
        expect(state(open(Analytics, anProps())).ratioStatusClass(higher(v))).toBe(cls)
    })

    test.each([
        [0.3, 'ratio-good'], [0.5, 'ratio-good'],           // 0.5 itself is good
        [0.51, 'ratio-warning'], [0.8, 'ratio-warning'],    // 0.8 itself is fair
        [0.81, 'ratio-bad'], [2, 'ratio-bad'],
    ])('lower is better: %s → %s', (v, cls) => {
        expect(state(open(Analytics, anProps())).ratioStatusClass(lower(v))).toBe(cls)
    })

    test('no value or no benchmark is neutral', () => {
        const w = open(Analytics, anProps())
        expect(state(w).ratioStatusClass({ value: null, benchmark: {} })).toBe('ratio-neutral')
        expect(state(w).ratioStatusClass({ value: undefined })).toBe('ratio-neutral')
        expect(state(w).ratioStatusClass({ value: 3, higher_is: 'better' })).toBe('ratio-neutral')
    })

    test('colour class, badge and word follow the status', () => {
        const w = open(Analytics, anProps())
        expect([state(w).ratioValueClass(higher(2)), state(w).ratioBadgeClass(higher(2)), state(w).ratioStatusLabel(higher(2))])
            .toEqual(['ratio-val-good', 'cv-badge-success', 'Good'])
        expect([state(w).ratioValueClass(higher(1.2)), state(w).ratioBadgeClass(higher(1.2)), state(w).ratioStatusLabel(higher(1.2))])
            .toEqual(['ratio-val-warning', 'cv-badge-warning', 'Fair'])
        expect([state(w).ratioValueClass(higher(0.5)), state(w).ratioBadgeClass(higher(0.5)), state(w).ratioStatusLabel(higher(0.5))])
            .toEqual(['ratio-val-bad', 'cv-badge-danger', 'Weak'])
        expect([state(w).ratioValueClass({ value: null }), state(w).ratioBadgeClass({ value: null }), state(w).ratioStatusLabel({ value: null })])
            .toEqual(['', '', ''])
    })

    test('Arabic words', async () => {
        const w = open(Analytics, anProps())
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).ratioStatusLabel(higher(2))).toBe('جيد')
        expect(state(w).ratioStatusLabel(higher(0.5))).toBe('ضعيف')
    })

    test('how a ratio is written', () => {
        const w = open(Analytics, anProps())
        expect(state(w).formatRatio({ value: 12.5, unit: '%' })).toBe('12.5%')
        expect(state(w).formatRatio({ value: 1.8, unit: 'x' })).toBe('1.8x')
        expect(state(w).formatRatio({ value: 42, unit: 'days' })).toBe(42)
        expect(state(w).formatRatio({ value: 0, unit: '%' })).toBe('0%')
        expect(state(w).formatRatio({ value: null, unit: '%' })).toBe('N/A')
    })

    test('ratios are listed under their group', () => {
        const w = open(Analytics, anProps({ report: { ratios: [{ group: 'liquidity', key: 'a' }, { group: 'leverage', key: 'b' }, { group: 'liquidity', key: 'c' }] } }))
        expect(state(w).ratiosInGroup('liquidity').map((r) => r.key)).toEqual(['a', 'c'])
        expect(state(w).ratiosInGroup('efficiency')).toEqual([])
    })
})

describe('Analytics — summary, medals, formatting', () => {
    test('balance sheet summary: five boxes; net income green when ≥ 0, red when negative', () => {
        const mk = (ni) => state(open(Analytics, anProps({ report: { bs_summary: { total_assets: 1, total_liabilities: 2, total_equity: 3, revenue: 4, net_income: ni } } }))).ratioBsSummary
        expect(mk(10).map((b) => b.key)).toEqual(['assets', 'liabilities', 'equity', 'revenue', 'net_income'])
        expect(mk(10)[4].color).toContain('green')
        expect(mk(0)[4].color).toContain('green')
        expect(mk(-1)[4].color).toContain('danger')
        expect(state(open(Analytics, anProps())).ratioBsSummary).toEqual([])
    })

    test('medals: gold, silver, bronze, then plain', () => {
        const w = open(Analytics, anProps())
        expect([1, 2, 3, 4].map((r) => state(w).medalClass(r))).toEqual(['medal-gold', 'medal-silver', 'medal-bronze', 'medal-plain'])
    })

    test('numbers: up to 2 decimals; missing is a dash', () => {
        const w = open(Analytics, anProps())
        expect(state(w).fmt(1234.567)).toBe('1,234.57')
        expect(state(w).fmt(5)).toBe('5')
        expect(state(w).fmt(null)).toBe('—')
    })

    test('a report shows only on its own tab', () => {
        const w = open(Analytics, anProps({ report: { x: 1 }, activeTab: 'top-customers' }))
        expect(state(w).reportMatches).toBe(true)
        state(w).setTab('top-suppliers')
        expect(state(w).reportMatches).toBe(false)
    })

    test('the lists to choose from come from the report', () => {
        const w = open(Analytics, anProps({ report: { available_breeds: ['Holstein'], available_items: [{ id: 1 }] } }))
        expect(state(w).availableBreeds).toEqual(['Holstein'])
        expect(state(w).availableItems).toEqual([{ id: 1 }])
        expect(state(open(Analytics, anProps())).availableBreeds).toEqual([])
    })
})

describe('Analytics — asking for a report', () => {
    test('default period: 1 Jan to today; top lists default to 10 (customers by breed 5)', () => {
        const w = open(Analytics, anProps())
        expect(state(w).custFilters).toEqual({ date_from: '2026-01-01', date_to: '2026-06-15', limit: '10' })
        expect(state(w).breedCustFilters.limit).toBe('5')
        expect(state(w).ratioFilters.as_of_date).toBe('2026-06-15')
    })

    test.each([
        ['financial-ratios', '/analytics.financial-ratios'],
        ['top-customers', '/analytics.top-customers'],
        ['top-customers-breed', '/analytics.top-customers-breed'],
        ['top-suppliers', '/analytics.top-suppliers'],
        ['top-suppliers-item', '/analytics.top-suppliers-item'],
        ['feeding-duration', '/analytics.feeding-duration'],
    ])('%s goes to %s', (tab, url) => {
        const w = open(Analytics, anProps())
        state(w).runReport(tab)
        expect(router.get.mock.calls[0][0]).toBe(url)
    })

    test('a super admin sends the company; a normal user does not', () => {
        const w = open(Analytics, anProps())
        state(w).runReport('top-customers')
        expect(router.get.mock.calls[0][1].company_id).toBe(4)
        asUser(['view reports'], false)
        const x = open(Analytics, anProps())
        x.vm.$.setupState.runReport('top-customers')
        expect(router.get.mock.calls[1][1]).not.toHaveProperty('company_id')
    })

    test('changing company re-runs the tab being looked at', () => {
        const w = open(Analytics, anProps({ activeTab: 'top-suppliers' }))
        state(w).selectedCompanyId = 9
        state(w).onCompanyChange()
        expect(router.get.mock.calls[0][0]).toBe('/analytics.top-suppliers')
        expect(router.get.mock.calls[0][1].company_id).toBe(9)
    })
})

describe('Analytics — comments on a ratio', () => {
    const ratio = { key: 'current', comment: 'Watch cash', action: 'Collect AR' }

    test('editing starts from the saved comment and action', () => {
        const w = open(Analytics, anProps())
        state(w).startEditComment(ratio)
        expect(state(w).editingComment.current).toBe(true)
        expect(state(w).commentDraft).toMatchObject({ current_comment: 'Watch cash', current_action: 'Collect AR' })
        state(w).cancelEditComment('current')
        expect(state(w).editingComment.current).toBe(false)
    })

    test('a ratio with no comment starts with empty text', () => {
        const w = open(Analytics, anProps())
        state(w).startEditComment({ key: 'debt' })
        expect(state(w).commentDraft).toMatchObject({ debt_comment: '', debt_action: '' })
    })

    test('saving sends the year, the ratio and both texts; blank becomes null', () => {
        const w = open(Analytics, anProps())
        state(w).ratioFilters.fiscal_year_id = 3
        state(w).startEditComment(ratio)
        state(w).commentDraft.current_action = ''
        state(w).saveComment(ratio)
        const [url, body, options] = router.post.mock.calls[0]
        expect(url).toBe('/analytics.ratio-comment')
        expect(body).toEqual({ fiscal_year_id: 3, ratio_key: 'current', comment: 'Watch cash', action: null, company_id: 4 })
        options.onSuccess()
        expect(state(w).editingComment.current).toBe(false)
    })
})
