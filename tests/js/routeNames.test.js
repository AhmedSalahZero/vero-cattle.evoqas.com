// ══════════════════════════════════════════════════════════════════
//  routeNames.test.js
//
//  Every page and script calls route('some.name') to find a web address.
//  A name that does not exist on the server only fails when somebody
//  clicks that exact button ("Route not defined"). This test asks Laravel
//  for its real list of route names (php artisan route:list) and checks
//  every route('…') in resources/js against it.
//
//  Needs `php` on the command line (the same one you use for artisan).
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { describe, expect, test } from 'vitest'
import { execFileSync } from 'node:child_process'
import { ROOT, JS_DIR, read, rel, walk } from './_helpers.js'

// Names used only by old leftover files that nothing mounts today
// (TagInput.vue, SubscriptionAlert.vue and the subscription store). Remove an entry when its file is
// deleted or its route is built.
const UNUSED_LEFTOVERS = ['company.tags.search', 'company.tags.store', 'subscription.status']

function serverRouteNames() {
    const output = execFileSync('php', ['artisan', 'route:list', '--json'], {
        cwd: ROOT, encoding: 'utf8', timeout: 60000, maxBuffer: 20 * 1024 * 1024,
        // On Windows, `php` may be a small launcher script (Laravel Herd) — it must be started through the shell.
        shell: process.platform === 'win32',
    })
    // PHP may print warnings (e.g. a version notice) before the JSON — take the JSON line only.
    const line = output.split(/\r?\n/).reverse().find((l) => l.startsWith('[{') || l.startsWith('[]'))
    if (!line) throw new Error('php artisan route:list gave no JSON:\n' + output.slice(0, 500))
    return new Set(JSON.parse(line).map((r) => r.name).filter(Boolean))
}

describe('route names used by the pages', () => {
    const files = [...walk(JS_DIR, '.vue'), ...walk(JS_DIR, '.js')].filter((f) => !f.endsWith('ziggy.js'))

    const used = new Map()   // name → files using it
    for (const file of files) {
        for (const m of read(file).matchAll(/route\(\s*'([a-z0-9_.\-]+)'/g)) {
            if (!used.has(m[1])) used.set(m[1], new Set())
            used.get(m[1]).add(rel(file))
        }
    }

    test('the scan finds the route names (guard against checking nothing)', () => {
        expect(used.size).toBeGreaterThan(200)
    })

    test('every route name used by a page exists on the server', { timeout: 90000 }, () => {
        const server = serverRouteNames()
        expect(server.size).toBeGreaterThan(200)

        const missing = [...used]
            .filter(([name]) => !server.has(name))
            .filter(([name]) => !UNUSED_LEFTOVERS.includes(name))
            .map(([name, from]) => `${name} (used in ${[...from].join(', ')})`)

        expect(missing).toEqual([])
    })

    test('the leftover list only holds names that are still missing', { timeout: 90000 }, () => {
        const server = serverRouteNames()
        for (const name of UNUSED_LEFTOVERS) {
            expect(server.has(name), `${name} now exists — remove it from UNUSED_LEFTOVERS`).toBe(false)
        }
    })
})
