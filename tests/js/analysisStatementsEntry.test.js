// ══════════════════════════════════════════════════════════════════
//  analysisStatementsEntry.test.js — Data tab: statements typed on screen (#90)
//  Protects: the form shows on the Data tab; typing is an alternative to Excel;
//  live totals (net result, balance difference, net cash); add / remove line;
//  Save posts months + lines; viewers cannot edit; server errors show.
//  @layer Test (frontend)
// ══════════════════════════════════════════════════════════════════
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import StatementsEntry from '../../resources/js/Pages/Analysis/Studies/Fields/StatementsEntry.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
const { router } = inertiaMock

const form = (o = {}) => ({
    months: ['2025-01', '2025-02', '2025-03'], saved: false, ...o,
    lines: o.lines || [
        { stmt: 'Income Statement', section: 'Revenue', line: 'Cattle sales', vals: { '2025-01': 1000 } },
        { stmt: 'Income Statement', section: 'Cost of sales', line: 'Feed', vals: { '2025-01': 400 } },
        { stmt: 'Balance Sheet', section: 'Current assets', line: 'Cash', vals: { '2025-01': 500 } },
        { stmt: 'Balance Sheet', section: 'Equity', line: 'Capital', vals: { '2025-01': 450 } },
        { stmt: 'Cash Flow', section: 'Operating', line: 'Customers', vals: { '2025-01': 300 } },
    ],
})
const open = (f = form(), canEdit = true) => openPage(StatementsEntry, { form: f, canEdit }, { attachTo: document.body })
const total = (w) => w.findAll('[data-row="total"]').map((r) => r.text())

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr' } } })
    useLocale().setLocale('en')
    router.post.mockReset?.()
    await nextTick()
})

describe('StatementsEntry', () => {
    test('shows the income statement lines and a live net result', () => {
        const w = open()
        expect(w.text()).toContain('Enter the financial statements on screen')
        expect(w.findAll('[data-row="line"]')).toHaveLength(2)
        expect(total(w)[0]).toContain('Net result')
        expect(total(w)[0]).toContain('600')
    })

    test('balance sheet shows assets, liabilities + equity and the difference', async () => {
        const w = open()
        await w.find('[data-stmt="Balance Sheet"]').trigger('click')
        const t = total(w)
        expect(t).toHaveLength(3)
        expect(t[2]).toContain('Difference')
        expect(t[2]).toContain('50')
    })

    test('cash flow shows the net change in cash', async () => {
        const w = open()
        await w.find('[data-stmt="Cash Flow"]').trigger('click')
        expect(total(w)[0]).toContain('300')
    })

    test('typing an amount updates the total; add and remove a line', async () => {
        const w = open()
        const inp = w.find('[data-row="line"] input[data-ym="2025-02"]')
        await inp.setValue('250')
        expect(total(w)[0]).toContain('250')
        await w.find('[data-act="stm-add"]').trigger('click')
        expect(w.findAll('[data-row="line"]')).toHaveLength(3)
        await w.findAll('[data-act="stm-remove"]')[2].trigger('click')
        expect(w.findAll('[data-row="line"]')).toHaveLength(2)
    })

    test('save posts the months and every line', async () => {
        const w = open()
        await w.find('[data-act="stm-save"]').trigger('click')
        expect(router.post).toHaveBeenCalledTimes(1)
        const [url, body] = router.post.mock.calls[0]
        expect(url).toContain('data')
        expect(body.months).toEqual(['2025-01', '2025-02', '2025-03'])
        expect(body.lines).toHaveLength(5)
    })

    test('changing the month count changes the columns', async () => {
        const w = open()
        await w.find('[data-act="stm-count"]').setValue(6)
        expect(w.findAll('thead th').length).toBeGreaterThan(6)
    })

    test('a viewer cannot save or add', () => {
        const w = open(form(), false)
        expect(w.find('[data-act="stm-save"]').exists()).toBe(false)
        expect(w.find('[data-act="stm-add"]').exists()).toBe(false)
    })

    test('server errors are shown after Save', async () => {
        const w = open()
        router.post.mockImplementationOnce((u, b, o) => { o.onError({ 'lines.0.line': 'Line 1: the line item has amounts but no name.' }); o.onFinish() })
        await w.find('[data-act="stm-save"]').trigger('click')
        await nextTick()
        expect(w.text()).toContain('has amounts but no name')
    })
})
