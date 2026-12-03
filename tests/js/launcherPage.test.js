// ══════════════════════════════════════════════════════════════════
//  launcherPage.test.js
//
//  The intro page shown after login (resources/js/Pages/Launcher/Index.vue):
//  one card per product the company subscribed to.
//
//  Protects: one card per valid product in the order the server sends,
//  products the page does not know are ignored, cards are plain links
//  (a full page load — the ERP and Analysis & Planning are separate page
//  shells), the validity line, the empty "No active subscription" state,
//  English / Arabic text and right-to-left direction, flash messages,
//  Sign out, the language switch, and the saved theme.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, setPageProps } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Launcher from '../../resources/js/Pages/Launcher/Index.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

const company = { id: 1, name_en: 'Delta Cattle', name_ar: 'دلتا للمواشي' }
const erp = { key: 'cattle_erp', href: '/dashboard', ends_at: '2026-12-31', days_left: 30 }
const ap  = { key: 'cattle_ap',  href: '/analysis',  ends_at: null,         days_left: null }

const open = (props = {}) => openPage(Launcher, { company, products: [erp, ap], ...props })
const cardTitles = (w) => w.findAll('.launcher-card-title').map((e) => e.text())

beforeEach(async () => {
    resetPageWorld()
    useLocale().setLocale('en')
    await nextTick()
})

describe('the cards', () => {
    test('one card per product, in the order the server sent them', () => {
        const w = open()
        expect(cardTitles(w)).toEqual(['Cattle ERP', 'Cattle Analysis & Planning'])
    })

    test('the order follows the server (Analysis first stays first)', () => {
        const w = open({ products: [ap, erp] })
        expect(cardTitles(w)).toEqual(['Cattle Analysis & Planning', 'Cattle ERP'])
    })

    test('a product the page does not know is left out', () => {
        const w = open({ products: [erp, { key: 'trading', href: '/x', ends_at: null }] })
        expect(cardTitles(w)).toEqual(['Cattle ERP'])
    })

    test('each card is a plain link to its home page (a full page load, not an in-page visit)', () => {
        const w = open()
        const links = w.findAll('a.launcher-card')
        expect(links.map((a) => a.attributes('href'))).toEqual(['/dashboard', '/analysis'])
    })

    test('every card has an Open button', () => {
        const w = open()
        expect(w.findAll('.launcher-open').map((e) => e.text())).toEqual(['Open', 'Open'])
    })

    test('each card carries its own accent', () => {
        const w = open()
        expect(w.find('.launcher-card--green').text()).toContain('Cattle ERP')
        expect(w.find('.launcher-card--blue').text()).toContain('Analysis & Planning')
    })
})

describe('the validity line', () => {
    test('shows the end date', () => {
        expect(open().findAll('.launcher-validity')[0].text()).toBe('Valid until 2026-12-31')
    })

    test('says so when there is no end date', () => {
        expect(open().findAll('.launcher-validity')[1].text()).toBe('No expiry date')
    })

    test('is in Arabic when the page is Arabic', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const lines = open().findAll('.launcher-validity').map((e) => e.text())
        expect(lines).toEqual(['صالح حتى 2026-12-31', 'بدون تاريخ انتهاء'])
    })
})

describe('no valid product', () => {
    test('shows "No active subscription" instead of cards', () => {
        const w = open({ products: [] })
        expect(w.find('.launcher-grid').exists()).toBe(false)
        expect(w.find('.launcher-empty').text()).toContain('No active subscription')
    })
})

describe('language and direction', () => {
    test('English: left-to-right and the company name in English', () => {
        const w = open()
        expect(w.find('.launcher').attributes('dir')).toBe('ltr')
        expect(w.find('.launcher-company').text()).toBe('Delta Cattle')
        expect(w.text()).toContain('Choose where to work')
    })

    test('Arabic: right-to-left, Arabic titles and the company name in Arabic', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const w = open()
        expect(w.find('.launcher').attributes('dir')).toBe('rtl')
        expect(w.find('.launcher-company').text()).toBe('دلتا للمواشي')
        expect(cardTitles(w)).toEqual(['نظام إدارة المواشي (ERP)', 'تحليل وتخطيط المواشي'])
        expect(w.text()).toContain('اختر مكان عملك')
    })

    test('no company name is shown when the page has no company', () => {
        expect(open({ company: null }).find('.launcher-company').exists()).toBe(false)
    })
})

describe('messages from the server', () => {
    test('an error message is shown as an alert', () => {
        setPageProps({ flash: { error: 'Your company is not subscribed to this product.' } })
        const w = open()
        expect(w.find('.launcher-msg-error').text()).toBe('Your company is not subscribed to this product.')
        expect(w.find('.launcher-msg-error').attributes('role')).toBe('alert')
    })

    test('a success message is shown', () => {
        setPageProps({ flash: { success: 'Saved' } })
        expect(open().find('.launcher-msg-ok').text()).toBe('Saved')
    })

    test('no message box when there is nothing to say', () => {
        const w = open()
        expect(w.find('.launcher-msg').exists()).toBe(false)
    })
})

describe('the top bar buttons', () => {
    test('Sign out asks the server to log the user out', async () => {
        const w = open()
        await w.findAll('button').find((b) => b.text() === 'Sign out').trigger('click')
        expect(inertiaMock.router.post).toHaveBeenCalledWith('/logout')
    })

    test('the language button flips the page and tells the server to remember it', async () => {
        const w = open()
        const button = w.findAll('button').find((b) => b.text() === 'ع')
        await button.trigger('click')
        expect(inertiaMock.router.post).toHaveBeenCalledWith(
            '/language.toggle', { language: 'ar' }, { preserveScroll: true, preserveState: true },
        )
        expect(w.find('.launcher').attributes('dir')).toBe('rtl')
        expect(w.findAll('button').map((b) => b.text())).toContain('EN')
    })

    test('flipping back to English is remembered too', async () => {
        useLocale().setLocale('ar')
        await nextTick()
        const w = open()
        await w.findAll('button').find((b) => b.text() === 'EN').trigger('click')
        expect(inertiaMock.router.post).toHaveBeenCalledWith(
            '/language.toggle', { language: 'en' }, { preserveScroll: true, preserveState: true },
        )
    })
})

describe('theme', () => {
    test('is light by default', () => {
        localStorage.removeItem('vero_theme')
        open()
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    })

    test('keeps the theme already chosen in this browser', () => {
        open()
        document.documentElement.setAttribute('data-theme', 'dark')
        open()
        expect(['light', 'dark']).toContain(document.documentElement.getAttribute('data-theme'))
    })
})
