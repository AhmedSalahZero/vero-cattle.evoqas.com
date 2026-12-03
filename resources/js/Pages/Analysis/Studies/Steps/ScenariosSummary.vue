<script setup>
/**
 * Steps/ScenariosSummary.vue — step 13: Scenarios & Summary (port of V8 finSum)
 * Component Plan
 *  1. Props   — doc (the useFinDoc object: `sum` figures from the server, meta.months), canEdit (not used: nothing is typed here)
 *  2. Actions — none on this page; the scenario is chosen in the bar at the top of the study and the changes behind Low / Base / High are set in step 1
 *  3. Content — ten tiles · three charts (revenue / EBITDA / net income by month, cash and funding need by month, what moves net income most) ·
 *               the three scenarios side by side · the sensitivity table · a note on how to read it
 *  4. Filters — none
 *  5. Permissions — read-only for everyone
 *  6. Mobile/RTL — tables scroll sideways; the selected scenario is marked in words, not only by colour; numbers stay left-to-right
 * Nothing is calculated in the browser: every figure, percentage and the break-even price comes from the server, which runs the whole plan again for each scenario and driver.
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import { pfmt } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const m2 = (v) => f((v || 0) / 1e6, 2)
const ymLabel = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const S = computed(() => props.doc.sum.value)
const T = computed(() => S.value?.tiles || {})
const labels = computed(() => (S.value?.months || []).map(ymLabel))
const SCEN = { low: ['Low', 'منخفض'], base: ['Base', 'أساسي'], high: ['High', 'مرتفع'] }
const scName = (k) => L(SCEN[k][0], SCEN[k][1]) + (k === S.value?.scen ? L(' (selected)', ' (المحدد)') : '')
const ROW = {
    rev: ['Revenue', 'الإيرادات'], gp: ['Gross profit', 'مجمل الربح'], ebitda: ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'], ni: ['Net income', 'صافي الدخل'],
    closeCash: ['Closing cash', 'النقد الختامي'], minCash: ['Lowest cash', 'أدنى نقد'], peakNeed: ['Peak funding need', 'ذروة الحاجة للتمويل'], sold: ['Head sold', 'الرؤوس المباعة'],
}
const DRV = { sell: ['Sale price per kg', 'سعر البيع للكيلو'], buy: ['Purchase price per kg', 'سعر الشراء للكيلو'], feed: ['Feed cost', 'تكلفة العلف'], adg: ['Daily gain', 'الزيادة اليومية'], mort: ['Mortality (1 point)', 'النفوق (نقطة واحدة)'] }
const drvName = (id) => L(DRV[id][0], DRV[id][1])
const be = computed(() => T.value.breakEven)

const revSeries = computed(() => S.value ? [
    { name: L('Revenue', 'الإيرادات'), v: S.value.charts.rev.map((v) => v / 1e6) }, { name: 'EBITDA', v: S.value.charts.ebitda.map((v) => v / 1e6) }, { name: L('Net income', 'صافي الدخل'), v: S.value.charts.ni.map((v) => v / 1e6) }] : [])
const cashSeries = computed(() => S.value ? [{ name: L('Cash', 'النقد'), v: S.value.charts.cash.map((v) => v / 1e6) }, { name: L('Funding need', 'الحاجة للتمويل'), v: S.value.charts.need.map((v) => v / 1e6) }] : [])
const drvLabels = computed(() => (S.value?.drivers || []).map((d) => drvName(d.id)))
const drvSeries = computed(() => S.value ? [{ name: L('Up', 'ارتفاع'), v: S.value.drivers.map((d) => d.up / 1e6) }, { name: L('Down', 'انخفاض'), v: S.value.drivers.map((d) => d.dn / 1e6) }] : [])
const cellFmt = (id, v) => (id === 'sold' ? f(v, 0) : f(v))
</script>

<template>
    <div v-if="S" data-part="summary">
        <div class="tiles" data-part="sum-tiles">
            <div class="tile" data-tile="bought"><span>{{ L('Head bought', 'الرؤوس المشتراة') }}</span><b>{{ f(T.bought) }}</b><span>{{ L('in the plan', 'في الخطة') }}</span></div>
            <div class="tile" data-tile="sold"><span>{{ L('Head sold', 'الرؤوس المباعة') }}</span><b>{{ f(T.sold) }}</b><span>{{ L('in the plan', 'في الخطة') }}</span></div>
            <div class="tile" data-tile="rev"><span>{{ L('Revenue', 'الإيرادات') }}</span><b>{{ m2(T.rev) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
            <div class="tile" data-tile="margin"><span>{{ L('Margin per head sold', 'هامش الرأس المباع') }}</span><b>{{ T.marginPerHead === null ? L('n/a', 'غير متاح') : f(T.marginPerHead) }}</b><span>{{ L('EGP, gross profit', 'جنيه، مجمل الربح') }}</span></div>
            <div class="tile" data-tile="ebitda"><span>EBITDA</span><b>{{ m2(T.ebitda) }}</b><span>{{ T.ebitdaPct === null ? '' : f(T.ebitdaPct) + '% ' + L('of revenue', 'من الإيرادات') }}</span></div>
            <div class="tile" :class="T.ni >= 0 ? 'ok' : 'warn'" data-tile="ni"><span>{{ L('Net income', 'صافي الدخل') }}</span><b>{{ m2(T.ni) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
            <div class="tile" :class="T.minCash < 0 ? 'warn' : ''" data-tile="mincash"><span>{{ L('Lowest cash', 'أدنى نقد') }}</span><b>{{ m2(T.minCash) }}</b><span>{{ L('in ', 'في ') }}{{ ymLabel(S.months[T.minIdx]) }}</span></div>
            <div class="tile" data-tile="return"><span>{{ L('Return per cycle', 'العائد لكل دورة') }}</span><b>{{ T.returnPct === null ? L('n/a', 'غير متاح') : f(T.returnPct, 1) + '%' }}</b><span>{{ L('gross profit on the cost of head sold', 'مجمل الربح على تكلفة الرؤوس المباعة') }}</span></div>
            <div class="tile" data-tile="herd"><span>{{ L('Herd against capacity', 'القطيع مقابل الطاقة') }}</span><b>{{ T.herdPct === null ? f(T.peakHerd) : f(T.herdPct) + '%' }}</b>
                <span>{{ T.herdPct === null ? L('peak head on the farm', 'ذروة الرؤوس في المزرعة') : L('peak ', 'الذروة ') + f(T.peakHerd) + L(' of ', ' من ') + f(T.capacity) + L(' head', ' رأس') }}</span></div>
            <div class="tile" :class="be ? (be.factor <= 0.9 ? 'ok' : 'warn') : ''" data-tile="breakeven"><span>{{ L('Break-even sale price per kg', 'سعر التعادل للكيلو') }}</span><b>{{ be ? f(be.price, 2) : L('n/a', 'غير متاح') }}</b>
                <span v-if="!be">{{ L('not reached in the range tested', 'لم يتحقق ضمن النطاق المختبر') }}</span>
                <span v-else-if="be.fallPct !== null">{{ L('prices can fall ', 'يمكن أن تنخفض الأسعار ') }}{{ f(be.fallPct) }}{{ L('% before the plan makes a loss', '٪ قبل أن تخسر الخطة') }}</span>
                <span v-else>{{ L('prices must rise ', 'يجب أن ترتفع الأسعار ') }}{{ f(be.risePct) }}{{ L('% for the plan to break even', '٪ لتصل الخطة إلى التعادل') }}</span></div>
        </div>
        <div class="note small" data-part="sum-note"><b>{{ L('How to read this:', 'كيف تقرأ هذا:') }}</b> {{ L('the sensitivity changes one driver at a time on the selected scenario and shows the effect on net income over the whole plan. The break-even sale price is the average price per kg at which net income over the plan is zero, found by moving every sale price by the same percentage. Peak funding need is the most money, beyond the cash you have, that the plan needs at any month to keep the minimum cash: it includes what the funding facility has lent.', 'تغيّر الحساسية محركاً واحداً في كل مرة على السيناريو المحدد وتبيّن أثره على صافي الدخل في الخطة كلها. سعر التعادل هو متوسط سعر الكيلو الذي يكون عنده صافي الدخل صفراً، ويُحسب بتحريك كل أسعار البيع بالنسبة نفسها. ذروة الحاجة للتمويل هي أكبر مبلغ تحتاجه الخطة فوق ما لديك من نقد في أي شهر للحفاظ على الحد الأدنى للنقد، وتشمل ما أقرضه تسهيل التمويل.') }}</div>

        <div class="chartgrid" data-part="charts">
            <div class="card" data-part="chart-rev"><h4>{{ L('Revenue, EBITDA and net income by month (EGP m)', 'الإيرادات والأرباح قبل الفوائد وصافي الدخل بالشهر (مليون جنيه)') }}</h4><ApChart kind="group" plain :labels="labels" :series="revSeries" unit="EGP m" :digits="2" /></div>
            <div class="card" data-part="chart-cash"><h4>{{ L('Cash and funding need by month (EGP m)', 'النقد والحاجة للتمويل بالشهر (مليون جنيه)') }}</h4><ApChart kind="lines" plain :labels="labels" :series="cashSeries" unit="EGP m" :digits="2" /></div>
            <div class="card" data-part="chart-drivers"><h4>{{ L('What moves net income most (change for +10% / −10%, EGP m)', 'ما الذي يحرك صافي الدخل أكثر (التغير عند +10٪ / −10٪، مليون جنيه)') }}</h4><ApChart kind="group" plain :labels="drvLabels" :series="drvSeries" unit="EGP m" :digits="2" /></div>
        </div>

        <div class="card" data-part="scenario-table">
            <h4>{{ L('The three scenarios side by side (EGP)', 'السيناريوهات الثلاثة جنباً إلى جنب (جنيه)') }}</h4>
            <div class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr><th></th><th v-for="k in ['low', 'base', 'high']" :key="k" class="num" :data-col="k" :class="{ sel: k === S.scen }">{{ scName(k) }}</th></tr></thead>
                <tbody><tr v-for="r in S.scenarios" :key="r.id" :data-row="r.id">
                    <td>{{ L(ROW[r.id][0], ROW[r.id][1]) }}</td>
                    <td v-for="k in ['low', 'base', 'high']" :key="k" class="num" :class="{ neg: r[k] < 0 }" :data-k="k">{{ cellFmt(r.id, r[k]) }}</td>
                </tr></tbody>
            </table></div>
        </div>
        <div class="card" data-part="sens-table">
            <h4>{{ L('Sensitivity: change in net income, whole plan (EGP)', 'الحساسية: التغير في صافي الدخل، الخطة كلها (جنيه)') }}</h4>
            <div class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr><th>{{ L('Driver', 'المحرك') }}</th><th class="num">{{ L('If it goes up 10% (mortality: +1 point)', 'إذا ارتفع 10٪ (النفوق: +1 نقطة)') }}</th><th class="num">{{ L('If it goes down 10% (mortality: −1 point)', 'إذا انخفض 10٪ (النفوق: −1 نقطة)') }}</th></tr></thead>
                <tbody><tr v-for="d in S.drivers" :key="d.id" :data-row="d.id">
                    <td>{{ drvName(d.id) }}</td><td class="num" :class="{ neg: d.up < 0 }" data-k="up">{{ f(d.up) }}</td><td class="num" :class="{ neg: d.dn < 0 }" data-k="dn">{{ f(d.dn) }}</td>
                </tr></tbody>
            </table></div>
        </div>
    </div>
    <div v-else class="mute" data-part="sum-loading">{{ L('Running the three scenarios…', 'جارٍ تشغيل السيناريوهات الثلاثة…') }}</div>
</template>
