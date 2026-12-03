// useFinDoc.js — loads the finance document of one study (steps 8–12), keeps the live figures and saves as the user types
// 📌 Calculations stay on the server: after each change the page asks for the live figures (calc) and shows them.
import { computed, ref } from 'vue'
import axios from 'axios'
import { openDoc, calcDoc } from './studyApi.js'
import { setPath } from './planFormat.js'

const CALC_MS = 250
const SAVE_MS = 700

/** PHP writes an empty map as [] — the page needs {} so keys can be added. */
function normalizeFin(fin) {
    if (!fin || typeof fin !== 'object') return fin
    fin.man = (fin.man || []).map((m) => ({ ...m, hire: Array.isArray(m.hire) ? Object.assign({}, m.hire) : (m.hire || {}) }))
    fin.exp = fin.exp || []
    fin.cap = fin.cap || []
    fin.loans = fin.loans || []
    fin.eq = fin.eq || []
    fin.fac = fin.fac || {}
    fin.tax = fin.tax || {}
    if (fin.ob) {
        fin.ob.items = fin.ob.items && !Array.isArray(fin.ob.items) ? fin.ob.items : {}
        fin.ob.free = fin.ob.free && !Array.isArray(fin.ob.free) ? fin.ob.free : {}
        for (const g of ['oca', 'onc', 'ocl', 'eq']) fin.ob.free[g] = fin.ob.free[g] || []
        fin.ob.fa = fin.ob.fa || []
        fin.ob.loans = fin.ob.loans || []
        fin.ob.eq = fin.ob.eq && !Array.isArray(fin.ob.eq) ? fin.ob.eq : { paid: 0, legal: 0, re: 0 }
    }
    return fin
}

export function useFinDoc(studyId, canEdit) {
    const fin = ref(null)
    const meta = ref(null)
    const man = ref(null)
    const exp = ref(null)
    const cap = ref(null)
    const open = ref(null)
    const fund = ref(null)
    const stm = ref(null)
    const sum = ref(null)
    const parts = ref([])
    const version = ref(0)
    const seeded = ref(false)
    const hasExpenses = ref(false)
    const hasStatements = ref(false)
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

    function apply(d) {
        fin.value = normalizeFin(d.fin)
        meta.value = d.calc?.meta ?? meta.value
        if (d.version !== undefined) version.value = d.version
        dirty.value = false
        conflict.value = false
    }

    async function load() {
        loading.value = true
        error.value = ''
        try {
            const { data } = await openDoc(studyId, 'fin')
            apply(data)
            seeded.value = !!data.seeded
            hasExpenses.value = !!data.hasExpenses
            hasStatements.value = !!data.hasStatements
            if (parts.value.length) runCalc()
        } catch (e) {
            error.value = e?.response?.data?.message || 'The finance figures could not be loaded.'
        } finally {
            loading.value = false
        }
    }

    async function runCalc() {
        if (!fin.value) return
        const my = ++calcSeq
        try {
            const body = { fin: fin.value }
            if (parts.value.length) body.parts = parts.value
            const { data } = await calcDoc(studyId, 'fin', body)
            if (my === calcSeq) {
                meta.value = data.meta ?? meta.value
                if (data.man !== undefined) man.value = data.man
                if (data.exp !== undefined) exp.value = data.exp
                if (data.cap !== undefined) cap.value = data.cap
                if (data.open !== undefined) open.value = data.open
                if (data.fund !== undefined) fund.value = data.fund
                if (data.stm !== undefined) stm.value = data.stm
                if (data.sum !== undefined) sum.value = data.sum
            }
        } catch (e) { /* the last good figures stay on the screen */ }
    }

    /** Which figures the open page needs: ['man'], ['exp'], ['cap'], ['open', 'fund'], ['stm'] or ['sum'] */
    function setParts(p) {
        const next = [...p].sort()
        if (JSON.stringify(next) === JSON.stringify(parts.value)) return
        parts.value = next
        man.value = next.includes('man') ? man.value : null
        exp.value = next.includes('exp') ? exp.value : null
        cap.value = next.includes('cap') ? cap.value : null
        open.value = next.includes('open') ? open.value : null
        fund.value = next.includes('fund') ? fund.value : null
        stm.value = next.includes('stm') ? stm.value : null
        sum.value = next.includes('sum') ? sum.value : null
        if (fin.value && next.length) runCalc()
    }

    async function save() {
        clearTimeout(saveTimer)
        if (!canEdit || !fin.value || conflict.value) return
        if (saving.value) { again = true; return }
        saving.value = true
        try {
            const { data } = await axios.put(route('ap.studies.doc.save', [studyId, 'fin']), { payload: fin.value, version: version.value })
            version.value = data.version
            dirty.value = again
        } catch (e) {
            if (e?.response?.status === 409) { conflict.value = true; version.value = e.response.data?.version ?? version.value }
            else error.value = e?.response?.data?.message || 'The finance figures could not be saved.'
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

    /** Change one value by its path, e.g. 'sal.oncost' or 'exp.0.amt'. */
    function set(path, value) {
        if (!fin.value) return
        setPath(fin.value, path, value)
        touch()
    }

    const hasPending = () => dirty.value || saving.value
    async function flush() { clearTimeout(saveTimer); if (dirty.value) await save() }
    async function reload() { clearTimeout(saveTimer); clearTimeout(calcTimer); await load() }

    async function reseed() {
        clearTimeout(saveTimer)
        try {
            const { data } = await axios.post(route('ap.studies.fin.reseed', studyId))
            apply(data)
            seeded.value = true
            if (parts.value.length) runCalc()
        } catch (e) {
            if (e?.response?.status === 409) conflict.value = true
            else error.value = e?.response?.data?.message || 'The finance figures could not be rebuilt.'
        }
    }

    /** Opening-balance edits un-confirm the opening balance (V8): the user confirms again after checking. */
    function setOb(path, value) {
        if (!fin.value) return
        setPath(fin.value, path, value)
        if (fin.value.ob) fin.value.ob.ok = false
        touch()
    }
    function touchOb() { if (fin.value?.ob) fin.value.ob.ok = false; touch() }
    function confirmOb() { if (fin.value?.ob) { fin.value.ob.ok = true; touch() } }

    /** Start the opening balance from the last month of the uploaded statements. */
    async function obFill() {
        clearTimeout(saveTimer)
        try {
            const { data } = await axios.post(route('ap.studies.fin.obfill', studyId))
            apply(data)
            if (parts.value.length) runCalc()
            return true
        } catch (e) {
            if (e?.response?.status === 409) conflict.value = true
            else if (e?.response?.status === 422) hasStatements.value = false
            else error.value = e?.response?.data?.message || 'The opening balance could not be filled.'
            return false
        }
    }

    function stop() { clearTimeout(calcTimer); clearTimeout(saveTimer) }

    return { fin, meta, man, exp, cap, open, fund, stm, sum, setParts, version, seeded, hasExpenses, hasStatements, loading, error, conflict, dirty, saving, status,
        load, reload, reseed, obFill, set, setOb, touchOb, confirmOb, touch, save, flush, hasPending, runCalc, stop }
}
