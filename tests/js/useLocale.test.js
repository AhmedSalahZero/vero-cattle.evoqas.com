// ══════════════════════════════════════════════════════════════════
//  useLocale.test.js
//
//  Tests for resources/js/Composables/useLocale.js — the one shared
//  language switch of the whole application (English ⇄ Arabic).
//
//  Protects: which language the app starts in (saved choice first, then
//  the user's account, then English), the toggle, the <html lang dir>
//  attributes that make Arabic pages right-to-left, the bilingual field
//  picker n(row, 'name'), the inline picker t({en, ar}), and the local
//  calendar date (never the UTC date — Cairo is ahead of UTC).
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'

// This file reloads useLocale many times, so it keeps its page data in one plain global that
// survives the reloads (the shared helper's copy would be re-created each time).
vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ props: globalThis.__testPageProps ?? {} }) }))

/** The locale is a single shared value created when the file loads, so every test loads a fresh copy. */
async function freshLocale(pageProps = {}) {
    vi.resetModules()
    globalThis.__testPageProps = pageProps
    return await import('../../resources/js/Composables/useLocale.js')
}

describe('which language the app starts in', () => {
    test('English when nothing is known', async () => {
        const { useLocale } = await freshLocale()
        expect(useLocale().locale.value).toBe('en')
    })

    test('the language saved on the user account, when the browser has no choice yet', async () => {
        const { useLocale } = await freshLocale({ auth: { user: { language: 'ar' } } })
        expect(useLocale().locale.value).toBe('ar')
    })

    test('the choice saved in the browser wins over the account', async () => {
        localStorage.setItem('vero_locale', 'en')
        const { useLocale } = await freshLocale({ auth: { user: { language: 'ar' } } })
        expect(useLocale().locale.value).toBe('en')
    })

    test('a saved value that is not a language is ignored', async () => {
        localStorage.setItem('vero_locale', 'fr')
        const { useLocale } = await freshLocale()
        expect(useLocale().locale.value).toBe('en')
    })

    test('the page direction is set on <html> as soon as the app loads', async () => {
        localStorage.setItem('vero_locale', 'ar')
        await freshLocale()
        expect(document.documentElement.getAttribute('dir')).toBe('rtl')
        expect(document.documentElement.getAttribute('lang')).toBe('ar')
    })
})

describe('switching language', () => {
    test('toggle flips English ⇄ Arabic and isRtl follows', async () => {
        const { useLocale } = await freshLocale()
        const l = useLocale()
        expect(l.isRtl.value).toBe(false)
        l.toggle()
        expect(l.locale.value).toBe('ar')
        expect(l.isRtl.value).toBe(true)
        l.toggle()
        expect(l.locale.value).toBe('en')
        expect(l.isRtl.value).toBe(false)
    })

    test('setLocale accepts en / ar and refuses anything else', async () => {
        const { useLocale } = await freshLocale()
        const l = useLocale()
        l.setLocale('ar')
        expect(l.locale.value).toBe('ar')
        l.setLocale('de')
        expect(l.locale.value).toBe('ar')
    })

    test('the choice is remembered in the browser and <html> turns right-to-left', async () => {
        const { useLocale } = await freshLocale()
        useLocale().setLocale('ar')
        await nextTick()
        expect(localStorage.getItem('vero_locale')).toBe('ar')
        expect(document.documentElement.getAttribute('dir')).toBe('rtl')

        useLocale().setLocale('en')
        await nextTick()
        expect(localStorage.getItem('vero_locale')).toBe('en')
        expect(document.documentElement.getAttribute('dir')).toBe('ltr')
    })

    test('every caller shares the same language (one switch changes all)', async () => {
        const { useLocale } = await freshLocale()
        const a = useLocale()
        const b = useLocale()
        a.toggle()
        expect(b.locale.value).toBe('ar')
    })
})

describe('n(row, field) — picks the name in the active language', () => {
    const farm = { name_en: 'North Farm', name_ar: 'مزرعة الشمال', address_en: 'Cairo', address_ar: null }

    test('English shows the English field, Arabic the Arabic one', async () => {
        const { useLocale } = await freshLocale()
        const l = useLocale()
        expect(l.n(farm)).toBe('North Farm')
        l.setLocale('ar')
        expect(l.n(farm)).toBe('مزرعة الشمال')
    })

    test('another field name can be asked for', async () => {
        const { useLocale } = await freshLocale()
        expect(useLocale().n(farm, 'address')).toBe('Cairo')
    })

    test('when only the other language is filled in, that one is shown (never blank)', async () => {
        const { useLocale } = await freshLocale()
        const l = useLocale()
        l.setLocale('ar')
        expect(l.n(farm, 'address')).toBe('Cairo')
        expect(l.n({ name_en: null, name_ar: 'فقط عربي' })).toBe('فقط عربي')
    })

    test('a missing row or empty fields show a dash', async () => {
        const { useLocale } = await freshLocale()
        const l = useLocale()
        expect(l.n(null)).toBe('—')
        expect(l.n({ name_en: '', name_ar: '' })).toBe('—')
    })
})

describe('t({ en, ar }) — inline picker', () => {
    test('picks by language and falls back to the other one, then to the default', async () => {
        const { useLocale } = await freshLocale()
        const l = useLocale()
        expect(l.t({ en: 'Open', ar: 'فتح' })).toBe('Open')
        expect(l.t({ ar: 'فتح' })).toBe('فتح')
        l.setLocale('ar')
        expect(l.t({ en: 'Open', ar: 'فتح' })).toBe('فتح')
        expect(l.t({ en: 'Open' })).toBe('Open')
        expect(l.t({}, 'fallback')).toBe('fallback')
        expect(l.t(null, 'fallback')).toBe('fallback')
        expect(l.t('plain text', 'fallback')).toBe('fallback')
    })
})

describe('localToday()', () => {
    test('is the device\'s own calendar date, not the UTC date', async () => {
        const { localToday } = await freshLocale()
        // 01:30 in the morning on 15 June, local time — UTC would still say 14 June in Cairo.
        vi.useFakeTimers()
        vi.setSystemTime(new Date(2025, 5, 15, 1, 30, 0))
        expect(localToday()).toBe('2025-06-15')
        vi.useRealTimers()
    })

    test('months and days are zero-padded', async () => {
        const { localToday } = await freshLocale()
        vi.useFakeTimers()
        vi.setSystemTime(new Date(2025, 0, 5, 12, 0, 0))
        expect(localToday()).toBe('2025-01-05')
        vi.useRealTimers()
    })

    test('useLocale().today carries the same date', async () => {
        const { useLocale, localToday } = await freshLocale()
        expect(useLocale().today).toBe(localToday())
    })
})
