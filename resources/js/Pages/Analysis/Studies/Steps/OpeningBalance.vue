<script setup>
/**
 * Steps/OpeningBalance.vue — step 11: Opening Balance, Fundings and Tax (port of V8 finOpen: pages 1, 2 and 3)
 * Component Plan
 *  1. Props   — doc (the useFinDoc object: fin, open + fund figures, meta.months), canEdit
 *  2. Actions — page 1: type every opening balance · set when each turns into cash (settlement popup) · add / remove extra rows, assets you own, loans you have ·
 *               make the sheet balance (retained earnings) · fill from the latest uploaded statements · confirm the opening balance
 *               page 2: add / edit / remove new loans · funding facility (limit, rate, minimum cash) · owners' money in or out by month · tax rate and month of payment
 *               page 3: month / year switch
 *  3. Content — three pages (tabs) · KPI strip · page 1 balance check and problem list · page 2 results (tiles, charts, month table) ·
 *               page 3 opening balance sheet, balances turning into cash, loan statements
 *  4. Filters — none
 *  5. Permissions — every input and button is disabled / hidden when the user may only view
 *  6. Mobile/RTL — tables scroll sideways; numbers stay left-to-right; months follow the page language
 * Nothing is calculated in the browser: the server returns the balance sheet totals, the difference, the settled amounts, the loan statements and the debt figures.
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import PlanInput from '../Fields/PlanInput.vue'
import SettlementEditor from '../Fields/SettlementEditor.vue'
import KpiStrip from '../Fields/KpiStrip.vue'
import { pfmt } from '../planFormat.js'
import {
    OB_CA, OB_CL, OB_FREE, FA_CATS, INTERVALS, LOAN_METHODS, addFree, delFree, addFa, delFa, setFaCat, addExistingLoan, delExistingLoan, addNewLoan, addEquityMove,
    itemOf, setSched, pctOf3,
} from '../finEdit.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const m2 = (v) => f(v / 1e6, 2)
const ymLabel = (ym) => { if (!ym) return '—'; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }
const monthName = (n) => new Intl.DateTimeFormat(lang.value, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2000, n - 1, 1)))

const fin = computed(() => props.doc.fin.value)
const OB = computed(() => props.doc.open.value)
const FU = computed(() => props.doc.fund.value)
const months = computed(() => props.doc.meta.value?.months || [])
const ro = computed(() => !props.canEdit)
const sub = ref('in')
const per = ref('month')

const dateLabel = computed(() => {
    const m = months.value[0]
    if (!m) return ''
    const [y, mo] = m.split('-').map(Number)
    return new Intl.DateTimeFormat(lang.value, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, mo - 1, 0)))
})
const O = computed(() => OB.value?.O || {})
const balanced = computed(() => Math.abs(O.value.diff ?? 0) < 1)
const problems = computed(() => OB.value?.problems || [])
const ready = computed(() => balanced.value && !problems.value.length)
const schedMap = computed(() => Object.fromEntries((OB.value?.sched || []).map((s) => [s.ref, s])))
const faMap = computed(() => Object.fromEntries((OB.value?.fa || []).map((r) => [r.id, r])))
const loanInfo = computed(() => Object.fromEntries((OB.value?.loans || []).map((r) => [r.id, r])))

// ── words for problems ──
function problemText(p) {
    const n = p.name || L('a loan', 'قرض')
    switch (p.code) {
        case 'loanName': return L('Give every loan a name', 'أعطِ كل قرض اسماً')
        case 'instNeeded': return `${n}: ${L('enter the installment', 'أدخل القسط')}`
        case 'nextMonth': return `${n}: ${L('the next installment month must be in the plan (from ' + p.from + ')', 'شهر القسط التالي يجب أن يقع في الخطة (من ' + p.from + ')')}`
        case 'instCover': return `${n}: ${L('the installment does not cover the interest', 'القسط لا يغطي الفائدة')}`
        case 'faName': return L('Give every existing asset a name', 'أعطِ كل أصل قائم اسماً')
        case 'accMore': return `${p.name || L('An asset', 'أصل')}: ${L('depreciation is more than the cost', 'الإهلاك أكبر من التكلفة')}`
        case 'remMonths': return `${p.name || L('An asset', 'أصل')}: ${L('enter the remaining months', 'أدخل الأشهر المتبقية')}`
        case 'extraName': return L('Give every extra row a name', 'أعطِ كل صف إضافي اسماً')
        default: return p.code
    }
}

// ── settlement schedules ──
const defSched = (ref) => ({ mode: 'equal', m: months.value[0], n: /(vatPay|whtPay|citPay)$/.test(ref) ? 1 : 3 })
function schedText(s, user) {
    if (!s) return ''
    let t
    if (s.mode === 'one') t = L('All in ', 'كلها في ') + ymLabel(s.m)
    else if (s.mode === 'equal') t = L(`Equally over ${s.n} month${Number(s.n) === 1 ? '' : 's'} from `, `بالتساوي على ${s.n} شهر من `) + ymLabel(s.m)
    else if (s.mode === 'pct') t = (s.rows || []).map((x) => `${pctOf3(x.p)}% ${L('after', 'بعد')} ${x.d} ${L('d', 'يوم')}`).join(', ')
    else t = L('Month by month', 'شهراً بشهر')
    return (user ? '' : L('Suggested: ', 'مقترح: ')) + t
}
const edit = ref(null)
const btnLabel = (ref_) => { const e = schedMap.value[ref_]; const it = itemOf(fin.value, ref_); return schedText(e ? e.s : (it?.s || defSched(ref_)), e ? e.user : !!it?.s) }
const leftOf = (ref_) => schedMap.value[ref_]?.left || 0
function openSched(ref_, title, amt) { edit.value = { ref: ref_, title, amt: Number(amt) || 0 } }
const editSchedule = computed(() => (edit.value ? (itemOf(fin.value, edit.value.ref)?.s || schedMap.value[edit.value.ref]?.s || defSched(edit.value.ref)) : null))
function saveSched(s) { setSched(fin.value, edit.value.ref, s); edit.value = null; props.doc.touchOb() }
function resetSched() { setSched(fin.value, edit.value.ref, null); edit.value = null; props.doc.touchOb() }

// ── editing ──
const setOb = (path, v) => props.doc.setOb(path, v)
const setFin = (path, v) => props.doc.set(path, v)
const act = (fn, ...a) => { fn(fin.value, ...a); props.doc.touchOb() }
const addFreeRow = (g) => act(addFree, g)
const plug = () => setOb('ob.eq.re', Math.round((O.value.assets0 || 0) - (O.value.liab0 || 0) - (Number(fin.value.ob.eq.paid) || 0) - (Number(fin.value.ob.eq.legal) || 0) - (O.value.eqOther || 0)))
const confirm = () => { if (ready.value) props.doc.confirmOb() }
const fill = async () => { await props.doc.obFill() }
const faCat = (r, v) => { setFaCat(r, v); props.doc.touchOb() }
const catName = (c) => { const x = FA_CATS.find((q) => q[0] === c); return x ? L(x[1][0], x[1][1]) : c }
const doneText = (id, bal) => {
    const r = loanInfo.value[id]
    if (!r) return ''
    if (r.state === 'repaid') return L('repaid by ', 'تُسدد بحلول ') + ymLabel(r.doneYm)
    if (r.state === 'after') return L('repaid after the plan', 'تُسدد بعد الخطة')
    if (r.state === 'not') return L('not repaid within the schedule', 'لا تُسدد ضمن الجدول')
    return ''
}

// ── page 2 figures ──
const labels = computed(() => (FU.value?.ms || []).map(ymLabel))
const debtSeries = computed(() => FU.value ? [
    { name: L('Loans', 'القروض'), v: FU.value.lb.map((v) => v / 1e6) }, { name: L('Funding facility', 'تسهيل التمويل'), v: FU.value.fac.map((v) => v / 1e6) }, { name: L('Cash', 'النقد'), v: FU.value.cash.map((v) => v / 1e6) }] : [])
const needSeries = computed(() => FU.value ? [{ name: L('Facility used', 'التسهيل المستخدم'), v: FU.value.fac.map((v) => v / 1e6) }, { name: L('Funding gap', 'فجوة التمويل'), v: FU.value.gap.map((v) => v / 1e6) }] : [])
const sumArr = (a) => (a || []).reduce((t, v) => Math.round((t + v) * 100) / 100, 0)

// ── page 3 ──
const R = computed(() => OB.value?.res)
const cols = computed(() => (per.value === 'month' ? (R.value?.ms || []).map(ymLabel) : R.value?.years || []))
const vals = (line) => (per.value === 'month' ? line.m : line.y)
const settleLabel = (l) => {
    if (l.id === 'collRecv') return L('Collected from opening trade receivables', 'محصّل من ذمم العملاء الافتتاحية')
    if (l.id === 'in') return L('Collected: ', 'محصّل: ') + (l.label || L('other current asset', 'أصل متداول آخر'))
    if (l.id === 'payroll0') return L('Paid: salary tax, social insurance and net salaries owed', 'مدفوع: ضريبة المرتبات والتأمينات وصافي المرتبات المستحقة')
    if (l.id === 'out') {
        const k = (l.ref || '').split('|')
        if (k[0] === 'free') return L('Paid: ', 'مدفوع: ') + (l.label || L('other current liability', 'التزام متداول آخر'))
        const it = OB_CL.find((x) => x.key === k[1])
        return L('Paid: ', 'مدفوع: ') + (it ? L(it.en, it.ar) : k[1])
    }
    if (l.id === 'loanPrin') return L('Loan installments: principal', 'أقساط القروض: الأصل')
    if (l.id === 'loanIp') return L('Loan installments: interest paid', 'أقساط القروض: الفوائد المدفوعة')
    if (l.id === 'relPre') return L('Prepaid expenses released to expense', 'مصروفات مقدمة محمّلة كمصروف')
    return l.id
}
const stmtNames = {
    beg: ['Beginning balance', 'الرصيد الأول'], prin: ['(−) Principal repaid', '(−) أصل مسدد'], end: ['End balance', 'الرصيد الأخير'], cur: ['of which due within 12 months', 'منها مستحق خلال 12 شهراً'], lt: ['of which due after 12 months', 'منها مستحق بعد 12 شهراً'],
    accBeg: ['Interest owed: beginning balance', 'فوائد مستحقة: الرصيد الأول'], ie: ['(+) Interest expense for the period', '(+) مصروف الفوائد للفترة'], ip: ['(−) Interest paid', '(−) فوائد مدفوعة'], accEnd: ['Interest owed: end balance', 'فوائد مستحقة: الرصيد الأخير'], cash: ['Cash paid on loans: principal + interest', 'نقد مدفوع على القروض: أصل + فائدة'],
}
const stmtLabel = (id) => L(stmtNames[id][0], stmtNames[id][1])
const itemAmt = (k) => Number(fin.value.ob.items[k]?.amt) || 0
const freeSum = (g) => (fin.value.ob.free[g] || []).reduce((t, r) => t + (Number(r.amt) || 0), 0)
</script>

<template>
    <div v-if="fin && fin.ob" data-part="opening">
        <KpiStrip v-if="FU" :kpi="FU.kpi" :months="FU.ms" />

        <div class="subtabs" role="tablist" data-part="ob-tabs">
            <button type="button" role="tab" :class="{ on: sub === 'in' }" data-sub="in" @click="sub = 'in'">1. {{ L('Opening balances', 'الأرصدة الافتتاحية') }}</button>
            <button type="button" role="tab" :class="{ on: sub === 'fund' }" data-sub="fund" @click="sub = 'fund'">2. {{ L('New loans, funding and tax', 'قروض جديدة وتمويل وضريبة') }}</button>
            <button type="button" role="tab" :class="{ on: sub === 'res' }" data-sub="res" @click="sub = 'res'">3. {{ L('Balance sheet and loan statements', 'الميزانية وكشوف القروض') }}</button>
        </div>

        <!-- ───────── page 1 ───────── -->
        <div v-if="sub === 'in'" data-part="page-in">
            <div v-if="!fin.ob.ok" class="note warn" data-note="not-confirmed"><b>{{ L('Not confirmed yet.', 'لم تُعتمد بعد.') }}</b> {{ L('Check these balances against your closing balance sheet, then press Confirm at the bottom. Until then the figures are first estimates built from your data.', 'راجع هذه الأرصدة مع ميزانيتك الختامية ثم اضغط اعتماد في الأسفل. إلى أن تفعل ذلك تكون الأرقام تقديرات أولية مبنية على بياناتك.') }}</div>
            <div class="card">
                <h3>{{ L('Opening balance sheet', 'الميزانية الافتتاحية') }}</h3>
                <p class="small">{{ L('Type your balance sheet as at', 'اكتب ميزانيتك كما في') }} <b>{{ dateLabel }}</b>{{ L(', the day before the plan starts. Amounts are in EGP. For each balance that turns into cash, press the settlement button to say when; until you do, a suggestion is used (it is marked "Suggested"). Anything you do not settle inside the plan stays on the balance sheet.', '، أي اليوم السابق لبداية الخطة. المبالغ بالجنيه. لكل رصيد يتحول إلى نقد اضغط زر التسوية لتحدد متى؛ وإلى أن تفعل يُستخدم مقترح (عليه علامة "مقترح"). ما لا تسوّيه داخل الخطة يبقى في الميزانية.') }}</p>
                <div class="row mt2"><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="ob-fill" :disabled="!doc.hasStatements.value" @click="fill">{{ L('Fill from the latest statements entered in the Data tab', 'املأ من أحدث القوائم المدخلة في تبويب البيانات') }}</button>
                    <span v-if="!doc.hasStatements.value" class="small mute" data-note="no-statements">{{ L('No financial statements are loaded.', 'لا توجد قوائم مالية محمّلة.') }}</span></div>
                <div class="row" style="gap:18px;margin-top:6px;align-items:flex-end" data-part="ob-totals">
                    <div><div class="small mute">{{ L('Total assets', 'إجمالي الأصول') }}</div><b data-v="assets0">{{ f(O.assets0) }}</b></div>
                    <div><div class="small mute">{{ L('Liabilities + equity', 'الالتزامات + حقوق الملكية') }}</div><b data-v="le0">{{ f((O.liab0 || 0) + (O.eqT || 0)) }}</b></div>
                    <div><div class="small mute">{{ L('Difference', 'الفرق') }}</div><b data-v="diff">{{ f(O.diff) }}</b></div>
                    <div class="grow"></div>
                    <span class="badge" :class="balanced ? 'b-green' : 'b-red'" data-part="balance-chip">{{ balanced ? L('✓ The balance sheet balances', '✓ الميزانية متوازنة') : L('Assets must equal liabilities + equity', 'يجب أن تساوي الأصول الالتزامات + حقوق الملكية') }}</span>
                </div>
            </div>

            <!-- assets -->
            <div class="card" data-part="assets">
                <div class="row"><h3 class="grow">{{ L('Assets', 'الأصول') }}</h3><b>{{ f(O.assets0) }} EGP</b></div>
                <h4 class="mt3">{{ L('Current assets', 'الأصول المتداولة') }}</h4>
                <div class="tw nomax"><table><tbody>
                    <tr><td><b>{{ L('Cash and banks', 'النقد والبنوك') }}</b><div class="small mute">{{ L('All bank accounts and cash on hand.', 'كل الحسابات البنكية والنقد بالصندوق.') }}</div></td><td class="num"><PlanInput kind="num" :min="0" :model-value="fin.ob.cash" :disabled="ro" data-field="cash" @commit="setOb('ob.cash', $event)" /></td><td></td></tr>
                    <tr><td><b>{{ L('Livestock inventory (herd)', 'مخزون الماشية (القطيع)') }}</b><div class="small mute">{{ L('The cost to date of the opening herd entered in Purchase Plan. It cannot be typed here.', 'تكلفة القطيع الافتتاحي حتى الآن المدخل في خطة الشراء. لا يُكتب هنا.') }}</div></td><td class="num"><b data-v="stock">{{ f(O.stock) }}</b></td><td></td></tr>
                    <tr><td><b>{{ L('Feed stock', 'مخزون العلف') }}</b><div class="small mute">{{ L('The opening stock of the feed items entered in Feed Stock. It cannot be typed here.', 'المخزون الافتتاحي لأصناف العلف المدخلة في مخزون العلف. لا يُكتب هنا.') }}</div></td><td class="num"><b data-v="feedStock">{{ f(O.feedStock) }}</b></td><td></td></tr>
                    <tr><td><b>{{ L('Inventory: medicine, spares and materials', 'مخزون: أدوية وقطع غيار ومواد') }}</b><div class="small mute">{{ L('At cost. It stays on the balance sheet.', 'بالتكلفة. يبقى في الميزانية.') }}</div></td><td class="num"><PlanInput kind="num" :min="0" :model-value="fin.ob.inv" :disabled="ro" data-field="inv" @commit="setOb('ob.inv', $event)" /></td><td></td></tr>
                    <tr v-for="it in OB_CA" :key="it.key" :data-item="it.key">
                        <td><b>{{ L(it.en, it.ar) }}</b><div class="small mute">{{ L(it.hen, it.har) }}</div></td>
                        <td class="num"><PlanInput kind="num" :min="0" :model-value="fin.ob.items[it.key]?.amt" :disabled="ro" :data-field="`item-${it.key}`" @commit="setOb(`ob.items.${it.key}.amt`, $event)" /></td>
                        <td><template v-if="it.sched"><button class="btn sm" :class="itemOf(fin, 'items|' + it.key)?.s ? '' : 'btn-line'" type="button" :disabled="ro" data-act="settle" :data-ref="`items|${it.key}`" @click="openSched(`items|${it.key}`, L(it.en, it.ar), fin.ob.items[it.key]?.amt)">{{ btnLabel(`items|${it.key}`) }}</button>
                            <div v-if="leftOf(`items|${it.key}`) > 1" class="small mute">{{ f(leftOf(`items|${it.key}`)) }} {{ L('not settled within the plan', 'غير مسوّى داخل الخطة') }}</div></template>
                            <span v-else class="small mute">{{ L('Stays on the balance sheet', 'يبقى في الميزانية') }}</span></td>
                    </tr>
                </tbody></table></div>
                <div class="mt4" data-free="oca">
                    <div class="row"><h4 class="grow">{{ L(OB_FREE.oca[0], OB_FREE.oca[1]) }}</h4><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-free" data-g="oca" @click="addFreeRow('oca')">{{ L('Add a row', 'إضافة صف') }}</button></div>
                    <div v-if="fin.ob.free.oca.length" class="tw nomax"><table><tbody>
                        <tr v-for="(r, i) in fin.ob.free.oca" :key="r.id" :data-row="`oca-${i}`">
                            <td><PlanInput kind="text" :model-value="r.label" :disabled="ro" data-field="label" @commit="setOb(`ob.free.oca.${i}.label`, $event)" /></td>
                            <td class="num"><PlanInput kind="num" :min="0" :model-value="r.amt" :disabled="ro" data-field="amt" @commit="setOb(`ob.free.oca.${i}.amt`, $event)" /></td>
                            <td><button class="btn sm" :class="r.s ? '' : 'btn-line'" type="button" :disabled="ro" data-act="settle" :data-ref="`free|oca|${r.id}`" @click="openSched(`free|oca|${r.id}`, r.label || L(OB_FREE.oca[0], OB_FREE.oca[1]), r.amt)">{{ btnLabel(`free|oca|${r.id}`) }}</button>
                                <div v-if="leftOf(`free|oca|${r.id}`) > 1" class="small mute">{{ f(leftOf(`free|oca|${r.id}`)) }} {{ L('not settled within the plan', 'غير مسوّى داخل الخطة') }}</div></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-free" @click="act(delFree, 'oca', r.id)">{{ L('Delete', 'حذف') }}</button></td>
                        </tr>
                    </tbody></table></div>
                    <div v-else class="small mute" style="padding:6px 0">{{ L('None.', 'لا يوجد.') }}</div>
                </div>

                <h4 style="margin-top:16px">{{ L('Fixed assets you already own', 'أصول ثابتة تملكها بالفعل') }}</h4>
                <p class="small mute">{{ L('Monthly depreciation is calculated as (cost − depreciation to date) ÷ remaining months. Type your own amount to override it. Land is not depreciated.', 'يُحسب الإهلاك الشهري = (التكلفة − الإهلاك حتى الآن) ÷ الأشهر المتبقية. اكتب مبلغك لتتجاوزه. الأرض لا تُهلك.') }}</p>
                <div v-for="(r, i) in fin.ob.fa" :key="r.id" class="obfa" :data-fa="i" style="border-bottom:1px solid var(--line,#e5e7eb);padding:8px 0">
                    <div class="row" style="gap:10px;flex-wrap:wrap;align-items:flex-end">
                        <label class="fld" style="margin:0"><span>{{ L('Asset name', 'اسم الأصل') }}</span><PlanInput kind="text" :model-value="r.name" :disabled="ro" data-field="fa-name" @commit="setOb(`ob.fa.${i}.name`, $event)" /></label>
                        <label class="fld" style="margin:0"><span>{{ L('Category', 'الفئة') }}</span>
                            <select class="sel" :value="r.cat" :disabled="ro" data-field="fa-cat" @change="faCat(r, $event.target.value)"><option v-for="c in FA_CATS" :key="c[0]" :value="c[0]">{{ L(c[1][0], c[1][1]) }}</option></select></label>
                        <span class="grow"></span>
                        <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-fa" @click="act(delFa, r.id)">{{ L('Delete', 'حذف') }}</button>
                    </div>
                    <div class="row" style="gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:6px">
                        <label class="fld" style="margin:0"><span>{{ L('Cost (EGP)', 'التكلفة (جنيه)') }}</span><PlanInput kind="num" :min="0" :model-value="r.gross" :disabled="ro" data-field="fa-gross" @commit="setOb(`ob.fa.${i}.gross`, $event)" /></label>
                        <label class="fld" style="margin:0"><span>{{ L('Depreciation to date', 'الإهلاك حتى الآن') }}</span><PlanInput kind="num" :min="0" :model-value="r.acc" :disabled="ro" data-field="fa-acc" @commit="setOb(`ob.fa.${i}.acc`, $event)" /></label>
                        <div><div class="small mute">{{ L('Net book value', 'القيمة الدفترية') }}</div><b data-v="fa-nbv">{{ f(faMap[r.id]?.nbv) }}</b></div>
                        <template v-if="r.cat !== 'land'">
                            <label class="fld" style="margin:0"><span>{{ L('Remaining months', 'الأشهر المتبقية') }}</span><PlanInput kind="int" :min="0" :max="1200" :model-value="r.rem" :disabled="ro" data-field="fa-rem" @commit="setOb(`ob.fa.${i}.rem`, $event)" /></label>
                            <label class="fld" style="margin:0"><span>{{ L('Monthly depreciation', 'الإهلاك الشهري') }}{{ r.dep == null ? ' ' + L('(auto)', '(تلقائي)') : '' }}</span>
                                <PlanInput kind="px" :model-value="r.dep == null ? '' : r.dep" :placeholder="f(faMap[r.id]?.monthly)" :disabled="ro" data-field="fa-dep" @commit="setOb(`ob.fa.${i}.dep`, $event > 0 ? $event : null)" /></label>
                        </template>
                        <div v-else class="small mute">{{ L('Land is not depreciated', 'الأرض لا تُهلك') }}</div>
                    </div>
                </div>
                <div class="mt2"><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-fa" @click="act(addFa)">{{ L('Add an asset you own', 'إضافة أصل تملكه') }}</button></div>
                <div class="mt4" data-free="onc">
                    <div class="row"><h4 class="grow">{{ L(OB_FREE.onc[0], OB_FREE.onc[1]) }}</h4><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-free" data-g="onc" @click="addFreeRow('onc')">{{ L('Add a row', 'إضافة صف') }}</button></div>
                    <div v-if="fin.ob.free.onc.length" class="tw nomax"><table><tbody>
                        <tr v-for="(r, i) in fin.ob.free.onc" :key="r.id" :data-row="`onc-${i}`">
                            <td><PlanInput kind="text" :model-value="r.label" :disabled="ro" data-field="label" @commit="setOb(`ob.free.onc.${i}.label`, $event)" /></td>
                            <td class="num"><PlanInput kind="num" :min="0" :model-value="r.amt" :disabled="ro" data-field="amt" @commit="setOb(`ob.free.onc.${i}.amt`, $event)" /></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-free" @click="act(delFree, 'onc', r.id)">{{ L('Delete', 'حذف') }}</button></td>
                        </tr>
                    </tbody></table></div>
                    <div v-else class="small mute" style="padding:6px 0">{{ L('None.', 'لا يوجد.') }}</div>
                </div>
            </div>

            <!-- liabilities -->
            <div class="card" data-part="liabilities">
                <div class="row"><h3 class="grow">{{ L('Liabilities', 'الالتزامات') }}</h3><b>{{ f(O.liab0) }} EGP</b></div>
                <h4 class="mt3">{{ L('Current liabilities', 'الالتزامات المتداولة') }}</h4>
                <div class="tw nomax"><table><tbody>
                    <tr v-for="it in OB_CL" :key="it.key" :data-item="it.key">
                        <td><b>{{ L(it.en, it.ar) }}</b><div class="small mute">{{ L(it.hen, it.har) }}</div></td>
                        <td class="num"><PlanInput kind="num" :min="0" :model-value="fin.ob.items[it.key]?.amt" :disabled="ro" :data-field="`item-${it.key}`" @commit="setOb(`ob.items.${it.key}.amt`, $event)" /></td>
                        <td><template v-if="it.sched"><button class="btn sm" :class="itemOf(fin, 'items|' + it.key)?.s ? '' : 'btn-line'" type="button" :disabled="ro" data-act="settle" :data-ref="`items|${it.key}`" @click="openSched(`items|${it.key}`, L(it.en, it.ar), fin.ob.items[it.key]?.amt)">{{ btnLabel(`items|${it.key}`) }}</button>
                            <div v-if="leftOf(`items|${it.key}`) > 1" class="small mute">{{ f(leftOf(`items|${it.key}`)) }} {{ L('not settled within the plan', 'غير مسوّى داخل الخطة') }}</div></template>
                            <span v-else class="small mute">{{ L('Paid in the first plan month', 'تُسدد في أول شهر من الخطة') }}</span></td>
                    </tr>
                </tbody></table></div>
                <div class="mt4" data-free="ocl">
                    <div class="row"><h4 class="grow">{{ L(OB_FREE.ocl[0], OB_FREE.ocl[1]) }}</h4><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-free" data-g="ocl" @click="addFreeRow('ocl')">{{ L('Add a row', 'إضافة صف') }}</button></div>
                    <div v-if="fin.ob.free.ocl.length" class="tw nomax"><table><tbody>
                        <tr v-for="(r, i) in fin.ob.free.ocl" :key="r.id" :data-row="`ocl-${i}`">
                            <td><PlanInput kind="text" :model-value="r.label" :disabled="ro" data-field="label" @commit="setOb(`ob.free.ocl.${i}.label`, $event)" /></td>
                            <td class="num"><PlanInput kind="num" :min="0" :model-value="r.amt" :disabled="ro" data-field="amt" @commit="setOb(`ob.free.ocl.${i}.amt`, $event)" /></td>
                            <td><button class="btn sm" :class="r.s ? '' : 'btn-line'" type="button" :disabled="ro" data-act="settle" :data-ref="`free|ocl|${r.id}`" @click="openSched(`free|ocl|${r.id}`, r.label || L(OB_FREE.ocl[0], OB_FREE.ocl[1]), r.amt)">{{ btnLabel(`free|ocl|${r.id}`) }}</button>
                                <div v-if="leftOf(`free|ocl|${r.id}`) > 1" class="small mute">{{ f(leftOf(`free|ocl|${r.id}`)) }} {{ L('not settled within the plan', 'غير مسوّى داخل الخطة') }}</div></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-free" @click="act(delFree, 'ocl', r.id)">{{ L('Delete', 'حذف') }}</button></td>
                        </tr>
                    </tbody></table></div>
                    <div v-else class="small mute" style="padding:6px 0">{{ L('None.', 'لا يوجد.') }}</div>
                </div>
                <div class="tw nomax mt2"><table><tbody><tr>
                    <td><b>{{ L('Funding facility already used', 'تسهيل التمويل المستخدم بالفعل') }}</b><div class="small mute">{{ L('Overdraft or credit line balance at the date. Its limit and rate are on page 2.', 'رصيد السحب على المكشوف أو خط الائتمان في التاريخ. حده وسعره في الصفحة 2.') }}</div></td>
                    <td class="num"><PlanInput kind="num" :min="0" :model-value="fin.fac.open" :disabled="ro" data-field="fac-open" @commit="setOb('fac.open', $event)" /></td><td></td></tr></tbody></table></div>

                <h4 style="margin-top:16px">{{ L('Loans', 'القروض') }}</h4>
                <p class="small mute">{{ L('One row per loan you already have. Interest is charged monthly on the balance. If the installment includes interest, the cash paid is just the installment and the interest is part of it. If it does not, interest is paid on top of the installment. The loan statement is on page 3. New loans are on page 2.', 'صف لكل قرض قائم. تُحسب الفائدة شهرياً على الرصيد. إذا كان القسط يشمل الفائدة فالنقد المدفوع هو القسط فقط. وإن لم يشملها تُدفع الفائدة فوق القسط. كشف القرض في الصفحة 3. القروض الجديدة في الصفحة 2.') }}</p>
                <div v-if="fin.ob.loans.length" class="tw nomax" style="overflow-x:auto"><table data-part="ob-loans">
                    <thead><tr><th>{{ L('Loan', 'القرض') }}</th><th>{{ L('Balance (EGP)', 'الرصيد (جنيه)') }}</th><th>{{ L('Yearly interest %', 'الفائدة السنوية ٪') }}</th><th>{{ L('Installment (EGP)', 'القسط (جنيه)') }}</th><th>{{ L('Interval', 'الدورية') }}</th><th>{{ L('Next installment', 'القسط التالي') }}</th><th>{{ L('Includes interest', 'يشمل الفائدة') }}</th><th>{{ L('Interest owed at the date', 'فوائد مستحقة في التاريخ') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="(l, i) in fin.ob.loans" :key="l.id" :data-loan="i">
                            <td><PlanInput kind="text" :model-value="l.name" :disabled="ro" data-field="loan-name" @commit="setOb(`ob.loans.${i}.name`, $event)" /></td>
                            <td><PlanInput kind="num" :min="0" :model-value="l.bal" :disabled="ro" data-field="loan-bal" @commit="setOb(`ob.loans.${i}.bal`, $event)" /></td>
                            <td><PlanInput kind="num" :min="0" :max="100" :model-value="pctOf3(l.rate)" :disabled="ro" data-field="loan-rate" @commit="setOb(`ob.loans.${i}.rate`, $event / 100)" /></td>
                            <td><PlanInput kind="num" :min="0" :model-value="l.inst" :disabled="ro" data-field="loan-inst" @commit="setOb(`ob.loans.${i}.inst`, $event)" /></td>
                            <td><select class="sel" :value="l.iv" :disabled="ro" data-field="loan-iv" @change="setOb(`ob.loans.${i}.iv`, $event.target.value)"><option v-for="(n, k) in INTERVALS" :key="k" :value="k">{{ L(n[0], n[1]) }}</option></select></td>
                            <td><select class="sel" :value="l.next" :disabled="ro" data-field="loan-next" @change="setOb(`ob.loans.${i}.next`, $event.target.value)"><option value="">—</option><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select></td>
                            <td class="tc"><input type="checkbox" :checked="l.incl" :disabled="ro" data-field="loan-incl" @change="setOb(`ob.loans.${i}.incl`, $event.target.checked)" /></td>
                            <td><PlanInput kind="num" :min="0" :model-value="l.acc" :disabled="ro" data-field="loan-acc" @commit="setOb(`ob.loans.${i}.acc`, $event)" /></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-loan" @click="act(delExistingLoan, l.id)">{{ L('Delete', 'حذف') }}</button>
                                <div v-if="doneText(l.id)" class="small mute" data-v="loan-done">{{ doneText(l.id) }}</div></td>
                        </tr>
                    </tbody>
                </table></div>
                <div class="mt2"><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-loan" @click="act(addExistingLoan, months[0])">{{ L('Add a loan', 'إضافة قرض') }}</button></div>
            </div>

            <!-- equity -->
            <div class="card" data-part="equity">
                <div class="row"><h3 class="grow">{{ L('Equity', 'حقوق الملكية') }}</h3><b>{{ f(O.eqT) }} EGP</b></div>
                <div class="tw nomax"><table><tbody>
                    <tr><td><b>{{ L('Paid-up capital', 'رأس المال المدفوع') }}</b><div class="small mute">{{ L('Capital paid in by the owners.', 'رأس المال المدفوع من الملاك.') }}</div></td><td class="num"><PlanInput kind="num" :min="0" :model-value="fin.ob.eq.paid" :disabled="ro" data-field="eq-paid" @commit="setOb('ob.eq.paid', $event)" /></td></tr>
                    <tr><td><b>{{ L('Legal reserve', 'الاحتياطي القانوني') }}</b><div class="small mute">{{ L('Reserve you already hold.', 'احتياطي تملكه بالفعل.') }}</div></td><td class="num"><PlanInput kind="num" :min="0" :model-value="fin.ob.eq.legal" :disabled="ro" data-field="eq-legal" @commit="setOb('ob.eq.legal', $event)" /></td></tr>
                    <tr><td><b>{{ L('Retained earnings', 'الأرباح المحتجزة') }}</b><div class="small mute">{{ L('Profits kept from earlier years (negative for accumulated losses).', 'أرباح محتجزة من سنوات سابقة (سالبة للخسائر المتراكمة).') }}
                        <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="plug-re" style="margin-inline-start:6px" @click="plug">{{ L('Make the sheet balance', 'اجعل الميزانية متوازنة') }}</button></div></td>
                        <td class="num"><PlanInput kind="num" :model-value="fin.ob.eq.re" :disabled="ro" data-field="eq-re" @commit="setOb('ob.eq.re', $event)" /></td></tr>
                </tbody></table></div>
                <div class="mt4" data-free="eq">
                    <div class="row"><h4 class="grow">{{ L(OB_FREE.eq[0], OB_FREE.eq[1]) }}</h4><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-free" data-g="eq" @click="addFreeRow('eq')">{{ L('Add a row', 'إضافة صف') }}</button></div>
                    <div v-if="fin.ob.free.eq.length" class="tw nomax"><table><tbody>
                        <tr v-for="(r, i) in fin.ob.free.eq" :key="r.id" :data-row="`eq-${i}`">
                            <td><PlanInput kind="text" :model-value="r.label" :disabled="ro" data-field="label" @commit="setOb(`ob.free.eq.${i}.label`, $event)" /></td>
                            <td class="num"><PlanInput kind="num" :model-value="r.amt" :disabled="ro" data-field="amt" @commit="setOb(`ob.free.eq.${i}.amt`, $event)" /></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-free" @click="act(delFree, 'eq', r.id)">{{ L('Delete', 'حذف') }}</button></td>
                        </tr>
                    </tbody></table></div>
                    <div v-else class="small mute" style="padding:6px 0">{{ L('None.', 'لا يوجد.') }}</div>
                </div>
            </div>

            <div class="card" data-part="confirm">
                <div class="row"><button v-if="canEdit" class="btn" :class="ready ? 'btn-line' : ''" type="button" data-act="confirm-ob" @click="confirm">{{ fin.ob.ok ? L('Opening balance confirmed. Confirm again', 'تم اعتماد الرصيد الافتتاحي. اعتمد مرة أخرى') : L('Confirm opening balance', 'اعتماد الرصيد الافتتاحي') }}</button>
                    <span v-if="!balanced" class="small mute" data-note="must-balance">{{ L('The balance sheet must balance first.', 'يجب أن تتوازن الميزانية أولاً.') }}</span>
                    <span v-if="fin.ob.ok" class="badge b-green" data-part="confirmed">{{ L('Confirmed', 'معتمد') }}</span></div>
                <ul v-if="problems.length" class="small" style="margin-top:8px" data-part="problems"><li v-for="(p, i) in problems" :key="i">{{ problemText(p) }}</li></ul>
            </div>
            <div v-if="fin.basis?.length" class="note small" data-part="basis"><div v-for="(b, i) in fin.basis" :key="i">{{ isRtl ? (b.ar || b.en) : (b.en || b.ar) }}</div></div>
        </div>

        <!-- ───────── page 2 ───────── -->
        <div v-else-if="sub === 'fund'" data-part="page-fund">
            <div class="note small">{{ L('Money coming in during the plan. Loans you already have are on page 1. Here you add new loans, the funding facility, money the owners put in or take out, and the tax settings. Loans taken against an asset are set in the Capex step.', 'الأموال الداخلة خلال الخطة. القروض القائمة في الصفحة 1. هنا تضيف القروض الجديدة وتسهيل التمويل وأموال الملاك الداخلة أو الخارجة وإعدادات الضريبة. القروض المأخوذة مقابل أصل تُضبط في خطوة الإنفاق الرأسمالي.') }}</div>
            <div class="card" data-part="new-loans">
                <h3>{{ L('New loans', 'قروض جديدة') }}</h3>
                <p class="small mute">{{ L('Drawn in the month chosen. Interest runs from the next month and is paid monthly. Grace is the number of months before the first repayment.', 'تُسحب في الشهر المختار. تبدأ الفائدة من الشهر التالي وتُدفع شهرياً. السماح هو عدد الأشهر قبل أول سداد.') }}</p>
                <div class="row mb2"><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-new-loan" @click="addNewLoan(fin, months[0]); doc.touch()">{{ L('Add a loan', 'إضافة قرض') }}</button></div>
                <div v-if="fin.loans.length" class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Loan', 'القرض') }}</th><th>{{ L('Amount (EGP)', 'المبلغ (جنيه)') }}</th><th>{{ L('Drawn', 'يُسحب') }}</th><th>{{ L('Interest (% a year)', 'الفائدة (٪ سنوياً)') }}</th><th>{{ L('Months to repay', 'أشهر السداد') }}</th><th>{{ L('Grace (months)', 'السماح (أشهر)') }}</th><th>{{ L('Repayment', 'السداد') }}</th><th>{{ L('Installment every', 'القسط كل') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="(l, i) in fin.loans" :key="i" :data-nloan="i">
                            <td><PlanInput kind="text" :model-value="l.name" :disabled="ro" data-field="nl-name" @commit="setFin(`loans.${i}.name`, $event)" /></td>
                            <td><PlanInput kind="num" :min="0" :model-value="l.amount" :disabled="ro" data-field="nl-amount" @commit="setFin(`loans.${i}.amount`, $event)" /></td>
                            <td><select class="sel" :value="l.start" :disabled="ro" data-field="nl-start" @change="setFin(`loans.${i}.start`, $event.target.value)"><option v-for="ym in months" :key="ym" :value="ym">{{ L('Drawn in ', 'يُسحب في ') }}{{ ymLabel(ym) }}</option></select></td>
                            <td><PlanInput kind="num" :min="0" :max="200" :model-value="l.rate" :disabled="ro" data-field="nl-rate" @commit="setFin(`loans.${i}.rate`, $event)" /></td>
                            <td><PlanInput kind="int" :min="0" :max="480" :model-value="l.months" :disabled="ro" data-field="nl-months" @commit="setFin(`loans.${i}.months`, $event)" /></td>
                            <td><PlanInput kind="int" :min="0" :max="240" :model-value="l.grace" :disabled="ro" data-field="nl-grace" @commit="setFin(`loans.${i}.grace`, $event)" /></td>
                            <td><select class="sel" :value="l.method" :disabled="ro" data-field="nl-method" @change="setFin(`loans.${i}.method`, $event.target.value)"><option v-for="(n, k) in LOAN_METHODS" :key="k" :value="k">{{ L(n[0], n[1]) }}</option></select></td>
                            <td><select class="sel" :value="l.iv || 'm'" :disabled="ro" data-field="nl-iv" @change="setFin(`loans.${i}.iv`, $event.target.value)"><option v-for="(n, k) in INTERVALS" :key="k" :value="k">{{ L(n[0], n[1]) }}</option></select></td>
                            <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-new-loan" @click="fin.loans.splice(i, 1); doc.touch()">{{ L('Remove', 'حذف') }}</button></td>
                        </tr>
                    </tbody>
                </table></div>
                <p v-else class="small mute" data-note="no-new-loans">{{ L('No new loans entered.', 'لا توجد قروض جديدة.') }}</p>
            </div>
            <div class="card" data-part="facility">
                <h3>{{ L('Funding facility (overdraft)', 'تسهيل التمويل (سحب على المكشوف)') }}</h3>
                <p class="small mute">{{ L('The facility is drawn automatically whenever cash would fall below the minimum, up to the limit, and repaid when cash is available. Interest is paid monthly on the balance of the month before. With no limit, a shortfall shows as a funding gap instead.', 'يُسحب التسهيل تلقائياً كلما انخفض النقد عن الحد الأدنى حتى سقف التسهيل، ويُسدد عند توفر النقد. تُدفع الفائدة شهرياً على رصيد الشهر السابق. بلا سقف يظهر العجز كفجوة تمويل.') }}</p>
                <div class="row" style="align-items:flex-end;gap:14px;flex-wrap:wrap">
                    <label class="fld"><span>{{ L('Facility limit (EGP, 0 = none)', 'سقف التسهيل (جنيه، 0 = بلا)') }}</span><PlanInput kind="num" :min="0" :model-value="fin.fac.limit" :disabled="ro" data-field="fac-limit" @commit="setFin('fac.limit', $event)" /></label>
                    <label class="fld"><span>{{ L('Interest (% a year)', 'الفائدة (٪ سنوياً)') }}</span><PlanInput kind="num" :min="0" :max="200" :model-value="fin.fac.rate" :disabled="ro" data-field="fac-rate" @commit="setFin('fac.rate', $event)" /></label>
                    <label class="fld"><span>{{ L('Minimum cash to keep (EGP)', 'أقل نقد يُحتفظ به (جنيه)') }}</span><PlanInput kind="num" :model-value="fin.fac.minCash" :disabled="ro" data-field="fac-min" @commit="setFin('fac.minCash', $event)" /></label>
                </div>
            </div>
            <div class="card" data-part="equity-moves">
                <h3>{{ L('Capital contributions and dividends', 'زيادات رأس المال وتوزيعات الأرباح') }}</h3>
                <p class="small mute">{{ L('A positive amount is money the owners put in (paid-in capital). A negative amount is a dividend or a withdrawal.', 'المبلغ الموجب مال يضعه الملاك (رأس مال مدفوع). المبلغ السالب توزيع أرباح أو سحب.') }}</p>
                <div class="row mb2"><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-eq" @click="addEquityMove(fin, months[0]); doc.touch()">{{ L('Add a movement', 'إضافة حركة') }}</button></div>
                <div v-if="fin.eq.length" class="tw nomax"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Amount (EGP)', 'المبلغ (جنيه)') }}</th><th></th></tr></thead>
                    <tbody><tr v-for="(e, i) in fin.eq" :key="i" :data-eq="i">
                        <td><select class="sel" :value="e.ym" :disabled="ro" data-field="eq-ym" @change="setFin(`eq.${i}.ym`, $event.target.value)"><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select></td>
                        <td><PlanInput kind="num" :model-value="e.amt" :disabled="ro" data-field="eq-amt" @commit="setFin(`eq.${i}.amt`, $event)" /></td>
                        <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="del-eq" @click="fin.eq.splice(i, 1); doc.touch()">{{ L('Remove', 'حذف') }}</button></td>
                    </tr></tbody>
                </table></div>
                <p v-else class="small mute" data-note="no-eq">{{ L('None entered.', 'لا توجد حركات.') }}</p>
            </div>
            <div class="card" data-part="tax">
                <h3>{{ L('Tax', 'الضريبة') }}</h3>
                <p class="small mute">{{ L('Tax is worked out on the profit of the calendar year so far, so a loss in a later month reverses tax of earlier months. It is paid in the chosen month of the following year. Income tax owed at the opening date is paid as scheduled on page 1.', 'تُحسب الضريبة على أرباح السنة التقويمية حتى تاريخه، فخسارة شهر لاحق تعكس ضريبة الأشهر السابقة. تُدفع في الشهر المختار من السنة التالية. ضريبة الدخل المستحقة في تاريخ الافتتاح تُسدد حسب الجدول في الصفحة 1.') }}</p>
                <div class="row" style="align-items:flex-end;gap:14px">
                    <label class="fld"><span>{{ L('Income tax rate (%)', 'نسبة ضريبة الدخل (٪)') }}</span><PlanInput kind="num" :min="0" :max="100" :model-value="fin.tax.rate" :disabled="ro" data-field="tax-rate" @commit="setFin('tax.rate', $event)" /></label>
                    <label class="fld"><span>{{ L('Tax is paid in', 'تُسدد الضريبة في') }}</span>
                        <select class="sel" :value="fin.tax.payMonth" :disabled="ro" data-field="tax-month" @change="setFin('tax.payMonth', Number($event.target.value))"><option v-for="n in 12" :key="n" :value="n">{{ monthName(n) }}</option></select></label>
                </div>
            </div>

            <div v-if="FU" data-part="fund-results">
                <div class="tiles" data-part="fund-tiles">
                    <div class="tile" data-tile="debt"><span>{{ L('Debt at the end', 'الدين في النهاية') }}</span><b>{{ m2(FU.closingDebt) }}</b><span>{{ L('loans and facility, EGP m', 'القروض والتسهيل، مليون جنيه') }}</span></div>
                    <div class="tile" data-tile="drawn"><span>{{ L('New loans drawn', 'قروض جديدة مسحوبة') }}</span><b>{{ m2(sumArr(FU.draw)) }}</b><span>{{ L('EGP m, new and against assets', 'مليون جنيه، جديدة ومقابل أصول') }}</span></div>
                    <div class="tile" data-tile="interest"><span>{{ L('Interest, whole plan', 'الفوائد، الخطة كلها') }}</span><b>{{ m2(FU.totInterest) }}</b><span>EGP m</span></div>
                    <div class="tile" :class="FU.peakNeed > 0 ? 'warn' : 'ok'" data-tile="peak"><span>{{ L('Peak funding need', 'ذروة الحاجة للتمويل') }}</span><b>{{ m2(FU.peakNeed) }}</b><span>{{ FU.peakIdx >= 0 ? L('in ', 'في ') + ymLabel(FU.ms[FU.peakIdx]) : L('none', 'لا يوجد') }}</span></div>
                    <div class="tile" :class="FU.minCash < 0 ? 'warn' : ''" data-tile="mincash"><span>{{ L('Lowest cash', 'أقل نقد') }}</span><b>{{ m2(FU.minCash) }}</b><span>{{ L('in ', 'في ') }}{{ ymLabel(FU.ms[FU.minIdx]) }}</span></div>
                </div>
                <div class="card"><h4>{{ L('Debt and cash at month end (EGP m)', 'الدين والنقد في نهاية الشهر (مليون جنيه)') }}</h4><ApChart kind="lines" plain :labels="labels" :series="debtSeries" unit="EGP m" :digits="2" /></div>
                <div class="card"><h4>{{ L('Funding need by month (EGP m)', 'الحاجة للتمويل بالشهر (مليون جنيه)') }}</h4><ApChart kind="stack" plain :labels="labels" :series="needSeries" unit="EGP m" :digits="2" /></div>
                <div class="card" data-part="fund-table">
                    <h4>{{ L('Debt month by month (EGP)', 'الدين شهراً بشهر (جنيه)') }}</h4>
                    <div class="tw nomax" style="overflow-x:auto"><table>
                        <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Interest expense', 'مصروف الفوائد') }}</th><th>{{ L('Loan repayments', 'سداد القروض') }}</th><th>{{ L('Loans at month end', 'القروض في نهاية الشهر') }}</th><th>{{ L('Facility used', 'التسهيل المستخدم') }}</th><th>{{ L('Funding gap', 'فجوة التمويل') }}</th><th>{{ L('Funding need', 'الحاجة للتمويل') }}</th><th>{{ L('Cash', 'النقد') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(ym, i) in FU.ms" :key="ym" :data-month="ym"><td class="nowrap">{{ ymLabel(ym) }}</td><td>{{ f(FU.finCost[i]) }}</td><td>{{ f(FU.repay[i]) }}</td><td>{{ f(FU.lb[i]) }}</td><td>{{ f(FU.fac[i]) }}</td><td :class="{ neg: FU.gap[i] > 0 }">{{ f(FU.gap[i]) }}</td><td>{{ f(FU.need[i]) }}</td><td :class="{ neg: FU.cash[i] < 0 }">{{ f(FU.cash[i]) }}</td></tr>
                            <tr class="tot" data-part="fund-total"><td>{{ L('Total', 'الإجمالي') }}</td><td>{{ f(sumArr(FU.finCost)) }}</td><td>{{ f(sumArr(FU.repay)) }}</td><td></td><td></td><td></td><td></td><td></td></tr>
                        </tbody>
                    </table></div>
                </div>
            </div>
            <div v-else class="mute" data-part="fund-loading">{{ L('Working out the funding…', 'جارٍ حساب التمويل…') }}</div>
        </div>

        <!-- ───────── page 3 ───────── -->
        <div v-else data-part="page-res">
            <div v-if="R && OB">
                <div class="card" data-part="opening-sheet">
                    <h3>{{ L('Opening balance sheet as at', 'الميزانية الافتتاحية كما في') }} {{ dateLabel }}</h3>
                    <div class="dgrid two" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px">
                        <div class="tw nomax"><table>
                            <thead><tr><th>{{ L('Assets', 'الأصول') }}</th><th class="num">EGP</th></tr></thead>
                            <tbody>
                                <tr><td>{{ L('Cash and banks', 'النقد والبنوك') }}</td><td class="num">{{ f(O.cash) }}</td></tr>
                                <tr><td>{{ L('Livestock inventory (herd)', 'مخزون الماشية (القطيع)') }}</td><td class="num">{{ f(O.stock) }}</td></tr>
                                <tr><td>{{ L('Feed stock', 'مخزون العلف') }}</td><td class="num">{{ f(O.feedStock) }}</td></tr>
                                <tr><td>{{ L('Inventory: medicine, spares and materials', 'مخزون: أدوية وقطع غيار ومواد') }}</td><td class="num">{{ f(O.inv) }}</td></tr>
                                <tr v-for="it in OB_CA" :key="it.key"><td>{{ L(it.en, it.ar) }}</td><td class="num">{{ f(itemAmt(it.key)) }}</td></tr>
                                <tr><td>{{ L('Other current assets', 'أصول متداولة أخرى') }}</td><td class="num">{{ f(freeSum('oca')) }}</td></tr>
                                <tr><td>{{ L('Fixed assets (net)', 'الأصول الثابتة (صافي)') }}</td><td class="num">{{ f(O.fa0) }}</td></tr>
                                <tr><td>{{ L('Other non-current assets', 'أصول غير متداولة أخرى') }}</td><td class="num">{{ f(O.onc) }}</td></tr>
                                <tr class="tot"><td>{{ L('Total assets', 'إجمالي الأصول') }}</td><td class="num" data-v="sheet-assets">{{ f(O.assets0) }}</td></tr>
                            </tbody>
                        </table></div>
                        <div class="tw nomax"><table>
                            <thead><tr><th>{{ L('Liabilities and equity', 'الالتزامات وحقوق الملكية') }}</th><th class="num">EGP</th></tr></thead>
                            <tbody>
                                <tr v-for="it in OB_CL" :key="it.key"><td>{{ L(it.en, it.ar) }}</td><td class="num">{{ f(itemAmt(it.key)) }}</td></tr>
                                <tr><td>{{ L('Other current liabilities', 'التزامات متداولة أخرى') }}</td><td class="num">{{ f(freeSum('ocl')) }}</td></tr>
                                <tr><td>{{ L('Funding facility used', 'تسهيل التمويل المستخدم') }}</td><td class="num">{{ f(O.fac0) }}</td></tr>
                                <tr><td>{{ L('Loans (with interest owed)', 'القروض (مع الفوائد المستحقة)') }}</td><td class="num">{{ f((O.loans0 || 0) + (O.accInt0 || 0)) }}</td></tr>
                                <tr class="sub"><td>{{ L('Total liabilities', 'إجمالي الالتزامات') }}</td><td class="num">{{ f(O.liab0) }}</td></tr>
                                <tr><td>{{ L('Paid-up capital', 'رأس المال المدفوع') }}</td><td class="num">{{ f(fin.ob.eq.paid) }}</td></tr>
                                <tr><td>{{ L('Legal reserve', 'الاحتياطي القانوني') }}</td><td class="num">{{ f(fin.ob.eq.legal) }}</td></tr>
                                <tr><td>{{ L('Retained earnings', 'الأرباح المحتجزة') }}</td><td class="num">{{ f(fin.ob.eq.re) }}</td></tr>
                                <tr><td>{{ L('Other equity items', 'بنود حقوق ملكية أخرى') }}</td><td class="num">{{ f(O.eqOther) }}</td></tr>
                                <tr class="sub"><td>{{ L('Total equity', 'إجمالي حقوق الملكية') }}</td><td class="num">{{ f(O.eqT) }}</td></tr>
                                <tr class="tot"><td>{{ L('Total liabilities and equity', 'إجمالي الالتزامات وحقوق الملكية') }}</td><td class="num" data-v="sheet-le">{{ f((O.liab0 || 0) + (O.eqT || 0)) }}</td></tr>
                            </tbody>
                        </table></div>
                    </div>
                    <div class="note" :class="balanced ? 'ok' : 'bad'" style="margin-top:10px" data-part="sheet-note">
                        <template v-if="balanced">{{ L('✓ Assets equal liabilities plus equity.', '✓ الأصول تساوي الالتزامات وحقوق الملكية.') }}</template>
                        <template v-else>{{ L('✗ Difference: ', '✗ الفرق: ') }}{{ f(O.diff) }} EGP. {{ L('Assets must equal liabilities plus equity. The statements still balance: retained earnings is taken as the balancing figure until you fix this.', 'يجب أن تساوي الأصول الالتزامات وحقوق الملكية. تبقى القوائم متوازنة: تُؤخذ الأرباح المحتجزة كرقم موازِن إلى أن تصلح ذلك.') }}</template>
                    </div>
                </div>

                <div class="row" style="margin:8px 0">
                    <div class="seg" role="group" data-part="period">
                        <button class="btn sm" :class="{ 'btn-line': per !== 'month' }" type="button" data-per="month" @click="per = 'month'">{{ L('By month', 'بالشهر') }}</button>
                        <button class="btn sm" :class="{ 'btn-line': per !== 'year' }" type="button" data-per="year" @click="per = 'year'">{{ L('By year', 'بالسنة') }}</button>
                    </div>
                </div>

                <div class="card" data-part="settle-table">
                    <h3>{{ L('Opening balances turning into cash (EGP)', 'الأرصدة الافتتاحية المتحولة إلى نقد (جنيه)') }}</h3>
                    <p class="small mute">{{ L('The money collected (positive) and paid (negative) because of the balances you typed. They also flow into the plan’s receivables, payables and cash.', 'الأموال المحصّلة (موجب) والمدفوعة (سالب) بسبب الأرصدة التي أدخلتها. وتدخل أيضاً في ذمم الخطة وأرصدة الدائنين والنقد.') }}</p>
                    <div class="tw nomax" style="overflow-x:auto"><table>
                        <thead><tr><th>{{ L('Line', 'البند') }}</th><th v-for="c in cols" :key="c" class="num">{{ c }}</th></tr></thead>
                        <tbody><tr v-for="(l, i) in R.settle" :key="i" :data-line="l.id"><td>{{ settleLabel(l) }}</td><td v-for="(v, j) in vals(l)" :key="j" class="num" :class="{ neg: v < 0 }">{{ f(v) }}</td></tr></tbody>
                    </table></div>
                    <template v-if="R.release.length">
                        <h4 class="mt4">{{ L('Released', 'المحمّل') }}</h4>
                        <div class="tw nomax" style="overflow-x:auto"><table>
                            <thead><tr><th>{{ L('Line', 'البند') }}</th><th v-for="c in cols" :key="c" class="num">{{ c }}</th></tr></thead>
                            <tbody><tr v-for="(l, i) in R.release" :key="i" data-line="relPre"><td>{{ settleLabel(l) }}</td><td v-for="(v, j) in vals(l)" :key="j" class="num">{{ f(v) }}</td></tr></tbody>
                        </table></div>
                    </template>
                </div>

                <template v-if="fin.ob.loans.length">
                    <div class="card" data-part="loan-stmt">
                        <h3>{{ L('Loan statement (EGP)', 'كشف القروض (جنيه)') }}</h3>
                        <p class="small mute">{{ L('The loans you already have. The end balance goes to the balance sheet.', 'القروض التي تملكها بالفعل. الرصيد الأخير يذهب إلى الميزانية.') }}</p>
                        <div class="tw nomax" style="overflow-x:auto"><table>
                            <thead><tr><th>{{ L('Line', 'البند') }}</th><th v-for="c in cols" :key="c" class="num">{{ c }}</th></tr></thead>
                            <tbody><tr v-for="l in R.loanStmt" :key="l.id" :class="l.cls" :data-line="l.id"><td>{{ stmtLabel(l.id) }}</td><td v-for="(v, j) in vals(l)" :key="j" class="num">{{ f(v) }}</td></tr></tbody>
                        </table></div>
                    </div>
                    <div class="card" data-part="loan-int">
                        <h3>{{ L('Loan interest statement (EGP)', 'كشف فوائد القروض (جنيه)') }}</h3>
                        <p class="small mute">{{ L('Interest is an expense every month. Cash goes out on the installment dates. The unpaid part is owed to the lender and shows on the balance sheet.', 'الفائدة مصروف كل شهر. يخرج النقد في تواريخ الأقساط. الجزء غير المدفوع مستحق للمقرض ويظهر في الميزانية.') }}</p>
                        <div class="tw nomax" style="overflow-x:auto"><table>
                            <thead><tr><th>{{ L('Line', 'البند') }}</th><th v-for="c in cols" :key="c" class="num">{{ c }}</th></tr></thead>
                            <tbody><tr v-for="l in R.loanInt" :key="l.id" :class="l.cls" :data-line="l.id"><td>{{ stmtLabel(l.id) }}</td><td v-for="(v, j) in vals(l)" :key="j" class="num">{{ f(v) }}</td></tr></tbody>
                        </table></div>
                    </div>
                </template>
            </div>
            <div v-else class="mute" data-part="res-loading">{{ L('Working out the opening balance…', 'جارٍ حساب الرصيد الافتتاحي…') }}</div>
        </div>

        <SettlementEditor v-if="edit" :title="edit.title" :amount="edit.amt" :months="months" :schedule="editSchedule" :date-label="dateLabel" :ym-label="ymLabel"
                          @save="saveSched" @reset="resetSched" @cancel="edit = null" />
    </div>
</template>
