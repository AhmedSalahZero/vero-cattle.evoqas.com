<script setup>
/**
 * Steps/VariancePriceVolume.vue — Variance, page 3: price and volume analysis (port of V8 varAnalysis)
 * Component Plan
 *  1. Props   — doc (the useVarDoc object: doc, ms, an figures from the server), canEdit
 *  2. Actions — pick the month to analyse · note for the meeting (saved with the study) · go to Actual figures · back-test
 *  3. Content — empty state when no month has an actual · tiles (revenue and net income variance for the month and year to date,
 *               head sold, months with actual) · variance table by line (month and year to date, favorable / unfavorable) ·
 *               revenue explanation: head, weight and price effects (methodology #68) · charts · variance by month · note card
 *  4. Filters — the month (default: the last month with an actual)
 *  5. Permissions — the note and the back-test need edit
 *  6. Mobile/RTL — tables scroll sideways; numbers stay left-to-right
 * Variance = Actual minus Plan. Every figure comes from the server (methodologies #66, #68).
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import { pfmt } from '../planFormat.js'
import { lineName, groupName, LINE_META } from '../varLabels.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['sub'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => pfmt(n, d, lang.value)
const m2 = (v) => f(v / 1e6, 2)
const ymLong = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }
const ymShort = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const A = computed(() => props.doc.an.value)
const v = computed(() => props.doc.doc.value)
const ms = computed(() => props.doc.ms.value || [])
const ro = computed(() => !props.canEdit)
const msg = ref('')

const line = (k) => A.value?.lines.find((l) => l.k === k)
const sgn = (x) => (x > 0 ? '+' : '')
const cls = (r) => (r && r.eff > 0 ? 'pos' : r && r.eff < 0 ? 'neg' : '')
const val = (x, k, signed) => {
    if (x === null || x === undefined) return ''
    const m = LINE_META[k]
    return (signed ? sgn(x) : '') + f(x, m.d) + (m.pct ? '%' : '')
}
const pct = (r) => (r && r.pct !== null && r.pct !== undefined ? sgn(r.pct) + f(r.pct, 1) + '%' : '')

const tile = (k, which, en, ar, money) => {
    const r = line(k)?.[which]
    const label = L(en, ar)
    if (!r) return { k: `${k}-${which}`, l: label, v: 'n/a', s: L('no actual figure', 'لا يوجد رقم فعلي'), cls: '' }
    return { k: `${k}-${which}`, l: label, v: sgn(r.v) + (money ? m2(r.v) : f(r.v, 0)), s: r.pct !== null ? sgn(r.pct) + f(r.pct, 1) + L('% against the plan', '٪ مقابل الخطة') : '', cls: r.eff > 0 ? 'ok' : r.eff < 0 ? 'warn' : '' }
}
const tiles = computed(() => {
    if (!A.value?.has) return []
    const mm = ymShort(A.value.month)
    return [
        tile('rev', 'm', 'Revenue variance, ' + mm, 'انحراف الإيرادات، ' + mm, true), tile('rev', 'y', 'Revenue variance, year to date', 'انحراف الإيرادات منذ بداية السنة', true),
        tile('ni', 'm', 'Net income variance, ' + mm, 'انحراف صافي الدخل، ' + mm, true), tile('ni', 'y', 'Net income variance, year to date', 'انحراف صافي الدخل منذ بداية السنة', true),
        tile('sold', 'm', 'Head sold variance, ' + mm, 'انحراف الرؤوس المباعة، ' + mm, false),
        { k: 'months', l: L('Months with actual figures', 'شهور بها أرقام فعلية'), v: String(A.value.monthsWithActual), s: L('of ', 'من ') + ms.value.length + L(' plan months', ' شهراً في الخطة'), cls: '' },
    ]
})

const HERD_KEYS = ['bought', 'sold', 'saleW', 'adg', 'died', 'mortRate', 'sellPpk', 'buyPpk', 'feed']
const rows = computed(() => {
    let g = ''
    return (A.value?.lines || []).map((l) => {
        const grp = groupName(HERD_KEYS.includes(l.k) ? 'Herd' : 'IS', isRtl.value)
        const head = grp !== g ? grp : ''
        g = grp
        return { ...l, head }
    })
})

const pvm = computed(() => A.value?.pvm)
const sg = (x) => ({ cls: x > 0 ? 'pos' : x < 0 ? 'neg' : '', t: sgn(x) + f(x, 0) })

const pair = (k, en, ar) => {
    const s = A.value?.series?.[k]
    if (!s) return null
    return { title: L(`${en}: actual and plan, months with an actual (EGP m)`, `${ar}: الفعلي والخطة، الشهور التي بها فعلي (مليون جنيه)`), labels: s.months.map(ymShort),
        series: [{ name: L(`${en}, actual`, `${ar}، الفعلي`), v: s.act.map((x) => x / 1e6) }, { name: L(`${en}, plan`, `${ar}، الخطة`), v: s.plan.map((x) => x / 1e6) }] }
}
const pairs = computed(() => [pair('rev', 'Revenue', 'الإيرادات'), pair('ni', 'Net income', 'صافي الدخل')].filter(Boolean))
const effectItems = computed(() => (pvm.value ? { labels: [L('Head sold', 'الرؤوس المباعة'), L('Sale weight', 'وزن البيع'), L('Selling price', 'سعر البيع')], series: [{ name: L('Effect on revenue', 'الأثر على الإيراد'), v: [pvm.value.y.head / 1e6, pvm.value.y.weight / 1e6, pvm.value.y.price / 1e6] }] } : null))

const note = computed(() => (A.value ? (v.value?.notes?.[A.value.month] || '') : ''))
const otherNotes = computed(() => Object.keys(v.value?.notes || {}).filter((k) => v.value.notes[k] && k !== A.value?.month && ms.value.includes(k)).sort())

async function backtest() {
    const r = await props.doc.backtest()
    msg.value = r === 'noSales' ? L('There are no sales in the data to start from.', 'لا توجد مبيعات في البيانات للبدء منها.') : ''
}
</script>

<template>
    <div v-if="A" data-part="variance-analysis">
        <div v-if="!A.has" class="card" data-part="no-actual">
            <h3>{{ L('No actual figures yet', 'لا توجد أرقام فعلية بعد') }}</h3>
            <p class="small">{{ L('This page compares actual with plan and explains the revenue variance by head, weight and price. It needs at least one plan month with actual figures: from your sales, purchases, mortality, expenses and statements in the Data tab, or typed on the Actual figures page.',
                'تقارن هذه الصفحة الفعلي بالخطة وتشرح انحراف الإيراد بالعدد والوزن والسعر. تحتاج شهراً واحداً على الأقل في الخطة به أرقام فعلية: من مبيعاتك ومشترياتك ونفوقك ومصروفاتك وقوائمك في تبويب البيانات، أو مكتوبة في صفحة الأرقام الفعلية.') }}</p>
            <p class="small mute">{{ L('The plan runs from', 'تمتد الخطة من') }} {{ ymLong(A.first) }} {{ L('to', 'إلى') }} {{ ymLong(A.last) }}.</p>
            <div class="row">
                <button class="btn btn-line sm" type="button" data-act="go-actual" @click="emit('sub', 'act')">{{ L('Actual figures', 'الأرقام الفعلية') }}</button>
                <button v-if="canEdit && doc.hasData.value" class="btn btn-line sm" type="button" data-act="backtest" @click="backtest">{{ L('Start the plan at the first month of the data', 'ابدأ الخطة من أول شهر في البيانات') }}</button>
            </div>
            <p v-if="msg" class="small mute mt3" data-part="backtest-msg">{{ msg }}</p>
        </div>

        <template v-else>
            <div class="row mb2" style="align-items:flex-end">
                <label class="fld"><span>{{ L('Month to analyse', 'الشهر المراد تحليله') }}</span>
                    <select class="sel" data-field="month" :value="A.month" @change="doc.setField('month', $event.target.value)">
                        <option v-for="(m, i) in ms" :key="m" :value="m">{{ ymLong(m) }}{{ A.mark[i] ? '' : L(' (no actual)', ' (لا فعلي)') }}</option>
                    </select></label>
            </div>
            <div class="tiles" data-part="tiles">
                <div v-for="t in tiles" :key="t.k" class="tile" :class="t.cls" :data-tile="t.k"><span>{{ t.l }}</span><b>{{ t.v }}</b><span>{{ t.s }}</span></div>
            </div>

            <div class="card" data-part="variance-table">
                <h3>{{ L('Variance for', 'الانحراف عن') }} {{ ymLong(A.month) }} {{ L('and year to date', 'ومنذ بداية السنة') }}</h3>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead>
                        <tr><th rowspan="2">{{ L('Line', 'البند') }}</th><th class="num" colspan="5" style="text-align:center">{{ ymLong(A.month) }}</th><th class="num" colspan="4" style="text-align:center">{{ L('Year to date', 'منذ بداية السنة') }} ({{ ymShort(ms[A.ytd[0]]) }} {{ L('to', 'إلى') }} {{ ymShort(A.month) }})</th></tr>
                        <tr><th class="num">{{ L('Actual', 'الفعلي') }}</th><th class="num">{{ L('Plan', 'الخطة') }}</th><th class="num">{{ L('Variance', 'الانحراف') }}</th><th class="num">%</th><th>{{ L('Effect', 'الأثر') }}</th><th class="num">{{ L('Actual', 'الفعلي') }}</th><th class="num">{{ L('Plan', 'الخطة') }}</th><th class="num">{{ L('Variance', 'الانحراف') }}</th><th class="num">%</th></tr>
                    </thead>
                    <tbody>
                        <template v-for="l in rows" :key="l.k">
                            <tr v-if="l.head" class="sub"><td colspan="10">{{ l.head }}</td></tr>
                            <tr :data-row="l.k">
                                <td>{{ lineName(l.k, isRtl) }}</td>
                                <td class="num"><template v-if="l.m">{{ val(l.m.a, l.k) }}</template><span v-else class="dim">{{ L('no actual', 'لا فعلي') }}</span></td>
                                <td class="num">{{ l.m ? val(l.m.p, l.k) : '' }}</td>
                                <td class="num" :class="cls(l.m)" data-cell="mv">{{ l.m ? val(l.m.v, l.k, true) : '' }}</td>
                                <td class="num" :class="cls(l.m)">{{ pct(l.m) }}</td>
                                <td><template v-if="l.m"><span v-if="l.m.eff > 0" class="badge b-green" data-eff="fav">{{ L('Favorable', 'مناسب') }}</span><span v-else-if="l.m.eff < 0" class="badge b-red" data-eff="unf">{{ L('Unfavorable', 'غير مناسب') }}</span></template></td>
                                <td class="num">{{ l.y ? val(l.y.a, l.k) : '' }}</td>
                                <td class="num">{{ l.y ? val(l.y.p, l.k) : '' }}</td>
                                <td class="num" :class="cls(l.y)" data-cell="yv">{{ l.y ? val(l.y.v, l.k, true) : '' }}</td>
                                <td class="num" :class="cls(l.y)">{{ pct(l.y) }}</td>
                            </tr>
                        </template>
                    </tbody>
                </table></div>
                <p class="small mute mt2">{{ L('Mortality rate is the head that died divided by the average head on the farm in the plan, for both actual and plan. Feed cost compares the feed the plan has eaten with the feed expenses recorded. Revenue of the herd uses the sales file, the income statement line uses the statements when you entered them for the month.',
                    'معدل النفوق هو الرؤوس النافقة مقسومة على متوسط الرؤوس في المزرعة حسب الخطة، للفعلي والخطة. تقارن تكلفة العلف العلف الذي أكلته الخطة بمصروفات العلف المسجلة. يستخدم إيراد القطيع ملف المبيعات، وبند قائمة الدخل يستخدم القوائم عند إدخالها للشهر.') }}</p>
            </div>

            <div v-if="pvm" class="card" data-part="pvm">
                <h3>{{ L('Revenue explanation: head, weight and price', 'تفسير الإيراد: العدد والوزن والسعر') }}</h3>
                <p class="small mute mb2">{{ L('The three effects add up exactly to actual minus plan revenue of the herd.', 'تجمع الأثار الثلاثة تماماً إلى الإيراد الفعلي ناقص إيراد الخطة للقطيع.') }}</p>
                <div class="tw nomax"><table>
                    <thead><tr><th>{{ L('Revenue of the herd (EGP)', 'إيراد القطيع (جنيه)') }}</th><th class="num">{{ ymLong(A.month) }}</th><th class="num">{{ L('Year to date', 'منذ بداية السنة') }}</th></tr></thead>
                    <tbody>
                        <tr data-row="plan"><td>{{ L('Plan revenue', 'إيراد الخطة') }}</td><td class="num">{{ f(pvm.m.plan) }}</td><td class="num">{{ f(pvm.y.plan) }}</td></tr>
                        <tr v-for="e in [['head', 'Head sold effect: more or fewer head at the plan weight and price', 'أثر الرؤوس المباعة: رؤوس أكثر أو أقل بوزن الخطة وسعرها'], ['weight', 'Sale weight effect: heavier or lighter head at the plan price', 'أثر وزن البيع: رؤوس أثقل أو أخف بسعر الخطة'], ['price', 'Selling price effect: a higher or lower price per kg', 'أثر سعر البيع: سعر أعلى أو أقل للكيلو']]" :key="e[0]" :data-row="e[0]">
                            <td>{{ L(e[1], e[2]) }}</td>
                            <td class="num" :class="sg(pvm.m[e[0]]).cls">{{ sg(pvm.m[e[0]]).t }}</td>
                            <td class="num" :class="sg(pvm.y[e[0]]).cls">{{ sg(pvm.y[e[0]]).t }}</td>
                        </tr>
                        <tr class="tot" data-row="act"><td>{{ L('Actual revenue (head x weight x price)', 'الإيراد الفعلي (العدد × الوزن × السعر)') }}</td><td class="num">{{ f(pvm.m.act) }}</td><td class="num">{{ f(pvm.y.act) }}</td></tr>
                        <tr class="sub2" data-row="volume"><td>{{ L('Volume effect (head and weight together)', 'أثر الحجم (العدد والوزن معاً)') }}</td>
                            <td class="num" :class="sg(pvm.m.volume).cls">{{ sg(pvm.m.volume).t }}</td>
                            <td class="num" :class="sg(pvm.y.volume).cls">{{ sg(pvm.y.volume).t }}</td></tr>
                    </tbody>
                </table></div>
            </div>

            <div v-if="pairs.length || effectItems" class="chartgrid" data-part="charts">
                <div v-for="c in pairs" :key="c.title" class="card" data-chart="pair">
                    <h4>{{ c.title }}</h4>
                    <ApChart kind="group" plain :labels="c.labels" :series="c.series" unit="EGP m" :digits="2" />
                </div>
                <div v-if="effectItems" class="card" data-chart="effects">
                    <h4>{{ L('What explains the revenue variance, year to date (EGP m)', 'ما يفسر انحراف الإيراد منذ بداية السنة (مليون جنيه)') }}</h4>
                    <ApChart kind="hbar" plain :labels="effectItems.labels" :series="effectItems.series" unit="EGP m" :digits="2" />
                </div>
            </div>

            <div class="card" data-part="by-month">
                <h3>{{ L('Variance by month (actual minus plan)', 'الانحراف بالشهر (الفعلي ناقص الخطة)') }}</h3>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Line', 'البند') }}</th><th v-for="m in A.months" :key="m" class="num">{{ ymShort(m) }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in A.byMonth" :key="r.k" :data-row="r.k">
                            <td>{{ lineName(r.k, isRtl) }}</td>
                            <td v-for="(c, i) in r.cells" :key="i" class="num" :class="cls(c)">{{ c ? sgn(c.v) + f(c.v, 0) : '' }}</td>
                        </tr>
                    </tbody>
                </table></div>
            </div>

            <div class="card" data-part="meeting-note">
                <h3>{{ L('Notes for the meeting', 'ملاحظات للاجتماع') }}: {{ ymLong(A.month) }}</h3>
                <p class="small mute mb2">{{ L('What happened and what will be done. Saved with the study.', 'ماذا حدث وماذا سيُفعل. تُحفظ مع الدراسة.') }}</p>
                <textarea dir="auto" class="inp" data-field="month-note" rows="4" style="width:100%;height:auto;padding:8px 10px" :disabled="ro" :value="note"
                          :placeholder="L('For example: the delivery of 40 head arrived two weeks late, so sales moved to next month.', 'مثال: تأخر وصول 40 رأساً أسبوعين فتأجلت المبيعات للشهر القادم.')"
                          @change="doc.setNote(A.month, $event.target.value)"></textarea>
                <template v-if="otherNotes.length">
                    <h4 class="mt3">{{ L('Notes of other months', 'ملاحظات شهور أخرى') }}</h4>
                    <p v-for="k in otherNotes" :key="k" class="small" data-part="other-note"><b>{{ ymLong(k) }}:</b> {{ v.notes[k] }}</p>
                </template>
            </div>
        </template>
    </div>
</template>
