import { ref, computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'

/**
 * useTheme — light is the default; the choice is kept in this browser and saved on the account.
 * Applies <html data-theme="light|dark">. One shared value for the whole app.
 */
const theme = ref('light')
let started = false

function apply(v) {
    theme.value = v === 'dark' ? 'dark' : 'light'
    document.documentElement.setAttribute('data-theme', theme.value)
    try { localStorage.setItem('vero_theme', theme.value) } catch (e) { /* storage unavailable */ }
}

export function useTheme() {
    const page = usePage()
    if (!started) {
        started = true
        let saved = null
        try { saved = localStorage.getItem('vero_theme') } catch (e) { /* ignore */ }
        apply(saved || page.props?.auth?.user?.theme || 'light')
    } else if (document.documentElement.getAttribute('data-theme') !== theme.value) {
        document.documentElement.setAttribute('data-theme', theme.value)
    }
    const isDark = computed(() => theme.value === 'dark')
    const toggleTheme = () => {
        const next = isDark.value ? 'light' : 'dark'
        apply(next)
        router.post(route('theme.toggle'), { theme: next }, { preserveState: true, preserveScroll: true, only: [] })
    }
    return { theme, isDark, toggleTheme }
}
