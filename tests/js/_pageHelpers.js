// ══════════════════════════════════════════════════════════════════
//  _pageHelpers.js
//
//  Stand-ins that let a test open a whole page without a server:
//    - inertiaMock : replaces @inertiajs/vue3 (Link, Head, router,
//                    usePage, useForm). useForm keeps the typed values
//                    like the real one and RECORDS every save (post /
//                    put / patch) in `saved`, so a test can check
//                    exactly what would be sent to the server.
//    - pageProps   : the page's shared data (auth user, flash …) —
//                    a test sets it before opening the page.
//    - route       : a simple stand-in for the route() helper.
//    - openPage    : mounts a page with route() available.
//    - state       : the page's own variables and functions.
//
//  Used like this in a test file:
//      vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
//
//  Not a test itself.
//
//  @layer    Test support (frontend)
// ══════════════════════════════════════════════════════════════════

import { reactive } from 'vue'
import { vi } from 'vitest'
import { mount } from '@vue/test-utils'

/** Every save made through useForm(): { method, url, data, options } */
export const saved = []

/** Shared page data, like Inertia's page.props. Replace the contents in a test. */
export const pageProps = reactive({})

export function setPageProps(props = {}) {
    for (const key of Object.keys(pageProps)) delete pageProps[key]
    Object.assign(pageProps, props)
}

export const route = (name, params) => {
    if (params === undefined) return `/${name}`
    if (typeof params !== 'object') return `/${name}/${params}`
    if (Array.isArray(params)) return `/${name}/${params.join('/')}`
    const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== undefined))
    return `/${name}?${new URLSearchParams(clean)}`
}

export const inertiaMock = {
    Head: { props: ['title'], render: () => null },
    Link: {
        props: ['href', 'as'],
        template: '<component :is="as || \'a\'" :href="as === \'button\' ? undefined : href" :data-href="href"><slot /></component>',
    },
    router: {
        get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn(),
        reload: vi.fn(), visit: vi.fn(), on: vi.fn(() => () => {}),
    },
    usePage: () => ({ props: pageProps }),
    useForm: (data) => {
        const initial = JSON.parse(JSON.stringify(data))
        let transformer = (d) => d
        const send = (method) => (url, options) => {
            const plain = JSON.parse(JSON.stringify(form))
            for (const k of ['errors', 'processing']) delete plain[k]
            saved.push({ method, url, data: transformer(plain), options })
        }
        const form = reactive({
            ...data, errors: {}, processing: false,
            post: send('post'), put: send('put'), patch: send('patch'), delete: send('delete'),
            transform: (fn) => { transformer = fn; return form },
            reset: (...f) => { (f.length ? f : Object.keys(initial)).forEach((k) => { form[k] = initial[k] }) },
            clearErrors: (...f) => { if (f.length) f.forEach((k) => delete form.errors[k]); else form.errors = {} },
            setError: (k, v) => { form.errors[k] = v },
            data: () => {
                const plain = JSON.parse(JSON.stringify(form))
                for (const k of ['errors', 'processing']) delete plain[k]
                return plain
            },
        })
        return form
    },
}

/** Mounts a page / layout with route() available and heavy parts left out. */
export function openPage(component, props = {}, options = {}) {
    globalThis.route = route
    return mount(component, {
        props,
        ...options,
        global: {
            mocks: { route, $page: { props: pageProps } },
            ...(options.global ?? {}),
        },
    })
}

/** The page's own variables and functions (what its template can see). */
export const state = (wrapper) => wrapper.vm.$.setupState

/** Clears everything a previous test left behind. */
export function resetPageWorld() {
    saved.length = 0
    setPageProps({})
    Object.values(inertiaMock.router).forEach((f) => f.mockClear?.())
}
