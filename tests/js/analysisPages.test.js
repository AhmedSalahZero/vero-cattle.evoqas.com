// ══════════════════════════════════════════════════════════════════
//  analysisPages.test.js
//
//  Cattle Analysis & Planning — the page frame and its two pages:
//    Layouts/AnalysisLayout.vue   top bar, tabs, user menu, language, theme
//    Pages/Analysis/Home.vue      overview tiles
//    Pages/Analysis/Settings.vue  the "Data source" setting
//
//  Protects:
//   • the user menu (name, initials, email, Sign out, closes when you
//     click elsewhere) — same idea as the ERP header;
//   • tabs, the "Products" link only when the company has several
//     products, the company badge in both languages;
//   • the language and theme buttons;
//   • the overview tiles for Excel / ERP / ERP-lapsed;
//   • the data-source choice: ERP is not selectable without an ERP
//     subscription, a viewer cannot change anything, the start date
//     appears only for ERP, and Save sends exactly the chosen values.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import AnalysisLayout from '../../resources/js/Layouts/AnalysisLayout.vue'
import Home from '../../resources/js/Pages/Analysis/Home.vue'
import Settings from '../../resources/js/Pages/Analysis/Settings.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
// The Overview inside Home never gets an answer here; it has its own test file.
vi.mock('axios', () => ({ default: { get: vi.fn(() => new Promise(() => {})) } }))

const company = { id: 5, name_en: 'Delta Cattle', name_ar: 'دلتا للمواشي' }
const user = { name: 'Amr Badr', email: 'amr@delta.test', language: 'en', theme: 'dark' }

const layout = (props = {}, slot = '<p id="inside">Page body</p>') =>
    openPage(AnalysisLayout, { company, ...props }, { slots: { default: slot }, attachTo: document.body })

const buttonByText = (w, text) => w.findAll('button').find((b) => b.text() === text)

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user } })
    useLocale().setLocale('en')
    await nextTick()
})

// ══════════════════════════════════════════════════════════════════
describe('AnalysisLayout — user menu', () => {
    test('shows the user name and initials on the button; the menu starts closed', () => {
        const w = layout()
        expect(w.find('.uname').text()).toBe('Amr Badr')
        expect(w.find('.utrigger .uavatar').text()).toBe('AB')
        expect(w.find('.udrop').exists()).toBe(false)
    })

    test('initials: one name gives one letter, no user gives U', () => {
        setPageProps({ auth: { user: { name: 'Mona' } } })
        expect(layout().find('.uavatar').text()).toBe('M')
        setPageProps({})
        const w = layout()
        expect(w.find('.uavatar').text()).toBe('U')
        expect(w.find('.uname').text()).toBe('—')
    })

    test('initials never exceed two letters', () => {
        setPageProps({ auth: { user: { name: 'Amr Mohamed Badr' } } })
        expect(layout().find('.uavatar').text()).toBe('AM')
    })

    test('clicking opens the menu with the name, email and Sign out; clicking again closes it', async () => {
        const w = layout()
        await w.find('.utrigger').trigger('click')
        expect(w.find('.udrop').exists()).toBe(true)
        expect(w.find('.uhead-name').text()).toBe('Amr Badr')
        expect(w.find('.uhead-mail').text()).toBe('amr@delta.test')
        expect(w.find('.uitem').text()).toBe('Sign out')

        await w.find('.utrigger').trigger('click')
        expect(w.find('.udrop').exists()).toBe(false)
    })

    test('clicking anywhere else closes the menu', async () => {
        const w = layout()
        await w.find('.utrigger').trigger('click')
        expect(w.find('.udrop').exists()).toBe(true)
        document.body.click()
        await nextTick()
        expect(w.find('.udrop').exists()).toBe(false)
    })

    test('clicking inside the menu does not close it', async () => {
        const w = layout()
        await w.find('.utrigger').trigger('click')
        await w.find('.uhead').trigger('click')
        expect(w.find('.udrop').exists()).toBe(true)
    })

    test('Escape closes the menu', async () => {
        const w = layout()
        await w.find('.utrigger').trigger('click')
        await w.find('.utrigger').trigger('keydown', { key: 'Escape' })
        expect(w.find('.udrop').exists()).toBe(false)
    })

    test('Sign out logs the user out and closes the menu', async () => {
        const w = layout()
        await w.find('.utrigger').trigger('click')
        await w.find('.uitem').trigger('click')
        expect(inertiaMock.router.post).toHaveBeenCalledWith('/logout')
        expect(w.find('.udrop').exists()).toBe(false)
    })

    test('the menu says "Sign out" in Arabic when the page is Arabic', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const w = layout()
        await w.find('.utrigger').trigger('click')
        expect(w.find('.uitem').text()).toBe('تسجيل الخروج')
    })

    test('the old plain Sign out button is gone from the bar', () => {
        const w = layout()
        expect(w.findAll('.topr > button.btn-line')).toHaveLength(0)
    })

    test('leaving the page stops listening to clicks', () => {
        const spy = vi.spyOn(document, 'removeEventListener')
        layout().unmount()
        expect(spy).toHaveBeenCalledWith('click', expect.any(Function))
    })
})

// ══════════════════════════════════════════════════════════════════
describe('AnalysisLayout — bar, tabs and badge', () => {
    test('shows the page content', () => {
        expect(layout().find('#inside').text()).toBe('Page body')
    })

    test('six tabs link to the overview, the reports, more analysis, the financial studies, the data and the data source; the active one is marked', () => {
        const w = layout({ active: 'settings' })
        const tabs = w.findAll('.tabbar button')
        expect(tabs.map((t) => t.text())).toEqual(['Overview', 'Reports', 'More Analysis', 'Financial Studies', 'Data', 'Data source'])
        expect(tabs.map((t) => t.attributes('data-href'))).toEqual(['/ap.home', '/ap.reports', '/ap.pivot', '/ap.studies', '/ap.data.index', '/ap.settings'])
        ;[0, 1, 2, 3, 4].forEach((i) => expect(tabs[i].classes()).not.toContain('on'))
        expect(tabs[5].classes()).toContain('on')
        expect(layout({ active: 'data' }).findAll('.tabbar button')[4].classes()).toContain('on')
        expect(layout({ active: 'studies' }).findAll('.tabbar button')[3].classes()).toContain('on')
        expect(layout({ active: 'pivot' }).findAll('.tabbar button')[2].classes()).toContain('on')
        expect(layout({ active: 'reports' }).findAll('.tabbar button')[1].classes()).toContain('on')
    })

    test('the overview tab is active by default', () => {
        expect(layout().findAll('.tabbar button')[0].classes()).toContain('on')
    })

    test('the "Products" link appears only when the company has several products', () => {
        expect(layout().find('a.btn-line').exists()).toBe(false)

        const w = layout({ multiple: true, launcherUrl: '/launcher' })
        const link = w.find('a.btn-line')
        expect(link.text()).toBe('Products')
        expect(link.attributes('href')).toBe('/launcher')
    })

    test('the company badge follows the language', async () => {
        const w = layout()
        expect(w.find('.vbadge b').text()).toBe('Delta Cattle')
        useLocale().setLocale('ar')
        await nextTick()
        expect(w.find('.vbadge b').text()).toBe('دلتا للمواشي')
    })

    test('no badge without a company', () => {
        expect(layout({ company: null }).find('.vbadge').exists()).toBe(false)
    })

    test('the brand is translated', async () => {
        const w = layout()
        expect(w.find('.brand').text()).toContain('Cattle Analysis & Planning')
        useLocale().setLocale('ar')
        await nextTick()
        expect(w.find('.brand').text()).toContain('تحليل وتخطيط المواشي')
    })

    test('server messages show as notes', () => {
        setPageProps({ auth: { user }, flash: { success: 'Saved', error: 'Oops' } })
        const w = layout()
        expect(w.find('.note.ok').text()).toBe('Saved')
        expect(w.find('.note.bad').text()).toBe('Oops')
        expect(w.find('.note.bad').attributes('role')).toBe('alert')
    })
})

describe('AnalysisLayout — language and theme buttons', () => {
    test('the language button switches at once and tells the server', async () => {
        const w = layout()
        await buttonByText(w, 'ع').trigger('click')
        expect(inertiaMock.router.post).toHaveBeenCalledWith(
            '/language.toggle', { language: 'ar' }, { preserveScroll: true, preserveState: true },
        )
        expect(buttonByText(w, 'EN')).toBeTruthy()
        expect(document.documentElement.getAttribute('dir')).toBe('rtl')
    })

    test('the theme button flips dark ⇄ light on the page and tells the server', async () => {
        document.documentElement.setAttribute('data-theme', 'dark')
        const w = layout()
        await buttonByText(w, '◐').trigger('click')
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
        expect(inertiaMock.router.post).toHaveBeenLastCalledWith(
            '/theme.toggle', { theme: 'light' }, { preserveScroll: true, preserveState: true },
        )
        await buttonByText(w, '◐').trigger('click')
        expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
        expect(inertiaMock.router.post).toHaveBeenLastCalledWith(
            '/theme.toggle', { theme: 'dark' }, { preserveScroll: true, preserveState: true },
        )
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Home — overview tiles', () => {
    const source = (over = {}) => ({
        data_source: 'excel', erp_start_date: null, effective: 'excel', erp_available: false, ...over,
    })
    const home = (src = {}, props = {}) =>
        openPage(Home, { company, source: source(src), canEdit: true, multiple: false, launcherUrl: '/launcher', ...props })

    const tiles = (w) => w.findAll('.tile')

    test('three tiles: company, source, ERP', () => {
        const w = home()
        expect(tiles(w)).toHaveLength(3)
        expect(tiles(w)[0].text()).toContain('Delta Cattle')
    })

    test('Excel company: Excel upload, ERP "Not subscribed" with its explanation', () => {
        const t = tiles(home())
        expect(t[1].text()).toContain('Excel upload')
        expect(t[1].text()).toContain('Upload your figures as Excel files')
        expect(t[1].classes()).not.toContain('ok')
        expect(t[2].text()).toContain('Not subscribed')
        expect(t[2].text()).toContain('Live ERP data becomes available')
    })

    test('ERP source in force: shows the ERP and the start date, tile marked ok', () => {
        const t = tiles(home({ data_source: 'erp', effective: 'erp', erp_start_date: '2026-03-01', erp_available: true }))
        expect(t[1].text()).toContain('Direct from the ERP')
        expect(t[1].text()).toContain('ERP data from 2026-03-01')
        expect(t[1].classes()).toContain('ok')
        expect(t[2].text()).toContain('Subscribed')
        expect(t[2].text()).not.toContain('Live ERP data becomes available')
    })

    test('ERP chosen but the ERP subscription lapsed: falls back to Excel and says so', () => {
        const t = tiles(home({ data_source: 'erp', effective: 'excel', erp_start_date: '2026-03-01', erp_available: false }))
        expect(t[1].text()).toContain('Excel upload')
        expect(t[1].text()).toContain('ERP subscription is not active — using Excel')
    })

    test('the same tiles in Arabic', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const t = tiles(home())
        expect(t[0].text()).toContain('دلتا للمواشي')
        expect(t[1].text()).toContain('رفع ملف Excel')
        expect(t[2].text()).toContain('غير مشترك')
    })

    test('the settings button leads to the data-source page', () => {
        const hrefs = home().findAll('.pagehead a').map((a) => a.attributes('data-href'))
        expect(hrefs).toEqual(['/ap.settings'])
    })

    test('carries the Overview below the status tiles (it loads its own numbers)', () => {
        expect(home().find('[data-section="overview"]').exists()).toBe(true)
    })

    test('is wrapped in the Analysis layout (tab "Overview" active)', () => {
        expect(home().findAll('.tabbar button')[0].classes()).toContain('on')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Settings — the data source', () => {
    const source = (over = {}) => ({
        data_source: 'excel', erp_start_date: null, effective: 'excel', erp_available: true, ...over,
    })
    const settings = (src = {}, props = {}) =>
        openPage(Settings, { company, source: source(src), canEdit: true, multiple: false, launcherUrl: '/launcher', ...props })

    const radio = (w, value) => w.find(`input[type="radio"][value="${value}"]`)
    const saveButton = (w) => buttonByText(w, 'Save')

    test('starts on the saved choice', () => {
        expect(radio(settings(), 'excel').element.checked).toBe(true)
        expect(radio(settings(), 'erp').element.checked).toBe(false)

        const w = settings({ data_source: 'erp', erp_start_date: '2026-03-01' })
        expect(radio(w, 'erp').element.checked).toBe(true)
        expect(w.find('#erp_start_date').element.value).toBe('2026-03-01')
    })

    test('the start date shows only while ERP is chosen', async () => {
        const w = settings()
        expect(w.find('#erp_start_date').exists()).toBe(false)
        await radio(w, 'erp').setValue(true)
        expect(w.find('#erp_start_date').exists()).toBe(true)
        await radio(w, 'excel').setValue(true)
        expect(w.find('#erp_start_date').exists()).toBe(false)
    })

    test('clicking a card chooses it', async () => {
        const w = settings()
        await w.findAll('.dgrid > .card')[1].trigger('click')
        expect(state(w).form.data_source).toBe('erp')
        await w.findAll('.dgrid > .card')[0].trigger('click')
        expect(state(w).form.data_source).toBe('excel')
    })

    test('without an ERP subscription the ERP choice is locked and badged', async () => {
        const w = settings({ erp_available: false })
        expect(radio(w, 'erp').element.disabled).toBe(true)
        expect(w.text()).toContain('Needs ERP subscription')
        await w.findAll('.dgrid > .card')[1].trigger('click')
        expect(state(w).form.data_source).toBe('excel')
    })

    test('a viewer sees the page read-only: radios disabled, note shown, no Save button', async () => {
        const w = settings({}, { canEdit: false })
        expect(radio(w, 'excel').element.disabled).toBe(true)
        expect(radio(w, 'erp').element.disabled).toBe(true)
        expect(w.find('.note').text()).toContain('You can view this setting but not change it')
        expect(saveButton(w)).toBeUndefined()
        await w.findAll('.dgrid > .card')[1].trigger('click')
        expect(state(w).form.data_source).toBe('excel')
    })

    test('a user who can edit sees no read-only note', () => {
        expect(settings().find('.note').exists()).toBe(false)
    })

    test('Save sends the Excel choice', async () => {
        const w = settings()
        await saveButton(w).trigger('click')
        expect(saved).toHaveLength(1)
        expect(saved[0].method).toBe('put')
        expect(saved[0].url).toBe('/ap.settings.update')
        expect(saved[0].data).toEqual({ data_source: 'excel', erp_start_date: '' })
        expect(saved[0].options).toEqual({ preserveScroll: true })
    })

    test('Save sends the ERP choice with its start date', async () => {
        const w = settings()
        await radio(w, 'erp').setValue(true)
        await w.find('#erp_start_date').setValue('2026-07-01')
        await saveButton(w).trigger('click')
        expect(saved[0].data).toEqual({ data_source: 'erp', erp_start_date: '2026-07-01' })
    })

    test('a server error (e.g. date missing) is shown in a red note', async () => {
        const w = settings()
        state(w).form.setError('erp_start_date', 'Choose the date the ERP data starts from.')
        await nextTick()
        const note = w.find('.note.bad')
        expect(note.text()).toBe('Choose the date the ERP data starts from.')
        expect(note.attributes('role')).toBe('alert')
    })

    test('choosing another source clears an old error', async () => {
        const w = settings()
        state(w).form.setError('data_source', 'Bad value')
        await nextTick()
        await w.findAll('.dgrid > .card')[1].trigger('click')
        expect(w.find('.note.bad').exists()).toBe(false)
    })

    test('the Save button is disabled while saving', async () => {
        const w = settings()
        state(w).form.processing = true
        await nextTick()
        expect(saveButton(w).element.disabled).toBe(true)
    })

    test('promises that nothing is deleted when the source changes', () => {
        expect(settings().find('details').text()).toContain('never deletes anything')
    })

    test('the Arabic page says the same things in Arabic', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const w = settings({ erp_available: false })
        expect(w.text()).toContain('رفع ملف Excel')
        expect(w.text()).toContain('يتطلب اشتراك ERP')
        expect(buttonByText(w, 'حفظ')).toBeTruthy()
    })

    test('is wrapped in the Analysis layout (tab "Data source" active)', () => {
        expect(settings().findAll('.tabbar button')[5].classes()).toContain('on')
    })
})
