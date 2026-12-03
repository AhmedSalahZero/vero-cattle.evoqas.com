<script setup>
/**
 * Steps/CapexAssets.vue — step 10 (port of V8 finCap)
 * Component Plan
 *  1. Props   — doc (the useFinDoc object: fin, cap figures, meta.months), canEdit
 *  2. Actions — add / edit / remove an asset (name, class, bought in, cost, life in years, depreciation straight-line / none, salvage %, payment terms, sold in, proceeds) ·
 *               payment terms: cash · customized (share + days lines) · installments (down %, number, every, interest %) · against a loan (equity %, rate, months, grace, method)
 *  3. Content — assets table with a terms panel under the open asset · tiles (bought, paid, owed at end, depreciation, proceeds, net book value at end) ·
 *               chart (bought vs depreciation) · month table with totals
 *  4. Filters — none
 *  5. Permissions — inputs and buttons are disabled / hidden when the user may only view
 *  6. Mobile/RTL — tables scroll sideways; months and numbers follow the page language
 * Land is never depreciated: choosing it sets depreciation to none and salvage to 0 and locks them.
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import PlanInput from '../Fields/PlanInput.vue'
import ScheduleEditor from '../Fields/ScheduleEditor.vue'
import { pfmt } from '../planFormat.js'
import { CLASSES, CLASS_NAMES, CAP_TERMS, CAP_TERM_NAMES, INTERVALS, LOAN_METHOD_NAMES, addAsset, setAssetClass } from '../finEdit.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const m2 = (v) => f(v / 1e6, 2)
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const fin = computed(() => props.doc.fin.value)
const C = computed(() => props.doc.cap.value)
const months = computed(() => props.doc.meta.value?.months || [])
const noOpen = computed(() => !!props.doc.meta.value?.noOpen)
const ro = computed(() => !props.canEdit)
const labels = computed(() => (C.value?.rows || []).map((r) => ymLabel(r.ym)))
const chart = computed(() => [
    { name: L('Assets bought', 'أصول مشتراة'), v: (C.value?.rows || []).map((r) => r.cx / 1e3) },
    { name: L('Paid in cash', 'المدفوع نقداً'), v: (C.value?.rows || []).map((r) => r.pd / 1e3) },
    { name: L('Depreciation', 'الإهلاك'), v: (C.value?.rows || []).map((r) => r.dp / 1e3) },
])
// V8 second chart: fixed assets at month end, at cost and after depreciation
const atEnd = computed(() => [
    { name: L('Gross cost', 'التكلفة الإجمالية'), v: (C.value?.rows || []).map((r) => r.gr / 1e3) },
    { name: L('Net book value', 'القيمة الدفترية'), v: (C.value?.rows || []).map((r) => r.nb / 1e3) },
])

const open = ref(null)
const add = () => { addAsset(fin.value, months.value[0]); props.doc.touch(); open.value = fin.value.cap.length - 1 }
const remove = (i) => { fin.value.cap.splice(i, 1); if (open.value === i) open.value = null; props.doc.touch() }
const setClass = (a, v) => { setAssetClass(a, v); props.doc.touch() }
const setTerms = (a, i, v) => { a.terms = v; props.doc.touch(); open.value = v === 'cash' ? (open.value === i ? null : open.value) : i }
const pctOf = (v) => Math.round((Number(v) || 0) * 10000) / 100
const setDown = (a, v) => { a.inst.down = v / 100; props.doc.touch() }
const setInst = (a, k, v) => { a.inst[k] = v; props.doc.touch() }
const setLoan = (a, k, v) => { a.loan[k] = v; props.doc.touch() }
</script>

<template>
    <div v-if="fin" data-part="capex">
        <div class="card" data-part="assets">
            <div class="row" style="align-items:center"><h4 class="grow mb0">{{ L('Assets bought or sold during the plan', 'الأصول المشتراة أو المباعة خلال الخطة') }}</h4>
                <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-asset" @click="add">+ {{ L('Add an asset', 'إضافة أصل') }}</button></div>
            <p class="small mute">{{ L('Depreciation is straight line from the month after purchase down to the salvage value; land is never depreciated. A sale gives the proceeds and a gain or loss against the book value. Assets you already own are entered with the opening balance (a later step).', 'الإهلاك بالقسط الثابت من الشهر التالي للشراء حتى قيمة الخردة؛ والأرض لا تُهلك. البيع يعطي المتحصلات وربحاً أو خسارة مقابل القيمة الدفترية. الأصول المملوكة بالفعل تُدخل مع الرصيد الافتتاحي (خطوة لاحقة).') }}</p>
            <div v-if="!fin.cap.length" class="note" data-part="no-assets">{{ L('No assets yet. Add the land, pens, machinery or vehicles you will buy.', 'لا توجد أصول بعد. أضف الأراضي أو الحظائر أو الآلات أو المركبات التي ستشتريها.') }}</div>
            <div v-else class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr><th>{{ L('Asset', 'الأصل') }}</th><th>{{ L('Class', 'الفئة') }}</th><th>{{ L('Bought in', 'يُشترى في') }}</th><th>{{ L('Cost (EGP)', 'التكلفة (جنيه)') }}</th><th>{{ L('Life (years)', 'العمر (سنوات)') }}</th><th>{{ L('Depreciation', 'الإهلاك') }}</th><th>{{ L('Salvage %', 'الخردة ٪') }}</th><th>{{ L('Payment terms', 'شروط الدفع') }}</th><th>{{ L('Sold in', 'يُباع في') }}</th><th>{{ L('Proceeds (EGP)', 'المتحصلات (جنيه)') }}</th><th></th></tr></thead>
                <tbody>
                    <template v-for="(a, i) in fin.cap" :key="i">
                        <tr :data-row="i">
                            <td><PlanInput kind="text" :model-value="a.name" :disabled="ro" data-field="name" @commit="doc.set(`cap.${i}.name`, $event)" /></td>
                            <td><select class="sel" data-field="cls" :value="a.cls" :disabled="ro" @change="setClass(a, $event.target.value)"><option v-for="c in CLASSES" :key="c" :value="c">{{ L(CLASS_NAMES[c][0], CLASS_NAMES[c][1]) }}</option></select></td>
                            <td><select class="sel" data-field="ym" :value="a.ym" :disabled="ro" @change="doc.set(`cap.${i}.ym`, $event.target.value)"><option value="">—</option><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select></td>
                            <td><PlanInput kind="num" :min="0" :model-value="a.cost" :disabled="ro" data-field="cost" @commit="doc.set(`cap.${i}.cost`, $event)" /></td>
                            <td><PlanInput kind="num" :min="0" :max="100" :model-value="a.life" :disabled="ro || a.cls === 'Land'" data-field="life" @commit="doc.set(`cap.${i}.life`, $event)" /></td>
                            <td><select class="sel" data-field="method" :value="a.method" :disabled="ro || a.cls === 'Land'" @change="doc.set(`cap.${i}.method`, $event.target.value)"><option value="sl">{{ L('Straight line', 'قسط ثابت') }}</option><option value="none">{{ L('None', 'بدون') }}</option></select></td>
                            <td><PlanInput kind="num" :min="0" :max="100" :model-value="a.salv" :disabled="ro || a.cls === 'Land'" data-field="salv" @commit="doc.set(`cap.${i}.salv`, $event)" /></td>
                            <td><select class="sel" data-field="terms" :value="a.terms" :disabled="ro" @change="setTerms(a, i, $event.target.value)"><option v-for="t in CAP_TERMS" :key="t" :value="t">{{ L(CAP_TERM_NAMES[t][0], CAP_TERM_NAMES[t][1]) }}</option></select>
                                <button v-if="a.terms !== 'cash'" class="btn btn-line sm" type="button" data-act="edit-terms" @click="open = open === i ? null : i">{{ L('Terms', 'الشروط') }}</button></td>
                            <td><select class="sel" data-field="disp" :value="a.disp" :disabled="ro" @change="doc.set(`cap.${i}.disp`, $event.target.value)"><option value="">—</option><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select></td>
                            <td><PlanInput kind="num" :min="0" :model-value="a.proceeds" :disabled="ro || !a.disp" data-field="proceeds" @commit="doc.set(`cap.${i}.proceeds`, $event)" /></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="remove-asset" @click="remove(i)">✕</button></td>
                        </tr>
                        <tr v-if="open === i && a.terms !== 'cash'" :data-terms="i" class="sub">
                            <td colspan="11">
                                <div v-if="a.terms === 'custom'" data-part="terms-custom">
                                    <p class="small mute">{{ L('Pay the cost in shares, each a number of days after the first day of the purchase month.', 'يُدفع الثمن على دفعات، كلٌّ بعد عدد أيام من أول يوم في شهر الشراء.') }}</p>
                                    <ScheduleEditor :rows="a.custom" :disabled="ro" @change="doc.touch()" />
                                </div>
                                <div v-else-if="a.terms === 'inst'" class="row" style="gap:10px;flex-wrap:wrap" data-part="terms-inst">
                                    <label class="fld" style="margin:0"><span>{{ L('Down payment %', 'الدفعة المقدمة ٪') }}</span><PlanInput kind="num" :min="0" :max="100" :model-value="pctOf(a.inst.down)" :disabled="ro" data-field="inst-down" @commit="setDown(a, $event)" /></label>
                                    <label class="fld" style="margin:0"><span>{{ L('Number of installments', 'عدد الأقساط') }}</span><PlanInput kind="int" :min="1" :max="240" :model-value="a.inst.n" :disabled="ro" data-field="inst-n" @commit="setInst(a, 'n', $event)" /></label>
                                    <label class="fld" style="margin:0"><span>{{ L('Every', 'كل') }}</span>
                                        <select class="sel" data-field="inst-iv" :value="a.inst.iv" :disabled="ro" @change="setInst(a, 'iv', $event.target.value)"><option v-for="(n, k) in INTERVALS" :key="k" :value="k">{{ L(n[0], n[1]) }}</option></select></label>
                                    <label class="fld" style="margin:0"><span>{{ L('Interest % per year', 'الفائدة ٪ سنوياً') }}</span><PlanInput kind="num" :min="0" :max="200" :model-value="a.inst.int" :disabled="ro" data-field="inst-int" @commit="setInst(a, 'int', $event)" /></label>
                                </div>
                                <div v-else data-part="terms-loan">
                                    <div class="row" style="gap:14px 26px;flex-wrap:wrap;align-items:flex-end">
                                        <label class="fld" style="margin:0"><span>{{ L('Paid from own funds %', 'مدفوع من التمويل الذاتي ٪') }}</span><PlanInput kind="num" :min="0" :max="100" :model-value="a.eqPct" :disabled="ro" data-field="eq-pct" @commit="doc.set(`cap.${i}.eqPct`, $event)" /></label>
                                        <label class="fld" style="margin:0"><span>{{ L('Loan interest % per year', 'فائدة القرض ٪ سنوياً') }}</span><PlanInput kind="num" :min="0" :max="200" :model-value="a.loan.rate" :disabled="ro" data-field="loan-rate" @commit="setLoan(a, 'rate', $event)" /></label>
                                        <label class="fld" style="margin:0"><span>{{ L('Loan months', 'أشهر القرض') }}</span><PlanInput kind="int" :min="1" :max="360" :model-value="a.loan.months" :disabled="ro" data-field="loan-months" @commit="setLoan(a, 'months', $event)" /></label>
                                        <label class="fld" style="margin:0"><span>{{ L('Grace months', 'أشهر السماح') }}</span><PlanInput kind="int" :min="0" :max="120" :model-value="a.loan.grace" :disabled="ro" data-field="loan-grace" @commit="setLoan(a, 'grace', $event)" /></label>
                                        <label class="fld" style="margin:0"><span>{{ L('Repayment', 'السداد') }}</span>
                                            <select class="sel" data-field="loan-method" :value="a.loan.method" :disabled="ro" @change="setLoan(a, 'method', $event.target.value)"><option v-for="(n, k) in LOAN_METHOD_NAMES" :key="k" :value="k">{{ L(n[0], n[1]) }}</option></select></label>
                                        <label class="fld" style="margin:0"><span>{{ L('Installment every', 'القسط كل') }}</span>
                                            <select class="sel" data-field="loan-iv" :value="a.loan.iv || 'm'" :disabled="ro" @change="setLoan(a, 'iv', $event.target.value)"><option v-for="(n, k) in INTERVALS" :key="k" :value="k">{{ L(n[0], n[1]) }}</option></select></label>
                                    </div>
                                    <div class="note" data-note="loan-later">{{ L('The loan itself and its instalments are worked out in the Opening Balance & Fundings step. Here the asset is paid in full in cash, so the figures below show the whole cost.', 'القرض وأقساطه يُحسبان في خطوة الرصيد الافتتاحي والتمويل. هنا يُدفع الأصل بالكامل نقداً، فتعرض الأرقام أدناه التكلفة كاملة.') }}</div>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table></div>
        </div>

        <div v-if="C" data-part="results">
            <div class="tiles" data-part="tiles">
                <div class="tile" data-tile="capex"><span>{{ L('Assets bought', 'أصول مشتراة') }}</span><b>{{ m2(C.tiles.capex) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
                <div class="tile" data-tile="paid"><span>{{ L('Paid in cash', 'المدفوع نقداً') }}</span><b>{{ m2(C.tiles.paid) }}</b></div>
                <div class="tile" data-tile="owed"><span>{{ L('Owed at the end', 'مستحق في النهاية') }}</span><b>{{ m2(C.tiles.owedEnd) }}</b></div>
                <div class="tile" data-tile="dep"><span>{{ L('Depreciation', 'الإهلاك') }}</span><b>{{ m2(C.tiles.dep) }}</b></div>
                <div class="tile" data-tile="proceeds"><span>{{ L('Sale proceeds', 'متحصلات البيع') }}</span><b>{{ m2(C.tiles.proceeds) }}</b></div>
                <div class="tile" data-tile="nbv"><span>{{ L('Net book value at the end', 'القيمة الدفترية في النهاية') }}</span><b>{{ m2(C.tiles.nbvEnd) }}</b></div>
            </div>
            <div class="dgrid two" data-part="charts">
                <div class="card" data-chart="bought"><h4>{{ L('Assets bought, paid and depreciation (EGP thousand)', 'الأصول المشتراة والمدفوعة والإهلاك (ألف جنيه)') }}</h4>
                    <ApChart kind="group" plain :labels="labels" :series="chart" unit="EGP k" :digits="0" /></div>
                <div class="card" data-chart="at-end"><h4>{{ L('Fixed assets at month end (EGP thousand)', 'الأصول الثابتة في نهاية الشهر (ألف جنيه)') }}</h4>
                    <ApChart kind="lines" plain :labels="labels" :series="atEnd" unit="EGP k" :digits="0" /></div>
            </div>
            <div class="card" data-part="month-table">
                <h4>{{ L('Month by month (EGP)', 'شهراً بشهر (جنيه)') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Bought', 'مشتريات') }}</th><th>{{ L('Paid', 'مدفوع') }}</th><th>{{ L('Owed', 'مستحق') }}</th><th>{{ L('Instalment interest', 'فائدة الأقساط') }}</th><th>{{ L('Sale proceeds', 'متحصلات البيع') }}</th><th>{{ L('Gain / loss', 'ربح / خسارة') }}</th><th>{{ L('Depreciation', 'الإهلاك') }}</th><th>{{ L('Gross assets', 'إجمالي الأصول') }}</th><th>{{ L('Accumulated depreciation', 'مجمع الإهلاك') }}</th><th>{{ L('Net book value', 'القيمة الدفترية') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in C.rows" :key="r.ym" :data-month="r.ym"><td class="nowrap">{{ ymLabel(r.ym) }}</td><td>{{ f(r.cx) }}</td><td>{{ f(r.pd) }}</td><td>{{ f(r.ap) }}</td><td>{{ f(r.ii) }}</td><td>{{ f(r.pr) }}</td><td :class="{ neg: r.gl < 0 }">{{ f(r.gl) }}</td><td>{{ f(r.dp) }}</td><td>{{ f(r.gr) }}</td><td>{{ f(r.ad) }}</td><td>{{ f(r.nb) }}</td></tr>
                        <tr class="tot" data-part="month-total"><td>{{ L('Total', 'الإجمالي') }}</td><td>{{ f(C.totals.cx) }}</td><td>{{ f(C.totals.pd) }}</td><td></td><td>{{ f(C.totals.ii) }}</td><td>{{ f(C.totals.pr) }}</td><td>{{ f(C.totals.gl) }}</td><td>{{ f(C.totals.dp) }}</td><td></td><td></td><td></td></tr>
                    </tbody>
                </table></div>
            </div>
            <div v-if="noOpen" class="note" data-note="no-open">{{ L('No opening herd or assets have been entered, so the plan starts from an empty farm.', 'لم يُدخل قطيع أو أصول افتتاحية، فتبدأ الخطة من مزرعة فارغة.') }}</div>
        </div>
        <div v-else class="mute" data-part="cap-loading">{{ L('Working out the assets…', 'جارٍ حساب الأصول…') }}</div>
    </div>
</template>
