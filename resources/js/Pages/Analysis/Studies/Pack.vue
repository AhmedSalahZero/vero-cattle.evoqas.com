<script setup>
/**
 * Analysis/Studies/Pack.vue — the Board pack of one study (port of V8's Board pack)
 * ─────────────────────────────────────────────────────────────────
 * 📌 METHODOLOGY REFERENCE: StudyExportTables (#88). The tables are built on the server from the SAVED study (the same tables as the Excel
 * workbook); this page only chooses the sections, shows them and prints them. Nothing is calculated here.
 *
 * Component Plan
 *  1. Props     — study{id,name,scenario,start_ym,months}, sections[{key,en,ar}], can, company, multiple, launcherUrl
 *  2. Actions   — tick the sections to include · print (each section starts on a new page) · download the Excel workbook · back to the study
 *  3. Content   — the sections, each with its tables: a title, a heading row and rows (totals and sub-totals in bold, group headings shaded)
 *  4. Filters   — the sections; the language follows the page language, and the tables are asked again when it changes
 *  5. Permissions — whoever can open the study
 *  6. Mobile/RTL — tables scroll sideways on a phone; numbers stay left-to-right; on paper: A4 landscape, one section per page
 */
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { Head, Link } from '@inertiajs/vue3'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import { useLocale } from '@/Composables/useLocale'
import { pfmt } from './planFormat.js'
import { downloadFile } from './studyApi.js'

const props = defineProps({
    study:    { type: Object, required: true },
    sections: { type: Array, default: () => [] },
    can:      { type: Object, default: () => ({}) },
    company:  { type: Object, default: () => ({}) },
    multiple: { type: Boolean, default: false },
    launcherUrl: { type: String, default: '' },
})

const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar' : 'en'))
const nf = computed(() => (lang.value === 'ar' ? 'ar-EG' : 'en-GB'))

const chosen = ref(props.sections.map((s) => s.key))
const data = ref([])
const loading = ref(false)
const error = ref('')
let seq = 0

async function load() {
    const my = ++seq
    loading.value = true
    error.value = ''
    try {
        const { data: r } = await axios.get(route('ap.studies.pack.data', props.study.id), { params: { lang: lang.value, sections: chosen.value } })
        if (my === seq) data.value = r.sections || []
    } catch (e) {
        if (my === seq) error.value = e?.response?.data?.message || L('The Board pack could not be built.', 'تعذر إنشاء ملف مجلس الإدارة.')
    } finally {
        if (my === seq) loading.value = false
    }
}
onMounted(load)
watch([lang, chosen], load, { deep: true })

const fmt = (v, f) => {
    if (v === null || v === undefined || v === '') return ''
    if (typeof v === 'string') return v
    if (f === 'pct') return pfmt(v, 1, nf.value) + '%'
    if (f === 'd2') return pfmt(v, 2, nf.value)
    return pfmt(v, 0, nf.value)
}
const cellFmt = (t, r, j) => r.f || t.fmt?.[j] || 'int'
const isText = (t, r, j, v) => typeof v === 'string' || cellFmt(t, r, j) === 'text' || j === 0

const print = () => window.print()
const book = () => downloadFile(route('ap.studies.book', { study: props.study.id, lang: lang.value, sections: chosen.value }))
const today = computed(() => new Intl.DateTimeFormat(nf.value, { dateStyle: 'medium' }).format(new Date()))
</script>

<template>
    <Head :title="L('Board pack', 'ملف مجلس الإدارة') + ' — ' + study.name" />
    <AnalysisLayout active="studies" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="page wrap" data-part="pack">
            <div class="pagehead no-print">
                <div>
                    <h2>{{ L('Board pack', 'ملف مجلس الإدارة') }} — {{ study.name }}</h2>
                    <p class="lead mb0">{{ L('Preview of what will be printed. Each section starts on a new page. In the print window choose A4, landscape, and switch on background graphics.',
                        'معاينة لما سيُطبع. كل قسم يبدأ في صفحة جديدة. في نافذة الطباعة اختر A4 بالعرض وفعّل رسومات الخلفية.') }}</p>
                </div>
            </div>

            <div class="card no-print" data-part="pack-choose">
                <h3>{{ L('Sections to include', 'الأقسام المراد تضمينها') }}</h3>
                <div class="row mb2" style="flex-wrap:wrap;gap:6px 18px">
                    <label v-for="s in sections" :key="s.key" class="row" style="gap:6px;align-items:center">
                        <input v-model="chosen" type="checkbox" :value="s.key" :data-section="s.key"> {{ L(s.en, s.ar) }}
                    </label>
                </div>
                <div class="row" style="gap:8px;flex-wrap:wrap">
                    <button class="btn btn-amber sm" type="button" data-act="print" :disabled="!chosen.length || loading" @click="print">{{ L('Print or save as PDF', 'طباعة أو حفظ PDF') }}</button>
                    <button class="btn btn-line sm" type="button" data-act="book" @click="book">{{ L('Download in Excel', 'تحميل في Excel') }}</button>
                    <Link class="btn btn-line sm" :href="route('ap.studies.show', { study: study.id, step: 'share' })" data-act="back">{{ L('Back to the study', 'العودة إلى الدراسة') }}</Link>
                </div>
            </div>

            <div v-if="error" class="note" data-part="pack-error">{{ error }}</div>
            <div v-else-if="loading && !data.length" class="mute" data-part="pack-loading">{{ L('Building the pack…', 'جارٍ إنشاء الملف…') }}</div>
            <div v-else-if="!chosen.length" class="note" data-part="pack-empty">{{ L('Tick at least one section.', 'اختر قسماً واحداً على الأقل.') }}</div>

            <section v-for="s in data" :key="s.key" class="pack-sec" :data-sec="s.key">
                <div class="pack-h"><b>{{ study.name }}</b><span>{{ s.title }} · {{ today }}</span></div>
                <h2>{{ s.title }}</h2>
                <div v-for="(t, ti) in s.tables" :key="ti" class="card pack-flow" :data-table="`${s.key}-${ti}`">
                    <h3>{{ t.title }}</h3>
                    <div class="tw nomax" style="overflow-x:auto"><table>
                        <thead><tr><th v-for="(h, j) in t.head" :key="j" :class="{ num: j > 0 && t.fmt?.[j] !== 'text' }">{{ h }}</th></tr></thead>
                        <tbody>
                            <template v-for="(r, ri) in t.rows" :key="ri">
                                <tr v-if="r.k === 'head'" class="head" data-kind="head"><td :colspan="t.head.length">{{ r.c[0] }}</td></tr>
                                <tr v-else :class="{ tot: r.k === 'total', sub: r.k === 'sub' }" :data-kind="r.k">
                                    <td v-for="(v, j) in r.c" :key="j" :class="{ num: !isText(t, r, j, v), neg: !isText(t, r, j, v) && v < 0 }">{{ isText(t, r, j, v) ? v : fmt(v, cellFmt(t, r, j)) }}</td>
                                </tr>
                            </template>
                        </tbody>
                    </table></div>
                </div>
            </section>
        </div>
    </AnalysisLayout>
</template>
