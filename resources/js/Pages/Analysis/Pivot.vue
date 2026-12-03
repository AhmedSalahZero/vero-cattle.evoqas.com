<script setup>
/**
 * Analysis/Pivot.vue — "More Analysis": the user builds their own table (Stage 2d, Methodology #59)
 * ─────────────────────────────────────────────────────────────────
 * Component Plan
 *  1. Props     — company, source, canEdit, multiple, launcherUrl, erpUrl (same as the other pages).
 *                 The page asks the server (JSON) for the field list, then for the table.
 *                 It does no arithmetic: every number comes from the server.
 *  2. Actions   — choose a view (Sales / Purchases / Expenses / Profitability) · pick a quick view ·
 *                 drag a field into Filters, Columns, Rows or Values (or double-click / Enter) ·
 *                 click a chip to choose which values to show · remove a chip · change a value's
 *                 measure and "as % of total" · switch grand totals, subtotals, chart · reset ·
 *                 click a number to see the lines behind it · export to Excel
 *  3. Content   — view tabs · quick views · field list · four drop zones · switches · chart · table
 *                 (header, rows, subtotals, grand total) · drill-down window · value picker window
 *  4. Filters   — the Filters zone and the value picker on every chip (search, select all, clear)
 *  5. Permissions — the endpoints check "view analysis"; nothing to hide here
 *  6. Mobile/RTL — the field list stacks above the zones; the table scrolls sideways; numbers are LTR text
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import axios from 'axios'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import ApChart from '@/Components/Analysis/ApChart.vue'
import { useLocale } from '@/Composables/useLocale'

defineProps({
    company:     Object,
    source:      Object,
    canEdit:     Boolean,
    multiple:    Boolean,
    launcherUrl: String,
    erpUrl:      { type: String, default: null },
})

const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (isRtl.value ? 'ar' : 'en'))
const loc = computed(() => (isRtl.value ? 'ar-EG' : 'en-US'))
const fmt = (v, d = 0) => (v == null ? '–' : Number(v).toLocaleString(loc.value, { minimumFractionDigits: d, maximumFractionDigits: d }))

const MAX_DIMS = 3
const MAX_VALS = 6

// ── state ───────────────────────────────────────────────────────
const meta = ref(null)
const mode = ref('sales')
const rows = ref([])
const cols = ref([])
const vals = ref([])
const filters = ref({})        // { dim: [values] } — an empty list means "all"
const sel = ref({})            // same, for the dimensions used in rows / columns
const totals = ref(true)
const subtotals = ref(true)
const chart = ref(true)
const data = ref(null)
const loading = ref(false)
const error = ref('')
const counts = ref({})         // how many distinct values a dimension has (learned when its picker opens)
const over = ref('')           // the zone being dragged over

const cur = computed(() => meta.value?.modes.find((m) => m.id === mode.value) ?? null)
const dimLabel = (k) => cur.value?.dims.find((d) => d.k === k)?.l ?? k
const measure = (k) => cur.value?.meas.find((m) => m.k === k) ?? null

const payload = computed(() => {
    const clean = (o) => Object.fromEntries(Object.entries(o).filter(([, v]) => v.length))
    return {
        mode: mode.value, rows: rows.value, cols: cols.value, vals: vals.value,
        filters: clean(filters.value), sel: clean(sel.value),
        totals: totals.value, subtotals: subtotals.value, chart: chart.value,
    }
})

// ── loading ─────────────────────────────────────────────────────
let seq = 0
const fail = (e, en, ar) => {
    const errs = e?.response?.data?.errors
    error.value = (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || L(en, ar)
}

async function loadMeta() {
    const res = await axios.get(route('ap.pivot.meta'), { params: { lang: lang.value } })
    meta.value = res.data
}

async function load() {
    if (!cur.value || !cur.value.lines) { data.value = null; return }
    const mine = ++seq
    loading.value = true
    error.value = ''
    try {
        const res = await axios.post(route('ap.pivot.run'), payload.value, { params: { lang: lang.value } })
        if (mine === seq) data.value = res.data
    } catch (e) {
        if (mine === seq) fail(e, 'The table could not be built. Please try again.', 'تعذر بناء الجدول. حاول مرة أخرى.')
    } finally {
        if (mine === seq) loading.value = false
    }
}

function applyDefaults(m) {
    rows.value = [...m.def.rows]
    cols.value = [...m.def.cols]
    vals.value = m.def.vals.map((v) => ({ ...v }))
    filters.value = {}
    sel.value = {}
    counts.value = {}
}

function pickMode(id) {
    mode.value = id
    applyDefaults(cur.value)
}

function pickPreset(i) {
    const p = cur.value.presets[i]
    rows.value = [...p.rows]
    cols.value = [...p.cols]
    vals.value = p.vals.map((v) => ({ ...v }))
    filters.value = {}
    sel.value = {}
}

function reset() {
    applyDefaults(cur.value)
    totals.value = true
    subtotals.value = true
    chart.value = true
}

onMounted(async () => {
    try {
        await loadMeta()
        applyDefaults(cur.value)
    } catch (e) {
        fail(e, 'The pivot could not be loaded. Please try again.', 'تعذر تحميل التحليل. حاول مرة أخرى.')
    }
})

// a change that leaves the request the same (an empty filter chip) asks nothing
watch(() => JSON.stringify(payload.value), () => { if (meta.value) load() })

// the server writes every text in one language: ask again when the language changes
watch(lang, async () => {
    try {
        await loadMeta()
        await load()
    } catch (e) {
        fail(e, 'The pivot could not be loaded. Please try again.', 'تعذر تحميل التحليل. حاول مرة أخرى.')
    }
})

onBeforeUnmount(() => { seq++ })

// ── building the table: drag, double-click, remove ──────────────
function add(zone, k, ft) {
    if (ft === 'm') {
        if (zone === 'vals' && vals.value.length < MAX_VALS) vals.value = [...vals.value, { m: k, as: 'n' }]
        return
    }
    if (zone === 'vals') return
    if (zone === 'filters') {
        if (!filters.value[k]) filters.value = { ...filters.value, [k]: [] }
        return
    }
    const target = zone === 'rows' ? rows : cols
    const opp = zone === 'rows' ? cols : rows
    opp.value = opp.value.filter((x) => x !== k)
    if (!target.value.includes(k) && target.value.length < MAX_DIMS) target.value = [...target.value, k]
}

function quickAdd(k, ft) {
    add(ft === 'm' ? 'vals' : 'rows', k, ft)
}

function remove(zone, i) {
    if (zone === 'rows') { const k = rows.value[i]; rows.value = rows.value.filter((_, j) => j !== i); dropSel(k) }
    else if (zone === 'cols') { const k = cols.value[i]; cols.value = cols.value.filter((_, j) => j !== i); dropSel(k) }
    else if (zone === 'vals') vals.value = vals.value.filter((_, j) => j !== i)
    else { const { [i]: _, ...rest } = filters.value; filters.value = rest }
}
function dropSel(k) {
    const { [k]: _, ...rest } = sel.value
    sel.value = rest
}

function setMeasure(i, m) {
    vals.value = vals.value.map((v, j) => (j === i ? { m, as: measure(m)?.kind === 'ratio' ? 'n' : v.as } : v))
}
function setAs(i, as) {
    vals.value = vals.value.map((v, j) => (j === i ? { ...v, as } : v))
}

function onDragStart(e, k, ft) {
    e.dataTransfer?.setData('text/plain', JSON.stringify({ k, ft }))
}
function onDrop(e, zone) {
    over.value = ''
    try {
        const { k, ft } = JSON.parse(e.dataTransfer?.getData('text/plain') || '{}')
        if (k) add(zone, k, ft)
    } catch (err) { /* not one of our fields */ }
}

// ── value picker ────────────────────────────────────────────────
const picker = ref(null)       // { k, zone: 'filters' | 'sel', all: [{v,l}], chosen: Set, q }
const pickerList = computed(() => {
    if (!picker.value) return []
    const q = picker.value.q.trim().toLowerCase()
    return picker.value.all.filter((o) => !q || o.l.toLowerCase().includes(q))
})

async function openPicker(k, zone) {
    try {
        const res = await axios.get(route('ap.pivot.values', [mode.value, k]), { params: { lang: lang.value } })
        const all = res.data
        counts.value = { ...counts.value, [k]: all.length }
        const have = (zone === 'sel' ? sel.value[k] : filters.value[k]) ?? []
        picker.value = { k, zone, all, chosen: new Set(have.length ? have : all.map((o) => o.v)), q: '' }
    } catch (e) {
        fail(e, 'The values could not be loaded.', 'تعذر تحميل القيم.')
    }
}
function toggleValue(v) {
    const s = new Set(picker.value.chosen)
    s.has(v) ? s.delete(v) : s.add(v)
    picker.value = { ...picker.value, chosen: s }
}
function pickAll(on) {
    picker.value = { ...picker.value, chosen: on ? new Set(picker.value.all.map((o) => o.v)) : new Set() }
}
function applyPicker() {
    const { k, zone, all, chosen } = picker.value
    // everything chosen (or nothing) means "no restriction"
    const list = chosen.size === all.length || chosen.size === 0 ? [] : [...chosen]
    if (zone === 'sel') sel.value = { ...sel.value, [k]: list }
    else filters.value = { ...filters.value, [k]: list }
    picker.value = null
}
function chipText(zone, k) {
    const l = (zone === 'filters' ? filters.value[k] : sel.value[k]) ?? []
    if (!l.length) return `${dimLabel(k)}: ${L('all', 'الكل')}`
    return zone === 'sel' && counts.value[k]
        ? `${dimLabel(k)}: ${l.length} ${L('of', 'من')} ${counts.value[k]}`
        : `${dimLabel(k)}: ${l.length} ${L('selected', 'محدد')}`
}

// ── the table ───────────────────────────────────────────────────
const nV = computed(() => data.value?.vals.length ?? 0)
const hasCols = computed(() => (data.value?.state.cols.length ?? 0) > 0)
const fmtCell = (c, v) => {
    if (c.v == null) return '–'
    if (v.kind === 'ratio') return fmt(c.v, v.d ?? 2) + (v.pc ? '%' : '')
    if (v.as !== 'n') return fmt(c.v, 1) + '%'
    return fmt(c.v, 0)
}
const cellAt = (line, j, i) => line.cells[j * nV.value + i]
const isNeg = (c, v) => c.v != null && c.v < 0 && v.kind !== 'ratio'
const colSpanOf = computed(() => Math.max(1, data.value?.rowDims.length ?? 1))

const note = computed(() => {
    const d = data.value
    if (!d) return ''
    const r = d.lines.filter((l) => l.kind === 'row').length
    return `${fmt(r)} ${r === 1 ? L('row', 'صف') : L('rows', 'صفوف')}`
        + (hasCols.value ? ` × ${fmt(d.colHeads.filter((h) => !h.total).length)} ${L('columns', 'أعمدة')}` : '')
        + `. ${L('Click a number to see the lines behind it.', 'اضغط على رقم لرؤية البنود خلفه.')}`
})

// ── drill-down ──────────────────────────────────────────────────
const drill = ref(null)
async function openDrill(line, head, c) {
    if (!c.n) return
    try {
        const res = await axios.post(route('ap.pivot.drill'), { ...payload.value, row: line.r, col: head.key }, { params: { lang: lang.value } })
        drill.value = res.data
    } catch (e) {
        fail(e, 'The lines could not be loaded.', 'تعذر تحميل البنود.')
    }
}
const drillCell = (c, v) => (v == null || v === '' ? '' : c.t === 'int' ? fmt(v, 0) : String(v))

// ── export ──────────────────────────────────────────────────────
const exportUrl = computed(() => route('ap.pivot.export') + '?' + new URLSearchParams({ lang: lang.value, state: JSON.stringify(payload.value) }).toString())
</script>

<template>
    <Head :title="L('More Analysis', 'تحليل إضافي')" />

    <AnalysisLayout active="pivot" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2>{{ L('More Analysis', 'تحليل إضافي') }}</h2>
                <p class="lead mb0">{{ L('Drag fields into Filters, Columns, Rows and Values (or double-click a field). Click a field in Rows, Columns or Filters to choose which values to show. Click a number to see the lines behind it.', 'اسحب الحقول إلى المرشحات والأعمدة والصفوف والقيم (أو اضغط مرتين على الحقل). اضغط على حقل في الصفوف أو الأعمدة أو المرشحات لاختيار القيم المعروضة. اضغط على رقم لرؤية البنود خلفه.') }}</p>
            </div>
        </div>

        <div v-if="error" class="note bad" role="alert" data-part="error">{{ error }}</div>

        <template v-if="meta && cur">
            <div class="subtabs" data-part="modes">
                <button v-for="m in meta.modes" :key="m.id" type="button" :class="{ on: mode === m.id, warn: !m.lines }" :data-mode="m.id" @click="pickMode(m.id)">{{ m.label }}</button>
            </div>

            <div v-if="!cur.lines" class="note" data-part="nodata">
                {{ L('No data is loaded for this view yet.', 'لا توجد بيانات محملة لهذا العرض بعد.') }}
                <Link :href="route('ap.data.index')" class="btn sm">{{ L('Open Data', 'فتح البيانات') }}</Link>
            </div>

            <template v-else>
                <div v-if="mode === 'profit'" class="note ok small" data-part="profit-note">
                    {{ L('Sales, cattle purchase, feed and medicine come from the sales file. Marketing, Sales and General expenses come from the expenses file. COGS-type expenses are shown only for information, because the sales file already carries feed and medicine for every head.', 'المبيعات وشراء الماشية والعلف والدواء من ملف المبيعات. مصروفات التسويق والمبيعات والعمومية من ملف المصروفات. مصروفات تكلفة المبيعات للعلم فقط لأن ملف المبيعات يتضمن العلف والدواء لكل رأس.') }}
                </div>

                <div class="row mb3" data-part="presets">
                    <span class="small mute">{{ L('Quick views:', 'عروض سريعة:') }}</span>
                    <button v-for="(p, i) in cur.presets" :key="i" type="button" class="btn btn-line sm" :data-preset="i" @click="pickPreset(i)">{{ p.l }}</button>
                </div>

                <div class="pv">
                    <div class="card" data-part="fields">
                        <h4>{{ L('Fields', 'الحقول') }}</h4>
                        <p class="mute small">{{ L('Blue = group by · Green = measure', 'أزرق = تجميع حسب · أخضر = مقياس') }}</p>
                        <div class="flist">
                            <div v-for="d in cur.dims" :key="'d' + d.k" class="fitem d" role="button" tabindex="0" draggable="true" :data-field="d.k" data-ft="d"
                                 @dragstart="onDragStart($event, d.k, 'd')" @dblclick="quickAdd(d.k, 'd')" @keydown.enter="quickAdd(d.k, 'd')">
                                <span>{{ d.l }}</span>
                            </div>
                            <div style="height:6px"></div>
                            <div v-for="m in cur.meas" :key="'m' + m.k" class="fitem m" role="button" tabindex="0" draggable="true" :data-field="m.k" data-ft="m"
                                 @dragstart="onDragStart($event, m.k, 'm')" @dblclick="quickAdd(m.k, 'm')" @keydown.enter="quickAdd(m.k, 'm')">
                                <span>{{ m.l }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="zones" data-part="zones">
                            <div class="zone" :class="{ over: over === 'filters' }" data-zone="filters" @dragover.prevent="over = 'filters'" @dragleave="over = ''" @drop.prevent="onDrop($event, 'filters')">
                                <h5>{{ L('Filters', 'المرشحات') }}</h5>
                                <span v-for="k in Object.keys(filters)" :key="k" class="chip" data-chip="filters">
                                    <span style="cursor:pointer" :data-pick="k" data-pz="filters" :title="L('Click to choose values', 'اضغط لاختيار القيم')" @click="openPicker(k, 'filters')">{{ chipText('filters', k) }}</span>
                                    <button type="button" :data-rm="'filters|' + k" :title="L('Remove', 'إزالة')" @click="remove('filters', k)">×</button>
                                </span>
                            </div>
                            <div class="zone" :class="{ over: over === 'cols' }" data-zone="cols" @dragover.prevent="over = 'cols'" @dragleave="over = ''" @drop.prevent="onDrop($event, 'cols')">
                                <h5>{{ L('Columns', 'الأعمدة') }}</h5>
                                <span v-for="(k, i) in cols" :key="k" class="chip" data-chip="cols">
                                    <span style="cursor:pointer" :data-pick="k" data-pz="sel" :title="L('Click to choose which values to show', 'اضغط لاختيار القيم المعروضة')" @click="openPicker(k, 'sel')">{{ chipText('sel', k) }}</span>
                                    <button type="button" :data-rm="'cols|' + i" :title="L('Remove', 'إزالة')" @click="remove('cols', i)">×</button>
                                </span>
                            </div>
                            <div class="zone" :class="{ over: over === 'rows' }" data-zone="rows" @dragover.prevent="over = 'rows'" @dragleave="over = ''" @drop.prevent="onDrop($event, 'rows')">
                                <h5>{{ L('Rows', 'الصفوف') }}</h5>
                                <span v-for="(k, i) in rows" :key="k" class="chip" data-chip="rows">
                                    <span style="cursor:pointer" :data-pick="k" data-pz="sel" :title="L('Click to choose which values to show', 'اضغط لاختيار القيم المعروضة')" @click="openPicker(k, 'sel')">{{ chipText('sel', k) }}</span>
                                    <button type="button" :data-rm="'rows|' + i" :title="L('Remove', 'إزالة')" @click="remove('rows', i)">×</button>
                                </span>
                            </div>
                            <div class="zone" :class="{ over: over === 'vals' }" data-zone="vals" @dragover.prevent="over = 'vals'" @dragleave="over = ''" @drop.prevent="onDrop($event, 'vals')">
                                <h5>{{ L('Values', 'القيم') }}</h5>
                                <span v-for="(v, i) in vals" :key="i" class="chip m" data-chip="vals">
                                    <select :value="v.m" :data-vm="i" :aria-label="L('Measure', 'المقياس')" @change="setMeasure(i, $event.target.value)">
                                        <option v-for="m in cur.meas" :key="m.k" :value="m.k">{{ m.l }}</option>
                                    </select>
                                    <select v-if="measure(v.m)?.kind !== 'ratio'" :value="v.as" :data-va="i" :aria-label="L('Show as', 'العرض كـ')" @change="setAs(i, $event.target.value)">
                                        <option value="n">{{ L('Value', 'القيمة') }}</option>
                                        <option value="gt">{{ L('% of grand total', '% من الإجمالي العام') }}</option>
                                        <option value="rt">{{ L('% of row total', '% من إجمالي الصف') }}</option>
                                        <option value="ct">{{ L('% of column total', '% من إجمالي العمود') }}</option>
                                    </select>
                                    <button type="button" :data-rm="'vals|' + i" :title="L('Remove', 'إزالة')" @click="remove('vals', i)">×</button>
                                </span>
                            </div>
                        </div>

                        <div class="row mb3" data-part="switches">
                            <label class="small"><input v-model="totals" type="checkbox" data-sw="totals" /> {{ L('Grand totals', 'الإجماليات العامة') }}</label>
                            <label class="small"><input v-model="subtotals" type="checkbox" data-sw="subtotals" /> {{ L('Subtotals (first row field)', 'إجماليات فرعية (أول حقل صفوف)') }}</label>
                            <label class="small"><input v-model="chart" type="checkbox" data-sw="chart" /> {{ L('Chart', 'رسم بياني') }}</label>
                            <span class="grow"></span>
                            <button type="button" class="btn btn-line sm" data-act="reset" @click="reset">{{ L('Reset', 'إعادة ضبط') }}</button>
                            <a class="btn btn-line sm" data-act="export" :href="exportUrl">{{ L('Export to Excel', 'تصدير إلى Excel') }}</a>
                        </div>

                        <div v-if="loading && !data" class="empty" data-part="loading"><p class="mute">{{ L('Loading…', 'جارٍ التحميل…') }}</p></div>

                        <div v-else-if="data?.empty === 'novalues'" class="empty" data-part="novalues">
                            <b>{{ L('Drag a measure into Values.', 'اسحب مقياساً إلى القيم.') }}</b>
                            <p class="mute small">{{ L('For example Sales.', 'مثلاً المبيعات.') }}</p>
                        </div>
                        <div v-else-if="data?.empty === 'norows'" class="empty" data-part="norows">
                            <b>{{ L('No lines match these filters.', 'لا توجد بنود تطابق هذه المرشحات.') }}</b>
                        </div>

                        <template v-else-if="data">
                            <div v-if="data.chart" class="card mb3" data-part="chart">
                                <h3>{{ data.chart.title }}</h3>
                                <ApChart :kind="data.chart.kind" :labels="data.chart.labels" :series="data.chart.series" :unit="data.chart.unit" :digits="data.chart.digits" plain />
                            </div>

                            <div v-if="data.truncated" class="note" data-part="truncated">
                                {{ L('The table is long, so only the first rows and columns are shown. The totals still cover everything. Add a filter to narrow it.', 'الجدول طويل فيُعرض أول الصفوف والأعمدة فقط. الإجماليات تشمل كل شيء. أضف مرشحاً للتضييق.') }}
                            </div>

                            <div class="tw" data-part="table">
                                <table>
                                    <thead>
                                        <tr>
                                            <th v-for="(d, i) in data.rowDims" :key="'rd' + i">{{ d }}</th>
                                            <template v-if="hasCols">
                                                <th v-for="(h, j) in data.colHeads" :key="'h' + j" class="num" :colspan="nV" :style="nV > 1 ? 'text-align:center' : ''" data-colhead>{{ h.label }}</th>
                                            </template>
                                            <template v-else>
                                                <th v-for="(v, i) in data.vals" :key="'v' + i" class="num">{{ v.l }}</th>
                                            </template>
                                        </tr>
                                        <tr v-if="hasCols && nV > 1">
                                            <th v-for="(d, i) in data.rowDims" :key="'e' + i"></th>
                                            <template v-for="(h, j) in data.colHeads" :key="'s' + j">
                                                <th v-for="(v, i) in data.vals" :key="i" class="num" style="font-weight:500">{{ v.l.length > 24 ? v.l.slice(0, 22) + '…' : v.l }}</th>
                                            </template>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(line, li) in data.lines" :key="li" :class="{ sub: line.kind === 'sub', tot: line.kind === 'total' }" :data-line="line.kind">
                                            <template v-if="line.kind === 'row'">
                                                <td v-for="(t, ti) in line.labels" :key="ti">{{ t }}</td>
                                            </template>
                                            <td v-else :colspan="colSpanOf">{{ line.labels[0] }}</td>
                                            <template v-for="(h, j) in data.colHeads" :key="'c' + j">
                                                <td v-for="(v, i) in data.vals" :key="i" class="num" :class="{ neg: isNeg(cellAt(line, j, i), v) }"
                                                    :data-cell="cellAt(line, j, i).n ? '' : undefined" :style="cellAt(line, j, i).n ? 'cursor:pointer' : ''"
                                                    @click="openDrill(line, h, cellAt(line, j, i))">{{ fmtCell(cellAt(line, j, i), v) }}</td>
                                            </template>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="small mute mt2" data-part="note">{{ note }}</p>
                        </template>
                    </div>
                </div>
            </template>
        </template>

        <!-- value picker -->
        <div v-if="picker" class="modal-bg" data-part="picker" @click.self="picker = null">
            <div class="modal" role="dialog" aria-modal="true">
                <h3>{{ dimLabel(picker.k) }}</h3>
                <input v-model="picker.q" class="inp" data-pq :placeholder="L('Search …', 'بحث …')" style="width:100%;margin-bottom:8px" />
                <div class="small mb2"><a href="#" data-pall @click.prevent="pickAll(true)">{{ L('Select all', 'تحديد الكل') }}</a> · <a href="#" data-pnone @click.prevent="pickAll(false)">{{ L('Clear', 'مسح') }}</a></div>
                <div class="excp-list">
                    <label v-for="o in pickerList" :key="o.v" class="excp-row">
                        <input type="checkbox" :data-pv="o.v" :checked="picker.chosen.has(o.v)" @change="toggleValue(o.v)" />
                        <span>{{ o.l }}</span>
                    </label>
                    <p v-if="!pickerList.length" class="small mute">{{ L('Nothing matches.', 'لا شيء يطابق.') }}</p>
                </div>
                <div class="acts">
                    <button type="button" class="btn btn-line" data-pcancel @click="picker = null">{{ L('Cancel', 'إلغاء') }}</button>
                    <button type="button" class="btn" data-papply @click="applyPicker">{{ L('Apply', 'تطبيق') }}</button>
                </div>
            </div>
        </div>

        <!-- lines behind a number -->
        <div v-if="drill" class="modal-bg" data-part="drill" @click.self="drill = null">
            <div class="modal wide" role="dialog" aria-modal="true">
                <h3>{{ L('Lines behind this number', 'البنود خلف هذا الرقم') }}</h3>
                <p class="mute small" data-drill-sum>
                    {{ fmt(drill.count) }} {{ L('lines', 'بند') }}<template v-if="drill.sum != null"> · {{ fmt(drill.sum) }} {{ drill.unit }}</template><template v-if="drill.count > drill.shown"> · {{ L('showing the first', 'عرض أول') }} {{ fmt(drill.shown) }}</template>
                </p>
                <div class="tw nomax" style="max-height:52vh">
                    <table>
                        <thead><tr><th v-for="c in drill.cols" :key="c.k" :class="{ num: c.t === 'int' }">{{ c.l }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(r, ri) in drill.rows" :key="ri" data-drill-row>
                                <td v-for="c in drill.cols" :key="c.k" :class="{ num: c.t === 'int' }">{{ drillCell(c, r[c.k]) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="acts"><button type="button" class="btn" data-drill-close @click="drill = null">{{ L('Close', 'إغلاق') }}</button></div>
            </div>
        </div>
    </AnalysisLayout>
</template>
