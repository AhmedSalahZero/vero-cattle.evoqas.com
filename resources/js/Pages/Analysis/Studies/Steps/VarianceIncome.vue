<script setup>
/**
 * Steps/VarianceIncome.vue — Variance, page 1: income statement variance (port of V8 varIsView)
 * Component Plan
 *  1. Props   — doc (the useVarDoc object: doc, ms, is figures from the server), canEdit
 *  2. Actions — By month / By year · expand all / collapse all · open a total · note on a line and month (picker + text) ·
 *               go to the Actual figures page (emits 'sub') · back-test (start the plan at the first month of the data)
 *  3. Content — empty state when no month has an actual · tiles (revenue, cost of sales, EBITDA, net income variance, months with actual) ·
 *               income statement grid · herd grid · feed grid · notes card
 *  4. Filters — view (month / year) only
 *  5. Permissions — typing notes and the back-test need edit; viewers see everything
 *  6. Mobile/RTL — grids scroll sideways with the line column kept first; numbers stay left-to-right
 * Variance = Actual minus Plan, calculated on the server (methodology #67 VarianceByMonthAccumulated).
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import VarGrid from '../Fields/VarGrid.vue'
import { pfmt } from '../planFormat.js'
import { rowName } from '../varLabels.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['sub'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => pfmt(n, d, lang.value)
const m2 = (v) => f(v / 1e6, 2)
const ymLabel = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const v = computed(() => props.doc.doc.value)
const IS = computed(() => props.doc.is.value)
const ms = computed(() => props.doc.ms.value || [])
const view = computed(() => (v.value?.view === 'year' ? 'year' : 'month'))
const any = computed(() => !!IS.value && (IS.value.isA.some(Boolean) || IS.value.hA.some(Boolean)))
const ro = computed(() => !props.canEdit)

const TOPS = [['rev', 'Revenue variance, months with actual', 'انحراف الإيرادات، الشهور التي بها فعلي'], ['cos', 'Cost of sales variance', 'انحراف تكلفة المبيعات'],
    ['ebitda', 'EBITDA variance', 'انحراف الأرباح قبل الفوائد والضريبة والإهلاك'], ['ni', 'Net income variance', 'انحراف صافي الدخل']]
const tiles = computed(() => {
    const t = IS.value?.tops || {}
    const out = TOPS.map(([k, en, ar]) => {
        const x = t[k]
        if (!x) return { k, l: L(en, ar), v: 'n/a', s: L('no month with actual', 'لا يوجد شهر به فعلي'), cls: '' }
        const pct = x.pct === null ? '' : ` (${x.pct > 0 ? '+' : ''}${f(x.pct, 1)}%)`
        return { k, l: L(en, ar), v: (x.v > 0 ? '+' : '') + m2(x.v), s: `${L('Actual', 'الفعلي')} ${m2(x.a)} ${L('vs plan', 'مقابل الخطة')} ${m2(x.p)}${pct}`, cls: x.eff > 0 ? 'ok' : x.eff < 0 ? 'warn' : '' }
    })
    out.push({ k: 'n', l: L('Months with actual', 'شهور بها فعلي'), v: String(IS.value?.monthsWithActual ?? 0), s: L('of ', 'من ') + ms.value.length + L(' plan months', ' شهراً في الخطة'), cls: '' })
    return out
})

// the groups of each grid that can be opened
const groupIds = computed(() => IS.value ? [...IS.value.rows, ...IS.value.hb, ...IS.value.fb].filter((r) => r.grp).map((r) => r.id) : [])

// notes on a line and month
const noteRows = computed(() => (IS.value?.rows || []).filter((r) => !r.empty))
const noteLine = computed(() => (noteRows.value.some((r) => r.id === v.value?.nl?.id) ? v.value.nl.id : 'rev'))
const noteMonth = computed(() => (ms.value.includes(v.value?.nl?.ym) ? v.value.nl.ym : ms.value[0]))
const noteText = computed(() => v.value?.ln?.[`${noteLine.value}|${noteMonth.value}`] || '')
const allRows = computed(() => (IS.value ? [...IS.value.rows, ...IS.value.hb, ...IS.value.fb] : []))
const allNotes = computed(() => Object.keys(v.value?.ln || {}).filter((k) => v.value.ln[k]).sort((a, b) => (a.split('|').pop() < b.split('|').pop() ? -1 : 1))
    .map((k) => { const i = k.lastIndexOf('|'); const r = allRows.value.find((x) => x.id === k.slice(0, i)); return { k, text: v.value.ln[k], label: `${r ? rowName(r, isRtl.value) : k.slice(0, i)}, ${ymLabel(k.slice(i + 1))}` } }))

const msg = ref('')
async function backtest() {
    const r = await props.doc.backtest()
    msg.value = r === 'noSales' ? L('There are no sales in the data to start from.', 'لا توجد مبيعات في البيانات للبدء منها.') : ''
}
</script>

<template>
    <div v-if="IS" data-part="variance-income">
        <div v-if="!any" class="card" data-part="no-actual">
            <h3>{{ L('No actual figures yet', 'لا توجد أرقام فعلية بعد') }}</h3>
            <p class="small">{{ L('Type the actual figures of a closed month on the Actual figures page: sales and purchases by herd type, feed bought by item and expenses by item. This page then shows the forecast income statement by month with the actual beside it, the variance, and from the second month the accumulated variance.',
                'اكتب الأرقام الفعلية لشهر مغلق في صفحة الأرقام الفعلية: المبيعات والمشتريات حسب نوع القطيع والعلف المشترى حسب الصنف والمصروفات حسب البند. تعرض هذه الصفحة بعدها قائمة الدخل المتوقعة بالشهر والفعلي بجانبها والانحراف، ومن الشهر الثاني الانحراف التراكمي.') }}</p>
            <div class="row">
                <button class="btn btn-line sm" type="button" data-act="go-actual" @click="emit('sub', 'act')">{{ L('Actual figures', 'الأرقام الفعلية') }}</button>
                <button v-if="canEdit && doc.hasData.value" class="btn btn-line sm" type="button" data-act="backtest" @click="backtest">{{ L('Start the plan at the first month of the data', 'ابدأ الخطة من أول شهر في البيانات') }}</button>
            </div>
            <p v-if="msg" class="small mute mt3" data-part="backtest-msg">{{ msg }}</p>
        </div>

        <template v-else>
            <div class="tiles" data-part="tiles">
                <div v-for="t in tiles" :key="t.k" class="tile" :class="t.cls" :data-tile="t.k"><span>{{ t.l }}</span><b>{{ t.v }}</b><span>{{ t.s }}</span></div>
            </div>

            <div class="card" data-part="income-grid">
                <h3>{{ L('Income statement: plan, actual and variance', 'قائمة الدخل: الخطة والفعلي والانحراف') }}</h3>
                <div class="row mb2">
                    <div class="seg" role="group">
                        <button class="btn" :class="view === 'month' ? '' : 'btn-line'" type="button" data-act="view-month" @click="doc.setField('view', 'month')">{{ L('By month', 'بالشهر') }}</button>
                        <button class="btn" :class="view === 'year' ? '' : 'btn-line'" type="button" data-act="view-year" @click="doc.setField('view', 'year')">{{ L('By year', 'بالسنة') }}</button>
                    </div>
                    <button class="btn btn-line sm" type="button" data-act="expand-all" @click="doc.openAll(groupIds, true)">{{ L('Expand all', 'فتح الكل') }}</button>
                    <button class="btn btn-line sm" type="button" data-act="collapse-all" @click="doc.openAll(groupIds, false)">{{ L('Collapse all', 'إغلاق الكل') }}</button>
                </div>
                <VarGrid :rows="IS.rows" :months="ms" :view="view" :open="v.open" :notes="v.ln" @toggle="doc.toggleOpen" />
                <p class="small mute mt2">{{ L('Variance = Actual minus Plan. Green is favorable (more revenue or less cost than the plan), red is unfavorable. Accumulated variance adds the variances of all months with an actual, from the second month on. In a month you have entered, a blank cost line counts as zero.',
                    'الانحراف = الفعلي ناقص الخطة. الأخضر مناسب (إيراد أكثر أو تكلفة أقل من الخطة) والأحمر غير مناسب. الانحراف التراكمي يجمع انحرافات كل الشهور التي بها فعلي من الشهر الثاني. في الشهر الذي أدخلته يُحتسب أي بند تكلفة فارغ بصفر.') }}</p>
            </div>

            <div class="card" data-part="herd-grid">
                <h3>{{ L('Herd: head, weights and prices by cattle type', 'القطيع: الرؤوس والأوزان والأسعار حسب النوع') }}</h3>
                <p class="small mute mb2">{{ L('Actual is shown for the months where you entered herd figures. Open a total with the + button to see each cattle type.', 'يظهر الفعلي في الشهور التي أدخلت فيها أرقام القطيع. افتح الإجمالي بزر + لترى كل نوع.') }}</p>
                <VarGrid :rows="IS.hb" :months="ms" :view="view" :open="v.open" :notes="v.ln" @toggle="doc.toggleOpen" />
            </div>

            <div class="card" data-part="feed-grid">
                <h3>{{ L('Inventory: feed purchased by item', 'المخزون: العلف المشترى حسب الصنف') }}</h3>
                <VarGrid :rows="IS.fb" :months="ms" :view="view" :open="v.open" :notes="v.ln" @toggle="doc.toggleOpen" />
                <p class="small mute mt2">{{ L('Medicine and vaccines are entered as one total in the cost of sales (they are not tracked by item in the plan).', 'تُدخل الأدوية واللقاحات كإجمالي واحد في تكلفة المبيعات (لا تُتابع بالصنف في الخطة).') }}</p>
            </div>

            <div class="card" data-part="line-notes">
                <h3>{{ L('Notes on a line and month', 'ملاحظات على بند وشهر') }}</h3>
                <p class="small mute mb2">{{ L('Explain a variance: what happened and what will be done. A ✎ mark appears beside the variance.', 'اشرح الانحراف: ماذا حدث وماذا سيُفعل. تظهر علامة ✎ بجانب الانحراف.') }}</p>
                <div class="row mb2" style="align-items:flex-end">
                    <label class="fld"><span>{{ L('Line', 'البند') }}</span>
                        <select class="sel" data-field="note-line" :value="noteLine" @change="doc.setNoteTarget('id', $event.target.value)">
                            <option v-for="r in noteRows" :key="r.id" :value="r.id">{{ (r.lvl ? '   ' : '') + rowName(r, isRtl) }}</option>
                        </select></label>
                    <label class="fld"><span>{{ L('Month', 'الشهر') }}</span>
                        <select class="sel" data-field="note-month" :value="noteMonth" @change="doc.setNoteTarget('ym', $event.target.value)">
                            <option v-for="m in ms" :key="m" :value="m">{{ ymLabel(m) }}</option>
                        </select></label>
                </div>
                <textarea dir="auto" class="inp" data-field="line-note" rows="3" style="width:100%;height:auto;padding:8px 10px" :disabled="ro" :value="noteText"
                          :placeholder="L('For example: the buyer paid a lower price per kg because the animals were lighter than planned.', 'مثال: دفع المشتري سعراً أقل للكيلو لأن الحيوانات كانت أخف من المخطط.')"
                          @change="doc.setLineNote(noteLine, noteMonth, $event.target.value)"></textarea>
                <template v-if="allNotes.length">
                    <h4 class="mt3">{{ L('All notes', 'كل الملاحظات') }}</h4>
                    <p v-for="n in allNotes" :key="n.k" class="small" data-part="note-item"><b>{{ n.label }}:</b> {{ n.text }}</p>
                </template>
            </div>
        </template>
    </div>
</template>
