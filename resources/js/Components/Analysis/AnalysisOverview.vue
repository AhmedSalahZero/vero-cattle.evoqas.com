<script setup>
/**
 * AnalysisOverview.vue — the Overview of Analysis & Planning (Stage 2b, Methodology #57)
 * ─────────────────────────────────────────────────────────────────
 * Component Plan
 *  1. Props     — none. It asks the server (ap.overview.data) and shows the answer.
 *  2. Actions   — pick a preset period (last 12 months / year to date / last year / all data) ·
 *                 type start and end dates · pick the comparison (same dates a year earlier /
 *                 the period just before / custom dates) · print · open the Data tab
 *  3. Content   — period bar · 8 tiles with change vs the earlier period · 4 charts ·
 *                 "What deserves attention" list
 *  4. Filters   — the period bar (the server does all the arithmetic)
 *  5. Permissions — none here; the endpoint checks "view analysis"
 *  6. Mobile/RTL — tiles and charts wrap; dates are LTR text; numbers locale-formatted
 */
import { computed, onMounted, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import ApChart from '@/Components/Analysis/ApChart.vue'
import { useLocale } from '@/Composables/useLocale'

const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const loc = computed(() => (isRtl.value ? 'ar-EG' : 'en-US'))
const fmt = (v, d = 0) => (v == null ? 'n/a' : Number(v).toLocaleString(loc.value, { minimumFractionDigits: d, maximumFractionDigits: d }))
const fmtM = (v) => (v == null ? 'n/a' : Math.abs(v) < 1e6 ? fmt(v) : fmt(v / 1e6, 2) + (isRtl.value ? ' مليون' : ' m'))
const sgn = (v, d = 1) => (v == null ? '' : (v > 0 ? '+' : '') + fmt(v, d))

const data = ref(null)
const loading = ref(true)
const error = ref('')

async function load(params = {}) {
    loading.value = true
    error.value = ''
    try {
        const res = await axios.get(route('ap.overview.data'), { params })
        data.value = res.data
    } catch (e) {
        const errs = e?.response?.data?.errors
        error.value = (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message
            || L('The overview could not be loaded. Please try again.', 'تعذر تحميل النظرة العامة. حاول مرة أخرى.')
    } finally {
        loading.value = false
    }
}
onMounted(() => load())

const period = computed(() => data.value?.period ?? null)

// ── period bar ──────────────────────────────────────────────────
const PRESETS = [['l12', 'Last 12 months', 'آخر 12 شهراً'], ['ytd', 'Year to date', 'منذ بداية السنة'], ['ly', 'Last year', 'السنة الماضية'], ['all', 'All data', 'كل البيانات']]
const CMPS = [['ly', 'Same dates, one year earlier', 'نفس التواريخ قبل سنة'], ['prev', 'The period just before', 'الفترة السابقة مباشرة']]

const pickPreset = (k) => load({ preset: k, cmp_mode: period.value?.cmp_mode === 'custom' ? 'ly' : period.value?.cmp_mode })
const pickCmp = (k) => load({ from: period.value.from, to: period.value.to, cmp_mode: k })
const setDate = (key, value) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return
    const p = period.value
    if (key === 'from' || key === 'to') {
        load({ from: key === 'from' ? value : p.from, to: key === 'to' ? value : p.to, cmp_mode: p.cmp_mode === 'custom' ? 'ly' : p.cmp_mode })
    } else {
        load({ from: p.from, to: p.to, cmp_mode: 'custom', cmp_from: key === 'cmp_from' ? value : p.cmp_from, cmp_to: key === 'cmp_to' ? value : p.cmp_to })
    }
}
const onDate = (key, e) => setDate(key, e.target.value)

const range = (a, b) => `${a} → ${b}`

// ── tiles ───────────────────────────────────────────────────────
const T = computed(() => data.value?.tiles ?? null)
const chip = (t) => (t && t.change != null ? { good: t.change >= 0, text: sgn(t.change, 1) + '%' } : null)
const tiles = computed(() => {
    const t = T.value
    if (!t) return []
    const top = t.top_customer
    return [
        { id: 'sales', l: L('Sales', 'المبيعات'), v: fmtM(t.sales.value), chip: chip(t.sales) },
        { id: 'head', l: L('Head sold', 'رؤوس مباعة'), v: fmt(t.head.value), chip: chip(t.head) },
        { id: 'avgw', l: L('Average sale weight', 'متوسط وزن البيع'), v: fmt(t.avgw.value, 0) + ' kg', chip: chip(t.avgw) },
        { id: 'price', l: L('Sale price per kg', 'سعر البيع للكيلو'), v: fmt(t.price.value, 2), sub: 'EGP', chip: chip(t.price) },
        { id: 'mph', l: L('Margin per head', 'الهامش للرأس'), v: fmt(t.mph.value, 0), sub: 'EGP', chip: chip(t.mph) },
        { id: 'gm', l: L('Gross margin', 'هامش الربح الإجمالي'), v: t.gm.value == null ? 'n/a' : fmt(t.gm.value, 1) + '%', points: t.gm.points },
        { id: 'adg', l: L('Daily gain', 'الزيادة اليومية'), v: fmt(t.adg.value, 2) + ' kg', sub: L('per day', 'يومياً'), chip: chip(t.adg) },
        { id: 'top', l: L('Largest customer', 'أكبر عميل'), v: top.share == null ? 'n/a' : fmt(top.share, 0) + '%', sub: top.name, warn: top.share != null && top.share >= 40 },
    ]
})

// ── charts ──────────────────────────────────────────────────────
const C = computed(() => data.value?.charts ?? null)
const stackSeries = computed(() => (C.value?.stack ?? []).map((s) => ({ ...s, name: s.other ? L('Other types', 'أنواع أخرى') : s.name })))
const priceSeries = computed(() => C.value ? [
    { name: L('Sale price per kg', 'سعر البيع للكيلو'), v: C.value.price.sale, color: 'var(--c1)' },
    { name: L('Purchase price per kg (of head sold)', 'سعر الشراء للكيلو (للرؤوس المباعة)'), v: C.value.price.purchase, color: 'var(--c2)' },
] : [])
const custItems = computed(() => (C.value?.customers ?? []).map((c) => ({ name: c.other ? L('Other', 'أخرى') : c.name, value: c.value, other: c.other })))
const typeLabels = computed(() => (C.value?.types ?? []).map((t) => t.name))
const typeSeries = computed(() => [{ name: L('Margin per head', 'الهامش للرأس'), v: (C.value?.types ?? []).map((t) => t.value) }])

// ── attention list (text in both languages; the server sends codes and numbers) ──
const rangeLab = (p) => range(p.cmp_from, p.cmp_to)
function words(i) {
    const p = i.p, cmp = period.value ? rangeLab(period.value) : ''
    switch (i.code) {
        case 'customer_concentrated': return [
            L(`One customer is ${fmt(p.share)}% of sales`, `عميل واحد يمثل ${fmt(p.share)}% من المبيعات`),
            L(`${p.name} buys ${fmt(p.share)}% of sales. Losing this customer would hurt.`, `${p.name} يشتري ${fmt(p.share)}% من المبيعات. فقدان هذا العميل سيؤثر كثيراً.`)]
        case 'customer_spread': return [
            L('Sales are spread across customers', 'المبيعات موزعة على العملاء'),
            L(`The largest customer, ${p.name}, is ${fmt(p.share)}% of sales and the top 3 are ${fmt(p.top3)}%.`, `أكبر عميل ${p.name} يمثل ${fmt(p.share)}% وأكبر 3 عملاء ${fmt(p.top3)}%.`)]
        case 'gm_fell': return [
            L(`Gross margin fell ${fmt(p.points, 1)} points`, `هامش الربح الإجمالي انخفض ${fmt(p.points, 1)} نقطة`),
            L(`It is ${fmt(p.now, 1)}% against ${fmt(p.before, 1)}% in ${cmp}.`, `أصبح ${fmt(p.now, 1)}% مقابل ${fmt(p.before, 1)}% في ${cmp}.`)]
        case 'gm_up': return [
            L(`Gross margin is up ${fmt(p.points, 1)} points`, `هامش الربح الإجمالي ارتفع ${fmt(p.points, 1)} نقطة`),
            L(`It is ${fmt(p.now, 1)}% against ${fmt(p.before, 1)}% in ${cmp}.`, `أصبح ${fmt(p.now, 1)}% مقابل ${fmt(p.before, 1)}% في ${cmp}.`)]
        case 'gm_stable': return [
            L('Gross margin is stable', 'هامش الربح الإجمالي مستقر'),
            L(`It is ${fmt(p.now, 1)}% against ${fmt(p.before, 1)}% in ${cmp}.`, `أصبح ${fmt(p.now, 1)}% مقابل ${fmt(p.before, 1)}% في ${cmp}.`)]
        case 'adg_dropped': return [
            L(`Daily gain dropped ${fmt(p.pct)}%`, `الزيادة اليومية انخفضت ${fmt(p.pct)}%`),
            L(`Head gained ${fmt(p.now, 2)} kg per day against ${fmt(p.before, 2)} before. Slower growth means more feed days per kg sold.`, `اكتسب الرأس ${fmt(p.now, 2)} كجم يومياً مقابل ${fmt(p.before, 2)} سابقاً. النمو الأبطأ يعني أياماً أكثر من العلف لكل كيلو.`)]
        case 'adg_steady': return [
            L('Daily gain is steady', 'الزيادة اليومية مستقرة'),
            L(`Head gained ${fmt(p.now, 2)} kg per day against ${fmt(p.before, 2)} before.`, `اكتسب الرأس ${fmt(p.now, 2)} كجم يومياً مقابل ${fmt(p.before, 2)} سابقاً.`)]
        case 'customers_lost': return [
            L(`${fmt(p.count)} ${p.count === 1 ? 'customer' : 'customers'} did not buy this period`, `${fmt(p.count)} عميل لم يشتروا في هذه الفترة`),
            L(`They bought ${fmtM(p.sales)} EGP (${fmt(p.pct)}% of sales) in ${rangeLab({ cmp_from: p.cmp_from, cmp_to: p.cmp_to })}.`, `اشتروا بقيمة ${fmtM(p.sales)} جنيه (${fmt(p.pct)}% من المبيعات) في ${rangeLab({ cmp_from: p.cmp_from, cmp_to: p.cmp_to })}.`)]
        case 'types_losing': {
            const list = p.types.map((x) => `${x.name} (${fmt(x.mph)} EGP)`).join(', ')
            return [L(`${fmt(p.count)} cattle ${p.count === 1 ? 'type loses' : 'types lose'} money per head`, `${fmt(p.count)} من أنواع الماشية تخسر في الرأس`), list]
        }
        case 'best_duration': return [
            L(`Best feeding duration: ${p.name}`, `أفضل مدة تسمين: ${p.name}`),
            L(`It earns ${fmt(p.mph)} EGP margin per head (${fmt(p.head)} head).`, `تحقق هامشاً ${fmt(p.mph)} جنيه للرأس (${fmt(p.head)} رأس).`)]
        case 'checks_bad': return [
            L(`${fmt(p.count)} data ${p.count === 1 ? 'check needs' : 'checks need'} a look`, `${fmt(p.count)} من فحوص البيانات تحتاج مراجعة`),
            L('Some rows in the sales file look wrong (for example daily gain above 3.5 kg or a missing price). Numbers on this page include them.', 'بعض صفوف ملف المبيعات تبدو خاطئة (مثل زيادة يومية فوق 3.5 كجم أو سعر مفقود). أرقام هذه الصفحة تشملها.')]
        default: return [i.code, '']
    }
}
const insights = computed(() => (data.value?.insights ?? []).map((i) => ({ ...i, text: words(i) })))

const noData = computed(() => data.value && !period.value.as_of)
const print = () => window.print()
</script>

<template>
    <section class="apov" data-section="overview">
        <div class="pagehead">
            <div>
                <h2>{{ L('Overview', 'نظرة عامة') }}</h2>
                <p v-if="period" class="lead mb0">{{ range(period.from, period.to) }} · EGP</p>
            </div>
            <div class="actions">
                <button class="btn btn-line" type="button" data-act="print" @click="print">{{ L('Print', 'طباعة') }}</button>
            </div>
        </div>

        <div v-if="error" class="note bad" role="alert" data-part="error">{{ error }}</div>

        <div v-if="loading && !data" class="empty" data-part="loading"><p class="mute">{{ L('Loading…', 'جارٍ التحميل…') }}</p></div>

        <!-- nothing loaded at all -->
        <div v-else-if="noData" class="empty" data-part="nodata">
            <b>{{ L('No sales data is loaded yet.', 'لا توجد بيانات مبيعات بعد.') }}</b>
            <p class="mute">{{ L('Open the Data tab and upload your sales file.', 'افتح تبويب البيانات وارفع ملف المبيعات.') }}</p>
            <Link :href="route('ap.data.index')" class="btn">{{ L('Open Data', 'فتح البيانات') }}</Link>
        </div>

        <template v-else-if="data">
            <!-- period bar -->
            <div class="pbar" data-part="pbar">
                <div class="prow">
                    <span class="plab"><i class="pdot" style="background:var(--k1)"></i>{{ L('Period analysed', 'الفترة المحللة') }}</span>
                    <input type="date" class="inp" data-date="from" :value="period.from" :aria-label="L('Start of the period analysed', 'بداية الفترة')" @change="onDate('from', $event)" />
                    <span class="mute">{{ L('to', 'إلى') }}</span>
                    <input type="date" class="inp" data-date="to" :value="period.to" :aria-label="L('End of the period analysed', 'نهاية الفترة')" @change="onDate('to', $event)" />
                    <div class="seg">
                        <button v-for="p in PRESETS" :key="p[0]" type="button" class="btn" :class="{ 'btn-line': period.preset !== p[0] }" :data-preset="p[0]" @click="pickPreset(p[0])">{{ L(p[1], p[2]) }}</button>
                    </div>
                    <span class="grow"></span>
                    <span class="mute small" data-part="covers">{{ L('Sales data covers', 'بيانات المبيعات تغطي') }} {{ range(period.data_from, period.as_of) }}</span>
                </div>
                <div class="prow">
                    <span class="plab"><i class="pdot" style="background:var(--k6)"></i>{{ L('Compared with', 'مقارنة مع') }}</span>
                    <input type="date" class="inp" data-date="cmp_from" :value="period.cmp_from" :aria-label="L('Start of the comparison period', 'بداية فترة المقارنة')" @change="onDate('cmp_from', $event)" />
                    <span class="mute">{{ L('to', 'إلى') }}</span>
                    <input type="date" class="inp" data-date="cmp_to" :value="period.cmp_to" :aria-label="L('End of the comparison period', 'نهاية فترة المقارنة')" @change="onDate('cmp_to', $event)" />
                    <div class="seg">
                        <button v-for="m in CMPS" :key="m[0]" type="button" class="btn" :class="{ 'btn-line': period.cmp_mode !== m[0] }" :data-cmpmode="m[0]" @click="pickCmp(m[0])">{{ L(m[1], m[2]) }}</button>
                    </div>
                </div>
                <div class="pnote">{{ L('This page compares', 'تقارن هذه الصفحة') }} <b>{{ range(period.from, period.to) }}</b> {{ L('with', 'مع') }} <b>{{ range(period.cmp_from, period.cmp_to) }}</b>.</div>
            </div>

            <div v-if="!data.has_sales" class="note" data-part="nosales">
                <b>{{ L('No sales in this period.', 'لا توجد مبيعات في هذه الفترة.') }}</b>
                {{ L('Pick another period above. The sales file covers', 'اختر فترة أخرى أعلاه. يغطي ملف المبيعات') }} {{ range(period.data_from, period.as_of) }}.
            </div>

            <template v-else>
                <div class="tiles" data-part="tiles">
                    <div v-for="t in tiles" :key="t.id" class="tile" :class="{ warn: t.warn }" :data-tile="t.id">
                        <span>{{ t.l }}</span>
                        <b>{{ t.v }}</b>
                        <span>
                            <template v-if="t.sub">{{ t.sub }}<template v-if="t.chip"> · </template></template>
                            <template v-if="t.chip"><span :class="t.chip.good ? 'pos' : 'neg'" data-chip>{{ t.chip.text }}</span> {{ L('vs earlier period', 'مقابل الفترة السابقة') }}</template>
                            <template v-if="t.points != null"><span :class="t.points >= 0 ? 'pos' : 'neg'" data-chip>{{ sgn(t.points, 1) }}</span> {{ L('points vs earlier period', 'نقطة مقابل الفترة السابقة') }}</template>
                        </span>
                    </div>
                </div>

                <div class="dgrid two" data-part="charts">
                    <div class="card"><h3>{{ L('Sales by month and cattle type (EGP m)', 'المبيعات بالشهر ونوع الماشية (مليون جنيه)') }}</h3>
                        <ApChart kind="stack" :labels="C.months" :series="stackSeries" unit="EGP m" :digits="2" /></div>
                    <div class="card"><h3>{{ L('Sale and purchase price per kg (EGP)', 'سعر البيع والشراء للكيلو (جنيه)') }}</h3>
                        <ApChart kind="lines" :labels="C.months" :series="priceSeries" unit="EGP" :digits="2" /></div>
                    <div class="card"><h3>{{ L('Sales by customer (EGP m)', 'المبيعات حسب العميل (مليون جنيه)') }}</h3>
                        <ApChart kind="donut" :items="custItems" unit="EGP m" /></div>
                    <div class="card"><h3>{{ L('Margin per head by cattle type (EGP)', 'الهامش للرأس حسب نوع الماشية (جنيه)') }}</h3>
                        <ApChart v-if="typeLabels.length" kind="hbar" :labels="typeLabels" :series="typeSeries" unit="EGP" />
                        <p v-else class="mute small">{{ L('Needs at least 5 head of a type in the period.', 'يحتاج 5 رؤوس على الأقل من النوع في الفترة.') }}</p></div>
                </div>

                <div class="card" data-part="insights">
                    <h3>{{ L('What deserves attention', 'ما يستحق الانتباه') }}</h3>
                    <p class="small mute mb3">{{ L('Worked out from the data for the period above.', 'محسوب من البيانات للفترة أعلاه.') }}</p>
                    <ul class="fin-steps">
                        <li v-for="(i, k) in insights" :key="k" class="fin-step" :class="i.cls" :data-insight="i.code">
                            <span class="fin-ico">{{ i.cls === 'done' ? '✓' : '!' }}</span>
                            <div class="grow"><b>{{ i.text[0] }}</b><div class="small mute">{{ i.text[1] }}</div></div>
                            <Link v-if="i.goto === 'checks'" :href="route('ap.data.index')" class="btn btn-line sm">{{ L('Open data checks', 'فتح فحوص البيانات') }}</Link>
                        </li>
                    </ul>
                </div>
            </template>
        </template>
    </section>
</template>
