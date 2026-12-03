// ══════════════════════════════════════════════════════════════════
//  vuePages.test.js
//
//  Safety net across ALL Vue files (pages, components, layouts).
//
//  A syntax slip in any one of the ~100 files only shows up when somebody
//  opens that exact screen. These tests compile every file the way the
//  build does and read the files' own imports, so a broken file or a
//  moved / renamed import is caught here instead of on screen.
//
//   1. Every .vue file parses, its script compiles and its template
//      compiles — with zero errors.
//   2. Every relative ('./x') and '@/…' import in resources/js points at a
//      file that exists.
//   3. Every page a controller asks Inertia to show exists in
//      resources/js/Pages, so no screen answers "page not found".
//   4. The two page shells stay separate: Analysis & Planning pages live in
//      Pages/Analysis and use AnalysisLayout only; the Analysis controller
//      only shows pages from that folder.
//   5. Project rules that must never come back (no string templates, no
//      hidden inputs holding a v-model, no text-left) — with the few known
//      old exceptions listed, so a NEW slip fails.
//   6. Both entry points are registered in vite.config.js.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { describe, expect, test } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import { compileScript, compileTemplate, parse } from '@vue/compiler-sfc'
import { JS_DIR, ROOT, read, rel, walk } from './_helpers.js'

const vueFiles = walk(JS_DIR, '.vue')
const jsFiles  = walk(JS_DIR, '.js')
const allFiles = [...vueFiles, ...jsFiles]

describe('the file inventory', () => {
    test('the scan finds the whole application (guard against checking nothing)', () => {
        expect(vueFiles.length).toBeGreaterThan(100)
        expect(jsFiles.length).toBeGreaterThan(5)
    })
})

describe('every Vue file compiles', () => {
    test('no syntax or template errors anywhere', () => {
        const problems = []

        for (const file of vueFiles) {
            const { descriptor, errors } = parse(read(file), { filename: file })

            if (errors.length) {
                problems.push(`${rel(file)}: ${errors.map((e) => e.message).join('; ')}`)
                continue
            }

            try {
                let bindings
                if (descriptor.script || descriptor.scriptSetup) {
                    const compiled = compileScript(descriptor, { id: rel(file) })
                    bindings = compiled.bindings
                }
                if (descriptor.template) {
                    const out = compileTemplate({
                        source: descriptor.template.content,
                        filename: file,
                        id: rel(file),
                        compilerOptions: { bindingMetadata: bindings },
                    })
                    if (out.errors.length) {
                        problems.push(`${rel(file)}: ${out.errors.map((e) => (e.message ?? e)).join('; ')}`)
                    }
                }
            } catch (e) {
                problems.push(`${rel(file)}: ${e.message}`)
            }
        }

        expect(problems).toEqual([])
    })
})

describe('every import points at a real file', () => {
    // 'from "./x"' and 'import("./x")' — only local paths; packages are not checked here.
    const IMPORT = /(?:from|import\()\s*['"]((?:\.{1,2}\/|@\/)[^'"]+)['"]/g

    function resolves(fromFile, target) {
        const base = target.startsWith('@/')
            ? path.join(JS_DIR, target.slice(2))
            : path.resolve(path.dirname(fromFile), target)
        const tries = [base, `${base}.js`, `${base}.vue`, `${base}.json`, path.join(base, 'index.js')]
        return tries.some((p) => fs.existsSync(p) && fs.statSync(p).isFile())
    }

    test('no relative or @/ import is broken', () => {
        const problems = []
        for (const file of allFiles) {
            const source = read(file)
            for (const match of source.matchAll(IMPORT)) {
                // skip the lines that only mention an import inside a comment
                const lineStart = source.lastIndexOf('\n', match.index) + 1
                const line = source.slice(lineStart, source.indexOf('\n', match.index))
                if (/^\s*(\/\/|\*|<!--)/.test(line)) continue
                if (!resolves(file, match[1])) problems.push(`${rel(file)} imports ${match[1]} — not found`)
            }
        }
        expect(problems).toEqual([])
    })
})

describe('every page a controller shows exists', () => {
    const controllerDir = path.join(ROOT, 'app')
    const phpFiles = walk(controllerDir, '.php')
    const RENDER = /Inertia::render\(\s*'([^']+)'/g

    const rendered = new Map()   // page name → first file that shows it
    for (const file of phpFiles) {
        for (const m of read(file).matchAll(RENDER)) {
            if (!rendered.has(m[1])) rendered.set(m[1], rel(file))
        }
    }

    test('the scan finds the controllers (guard against checking nothing)', () => {
        expect(rendered.size).toBeGreaterThan(80)
    })

    // Pages a controller can show but that were never built. Dormant today: no screen links to them
    // (Slaughter's 'show' route is only used as the address for saving and deleting).
    // Remove an entry the day its page is built.
    const DORMANT = {
        'Accounting/Accounts/CreateEdit': ["route('accounts.create'", "route('accounts.edit'"],
        'Companies/Show':                 ["route('companies.show'"],
        'Slaughter/Show':                 ["href=\"route('slaughter.show'", ":href=\"route('slaughter.show'"],
    }

    const pageFile = (name) => path.join(JS_DIR, 'Pages', `${name}.vue`)

    test('each rendered page has its .vue file (apart from the known dormant ones)', () => {
        const missing = [...rendered]
            .filter(([name]) => !fs.existsSync(pageFile(name)))
            .filter(([name]) => !(name in DORMANT))
        expect(missing.map(([name, from]) => `${name} (shown by ${from})`)).toEqual([])
    })

    test('the dormant list only holds pages that are still missing', () => {
        for (const name of Object.keys(DORMANT)) {
            expect(fs.existsSync(pageFile(name)), `${name} now exists — remove it from DORMANT`).toBe(false)
        }
    })

    test('no screen links to a page that was never built', () => {
        const sources = vueFiles.map((f) => [rel(f), read(f)])
        const problems = []
        for (const [name, needles] of Object.entries(DORMANT)) {
            for (const [file, text] of sources) {
                for (const needle of needles) {
                    if (text.includes(needle)) problems.push(`${file} links to ${name} (${needle})`)
                }
            }
        }
        expect(problems).toEqual([])
    })
})

describe('the two page shells stay separate', () => {
    const analysisPages = vueFiles.filter((f) => rel(f).startsWith('resources/js/Pages/Analysis/'))

    test('Analysis & Planning has its pages', () => {
        expect(analysisPages.map(rel).sort()).toEqual(expect.arrayContaining([
            'resources/js/Pages/Analysis/Home.vue',
            'resources/js/Pages/Analysis/Settings.vue',
        ]))
    })

    test('its pages use the Analysis layout and never the ERP layout', () => {
        // parts that sit inside a page (the plan's Fields/ and Steps/ folders, the plan toolbar) have no layout of their own
        const isPart = (f) => /\/Studies\/(Fields|Steps)\//.test(rel(f)) || /\/Studies\/(PlanToolbar|FinToolbar)\.vue$/.test(rel(f))
        // the one public page (a study opened through a share link, F8) has NO layout on purpose: the layout holds the signed-in user's menu
        const isPublic = (f) => /\/Studies\/Shared\.vue$/.test(rel(f))
        for (const file of analysisPages) {
            const source = read(file)
            if (!isPart(file) && !isPublic(file)) expect(source, rel(file)).toContain("@/Layouts/AnalysisLayout.vue")
            expect(source, rel(file)).not.toContain('AuthenticatedLayout')
        }
    })

    test('the public share page shows nothing of the signed-in world', () => {
        const source = read(analysisPages.find((f) => /\/Studies\/Shared\.vue$/.test(rel(f))))
        expect(source).not.toContain('AnalysisLayout')
        expect(source).not.toMatch(/auth\.user|usePage\(|selected_company/)
        expect(source).not.toMatch(/route\(['"]ap\./)   // it never reaches a signed-in address
    })

    test('the Analysis controller only shows pages from the Analysis folder', () => {
        const source = read(path.join(ROOT, 'app/Http/Controllers/AnalysisController.php'))
        const names = [...source.matchAll(/Inertia::render\(\s*'([^']+)'/g)].map((m) => m[1])
        expect(names.length).toBeGreaterThan(0)
        for (const name of names) expect(name.startsWith('Analysis/')).toBe(true)
    })

    test('the Analysis script loads only the Analysis folder (the ERP script is not mixed in)', () => {
        const source = read(path.join(JS_DIR, 'analysis.js'))
        expect(source).toContain("import.meta.glob('./Pages/Analysis/**/*.vue')")
        expect(source).not.toContain("css/app.css")
    })

    test('the Analysis look is the V8 stylesheet, loaded by its own page shell only', () => {
        const shell = read(path.join(ROOT, 'resources/views/analysis.blade.php'))
        expect(shell).toContain('financial-studio.css')
        expect(shell).toContain('analysis.js')
        expect(shell).not.toContain('resources/css/app.css')

        const erpShell = read(path.join(ROOT, 'resources/views/app.blade.php'))
        expect(erpShell).not.toContain('financial-studio.css')
    })

    test('the V8 stylesheet is in place with the classes the Analysis pages rely on', () => {
        const css = read(path.join(ROOT, 'resources/css/financial-studio.css'))
        expect(css.length).toBeGreaterThan(150000)
        for (const cls of ['.top', '.tabbar', '.vbadge', '.btn-line', '.tile', '.pagehead']) {
            expect(css, cls).toContain(cls)
        }
    })
})

describe('project rules that must not come back', () => {
    const template = (file) => (parse(read(file), { filename: file }).descriptor.template?.content ?? '')
        .replace(/<!--[\s\S]*?-->/g, '')   // ignore comments

    // Known old exceptions (written down so a NEW slip fails). Remove an entry when the file is fixed.
    const HIDDEN_INPUT_EXCEPTIONS = ['resources/js/Pages/Procurement/CreateEdit.vue']
    const TEXT_LEFT_EXCEPTIONS    = ['resources/js/Components/TagInput.vue']

    test('no component uses an old-style string template (the build has no runtime compiler)', () => {
        const offenders = allFiles.filter((f) => /template\s*:\s*['"`]/.test(read(f)) && !rel(f).includes('Welcome'))
        expect(offenders.map(rel)).toEqual([])
    })

    test('no new <input type="hidden"> holds a v-model (Vue does not keep it in step)', () => {
        const offenders = vueFiles
            .filter((f) => /<input[^>]*type="hidden"[^>]*v-model/.test(template(f)))
            .map(rel)
            .filter((f) => !HIDDEN_INPUT_EXCEPTIONS.includes(f))
        expect(offenders).toEqual([])
    })

    test('no new page uses text-left (use text-start so Arabic pages align correctly)', () => {
        const offenders = vueFiles
            .filter((f) => /class="[^"]*\btext-left\b/.test(template(f)))
            .map(rel)
            .filter((f) => !TEXT_LEFT_EXCEPTIONS.includes(f))
        expect(offenders).toEqual([])
    })

    test('the exception lists only hold files that really still break the rule', () => {
        for (const f of HIDDEN_INPUT_EXCEPTIONS) {
            expect(/<input[^>]*type="hidden"[^>]*v-model/.test(template(path.join(ROOT, f))), f).toBe(true)
        }
        for (const f of TEXT_LEFT_EXCEPTIONS) {
            expect(/class="[^"]*\btext-left\b/.test(template(path.join(ROOT, f))), f).toBe(true)
        }
    })
})

describe('the build entry points', () => {
    test('vite.config.js builds both the ERP and the Analysis & Planning entry points', () => {
        const config = read(path.join(ROOT, 'vite.config.js'))
        for (const entry of [
            'resources/css/app.css', 'resources/js/app.js',
            'resources/css/financial-studio.css', 'resources/js/analysis.js',
        ]) {
            expect(config, entry).toContain(entry)
        }
    })
})
