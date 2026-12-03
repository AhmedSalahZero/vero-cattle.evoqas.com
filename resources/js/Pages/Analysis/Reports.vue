<script setup>
/**
 * Analysis/Reports.vue — the 22 analytical reports (Stage 2c, Methodology #58)
 * ─────────────────────────────────────────────────────────────────
 * Component Plan
 *  1. Props     — company, source, canEdit, multiple, launcherUrl, erpUrl (same as the other pages)
 *                 The page then asks the server (JSON) for the catalogue and for one report at a time.
 *  2. Actions   — pick a group (Sales / Purchasing / Expenses / Ratios) · pick a report ·
 *                 change that report's options · change the period and, where the report compares, the
 *                 comparison · export the report to Excel · print · open the Data tab when data is missing
 *  3. Content   — period bar · report list · tiles · charts · tables (with a total row) · notes.
 *                 The server builds every text in ONE language, so a language change asks again.
 *  4. Filters   — the report's own options (each report lists them) and the period bar
 *  5. Permissions — the endpoints check "view analysis"; nothing to hide here
 *  6. Mobile/RTL — the report list wraps above the result; tables scroll sideways; dates are LTR text
 */
import { computed, onMounted, ref, watch } from 'vue'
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
const sgn = (v, d = 1) => (v == null ? '–' : (v > 0 ? '+' : '') + fmt(v, d))

// ── state ───────────────────────────────────────────────────────
const catalog = ref(null)
const group = ref('sales')
const reportId = ref('s1')
const params = ref({})
const periodReq = ref({})            // what we send: preset or from/to, cmp_mode, cmp_from, cmp_to
const run = ref(null)
const loading = ref(false)
const error = ref('')

const report = computed(() => catalog.value?.reports.find((r) => r.id === reportId.value) ?? null)
const inGroup = computed(() => (catalog.value?.reports ?? []).filter((r) => r.group === group.value))
const period = computed(() => run.value?.period ?? null)
const result = computed(() => run.value?.result ?? null)

const query = () => ({ lang: lang.value, ...periodReq.value, params: params.value })

async function loadCatalog() {
    const res = await axios.get(route('ap.reports.catalog'), { params: { lang: lang.value } })
    catalog.value = res.data
}

async function loadReport() {
    if (!report.value) return
    loading.value = true
    error.value = ''
    try {
        const res = await axios.get(route('ap.reports.run', reportId.value), { params: query() })
        run.value = res.data
        params.value = { ...res.data.params }
    } catch (e) {
        const errs = e?.response?.data?.errors
        error.value = (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message
            || L('The report could not be loaded. Please try again.', 'تعذر تحميل التقرير. حاول مرة أخرى.')
    } finally {
        loading.value = false
    }
}

function defaultsOf(r) {
    const o = {}
    ;(r?.params ?? []).forEach((p) => { o[p.k] = p.def })
    return o
}

function pickGroup(g) {
    group.value = g
    const first = inGroup.value[0]
    if (first) pickReport(first.id)
}
function pickReport(id) {
    reportId.value = id
    params.value = defaultsOf(report.value)
    loadReport()
}
function setParam(k, v) {
    params.value = { ...params.value, [k]: v }
    loadReport()
}

onMounted(async () => {
    try {
        await loadCatalog()
        params.value = defaultsOf(report.value)
        await loadReport()
    } catch (e) {
        error.value = L('The reports could not be loaded. Please try again.', 'تعذر تحميل التقارير. حاول مرة أخرى.')
    }
})

// the server writes every text in one language: ask again when the language changes
watch(lang, async () => {
    try {
        await loadCatalog()
        await loadReport()
    } catch (e) {
        error.value = L('The reports could not be loaded. Please try again.', 'تعذر تحميل التقارير. حاول مرة أخرى.')
    }
})

// ── period bar ──────────────────────────────────────────────────
const PRESETS = [['l12', 'Last 12 months', 'آخر 12 شهراً'], ['ytd', 'Year to date', 'منذ بداية السنة'], ['ly', 'Last year', 'السنة الماضية'], ['all', 'All data', 'كل البيانات']]
const CMPS = [['ly', 'Same dates, one year earlier', 'نفس التواريخ قبل سنة'], ['prev', 'The period just before', 'الفترة السابقة مباشرة']]
const cmpMode = () => (period.value?.cmp_mode === 'custom' ? 'ly' : period.value?.cmp_mode ?? 'ly')

function pickPreset(k) { periodReq.value = { preset: k, cmp_mode: cmpMode() }; loadReport() }
function pickCmp(k) { periodReq.value = { from: period.value.from, to: period.value.to, cmp_mode: k }; loadReport() }
function onDate(key, e) {
    const value = e.target.value, p = period.value
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return
    periodReq.value = (key === 'from' || key === 'to')
        ? { from: key === 'from' ? value : p.from, to: key === 'to' ? value : p.to, cmp_mode: cmpMode() }
        : { from: p.from, to: p.to, cmp_mode: 'custom', cmp_from: key === 'cmp_from' ? value : p.cmp_from, cmp_to: key === 'cmp_to' ? value : p.cmp_to }
    loadReport()
}
const range = (a, b) => `${a} → ${b}`

// ── export / print ──────────────────────────────────────────────
const exportUrl = computed(() => {
    if (!report.value) return '#'
    const q = new URLSearchParams({ lang: lang.value })
    const pr = period.value
    if (pr) { q.set('from', pr.from); q.set('to', pr.to); q.set('cmp_mode', 'custom'); q.set('cmp_from', pr.cmp_from); q.set('cmp_to', pr.cmp_to) }
    Object.entries(params.value).forEach(([k, v]) => q.set(`params[${k}]`, v))
    return route('ap.reports.export', reportId.value) + '?' + q.toString()
})
const print = () => window.print()

// ── table cells ─────────────────────────────────────────────────
function cell(c, v) {
    if (v == null || v === '') return '–'
    switch (c.t) {
        case 'usd': case 'int': return fmt(v, 0)
        case 'n1': return fmt(v, 1)
        case 'n2': return fmt(v, 2)
        case 'pct': return fmt(v, 1) + '%'
        case 'sp': return sgn(v, 1) + '%'
        case 'sg': return sgn(v, 2)
        case 'sgi': return sgn(v, 0)
        default: return String(v)
    }
}
function tone(c, v) {
    if (v == null || !['sp', 'sg', 'sgi'].includes(c.t) || v === 0) return ''
    const good = c.inv ? v < 0 : v > 0
    return good ? 'pos' : 'neg'
}
const badgeClass = (v) => (v?.c === 'good' ? 'b-green' : v?.c === 'watch' ? 'b-amber' : 'b-red')
const isNum = (c) => ['usd', 'int', 'n1', 'n2', 'pct', 'sp', 'sg', 'sgi'].includes(c.t)

const NEEDS = computed(() => ({
    sales: L('sales file', 'ملف المبيعات'),
    purchases: L('purchases file', 'ملف المشتريات'),
    expenses: L('expenses file', 'ملف المصروفات'),
    statements: L('financial statements', 'القوائم المالية'),
}))
const missing = computed(() => (result.value?.missing ?? []).map((m) => NEEDS.value[m] ?? m).join(', '))
</script>

<template>
    <Head :title="L('Reports', 'التقارير')" />

    <AnalysisLayout active="reports" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2>{{ L('Reports', 'التقارير') }}</h2>
                <p class="lead mb0">{{ L('Twenty-two reports on sales, purchasing, expenses and the financial ratios.', 'اثنان وعشرون تقريراً عن المبيعات والمشتريات والمصروفات والنسب المالية.') }}</p>
            </div>
            <div v-if="result && !result.missing.length" class="actions">
                <a class="btn btn-line" :href="exportUrl" data-act="export">{{ L('Export to Excel', 'تصدير إلى Excel') }}</a>
                <button class="btn btn-line" type="button" data-act="print" @click="print">{{ L('Print', 'طباعة') }}</button>
            </div>
        </div>

        <div v-if="error" class="note bad" role="alert" data-part="error">{{ error }}</div>

        <template v-if="catalog">
            <!-- group + report list -->
            <div class="seg mb2" role="group" data-part="groups">
                <button v-for="g in catalog.groups" :key="g.id" type="button" class="btn" :class="{ 'btn-line': group !== g.id }" :data-group="g.id" @click="pickGroup(g.id)">{{ g.label }}</button>
            </div>
            <div class="seg mb2" role="group" data-part="reports" style="flex-wrap:wrap">
                <button v-for="r in inGroup" :key="r.id" type="button" class="btn sm" :class="{ 'btn-line': reportId !== r.id }" :data-report="r.id" :title="r.desc" @click="pickReport(r.id)">{{ r.title }}</button>
            </div>

            <!-- this report's options -->
            <div v-if="report" class="card" data-part="options">
                <h3>{{ report.title }}</h3>
                <p class="small mute mb3" data-part="desc">{{ report.desc }}</p>
                <div v-if="report.params.length" class="row" style="align-items:flex-end; gap:12px; flex-wrap:wrap">
                    <div v-for="p in report.params" :key="p.k" class="fld">
                        <label :for="'opt-' + p.k">{{ p.l }}</label>
                        <select :id="'opt-' + p.k" class="sel" :data-param="p.k" :value="params[p.k]" @change="setParam(p.k, $event.target.value)">
                            <option v-for="o in p.opts" :key="o[0]" :value="o[0]">{{ o[1] }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- period bar -->
            <div v-if="period" class="pbar" data-part="pbar">
                <div class="prow">
                    <span class="plab"><i class="pdot" style="background:var(--k1)"></i>{{ L('Period analysed', 'الفترة المحللة') }}</span>
                    <input type="date" class="inp" data-date="from" :value="period.from" :aria-label="L('Start of the period analysed', 'بداية الفترة')" @change="onDate('from', $event)" />
                    <span class="mute">{{ L('to', 'إلى') }}</span>
                    <input type="date" class="inp" data-date="to" :value="period.to" :aria-label="L('End of the period analysed', 'نهاية الفترة')" @change="onDate('to', $event)" />
                    <div class="seg">
                        <button v-for="p in PRESETS" :key="p[0]" type="button" class="btn" :class="{ 'btn-line': period.preset !== p[0] }" :data-preset="p[0]" @click="pickPreset(p[0])">{{ L(p[1], p[2]) }}</button>
                    </div>
                </div>
                <div v-if="report?.cmp" class="prow" data-part="cmp">
                    <span class="plab"><i class="pdot" style="background:var(--k6)"></i>{{ L('Compared with', 'مقارنة مع') }}</span>
                    <input type="date" class="inp" data-date="cmp_from" :value="period.cmp_from" :aria-label="L('Start of the comparison period', 'بداية فترة المقارنة')" @change="onDate('cmp_from', $event)" />
                    <span class="mute">{{ L('to', 'إلى') }}</span>
                    <input type="date" class="inp" data-date="cmp_to" :value="period.cmp_to" :aria-label="L('End of the comparison period', 'نهاية فترة المقارنة')" @change="onDate('cmp_to', $event)" />
                    <div class="seg">
                        <button v-for="m in CMPS" :key="m[0]" type="button" class="btn" :class="{ 'btn-line': period.cmp_mode !== m[0] }" :data-cmpmode="m[0]" @click="pickCmp(m[0])">{{ L(m[1], m[2]) }}</button>
                    </div>
                </div>
                <div class="pnote">{{ range(period.from, period.to) }}<template v-if="report?.cmp"> · {{ L('compared with', 'مقارنة مع') }} {{ range(period.cmp_from, period.cmp_to) }}</template></div>
            </div>

            <div v-if="loading && !result" class="empty" data-part="loading"><p class="mute">{{ L('Loading…', 'جارٍ التحميل…') }}</p></div>

            <!-- the report needs a file that is not loaded -->
            <div v-else-if="result && result.missing.length" class="empty" data-part="missing">
                <b>{{ L('No data for this report in this period.', 'لا توجد بيانات لهذا التقرير في هذه الفترة.') }}</b>
                <p class="mute">{{ L('It needs the', 'يحتاج إلى') }} {{ missing }}. {{ L('Load it in the Data tab, or pick another period.', 'ارفعه في تبويب البيانات، أو اختر فترة أخرى.') }}</p>
                <Link :href="route('ap.data.index')" class="btn">{{ L('Open Data', 'فتح البيانات') }}</Link>
            </div>

            <template v-else-if="result">
                <div v-if="result.tiles.length" class="tiles" data-part="tiles">
                    <div v-for="(t, i) in result.tiles" :key="i" class="tile" :class="t.cls" data-tile>
                        <span>{{ t.l }}</span>
                        <b>{{ t.v }}</b>
                        <span v-if="t.s">{{ t.s }}</span>
                    </div>
                </div>

                <div v-if="result.charts.length" class="dgrid two" data-part="charts">
                    <div v-for="(c, i) in result.charts" :key="i" class="card" data-chart>
                        <h3>{{ c.title }}</h3>
                        <ApChart :kind="c.kind" :labels="c.labels || []" :series="c.series || []" :items="c.items || []" :steps="c.steps || []" :unit="c.unit || ''" :digits="c.digits ?? 1" plain />
                    </div>
                </div>

                <div v-for="(t, ti) in result.tables" :key="ti" class="card" data-table>
                    <h3>{{ t.title }}</h3>
                    <div class="tw">
                        <table>
                            <thead>
                                <tr><th v-for="c in t.cols" :key="c.k" :class="{ num: isNum(c) }">{{ c.l }}</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="(r, ri) in t.rows" :key="ri" data-row>
                                    <td v-for="c in t.cols" :key="c.k" :class="[{ num: isNum(c) }, tone(c, r[c.k])]">
                                        <span v-if="c.t === 'badge'">
                                            <span v-if="r[c.k]" class="badge" :class="badgeClass(r[c.k])">{{ r[c.k].t }}</span>
                                        </span>
                                        <template v-else>{{ cell(c, r[c.k]) }}</template>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot v-if="t.total">
                                <tr data-total>
                                    <td v-for="(c, ci) in t.cols" :key="c.k" :class="[{ num: isNum(c) }, tone(c, t.total[c.k])]"><b>{{ ci === 0 ? L('Total', 'الإجمالي') : (t.total[c.k] == null ? '' : cell(c, t.total[c.k])) }}</b></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p v-if="t.note" class="small mute">{{ t.note }}</p>
                </div>

                <div v-for="(n, i) in result.notes" :key="i" class="note" :class="n.cls" data-note>{{ n.text }}</div>
            </template>
        </template>
    </AnalysisLayout>
</template>
