<script setup>
/**
 * Steps/Expenses.vue — step 9 (port of V8 finExp)
 * Component Plan
 *  1. Props   — doc (the useFinDoc object: fin, exp figures, meta.months and meta.onceInfo), canEdit
 *  2. Actions — yearly cost increase % · add / edit / remove an expense line (type, category, name, method, amount, payment terms) ·
 *               one-time: month and number of months it is spread over (the server states the result) · customized terms: share + days lines
 *  3. Content — lines table · tiles (total, by type, paid, prepaid at the end, payable at the end) · chart by type · month table with totals
 *  4. Filters — none
 *  5. Permissions — inputs and buttons are disabled / hidden when the user may only view
 *  6. Mobile/RTL — tables scroll sideways; months and numbers follow the page language
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import PlanInput from '../Fields/PlanInput.vue'
import ScheduleEditor from '../Fields/ScheduleEditor.vue'
import { pfmt } from '../planFormat.js'
import { ETYPES, ETYPE_NAMES, METHODS, METHOD_NAMES, TERM_NAMES, termsFor, addExpense, setExpMethod } from '../finEdit.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const pct = (v) => (v === null || v === undefined ? '—' : f(v, 1) + '%')
const m2 = (v) => f(v / 1e6, 2)
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const fin = computed(() => props.doc.fin.value)
const E = computed(() => props.doc.exp.value)
const months = computed(() => props.doc.meta.value?.months || [])
const onceInfo = computed(() => props.doc.meta.value?.onceInfo || {})
const ro = computed(() => !props.canEdit)
const typeName = (t) => L(ETYPE_NAMES[t][0], ETYPE_NAMES[t][1])
const labels = computed(() => (E.value?.rows || []).map((r) => ymLabel(r.ym)))
const byType = computed(() => [
    { name: typeName('COGS'), v: (E.value?.rows || []).map((r) => r.c / 1e3) },
    { name: typeName('Marketing'), v: (E.value?.rows || []).map((r) => r.m / 1e3) },
    { name: typeName('Sales'), v: (E.value?.rows || []).map((r) => r.s / 1e3) },
    { name: typeName('General'), v: (E.value?.rows || []).map((r) => r.g / 1e3) },
])
// V8 second chart: what was expensed against what was paid in cash, month by month
const expensedPaid = computed(() => [
    { name: L('Expensed', 'المصروف'), v: (E.value?.rows || []).map((r) => r.t / 1e3) },
    { name: L('Paid in cash', 'المدفوع نقداً'), v: (E.value?.rows || []).map((r) => r.pd / 1e3) },
])

const add = () => { addExpense(fin.value); props.doc.touch() }
const remove = (i) => { fin.value.exp.splice(i, 1); if (openCustom.value === i) openCustom.value = null; props.doc.touch() }
const method = (e, v) => { setExpMethod(e, v, months.value[0]); props.doc.touch() }
const openCustom = ref(null)
function terms(e, i, v) { e.terms = v; props.doc.touch(); openCustom.value = v === 'custom' ? i : (openCustom.value === i ? null : openCustom.value) }
const amtLabel = (m) => (m === 'pctSales' ? L('% of sales', '٪ من المبيعات') : m === 'perHead' ? L('EGP per head sold', 'جنيه للرأس المباع') : m === 'once' ? L('Total EGP', 'الإجمالي جنيه') : L('EGP per month', 'جنيه شهرياً'))
function onceText(i) {
    const o = onceInfo.value[i]
    if (!o) return ''
    if (o.state === 'choose') return L('Choose the month it is paid.', 'اختر شهر الدفع.')
    return L(`${f(o.perMonth)} per month, ${ymLabel(o.from)} to ${ymLabel(o.to)}` + (o.spills ? ' (continues after the plan)' : ''),
        `${f(o.perMonth)} شهرياً من ${ymLabel(o.from)} إلى ${ymLabel(o.to)}` + (o.spills ? ' (يمتد بعد الخطة)' : ''))
}
</script>

<template>
    <div v-if="fin" data-part="expenses">
        <div class="card" data-part="exp-settings">
            <h4>{{ L('Expenses', 'المصروفات') }}</h4>
            <p class="small mute">{{ L('Each line is planned one of four ways. Fixed and per-head amounts rise with the yearly cost increase. Advance payment terms (quarterly, semi-annual, annual) are for fixed monthly amounts only; an amount paid in advance is held as prepaid and charged month by month.', 'تُخطَّط كل مصروفات بإحدى أربع طرق. المبالغ الثابتة وللرأس تزيد بنسبة الزيادة السنوية. شروط الدفع المقدم (ربع/نصف/سنوي) للمبالغ الشهرية الثابتة فقط؛ وما يُدفع مقدماً يُسجل مدفوعاً مقدماً ويُحمَّل شهراً بشهر.') }}</p>
            <label class="fld" style="max-width:320px"><span>{{ L('Yearly cost increase (%)', 'زيادة التكلفة السنوية (٪)') }}</span>
                <PlanInput kind="num" :min="-100" :max="500" :model-value="fin.infl" :disabled="ro" data-field="infl" @commit="doc.set('infl', $event)" /></label>
        </div>

        <div class="card" data-part="lines">
            <div class="row" style="align-items:center"><h4 class="grow mb0">{{ L('Expense lines', 'بنود المصروفات') }}</h4>
                <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-expense" @click="add">+ {{ L('Add an expense', 'إضافة مصروف') }}</button></div>
            <div v-if="!fin.exp.length" class="note" data-part="no-expenses">{{ L('No expenses yet. Add your running costs.', 'لا توجد مصروفات بعد. أضف تكاليف التشغيل.') }}</div>
            <div v-else class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr><th>{{ L('Type', 'النوع') }}</th><th>{{ L('Category', 'الفئة') }}</th><th>{{ L('Name', 'الاسم') }}</th><th>{{ L('Method', 'الطريقة') }}</th><th>{{ L('Amount', 'المبلغ') }}</th><th>{{ L('Payment terms', 'شروط الدفع') }}</th><th></th></tr></thead>
                <tbody>
                    <template v-for="(e, i) in fin.exp" :key="i">
                        <tr :data-row="i">
                            <td><select class="sel" data-field="etype" :value="e.etype" :disabled="ro" @change="doc.set(`exp.${i}.etype`, $event.target.value)"><option v-for="t in ETYPES" :key="t" :value="t">{{ typeName(t) }}</option></select></td>
                            <td><PlanInput kind="text" :model-value="e.cat" :disabled="ro" data-field="cat" @commit="doc.set(`exp.${i}.cat`, $event)" /></td>
                            <td><PlanInput kind="text" :model-value="e.name" :disabled="ro" data-field="name" @commit="doc.set(`exp.${i}.name`, $event)" /></td>
                            <td><select class="sel" data-field="method" :value="e.method" :disabled="ro" @change="method(e, $event.target.value)"><option v-for="m in METHODS" :key="m" :value="m">{{ L(METHOD_NAMES[m][0], METHOD_NAMES[m][1]) }}</option></select></td>
                            <td><PlanInput kind="num" :min="0" :model-value="e.amt" :disabled="ro" data-field="amt" @commit="doc.set(`exp.${i}.amt`, $event)" /><div class="small mute">{{ amtLabel(e.method) }}</div></td>
                            <td><select class="sel" data-field="terms" :value="e.terms" :disabled="ro" @change="terms(e, i, $event.target.value)"><option v-for="t in termsFor(e)" :key="t" :value="t">{{ L(TERM_NAMES[t][0], TERM_NAMES[t][1]) }}</option></select>
                                <button v-if="e.terms === 'custom'" class="btn btn-line sm" type="button" data-act="edit-schedule" @click="openCustom = openCustom === i ? null : i">{{ L('Schedule', 'الجدول') }}</button></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="remove-expense" @click="remove(i)">✕</button></td>
                        </tr>
                        <tr v-if="e.method === 'once'" :data-once="i" class="sub">
                            <td colspan="7">
                                <div class="row" style="gap:10px;align-items:center;flex-wrap:wrap">
                                    <label class="fld" style="margin:0"><span>{{ L('Paid in', 'يُدفع في') }}</span>
                                        <select class="sel" data-field="once-ym" :value="e.ym" :disabled="ro" @change="doc.set(`exp.${i}.ym`, $event.target.value)"><option value="">—</option><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select></label>
                                    <label class="fld" style="margin:0"><span>{{ L('Spread over (months)', 'يُوزَّع على (أشهر)') }}</span>
                                        <PlanInput kind="int" :min="1" :max="120" :model-value="e.n" :disabled="ro" data-field="once-n" @commit="doc.set(`exp.${i}.n`, $event)" /></label>
                                    <span class="small mute" data-part="once-info">{{ onceText(i) }}</span>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="openCustom === i && e.terms === 'custom'" :data-schedule="i" class="sub">
                            <td colspan="7"><ScheduleEditor :rows="e.custom" :disabled="ro" @change="doc.touch()" /></td>
                        </tr>
                    </template>
                </tbody>
            </table></div>
        </div>

        <div v-if="E" data-part="results">
            <div class="tiles" data-part="tiles">
                <div class="tile" data-tile="total"><span>{{ L('Total expenses', 'إجمالي المصروفات') }}</span><b>{{ m2(E.tiles.total) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
                <div v-for="t in ETYPES" :key="t" class="tile" :data-tile="t"><span>{{ typeName(t) }}</span><b>{{ m2(E.tiles.byType[t]) }}</b></div>
                <div class="tile" data-tile="paid"><span>{{ L('Paid in cash', 'المدفوع نقداً') }}</span><b>{{ m2(E.tiles.paid) }}</b></div>
                <div class="tile" data-tile="pre"><span>{{ L('Prepaid at the end', 'مدفوع مقدماً في النهاية') }}</span><b>{{ m2(E.tiles.preEnd) }}</b></div>
                <div class="tile" data-tile="ap"><span>{{ L('Payable at the end', 'مستحق في النهاية') }}</span><b>{{ m2(E.tiles.apEnd) }}</b></div>
            </div>
            <div class="dgrid two" data-part="charts">
                <div class="card" data-chart="by-type"><h4>{{ L('Expenses by type (EGP thousand)', 'المصروفات حسب النوع (ألف جنيه)') }}</h4>
                    <ApChart kind="group" plain :labels="labels" :series="byType" unit="EGP k" :digits="0" /></div>
                <div class="card" data-chart="expensed-paid"><h4>{{ L('Expensed and paid (EGP thousand)', 'المصروف والمدفوع (ألف جنيه)') }}</h4>
                    <ApChart kind="lines" plain :labels="labels" :series="expensedPaid" unit="EGP k" :digits="0" /></div>
            </div>
            <div class="card" data-part="month-table">
                <h4>{{ L('Month by month (EGP)', 'شهراً بشهر (جنيه)') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ typeName('COGS') }}</th><th>{{ typeName('Marketing') }}</th><th>{{ typeName('Sales') }}</th><th>{{ typeName('General') }}</th><th>{{ L('Total', 'الإجمالي') }}</th><th>{{ L('Billed', 'المفوتر') }}</th><th>{{ L('Paid', 'المدفوع') }}</th><th>{{ L('Prepaid', 'مقدم') }}</th><th>{{ L('Payable', 'مستحق') }}</th><th>{{ L('% of revenue', '٪ من الإيراد') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in E.rows" :key="r.ym" :data-month="r.ym"><td class="nowrap">{{ ymLabel(r.ym) }}</td><td>{{ f(r.c) }}</td><td>{{ f(r.m) }}</td><td>{{ f(r.s) }}</td><td>{{ f(r.g) }}</td><td>{{ f(r.t) }}</td><td>{{ f(r.bl) }}</td><td>{{ f(r.pd) }}</td><td>{{ f(r.pre) }}</td><td>{{ f(r.ap) }}</td><td>{{ pct(r.pos) }}</td></tr>
                        <tr class="tot" data-part="month-total"><td>{{ L('Total', 'الإجمالي') }}</td><td>{{ f(E.totals.c) }}</td><td>{{ f(E.totals.m) }}</td><td>{{ f(E.totals.s) }}</td><td>{{ f(E.totals.g) }}</td><td>{{ f(E.totals.t) }}</td><td></td><td>{{ f(E.totals.pd) }}</td><td></td><td></td><td></td></tr>
                    </tbody>
                </table></div>
            </div>
        </div>
        <div v-else class="mute" data-part="exp-loading">{{ L('Working out the expenses…', 'جارٍ حساب المصروفات…') }}</div>
    </div>
</template>
