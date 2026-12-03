<script setup>
/**
 * Steps/VarianceActuals.vue — Variance, page 2: actual figures of one month (port of V8 varActuals)
 * Component Plan
 *  1. Props   — doc (the useVarDoc object: doc, act figures from the server), canEdit
 *  2. Actions — pick the month to enter · type a figure (empty clears it) · fill the herd figures from the Data tab ·
 *               clear this month · clear all typed figures · load sample actual figures ·
 *               download the Excel template (F9) · upload the filled template (F9; the figures are put in the document and saved like typed ones)
 *  3. Content — month card with progress · 1 herd by cattle type (head, kg and EGP of purchases and sales, head died; average weight and
 *               price per kg worked out by the server) · 2 feed bought by item · 3 cost of sales · 4 selling and marketing ·
 *               5 general and administrative · 6 below EBITDA
 *  4. Filters — the month only
 *  5. Permissions — typing and the buttons need edit; viewers see the figures and may download the template (not on a share link)
 *  6. Mobile/RTL — tables scroll sideways; numbers stay left-to-right
 * A grey figure is what the Data tab already holds. A blank cost line counts as zero in a month that has actuals.
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ActInput from '../Fields/ActInput.vue'
import { pfmt } from '../planFormat.js'
import { HERD_FIELDS, COS_LINES, TAIL_LINES, ET_LABEL } from '../varLabels.js'
import { a2key } from '../useVarDoc.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['sub'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => pfmt(n, d, lang.value)
const ymLabel = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const A = computed(() => props.doc.act.value)
const ms = computed(() => props.doc.ms.value || [])
const ym = computed(() => A.value?.entry)
const ro = computed(() => !props.canEdit)
const toast = ref('')
const fileIn = ref(null)

const val = (path) => props.doc.a2val(path, ym.value)
const hint = (path) => {
    if (val(path) !== null) return null
    const h = A.value?.fallback?.[a2key(path)]
    return h === undefined ? null : h
}
const set = (path, v) => props.doc.a2set(path, ym.value, v)
const pick = (e) => props.doc.setField('entry', e.target.value)

const expsOf = (types) => (A.value?.exps || []).filter((x) => types.includes(x.etype))
const etLabel = (t) => L(ET_LABEL[t][0], ET_LABEL[t][1])
const herdAvg = (t) => A.value?.herd?.[t]?.avg ?? null
const herdPpk = (t) => A.value?.herd?.[t]?.ppk ?? null

const OPEX = computed(() => [
    { n: 4, en: 'Selling and marketing expenses', ar: 'مصروفات البيع والتسويق', cc: 'Sales & Marketing', types: ['Marketing', 'Sales'] },
    { n: 5, en: 'General and administrative expenses', ar: 'المصروفات العمومية والإدارية', cc: 'General', types: ['General'] },
])

function fill() {
    const n = props.doc.fillFromData()
    toast.value = n ? L(`${n} figures copied from the Data tab`, `تم نسخ ${n} رقماً من تبويب البيانات`) : L('The Data tab has nothing for this month', 'لا يوجد في تبويب البيانات شيء لهذا الشهر')
}
async function template() { await props.doc.download('template', locale.value === 'ar' ? 'ar' : 'en') }
function pickFile() { if (fileIn.value) fileIn.value.click() }
async function upload(e) {
    const file = e.target.files && e.target.files[0]
    e.target.value = ''
    if (!file) return
    const r = await props.doc.uploadTemplate(file)
    if (!r.ok) { toast.value = r.message; return }
    const left = r.left + r.outside + r.bad
    toast.value = L(`${r.applied} figures loaded from the template` + (left ? `; ${left} left out (unknown row names, months outside the plan or values that are not numbers)` : ''),
        `تم تحميل ${r.applied} رقماً من القالب` + (left ? `؛ تم إهمال ${left} (أسماء صفوف غير معروفة أو أشهر خارج الخطة أو قيم غير رقمية)` : ''))
}
function clearMonth() { props.doc.clearMonth(); toast.value = L('Month cleared', 'تم مسح الشهر') }
function clearAll() { props.doc.clearTyped(); toast.value = L('Typed actual figures cleared', 'تم مسح الأرقام الفعلية المكتوبة') }
async function sample() {
    if (await props.doc.sample()) { toast.value = L('Sample actual figures loaded for the first months of the plan', 'تم تحميل أرقام فعلية تجريبية لأول شهور الخطة'); emit('sub', 'is') }
}
</script>

<template>
    <div v-if="A" data-part="variance-actuals">
        <div class="note mb2">{{ L('Actual figures, one month at a time. Pick the month, then type what happened. A figure that you leave blank counts as zero in the variance for that month. The cost of sales lines are typed as they appear in your accounts (cost of the head sold, not of the head bought). Months already in the Data tab as financial statements are compared as totals even without typing here.',
            'الأرقام الفعلية شهراً بشهر. اختر الشهر ثم اكتب ما حدث. الرقم الذي تتركه فارغاً يُحتسب بصفر في انحراف ذلك الشهر. تُكتب بنود تكلفة المبيعات كما تظهر في حساباتك (تكلفة الرؤوس المباعة وليست المشتراة). الشهور الموجودة في تبويب البيانات كقوائم مالية تُقارن كإجماليات حتى دون الكتابة هنا.') }}</div>

        <div class="card" data-part="month-card">
            <h3>{{ L('Actual figures', 'الأرقام الفعلية') }}: {{ ymLabel(ym) }}</h3>
            <div class="row mb2" style="align-items:flex-end">
                <label class="fld"><span>{{ L('Month to enter', 'الشهر المراد إدخاله') }}</span>
                    <select class="sel" data-field="entry-month" :value="ym" @change="pick">
                        <option v-for="(m, i) in ms" :key="m" :value="m">{{ ymLabel(m) }}{{ A.entered[i] ? L(' (entered)', ' (مُدخل)') : '' }}</option>
                    </select></label>
                <button v-if="doc.canFile" class="btn btn-line sm" type="button" data-act="template" @click="template">{{ L('Download the Excel template', 'تحميل قالب Excel') }}</button>
                <template v-if="canEdit">
                    <button v-if="doc.canFile" class="btn btn-line sm" type="button" data-act="upload" @click="pickFile">{{ L('Upload the filled template', 'رفع القالب بعد ملئه') }}</button>
                    <input v-if="doc.canFile" ref="fileIn" type="file" accept=".xlsx,.xls,.csv" data-field="template-file" style="display:none" @change="upload">
                    <button class="btn btn-line sm" type="button" data-act="fill" @click="fill">{{ L('Fill herd figures from the Data tab', 'املأ أرقام القطيع من تبويب البيانات') }}</button>
                    <button class="btn btn-line sm" type="button" data-act="clear-month" @click="clearMonth">{{ L('Clear this month', 'امسح هذا الشهر') }}</button>
                    <button class="btn btn-line sm" type="button" data-act="clear-all" @click="clearAll">{{ L('Clear all typed figures', 'امسح كل الأرقام المكتوبة') }}</button>
                    <button class="btn btn-line sm" type="button" data-act="sample" @click="sample">{{ L('Load sample actual figures', 'حمّل أرقاماً فعلية تجريبية') }}</button>
                </template>
            </div>
            <p class="small mute" data-part="progress">{{ A.done }} {{ L('of', 'من') }} {{ ms.length }} {{ L('plan months have actual figures typed.', 'شهراً في الخطة بها أرقام فعلية مكتوبة.') }}</p>
            <p v-if="toast" class="small" data-part="toast">{{ toast }}</p>
        </div>

        <div class="card" data-part="herd-card">
            <h3><span class="badge b-blue">1</span> {{ L('Herd by cattle type: purchases and sales', 'القطيع حسب النوع: المشتريات والمبيعات') }}</h3>
            <p class="small mute mb2">{{ L('Type what really happened in the month for each cattle type. Weights and amounts are totals for all the head of that type in the month, not per head (for example 8 head sold, 3,200 kg in total, 400,000 EGP in total). The grey figure is what the Data tab already holds. Average weight and price per kg are worked out for you.',
                'اكتب ما حدث فعلاً في الشهر لكل نوع. الأوزان والمبالغ إجماليات لكل رؤوس النوع في الشهر وليست للرأس (مثلاً 8 رؤوس مباعة، 3,200 كجم إجمالاً، 400,000 جنيه إجمالاً). الرقم الرمادي هو ما في تبويب البيانات. يُحسب متوسط الوزن وسعر الكيلو لك.') }}</p>
            <div class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr>
                    <th>{{ L('Cattle type', 'نوع الماشية') }}</th>
                    <th v-for="h in HERD_FIELDS" :key="h[0]" class="num">{{ L(h[1], h[2]) }}<br><span class="mute small">{{ L(h[3], h[4]) }}</span></th>
                    <th class="num">{{ L('Avg sale weight', 'متوسط وزن البيع') }}<br><span class="mute small">{{ L('kg per head', 'كجم للرأس') }}</span></th>
                    <th class="num">{{ L('Sale price', 'سعر البيع') }}<br><span class="mute small">{{ L('EGP per kg', 'جنيه للكيلو') }}</span></th>
                </tr></thead>
                <tbody>
                    <tr v-for="t in A.types" :key="t" :data-row="t">
                        <td class="nowrap"><b>{{ t }}</b></td>
                        <td v-for="h in HERD_FIELDS" :key="h[0]" class="num">
                            <ActInput :model-value="val(['h', t, h[0]])" :hint="hint(['h', t, h[0]])" :disabled="ro" :data-field="`h|${t}|${h[0]}`" @commit="set(['h', t, h[0]], $event)" />
                        </td>
                        <td class="num dim" data-cell="avg">{{ herdAvg(t) === null ? '' : f(herdAvg(t), 0) }}</td>
                        <td class="num dim" data-cell="ppk">{{ herdPpk(t) === null ? '' : f(herdPpk(t), 2) }}</td>
                    </tr>
                    <tr v-if="!A.types.length"><td colspan="10" class="dim">{{ L('No cattle type in the plan.', 'لا يوجد نوع ماشية في الخطة.') }}</td></tr>
                </tbody>
            </table></div>
        </div>

        <div class="card" data-part="feed-card">
            <h3><span class="badge b-blue">2</span> {{ L('Inventory purchased: feed by item', 'المخزون المشترى: العلف حسب الصنف') }}</h3>
            <div class="tw nomax"><table>
                <thead><tr><th>{{ L('Feed item', 'صنف العلف') }}</th><th class="num">{{ L('Quantity bought', 'الكمية المشتراة') }}</th><th class="num">{{ L('Cost (EGP)', 'التكلفة (جنيه)') }}</th></tr></thead>
                <tbody>
                    <tr v-for="it in A.feed" :key="it.id" :data-row="`feed-${it.id}`">
                        <td class="nowrap"><b>{{ it.name }}</b></td>
                        <td class="num"><ActInput :model-value="val(['f', it.id, 'q'])" :decimals="1" :disabled="ro" :data-field="`f|${it.id}|q`" @commit="set(['f', it.id, 'q'], $event)" /> <span class="mute small">{{ it.uom || L('unit', 'وحدة') }}</span></td>
                        <td class="num"><ActInput :model-value="val(['f', it.id, 'e'])" :disabled="ro" :data-field="`f|${it.id}|e`" @commit="set(['f', it.id, 'e'], $event)" /></td>
                    </tr>
                    <tr v-if="!A.feed.length"><td colspan="3" class="dim">{{ L('No feed item in the plan.', 'لا يوجد صنف علف في الخطة.') }}</td></tr>
                </tbody>
            </table></div>
            <p class="small mute mt2">{{ L('Medicine and vaccines are typed as one total below, in the cost of sales.', 'تُكتب الأدوية واللقاحات كإجمالي واحد أدناه في تكلفة المبيعات.') }}</p>
        </div>

        <div class="card" data-part="cos-card">
            <h3><span class="badge b-blue">3</span> {{ L('Cost of sales (as in your income statement)', 'تكلفة المبيعات (كما في قائمة الدخل)') }}</h3>
            <div class="tw nomax"><table>
                <thead><tr><th>{{ L('Line', 'البند') }}</th><th class="num">{{ L('EGP', 'جنيه') }}</th></tr></thead>
                <tbody>
                    <tr v-for="c in COS_LINES" :key="c[0]" :data-row="`c-${c[0]}`">
                        <td>{{ L(c[1], c[2]) }}<div v-if="L(c[3], c[4])" class="mute small">{{ L(c[3], c[4]) }}</div></td>
                        <td class="num"><ActInput :model-value="val(['c', c[0]])" :disabled="ro" :data-field="`c|${c[0]}`" @commit="set(['c', c[0]], $event)" /></td>
                    </tr>
                    <tr data-row="s-Operations">
                        <td>{{ L('Direct labor (Operations salaries)', 'العمالة المباشرة (مرتبات التشغيل)') }}</td>
                        <td class="num"><ActInput :model-value="val(['s', 'Operations'])" :disabled="ro" data-field="s|Operations" @commit="set(['s', 'Operations'], $event)" /></td>
                    </tr>
                    <tr v-for="x in expsOf(['COGS'])" :key="x.key" :data-row="`x-${x.key}`">
                        <td>{{ L('Other direct: ', 'مباشرة أخرى: ') }}{{ x.label }}</td>
                        <td class="num"><ActInput :model-value="val(['x', x.key])" :disabled="ro" :data-field="`x|${x.key}`" @commit="set(['x', x.key], $event)" /></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-for="o in OPEX" :key="o.n" class="card" :data-part="`opex-${o.n}`">
            <h3><span class="badge b-blue">{{ o.n }}</span> {{ L(o.en, o.ar) }}</h3>
            <div class="tw nomax"><table>
                <thead><tr><th>{{ L('Line', 'البند') }}</th><th class="num">{{ L('EGP', 'جنيه') }}</th></tr></thead>
                <tbody>
                    <tr :data-row="`s-${o.cc}`">
                        <td>{{ L('Salaries', 'المرتبات') }}</td>
                        <td class="num"><ActInput :model-value="val(['s', o.cc])" :disabled="ro" :data-field="`s|${o.cc}`" @commit="set(['s', o.cc], $event)" /></td>
                    </tr>
                    <tr v-for="x in expsOf(o.types)" :key="x.key" :data-row="`x-${x.key}`">
                        <td>{{ x.label }} <span class="mute small">({{ etLabel(x.etype) }})</span></td>
                        <td class="num"><ActInput :model-value="val(['x', x.key])" :disabled="ro" :data-field="`x|${x.key}`" @commit="set(['x', x.key], $event)" /></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div class="card" data-part="tail-card">
            <h3><span class="badge b-blue">6</span> {{ L('Below EBITDA', 'ما دون EBITDA') }}</h3>
            <div class="tw nomax"><table>
                <thead><tr><th>{{ L('Line', 'البند') }}</th><th class="num">{{ L('EGP', 'جنيه') }}</th></tr></thead>
                <tbody>
                    <tr v-for="t in TAIL_LINES" :key="t[0]" :data-row="`t-${t[0]}`">
                        <td>{{ L(t[1], t[2]) }}<div v-if="L(t[3], t[4])" class="mute small">{{ L(t[3], t[4]) }}</div></td>
                        <td class="num"><ActInput :model-value="val(['t', t[0]])" :disabled="ro" :data-field="`t|${t[0]}`" @commit="set(['t', t[0]], $event)" /></td>
                    </tr>
                </tbody>
            </table></div>
            <p class="small mute mt2">{{ L('Net income is calculated from all the lines above.', 'يُحسب صافي الدخل من كل البنود أعلاه.') }}</p>
        </div>
    </div>
</template>
