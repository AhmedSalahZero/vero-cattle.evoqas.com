// usePlanDoc.js — loads the plan of one study, keeps it in step with the server and saves it as the user types
// 📌 Calculations stay on the server: after each change the page asks for the live figures (calc) and shows them.
import { computed, ref } from 'vue'
import axios from 'axios'
import { openDoc, calcDoc } from './studyApi.js'
import { setPath, normalizePlan } from './planFormat.js'

const CALC_MS = 250
const SAVE_MS = 700

export function usePlanDoc(studyId, canEdit) {
    const plan = ref(null)
    const calc = ref(null)
    const stock = ref(null)       // step 3 figures, only asked for while that page is open
    const feed = ref(null)        // step 4 figures
    const flow = ref(null)        // step 5 figures
    const sales = ref(null)       // step 7 figures
    const parts = ref([])
    const version = ref(0)
    const seeded = ref(false)
    const hasHistory = ref(false)
    const knownTypes = ref([])
    const knownFeed = ref([])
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
        plan.value = normalizePlan(d.plan)
        calc.value = d.calc ?? calc.value
        if (d.version !== undefined) version.value = d.version
        dirty.value = false
        conflict.value = false
    }

    async function load() {
        loading.value = true
        error.value = ''
        try {
            const { data } = await openDoc(studyId, 'plan')
            apply(data)
            if (parts.value.length) runCalc()
            seeded.value = !!data.seeded
            hasHistory.value = !!data.hasHistory
            knownTypes.value = data.knownTypes || []
            knownFeed.value = data.knownFeed || []
        } catch (e) {
            error.value = e?.response?.data?.message || 'The plan could not be loaded.'
        } finally {
            loading.value = false
        }
    }

    async function runCalc() {
        if (!plan.value) return
        const my = ++calcSeq
        try {
            const body = { plan: plan.value }
            if (parts.value.length) body.parts = parts.value
            const { data } = await calcDoc(studyId, 'plan', body)
            if (my === calcSeq) {
                calc.value = data.calc
                if (data.stock !== undefined) stock.value = data.stock
                if (data.feed !== undefined) feed.value = data.feed
                if (data.flow !== undefined) flow.value = data.flow
                if (data.sales !== undefined) sales.value = data.sales
            }
        } catch (e) { /* the last good figures stay on the screen */ }
    }

    /** Which extra figures the open page needs: [] (steps 1–2), ['stock'] (step 3) ['feed'] (step 4), ['flow'] (step 5) or ['sales'] (step 7). */
    function setParts(p) {
        const next = [...p].sort()
        if (JSON.stringify(next) === JSON.stringify(parts.value)) return
        parts.value = next
        stock.value = next.includes('stock') ? stock.value : null
        feed.value = next.includes('feed') ? feed.value : null
        flow.value = next.includes('flow') ? flow.value : null
        sales.value = next.includes('sales') ? sales.value : null
        if (plan.value && next.length) runCalc()
    }

    function scheduleCalc() {
        clearTimeout(calcTimer)
        calcTimer = setTimeout(runCalc, CALC_MS)
    }

    async function save() {
        clearTimeout(saveTimer)
        if (!canEdit || !plan.value || conflict.value) return
        if (saving.value) { again = true; return }
        saving.value = true
        try {
            const { data } = await axios.put(route('ap.studies.doc.save', [studyId, 'plan']), { payload: plan.value, version: version.value })
            version.value = data.version
            dirty.value = again
        } catch (e) {
            if (e?.response?.status === 409) { conflict.value = true; version.value = e.response.data?.version ?? version.value }
            else error.value = e?.response?.data?.message || 'The plan could not be saved.'
        } finally {
            saving.value = false
            if (again && !conflict.value) { again = false; save() } else again = false
        }
    }

    function scheduleSave() {
        clearTimeout(saveTimer)
        saveTimer = setTimeout(save, SAVE_MS)
    }

    function touch() {
        if (!canEdit) return
        dirty.value = true
        scheduleCalc()
        scheduleSave()
    }

    /** Change one value by its path, e.g. 'types.0.w0'. */
    function set(path, value) {
        if (!plan.value) return
        setPath(plan.value, path, value)
        touch()
    }

    const hasPending = () => dirty.value || saving.value
    async function flush() {
        clearTimeout(saveTimer)
        if (dirty.value) await save()
    }

    async function reload() {
        clearTimeout(saveTimer); clearTimeout(calcTimer)
        await load()
    }

    async function reseed() {
        clearTimeout(saveTimer)
        try {
            const { data } = await axios.post(route('ap.studies.plan.reseed', studyId))
            apply(data)
            if (parts.value.length) runCalc()
            seeded.value = true
        } catch (e) {
            if (e?.response?.status === 409) conflict.value = true
            else error.value = e?.response?.data?.message || 'The plan could not be rebuilt.'
        }
    }

    async function typeSpec(name) {
        const { data } = await axios.post(route('ap.studies.plan.type', studyId), { name })
        return data.type
    }

    /** Add a cattle type; the server gives its starting figures, then the price tables are filled for the months. */
    async function addType(name) {
        const spec = normalizePlan({ types: [await typeSpec(name)] }).types[0]
        plan.value.types.push(spec)
        touch()
        return spec
    }

    async function setCycle(index, cycle) {
        const t = plan.value.types[index]
        const { data } = await axios.post(route('ap.studies.plan.cycle', studyId), { cycle, phases: t.phases, pbase: t.pbase })
        const n = normalizePlan({ types: [{ ...t, phases: data.phases, pbase: data.pbase }] }).types[0]
        t.phases = n.phases
        t.pbase = n.pbase
        touch()
    }

    function stop() { clearTimeout(calcTimer); clearTimeout(saveTimer) }

    return { plan, calc, stock, feed, flow, sales, setParts, version, seeded, hasHistory, knownTypes, knownFeed, loading, error, conflict, dirty, saving, status,
        load, reload, reseed, set, touch, save, flush, hasPending, addType, setCycle, runCalc, stop }
}
