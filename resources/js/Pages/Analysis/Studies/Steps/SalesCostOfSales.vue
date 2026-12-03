<script setup>
/**
 * Steps/SalesCostOfSales.vue — step 7 (port of V8 fcSalesRes). A results page: nothing is typed here.
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object: sales figures), canEdit (not used); emits go(step)
 *  2. Actions — "Purchase Plan" button inside the no-opening-herd note
 *  3. Content — seven tiles (revenue, cost of sales, mortality loss, gross profit, gross margin, margin per head sold, peak funding need) ·
 *               two charts (revenue vs costs by month, cumulative herd cash) · month table with totals · results by batch ·
 *               the three scenarios side by side (the selected one marked) · notes
 *  4. Filters — none
 *  5. Permissions — read only for everyone
 *  6. Mobile/RTL — tables scroll sideways; months and numbers follow the page language
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import { pfmt } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['go'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const fh = (v) => f(v, Math.abs(v - Math.round(v)) < 0.05 ? 0 : 1)
const m2 = (v) => f(v / 1e6, 2)
const pct = (v) => (v === null || v === undefined ? '—' : f(v, 1) + '%')
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }
const SCEN = { low: ['Low', 'منخفض'], base: ['Base', 'أساسي'], high: ['High', 'مرتفع'] }
const scenName = (s) => L(SCEN[s.key][0], SCEN[s.key][1]) + (s.selected ? ' ' + L('(selected)', '(المحدد)') : '')

const S = computed(() => props.doc.sales.value)
const labels = computed(() => (S.value?.rows || []).map((r) => ymLabel(r.ym)))
const revCost = computed(() => [
    { name: L('Revenue', 'الإيراد'), v: (S.value?.rows || []).map((r) => r.rev / 1e6) },
    { name: L('Cost of sales and mortality loss', 'تكلفة المبيعات وخسارة النفوق'), v: (S.value?.rows || []).map((r) => (r.cogs + r.ml) / 1e6) },
])
// Results by batch: one cattle type at a time
const selType = ref(null)
const batchTypes = computed(() => [...new Set((S.value?.batches || []).map((b) => b.type))])
const curType = computed(() => (batchTypes.value.includes(selType.value) ? selType.value : batchTypes.value[0] ?? null))
const typeBatches = computed(() => (S.value?.batches || []).map((b, k) => ({ b, k })).filter((x) => x.b.type === curType.value))
const typeTotals = computed(() => typeBatches.value.reduce((a, { b }) => ({ head: a.head + (b.head || 0), sold: a.sold + (b.soldHead || 0), rev: a.rev + (b.rev || 0), gp: a.gp + (b.gp || 0) }), { head: 0, sold: 0, rev: 0, gp: 0 }))
const cumCash = computed(() => [{ name: L('Cumulative herd cash', 'النقد التراكمي للقطيع'), v: (S.value?.rows || []).map((r) => r.cum / 1e6) }])
</script>

<template>
    <div data-part="sales-cogs">
        <div v-if="!S" class="mute" data-part="sales-loading">{{ L('Working out the sales…', 'جارٍ حساب المبيعات…') }}</div>
        <template v-else>
            <div class="tiles" data-part="tiles">
                <div class="tile" data-tile="revenue"><span>{{ L('Revenue', 'الإيراد') }}</span><b>{{ m2(S.tiles.revenue) }}</b><span>{{ L('EGP m, head sold in the plan', 'مليون جنيه، رؤوس مباعة في الخطة') }}</span></div>
                <div class="tile" data-tile="cogs"><span>{{ L('Cost of sales', 'تكلفة المبيعات') }}</span><b>{{ m2(S.tiles.cogs) }}</b><span>{{ L('purchase, feed, medicine of head sold', 'شراء وعلف وأدوية الرؤوس المباعة') }}</span></div>
                <div class="tile" data-tile="mloss"><span>{{ L('Mortality loss', 'خسارة النفوق') }}</span><b>{{ m2(S.tiles.mloss) }}</b><span>{{ L('cost of head that die', 'تكلفة الرؤوس النافقة') }}</span></div>
                <div class="tile" :class="S.tiles.gp >= 0 ? 'ok' : 'warn'" data-tile="gp"><span>{{ L('Gross profit', 'مجمل الربح') }}</span><b>{{ m2(S.tiles.gp) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
                <div class="tile" data-tile="gm"><span>{{ L('Gross margin', 'هامش الربح') }}</span><b>{{ S.tiles.gm === null ? L('n/a', 'غير متاح') : pct(S.tiles.gm) }}</b></div>
                <div class="tile" data-tile="mph"><span>{{ L('Margin per head sold', 'الهامش للرأس المباع') }}</span><b>{{ S.tiles.mph === null ? L('n/a', 'غير متاح') : f(S.tiles.mph) }}</b><span>{{ L('EGP', 'جنيه') }}</span></div>
                <div class="tile" :class="S.tiles.peakNeed > 0 ? 'warn' : 'ok'" data-tile="peak"><span>{{ L('Peak funding need of the herd', 'أعلى احتياج تمويلي للقطيع') }}</span><b>{{ m2(S.tiles.peakNeed) }}</b><span>{{ S.tiles.peakYm ? L('lowest point in', 'أدنى نقطة في') + ' ' + ymLabel(S.tiles.peakYm) : L('cash never goes negative', 'النقد لا يصبح سالباً') }}</span></div>
            </div>

            <div class="grid2 mb3" data-part="charts">
                <div class="card"><h4>{{ L('Revenue and costs by month (EGP m)', 'الإيراد والتكاليف بالشهر (مليون جنيه)') }}</h4>
                    <ApChart kind="group" plain :labels="labels" :series="revCost" unit="EGP m" :digits="2" /></div>
                <div class="card"><h4>{{ L('Cumulative herd cash (EGP m)', 'النقد التراكمي للقطيع (مليون جنيه)') }}</h4>
                    <ApChart kind="lines" plain :labels="labels" :series="cumCash" unit="EGP m" :digits="2" /></div>
            </div>

            <div class="card" data-part="month-table">
                <h4>{{ L('Month by month (EGP)', 'شهراً بشهر (جنيه)') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr>
                        <th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Revenue', 'الإيراد') }}</th><th>{{ L('Cost of sales', 'تكلفة المبيعات') }}</th><th>{{ L('Mortality loss', 'خسارة النفوق') }}</th><th>{{ L('Gross profit', 'مجمل الربح') }}</th><th>{{ L('Gross margin', 'هامش الربح') }}</th>
                        <th>{{ L('Purchases and vaccination paid', 'مشتريات وتحصين مدفوعة') }}</th><th>{{ L('Feed purchased (paid)', 'علف مشترى (مدفوع)') }}</th><th>{{ L('Feed eaten (charged to the herd)', 'علف مستهلك (على القطيع)') }}</th><th>{{ L('Medicine', 'أدوية') }}</th>
                        <th>{{ L('Herd inventory at month end', 'مخزون القطيع آخر الشهر') }}</th><th>{{ L('Net herd cash', 'صافي نقد القطيع') }}</th><th>{{ L('Cumulative herd cash', 'النقد التراكمي') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in S.rows" :key="r.ym" :data-month="r.ym">
                            <td class="nowrap">{{ ymLabel(r.ym) }}</td><td>{{ f(r.rev) }}</td><td>{{ f(r.cogs) }}</td><td>{{ f(r.ml) }}</td><td :class="{ neg: r.gp < 0 }">{{ f(r.gp) }}</td><td>{{ pct(r.gm) }}</td>
                            <td>{{ f(r.buy) }}</td><td>{{ f(r.fbuy) }}</td><td>{{ f(r.feed) }}</td><td>{{ f(r.med) }}</td><td>{{ f(r.inv) }}</td><td :class="{ neg: r.net < 0 }">{{ f(r.net) }}</td><td :class="{ neg: r.cum < 0 }">{{ f(r.cum) }}</td>
                        </tr>
                        <tr class="tot" data-part="month-total"><td>{{ L('Total', 'الإجمالي') }}</td><td>{{ f(S.totals.rev) }}</td><td>{{ f(S.totals.cogs) }}</td><td>{{ f(S.totals.ml) }}</td><td>{{ f(S.totals.gp) }}</td><td>{{ pct(S.totals.gm) }}</td><td>{{ f(S.totals.buy) }}</td><td>{{ f(S.totals.fbuy) }}</td><td>{{ f(S.totals.feed) }}</td><td>{{ f(S.totals.med) }}</td><td></td><td>{{ f(S.totals.net) }}</td><td></td></tr>
                    </tbody>
                </table></div>
            </div>

            <div class="card" data-part="batch-table">
                <div class="row" style="align-items:center;gap:12px;flex-wrap:wrap">
                    <h4 class="grow mb0">{{ L('Results by batch (EGP)', 'النتائج حسب الدفعة (جنيه)') }}</h4>
                    <div class="seg" role="tablist" data-part="type-toggle">
                        <button v-for="t in batchTypes" :key="t" type="button" role="tab" class="btn sm" :class="{ 'btn-line': t !== curType }" :aria-selected="t === curType" :data-type="t" @click="selType = t">{{ t }}</button>
                    </div>
                </div>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Bought', 'الشراء') }}</th><th>{{ L('Head', 'العدد') }}</th><th>{{ L('Purchase weight (kg)', 'وزن الشراء (كجم)') }}</th><th>{{ L('Cycle (months)', 'الدورة (أشهر)') }}</th><th>{{ L('Sold in', 'البيع في') }}</th><th>{{ L('Head sold', 'رؤوس مباعة') }}</th><th>{{ L('Sale weight (kg)', 'وزن البيع (كجم)') }}</th><th>{{ L('Cost per head sold', 'التكلفة للرأس المباع') }}</th><th>{{ L('Revenue', 'الإيراد') }}</th><th>{{ L('Gross profit', 'مجمل الربح') }}</th><th>{{ L('Margin per head sold', 'الهامش للرأس المباع') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="x in typeBatches" :key="x.k" :data-batch="x.k" :data-opening="x.b.opening ? 1 : 0">
                            <td class="nowrap">{{ x.b.opening ? L('Opening herd', 'القطيع الافتتاحي') : ymLabel(x.b.fromYm) }}</td><td>{{ fh(x.b.head) }}</td><td>{{ f(x.b.w0) }}</td><td>{{ f(x.b.cycle) }}</td>
                            <td class="nowrap" data-part="sold-in">{{ x.b.soldYm ? ymLabel(x.b.soldYm) : L('After the plan', 'بعد الخطة') }}</td>
                            <td>{{ x.b.soldHead === null ? '—' : fh(x.b.soldHead) }}</td><td>{{ f(x.b.saleW) }}</td><td>{{ f(x.b.costPerHead) }}</td><td>{{ f(x.b.rev) }}</td><td :class="{ neg: x.b.gp < 0 }">{{ f(x.b.gp) }}</td><td :class="{ neg: x.b.mph < 0 }">{{ f(x.b.mph) }}</td>
                        </tr>
                        <tr v-if="typeBatches.length" class="tot" data-part="batch-total"><td>{{ L('Total', 'الإجمالي') }}</td><td>{{ fh(typeTotals.head) }}</td><td></td><td></td><td></td><td>{{ fh(typeTotals.sold) }}</td><td></td><td></td><td>{{ f(typeTotals.rev) }}</td><td :class="{ neg: typeTotals.gp < 0 }">{{ f(typeTotals.gp) }}</td><td></td></tr>
                        <tr v-if="!S.batches.length"><td colspan="11" class="mute">{{ L('No batch in the plan.', 'لا توجد دفعات في الخطة.') }}</td></tr>
                    </tbody>
                </table></div>
            </div>

            <div class="card" data-part="scenario-table">
                <h4>{{ L('The three scenarios side by side (EGP)', 'السيناريوهات الثلاثة جنباً إلى جنب (جنيه)') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Scenario', 'السيناريو') }}</th><th>{{ L('Revenue', 'الإيراد') }}</th><th>{{ L('Cost of sales', 'تكلفة المبيعات') }}</th><th>{{ L('Mortality loss', 'خسارة النفوق') }}</th><th>{{ L('Gross profit', 'مجمل الربح') }}</th><th>{{ L('Gross margin', 'هامش الربح') }}</th><th>{{ L('Head sold', 'رؤوس مباعة') }}</th><th>{{ L('Peak funding need of the herd', 'أعلى احتياج تمويلي') }}</th><th>{{ L('Lowest point in', 'أدنى نقطة في') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="s in S.scenarios" :key="s.key" :data-scenario="s.key" :data-selected="s.selected ? 1 : 0">
                            <td>{{ scenName(s) }}</td><td>{{ f(s.rev) }}</td><td>{{ f(s.cogs) }}</td><td>{{ f(s.ml) }}</td><td :class="{ neg: s.gp < 0 }">{{ f(s.gp) }}</td><td>{{ pct(s.gm) }}</td><td>{{ fh(s.sold) }}</td><td>{{ f(s.peak) }}</td><td class="nowrap">{{ s.peakYm ? ymLabel(s.peakYm) : '' }}</td>
                        </tr>
                    </tbody>
                </table></div>
            </div>

            <div data-part="notes">
                <div v-if="S.notes.noOpen" class="note" data-note="no-open">
                    <b>{{ L('No opening herd has been entered.', 'لم يُدخل قطيع افتتاحي.') }}</b>
                    {{ L('The plan starts with an empty farm, so the first months show purchases and few sales. Enter the head that are on the farm now in the', 'تبدأ الخطة بمزرعة فارغة، فتظهر في الأشهر الأولى مشتريات ومبيعات قليلة. أدخل الرؤوس الموجودة الآن بالمزرعة في') }}
                    <button class="btn btn-line sm" type="button" data-act="go-buy" style="margin-inline:6px" @click="emit('go', 'buy')">{{ L('Purchase Plan', 'خطة الشراء') }}</button>
                </div>
                <div class="note" data-note="how"><b>{{ L('How it is worked out:', 'كيف يُحسب:') }}</b>
                    {{ L('purchase, vaccination, the feed eaten and medicine build up as herd inventory. Feed is bought as stock (step 3) and charged to the herd when it is eaten. A batch moves to cost of sales only when it is sold. The cost of head that die is shown as mortality loss. Herd cash counts only the herd: cattle, vaccination and feed purchases (not feed eaten), medicine and sales. Salaries, overheads, loans and tax come with the Financial Planning steps.',
                        'تتراكم تكلفة الشراء والتحصين والعلف المستهلك والأدوية كمخزون للقطيع. يُشترى العلف كمخزون (الخطوة 3) ويُحمَّل على القطيع عند استهلاكه. تنتقل الدفعة إلى تكلفة المبيعات عند بيعها فقط. تكلفة الرؤوس النافقة تظهر كخسارة نفوق. نقد القطيع يشمل القطيع فقط: الماشية والتحصين ومشتريات العلف (لا العلف المستهلك) والأدوية والمبيعات. الرواتب والمصروفات والقروض والضرائب تأتي مع خطوات التخطيط المالي.') }}</div>
            </div>
        </template>
    </div>
</template>
