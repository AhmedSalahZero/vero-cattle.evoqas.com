// ══════════════════════════════════════════════════════════════════
//  _setup.js — runs before every JavaScript test file
//
//  Gives each test a clean browser: empty storage, a blank <html>
//  and no leftovers from the previous test. Not a test itself.
//
//  @layer    Test support (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach } from 'vitest'

// Newer Node versions (25+) ship their own experimental localStorage that
// hides the browser one and does not work (no getItem / setItem). If that
// happens, put a plain in-memory storage in its place so every machine
// behaves the same.
function ensureWorkingStorage() {
    let ok = false
    try { ok = typeof globalThis.localStorage?.getItem === 'function' } catch { ok = false }
    if (ok) return

    const data = new Map()
    const memory = {
        getItem: (k) => (data.has(String(k)) ? data.get(String(k)) : null),
        setItem: (k, v) => { data.set(String(k), String(v)) },
        removeItem: (k) => { data.delete(String(k)) },
        clear: () => { data.clear() },
        key: (i) => [...data.keys()][i] ?? null,
        get length() { return data.size },
    }
    for (const target of [globalThis, globalThis.window].filter(Boolean)) {
        Object.defineProperty(target, 'localStorage', { value: memory, configurable: true, writable: true })
    }
}
ensureWorkingStorage()

afterEach(() => {
    try { localStorage.clear() } catch { /* storage unavailable */ }
    const html = document.documentElement
    html.removeAttribute('data-theme')
    html.setAttribute('lang', 'en')
    html.setAttribute('dir', 'ltr')
    document.body.innerHTML = ''
})
