<script setup>
/**
 * Fields/SharePanel.vue — create, copy and delete the read-only links of one study
 * ─────────────────────────────────────────────────────────────────
 * 📌 METHODOLOGY REFERENCE: StudyShareLinkLifecycle (#69). The server decides everything (expiry, sections, who may);
 * this panel only asks and shows.
 *
 * Component Plan
 *  1. Props     — studyId, studyName, canEdit (edit financial studies)
 *  2. Actions   — create a link (label, last valid day, parts to show, print allowed) · copy the address (new and existing active links)
 *                 · delete a link (asks once more)
 *  3. Content   — what a viewer can and cannot do · the form · the new link with a Copy button · the study's links:
 *                 label, parts, last day, views, status (active / expired / deleted)
 *  4. Filters   — none
 *  5. Permissions — without edit rights the panel only explains, and asks the server for nothing (the list is a secret)
 *  6. Mobile/RTL — the list scrolls sideways inside .tw; the address field stays left-to-right inside an RTL page
 */
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({
    studyId:   { type: Number, required: true },
    studyName: { type: String, default: '' },
    canEdit:   { type: Boolean, default: false },
})

const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const dateLabel = (v) => {
    if (!v) return '—'
    const d = /^\d{4}-\d{2}-\d{2}$/.test(v) ? new Date(`${v}T12:00:00`) : new Date(v)
    return new Intl.DateTimeFormat(lang.value, { dateStyle: 'medium' }).format(d)
}
const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const plusDays = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return d }

const links = ref([])
const defaults = reactive({ days: 30, max_days: 365 })
const loading = ref(false)
const error = ref('')
const fresh = ref(null)        // the link just made: { url, label }
const copied = ref('')         // the address last copied
const confirming = ref(0)      // the id of the link whose delete is waiting for a second click
const busy = ref(false)
const errors = reactive({})

const form = reactive({ label: '', expires_on: ymd(plusDays(30)), fc: true, fp: true, var: false, allow_print: false })
const minDay = computed(() => ymd(new Date()))
const maxDay = computed(() => ymd(plusDays(defaults.max_days)))

const PARTS = {
    fc:  { en: 'Steps 1–7 (Assumptions to Sales)',      ar: 'الخطوات ١–٧ (من الافتراضات إلى المبيعات)' },
    fp:  { en: 'Steps 8–13 (Manpower to Summary)',      ar: 'الخطوات ٨–١٣ (من القوى العاملة إلى الملخص)' },
    var: { en: 'Variance and actuals',            ar: 'الانحرافات والفعلي' },
}
const partName = (k) => L(PARTS[k].en, PARTS[k].ar)
const STATUS = {
    active:  { en: 'Active',  ar: 'ساري',   cls: 'b-green' },
    expired: { en: 'Expired', ar: 'منتهٍ',  cls: 'b-amber' },
    deleted: { en: 'Deleted', ar: 'محذوف',  cls: 'b-red' },
}

async function load() {
    if (!props.canEdit) return
    loading.value = true
    error.value = ''
    try {
        const { data } = await axios.get(route('ap.studies.shares', props.studyId))
        links.value = data?.links ?? []
        if (data?.defaults) {
            defaults.days = data.defaults.days
            defaults.max_days = data.defaults.max_days
        }
    } catch (e) {
        error.value = e?.response?.data?.message || L('The links could not be loaded.', 'تعذّر تحميل الروابط.')
    } finally {
        loading.value = false
    }
}
onMounted(() => {
    form.expires_on = ymd(plusDays(defaults.days))
    load()
})

const noPart = computed(() => !form.fc && !form.fp && !form.var)

async function create() {
    if (busy.value || noPart.value) return
    busy.value = true
    error.value = ''
    for (const k of Object.keys(errors)) delete errors[k]
    try {
        const sections = ['fc', 'fp', 'var'].filter((k) => form[k])
        const { data } = await axios.post(route('ap.studies.shares.store', props.studyId), {
            label: form.label, expires_on: form.expires_on, sections, allow_print: form.allow_print,
        })
        fresh.value = { url: data.link.url, label: data.link.label }
        copied.value = ''
        form.label = ''
        await load()
    } catch (e) {
        const errs = e?.response?.data?.errors
        if (errs) { for (const [k, v] of Object.entries(errs)) errors[k] = Array.isArray(v) ? v[0] : v }
        else error.value = e?.response?.data?.message || L('The link could not be created.', 'تعذّر إنشاء الرابط.')
    } finally {
        busy.value = false
    }
}

async function copy(url) {
    if (!url) return
    try {
        await navigator.clipboard.writeText(url)
        copied.value = url
    } catch (e) {
        // no clipboard permission: select the address so the user can copy it by hand
        const el = document.querySelector('[data-part="fresh-url"]')
        if (el && el.select) el.select()
        copied.value = ''
    }
}

async function remove(l) {
    if (confirming.value !== l.id) { confirming.value = l.id; return }
    confirming.value = 0
    try {
        const { data } = await axios.delete(route('ap.studies.shares.destroy', [props.studyId, l.id]))
        links.value = data?.links ?? []
        if (fresh.value && fresh.value.url === l.url) fresh.value = null
    } catch (e) {
        error.value = e?.response?.data?.message || L('The link could not be deleted.', 'تعذّر حذف الرابط.')
    }
}
</script>

<template>
    <div data-part="share-panel">
        <p class="small mute mb2" data-part="share-help">
            {{ L('Anyone who has a link can read the parts you choose, without an account. They cannot change anything. The link shows the study as it is now, so later changes appear for them too. It stops working after its last day, or as soon as you delete it.',
                 'كل من لديه الرابط يستطيع قراءة الأجزاء التي تختارها دون حساب، ولا يستطيع تغيير أي شيء. يعرض الرابط الدراسة كما هي الآن، فتظهر لهم التعديلات اللاحقة أيضاً. يتوقف الرابط بعد آخر يوم له أو فور حذفك له.') }}
        </p>

        <div v-if="!canEdit" class="note" data-part="no-rights">
            {{ L('Creating links needs the right to edit financial studies. Ask your company administrator.',
                 'إنشاء الروابط يتطلب صلاحية تعديل الدراسات المالية. اطلب ذلك من مدير الشركة.') }}
        </div>

        <template v-else>
            <div v-if="error" class="note mb2" data-part="share-error">{{ error }}</div>

            <!-- A new link -->
            <form class="card mb3" data-part="share-form" @submit.prevent="create">
                <h4 class="mb2">{{ L('New link', 'رابط جديد') }}</h4>
                <div class="row" style="align-items:flex-end">
                    <div class="fld grow">
                        <label for="sh-label">{{ L('Label (who it is for)', 'الاسم (لمن الرابط)') }}</label>
                        <input dir="auto" id="sh-label" v-model="form.label" class="inp" type="text" maxlength="100" data-field="label"
                               :placeholder="L('e.g. Bank – Misr', 'مثال: بنك مصر')" />
                        <div v-if="errors.label" class="err-txt" data-err="label">{{ errors.label }}</div>
                    </div>
                    <div class="fld">
                        <label for="sh-exp">{{ L('Last valid day', 'آخر يوم صلاحية') }}</label>
                        <input id="sh-exp" v-model="form.expires_on" class="inp" type="date" :min="minDay" :max="maxDay" data-field="expires_on" />
                        <div v-if="errors.expires_on" class="err-txt" data-err="expires_on">{{ errors.expires_on }}</div>
                    </div>
                </div>
                <div class="fld">
                    <label>{{ L('What they can see', 'ما يستطيعون رؤيته') }}</label>
                    <div class="row" style="gap:18px">
                        <label v-for="k in ['fc', 'fp', 'var']" :key="k" class="small"><input v-model="form[k]" type="checkbox" :data-part-check="k" /> {{ partName(k) }}</label>
                    </div>
                    <div class="small mute">{{ L('Variance shows your actual figures, so it is off unless you tick it.', 'الانحرافات تعرض أرقامك الفعلية، لذلك هي مغلقة ما لم تحددها.') }}</div>
                    <div v-if="errors.sections" class="err-txt" data-err="sections">{{ errors.sections }}</div>
                    <div v-else-if="noPart" class="err-txt" data-err="no-part">{{ L('Choose at least one part.', 'اختر جزءاً واحداً على الأقل.') }}</div>
                </div>
                <div class="fld">
                    <label class="small"><input v-model="form.allow_print" type="checkbox" data-part-check="print" /> {{ L('Allow printing', 'السماح بالطباعة') }}</label>
                </div>
                <div class="acts" style="margin-top:0">
                    <button class="btn btn-amber" type="submit" data-act="create-link" :disabled="busy || noPart">{{ L('Create link', 'إنشاء الرابط') }}</button>
                </div>
            </form>

            <!-- The link just made -->
            <div v-if="fresh" class="card mb3" data-part="fresh">
                <b>{{ L('Link created', 'تم إنشاء الرابط') }}<template v-if="fresh.label"> — {{ fresh.label }}</template></b>
                <div class="row" style="margin-top:8px;flex-wrap:nowrap">
                    <input class="inp grow" type="text" readonly dir="ltr" :value="fresh.url" data-part="fresh-url" @focus="$event.target.select()" />
                    <button class="btn" type="button" data-act="copy-fresh" @click="copy(fresh.url)">{{ copied === fresh.url ? L('Copied ✓', 'تم النسخ ✓') : L('Copy', 'نسخ') }}</button>
                </div>
            </div>

            <!-- The study's links -->
            <h4 class="mb2">{{ L('Links of this study', 'روابط هذه الدراسة') }}</h4>
            <div v-if="loading && !links.length" class="mute" data-part="share-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
            <div v-else-if="!links.length" class="mute" data-part="share-empty">{{ L('No link yet.', 'لا يوجد رابط بعد.') }}</div>
            <div v-else class="tw nomax">
                <table data-part="share-list">
                    <thead>
                        <tr>
                            <th class="text-start">{{ L('Label', 'الاسم') }}</th>
                            <th class="text-start">{{ L('Shows', 'يعرض') }}</th>
                            <th class="text-start">{{ L('Last valid day', 'آخر يوم') }}</th>
                            <th class="text-start">{{ L('Opened', 'مرات الفتح') }}</th>
                            <th class="text-start">{{ L('Status', 'الحالة') }}</th>
                            <th class="text-start"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="l in links" :key="l.id" :data-link="l.id" :data-status="l.status">
                            <td class="text-start">{{ l.label || '—' }}</td>
                            <td class="text-start">
                                <span v-for="k in l.sections" :key="k" class="badge" style="margin-inline-end:4px">{{ partName(k) }}</span>
                                <span v-if="l.allow_print" class="badge" style="margin-inline-end:4px">{{ L('Print', 'طباعة') }}</span>
                            </td>
                            <td class="text-start">{{ dateLabel(l.expires_on) }}</td>
                            <td class="text-start">{{ l.view_count }}<span v-if="l.last_viewed_at" class="mute small"> · {{ dateLabel(l.last_viewed_at) }}</span></td>
                            <td class="text-start"><span class="badge" :class="STATUS[l.status]?.cls" data-part="link-status">{{ L(STATUS[l.status]?.en, STATUS[l.status]?.ar) }}</span></td>
                            <td class="text-start">
                                <div class="row" style="gap:6px;flex-wrap:nowrap">
                                    <button v-if="l.url" class="btn btn-line sm" type="button" data-act="copy" @click="copy(l.url)">{{ copied === l.url ? L('Copied ✓', 'تم ✓') : L('Copy', 'نسخ') }}</button>
                                    <button v-if="l.status !== 'deleted'" class="btn sm" :class="confirming === l.id ? 'btn-red' : 'btn-line'" type="button" data-act="delete-link" @click="remove(l)">
                                        {{ confirming === l.id ? L('Really delete?', 'تأكيد الحذف؟') : L('Delete', 'حذف') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
