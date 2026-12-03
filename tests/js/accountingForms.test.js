// ══════════════════════════════════════════════════════════════════
//  accountingForms.test.js
//
//  The accounting screens where a person types money and the screen
//  works out numbers before anything is sent to the server:
//
//    Journal Entries / CreateEdit   (methodologies #1, #24)
//    AP Invoices     / CreateEdit   (methodology  #25)
//    AR Invoices     / CreateEdit   (methodology  #25)
//    Payments        / Index        (methodology  #46 — allocation)
//
//  Every expected number below was worked out by hand first
//  (the working is written next to each test), so a wrong formula
//  cannot hide behind a test that copies it.
//
//  The server stays the final judge (bcmath); these tests protect
//  what the user SEES and what the screen SENDS.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import JournalEntryForm from '../../resources/js/Pages/Accounting/JournalEntries/CreateEdit.vue'
import ApInvoiceForm from '../../resources/js/Pages/Accounting/ApInvoices/CreateEdit.vue'
import ArInvoiceForm from '../../resources/js/Pages/Accounting/ArInvoices/CreateEdit.vue'
import Payments from '../../resources/js/Pages/Accounting/Payments/Index.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

// The page frame (menus, sidebar) is not what is tested here.
const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })

// A server answer for the browser's fetch(): { ok, json() }
const reply = (data, ok = true) => ({ ok, json: async () => data })
// An answer we release ourselves (to test "slow answer arrives late")
function deferred() {
    let resolve
    const promise = new Promise((r) => { resolve = r })
    return { promise, resolve }
}
const flush = async () => { for (let i = 0; i < 5; i++) await Promise.resolve(); await nextTick() }

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Test', is_super_admin: true, permissions: [] } } })
    useLocale().setLocale('en')
    await nextTick()
    vi.stubGlobal('fetch', vi.fn(async () => reply({ rate: null })))
})
afterEach(() => { vi.unstubAllGlobals() })

// ══════════════════════════════════════════════════════════════════
//  JOURNAL ENTRY FORM
// ══════════════════════════════════════════════════════════════════
const accounts = [
    { id: 11, code: '1410', name_en: 'Cash Safe', name_ar: 'الخزنة', currency: 'EGP' },
    { id: 12, code: '4100', name_en: 'Animal Sales', name_ar: 'مبيعات', currency: 'EGP' },
    { id: 13, code: '1510', name_en: 'USD Bank', name_ar: 'بنك دولار', currency: 'USD' },
    { id: 14, code: '1520', name_en: 'EUR Bank', name_ar: 'بنك يورو', currency: 'EUR' },
]
const jeForm = (props = {}) =>
    open(JournalEntryForm, { mode: 'create', accounts, fiscalYears: [], companies: [], ...props })

const setLines = (w, rows) => {
    const f = state(w).form
    f.lines.splice(0, f.lines.length, ...rows.map(([debit, credit]) => ({
        account_id: '', debit, credit, memo: '', foreign_currency: null,
        foreign_amount: '', exchange_rate: 1, foreign_side: 'debit',
    })))
}

describe('Journal entry — balance check (#1: |Σ debit − Σ credit| ≤ 0.005)', () => {
    test('a brand-new entry has two empty lines and is NOT balanced (nothing entered is not "balanced")', () => {
        const w = jeForm()
        const s = state(w)
        expect(s.form.lines).toHaveLength(2)
        expect(s.totalDebit).toBe(0)
        expect(s.totalCredit).toBe(0)
        expect(s.isBalanced).toBe(false)
    })

    test('Dr 1,000 against Cr 1,000 is balanced, difference 0', () => {
        const w = jeForm()
        setLines(w, [[1000, 0], [0, 1000]])
        const s = state(w)
        expect(s.totalDebit).toBe(1000)
        expect(s.totalCredit).toBe(1000)
        expect(s.difference).toBe(0)
        expect(s.isBalanced).toBe(true)
    })

    test('one piaster out (1,000.00 vs 999.99) is NOT balanced', () => {
        const w = jeForm()
        setLines(w, [[1000, 0], [0, 999.99]])
        expect(state(w).isBalanced).toBe(false)
    })

    test('half a piaster out (1,000 vs 999.995) is inside the 0.005 tolerance', () => {
        const w = jeForm()
        setLines(w, [[1000, 0], [0, 999.995]])
        expect(state(w).isBalanced).toBe(true)
    })

    test('three lines: Dr 0.10 + Dr 0.20 against Cr 0.30 is balanced (no decimal drift)', () => {
        // 0.1 + 0.2 = 0.30000000000000004 in raw computer arithmetic — must not matter
        const w = jeForm()
        setLines(w, [[0.1, 0], [0.2, 0], [0, 0.3]])
        expect(state(w).isBalanced).toBe(true)
    })

    test('one debit split over two credits: 750 = 500 + 250 is balanced; 750 vs 500 + 200 is not', () => {
        const w = jeForm()
        setLines(w, [[750, 0], [0, 500], [0, 250]])
        expect(state(w).isBalanced).toBe(true)
        setLines(w, [[750, 0], [0, 500], [0, 200]])
        expect(state(w).isBalanced).toBe(false)
        expect(state(w).difference).toBe(50)
    })

    test('text typed into an amount box counts as the number it holds; blanks count as zero', () => {
        const w = jeForm()
        setLines(w, [['1200.50', ''], ['', '1200.50']])
        expect(state(w).totalDebit).toBe(1200.5)
        expect(state(w).isBalanced).toBe(true)
    })
})

describe('Journal entry — adding and removing lines', () => {
    test('addLine adds an empty EGP line; removeLine never goes below two lines', () => {
        const w = jeForm()
        const s = state(w)
        s.addLine()
        expect(s.form.lines).toHaveLength(3)
        expect(s.form.lines[2]).toMatchObject({ account_id: '', debit: 0, credit: 0, exchange_rate: 1, foreign_currency: null })
        s.removeLine(2)
        s.removeLine(1)
        expect(s.form.lines).toHaveLength(2)
    })
})

describe('Journal entry — saving', () => {
    test('Save draft sends the entry to the server with post_immediately = false', () => {
        const w = jeForm()
        const s = state(w)
        setLines(w, [[500, 0], [0, 500]])
        s.submitDraft()
        expect(saved).toHaveLength(1)
        expect(saved[0]).toMatchObject({ method: 'post', url: '/journal-entries.store' })
        expect(saved[0].data.post_immediately).toBe(false)
    })

    test('the post confirmation does not open while the entry is unbalanced', () => {
        const w = jeForm()
        const s = state(w)
        setLines(w, [[500, 0], [0, 400]])
        s.openPostModal()
        expect(s.postModal).toBe(false)
    })

    test('when balanced, Post opens the confirmation; confirming sends post_immediately = true', () => {
        const w = jeForm()
        const s = state(w)
        setLines(w, [[500, 0], [0, 500]])
        s.openPostModal()
        expect(s.postModal).toBe(true)
        s.confirmPost()
        expect(s.postModal).toBe(false)
        expect(saved).toHaveLength(1)
        expect(saved[0].data.post_immediately).toBe(true)
    })

    test('editing an entry saves with PUT to that entry, not POST', () => {
        const w = jeForm({
            mode: 'edit',
            entry: {
                id: 77, company_id: 1, date: '2026-03-01', fiscal_year_id: 3, description: 'x', notes: '',
                entry_type: 'manual', source_type: null,
                lines: [
                    { account_id: 11, debit: 100, credit: 0, memo: '' },
                    { account_id: 12, debit: 0, credit: 100, memo: '' },
                ],
            },
        })
        state(w).submitDraft()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/journal-entries.update/77' })
    })

    test('an automatic entry (posted by the system) opens read-only', () => {
        const w = jeForm({
            mode: 'edit',
            entry: { id: 5, entry_type: 'sale', source_type: 'sales_record', lines: [] },
        })
        expect(state(w).readOnly).toBe(true)
    })
})

describe('Journal entry — foreign currency lines (#24: EGP = foreign amount × rate)', () => {
    test('1,000 USD × 48.55 on the debit side gives Dr 48,550.00 and clears the credit', () => {
        const w = jeForm()
        const s = state(w)
        const line = s.form.lines[0]
        line.account_id = 13
        line.foreign_amount = '1000'
        line.exchange_rate = '48.55'
        line.foreign_side = 'debit'
        line.credit = 999 // leftover that must be cleared
        s.recalcEgp(line)
        expect(line.debit).toBe(48550)
        expect(line.credit).toBe(0)
        expect(line.foreign_currency).toBe('USD')
    })

    test('the credit side works the same way: 200 USD × 50 gives Cr 10,000.00 and clears the debit', () => {
        const w = jeForm()
        const s = state(w)
        const line = s.form.lines[1]
        line.account_id = 13
        line.foreign_amount = '200'
        line.exchange_rate = '50'
        line.foreign_side = 'credit'
        s.recalcEgp(line)
        expect(line.credit).toBe(10000)
        expect(line.debit).toBe(0)
    })

    test('the EGP amount is rounded to the piaster: 100.10 × 30.4567 = 3,048.71567 → 3,048.72', () => {
        const w = jeForm()
        const s = state(w)
        const line = s.form.lines[0]
        line.account_id = 13
        line.foreign_amount = '100.10'
        line.exchange_rate = '30.4567'
        s.recalcEgp(line)
        expect(line.debit).toBe(3048.72)
    })

    test('a missing rate is treated as 1, a missing amount as 0', () => {
        const w = jeForm()
        const s = state(w)
        const line = s.form.lines[0]
        line.account_id = 13
        line.foreign_amount = '250'
        line.exchange_rate = ''
        s.recalcEgp(line)
        expect(line.debit).toBe(250)
        line.foreign_amount = ''
        s.recalcEgp(line)
        expect(line.debit).toBe(0)
    })

    test('a USD line and an EGP line balance on the EGP amounts only', () => {
        // 1,000 USD × 48.55 = 48,550 Dr  against  Cr 48,550 EGP cash
        const w = jeForm()
        const s = state(w)
        const usd = s.form.lines[0]
        usd.account_id = 13
        usd.foreign_amount = '1000'
        usd.exchange_rate = '48.55'
        s.recalcEgp(usd)
        s.form.lines[1].credit = 48550
        expect(s.isBalanced).toBe(true)
    })

    test('picking a foreign-currency account sets the currency, clears amounts and fetches today\'s rate', async () => {
        fetch.mockResolvedValueOnce(reply({ rate: 48.6 }))
        const w = jeForm()
        const s = state(w)
        s.form.lines[0].debit = 500
        s.selectAccount(0, accounts[2]) // USD bank
        const line = s.form.lines[0]
        expect(line.account_id).toBe(13)
        expect(line.foreign_currency).toBe('USD')
        expect(line.debit).toBe(0)
        expect(line.exchange_rate).toBe(1)
        await flush()
        expect(fetch.mock.calls[0][0]).toBe('/fx-rates.latest?currency=USD&company_id=')
        expect(line.exchange_rate).toBe(48.6)
    })

    test('picking an EGP account keeps the amounts and asks for no rate', () => {
        const w = jeForm()
        const s = state(w)
        s.form.lines[0].debit = 500
        s.selectAccount(0, accounts[0]) // EGP cash: EGP → EGP, nothing changes
        expect(s.form.lines[0].debit).toBe(500)
        expect(s.form.lines[0].foreign_currency).toBe(null)
        expect(fetch).not.toHaveBeenCalled()
    })

    test('a slow rate answer is ignored if the line was changed to another account meanwhile', async () => {
        const slow = deferred()
        fetch.mockReturnValueOnce(slow.promise)
        const w = jeForm()
        const s = state(w)
        s.selectAccount(0, accounts[2])            // USD asked …
        s.selectAccount(0, accounts[3])            // … then EUR picked on the same line
        fetch.mockResolvedValue(reply({ rate: 55 })) // not used: EUR call happened above with default
        slow.resolve(reply({ rate: 48.6 }))        // the old USD answer arrives late
        await flush()
        expect(s.form.lines[0].account_id).toBe(14)
        expect(s.form.lines[0].exchange_rate).not.toBe(48.6)
    })

    test('clearing an account resets the line completely', () => {
        const w = jeForm()
        const s = state(w)
        s.selectAccount(0, accounts[2])
        s.form.lines[0].foreign_amount = '10'
        s.form.lines[0].debit = 485
        s.clearAccount(0)
        expect(s.form.lines[0]).toMatchObject({
            account_id: '', foreign_currency: null, foreign_amount: '', exchange_rate: 1, debit: 0, credit: 0,
        })
    })
})

// ══════════════════════════════════════════════════════════════════
//  AP / AR INVOICE FORMS — currency, rate, save
// ══════════════════════════════════════════════════════════════════
const suppliers = [{ id: 1, name_en: 'Nile Feeds', name_ar: 'النيل للأعلاف' }]
const customers = [{ id: 1, name_en: 'Cairo Butchers', name_ar: 'جزارة القاهرة' }]
const apForm = (props = {}) => open(ApInvoiceForm, { mode: 'create', suppliers, companies: [], ...props })
const arForm = (props = {}) => open(ArInvoiceForm, { mode: 'create', customers, companies: [], ...props })

const invoiceForms = [
    { name: 'AP invoice', build: apForm, store: 'ap-invoices.store', update: 'ap-invoices.update' },
    { name: 'AR invoice', build: arForm, store: 'ar-invoices.store', update: 'ar-invoices.update' },
]

describe.each(invoiceForms)('$name form — currency and exchange rate (#25)', ({ build, store, update }) => {
    test('starts in EGP with rate 1', () => {
        const s = state(build())
        expect(s.form.currency).toBe('EGP')
        expect(s.form.exchange_rate).toBe(1)
    })

    test('choosing USD empties the rate, then fills it with the stored rate for USD', async () => {
        fetch.mockResolvedValueOnce(reply({ rate: 48.5 }))
        const s = state(build())
        s.form.currency = 'USD'
        const pending = s.onCurrencyChange()
        expect(s.form.exchange_rate).toBe('')          // emptied at once
        await pending
        expect(fetch.mock.calls[0][0]).toContain('currency=USD')
        expect(s.form.exchange_rate).toBe(48.5)
    })

    test('when no stored rate exists the rate stays empty for the user to type', async () => {
        fetch.mockResolvedValueOnce(reply({ rate: null }))
        const s = state(build())
        s.form.currency = 'EUR'
        await s.onCurrencyChange()
        expect(s.form.exchange_rate).toBe('')
    })

    test('when the server cannot be reached the rate stays empty and nothing crashes', async () => {
        fetch.mockRejectedValueOnce(new Error('offline'))
        const s = state(build())
        s.form.currency = 'USD'
        await expect(s.onCurrencyChange()).resolves.toBeUndefined()
        expect(s.form.exchange_rate).toBe('')
    })

    test('going back to EGP puts the rate back to 1 without asking the server', async () => {
        const s = state(build())
        s.form.currency = 'USD'
        s.form.exchange_rate = 48.5
        s.form.currency = 'EGP'
        await s.onCurrencyChange()
        expect(s.form.exchange_rate).toBe(1)
        expect(fetch).not.toHaveBeenCalled()
    })

    test('only the newest currency answer is used: USD asked first, EUR second, USD answers last → EUR rate stays', async () => {
        const usd = deferred()
        const eur = deferred()
        fetch.mockReturnValueOnce(usd.promise).mockReturnValueOnce(eur.promise)
        const s = state(build())
        s.form.currency = 'USD'
        const first = s.onCurrencyChange()
        s.form.currency = 'EUR'
        const second = s.onCurrencyChange()
        eur.resolve(reply({ rate: 52.1 }))
        await second
        usd.resolve(reply({ rate: 48.5 }))             // slow, old answer
        await first
        expect(s.form.currency).toBe('EUR')
        expect(s.form.exchange_rate).toBe(52.1)
    })

    test.each([['empty', ''], ['zero', 0], ['negative', -5], ['not a number', 'abc']])(
        'a foreign-currency invoice with a rate that is %s is refused and nothing is sent',
        (_label, rate) => {
            const s = state(build())
            s.form.currency = 'USD'
            s.form.total = 1000
            s.form.exchange_rate = rate
            s.submit()
            expect(s.form.errors.exchange_rate).toBeTruthy()
            expect(saved).toHaveLength(0)
        },
    )

    test('a foreign-currency invoice with a good rate is sent with the typed values', () => {
        const s = state(build())
        s.form.currency = 'USD'
        s.form.total = 1000
        s.form.exchange_rate = 48.5
        s.submit()
        expect(saved).toHaveLength(1)
        expect(saved[0]).toMatchObject({ method: 'post', url: `/${store}` })
        expect(saved[0].data).toMatchObject({ currency: 'USD', exchange_rate: 48.5, total: 1000 })
    })

    test('an EGP invoice needs no rate and is sent with rate 1', () => {
        const s = state(build())
        s.form.total = 2500
        s.submit()
        expect(saved[0].data).toMatchObject({ currency: 'EGP', exchange_rate: 1, total: 2500 })
    })

    test('editing sends PUT to the invoice, not POST', () => {
        const s = state(build({ mode: 'edit', invoice: { id: 42, total: 900, currency: 'EGP', exchange_rate: 1, date: '2026-02-01' } }))
        s.submit()
        expect(saved[0]).toMatchObject({ method: 'put', url: `/${update}/42` })
    })
})

describe('AR invoice — EGP equivalent shown to the user', () => {
    test('1,000 USD × 48.5 shows 48,500.00 EGP in the summary box', async () => {
        const w = arForm()
        const s = state(w)
        s.form.currency = 'USD'
        s.form.exchange_rate = 48.5
        s.form.total = 1000
        await nextTick()
        expect(w.text()).toContain('48,500.00')
    })

    test('an EGP invoice shows no conversion box', async () => {
        const w = arForm()
        const s = state(w)
        s.form.total = 1000
        await nextTick()
        expect(w.text()).not.toContain('48,500.00')
    })

    test('numbers are formatted per language: 1234.5 → 1,234.50 in English, Arabic digits in Arabic', () => {
        const s = state(arForm())
        expect(s.fmt(1234.5)).toBe('1,234.50')
        expect(s.fmt('')).toBe('0.00')
        useLocale().setLocale('ar')
        expect(s.fmt(1234.5)).toBe('١٬٢٣٤٫٥٠')
    })
})

describe('AP invoice — type and open purchase orders', () => {
    test('switching away from "other" clears the expense account; staying on "other" keeps it', () => {
        const s = state(apForm())
        s.form.invoice_type = 'other'
        s.form.expense_account_id = 9
        s.onInvoiceTypeChange()
        expect(s.form.expense_account_id).toBe(9)
        s.form.invoice_type = 'cattle'
        s.onInvoiceTypeChange()
        expect(s.form.expense_account_id).toBe('')
    })

    test('"cattle" and "inventory" invoices are purchase-order type; "other" is not', () => {
        const s = state(apForm())
        s.form.invoice_type = 'cattle'
        expect([s.isProcurementType, s.isOtherType]).toEqual([true, false])
        s.form.invoice_type = 'inventory'
        expect([s.isProcurementType, s.isOtherType]).toEqual([true, false])
        s.form.invoice_type = 'other'
        expect([s.isProcurementType, s.isOtherType]).toEqual([false, true])
    })

    test('open orders are listed for the chosen supplier only', () => {
        const s = state(apForm({ open_pos_by_supplier: { 1: [{ id: 100 }, { id: 101 }], 2: [{ id: 200 }] } }))
        expect(s.openPosForSelectedSupplier).toEqual([])
        s.form.supplier_id = 1
        expect(s.openPosForSelectedSupplier.map((p) => p.id)).toEqual([100, 101])
        s.form.supplier_id = 3
        expect(s.openPosForSelectedSupplier).toEqual([])
    })
})

// ══════════════════════════════════════════════════════════════════
//  PAYMENTS — one payment, many invoices (#46)
// ══════════════════════════════════════════════════════════════════
const openAr = [
    { id: 1, reference: 'AR-1', balance: 600, currency: 'EGP', exchange_rate: 1, customer: { name_en: 'A', name_ar: 'أ' } },
    { id: 2, reference: 'AR-2', balance: 400, currency: 'EGP', exchange_rate: 1, customer: { name_en: 'B', name_ar: 'ب' } },
    { id: 3, reference: 'AR-3', balance: 100, currency: 'USD', exchange_rate: 48, customer: { name_en: 'C', name_ar: 'ج' } },
]
const openAp = [
    { id: 8, reference: 'AP-8', balance: 5000, currency: 'EGP', exchange_rate: 1, supplier: { name_en: 'S', name_ar: 'س' } },
]
const fiscalYears = [{ start_date: '2026-01-01', end_date: '2026-12-31' }]

const paymentsPage = (props = {}) =>
    open(Payments, {
        collections: { data: [], links: [] }, payments: { data: [], links: [] },
        rejectedChecks: [], checkSummary: [], kpis: {}, filters: {}, companies: [],
        suppliers: [], customers: [], bankAccounts: [], expenseAccounts: [],
        fiscalYears, openApInvoices: openAp, openArInvoices: openAr,
        ...props,
    })

// Opens the "new collection" window with the customer category selected
const collectionWindow = async (props) => {
    const w = paymentsPage(props)
    const s = state(w)
    s.openCollection()
    await nextTick()
    return { w, s }
}
const addInvoice = (s, id) => { s.invoiceToAdd = id; s.addInvoiceRow() }

describe('Payments — adding invoices to the allocation table', () => {
    test('a new collection starts with an empty table and the customer category', async () => {
        const { s } = await collectionWindow()
        expect(s.selectedInvoices).toEqual([])
        expect(s.form.payment_category).toBe('customer_collection')
        expect(s.modalMode).toBe('collection')
        expect(s.showInvoiceSelector).toBe(true)
    })

    test('an added invoice defaults to paying its full balance', async () => {
        const { s } = await collectionWindow()
        addInvoice(s, 1)
        expect(s.selectedInvoices).toHaveLength(1)
        expect(s.selectedInvoices[0]).toMatchObject({ invoice_id: 1, allocated_amount: '600' })
        expect(s.invoiceToAdd).toBe('')
    })

    test('an invoice already in the table is no longer offered; removing it offers it again', async () => {
        const { s } = await collectionWindow()
        expect(s.availableInvoicePool.map((i) => i.id)).toEqual([1, 2, 3])
        addInvoice(s, 2)
        expect(s.availableInvoicePool.map((i) => i.id)).toEqual([1, 3])
        s.removeInvoiceRow(0)
        expect(s.availableInvoicePool.map((i) => i.id)).toEqual([1, 2, 3])
    })

    test('choosing nothing, or an invoice that does not exist, adds nothing', async () => {
        const { s } = await collectionWindow()
        s.invoiceToAdd = ''
        s.addInvoiceRow()
        addInvoice(s, 999)
        expect(s.selectedInvoices).toEqual([])
    })

    test('a payment (not a collection) offers supplier invoices, not customer invoices', async () => {
        const w = paymentsPage()
        const s = state(w)
        s.openPayment()
        await nextTick()
        expect(s.form.payment_category).toBe('supplier_payment')
        expect(s.availableInvoicePool.map((i) => i.id)).toEqual([8])
    })

    test('changing the category empties the table (customer and supplier lists differ)', async () => {
        const { s } = await collectionWindow()
        addInvoice(s, 1)
        s.form.payment_category = 'other_collection'
        await nextTick()
        expect(s.selectedInvoices).toEqual([])
    })

    test('only customer collections and supplier payments show the allocation table', async () => {
        const { s } = await collectionWindow()
        for (const [category, shown] of [
            ['customer_collection', true], ['supplier_payment', true],
            ['employee_collection', false], ['shareholder_payment', false],
            ['expense_payment', false], ['other_collection', false],
        ]) {
            s.form.payment_category = category
            expect(s.showInvoiceSelector).toBe(shown)
        }
    })
})

describe('Payments — does the allocation add up to the payment? (#46)', () => {
    test('Payment 1,000 EGP = invoice 600 + invoice 400 → total 1,000, difference 0, balanced', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '1000'
        addInvoice(s, 1)
        addInvoice(s, 2)
        expect(s.allocationTotal).toBe(1000)
        expect(s.allocationDiff).toBe(0)
        expect(s.allocationBalanced).toBe(true)
    })

    test('payment 1,000 against only 600 allocated → difference 400, not balanced', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '1000'
        addInvoice(s, 1)
        expect(s.allocationDiff).toBe(400)
        expect(s.allocationBalanced).toBe(false)
    })

    test('allocated MORE than paid → the difference is negative and it is not balanced', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '900'
        addInvoice(s, 1)
        addInvoice(s, 2)
        expect(s.allocationDiff).toBe(-100)
        expect(s.allocationBalanced).toBe(false)
    })

    test('editing the amount of a row changes the total at once: 600 → 500 makes 500 + 400 = 900', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '900'
        addInvoice(s, 1)
        addInvoice(s, 2)
        s.selectedInvoices[0].allocated_amount = '500'
        expect(s.allocationTotal).toBe(900)
        expect(s.allocationBalanced).toBe(true)
    })

    test('the screen uses the server\'s rule: a difference up to 0.005 is balanced, above it is not', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '1000'
        addInvoice(s, 1)
        const cases = [
            ['1000', true],          // exact
            ['999.996', true],       // 0.004 off
            ['999.995', true],       // exactly 0.005 off — still inside
            ['999.994', false],      // 0.006 off — the server would refuse it, so the screen must too
            ['999.99', false],       // one piaster off
            ['1000.01', false],      // one piaster over
        ]
        for (const [allocated, balanced] of cases) {
            s.selectedInvoices[0].allocated_amount = allocated
            expect([allocated, s.allocationBalanced]).toEqual([allocated, balanced])
        }
    })

    test('computer decimal noise cannot flip the answer: 0.30 paid against 0.295 allocated is exactly 0.005 off — balanced', async () => {
        // in raw computer arithmetic 0.30 − 0.295 = 0.0050000000000000044, which is "above" 0.005
        const { s } = await collectionWindow()
        s.form.amount = '0.30'
        addInvoice(s, 1)
        s.selectedInvoices[0].allocated_amount = '0.295'
        expect(s.allocationBalanced).toBe(true)
        s.selectedInvoices[0].allocated_amount = '0.294'
        expect(s.allocationBalanced).toBe(false)
    })

    test('the difference shown to the user is still rounded to the piaster: 1,000 − 999.99 = 0.01', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '1000'
        addInvoice(s, 1)
        s.selectedInvoices[0].allocated_amount = '999.99'
        expect(s.allocationDiff).toBe(0.01)
    })

    test('empty table and empty amount: total 0, difference 0', async () => {
        const { s } = await collectionWindow()
        expect(s.allocationTotal).toBe(0)
        expect(s.allocationDiff).toBe(0)
    })

    test('0.10 + 0.20 allocated against a 0.30 payment is balanced (no decimal drift)', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '0.30'
        addInvoice(s, 1)
        addInvoice(s, 2)
        s.selectedInvoices[0].allocated_amount = '0.1'
        s.selectedInvoices[1].allocated_amount = '0.2'
        expect(s.allocationBalanced).toBe(true)
    })
})

describe('Payments — invoices in another currency than the payment', () => {
    test('EGP payment, USD invoice at 48: 100 USD allocated counts as 4,800 EGP', async () => {
        const { s } = await collectionWindow()
        s.form.amount = '4800'
        addInvoice(s, 3)
        expect(s.allocationTotal).toBe(4800)
        expect(s.allocationBalanced).toBe(true)
    })

    test('USD payment at rate 50, EGP invoice: 5,000 EGP allocated counts as 100 USD', async () => {
        const { s } = await collectionWindow()
        s.form.currency = 'USD'
        s.form.exchange_rate = '50'
        s.form.amount = '100'
        addInvoice(s, 1)
        s.selectedInvoices[0].allocated_amount = '5000'
        expect(s.allocationTotal).toBe(100)
        expect(s.allocationBalanced).toBe(true)
    })

    test('USD payment at rate 50 for a USD invoice: no conversion, 100 stays 100', async () => {
        const { s } = await collectionWindow()
        s.form.currency = 'USD'
        s.form.exchange_rate = '50'
        addInvoice(s, 3)
        expect(s.allocationTotal).toBe(100)
    })

    test('USD payment with no rate typed yet: amounts are taken as they are (no divide by zero)', async () => {
        const { s } = await collectionWindow()
        s.form.currency = 'USD'
        s.form.exchange_rate = ''
        addInvoice(s, 1)
        expect(s.allocationTotal).toBe(600)
    })

    test('USD payment at 48.5 against an EGP row of 1,000: 1,000 ÷ 48.5 = 20.6186 USD (4 decimals)', async () => {
        const { s } = await collectionWindow()
        s.form.currency = 'USD'
        s.form.exchange_rate = '48.5'
        addInvoice(s, 1)
        s.selectedInvoices[0].allocated_amount = '1000'
        expect(s.allocationTotal).toBe(20.6186)
    })
})

describe('Payments — what the allocation table shows', () => {
    test('the balance bar says balanced when it adds up, and shows the difference when not', async () => {
        const { w, s } = await collectionWindow()
        s.form.amount = '1000'
        addInvoice(s, 1)
        await nextTick()
        expect(w.find('.alloc-bar-warn').exists()).toBe(true)
        expect(w.find('.alloc-bar-ok').exists()).toBe(false)
        addInvoice(s, 2)
        await nextTick()
        expect(w.find('.alloc-bar-ok').exists()).toBe(true)
        expect(w.find('.alloc-bar-warn').exists()).toBe(false)
    })

    test('a row above the invoice balance is marked "Exceeds balance"', async () => {
        const { w, s } = await collectionWindow()
        addInvoice(s, 2)                              // balance 400
        s.selectedInvoices[0].allocated_amount = '450'
        await nextTick()
        expect(w.find('.alloc-amount-input.input-error').exists()).toBe(true)
        expect(w.text()).toContain('Exceeds balance')
        s.selectedInvoices[0].allocated_amount = '400'
        await nextTick()
        expect(w.find('.alloc-amount-input.input-error').exists()).toBe(false)
        expect(w.text()).not.toContain('Exceeds balance')
    })

    test('each row of the table is listed, one per invoice', async () => {
        const { w, s } = await collectionWindow()
        addInvoice(s, 1)
        addInvoice(s, 2)
        await nextTick()
        expect(w.findAll('.alloc-amount-input')).toHaveLength(2)
    })
})

describe('Payments — saving', () => {
    const readyToSave = async () => {
        const { w, s } = await collectionWindow()
        s.form.amount = '1000'
        s.form.date = '2026-06-15'
        addInvoice(s, 1)
        addInvoice(s, 2)
        return { w, s }
    }

    test('a good collection is posted to payments.store with each allocation as a number', async () => {
        const { s } = await readyToSave()
        s.submitForm()
        expect(saved).toHaveLength(1)
        expect(saved[0]).toMatchObject({ method: 'post', url: '/payments.store' })
        expect(saved[0].data.allocations).toEqual([
            { invoice_id: 1, allocated_amount: 600 },
            { invoice_id: 2, allocated_amount: 400 },
        ])
        expect(saved[0].data.amount).toBe('1000')
    })

    test('a category without invoices (other collection) sends no allocations at all', async () => {
        const { s } = await collectionWindow()
        s.form.payment_category = 'other_collection'
        s.form.amount = '300'
        s.form.date = '2026-06-15'
        s.submitForm()
        expect(saved[0].data.allocations).toBe(null)
    })

    test('a date outside every fiscal year is refused', async () => {
        const { s } = await readyToSave()
        s.form.date = '2027-02-01'
        s.submitForm()
        expect(saved).toHaveLength(0)
        expect(s.form.errors.date).toContain('fiscal year')
    })

    test('the first and last day of the fiscal year are accepted', async () => {
        const { s } = await readyToSave()
        expect(s.isDateWithinFiscalYears('2026-01-01')).toBe(true)
        expect(s.isDateWithinFiscalYears('2026-12-31')).toBe(true)
        expect(s.isDateWithinFiscalYears('2025-12-31')).toBe(false)
        expect(s.isDateWithinFiscalYears('')).toBe(false)
    })

    test('a bank method without a bank name is refused', async () => {
        const { s } = await readyToSave()
        s.form.method = 'bank_transfer'
        s.form.bank_name = ''
        s.submitForm()
        expect(saved).toHaveLength(0)
        expect(s.form.errors.bank_name).toBeTruthy()
    })

    test('a bank method with a bank name goes through', async () => {
        const { s } = await readyToSave()
        s.form.method = 'bank_transfer'
        s.form.bank_name = 'Banque Misr'
        s.submitForm()
        expect(saved).toHaveLength(1)
    })

    test('a foreign-currency payment without a rate is refused', async () => {
        const { s } = await readyToSave()
        s.form.currency = 'USD'
        s.form.exchange_rate = ''
        s.submitForm()
        expect(saved).toHaveLength(0)
        expect(s.form.errors.exchange_rate).toContain('Exchange rate')
    })

    test('the refusal messages appear in Arabic when the language is Arabic', async () => {
        const { s } = await readyToSave()
        useLocale().setLocale('ar')
        await nextTick()
        s.form.date = '2027-02-01'
        s.submitForm()
        expect(s.form.errors.date).toBe('التاريخ يجب أن يكون ضمن سنة مالية معرفة')
    })

    test('closing the window clears the table, the form and the errors', async () => {
        const { s } = await readyToSave()
        s.form.errors.date = 'x'
        s.closeModal()
        expect(s.showModal).toBe(false)
        expect(s.selectedInvoices).toEqual([])
        expect(s.form.amount).toBe('')
        expect(s.form.errors).toEqual({})
    })
})

describe('Payments — which bank accounts and sub-types are offered', () => {
    const banks = [
        { id: 1, code: '1410', name_en: 'Safe' },
        { id: 2, code: '1510', name_en: 'Bank A' },
        { id: 3, code: '1520', name_en: 'Bank B' },
    ]

    test('cash offers only safes (14xx); every other method only bank accounts (15xx)', async () => {
        const { s } = await collectionWindow({ bankAccounts: banks })
        s.form.method = 'cash'
        expect(s.filteredBankAccounts.map((a) => a.id)).toEqual([1])
        s.form.method = 'bank_transfer'
        expect(s.filteredBankAccounts.map((a) => a.id)).toEqual([2, 3])
        s.form.method = 'cheque'
        expect(s.filteredBankAccounts.map((a) => a.id)).toEqual([2, 3])
    })

    test('changing the method clears the chosen account (14xx and 15xx do not mix)', async () => {
        const { s } = await collectionWindow({ bankAccounts: banks })
        s.form.bank_account_id = 1
        s.form.method = 'bank_transfer'
        await nextTick()
        expect(s.form.bank_account_id).toBe('')
    })

    test('sub-types follow the category', async () => {
        const { s } = await collectionWindow()
        const cases = {
            employee_collection: ['custody_refund', 'loan_refund', 'other'],
            employee_payment: ['custody', 'employee_loan', 'salary_advance', 'other'],
            shareholder_collection: ['capital_injection', 'shareholder_loan'],
            shareholder_payment: ['dividend_payment', 'funding_from_shareholders'],
            customer_collection: [],
        }
        for (const [category, expected] of Object.entries(cases)) {
            s.form.payment_category = category
            expect(s.subTypeOptions).toEqual(expected)
            expect(s.showSubType).toBe(expected.length > 0 && category !== 'customer_collection')
        }
    })

    test('changing to a category that uses a different account list clears the chosen account', async () => {
        const { s } = await collectionWindow()
        s.form.payment_category = 'expense_payment'
        await nextTick()
        s.form.expense_account_id = 55
        s.form.payment_category = 'employee_collection'
        await nextTick()
        expect(s.form.expense_account_id).toBe('')
    })

    test('the shareholder sub-type decides between equity and liability accounts', async () => {
        const { s } = await collectionWindow({
            equityPostingAccounts: [{ id: 1 }], liabilityPostingAccounts: [{ id: 2 }],
        })
        s.form.payment_category = 'shareholder_collection'
        s.form.sub_type = 'capital_injection'
        expect(s.expenseAccountChoices.map((a) => a.id)).toEqual([1])
        s.form.sub_type = 'shareholder_loan'
        expect(s.expenseAccountChoices.map((a) => a.id)).toEqual([2])
        s.form.sub_type = ''
        expect(s.expenseAccountChoices).toEqual([])
    })
})

describe('Payments — changing company (Super Admin) starts the table again', () => {
    test('new company data replaces the invoice lists and empties the allocation table', async () => {
        fetch.mockResolvedValueOnce(reply({ openArInvoices: [{ id: 50, balance: 70, currency: 'EGP' }], openApInvoices: [] }))
        const { s } = await collectionWindow({ companies: [{ id: 1 }, { id: 2 }], filters: { company_id: 1 } })
        addInvoice(s, 1)
        s.selectedCompanyId = 2
        await flush()
        expect(fetch.mock.calls[0][0]).toBe('/payments/data-for-company?company_id=2')
        expect(s.selectedInvoices).toEqual([])
        expect(s.availableInvoicePool.map((i) => i.id)).toEqual([50])
    })

    test('a failed company lookup leaves the page as it was', async () => {
        fetch.mockResolvedValueOnce(reply({}, false))
        const { s } = await collectionWindow({ companies: [{ id: 1 }, { id: 2 }], filters: { company_id: 1 } })
        addInvoice(s, 1)
        s.selectedCompanyId = 2
        await flush()
        expect(s.selectedInvoices).toHaveLength(1)
    })
})

// keep the linter quiet about the mock import (it is used by vi.mock above)
void inertiaMock
