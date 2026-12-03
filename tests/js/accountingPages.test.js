// ══════════════════════════════════════════════════════════════════
//  accountingPages.test.js   (batch 3a)
//
//  Accounting screens with their own rules and small calculations:
//
//    Opening Balances / CreateEdit   (methodology #21 — equity plug)
//    Budgets          / Index        (methodology #3  — variance flag)
//    Fixed Assets     / CreateEdit   (land rule, monthly charge)
//    Fixed Assets     / Show         (gain/loss on disposal, % depreciated)
//    Chart of Accounts / Index       (locked digits, next account code)
//
//  Every expected number is worked out by hand beside its test.
//  The server (bcmath) stays the final judge; these tests protect
//  what the user SEES and what the screen SENDS.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import OpeningBalances from '../../resources/js/Pages/Accounting/OpeningBalances/CreateEdit.vue'
import Budgets from '../../resources/js/Pages/Accounting/Budgets/Index.vue'
import AssetForm from '../../resources/js/Pages/FixedAssets/CreateEdit.vue'
import AssetShow from '../../resources/js/Pages/FixedAssets/Show.vue'
import Accounts from '../../resources/js/Pages/Accounting/Accounts/Index.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })
const router = inertiaMock.router

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Test', is_super_admin: true, permissions: [] } } })
    useLocale().setLocale('en')
    await nextTick()
})
afterEach(() => { vi.unstubAllGlobals() })

// ══════════════════════════════════════════════════════════════════
//  OPENING BALANCES
// ══════════════════════════════════════════════════════════════════
const acc = (id, code, type, extra = {}) => ({
    id, code, name_en: `Acc ${code}`, name_ar: `ح ${code}`, type,
    normal_balance: ['asset'].includes(type) ? 'debit' : 'credit',
    is_ar: false, is_nr: false, is_ap: false, is_np: false, is_inventory: false, ...extra,
})
const obProps = (extra = {}) => ({
    fiscalYears: [
        { id: 1, start_date: '2026-01-01', end_date: '2026-12-31' },
        { id: 2, start_date: '2027-01-01', end_date: '2027-12-31' },
    ],
    accountsByType: {
        asset: [
            acc(1, '1510', 'asset'),
            acc(2, '1600', 'asset', { is_ar: true }),
            acc(3, '1320', 'asset', { is_inventory: true }),
        ],
        liability: [acc(4, '2210', 'liability', { is_ap: true })],
        equity: [acc(5, '3100', 'equity'), acc(6, '3200', 'equity')],
    },
    customers: [{ id: 11, name_en: 'Cust A' }],
    suppliers: [{ id: 21, name_en: 'Supp A' }],
    inventoryItems: [{ id: 10, name_en: 'Hay', account_code: '1320', suggested_cost: 5 }],
    reAccounts: [{ id: 6, code: '3200', name_en: 'Retained' }],
    ...extra,
})
const line = (w, accountId) => state(w).accountLines.find((l) => l.account_id === accountId)

describe('Opening Balances — lines built from the chart of accounts', () => {
    test('inventory accounts are not listed as account lines (stock section handles them)', () => {
        const w = open(OpeningBalances, obProps())
        expect(state(w).accountLines.map((l) => l.account_id)).toEqual([1, 2, 4, 5, 6])
    })

    test('each line starts on its normal side: assets Dr, liabilities and equity Cr', () => {
        const w = open(OpeningBalances, obProps())
        expect(line(w, 1).side).toBe('dr')
        expect(line(w, 4).side).toBe('cr')
        expect(line(w, 5).side).toBe('cr')
    })

    test('the stock line finds its account by account code', () => {
        const w = open(OpeningBalances, obProps())
        expect(state(w).inventoryLines[0].account_id).toBe(3)
        expect(state(w).inventoryLines[0].unit_cost).toBe(5)   // the suggested cost
    })

    test('an item whose account code matches nothing gets no account', () => {
        const w = open(OpeningBalances, obProps({
            inventoryItems: [{ id: 10, name_en: 'Hay', account_code: '9999', suggested_cost: 5 }],
        }))
        expect(state(w).inventoryLines[0].account_id).toBeNull()
    })

    test('edit: saved amounts come back and partner rows open the sub-table', () => {
        const w = open(OpeningBalances, obProps({
            mode: 'edit',
            entry: {
                id: 7, fiscal_year_id: 1, date: '2026-01-01',
                account_lines: [
                    { account_id: 1, amount: 250, side: 'dr', memo: 'cash count' },
                    { account_id: 2, amount: 90, side: 'dr', customer_rows: [{ customer_id: 11, amount: 90 }] },
                ],
                inventory_lines: [{ item_id: 10, qty: 4, unit_cost: 6 }],
            },
        }))
        expect(line(w, 1).amount).toBe(250)
        expect(line(w, 1).memo).toBe('cash count')
        expect(line(w, 1)._expanded).toBe(false)
        expect(line(w, 2)._expanded).toBe(true)
        expect(state(w).inventoryLines[0].qty).toBe(4)
        expect(state(w).inventoryLines[0].unit_cost).toBe(6)   // saved cost beats suggested
    })
})

describe('Opening Balances — equity plug (methodology #21)', () => {
    test('Dr 1000 vs Cr 400 → plug 600 on the credit side (to Retained Earnings)', () => {
        const w = open(OpeningBalances, obProps())
        line(w, 1).amount = '1000'
        line(w, 4).amount = '400'
        expect(state(w).totalDebits).toBe(1000)
        expect(state(w).totalCredits).toBe(400)
        expect(state(w).equityPlug).toBe(600)
        expect(state(w).plugSide).toBe('cr')
    })

    test('Cr bigger than Dr → negative plug on the debit side', () => {
        // Dr 100, Cr 300 → 100 − 300 = −200 → Dr to Retained Earnings
        const w = open(OpeningBalances, obProps())
        line(w, 1).amount = '100'
        line(w, 5).amount = '300'
        expect(state(w).equityPlug).toBe(-200)
        expect(state(w).plugSide).toBe('dr')
    })

    test('balanced books → no plug and no side', () => {
        const w = open(OpeningBalances, obProps())
        line(w, 1).amount = '100'
        line(w, 4).amount = '100'
        expect(state(w).equityPlug).toBe(0)
        expect(state(w).plugSide).toBeNull()
    })

    test('empty form → no plug', () => {
        const w = open(OpeningBalances, obProps())
        expect(state(w).equityPlug).toBe(0)
        expect(state(w).plugSide).toBeNull()
    })

    test('a line switched to the other side moves its amount between totals', () => {
        const w = open(OpeningBalances, obProps())
        line(w, 1).amount = '500'
        line(w, 1).side = 'cr'          // an overdraft, say
        expect(state(w).totalDebits).toBe(0)
        expect(state(w).totalCredits).toBe(500)
    })

    test('customer sub-rows add up and replace the typed amount: 300 + 200.50 = 500.50', () => {
        const w = open(OpeningBalances, obProps())
        const ar = line(w, 2)
        ar.amount = '9999'              // must be ignored once partner rows exist
        state(w).addCustomerRow(ar)
        state(w).addCustomerRow(ar)
        ar.customer_rows[0].amount = '300'
        ar.customer_rows[1].amount = '200.50'
        expect(state(w).accountTotal(ar)).toBe(500.5)
        expect(state(w).totalDebits).toBe(500.5)
        expect(ar._expanded).toBe(true)
    })

    test('supplier sub-rows add up the same way: 120 + 80 = 200 (credit side)', () => {
        const w = open(OpeningBalances, obProps())
        const ap = line(w, 4)
        state(w).addSupplierRow(ap)
        state(w).addSupplierRow(ap)
        ap.supplier_rows[0].amount = '120'
        ap.supplier_rows[1].amount = '80'
        expect(state(w).accountTotal(ap)).toBe(200)
        expect(state(w).totalCredits).toBe(200)
    })

    test('removing a partner row takes its money out of the total', () => {
        const w = open(OpeningBalances, obProps())
        const ar = line(w, 2)
        state(w).addCustomerRow(ar)
        state(w).addCustomerRow(ar)
        ar.customer_rows[0].amount = '70'
        ar.customer_rows[1].amount = '30'
        state(w).removeCustomerRow(ar, 0)
        expect(state(w).accountTotal(ar)).toBe(30)
    })
})

describe('Opening Balances — stock value (each line rounded to the piaster)', () => {
    test('3 × 33.33 = 99.99', () => {
        const w = open(OpeningBalances, obProps())
        Object.assign(state(w).inventoryLines[0], { qty: '3', unit_cost: '33.33' })
        expect(state(w).invValue(state(w).inventoryLines[0])).toBe(99.99)
        expect(state(w).inventoryTotal).toBe(99.99)
    })

    test('stock value counts on the debit side', () => {
        const w = open(OpeningBalances, obProps())
        Object.assign(state(w).inventoryLines[0], { qty: '10', unit_cost: '5' })   // 50
        line(w, 1).amount = '100'                                                  // + 100
        expect(state(w).totalDebits).toBe(150)
    })

    test('0.005 rounds half-up to 0.01 on each line (the server does the same)', () => {
        const w = open(OpeningBalances, obProps({
            inventoryItems: [
                { id: 10, name_en: 'A', account_code: '1320', suggested_cost: 0 },
                { id: 11, name_en: 'B', account_code: '1320', suggested_cost: 0 },
            ],
        }))
        const [a, b] = state(w).inventoryLines
        Object.assign(a, { qty: '1', unit_cost: '0.005' })
        Object.assign(b, { qty: '1', unit_cost: '0.005' })
        expect(state(w).invValue(a)).toBe(0.01)
        // two rows are rounded one by one: 0.01 + 0.01, not round(0.005 + 0.005)
        expect(state(w).inventoryTotal).toBe(0.02)
    })

    test('blank qty or cost is worth zero', () => {
        const w = open(OpeningBalances, obProps())
        expect(state(w).invValue({ qty: '', unit_cost: '5' })).toBe(0)
        expect(state(w).invValue({ qty: '5', unit_cost: '' })).toBe(0)
    })
})

describe('Opening Balances — section totals and groups', () => {
    test('asset section = Dr − Cr of asset lines', () => {
        const w = open(OpeningBalances, obProps())
        line(w, 1).amount = '800'
        line(w, 2).amount = '200'
        expect(state(w).sectionTotal('asset')).toBe(1000)
    })

    test('liability section is negative when it sits on the credit side (Cr counted as minus)', () => {
        const w = open(OpeningBalances, obProps())
        line(w, 4).amount = '300'
        expect(state(w).sectionTotal('liability')).toBe(-300)
    })

    test('the Retained Earnings account is not offered as a normal equity line', async () => {
        const w = open(OpeningBalances, obProps())
        expect(state(w).equityLines.map((l) => l.account_id)).toEqual([5, 6])
        state(w).form.retained_earnings_account_id = 6
        await nextTick()
        expect(state(w).equityLines.map((l) => l.account_id)).toEqual([5])
    })
})

describe('Opening Balances — fiscal year and date', () => {
    test('choosing a year with an empty date fills the date with the year start', async () => {
        const w = open(OpeningBalances, obProps())
        state(w).form.fiscal_year_id = 1
        await nextTick()
        expect(state(w).form.date).toBe('2026-01-01')
    })

    test('a date inside the chosen year is kept', async () => {
        const w = open(OpeningBalances, obProps())
        state(w).form.date = '2026-03-15'
        state(w).form.fiscal_year_id = 1
        await nextTick()
        expect(state(w).form.date).toBe('2026-03-15')
    })

    test('a date outside the chosen year moves to that year’s start', async () => {
        const w = open(OpeningBalances, obProps())
        state(w).form.date = '2026-03-15'
        state(w).form.fiscal_year_id = 2
        await nextTick()
        expect(state(w).form.date).toBe('2027-01-01')
    })

    test('a date AFTER the chosen year’s end also moves to the year start', async () => {
        const w = open(OpeningBalances, obProps())
        state(w).form.date = '2027-06-01'
        state(w).form.fiscal_year_id = 1
        await nextTick()
        expect(state(w).form.date).toBe('2026-01-01')
    })

    test('the last day of the year is still inside it', async () => {
        const w = open(OpeningBalances, obProps())
        state(w).form.date = '2026-12-31'
        state(w).form.fiscal_year_id = 1
        await nextTick()
        expect(state(w).form.date).toBe('2026-12-31')
    })

    test('clearing the year leaves the date alone', async () => {
        const w = open(OpeningBalances, obProps())
        state(w).form.fiscal_year_id = 1
        await nextTick()
        state(w).form.fiscal_year_id = null
        await nextTick()
        expect(state(w).form.date).toBe('2026-01-01')
    })

    test('a preselected year is used at the start', () => {
        const w = open(OpeningBalances, obProps({ preselectedFiscalYearId: 2 }))
        expect(state(w).selectedFy.id).toBe(2)
    })
})

describe('Opening Balances — what is sent', () => {
    test('zero lines are not sent; partner rows with no money are dropped', () => {
        const w = open(OpeningBalances, obProps())
        line(w, 1).amount = '100'                    // sent
        line(w, 4).amount = '0'                      // not sent
        const ar = line(w, 2)
        state(w).addCustomerRow(ar)
        state(w).addCustomerRow(ar)
        ar.customer_rows[0].customer_id = 11
        ar.customer_rows[0].amount = '60'
        ar.customer_rows[1].customer_id = 11
        ar.customer_rows[1].amount = '0'             // dropped
        state(w).submit(false)
        const body = saved[0].data
        expect(body.account_lines.map((l) => l.account_id)).toEqual([1, 2])
        expect(body.account_lines[1].amount).toBe(60)
        expect(body.account_lines[1].customer_rows).toEqual([{ customer_id: 11, amount: '60' }])
        expect(body.account_lines[0].memo).toBeNull()
        expect(body.auto_post).toBe(false)
    })

    test('stock lines need a quantity and an account', () => {
        const w = open(OpeningBalances, obProps({
            inventoryItems: [
                { id: 10, name_en: 'A', account_code: '1320', suggested_cost: 2 },   // qty set → sent
                { id: 11, name_en: 'B', account_code: '1320', suggested_cost: 2 },   // qty blank → not sent
                { id: 12, name_en: 'C', account_code: '9999', suggested_cost: 2 },   // no account → not sent
            ],
        }))
        const [a, , c] = state(w).inventoryLines
        a.qty = '4'
        c.qty = '4'
        state(w).submit(false)
        expect(saved[0].data.inventory_lines).toEqual([{ account_id: 3, item_id: 10, qty: '4', unit_cost: 2 }])
    })

    test('new entry goes to the store route, edit goes to the update route with its id', () => {
        const w = open(OpeningBalances, obProps())
        state(w).submit(false)
        expect(saved[0]).toMatchObject({ method: 'post', url: '/opening-balances.store' })

        saved.length = 0
        const e = open(OpeningBalances, obProps({ mode: 'edit', entry: { id: 7, account_lines: [] } }))
        state(e).submit(false)
        expect(saved[0]).toMatchObject({ method: 'put', url: '/opening-balances.update/7' })
    })

    test('"post now" sends auto_post = true and closes the confirm box', () => {
        const w = open(OpeningBalances, obProps())
        state(w).showPostModal = true
        state(w).confirmPost()
        expect(state(w).showPostModal).toBe(false)
        expect(saved[0].data.auto_post).toBe(true)
    })

    test('collapse all / expand all only touches partner accounts when expanding', () => {
        const w = open(OpeningBalances, obProps())
        state(w).expandAll()
        expect(line(w, 2)._expanded).toBe(true)      // customers
        expect(line(w, 4)._expanded).toBe(true)      // suppliers
        expect(line(w, 1)._expanded).toBe(false)     // plain cash account
        state(w).collapseAll()
        expect(line(w, 2)._expanded).toBe(false)
        state(w).toggleExpand(line(w, 1))
        expect(line(w, 1)._expanded).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  BUDGETS
// ══════════════════════════════════════════════════════════════════
const month = (budget, actual) => ({ budget, actual, variance: actual - budget })
const gridRows = () => [
    { account_id: 1, account_code: '4100', account_en: 'Animal Sales', account_ar: 'مبيعات حيوانات', account_type: 'revenue',
      months: { 1: month(100, 130), 2: month(100, 80) }, total_budget: 200, total_actual: 210 },
    { account_id: 2, account_code: '5100', account_en: 'Feed Cost', account_ar: 'تكلفة علف', account_type: 'cogs',
      months: { 1: month(50, 40), 2: month(50, 70) }, total_budget: 100, total_actual: 110 },
    { account_id: 3, account_code: '6200', account_en: 'Salaries', account_ar: 'مرتبات', account_type: 'expense',
      months: { 1: month(30, 30) }, total_budget: 30, total_actual: 30 },
]
const bProps = (extra = {}) => ({
    grid: gridRows(),
    fiscalYear: { id: 9, status: 'open' },
    fiscalYears: [{ id: 9 }],
    selectedCompanyId: 4,
    ...extra,
})

describe('Budgets — search and group filter', () => {
    test('all rows are shown at first', () => {
        const w = open(Budgets, bProps())
        expect(state(w).filteredGrid).toHaveLength(3)
    })

    test('a group button keeps only that account type', () => {
        const w = open(Budgets, bProps())
        state(w).activeGroup = 'cogs'
        expect(state(w).filteredGrid.map((r) => r.account_id)).toEqual([2])
        expect(state(w).showGroup('cogs')).toBe(true)
        expect(state(w).showGroup('revenue')).toBe(false)
    })

    test('search finds by code, English name and Arabic name', () => {
        const w = open(Budgets, bProps())
        state(w).search = '62'
        expect(state(w).filteredGrid.map((r) => r.account_id)).toEqual([3])
        state(w).search = 'FEED'                       // not case sensitive
        expect(state(w).filteredGrid.map((r) => r.account_id)).toEqual([2])
        state(w).search = 'مبيعات'
        expect(state(w).filteredGrid.map((r) => r.account_id)).toEqual([1])
    })

    test('group and search work together; spaces around the search are ignored', () => {
        const w = open(Budgets, bProps())
        state(w).activeGroup = 'revenue'
        state(w).search = '  feed '
        expect(state(w).filteredGrid).toHaveLength(0)
        state(w).search = ' sales '
        expect(state(w).filteredGrid.map((r) => r.account_id)).toEqual([1])
    })

    test('rows are split into revenue / cost of sales / expenses', () => {
        const w = open(Budgets, bProps())
        expect(state(w).revenueRows).toHaveLength(1)
        expect(state(w).cogsRows).toHaveLength(1)
        expect(state(w).expenseRows).toHaveLength(1)
    })

    test('the account name follows the language', async () => {
        const w = open(Budgets, bProps())
        expect(state(w).accountName(gridRows()[0])).toBe('Animal Sales')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).accountName(gridRows()[0])).toBe('مبيعات حيوانات')
        expect(state(w).accountName({ account_en: 'Only EN', account_ar: '' })).toBe('Only EN')
    })
})

describe('Budgets — favourable / unfavourable (methodology #3)', () => {
    test('revenue: actual above budget is good, below is bad', () => {
        const w = open(Budgets, bProps())
        expect(state(w).rowVarianceClass(30, 'revenue')).toBe('cell-v-fav')
        expect(state(w).rowVarianceClass(-20, 'revenue')).toBe('cell-v-unfav')
    })

    test('costs: actual above budget is bad, below is good', () => {
        const w = open(Budgets, bProps())
        expect(state(w).rowVarianceClass(20, 'cogs')).toBe('cell-v-unfav')
        expect(state(w).rowVarianceClass(-10, 'expense')).toBe('cell-v-fav')
    })

    test('no difference (zero, missing) is neutral', () => {
        const w = open(Budgets, bProps())
        expect(state(w).rowVarianceClass(0, 'revenue')).toBe('cell-v-neutral')
        expect(state(w).rowVarianceClass(undefined, 'cogs')).toBe('cell-v-neutral')
        expect(state(w).totalVarianceClass(0, 'expense')).toBe('cell-v-neutral')
    })

    test('group month sums: revenue Jan variance +30, Feb −20, a missing month 0', () => {
        const w = open(Budgets, bProps())
        const rows = state(w).revenueRows
        expect(state(w).groupMonthSum(rows, 1, 'variance')).toBe(30)
        expect(state(w).groupMonthSum(rows, 2, 'variance')).toBe(-20)
        expect(state(w).groupMonthSum(rows, 5, 'variance')).toBe(0)
        expect(state(w).groupVarianceClass(rows, 1, 'revenue')).toBe('cell-v-fav')
        expect(state(w).groupVarianceClass(rows, 2, 'revenue')).toBe('cell-v-unfav')
        expect(state(w).groupVarianceClass(rows, 5, 'revenue')).toBe('cell-v-neutral')
    })

    test('cost group: Jan variance −10 is good, Feb +20 is bad', () => {
        const w = open(Budgets, bProps())
        const rows = state(w).cogsRows
        expect(state(w).groupVarianceClass(rows, 1, 'cogs')).toBe('cell-v-fav')
        expect(state(w).groupVarianceClass(rows, 2, 'cogs')).toBe('cell-v-unfav')
    })

    test('group total of a field: budgets 200 + 100 + 30 = 330', () => {
        const w = open(Budgets, bProps())
        expect(state(w).groupSum(state(w).filteredGrid, 'total_budget')).toBe(330)
    })
})

describe('Budgets — who may edit', () => {
    test('super admin on an open year can edit', () => {
        expect(state(open(Budgets, bProps())).canEdit).toBe(true)
    })

    test('a closed or locked year cannot be edited, even by a super admin', () => {
        expect(state(open(Budgets, bProps({ fiscalYear: { id: 9, status: 'closed' } }))).canEdit).toBe(false)
        expect(state(open(Budgets, bProps({ fiscalYear: { id: 9, status: 'locked' } }))).canEdit).toBe(false)
    })

    test('no year at all → no editing', () => {
        expect(state(open(Budgets, bProps({ fiscalYear: null }))).canEdit).toBe(false)
    })

    test('a normal user needs the "create budgets" permission', () => {
        setPageProps({ auth: { user: { is_super_admin: false, permissions: ['create budgets'] } } })
        const w = open(Budgets, bProps())
        expect(state(w).canEdit).toBe(true)
        expect(state(w).canDelete).toBe(false)
        setPageProps({ auth: { user: { is_super_admin: false, permissions: [] } } })
        expect(state(open(Budgets, bProps())).canEdit).toBe(false)
    })

    test('the "delete budgets" permission opens clearing', () => {
        setPageProps({ auth: { user: { is_super_admin: false, permissions: ['delete budgets'] } } })
        expect(state(open(Budgets, bProps())).canDelete).toBe(true)
    })

    test('the year label and colour follow the status', async () => {
        const w = open(Budgets, bProps())
        expect(state(w).fyStatusLabel).toBe('Open')
        expect(state(w).fyStatusClass).toContain('success')
        const c = open(Budgets, bProps({ fiscalYear: { id: 9, status: 'locked' } }))
        expect(state(c).fyStatusClass).toContain('danger')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).fyStatusLabel).toBe('مفتوحة')
    })
})

describe('Budgets — editing a row', () => {
    test('opening a row makes 12 months from its budget; missing months are 0', () => {
        const w = open(Budgets, bProps())
        state(w).startEdit(gridRows()[0])
        expect(state(w).editingId).toBe(1)
        expect(Object.keys(state(w).editDraft)).toHaveLength(12)
        expect(state(w).editDraft[1]).toBe(100)
        expect(state(w).editDraft[2]).toBe(100)
        expect(state(w).editDraft[12]).toBe(0)
    })

    test('a closed year does not open a row', () => {
        const w = open(Budgets, bProps({ fiscalYear: { id: 9, status: 'closed' } }))
        state(w).startEdit(gridRows()[0])
        expect(state(w).editingId).toBeNull()
    })

    test('cancel closes the row and forgets what was typed', () => {
        const w = open(Budgets, bProps())
        state(w).startEdit(gridRows()[0])
        state(w).cancelEdit()
        expect(state(w).editingId).toBeNull()
        expect(state(w).editDraft).toEqual({})
    })

    test('save sends 12 numbers; blank or bad text becomes 0', () => {
        const w = open(Budgets, bProps())
        state(w).startEdit(gridRows()[0])
        state(w).editDraft[1] = '250.5'
        state(w).editDraft[2] = ''
        state(w).editDraft[3] = 'abc'
        state(w).saveRow(gridRows()[0])
        const [url, body] = router.post.mock.calls[0]
        expect(url).toBe('/budgets.bulk-upsert')
        expect(body).toMatchObject({ fiscal_year_id: 9, account_id: 1, company_id: 4 })
        expect(body.months).toHaveLength(12)
        expect(body.months[0]).toEqual({ month: 1, amount: 250.5 })
        expect(body.months[1]).toEqual({ month: 2, amount: 0 })
        expect(body.months[2]).toEqual({ month: 3, amount: 0 })
    })

    test('the row stays open until the server accepts (QA-076)', () => {
        const w = open(Budgets, bProps())
        state(w).startEdit(gridRows()[0])
        state(w).saveRow(gridRows()[0])
        expect(state(w).editingId).toBe(1)
        router.post.mock.calls[0][2].onSuccess()
        expect(state(w).editingId).toBeNull()
    })

    test('a refused save keeps the typing and shows each message once', () => {
        const w = open(Budgets, bProps())
        state(w).startEdit(gridRows()[0])
        state(w).saveRow(gridRows()[0])
        router.post.mock.calls[0][2].onError({ a: 'Year is locked', b: 'Year is locked', c: 'Bad amount' })
        expect(state(w).saveErrors).toEqual(['Year is locked', 'Bad amount'])
        expect(state(w).editingId).toBe(1)
    })

    test('a second click while saving sends nothing more', () => {
        const w = open(Budgets, bProps())
        state(w).startEdit(gridRows()[0])
        state(w).saveRow(gridRows()[0])
        state(w).saveRow(gridRows()[0])
        expect(router.post).toHaveBeenCalledTimes(1)
        router.post.mock.calls[0][2].onFinish()
        expect(state(w).saving).toBe(false)
    })
})

describe('Budgets — clear an account, copy a year, switch year', () => {
    test('clearing sends the year, the account and the company', () => {
        const w = open(Budgets, bProps())
        state(w).openClearConfirm(gridRows()[1])
        state(w).submitClear()
        const [url, options] = router.delete.mock.calls[0]
        expect(url).toBe('/budgets.destroy-by-account')
        expect(options.data).toEqual({ fiscal_year_id: 9, account_id: 2, company_id: 4 })
        options.onFinish()
        expect(state(w).clearTarget).toBeNull()
        expect(state(w).clearProcessing).toBe(false)
    })

    test('the copy box starts empty and targets the shown year', () => {
        const w = open(Budgets, bProps())
        state(w).openCopyModal()
        expect(state(w).copyModal).toBe(true)
        expect(state(w).copyForm).toEqual({ source_fiscal_year_id: '', target_fiscal_year_id: 9, growth_pct: '' })
    })

    test('copy sends the chosen years, the growth and the company; success closes the box', () => {
        const w = open(Budgets, bProps())
        state(w).openCopyModal()
        Object.assign(state(w).copyForm, { source_fiscal_year_id: 8, growth_pct: '10' })
        state(w).submitCopy()
        const [url, body, options] = router.post.mock.calls[0]
        expect(url).toBe('/budgets.copy-from-actuals')
        expect(body).toEqual({ source_fiscal_year_id: 8, target_fiscal_year_id: 9, growth_pct: '10', company_id: 4 })
        options.onSuccess()
        expect(state(w).copyModal).toBe(false)
    })

    test('a refused copy keeps the box open with its messages', () => {
        const w = open(Budgets, bProps())
        state(w).openCopyModal()
        state(w).submitCopy()
        router.post.mock.calls[0][2].onError({ source_fiscal_year_id: 'Pick a year' })
        expect(state(w).copyModal).toBe(true)
        expect(state(w).copyErrors).toEqual({ source_fiscal_year_id: 'Pick a year' })
    })

    test('switching year asks the server for that year only', () => {
        const w = open(Budgets, bProps())
        state(w).switchFiscalYear(5)
        expect(router.get.mock.calls[0][0]).toBe('/budgets.index')
        expect(router.get.mock.calls[0][1]).toEqual({ fiscal_year_id: 5 })
    })

    test('numbers show without decimals; missing shows a dash', () => {
        const w = open(Budgets, bProps())
        expect(state(w).fmt(1234.56)).toBe('1,235')
        expect(state(w).fmt(null)).toBe('—')
        expect(state(w).fmt('x')).toBe('—')
    })
})

// ══════════════════════════════════════════════════════════════════
//  FIXED ASSETS — form
// ══════════════════════════════════════════════════════════════════
const assetProps = (extra = {}) => ({
    mode: 'create',
    farms: [{ id: 1, name_en: 'Farm' }],
    accounts: [
        { id: 5, code: '1110', type: 'asset', name_en: 'Land' },
        { id: 6, code: '1190', type: 'asset', name_en: 'Acc Dep' },
        { id: 7, code: '6100', type: 'expense', name_en: 'Dep Exp' },
    ],
    payment_accounts: [{ id: 8, code: '1510', name_en: 'Bank' }],
    ...extra,
})

describe('Fixed Assets form — land rule', () => {
    test('choosing Land: no depreciation, no salvage, no life, no rate', async () => {
        const w = open(AssetForm, assetProps())
        Object.assign(state(w).form, { depreciation_method: 'declining_balance', salvage_value: 500, useful_life_months: 60, db_rate: 20 })
        state(w).form.category = 'land'
        await nextTick()
        const f = state(w).form
        expect(f.depreciation_method).toBe('none')
        expect(f.salvage_value).toBe(0)
        expect(f.useful_life_months).toBe('')
        expect(f.db_rate).toBe('')
        expect(state(w).isLand).toBe(true)
    })

    test('Land copies the asset account into both depreciation accounts (database needs them)', async () => {
        const w = open(AssetForm, assetProps())
        state(w).form.asset_account_id = 5
        state(w).form.category = 'land'
        await nextTick()
        expect(state(w).form.acc_dep_account_id).toBe(5)
        expect(state(w).form.dep_expense_account_id).toBe(5)
    })

    test('picking the asset account AFTER Land fills them too', async () => {
        const w = open(AssetForm, assetProps())
        state(w).form.category = 'land'
        await nextTick()
        expect(state(w).form.acc_dep_account_id).toBe('')
        state(w).form.asset_account_id = 5
        await nextTick()
        expect(state(w).form.acc_dep_account_id).toBe(5)
        expect(state(w).form.dep_expense_account_id).toBe(5)
    })

    test('with another category the asset account does not drive the others', async () => {
        const w = open(AssetForm, assetProps())
        state(w).form.category = 'vehicle'
        state(w).form.asset_account_id = 5
        await nextTick()
        expect(state(w).form.acc_dep_account_id).toBe('')
    })

    test('leaving Land undoes it: straight-line again, borrowed accounts cleared (QA-023)', async () => {
        const w = open(AssetForm, assetProps())
        state(w).form.asset_account_id = 5
        state(w).form.category = 'land'
        await nextTick()
        state(w).form.category = 'vehicle'
        await nextTick()
        const f = state(w).form
        expect(f.depreciation_method).toBe('straight_line')
        expect(f.acc_dep_account_id).toBe('')
        expect(f.dep_expense_account_id).toBe('')
        expect(state(w).isLand).toBe(false)
    })

    test('leaving Land keeps a depreciation account the user picked themselves', async () => {
        const w = open(AssetForm, assetProps())
        state(w).form.asset_account_id = 5
        state(w).form.category = 'land'
        await nextTick()
        state(w).form.acc_dep_account_id = 6        // user chose a real one
        state(w).form.category = 'equipment'
        await nextTick()
        expect(state(w).form.acc_dep_account_id).toBe(6)
        expect(state(w).form.dep_expense_account_id).toBe('')
    })

    test('leaving Land keeps a method the user changed after choosing Land', async () => {
        const w = open(AssetForm, assetProps())
        state(w).form.category = 'land'
        await nextTick()
        state(w).form.depreciation_method = 'declining_balance'
        state(w).form.category = 'building'
        await nextTick()
        expect(state(w).form.depreciation_method).toBe('declining_balance')
    })
})

describe('Fixed Assets form — monthly charge preview', () => {
    test('(120000 − 12000) ÷ 60 months = 1,800.00', () => {
        const w = open(AssetForm, assetProps())
        Object.assign(state(w).form, { purchase_cost: 120000, salvage_value: 12000, useful_life_months: 60 })
        expect(state(w).fmtMonthlySL).toBe('1,800.00')
    })

    test('no salvage typed counts as zero: 60000 ÷ 36 = 1,666.67', () => {
        const w = open(AssetForm, assetProps())
        Object.assign(state(w).form, { purchase_cost: 60000, salvage_value: '', useful_life_months: 36 })
        expect(state(w).fmtMonthlySL).toBe('1,666.67')
    })

    test('no cost or no life shows a dash', () => {
        const w = open(AssetForm, assetProps())
        expect(state(w).fmtMonthlySL).toBe('—')
        Object.assign(state(w).form, { purchase_cost: 1000, useful_life_months: '' })
        expect(state(w).fmtMonthlySL).toBe('—')
        Object.assign(state(w).form, { purchase_cost: '', useful_life_months: 12 })
        expect(state(w).fmtMonthlySL).toBe('—')
    })
})

describe('Fixed Assets form — lists, name, save', () => {
    test('account lists: asset accounts, expense accounts, and the separate payment list', () => {
        const w = open(AssetForm, assetProps())
        expect(state(w).assetAccounts.map((a) => a.id)).toEqual([5, 6])
        expect(state(w).expenseAccounts.map((a) => a.id)).toEqual([7])
        expect(state(w).paymentAccounts.map((a) => a.id)).toEqual([8])
    })

    test('the preview name follows the language and falls back to the other', async () => {
        const w = open(AssetForm, assetProps())
        Object.assign(state(w).form, { name_en: 'Tractor', name_ar: '' })
        expect(state(w).previewName).toBe('Tractor')
        useLocale().setLocale('ar')
        await nextTick()
        expect(state(w).previewName).toBe('Tractor')          // no Arabic name → English shown
        state(w).form.name_ar = 'جرار'
        expect(state(w).previewName).toBe('جرار')
    })

    test('create posts to store; edit puts to update with the asset id', () => {
        const w = open(AssetForm, assetProps())
        state(w).submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/fixed-assets.store' })
        saved.length = 0
        const e = open(AssetForm, assetProps({ mode: 'edit', asset: { id: 9, name_en: 'Tractor', category: 'vehicle' } }))
        state(e).submit()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/fixed-assets.update/9' })
        expect(saved[0].data.name_en).toBe('Tractor')
    })

    test('both language names are always sent (bilingual rule)', () => {
        const w = open(AssetForm, assetProps())
        Object.assign(state(w).form, { name_en: 'Tractor', name_ar: 'جرار' })
        state(w).submit()
        expect(saved[0].data).toMatchObject({ name_en: 'Tractor', name_ar: 'جرار' })
    })

    test('locked financials show only for an edited asset with posted lines', () => {
        expect(state(open(AssetForm, assetProps())).hasPostedLines).toBe(false)
        expect(state(open(AssetForm, assetProps({ mode: 'edit', asset: { id: 1 } }))).hasPostedLines).toBe(false)
        expect(state(open(AssetForm, assetProps({ mode: 'edit', asset: { id: 1, has_posted_lines: true } }))).hasPostedLines).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  FIXED ASSETS — detail page
// ══════════════════════════════════════════════════════════════════
const shown = (extra = {}) => ({
    asset: {
        id: 9, name_en: 'Tractor', name_ar: 'جرار', category: 'vehicle', status: 'active',
        purchase_cost: 100000, net_book_value: 70000, depreciable_base: 90000,
        accumulated_depreciation: 30000, depreciation_lines: [], ...extra,
    },
    fiscal_years: [{ id: 3, name: '2026' }],
})

describe('Fixed Asset page — sale/disposal preview', () => {
    test('gain: sold for 80,000 against book value 70,000 → +10,000', () => {
        const w = open(AssetShow, shown())
        state(w).disposeForm.disposal_proceeds = '80000'
        expect(state(w).gainLossPreview).toBe(10000)
    })

    test('loss: sold for 55,000 → −15,000', () => {
        const w = open(AssetShow, shown())
        state(w).disposeForm.disposal_proceeds = '55000'
        expect(state(w).gainLossPreview).toBe(-15000)
    })

    test('scrapped for nothing → the whole book value is lost (−70,000)', () => {
        const w = open(AssetShow, shown())
        state(w).disposeForm.disposal_proceeds = ''
        expect(state(w).gainLossPreview).toBe(-70000)
    })

    test('sold exactly at book value → zero', () => {
        const w = open(AssetShow, shown())
        state(w).disposeForm.disposal_proceeds = '70000'
        expect(state(w).gainLossPreview).toBe(0)
    })

    test('confirming sends the form to the dispose route and closes the box on success', () => {
        const w = open(AssetShow, shown())
        state(w).showDisposeModal = true
        Object.assign(state(w).disposeForm, { disposal_date: '2026-06-01', disposal_proceeds: '80000' })
        state(w).confirmDispose()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/fixed-assets.dispose/9' })
        expect(saved[0].data).toMatchObject({ disposal_date: '2026-06-01', disposal_proceeds: '80000' })
        saved[0].options.onSuccess()
        expect(state(w).showDisposeModal).toBe(false)
    })
})

describe('Fixed Asset page — % depreciated', () => {
    test('30,000 of 90,000 → 33%', () => {
        expect(state(open(AssetShow, shown())).depPct).toBe(33)
    })

    test('2/3 → 67% (rounded)', () => {
        expect(state(open(AssetShow, shown({ accumulated_depreciation: 60000 }))).depPct).toBe(67)
    })

    test('never goes above 100%', () => {
        expect(state(open(AssetShow, shown({ accumulated_depreciation: 95000 }))).depPct).toBe(100)
    })

    test('nothing to depreciate (land) shows 100%, not a division by zero', () => {
        expect(state(open(AssetShow, shown({ depreciable_base: 0 }))).depPct).toBe(100)
        expect(state(open(AssetShow, shown({ depreciable_base: null }))).depPct).toBe(100)
    })

    test('brand-new asset: 0%', () => {
        expect(state(open(AssetShow, shown({ accumulated_depreciation: 0 }))).depPct).toBe(0)
    })
})

describe('Fixed Asset page — schedule and posting', () => {
    test('no year chosen → nothing is sent', () => {
        const w = open(AssetShow, shown())
        state(w).generateSchedule()
        expect(router.post).not.toHaveBeenCalled()
    })

    test('with a year the schedule is requested for this asset', () => {
        const w = open(AssetShow, shown())
        state(w).scheduleForm.fiscal_year_id = 3
        state(w).generateSchedule()
        const [url, body, options] = router.post.mock.calls[0]
        expect(url).toBe('/fixed-assets.schedule/9')
        expect(body).toEqual({ fiscal_year_id: 3 })
        expect(state(w).generatingSchedule).toBe(true)
        options.onFinish()
        expect(state(w).generatingSchedule).toBe(false)
    })

    test('posting one month sends that line’s year and month', () => {
        const w = open(AssetShow, shown())
        state(w).postPeriod({ id: 70, fiscal_year_id: 3, period_month: 4 })
        expect(state(w).postTarget.id).toBe(70)
        state(w).confirmPost()
        const [url, body, options] = router.post.mock.calls[0]
        expect(url).toBe('/fixed-assets.post-period/9')
        expect(body).toEqual({ fiscal_year_id: 3, period_month: 4 })
        expect(state(w).postingLineId).toBe(70)
        options.onFinish()
        expect(state(w).postingLineId).toBeNull()
        expect(state(w).postTarget).toBeNull()
    })

    test('confirming with no month picked sends nothing', () => {
        const w = open(AssetShow, shown())
        state(w).confirmPost()
        expect(router.post).not.toHaveBeenCalled()
    })

    test('editing depends on the "edit fixed_assets" permission', () => {
        expect(state(open(AssetShow, shown())).canEdit).toBe(true)         // super admin
        setPageProps({ auth: { user: { is_super_admin: false, permissions: [] } } })
        expect(state(open(AssetShow, shown())).canEdit).toBe(false)
        setPageProps({ auth: { user: { is_super_admin: false, permissions: ['edit fixed_assets'] } } })
        expect(state(open(AssetShow, shown())).canEdit).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
//  CHART OF ACCOUNTS
// ══════════════════════════════════════════════════════════════════
const coaAccounts = [
    { id: 1, code: '1100', parent_id: null, name_en: 'Fixed Assets', type: 'asset' },
    { id: 2, code: '1110', parent_id: 1, name_en: 'Land', type: 'asset' },
    { id: 3, code: '1130', parent_id: 1, name_en: 'Machinery', type: 'asset' },
    { id: 4, code: '1400', parent_id: null, name_en: 'Cash', type: 'asset' },
]
const coa = () => open(Accounts, { accounts: coaAccounts, isSuperAdmin: true, selectedCompanyId: 1, companies: [] })

describe('Chart of Accounts — digits locked when adding a sub-account', () => {
    test.each([
        ['1100', '11'],     // Fixed Assets  → user types 2 digits
        ['1110', '111'],    // Land          → user types 1 digit
        ['6000', '6'],      // Expenses
        ['6900', '69'],     // G&A
        ['1400', '14'],
        ['1', '1'],         // a root digit is kept
        ['1001', '1001'],   // zeros in the middle stay
        ['0', '0'],         // nothing but zeros keeps the first character
    ])('code %s locks %s', (code, locked) => {
        expect(state(coa()).significantPrefix(code)).toBe(locked)
    })

    test('a number (not text) works too', () => {
        expect(state(coa()).significantPrefix(1100)).toBe('11')
    })
})

describe('Chart of Accounts — suggested next code', () => {
    test('first child of 1400 is 1401', () => {
        expect(state(coa()).suggestCode(4, '1400')).toBe('1401')
    })

    test('next sibling is the highest existing child + 1 (1110, 1130 → 1131)', () => {
        expect(state(coa()).suggestCode(1, '1100')).toBe('1131')
    })

    test('non-numeric child codes are ignored', () => {
        const w = open(Accounts, {
            accounts: [...coaAccounts, { id: 9, code: 'X-1', parent_id: 1, name_en: 'Odd', type: 'asset' }],
            isSuperAdmin: true, selectedCompanyId: 1, companies: [],
        })
        expect(state(w).suggestCode(1, '1100')).toBe('1131')
    })
})

describe('Chart of Accounts — type decides the normal side', () => {
    test.each([
        ['asset', 'debit'], ['cogs', 'debit'], ['expense', 'debit'],
        ['liability', 'credit'], ['equity', 'credit'], ['revenue', 'credit'],
    ])('%s → %s', (type, side) => {
        const w = coa()
        state(w).form.normal_balance = side === 'debit' ? 'credit' : 'debit'   // start on the WRONG side
        state(w).form.type = type
        state(w).onTypeChange()
        expect(state(w).form.normal_balance).toBe(side)
    })
})
