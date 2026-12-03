/**
 * analysis.js — script of the Cattle Analysis & Planning page shell
 * ─────────────────────────────────────────────────────────────────
 * Separate from app.js on purpose: Analysis & Planning has its own look
 * (financial-studio.css) and must not load the ERP stylesheet.
 * Only the pages inside Pages/Analysis are available here.
 */
import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import { ZiggyVue } from 'ziggy-js'
import './bootstrap'

createInertiaApp({
    title: (title) => (title ? `${title} — Financial Studio` : 'Financial Studio'),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/Analysis/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el)
    },
    progress: {
        color: '#2158D6',
    },
})
