<script setup>
/**
 * Steps/HerdFlow.vue — step 5 (port of V8 fcFlowRes). A results page: nothing is typed here.
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object: flow figures), canEdit (not used: the page has no input); emits go(step)
 *  2. Actions — "Purchase Plan" button inside the no-opening-herd note
 *  3. Content — six tiles (head bought, sold, died, peak, average, months above capacity when a capacity is set) ·
 *               two charts (head bought/sold/died by month, head on the farm vs pen capacity) ·
 *               month table with totals · table by cattle type · notes
 *  4. Filters — none
 *  5. Permissions — read only for everyone
 *  6. Mobile/RTL — tables scroll sideways; months and numbers follow the page language
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import { pfmt } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['go'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
// head are shown whole when they are whole, else with one decimal (as V8)
const fh = (v) => f(v, Math.abs(v - Math.round(v)) < 0.05 ? 0 : 1)
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const F = computed(() => props.doc.flow.value)
const labels = computed(() => (F.value?.rows || []).map((r) => ymLabel(r.ym)))
const moves = computed(() => [
    { name: L('Bought', 'مشتراة'), v: (F.value?.rows || []).map((r) => r.bought) },
    { name: L('Sold', 'مباعة'), v: (F.value?.rows || []).map((r) => r.sold) },
    { name: L('Died', 'نافقة'), v: (F.value?.rows || []).map((r) => r.died) },
])
const onFarm = computed(() => [{ name: L('On the farm', 'على المزرعة'), v: (F.value?.rows || []).map((r) => r.close) }]
    .concat(F.value?.capacity > 0 ? [{ name: L('Pen capacity', 'سعة الحظائر'), v: (F.value?.rows || []).map(() => F.value.capacity) }] : []))
</script>

<template>
    <div data-part="herd-flow">
        <div v-if="!F" class="mute" data-part="flow-loading">{{ L('Working out the herd flow…', 'جارٍ حساب حركة القطيع…') }}</div>
        <template v-else>
            <div class="tiles" data-part="tiles">
                <div class="tile" data-tile="bought"><span>{{ L('Head bought', 'رؤوس مشتراة') }}</span><b>{{ fh(F.tiles.bought) }}</b><span>{{ L('in the plan', 'في الخطة') }}</span></div>
                <div class="tile" data-tile="sold"><span>{{ L('Head sold', 'رؤوس مباعة') }}</span><b>{{ fh(F.tiles.sold) }}</b><span>{{ L('in the plan', 'في الخطة') }}</span></div>
                <div class="tile" data-tile="died"><span>{{ L('Head died', 'رؤوس نافقة') }}</span><b>{{ fh(F.tiles.died) }}</b><span>{{ f(F.tiles.diedPct, 1) }}% {{ L('of head handled', 'من الرؤوس') }}</span></div>
                <div class="tile" data-tile="peak"><span>{{ L('Peak on the farm', 'أعلى عدد بالمزرعة') }}</span><b>{{ f(F.tiles.peak) }}</b><span>{{ F.tiles.peakYm ? ymLabel(F.tiles.peakYm) : '' }}</span></div>
                <div class="tile" data-tile="avg"><span>{{ L('Average on the farm', 'متوسط العدد بالمزرعة') }}</span><b>{{ f(F.tiles.avg) }}</b><span>{{ L('month-end head', 'رؤوس نهاية الشهر') }}</span></div>
                <div v-if="F.capacity > 0" class="tile" :class="F.tiles.over ? 'warn' : 'ok'" data-tile="over"><span>{{ L('Months above capacity', 'أشهر فوق السعة') }}</span><b>{{ f(F.tiles.over) }}</b><span>{{ L('capacity', 'السعة') }} {{ f(F.capacity) }} {{ L('head', 'رأس') }}</span></div>
            </div>

            <div class="grid2 mb3" data-part="charts">
                <div class="card"><h4>{{ L('Head bought, sold and died by month', 'الرؤوس المشتراة والمباعة والنافقة بالشهر') }}</h4>
                    <ApChart kind="group" plain :labels="labels" :series="moves" :unit="L('head', 'رأس')" :digits="0" /></div>
                <div class="card"><h4>{{ L('Head on the farm at month end', 'الرؤوس بالمزرعة آخر الشهر') }}</h4>
                    <ApChart kind="lines" plain :labels="labels" :series="onFarm" :unit="L('head', 'رأس')" :digits="0" /></div>
            </div>

            <div class="card" data-part="month-table">
                <h4>{{ L('Month by month', 'شهراً بشهر') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Opening head', 'رؤوس أول') }}</th><th>{{ L('Bought', 'مشتراة') }}</th><th>{{ L('Died', 'نافقة') }}</th><th>{{ L('Sold', 'مباعة') }}</th><th>{{ L('Closing head', 'رؤوس آخر') }}</th><th v-if="F.capacity > 0">{{ L('Pen use', 'استخدام الحظائر') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in F.rows" :key="r.ym" :data-month="r.ym">
                            <td class="nowrap">{{ ymLabel(r.ym) }}</td><td>{{ fh(r.open) }}</td><td>{{ fh(r.bought) }}</td><td>{{ fh(r.died) }}</td><td>{{ fh(r.sold) }}</td><td>{{ fh(r.close) }}</td>
                            <td v-if="F.capacity > 0" :class="{ neg: r.use > 100 }" data-part="use">{{ f(r.use, 0) }}%</td>
                        </tr>
                        <tr class="tot"><td>{{ L('Total', 'الإجمالي') }}</td><td></td><td>{{ fh(F.totals.bought) }}</td><td>{{ fh(F.totals.died) }}</td><td>{{ fh(F.totals.sold) }}</td><td></td><td v-if="F.capacity > 0"></td></tr>
                    </tbody>
                </table></div>
            </div>

            <div class="card" data-part="by-type">
                <h4>{{ L('By cattle type', 'حسب نوع الماشية') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Cattle type', 'نوع الماشية') }}</th><th>{{ L('Cycle (months)', 'الدورة (أشهر)') }}</th><th>{{ L('Head bought', 'رؤوس مشتراة') }}</th><th>{{ L('Head sold in the plan', 'رؤوس مباعة في الخطة') }}</th><th>{{ L('Average sale weight (kg)', 'متوسط وزن البيع (كجم)') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in F.byType" :key="r.name" :data-type="r.name"><td>{{ r.name }}</td><td>{{ f(r.cycle) }}</td><td>{{ fh(r.bought) }}</td><td>{{ fh(r.sold) }}</td><td>{{ r.saleW === null ? '—' : f(r.saleW) }}</td></tr>
                        <tr v-if="!F.byType.length"><td colspan="5" class="mute">{{ L('Nothing is bought or sold in the plan.', 'لا مشتريات ولا مبيعات في الخطة.') }}</td></tr>
                    </tbody>
                </table></div>
            </div>

            <div data-part="notes">
                <div v-if="F.notes.noOpen" class="note" data-note="no-open">
                    <b>{{ L('No opening herd has been entered.', 'لم يُدخل قطيع افتتاحي.') }}</b>
                    {{ L('The plan starts with an empty farm, so the first months show purchases and few sales. Enter the head that are on the farm now in the', 'تبدأ الخطة بمزرعة فارغة، فتظهر في الأشهر الأولى مشتريات ومبيعات قليلة. أدخل الرؤوس الموجودة الآن بالمزرعة في') }}
                    <button class="btn btn-line sm" type="button" data-act="go-buy" style="margin-inline:6px" @click="emit('go', 'buy')">{{ L('Purchase Plan', 'خطة الشراء') }}</button>
                </div>
                <div class="note" data-note="how">{{ L('Head are bought at the start of a month, fed for the whole cycle and sold at the start of the month after the cycle ends, so a 6-month batch bought in January is sold in July. When the deaths happen is set for each cattle type in step 4 (the default is the last month of the cycle). Fractions of a head are kept, so 20 head at 2% mortality sell 19.6 head.',
                    'تُشترى الرؤوس في أول الشهر وتُغذّى طوال الدورة وتُباع في أول الشهر التالي لانتهاء الدورة، فدفعة مدتها 6 أشهر تُشترى في يناير تُباع في يوليو. توقيت النفوق يُحدد لكل نوع في الخطوة 4 (الافتراضي الشهر الأخير من الدورة). تُحفظ كسور الرؤوس، فـ20 رأساً بنفوق 2% تبيع 19.6 رأساً.') }}</div>
                <div v-if="F.notes.over" class="note bad" data-note="over"><b>{{ L(`The herd goes above the pen capacity in ${F.notes.over} month(s).`, `يتجاوز القطيع سعة الحظائر في ${F.notes.over} شهر(أشهر).`) }}</b> {{ L('Reduce purchases or raise the capacity in step 1.', 'قلّل المشتريات أو ارفع السعة في الخطوة 1.') }}</div>
            </div>
        </template>
    </div>
</template>
