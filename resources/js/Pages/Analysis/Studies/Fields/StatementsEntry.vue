<script setup>
/**
 * StatementsEntry — type the three financial statements on screen.
 *
 * The second way (besides the Excel upload) to give Analysis & Planning its statements.
 * Both end in the same table, so reports and plans read them the same way.
 *
 * 📌 METHODOLOGY REFERENCE: StatementsOnScreenEntry (#90)
 *
 * Props   form     { months:['YYYY-MM'], lines:[{stmt,section,line,vals}], saved:bool }
 *         canEdit  false → the grid is read-only, no Save
 * Actions switch statement · first month · number of months (3–36) · edit line / amount ·
 *         add line to a section · add section · remove a line · Save (POST ap.data.statements.store)
 * Live totals (for comfort only — the reports recalculate from saved lines):
 *   Income Statement: Net result = Revenue + Other income − all other sections
 *   Balance Sheet:    Assets, Liabilities + Equity and the difference per month
 *   Cash Flow:        Operating + Investing + Financing = net change in cash
 */
import { computed, reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({ form: { type: Object, required: true }, canEdit: Boolean })

const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const fmt = (v) => Number(v ?? 0).toLocaleString(isRtl.value ? 'ar-EG' : 'en-US', { maximumFractionDigits: 0 })

const STMTS = [
    ['Income Statement', 'قائمة الدخل'],
    ['Balance Sheet', 'الميزانية'],
    ['Cash Flow', 'التدفقات النقدية'],
]
const stmt = ref('Income Statement')

const first = ref(props.form.months?.[0] || `${new Date().getFullYear()}-01`)
const count = ref(props.form.months?.length || 12)
const months = computed(() => {
    let [y, m] = first.value.split('-').map(Number)
    const out = []
    const n = Math.max(3, Math.min(36, Number(count.value) || 12))
    for (let i = 0; i < n; i++) {
        out.push(`${y}-${String(m).padStart(2, '0')}`)
        if (++m > 12) { m = 1; y++ }
    }
    return out
})

const lines = reactive((props.form.lines || []).map((l) => ({ stmt: l.stmt, section: l.section, line: l.line, vals: { ...(l.vals || {}) } })))
const saving = ref(false)
const errors = ref({})

const sections = computed(() => {
    const out = []
    for (const l of lines) if (l.stmt === stmt.value && !out.includes(l.section)) out.push(l.section)
    return out
})
const inSection = (s) => lines.filter((l) => l.stmt === stmt.value && l.section === s)

const addLine = (s) => lines.push({ stmt: stmt.value, section: s, line: '', vals: {} })
const removeLine = (l) => lines.splice(lines.indexOf(l), 1)
const newSection = ref('')
function addSection() {
    const s = newSection.value.trim()
    if (!s) return
    addLine(s)
    newSection.value = ''
}

const val = (l, ym) => (l.vals[ym] === undefined || l.vals[ym] === null ? '' : l.vals[ym])
function setVal(l, ym, e) {
    const t = e.target.value
    if (t === '') delete l.vals[ym]
    else l.vals[ym] = t
}

// Live totals: bad text counts as 0 on screen; the server rejects it on Save.
const n = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0)
const sectionSum = (s, ym) => inSection(s).reduce((a, l) => a + n(l.vals[ym]), 0)
const has = (s, w) => s.toLowerCase().includes(w)

function totals(ym) {
    const secs = sections.value
    if (stmt.value === 'Income Statement') {
        let plus = 0, minus = 0
        for (const s of secs) {
            const t = sectionSum(s, ym)
            if (has(s, 'revenue') || has(s, 'other income')) plus += t
            else minus += t
        }
        return [[L('Net result', 'صافي النتيجة'), plus - minus]]
    }
    if (stmt.value === 'Balance Sheet') {
        let A = 0, LE = 0
        for (const s of secs) {
            const t = sectionSum(s, ym)
            if (has(s, 'asset')) A += t
            else if (has(s, 'liabilit') || has(s, 'equity') || has(s, 'capital')) LE += t
        }
        return [[L('Assets', 'الأصول'), A], [L('Liabilities + equity', 'الالتزامات + حقوق الملكية'), LE], [L('Difference', 'الفرق'), A - LE]]
    }
    return [[L('Net change in cash', 'صافي التغير في النقد'), secs.reduce((a, s) => a + sectionSum(s, ym), 0)]]
}
const totalCount = computed(() => totals(months.value[0]).length)

function save() {
    saving.value = true
    errors.value = {}
    router.post(route('ap.data.statements.store'), { months: months.value, lines: lines.map((l) => ({ ...l })) }, {
        preserveScroll: true,
        onError: (e) => { errors.value = e },
        onFinish: () => { saving.value = false },
    })
}
const errorList = computed(() => Object.values(errors.value))
</script>

<template>
    <div class="card" data-section="stmt-entry">
        <div class="row">
            <h3 class="grow">{{ L('Enter the financial statements on screen', 'إدخال القوائم المالية على الشاشة') }}</h3>
            <span class="badge" :class="{ ok: form.saved }">{{ form.saved ? L('Saved', 'محفوظ') : L('Not saved yet', 'لم تُحفظ بعد') }}</span>
        </div>
        <p class="mute small">
            {{ L('Type the amounts month by month, or upload an Excel file above — either way works. Saving here replaces the statements already loaded.',
                 'اكتب المبالغ شهراً بشهر، أو ارفع ملف إكسل أعلاه — الطريقتان متاحتان. الحفظ هنا يستبدل القوائم المحملة.') }}
        </p>

        <div class="row mb2">
            <button v-for="s in STMTS" :key="s[0]" type="button" class="btn sm" :class="stmt === s[0] ? 'btn-amber' : 'btn-line'"
                    :data-stmt="s[0]" @click="stmt = s[0]">{{ L(...s) }}</button>
            <label class="small ms-auto">{{ L('First month', 'أول شهر') }}
                <input v-model="first" class="inp" type="month" data-act="stm-first" :disabled="!canEdit" />
            </label>
            <label class="small">{{ L('Months', 'الأشهر') }}
                <input v-model.number="count" class="inp" type="number" min="3" max="36" data-act="stm-count" style="width:5rem" :disabled="!canEdit" />
            </label>
        </div>

        <div v-if="errorList.length" class="note bad" role="alert">
            <div v-for="(e, i) in errorList.slice(0, 6)" :key="i">{{ e }}</div>
        </div>

        <div class="tw nomax">
            <table class="tbl">
                <thead>
                    <tr>
                        <th class="text-start">{{ L('Line item', 'البند') }}</th>
                        <th v-for="ym in months" :key="ym" class="text-end">{{ ym }}</th>
                        <th v-if="canEdit"></th>
                    </tr>
                </thead>
                <tbody v-for="s in sections" :key="s">
                    <tr class="grp"><td :colspan="months.length + 2"><b>{{ s }}</b></td></tr>
                    <tr v-for="(l, i) in inSection(s)" :key="s + i" data-row="line">
                        <td><input dir="auto" v-model="l.line" class="inp" type="text" maxlength="250" :disabled="!canEdit" :aria-label="L('Line item', 'البند')" /></td>
                        <td v-for="ym in months" :key="ym">
                            <input :value="val(l, ym)" class="inp text-end" type="number" step="any" :disabled="!canEdit" :data-ym="ym" @input="setVal(l, ym, $event)" />
                        </td>
                        <td v-if="canEdit"><button type="button" class="btn btn-line sm" data-act="stm-remove" @click="removeLine(l)">✕</button></td>
                    </tr>
                    <tr v-if="canEdit">
                        <td :colspan="months.length + 2"><button type="button" class="btn btn-line sm" data-act="stm-add" @click="addLine(s)">+ {{ L('Add line', 'إضافة بند') }}</button></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr v-for="i in totalCount" :key="i" class="tot" data-row="total">
                        <td><b>{{ totals(months[0])[i - 1][0] }}</b></td>
                        <td v-for="ym in months" :key="ym" class="text-end"><b>{{ fmt(totals(ym)[i - 1][1]) }}</b></td>
                        <td v-if="canEdit"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div v-if="canEdit" class="row mt3">
            <input dir="auto" v-model="newSection" class="inp" type="text" maxlength="250" :placeholder="L('New section name', 'اسم قسم جديد')" data-act="stm-section-name" />
            <button type="button" class="btn btn-line sm" data-act="stm-section" @click="addSection">{{ L('Add section', 'إضافة قسم') }}</button>
            <span class="grow"></span>
            <button type="button" class="btn btn-amber" data-act="stm-save" :disabled="saving" @click="save">
                {{ saving ? L('Saving…', 'جارٍ الحفظ…') : L('Save statements', 'حفظ القوائم') }}
            </button>
        </div>
    </div>
</template>
