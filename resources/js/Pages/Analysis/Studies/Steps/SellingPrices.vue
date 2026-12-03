<script setup>
/**
 * Steps/SellingPrices.vue — step 6 (port of V8 fcPrice)
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object: plan, calc.types[].sellEff), canEdit
 *  2. Actions — yearly sale price change from the second year · per cattle type: type the sale price per kg of any month ·
 *               "set the first 12 months to" a price · a blank month copies the month before (grey, worked out by the server)
 *  3. Content — one table per page: a row per active cattle type with its month prices; the worked-out price is the grey placeholder
 *  4. Filters — none
 *  5. Permissions — fields are disabled when the user may only view
 *  6. Mobile/RTL — the month table scrolls sideways; months and numbers follow the page language
 */
import { computed, reactive } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import PlanInput from '../Fields/PlanInput.vue'
import { parseNum, pfmt } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 2) => pfmt(n, d, lang.value)
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const plan = computed(() => props.doc.plan.value)
const calc = computed(() => props.doc.calc.value)
const ro = computed(() => !props.canEdit)
const months = computed(() => calc.value?.months || [])
const rows = computed(() => (plan.value?.types || []).map((t, i) => ({ t, i, c: calc.value?.types?.find((x) => x.index === i) })).filter((r) => r.t.active))

const fill = reactive({})
const slot = (i) => (fill[i] ??= '')
function applyFirstYear(i) {
    const n = parseNum(fill[i])
    if (n === null || n <= 0) return
    for (const ym of months.value.slice(0, 12)) plan.value.types[i].sells.ppk[ym] = n
    props.doc.touch()
}
const setPrice = (i, ym, v) => props.doc.set(`types.${i}.sells.ppk.${ym}`, v)
</script>

<template>
    <div v-if="plan" data-part="selling-prices">
        <div class="card" data-part="sell-growth">
            <h4>{{ L('Selling prices by month', 'أسعار البيع بالشهر') }}</h4>
            <p class="small mute">{{ L('The sale price per kg of live weight for each cattle type and month. A batch is sold at the price of the month it is sold. Type the first year month by month: a blank month copies the month before (shown in grey). From the second year the price of the same month a year earlier grows by the yearly rate below, and you can still type any month to replace it.',
                'سعر بيع الكيلو من الوزن الحي لكل نوع وشهر. تُباع الدفعة بسعر الشهر الذي تُباع فيه. اكتب السنة الأولى شهراً بشهر: الشهر الفارغ ينسخ الشهر السابق (يظهر رمادياً). من السنة الثانية يزيد سعر الشهر نفسه من العام السابق بالنسبة السنوية أدناه، ويمكنك كتابة أي شهر ليحل محله.') }}</p>
            <label class="fld"><span>{{ L('Sale price growth from the second year (% per year, all cattle types)', 'نمو سعر البيع من السنة الثانية (% سنوياً لكل الأنواع)') }}</span>
                <PlanInput kind="num" :min="-100" :max="500" :model-value="plan.growth.sell" :disabled="ro" data-field="growth-sell" @commit="doc.set('growth.sell', $event)" /></label>
        </div>

        <div v-if="!rows.length" class="note" data-part="no-types">{{ L('No cattle type is in the plan. Add or tick a type in step 1, Assumptions.', 'لا يوجد نوع ضمن الخطة. أضف أو فعّل نوعاً في الخطوة 1، الافتراضات.') }}</div>
        <div v-else class="card" data-part="price-table">
            <div class="tw nomax" style="overflow-x:auto;max-height:70vh"><table>
                <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th v-for="ym in months" :key="ym" class="nowrap">{{ ymLabel(ym) }}</th></tr></thead>
                <tbody>
                    <template v-for="r in rows" :key="r.t.name">
                        <tr class="sub" :data-type="r.t.name">
                            <td :colspan="months.length + 1">
                                {{ r.t.name }} <span class="small mute" style="font-weight:400">· {{ L('set the first 12 months to', 'اضبط أول 12 شهراً على') }}</span>
                                <template v-if="canEdit">
                                    <input v-model="fill[r.i]" class="in" style="width:80px" dir="ltr" inputmode="decimal" data-field="fill-sell" :aria-label="L('Sale price per kg for the first year', 'سعر البيع للكيلو للسنة الأولى')" />
                                    <button class="btn btn-line sm" type="button" data-act="apply-sell" @click="applyFirstYear(r.i)">{{ L('Apply', 'تطبيق') }}</button>
                                </template>
                            </td>
                        </tr>
                        <tr :data-row="r.t.name">
                            <td class="nowrap">{{ L('Sale price per kg (EGP)', 'سعر البيع للكيلو (جنيه)') }}</td>
                            <td v-for="(ym, k) in months" :key="ym"><PlanInput kind="px" :min="0" :model-value="r.t.sells.ppk[ym] ?? 0" :placeholder="f(r.c?.sellEff?.[k] ?? 0, 2)" :disabled="ro" data-cell="sell" @commit="setPrice(r.i, ym, $event)" /></td>
                        </tr>
                    </template>
                </tbody>
            </table></div>
        </div>
    </div>
</template>
