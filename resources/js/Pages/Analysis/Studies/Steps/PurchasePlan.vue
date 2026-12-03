<script setup>
/**
 * Steps/PurchasePlan.vue — step 2 (port of V8 fcBuy)
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object), canEdit
 *  2. Actions — yearly purchase-price change · per type: set every month to a head count · set the first-12-month price ·
 *               type head and price by month · opening herd: edit, remove an extra batch, add another batch of a type
 *  3. Content — per active type a head row and a price row (grey = price worked out from the other figures) ·
 *               totals: head bought, purchase cost and vaccination · opening herd card
 *  4. Filters — none
 *  5. Permissions — fields are disabled when the user may only view
 *  6. Mobile/RTL — month tables scroll sideways; months and numbers follow the page language
 */
import { computed, reactive } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import PlanInput from '../Fields/PlanInput.vue'
import { parseNum, pfmt } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => pfmt(n, d, lang.value)

const plan = computed(() => props.doc.plan.value)
const calc = computed(() => props.doc.calc.value)
const ro = computed(() => !props.canEdit)
const months = computed(() => calc.value?.months || [])
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const rows = computed(() => (plan.value?.types || []).map((t, i) => ({ t, i, c: calc.value?.types?.find((x) => x.index === i) })).filter((r) => r.t.active && r.c && r.c.cycle > 0))

// the "set every month" and "first 12 months price" boxes, one pair per type
const bulk = reactive({})
const slot = (i) => (bulk[i] ||= { head: '', price: '' })
function applyHead(i) {
    const n = parseNum(slot(i).head)
    if (n === null || n < 0) return
    const h = Math.round(n)
    for (const ym of months.value) plan.value.types[i].buys.head[ym] = h
    props.doc.touch()
}
function applyPrice(i) {
    const n = parseNum(slot(i).price)
    if (n === null || n <= 0) return
    for (const ym of months.value.slice(0, 12)) plan.value.types[i].buys.ppk[ym] = n
    props.doc.touch()
}

const setHead = (i, ym, v) => props.doc.set(`types.${i}.buys.head.${ym}`, v)
const setPpk = (i, ym, v) => props.doc.set(`types.${i}.buys.ppk.${ym}`, v)

// opening herd
const openWeight = (j) => calc.value?.open?.find((o) => o.index === j)?.weight ?? 0
function removeOpen(j) { plan.value.open.splice(j, 1); props.doc.touch() }
const countOf = (name) => plan.value.open.filter((o) => o.type === name).length
function addOpen(name) {
    const t = plan.value.types.find((x) => x.name === name)
    plan.value.open.push({ type: name, head: 0, w: t?.w0 || 0, fed: 0, cost: 0 })
    props.doc.touch()
}
const isExtra = (j) => plan.value.open.findIndex((o) => o.type === plan.value.open[j].type) !== j
</script>

<template>
    <div v-if="plan" data-part="purchase-plan">
        <div class="card" data-part="buy-growth">
            <label class="fld"><span>{{ L('Purchase price change from the second year (% a year)', 'تغيّر سعر الشراء من السنة الثانية (% سنوياً)') }}</span>
                <PlanInput kind="num" :min="-100" :max="500" :model-value="plan.growth.buy" :disabled="ro" data-field="growth-buy" @commit="doc.set('growth.buy', $event)" /></label>
        </div>

        <div v-if="!rows.length" class="note" data-part="no-types">{{ L('No cattle type is in the plan. Tick one in step 1, Assumptions.', 'لا يوجد نوع ضمن الخطة. فعّل نوعاً في الخطوة 1، الافتراضات.') }}</div>

        <div v-for="r in rows" :key="r.t.name" class="card" :data-type="r.t.name">
            <h4>{{ r.t.name }}</h4>
            <div v-if="canEdit" class="row mb2" style="gap:8px;align-items:center;flex-wrap:wrap">
                <span class="small">{{ L('Set every month to', 'اضبط كل شهر على') }}</span>
                <input class="in" style="width:70px" dir="ltr" data-field="bulk-head" v-model="slot(r.i).head" />
                <button class="btn btn-line sm" type="button" data-act="apply-head" @click="applyHead(r.i)">{{ L('Apply', 'تطبيق') }}</button>
                <span class="small" style="margin-inline-start:12px">{{ L('Purchase price for the first 12 months', 'سعر الشراء لأول 12 شهراً') }}</span>
                <input class="in" style="width:90px" dir="ltr" data-field="bulk-price" v-model="slot(r.i).price" />
                <button class="btn btn-line sm" type="button" data-act="apply-price" @click="applyPrice(r.i)">{{ L('Apply', 'تطبيق') }}</button>
            </div>
            <div class="tw nomax"><table>
                <thead><tr><th></th><th v-for="ym in months" :key="ym" class="nowrap">{{ ymLabel(ym) }}</th><th class="tot">{{ L('Total', 'الإجمالي') }}</th></tr></thead>
                <tbody>
                    <tr data-row="head">
                        <td class="nowrap">{{ L('Head bought', 'الرؤوس المشتراة') }}</td>
                        <td v-for="ym in months" :key="ym"><PlanInput kind="int" :min="0" :model-value="r.t.buys.head[ym] ?? 0" :disabled="ro" data-cell="head" @commit="setHead(r.i, ym, $event)" /></td>
                        <td class="tot" data-part="head-total">{{ f(r.c.headTotal) }}</td>
                    </tr>
                    <tr data-row="price">
                        <td class="nowrap">{{ L('Price per kg (EGP)', 'سعر الكيلو (جنيه)') }}</td>
                        <td v-for="(ym, k) in months" :key="ym"><PlanInput kind="px" :min="0" :model-value="r.t.buys.ppk[ym] ?? 0" :placeholder="f(r.c.buyEff[k], 2)" :disabled="ro" data-cell="price" @commit="setPpk(r.i, ym, $event)" /></td>
                        <td></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-if="calc && rows.length" class="card" data-part="totals">
            <div class="tw nomax"><table>
                <thead><tr><th></th><th v-for="ym in months" :key="ym" class="nowrap">{{ ymLabel(ym) }}</th><th class="tot">{{ L('Total', 'الإجمالي') }}</th></tr></thead>
                <tbody>
                    <tr data-row="bought-all"><td>{{ L('Head bought, all types', 'الرؤوس المشتراة، كل الأنواع') }}</td><td v-for="(v, k) in calc.bought" :key="k">{{ f(v) }}</td><td class="tot">{{ f(calc.totals.bought) }}</td></tr>
                    <tr data-row="cost-all"><td>{{ L('Purchase cost and vaccination (EGP)', 'تكلفة الشراء والتحصين (جنيه)') }}</td><td v-for="(v, k) in calc.cost" :key="k">{{ f(v) }}</td><td class="tot">{{ f(calc.totals.cost) }}</td></tr>
                </tbody>
            </table></div>
        </div>

        <div class="card" data-part="opening-herd">
            <h4>{{ L('Opening herd', 'القطيع الافتتاحي') }}</h4>
            <p class="small mute">{{ L('Animals already on the farm when the plan starts.', 'الحيوانات الموجودة بالمزرعة عند بداية الخطة.') }}</p>
            <div class="tw nomax"><table>
                <thead><tr><th>{{ L('Type', 'النوع') }}</th><th>{{ L('Head', 'العدد') }}</th><th>{{ L('Average weight (kg)', 'متوسط الوزن (كجم)') }}</th><th>{{ L('Total weight (kg)', 'الوزن الإجمالي (كجم)') }}</th><th>{{ L('Months already fed', 'أشهر التغذية السابقة') }}</th><th>{{ L('Cost to date (EGP)', 'التكلفة حتى الآن (جنيه)') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="(o, j) in plan.open" :key="j" :data-open="j">
                        <td>{{ o.type }}</td>
                        <td><PlanInput kind="int" :min="0" :model-value="o.head" :disabled="ro" data-field="open-head" @commit="doc.set(`open.${j}.head`, $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="o.w" :disabled="ro" data-field="open-w" @commit="doc.set(`open.${j}.w`, $event)" /></td>
                        <td data-part="open-weight">{{ f(openWeight(j)) }}</td>
                        <td><PlanInput kind="num" :min="0" :model-value="o.fed" :disabled="ro" data-field="open-fed" @commit="doc.set(`open.${j}.fed`, $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="o.cost" :disabled="ro" data-field="open-cost" @commit="doc.set(`open.${j}.cost`, $event)" /></td>
                        <td><button v-if="canEdit && isExtra(j)" class="btn btn-line sm" type="button" data-act="remove-open" @click="removeOpen(j)">{{ L('Remove', 'حذف') }}</button></td>
                    </tr>
                </tbody>
            </table></div>
            <div v-if="canEdit" class="row mt3" style="gap:8px;flex-wrap:wrap">
                <button v-for="t in plan.types" :key="t.name" class="btn btn-line sm" type="button" data-act="add-open" :data-type="t.name" @click="addOpen(t.name)">
                    {{ L('Add another batch of', 'إضافة دفعة أخرى من') }} {{ t.name }}<template v-if="countOf(t.name) > 1"> ({{ countOf(t.name) }})</template>
                </button>
            </div>
        </div>
    </div>
</template>
