// useVarDoc.js — loads the variance document of one study (the Variance page), keeps the live figures and saves as the user types
// 📌 Calculations stay on the server: after each change the page asks for the live figures (calc) and shows them.
// The document keeps only what was typed: actual figures (a2), notes, the month in view, which rows are open.
import { computed, ref } from 'vue'
import axios from 'axios'
import { openDoc, calcDoc, isShared, downloadFile } from './studyApi.js'
import { router } from '@inertiajs/vue3'

const CALC_MS = 250
const SAVE_MS = 700

/** PHP writes an empty map as [] — the page needs {} so keys can be added. */
function normalizeVar(v) {
    if (!v || typeof v !== 'object') return v
    const map = (x) => (x && typeof x === 'object' && !Array.isArray(x) ? x : {})
    v.over = map(v.over)
    v.notes = map(v.notes)
    v.a2 = map(v.a2)
    v.open = map(v.open)
    v.ln = map(v.ln)
    v.nl = map(v.nl)
    for (const k of Object.keys(v.over)) v.over[k] = map(v.over[k])
    for (const k of Object.keys(v.a2)) v.a2[k] = map(v.a2[k])
    return v
}

/** The key of one typed figure: the JSON of its path, exactly as the server reads it. */
export const a2key = (path) => JSON.stringify(path)

export function useVarDoc(studyId, canEdit) {
    const doc = ref(null)
    const ms = ref([])
    const an = ref(null)
    const is = ref(null)
    const act = ref(null)
    const parts = ref([])
    const version = ref(0)
    const hasData = ref(false)
    const loading = ref(false)
    const error = ref('')
    const conflict = ref(false)
    const dirty = ref(false)
    const saving = ref(false)

    let calcTimer = null
    let saveTimer = null
    let calcSeq = 0
    let again = false

    const status = computed(() => {
        if (!canEdit) return 'view'
        if (conflict.value) return 'conflict'
        if (saving.value) return 'saving'
        if (dirty.value) return 'unsaved'
        return 'saved'
    })

    function take(calc) {
        if (!calc) return
        if (calc.ms) ms.value = calc.ms
        if (calc.an !== undefined) an.value = calc.an
        if (calc.is !== undefined) is.value = calc.is
        if (calc.act !== undefined) act.value = calc.act
    }

    async function load() {
        loading.value = true
        error.value = ''
        try {
            const { data } = await openDoc(studyId, 'var')
            doc.value = normalizeVar(data.var)
            version.value = data.version ?? 0
            hasData.value = !!data.hasData
            dirty.value = false
            conflict.value = false
            take(data.calc)
            if (parts.value.length) runCalc()
        } catch (e) {
            error.value = e?.response?.data?.message || 'The variance figures could not be loaded.'
        } finally {
            loading.value = false
        }
    }

    async function runCalc() {
        if (!doc.value) return
        const my = ++calcSeq
        try {
            const body = { var: doc.value }
            if (parts.value.length) body.parts = parts.value
            const { data } = await calcDoc(studyId, 'var', body)
            if (my === calcSeq) take(data)
        } catch (e) { /* the last good figures stay on the screen */ }
    }

    /** Which figures the open page needs: ['is'], ['act'] or ['an'] */
    function setParts(p) {
        const next = [...p].sort()
        if (JSON.stringify(next) === JSON.stringify(parts.value)) return
        parts.value = next
        if (!next.includes('an')) an.value = null
        if (!next.includes('is')) is.value = null
        if (!next.includes('act')) act.value = null
        if (doc.value && next.length) runCalc()
    }

    async function save() {
        clearTimeout(saveTimer)
        if (!canEdit || !doc.value || conflict.value) return
        if (saving.value) { again = true; return }
        saving.value = true
        try {
            const { data } = await axios.put(route('ap.studies.doc.save', [studyId, 'var']), { payload: doc.value, version: version.value })
            version.value = data.version
            dirty.value = again
        } catch (e) {
            if (e?.response?.status === 409) { conflict.value = true; version.value = e.response.data?.version ?? version.value }
            else error.value = e?.response?.data?.message || 'The variance figures could not be saved.'
        } finally {
            saving.value = false
            if (again && !conflict.value) { again = false; save() } else again = false
        }
    }

    function touch() {
        if (!canEdit) return
        dirty.value = true
        clearTimeout(calcTimer); calcTimer = setTimeout(runCalc, CALC_MS)
        clearTimeout(saveTimer); saveTimer = setTimeout(save, SAVE_MS)
    }

    // ── typed actual figures ──────────────────────────────────────
    /** The figure typed for a path and month, or null. */
    function a2val(path, ym) {
        const v = doc.value?.a2?.[a2key(path)]?.[ym]
        return v === undefined || v === null || v === '' ? null : v
    }
    /** Type (or clear, with null) one actual figure. Typed figures are no longer sample figures. */
    function a2set(path, ym, v) {
        if (!doc.value) return
        const a = doc.value.a2
        const k = a2key(path)
        if (v === null || v === undefined || v === '') {
            if (a[k]) { delete a[k][ym]; if (!Object.keys(a[k]).length) delete a[k] }
        } else {
            (a[k] = a[k] || {})[ym] = v
        }
        doc.value.sample = false
        touch()
    }
    /** Copy what the Data tab holds (the grey hints) into the typed figures of the month in view; returns how many figures were copied. */
    function fillFromData() {
        if (!doc.value || !act.value) return 0
        const ym = act.value.entry
        let n = 0
        for (const [key, v] of Object.entries(act.value.fallback || {})) {
            if (v === null || v === undefined) continue
            if (doc.value.a2[key]?.[ym] !== undefined && doc.value.a2[key][ym] !== '' && doc.value.a2[key][ym] !== null) continue
            ;(doc.value.a2[key] = doc.value.a2[key] || {})[ym] = v
            n++
        }
        if (n) { doc.value.sample = false; touch() }
        return n
    }
    function clearMonth() {
        if (!doc.value || !act.value) return
        const ym = act.value.entry
        for (const k of Object.keys(doc.value.a2)) {
            delete doc.value.a2[k][ym]
            if (!Object.keys(doc.value.a2[k]).length) delete doc.value.a2[k]
        }
        touch()
    }
    /** Remove every typed actual figure (and the sample). */
    function clearTyped() {
        if (!doc.value) return
        doc.value.over = {}
        doc.value.a2 = {}
        doc.value.sample = false
        touch()
    }

    // ── other parts of the document ───────────────────────────────
    function setField(name, value) {
        if (!doc.value) return
        doc.value[name] = value
        touch()
    }
    function setNote(ym, text) { if (!doc.value) return; doc.value.notes[ym] = text; touch() }
    function setLineNote(id, ym, text) { if (!doc.value) return; doc.value.ln[`${id}|${ym}`] = text; touch() }
    function setNoteTarget(field, value) { if (!doc.value) return; doc.value.nl = { ...doc.value.nl, [field]: value }; touch() }
    function toggleOpen(id) { if (!doc.value) return; doc.value.open[id] = !doc.value.open[id]; touch() }
    function openAll(ids, on) { if (!doc.value) return; for (const id of ids) doc.value.open[id] = on; touch() }

    /** Load the invented sample actuals for the first months of the plan. */
    async function sample() {
        if (!doc.value) return false
        try {
            const { data } = await axios.post(route('ap.studies.var.sample', studyId))
            doc.value.over = {}
            for (const [k, m] of Object.entries(data.over || {})) doc.value.over[k] = { ...m }
            doc.value.month = data.month
            doc.value.sample = true
            touch()
            return true
        } catch (e) {
            error.value = e?.response?.data?.message || 'The sample figures could not be loaded.'
            return false
        }
    }

    /** Start the plan at the first month of the sales data, so past months can be compared. Returns 'ok' or 'noSales'. */
    async function backtest() {
        if (!doc.value) return 'error'
        doc.value.month = null
        clearTimeout(saveTimer)
        if (dirty.value) await save()
        try {
            await axios.post(route('ap.studies.var.backtest', studyId), {}, { headers: { Accept: 'application/json' } })
        } catch (e) {
            if (e?.response?.status === 422) return 'noSales'
            if (e?.response?.status !== 409 && e?.response?.status !== 302) { error.value = e?.response?.data?.message || 'The plan could not be moved.'; return 'error' }
        }
        router.reload({ only: ['study'], preserveScroll: true, preserveState: true })
        return 'ok'
    }

    // ── Excel (F9): the template, the upload and the variance workbook ──
    /** Files can be reached only by a signed-in user of the study, never through a share link. */
    const canFile = !isShared(studyId)

    /** Put the figures read from a filled template in the document. A figure in the template replaces the typed one; a blank cell changes nothing. Returns how many. */
    function applyCells(cells) {
        if (!doc.value || !Array.isArray(cells) || !cells.length) return 0
        for (const c of cells) {
            const k = a2key(c.path)
            ;(doc.value.a2[k] = doc.value.a2[k] || {})[c.ym] = Number(c.value)
        }
        doc.value.sample = false
        touch()
        return cells.length
    }

    /** Send a filled template to the server to be read, then put its figures in the document. Resolves { ok, applied, left, outside, bad } or { ok:false, message, code }. */
    async function uploadTemplate(file) {
        if (!canEdit || !doc.value || !canFile) return { ok: false, message: 'You cannot change these figures.', code: 'forbidden' }
        clearTimeout(saveTimer)
        if (dirty.value) await save()
        if (conflict.value) return { ok: false, message: 'Someone else saved these figures after you opened them.', code: 'conflict' }
        const fd = new FormData()
        fd.append('file', file)
        try {
            const { data } = await axios.post(route('ap.studies.var.upload', studyId), fd, { headers: { 'Content-Type': 'multipart/form-data' } })
            const applied = applyCells(data.cells)
            return { ok: true, applied, left: data.left || 0, outside: data.outside || 0, bad: data.bad || 0 }
        } catch (e) {
            return { ok: false, message: e?.response?.data?.message || 'The file could not be read.', code: e?.response?.data?.code || 'error' }
        }
    }

    /** Download a file made from the SAVED figures: 'template' (Actual figures template) or 'book' (variance workbook). Saves what is typed first. */
    async function download(kind, lang = 'en') {
        if (!canFile) return false
        clearTimeout(saveTimer)
        if (dirty.value && canEdit) await save()
        const name = kind === 'template' ? 'ap.studies.var.template' : 'ap.studies.var.book'
        downloadFile(route(name, { study: studyId, lang }))
        return true
    }

    const hasPending = () => dirty.value || saving.value
    async function flush() { clearTimeout(saveTimer); if (dirty.value) await save() }
    async function reload() { clearTimeout(saveTimer); clearTimeout(calcTimer); await load() }
    function stop() { clearTimeout(calcTimer); clearTimeout(saveTimer) }

    return { doc, ms, an, is, act, setParts, version, hasData, loading, error, conflict, dirty, saving, status,
        load, reload, touch, save, flush, hasPending, runCalc, stop,
        a2val, a2set, fillFromData, clearMonth, clearTyped, setField, canFile, applyCells, uploadTemplate, download, setNote, setLineNote, setNoteTarget, toggleOpen, openAll, sample, backtest }
}
