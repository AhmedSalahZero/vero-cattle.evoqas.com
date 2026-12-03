<script setup>
/**
 * Steps/Manpower.vue — step 8 (port of V8 finMan)
 * Component Plan
 *  1. Props   — doc (the useFinDoc object: fin, man figures, meta.months), canEdit
 *  2. Actions — pay settings (on-cost %, yearly increase %, month of the increase) · add / edit / remove a position (cost centre, title, people today, monthly salary) ·
 *               type the new hires of any month (blank or 0 removes it)
 *  3. Content — pay settings · positions table · new-hires grid · six tiles (pay, people first/last month, pay as % of revenue) ·
 *               chart of pay by cost centre · month table with totals
 *  4. Filters — none
 *  5. Permissions — inputs and buttons are disabled / hidden when the user may only view
 *  6. Mobile/RTL — tables scroll sideways; months and numbers follow the page language
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import PlanInput from '../Fields/PlanInput.vue'
import { pfmt } from '../planFormat.js'
import { CCS, CC_NAMES, addPosition, setHire } from '../finEdit.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const pct = (v) => (v === null || v === undefined ? '—' : f(v, 1) + '%')
const m2 = (v) => f(v / 1e6, 2)
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }
const monthName = (m) => new Intl.DateTimeFormat(lang.value, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2001, m - 1, 1)))

const fin = computed(() => props.doc.fin.value)
const M = computed(() => props.doc.man.value)
const months = computed(() => props.doc.meta.value?.months || [])
const ro = computed(() => !props.canEdit)
const ccName = (c) => L(CC_NAMES[c][0], CC_NAMES[c][1])
const labels = computed(() => (M.value?.rows || []).map((r) => ymLabel(r.ym)))
const byCc = computed(() => [
    { name: ccName('Operations'), v: (M.value?.rows || []).map((r) => r.o / 1e3) },
    { name: ccName('Sales & Marketing'), v: (M.value?.rows || []).map((r) => r.s / 1e3) },
    { name: ccName('General'), v: (M.value?.rows || []).map((r) => r.g / 1e3) },
])
// V8 second chart: people on the payroll, one line per cost centre
const people = computed(() => ['Operations', 'Sales & Marketing', 'General'].map((c) => ({ name: ccName(c), v: M.value?.headsBy?.[c] || [] })))

const add = () => { addPosition(fin.value); props.doc.touch() }
const remove = (i) => { fin.value.man.splice(i, 1); props.doc.touch() }
const hire = (row, ym, v) => { setHire(row, ym, v); props.doc.touch() }
</script>

<template>
    <div v-if="fin" data-part="manpower">
        <div class="card" data-part="pay-settings">
            <h4>{{ L('Pay settings', 'إعدادات الأجور') }}</h4>
            <p class="small mute">{{ L('Pay of a month = people × monthly salary × the yearly increase so far × (1 + salary taxes and social insurance rate). The rate covers employer taxes, social insurance and other charges on top of the salary.', 'أجر الشهر = العدد × الراتب الشهري × الزيادة السنوية حتى الآن × (1 + نسبة الضرائب والتأمينات الاجتماعية). تشمل هذه النسبة الضرائب والتأمينات وأي أعباء أخرى فوق الراتب.') }}</p>
            <div class="row" style="gap:14px 28px;flex-wrap:wrap;align-items:flex-end" data-part="pay-row">
                <label class="fld"><span>{{ L('Salary Taxes & Social Insurance Rate (%)', 'نسبة الضرائب والتأمينات الاجتماعية على الرواتب (٪)') }}</span>
                    <PlanInput kind="num" :min="0" :max="200" :model-value="fin.sal.oncost" :disabled="ro" data-field="oncost" @commit="doc.set('sal.oncost', $event)" /></label>
                <label class="fld"><span>{{ L('Yearly salary increase (%)', 'زيادة الرواتب السنوية (٪)') }}</span>
                    <PlanInput kind="num" :min="0" :max="200" :model-value="fin.sal.raise" :disabled="ro" data-field="raise" @commit="doc.set('sal.raise', $event)" /></label>
                <label class="fld"><span>{{ L('Month the increase takes effect', 'شهر سريان الزيادة') }}</span>
                    <select class="sel" style="width:150px" data-field="raise-month" :value="fin.sal.raiseMonth" :disabled="ro" @change="doc.set('sal.raiseMonth', Number($event.target.value))">
                        <option v-for="m in 12" :key="m" :value="m">{{ monthName(m) }}</option>
                    </select></label>
            </div>
        </div>

        <div class="card" data-part="positions">
            <div class="row" style="align-items:center"><h4 class="grow mb0">{{ L('Positions', 'الوظائف') }}</h4>
                <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="add-position" @click="add">+ {{ L('Add a position', 'إضافة وظيفة') }}</button></div>
            <div v-if="!fin.man.length" class="note" data-part="no-positions">{{ L('No positions yet. Add the people you employ and the salary of each.', 'لا توجد وظائف بعد. أضف العاملين ومرتب كل وظيفة.') }}</div>
            <div v-else class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr><th>{{ L('Cost centre', 'مركز التكلفة') }}</th><th>{{ L('Position', 'المسمى') }}</th><th>{{ L('People today', 'العاملون اليوم') }}</th><th>{{ L('Monthly salary (EGP)', 'الراتب الشهري (جنيه)') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="(r, i) in fin.man" :key="i" :data-row="i">
                        <td><select class="sel" data-field="cc" :value="r.cc" :disabled="ro" @change="doc.set(`man.${i}.cc`, $event.target.value)"><option v-for="c in CCS" :key="c" :value="c">{{ ccName(c) }}</option></select></td>
                        <td><PlanInput kind="text" :model-value="r.title" :disabled="ro" data-field="title" @commit="doc.set(`man.${i}.title`, $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="r.head" :disabled="ro" data-field="head" @commit="doc.set(`man.${i}.head`, $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="r.sal" :disabled="ro" data-field="sal" @commit="doc.set(`man.${i}.sal`, $event)" /></td>
                        <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="remove-position" @click="remove(i)">✕</button></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-if="fin.man.length" class="card" data-part="hires">
            <h4>{{ L('New hires by month', 'التعيينات الجديدة بالشهر') }}</h4>
            <p class="small mute">{{ L('Type how many people join in a month. A blank or 0 clears it.', 'اكتب عدد من ينضمون في الشهر. الفارغ أو 0 يمسحه.') }}</p>
            <div class="tw nomax" style="overflow-x:auto;max-height:60vh"><table>
                <thead><tr><th>{{ L('Position', 'المسمى') }}</th><th v-for="ym in months" :key="ym" class="nowrap">{{ ymLabel(ym) }}</th></tr></thead>
                <tbody>
                    <tr v-for="(r, i) in fin.man" :key="i" :data-hire-row="i">
                        <td class="nowrap">{{ r.title || ccName(r.cc) }}</td>
                        <td v-for="ym in months" :key="ym"><PlanInput kind="int" :min="0" :model-value="r.hire?.[ym] ?? 0" :disabled="ro" data-cell="hire" @commit="hire(r, ym, $event)" /></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-if="M" data-part="results">
            <div class="tiles" data-part="tiles">
                <div class="tile" data-tile="pay"><span>{{ L('Total pay', 'إجمالي الأجور') }}</span><b>{{ m2(M.tiles.pay) }}</b><span>{{ L('EGP m, with on-cost', 'مليون جنيه، شاملة التكاليف الإضافية') }}</span></div>
                <div class="tile" data-tile="first"><span>{{ L('People, first month', 'العاملون، أول شهر') }}</span><b>{{ f(M.tiles.first, 0) }}</b></div>
                <div class="tile" data-tile="last"><span>{{ L('People, last month', 'العاملون، آخر شهر') }}</span><b>{{ f(M.tiles.last, 0) }}</b></div>
                <div class="tile" data-tile="delta"><span>{{ L('Change in people', 'التغير في العدد') }}</span><b>{{ f(M.tiles.delta, 0) }}</b></div>
                <div class="tile" data-tile="paypct"><span>{{ L('Pay as % of revenue', 'الأجور كنسبة من الإيراد') }}</span><b>{{ M.tiles.payPct === null ? L('n/a', 'غير متاح') : pct(M.tiles.payPct) }}</b></div>
            </div>
            <div class="dgrid two" data-part="charts">
                <div class="card" data-chart="pay"><h4>{{ L('Pay by cost centre (EGP thousand)', 'الأجور حسب مركز التكلفة (ألف جنيه)') }}</h4>
                    <ApChart kind="group" plain :labels="labels" :series="byCc" unit="EGP k" :digits="0" /></div>
                <div class="card" data-chart="people"><h4>{{ L('People on the payroll', 'العاملون على كشف الرواتب') }}</h4>
                    <ApChart kind="lines" plain :labels="labels" :series="people" :unit="L('people', 'عامل')" :digits="0" /></div>
            </div>
            <div class="card" data-part="month-table">
                <h4>{{ L('Month by month (EGP)', 'شهراً بشهر (جنيه)') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ L('People', 'العاملون') }}</th><th>{{ ccName('Operations') }}</th><th>{{ ccName('Sales & Marketing') }}</th><th>{{ ccName('General') }}</th><th>{{ L('Total pay', 'إجمالي الأجور') }}</th><th>{{ L('% of revenue', '٪ من الإيراد') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in M.rows" :key="r.ym" :data-month="r.ym"><td class="nowrap">{{ ymLabel(r.ym) }}</td><td>{{ f(r.hc, 0) }}</td><td>{{ f(r.o) }}</td><td>{{ f(r.s) }}</td><td>{{ f(r.g) }}</td><td>{{ f(r.t) }}</td><td>{{ pct(r.pos) }}</td></tr>
                        <tr class="tot" data-part="month-total"><td>{{ L('Total', 'الإجمالي') }}</td><td></td><td>{{ f(M.totals.o) }}</td><td>{{ f(M.totals.s) }}</td><td>{{ f(M.totals.g) }}</td><td>{{ f(M.totals.t) }}</td><td></td></tr>
                    </tbody>
                </table></div>
            </div>
        </div>
        <div v-else class="mute" data-part="man-loading">{{ L('Working out the pay…', 'جارٍ حساب الأجور…') }}</div>
    </div>
</template>
