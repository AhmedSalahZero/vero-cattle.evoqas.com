<script setup>
/**
 * Analysis/Data.vue — the "Data" tab
 * ─────────────────────────────────────────────────────────────────
 * Five Excel data sets feed Analysis & Planning (sales, purchases,
 * mortality, expenses, financial statements). For each one the user can
 * download the template, upload a file, SEE what the check found
 * (missing columns, rejected rows, warnings), and only then confirm.
 * Confirming replaces the data set (Mortality adds to what is there).
 *
 * Component Plan
 *  1. Props     — company, datasets[{id,title,append,q,who,grain,cols[{l,req,note}],extra,
 *                 count,from,to,months,last}], checks[{key,label,detail,sev,n,rows}],
 *                 herd[{type,bought,sold,died,on}]|null, mortality[{id,month,type,count,note}],
 *                 types[], canEdit, multiple, launcherUrl
 *  2. Actions   — template · upload → check dialog → confirm / cancel · export loaded data ·
 *                 view rows (search, pages) · clear (with confirm) · mortality add / delete
 *  3. Content   — one card per data set (counts, period, last upload, buttons) ·
 *                 data-quality list (sales) · herd table · mortality entry
 *  4. Filters   — search box inside the "view data" dialog
 *  5. Permissions — everything that changes data needs canEdit; viewers can still
 *                 download the template, export and view rows
 *  6. Mobile/RTL — cards wrap; tables scroll sideways; dir comes from <html>
 */
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import axios from 'axios'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import StatementsEntry from './Studies/Fields/StatementsEntry.vue'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({
    company:     Object,
    datasets:    { type: Array, default: () => [] },
    checks:      { type: Array, default: () => [] },
    herd:        { type: Array, default: null },
    mortality:   { type: Array, default: () => [] },
    types:       { type: Array, default: () => [] },
    statementsForm: { type: Object, default: null },
    canEdit:     Boolean,
    multiple:    Boolean,
    launcherUrl: String,
})

const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const num = (v) => Number(v ?? 0).toLocaleString(isRtl.value ? 'ar-EG' : 'en-US')

const TITLES = {
    sales:      ['Sales and herd data', 'بيانات المبيعات والقطيع'],
    purchases:  ['Purchases', 'المشتريات'],
    mortality:  ['Mortality', 'النفوق'],
    expenses:   ['Expenses', 'المصروفات'],
    statements: ['Financial statements', 'القوائم المالية'],
}
const titleOf = (d) => (TITLES[d.id] ? L(...TITLES[d.id]) : d.title)

// ── Upload and check ───────────────────────────────────────────────
const busy       = ref('')           // dataset id being uploaded
const uploadErr  = ref('')
const checking   = ref(null)         // the server's check result, shown in the dialog
const confirming = ref(false)
const fileInputs = ref({})

function pick(d) {
    uploadErr.value = ''
    fileInputs.value[d.id]?.click()
}

async function onFile(d, event) {
    const file = event.target.files?.[0]
    if (!file) return
    busy.value = d.id
    uploadErr.value = ''
    try {
        const body = new FormData()
        body.append('file', file)
        const { data } = await axios.post(route('ap.data.upload', d.id), body)
        checking.value = { ...data, title: titleOf(d) }
    } catch (e) {
        const errors = e?.response?.data?.errors
        uploadErr.value = errors?.file?.[0] || e?.response?.data?.message
            || L('The file could not be checked. Please try again.', 'تعذر فحص الملف. حاول مرة أخرى.')
    } finally {
        busy.value = ''
        event.target.value = ''
    }
}

const canConfirm = computed(() => !!checking.value && checking.value.loaded > 0 && !confirming.value)

function confirmUpload() {
    if (!canConfirm.value) return
    confirming.value = true
    router.post(route('ap.data.commit', checking.value.dataset), { token: checking.value.token }, {
        preserveScroll: true,
        onSuccess: () => { checking.value = null },
        onError:   (errs) => { uploadErr.value = Object.values(errs)[0] || '' ; checking.value = null },
        onFinish:  () => { confirming.value = false },
    })
}
const cancelUpload = () => { checking.value = null }

const shownIssues = computed(() => checking.value?.issues ?? [])

// ── Clear ───────────────────────────────────────────────────────────
const clearing = ref(null)
function doClear() {
    const id = clearing.value.id
    router.delete(route('ap.data.clear', id), { preserveScroll: true, onFinish: () => { clearing.value = null } })
}

// ── View rows ───────────────────────────────────────────────────────
const viewing = ref(null)            // { dataset, title }
const view    = ref({ columns: [], rows: [], total: 0, page: 1, pages: 1 })
const search  = ref('')
const loadingRows = ref(false)

async function loadRows(page = 1) {
    loadingRows.value = true
    try {
        const { data } = await axios.get(route('ap.data.rows', viewing.value.dataset), { params: { q: search.value, page } })
        view.value = data
    } finally {
        loadingRows.value = false
    }
}
function openRows(d) {
    viewing.value = { dataset: d.id, title: titleOf(d) }
    search.value = ''
    view.value = { columns: [], rows: [], total: 0, page: 1, pages: 1 }
    loadRows(1)
}
const closeRows = () => { viewing.value = null }

// ── Mortality entry ─────────────────────────────────────────────────
const mort = ref({ month: '', type: '', count: '', note: '' })
const mortErr = ref({})
function addMortality() {
    mortErr.value = {}
    router.post(route('ap.data.mortality.store'), { ...mort.value }, {
        preserveScroll: true,
        onSuccess: () => { mort.value = { month: '', type: '', count: '', note: '' } },
        onError:   (errs) => { mortErr.value = errs },
    })
}
function removeMortality(m) {
    router.delete(route('ap.data.mortality.destroy', m.id), { preserveScroll: true })
}

// ── Display helpers ─────────────────────────────────────────────────
const sevClass = (s) => (s === 'high' || s === 'bad' ? 'bad' : '')
const issuesTotal = computed(() => checking.value?.issues_total ?? 0)
</script>

<template>
    <Head :title="L('Data', 'البيانات')" />

    <AnalysisLayout active="data" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2>{{ L('Data', 'البيانات') }}</h2>
                <p class="lead">
                    {{ L('Upload your Excel files here, or type the financial statements directly on screen. Each file is checked first — you see what was found and confirm before anything is saved.',
                         'ارفع ملفات الإكسل هنا، أو اكتب القوائم المالية مباشرة على الشاشة. يتم فحص كل ملف أولاً — ترى النتيجة وتؤكد قبل حفظ أي شيء.') }}
                </p>
            </div>
        </div>

        <div v-if="!canEdit" class="note">
            {{ L('You can view and download the data but not change it. Ask your company administrator.',
                 'يمكنك عرض البيانات وتنزيلها دون تغييرها. اطلب ذلك من مسؤول الشركة.') }}
        </div>
        <div v-if="uploadErr" class="note bad" role="alert">{{ uploadErr }}</div>

        <!-- One card per data set -->
        <div v-for="d in datasets" :key="d.id" class="card" :data-dataset="d.id">
            <div class="row">
                <h3 class="grow">{{ titleOf(d) }}</h3>
                <span class="badge" :class="{ ok: d.count > 0 }">
                    {{ d.count > 0 ? num(d.count) + ' ' + L('rows', 'صف') : L('No data yet', 'لا توجد بيانات') }}
                </span>
            </div>
            <p class="mute small">{{ d.grain }}</p>

            <p v-if="d.count > 0" class="small">
                {{ L('Period', 'الفترة') }}: <b>{{ d.from }} → {{ d.to }}</b>
                <template v-if="d.months"> · {{ num(d.months) }} {{ L('months', 'شهر') }}</template>
            </p>
            <p v-if="d.last" class="mute small">
                {{ L('Last upload', 'آخر رفع') }}: {{ d.last.file }} · {{ d.last.at }} ·
                {{ num(d.last.loaded) }} {{ L('loaded', 'تم تحميله') }}
                <template v-if="d.last.rejected"> · {{ num(d.last.rejected) }} {{ L('rejected', 'مرفوض') }}</template>
            </p>

            <div class="row mt3">
                <a class="btn btn-line sm" :href="route('ap.data.template', d.id)">{{ L('Download template', 'تنزيل النموذج') }}</a>
                <template v-if="canEdit">
                    <button class="btn btn-amber sm" type="button" :disabled="busy === d.id" @click="pick(d)">
                        {{ busy === d.id ? L('Checking…', 'جارٍ الفحص…') : L('Upload Excel', 'رفع ملف إكسل') }}
                    </button>
                    <input :ref="(el) => (fileInputs[d.id] = el)" type="file" hidden
                           accept=".xlsx,.xls,.csv,.txt" @change="onFile(d, $event)" />
                </template>
                <template v-if="d.count > 0">
                    <button class="btn btn-line sm" type="button" @click="openRows(d)">{{ L('View data', 'عرض البيانات') }}</button>
                    <a class="btn btn-line sm" :href="route('ap.data.export', d.id)">{{ L('Export', 'تصدير') }}</a>
                    <button v-if="canEdit" class="btn btn-line sm" type="button" @click="clearing = d">{{ L('Clear', 'مسح') }}</button>
                </template>
            </div>
        </div>

        <!-- Financial statements typed on screen (alternative to the Excel upload) -->
        <StatementsEntry v-if="statementsForm" :form="statementsForm" :can-edit="canEdit" :key="statementsForm.saved + '' + (datasets.find((x) => x.id === 'statements')?.count || 0)" />

        <!-- Mortality entry (adds, never replaces) -->
        <div class="card" data-section="mortality">
            <h3>{{ L('Mortality entries', 'سجل النفوق') }}</h3>
            <div v-if="canEdit" class="row mb2">
                <input v-model="mort.month" class="inp" type="month" :aria-label="L('Month', 'الشهر')" />
                <input v-model="mort.type" class="inp w200" list="ap-types" :placeholder="L('Cattle type', 'نوع الماشية')" />
                <datalist id="ap-types"><option v-for="t in types" :key="t" :value="t" /></datalist>
                <input v-model="mort.count" class="inp w120" type="number" min="1" :placeholder="L('Head died', 'عدد النافق')" />
                <input v-model="mort.note" class="inp w200" :placeholder="L('Note (optional)', 'ملاحظة (اختياري)')" />
                <button class="btn btn-amber sm" type="button" @click="addMortality">{{ L('Add', 'إضافة') }}</button>
            </div>
            <p v-for="(msg, k) in mortErr" :key="k" class="note bad">{{ msg }}</p>

            <div v-if="mortality.length" class="tw nomax">
                <table>
                    <thead><tr>
                        <th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Cattle type', 'النوع') }}</th>
                        <th>{{ L('Head', 'الرأس') }}</th><th>{{ L('Note', 'ملاحظة') }}</th><th v-if="canEdit"></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="m in mortality" :key="m.id">
                            <td>{{ m.month }}</td><td>{{ m.type }}</td><td>{{ num(m.count) }}</td><td>{{ m.note }}</td>
                            <td v-if="canEdit">
                                <button class="btn btn-line sm" type="button" @click="removeMortality(m)">{{ L('Delete', 'حذف') }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="mute small">{{ L('No mortality recorded yet.', 'لا يوجد نفوق مسجل بعد.') }}</p>
        </div>

        <!-- Herd on hand -->
        <div v-if="herd" class="card" data-section="herd">
            <h3>{{ L('Herd on hand', 'القطيع الحالي') }}</h3>
            <p class="mute small">{{ L('Bought − sold − died, by cattle type.', 'المشتريات − المبيعات − النفوق، حسب نوع الماشية.') }}</p>
            <div class="tw nomax">
                <table>
                    <thead><tr>
                        <th>{{ L('Cattle type', 'النوع') }}</th><th>{{ L('Bought', 'مشترى') }}</th>
                        <th>{{ L('Sold', 'مباع') }}</th><th>{{ L('Died', 'نافق') }}</th><th>{{ L('On hand', 'متبقٍ') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in herd" :key="r.type">
                            <td>{{ r.type }}</td><td>{{ num(r.bought) }}</td><td>{{ num(r.sold) }}</td>
                            <td>{{ num(r.died) }}</td><td :class="{ bad: r.on < 0 }"><b>{{ num(r.on) }}</b></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Data quality (sales) -->
        <div v-if="checks.length" class="card" data-section="checks">
            <h3>{{ L('Sales data quality', 'جودة بيانات المبيعات') }}</h3>
            <div v-for="c in checks" :key="c.key" class="row mb2" :data-check="c.key">
                <span class="badge" :class="sevClass(c.sev)">{{ c.n === 0 ? '✓' : num(c.n) }}</span>
                <span class="grow">{{ c.label }}
                    <span v-if="c.n > 0" class="mute small"> — {{ c.detail }}
                        ({{ L('rows', 'الصفوف') }}: {{ c.rows.join(', ') }}<template v-if="c.n > c.rows.length">…</template>)</span>
                </span>
            </div>
        </div>

        <!-- Check dialog -->
        <div v-if="checking" class="modal-bg" role="dialog" aria-modal="true" data-dialog="check">
            <div class="modal">
                <h3>{{ L('Check result', 'نتيجة الفحص') }} — {{ checking.title }}</h3>
                <p class="mute small">{{ checking.file }}<template v-if="checking.sheet"> · {{ checking.sheet }}</template></p>

                <div v-if="checking.missing.length" class="note bad" data-part="missing">
                    {{ L('These columns were not found:', 'لم يتم العثور على هذه الأعمدة:') }}
                    <b>{{ checking.missing.join(', ') }}</b>
                </div>

                <div class="tiles">
                    <div class="tile"><span>{{ L('Rows read', 'صفوف مقروءة') }}</span><b>{{ num(checking.read) }}</b></div>
                    <div class="tile ok"><span>{{ L('Will be loaded', 'سيتم تحميلها') }}</span><b>{{ num(checking.loaded) }}</b></div>
                    <div class="tile" :class="{ warn: checking.rejected > 0 }"><span>{{ L('Rejected', 'مرفوضة') }}</span><b>{{ num(checking.rejected) }}</b></div>
                    <div class="tile" :class="{ warn: checking.warnings > 0 }"><span>{{ L('Warnings', 'تنبيهات') }}</span><b>{{ num(checking.warnings) }}</b></div>
                </div>

                <div v-if="shownIssues.length" class="tw" data-part="issues">
                    <table>
                        <thead><tr><th>{{ L('Row', 'الصف') }}</th><th></th><th>{{ L('What was found', 'ما تم العثور عليه') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(i, k) in shownIssues" :key="k">
                                <td>{{ i.row || '—' }}</td>
                                <td><span class="badge" :class="{ bad: i.lvl === 'error' }">{{ i.lvl === 'error' ? L('Rejected', 'مرفوض') : L('Warning', 'تنبيه') }}</span></td>
                                <td>{{ i.msg }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="issuesTotal > shownIssues.length" class="mute small">
                    {{ L('Showing the first', 'عرض أول') }} {{ num(shownIssues.length) }} {{ L('of', 'من') }} {{ num(issuesTotal) }}.
                </p>

                <div v-if="checking.loaded > 0 && !checking.append && checking.existing > 0" class="note" data-part="replace">
                    {{ L('Confirming will replace the ' + num(checking.existing) + ' rows now saved here.',
                         'التأكيد سيستبدل ' + num(checking.existing) + ' صف محفوظ حالياً.') }}
                </div>
                <div v-if="checking.loaded > 0 && checking.append" class="note ok" data-part="append">
                    {{ L('These rows will be added to the existing data.', 'ستتم إضافة هذه الصفوف إلى البيانات الحالية.') }}
                </div>
                <div v-if="checking.loaded === 0" class="note bad" data-part="none">
                    {{ L('No row can be loaded. Fix the file and upload it again.', 'لا يمكن تحميل أي صف. صحح الملف وارفعه مرة أخرى.') }}
                </div>

                <div class="acts">
                    <button class="btn btn-line" type="button" @click="cancelUpload">{{ L('Cancel', 'إلغاء') }}</button>
                    <button class="btn btn-amber" type="button" data-act="confirm" :disabled="!canConfirm" @click="confirmUpload">
                        {{ L('Confirm and save', 'تأكيد وحفظ') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Clear dialog -->
        <div v-if="clearing" class="modal-bg" role="dialog" aria-modal="true" data-dialog="clear">
            <div class="modal">
                <h3>{{ L('Clear this data?', 'مسح هذه البيانات؟') }}</h3>
                <p>{{ L('All saved rows of', 'سيتم حذف كل الصفوف المحفوظة في') }} <b>{{ titleOf(clearing) }}</b> {{ L('will be deleted.', '.') }}</p>
                <div class="acts">
                    <button class="btn btn-line" type="button" @click="clearing = null">{{ L('Cancel', 'إلغاء') }}</button>
                    <button class="btn btn-amber" type="button" data-act="clear" @click="doClear">{{ L('Clear', 'مسح') }}</button>
                </div>
            </div>
        </div>

        <!-- View rows dialog -->
        <div v-if="viewing" class="modal-bg" role="dialog" aria-modal="true" data-dialog="rows">
            <div class="modal wide">
                <h3>{{ viewing.title }} <span class="mute small">({{ num(view.total) }})</span></h3>
                <div class="row mb2">
                    <input v-model="search" class="inp w200" :placeholder="L('Search', 'بحث')" @keyup.enter="loadRows(1)" />
                    <button class="btn btn-line sm" type="button" data-act="search" @click="loadRows(1)">{{ L('Search', 'بحث') }}</button>
                </div>
                <div class="tw">
                    <table>
                        <thead><tr><th v-for="c in view.columns" :key="c.k">{{ c.l }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(r, i) in view.rows" :key="i">
                                <td v-for="c in view.columns" :key="c.k">{{ c.num && r[c.k] !== null ? num(r[c.k]) : r[c.k] }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="row mt3">
                    <button class="btn btn-line sm" type="button" data-act="prev" :disabled="loadingRows || view.page <= 1" @click="loadRows(view.page - 1)">‹</button>
                    <span class="small">{{ view.page }} / {{ view.pages }}</span>
                    <button class="btn btn-line sm" type="button" data-act="next" :disabled="loadingRows || view.page >= view.pages" @click="loadRows(view.page + 1)">›</button>
                    <span class="grow"></span>
                    <button class="btn btn-line" type="button" @click="closeRows">{{ L('Close', 'إغلاق') }}</button>
                </div>
            </div>
        </div>
    </AnalysisLayout>
</template>
