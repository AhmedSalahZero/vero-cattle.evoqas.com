// ══════════════════════════════════════════════════════════════════
//  analysisData.test.js
//
//  Cattle Analysis & Planning — the "Data" tab (Pages/Analysis/Data.vue)
//  and its tab in the page frame.
//
//  Protects:
//   • one card per data set with row count, period and last upload;
//   • a viewer sees no upload / clear / add buttons, but can still
//     download, view and export;
//   • an upload is only CHECKED — nothing is saved until "Confirm";
//   • the check dialog shows missing columns, the numbers, the issue
//     list, the "will replace N rows" and "will be added" notes, and
//     cannot be confirmed when no row can be loaded;
//   • confirm sends exactly the token to the right data set;
//   • upload failures show the server's message;
//   • clear asks first; mortality entry sends the typed values and shows
//     the server's errors; the data-quality and herd tables show;
//   • "View data" loads pages and searches through the server.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import axios from 'axios'
import { inertiaMock, openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Data from '../../resources/js/Pages/Analysis/Data.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const { router } = inertiaMock
const company = { id: 5, name_en: 'Delta Cattle', name_ar: 'دلتا للمواشي' }

const ds = (id, extra = {}) => ({
    id, title: id, append: id === 'mortality', q: '', who: '', grain: 'One row per ' + id,
    cols: [], extra: [], count: 0, from: null, to: null, months: null, last: null, ...extra,
})
const datasets = () => [
    ds('sales', { count: 1200, from: '2024-01-05', to: '2025-06-30', last: { file: 'sales.xlsx', at: '2025-07-01 10:00:00', loaded: 1200, rejected: 3, warnings: 2 } }),
    ds('purchases'), ds('mortality', { append: true }), ds('expenses'),
    ds('statements', { count: 40, from: '2025-01', to: '2025-12', months: 12 }),
]

const check = (o = {}) => ({
    token: 'tok-1', dataset: 'sales', file: 'sales.xlsx', layout: 'template', sheet: 'Data', missing: [],
    read: 100, loaded: 97, rejected: 3, warnings: 1, months: null, blank: 0, append: false, existing: 0,
    issues: [{ row: 4, lvl: 'error', msg: 'Sale date is before the purchase date' }, { row: 9, lvl: 'warn', msg: 'Weight looks high' }],
    issues_total: 2, ...o,
})

const open = (props = {}) => openPage(Data, {
    company, datasets: datasets(), checks: [], herd: null, mortality: [], types: ['Baladi cows'],
    canEdit: true, multiple: false, launcherUrl: '/launcher', ...props,
}, { attachTo: document.body })

const card = (w, id) => w.find(`[data-dataset="${id}"]`)
const btn = (w, text) => w.findAll('button, a').find((b) => b.text() === text)
const fileEvent = (name = 'sales.xlsx') => ({ target: { files: [new File(['x'], name)], value: 'x' } })
const uploadFile = async (w, id = 'sales') => {
    await w.vm.$.setupState.onFile({ id, title: id }, fileEvent())
    await nextTick()
}

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'Amr Badr' } } })
    useLocale().setLocale('en')
    axios.get.mockReset(); axios.post.mockReset()
    await nextTick()
})

// ══════════════════════════════════════════════════════════════════
describe('Data tab — cards', () => {
    test('shows one card per data set with its count, period and last upload', () => {
        const w = open()
        expect(w.findAll('[data-dataset]').map((c) => c.attributes('data-dataset')))
            .toEqual(['sales', 'purchases', 'mortality', 'expenses', 'statements'])
        const sales = card(w, 'sales').text()
        expect(sales).toContain('Sales and herd data')
        expect(sales).toContain('1,200 rows')
        expect(sales).toContain('2024-01-05 → 2025-06-30')
        expect(sales).toContain('sales.xlsx')
        expect(sales).toContain('3 rejected')
        expect(card(w, 'purchases').text()).toContain('No data yet')
        expect(card(w, 'statements').text()).toContain('12 months')
    })

    test('"view", "export" and "clear" appear only where data exists', () => {
        const w = open()
        expect(btn(card(w, 'sales'), 'View data')).toBeTruthy()
        expect(btn(card(w, 'sales'), 'Export')).toBeTruthy()
        expect(btn(card(w, 'sales'), 'Clear')).toBeTruthy()
        expect(btn(card(w, 'purchases'), 'View data')).toBeUndefined()
        expect(btn(card(w, 'purchases'), 'Clear')).toBeUndefined()
        expect(btn(card(w, 'purchases'), 'Download template').attributes('href')).toBe('/ap.data.template/purchases')
    })

    test('a viewer cannot upload, clear or add, but can download, view and export', () => {
        const w = open({ canEdit: false })
        expect(w.text()).toContain('You can view and download the data but not change it')
        expect(btn(w, 'Upload Excel')).toBeUndefined()
        expect(btn(w, 'Clear')).toBeUndefined()
        expect(btn(w, 'Add')).toBeUndefined()
        expect(btn(card(w, 'sales'), 'Export')).toBeTruthy()
        expect(btn(card(w, 'sales'), 'View data')).toBeTruthy()
    })

    test('Arabic labels follow the language', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const w = open()
        expect(card(w, 'sales').text()).toContain('بيانات المبيعات والقطيع')
        expect(btn(card(w, 'sales'), 'تنزيل النموذج')).toBeTruthy()
    })

    test('the herd and data-quality tables appear only when the server sends them', () => {
        expect(open().find('[data-section="herd"]').exists()).toBe(false)
        expect(open().find('[data-section="checks"]').exists()).toBe(false)
        const w = open({
            herd: [{ type: 'Baladi cows', bought: 10, sold: 4, died: 7, on: -1 }],
            checks: [
                { key: 'dates', label: 'Dates', detail: 'Sale before purchase', sev: 'high', n: 12, rows: [1, 2, 3, 4, 5, 6, 7, 8] },
                { key: 'dup', label: 'Duplicates', detail: 'Same head twice', sev: 'low', n: 0, rows: [] },
            ],
        })
        expect(w.find('[data-section="herd"]').text()).toContain('Baladi cows')
        expect(w.find('[data-section="herd"] td.bad').text()).toBe('-1')
        expect(w.find('[data-check="dates"]').text()).toContain('12')
        expect(w.find('[data-check="dates"]').text()).toContain('1, 2, 3, 4, 5, 6, 7, 8…')
        expect(w.find('[data-check="dup"] .badge').text()).toBe('✓')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Data tab — upload and check', () => {
    test('an upload is only checked: the file goes to the server and nothing is saved', async () => {
        axios.post.mockResolvedValue({ data: check() })
        const w = open()
        await uploadFile(w)
        expect(axios.post.mock.calls[0][0]).toBe('/ap.data.upload/sales')
        expect(axios.post.mock.calls[0][1]).toBeInstanceOf(FormData)
        expect(axios.post.mock.calls[0][1].get('file').name).toBe('sales.xlsx')
        expect(router.post).not.toHaveBeenCalled()
        const dlg = w.find('[data-dialog="check"]')
        expect(dlg.exists()).toBe(true)
        expect(dlg.text()).toContain('97')
        expect(dlg.text()).toContain('Sale date is before the purchase date')
        expect(dlg.text()).toContain('Weight looks high')
    })

    test('missing columns are listed', async () => {
        axios.post.mockResolvedValue({ data: check({ missing: ['Sale price (EGP)', 'Customer'], loaded: 0 }) })
        const w = open()
        await uploadFile(w)
        expect(w.find('[data-part="missing"]').text()).toContain('Sale price (EGP), Customer')
        expect(w.find('[data-part="none"]').exists()).toBe(true)
    })

    test('confirm is disabled when no row can be loaded', async () => {
        axios.post.mockResolvedValue({ data: check({ loaded: 0 }) })
        const w = open()
        await uploadFile(w)
        expect(w.find('[data-act="confirm"]').attributes('disabled')).toBeDefined()
        await w.find('[data-act="confirm"]').trigger('click')
        expect(router.post).not.toHaveBeenCalled()
    })

    test('confirming sends the token to the right data set; cancel throws the check away', async () => {
        axios.post.mockResolvedValue({ data: check({ dataset: 'purchases', token: 'abc' }) })
        const w = open()
        await uploadFile(w, 'purchases')
        await w.find('[data-act="confirm"]').trigger('click')
        expect(router.post).toHaveBeenCalledTimes(1)
        const [url, body, opts] = router.post.mock.calls[0]
        expect(url).toBe('/ap.data.commit/purchases')
        expect(body).toEqual({ token: 'abc' })
        opts.onSuccess()
        await nextTick()
        expect(w.find('[data-dialog="check"]').exists()).toBe(false)

        await uploadFile(w, 'purchases')
        await btn(w, 'Cancel').trigger('click')
        expect(w.find('[data-dialog="check"]').exists()).toBe(false)
        expect(router.post).toHaveBeenCalledTimes(1)
    })

    test('says how many rows a confirm replaces, or that rows are added (mortality)', async () => {
        axios.post.mockResolvedValue({ data: check({ existing: 1200 }) })
        const w = open()
        await uploadFile(w)
        expect(w.find('[data-part="replace"]').text()).toContain('replace the 1,200 rows')
        await btn(w, 'Cancel').trigger('click')

        axios.post.mockResolvedValue({ data: check({ dataset: 'mortality', append: true, existing: 5 }) })
        await uploadFile(w, 'mortality')
        expect(w.find('[data-part="replace"]').exists()).toBe(false)
        expect(w.find('[data-part="append"]').exists()).toBe(true)
    })

    test('a long issue list says it is cut', async () => {
        axios.post.mockResolvedValue({ data: check({ issues_total: 350 }) })
        const w = open()
        await uploadFile(w)
        expect(w.find('[data-dialog="check"]').text()).toContain('Showing the first 2 of 350')
    })

    test('a failed upload shows the server message and no dialog', async () => {
        axios.post.mockRejectedValue({ response: { data: { errors: { file: ['The file must be a file of type: xlsx.'] } } } })
        const w = open()
        await uploadFile(w)
        expect(w.text()).toContain('The file must be a file of type: xlsx.')
        expect(w.find('[data-dialog="check"]').exists()).toBe(false)

        axios.post.mockRejectedValue(new Error('network'))
        await uploadFile(w)
        expect(w.text()).toContain('The file could not be checked')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Data tab — clear, mortality and view', () => {
    test('clear asks first and deletes only after the user agrees', async () => {
        const w = open()
        await btn(card(w, 'sales'), 'Clear').trigger('click')
        expect(w.find('[data-dialog="clear"]').exists()).toBe(true)
        expect(router.delete).not.toHaveBeenCalled()
        await btn(w.find('[data-dialog="clear"]'), 'Cancel').trigger('click')
        expect(w.find('[data-dialog="clear"]').exists()).toBe(false)

        await btn(card(w, 'sales'), 'Clear').trigger('click')
        await w.find('[data-act="clear"]').trigger('click')
        expect(router.delete.mock.calls[0][0]).toBe('/ap.data.clear/sales')
    })

    test('adding mortality sends the typed values; server errors show; success empties the form', async () => {
        const w = open({ mortality: [{ id: 3, month: '2025-03', type: 'Baladi cows', count: 2, note: null }] })
        const s = w.vm.$.setupState
        s.mort = { month: '2025-04', type: 'Baladi cows', count: '3', note: 'heat' }
        await nextTick()
        await btn(w, 'Add').trigger('click')
        const [url, body, opts] = router.post.mock.calls[0]
        expect(url).toBe('/ap.data.mortality.store')
        expect(body).toEqual({ month: '2025-04', type: 'Baladi cows', count: '3', note: 'heat' })

        opts.onError({ count: 'The count must be at least 1.' })
        await nextTick()
        expect(w.text()).toContain('The count must be at least 1.')

        opts.onSuccess()
        await nextTick()
        expect(s.mort).toEqual({ month: '', type: '', count: '', note: '' })
    })

    test('lists mortality entries and deletes one by id', async () => {
        const w = open({ mortality: [{ id: 3, month: '2025-03', type: 'Baladi cows', count: 2, note: 'x' }] })
        expect(w.find('[data-section="mortality"] tbody').text()).toContain('2025-03')
        await btn(w.find('[data-section="mortality"]'), 'Delete').trigger('click')
        expect(router.delete.mock.calls[0][0]).toBe('/ap.data.mortality.destroy/3')
    })

    test('with no entries it says so; a viewer sees no entry form', () => {
        const w = open({ canEdit: false })
        expect(w.find('[data-section="mortality"]').text()).toContain('No mortality recorded yet')
        expect(w.find('[data-section="mortality"] input').exists()).toBe(false)
    })

    test('"View data" loads the first page; search and paging go to the server', async () => {
        axios.get.mockResolvedValue({ data: { columns: [{ k: 'customer', l: 'Customer' }, { k: 'sale_price', l: 'Price', num: true }], rows: [{ customer: 'Cust 1', sale_price: 60000 }], total: 45, page: 1, pages: 3 } })
        const w = open()
        await btn(card(w, 'sales'), 'View data').trigger('click')
        await nextTick(); await nextTick()
        expect(axios.get.mock.calls[0][0]).toBe('/ap.data.rows/sales')
        expect(axios.get.mock.calls[0][1]).toEqual({ params: { q: '', page: 1 } })
        const dlg = w.find('[data-dialog="rows"]')
        expect(dlg.text()).toContain('Cust 1')
        expect(dlg.text()).toContain('60,000')
        expect(dlg.text()).toContain('1 / 3')
        expect(dlg.find('[data-act="prev"]').attributes('disabled')).toBeDefined()

        await dlg.find('[data-act="next"]').trigger('click')
        expect(axios.get.mock.calls[1][1]).toEqual({ params: { q: '', page: 2 } })

        w.vm.$.setupState.search = 'Cust'
        await nextTick()
        await dlg.find('[data-act="search"]').trigger('click')
        expect(axios.get.mock.calls[2][1]).toEqual({ params: { q: 'Cust', page: 1 } })

        await btn(dlg, 'Close').trigger('click')
        expect(w.find('[data-dialog="rows"]').exists()).toBe(false)
    })
})
