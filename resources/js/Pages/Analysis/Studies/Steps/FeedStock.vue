<script setup>
/**
 * Steps/FeedStock.vue — step 3 (port of V8 fcStock + fcStockRes)
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object: plan, stock figures, set/touch), canEdit
 *  2. Actions — add a feed item · remove one · type name, unit of measure, ration unit, ration units per stock unit, opening quantity and value,
 *               coverage days, minimum purchase · type the forecast price of an item in a month · "…" copies a price to every later month ·
 *               pick the item whose detail table is shown
 *  3. Content — how feed is planned (note) · items table with opening cost per unit (worked out on the server) · price grid ·
 *               six tiles · two charts (purchased vs eaten, stock at month end) · all-items month table · detail table of one item · notes
 *  4. Filters — the item selector (only with 2+ items)
 *  5. Permissions — every field is disabled when the user may only view
 *  6. Mobile/RTL — tables scroll sideways; numbers and months follow the page language
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import ApChart from '@/Components/Analysis/ApChart.vue'
import PlanInput from '../Fields/PlanInput.vue'
import { pfmt } from '../planFormat.js'
import { addFeedItem, removeFeedItem, fillPriceRight, setItemField } from '../feedPlan.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))
const m1 = (v) => f(v / 1e6, 2)

const plan = computed(() => props.doc.plan.value)
const S = computed(() => props.doc.stock.value)
const ro = computed(() => !props.canEdit)
const items = computed(() => plan.value?.feed?.items || [])
const months = computed(() => props.doc.calc.value?.months || S.value?.months || [])
const ymLabel = (ym) => { const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }
const unit = (it) => it.uom || L('unit', 'وحدة')

// which item the detail table shows
const sel = ref(0)
const det = computed(() => S.value?.items?.[Math.min(sel.value, (S.value?.items?.length || 1) - 1)] || null)
const openCost = (i) => S.value?.items?.[i]?.openCostPerUnit ?? null

function add() { addFeedItem(plan.value, months.value); props.doc.touch() }
function remove(i) { removeFeedItem(plan.value, i); sel.value = 0; props.doc.touch() }
// a name picked from the saved catalogue brings its units, cover and minimum purchase
function pickName(i, v) {
    props.doc.set(`feed.items.${i}.name`, v)
    const k = (props.doc.knownFeed?.value || []).find((x) => x.name.toLowerCase() === String(v).trim().toLowerCase())
    const it = plan.value.feed.items[i]
    if (k && it && it.uom === 'ton' && it.rUom === 'kg' && Number(it.openQty) === 0) {
        for (const n of ['uom', 'rUom', 'conv', 'cover', 'moq']) setItemField(it, n, k[n])
        props.doc.touch()
    }
}
function field(i, name, v) { setItemField(plan.value.feed.items[i], name, v); props.doc.touch() }
function price(i, ym, v) { props.doc.set(`feed.items.${i}.prices.${ym}`, v) }
function fill(i, k) { fillPriceRight(plan.value.feed.items[i], months.value, k); props.doc.touch() }

const labels = computed(() => (S.value?.rows || []).map((r) => ymLabel(r.ym)))
const purchEaten = computed(() => [
    { name: L('Purchased (paid to suppliers)', 'مشتريات (تُدفع للموردين)'), v: (S.value?.rows || []).map((r) => r.pur / 1e6) },
    { name: L('Eaten (cost to the herd)', 'مستهلك (تكلفة على القطيع)'), v: (S.value?.rows || []).map((r) => r.con / 1e6) },
])
const stockLine = computed(() => [{ name: L('Feed stock', 'مخزون العلف'), v: (S.value?.rows || []).map((r) => r.stock / 1e6) }])
const total = (a) => (a || []).reduce((s, v) => s + Number(v || 0), 0)
</script>

<template>
    <div v-if="plan" data-part="feed-stock">
        <div class="note" data-part="how">
            <b>{{ L('How feed is planned.', 'كيف يُخطَّط العلف.') }}</b>
            {{ L('In step 4 you type the quantity of each item per head per day. From the head on the farm the plan works out how much of each item is eaten each month. At the start of each month it buys what is needed to cover the month plus the coverage days of the next month, after using the stock you have, and never less than the minimum purchase (0 = none). Purchases are paid to suppliers after the supplier days (step 1). The herd is charged the weighted average cost of the stock, so feed cost and the cash paid to suppliers are different amounts. Each item has its own unit of measure (ton, liter, bag, kg…); stock, purchases and prices use it. The ration is typed per head per day in the ration unit, and the ration units in one stock unit say how they convert (1,000 kg in a ton).',
                'في الخطوة 4 تكتب كمية كل صنف للرأس في اليوم. من عدد الرؤوس بالمزرعة تحسب الخطة ما يُستهلك من كل صنف كل شهر. في أول كل شهر تشتري ما يغطي الشهر وأيام التغطية من الشهر التالي بعد استخدام المخزون، وبما لا يقل عن أقل كمية شراء (0 = بلا حد). تُدفع المشتريات للموردين بعد أيام السداد (الخطوة 1). يُحمَّل القطيع بمتوسط التكلفة المرجح للمخزون، فتكلفة العلف والنقد المدفوع للموردين مبلغان مختلفان. لكل صنف وحدة قياس خاصة (طن، لتر، شكارة، كجم…) يُحسب بها المخزون والمشتريات والأسعار. تُكتب الحصة للرأس في اليوم بوحدة الحصة، وعدد وحدات الحصة في وحدة المخزون يحدد التحويل (1000 كجم في الطن).') }}
        </div>

        <div class="card" data-part="items">
            <h4>{{ L('Feed items and opening stock', 'أصناف العلف والمخزون الافتتاحي') }}</h4>
            <p class="small mute">{{ L('Opening stock is what you hold at the plan start: its quantity in the unit of measure and its value in EGP. The opening cost per unit is worked out from the two. Typing "ton" sets the ration unit to kg and 1,000 units; any other unit starts as one ration unit per stock unit, which you can change.',
                'المخزون الافتتاحي هو ما تملكه عند بداية الخطة: كميته بوحدة القياس وقيمته بالجنيه. تكلفة الوحدة الافتتاحية تُحسب منهما. كتابة "طن" تجعل وحدة الحصة كجم و1000 وحدة؛ وأي وحدة أخرى تبدأ بوحدة حصة واحدة لكل وحدة مخزون ويمكنك تغييرها.') }}</p>
            <div v-if="canEdit" class="row mb2"><button class="btn sm" type="button" data-act="add-item" @click="add">{{ L('Add a feed item', 'إضافة صنف علف') }}</button></div>
            <datalist id="known-feed"><option v-for="k in (doc.knownFeed?.value || [])" :key="k.name" :value="k.name" /></datalist>
            <p v-if="!items.length" class="small mute" data-part="no-items">{{ L('No feed item yet.', 'لا يوجد صنف علف بعد.') }}</p>
            <div v-else class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr>
                    <th>{{ L('Feed item', 'صنف العلف') }}</th><th>{{ L('Unit of measure (stock and purchases)', 'وحدة القياس (المخزون والمشتريات)') }}</th>
                    <th>{{ L('Ration unit (per head per day)', 'وحدة الحصة (للرأس يومياً)') }}</th><th>{{ L('Ration units in one stock unit', 'وحدات الحصة في وحدة المخزون') }}</th>
                    <th>{{ L('Opening stock quantity', 'كمية المخزون الافتتاحي') }}</th><th>{{ L('Opening value (EGP)', 'القيمة الافتتاحية (جنيه)') }}</th>
                    <th>{{ L('Opening cost per unit', 'تكلفة الوحدة الافتتاحية') }}</th><th>{{ L('Coverage (days)', 'التغطية (أيام)') }}</th>
                    <th>{{ L('Minimum purchase quantity', 'أقل كمية شراء') }}</th><th></th>
                </tr></thead>
                <tbody>
                    <tr v-for="(it, i) in items" :key="it.id" :data-item="it.id">
                        <td><PlanInput kind="text" style="min-width:170px" list="known-feed" :model-value="it.name" :disabled="ro" data-field="name" @commit="pickName(i, $event)" /></td>
                        <td><PlanInput kind="text" :model-value="it.uom" :disabled="ro" data-field="uom" @commit="field(i, 'uom', $event)" /></td>
                        <td><PlanInput kind="text" :model-value="it.rUom" :disabled="ro" data-field="rUom" @commit="field(i, 'rUom', $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="it.conv" :disabled="ro" data-field="conv" @commit="field(i, 'conv', $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="it.openQty" :disabled="ro" data-field="openQty" @commit="doc.set(`feed.items.${i}.openQty`, $event)" /> <span class="small mute">{{ unit(it) }}</span></td>
                        <td><PlanInput kind="num" :min="0" :model-value="it.openValue" :disabled="ro" data-field="openValue" @commit="doc.set(`feed.items.${i}.openValue`, $event)" /></td>
                        <td data-part="open-cost">{{ openCost(i) === null ? '' : f(openCost(i), 0) }} <span v-if="openCost(i) !== null" class="small mute">{{ L('per', 'لكل') }} {{ unit(it) }}</span></td>
                        <td><PlanInput kind="num" :min="0" :model-value="it.cover" :disabled="ro" data-field="cover" @commit="doc.set(`feed.items.${i}.cover`, $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="it.moq" :disabled="ro" data-field="moq" @commit="doc.set(`feed.items.${i}.moq`, $event)" /> <span class="small mute">{{ unit(it) }}</span></td>
                        <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="remove-item" @click="remove(i)">{{ L('Remove', 'حذف') }}</button></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-if="items.length" class="card" data-part="prices">
            <h4>{{ L('Expected purchase prices (EGP per unit of measure)', 'أسعار الشراء المتوقعة (جنيه لكل وحدة قياس)') }}</h4>
            <p class="small mute">{{ L('Type the price you expect to pay in each month for one unit of the item (the unit is shown under its name). The three dots in a cell copy its price to every month on its right. A blank cell keeps the last price typed. The Low, Base and High feed price change (step 1) is applied on top.',
                'اكتب السعر الذي تتوقع دفعه كل شهر لوحدة واحدة من الصنف (الوحدة تحت اسمه). النقاط الثلاث في الخانة تنسخ سعرها إلى كل الأشهر على يمينها. الخانة الفارغة تبقي آخر سعر مكتوب. يُطبَّق فوق ذلك تغيّر سعر العلف منخفض / أساسي / مرتفع (الخطوة 1).') }}</p>
            <div class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr><th>{{ L('Feed item', 'صنف العلف') }}</th><th v-for="ym in months" :key="ym" class="nowrap">{{ ymLabel(ym) }}</th></tr></thead>
                <tbody>
                    <tr v-for="(it, i) in items" :key="it.id" :data-price-row="it.id">
                        <td class="nowrap"><b>{{ it.name }}</b><div class="small mute">{{ L('EGP per', 'جنيه لكل') }} {{ unit(it) }}</div></td>
                        <td v-for="(ym, k) in months" :key="ym" class="nowrap">
                            <PlanInput kind="num" :min="0" style="width:76px" :model-value="it.prices[ym] ?? 0" :disabled="ro" data-cell="price" @commit="price(i, ym, $event)" />
                            <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="price-fill" :title="L('Copy this price to every month on the right', 'انسخ هذا السعر إلى كل الأشهر على اليمين')" @click="fill(i, k)">&#8943;</button>
                        </td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-if="items.length > 1" class="row mb2" data-part="item-selector">
            <span class="small mute">{{ L('Detail of', 'تفاصيل') }}</span>
            <div class="seg" role="group" :aria-label="L('Feed item', 'صنف العلف')">
                <button v-for="(it, i) in items" :key="it.id" class="btn sm" :class="{ 'btn-line': i !== sel }" type="button" data-act="pick-item" @click="sel = i">{{ it.name }}</button>
            </div>
        </div>

        <div v-if="!S" class="mute" data-part="stock-loading">{{ L('Working out the feed stock…', 'جارٍ حساب مخزون العلف…') }}</div>
        <div v-else data-part="stock-result">
            <div class="tiles" data-part="tiles">
                <div class="tile" data-tile="purchased"><span>{{ L('Feed purchased', 'العلف المشتَرى') }}</span><b>{{ m1(S.tiles.purchased) }}</b><span>{{ S.commonUom ? f(S.tiles.purchasedQty, 0) + ' ' + S.commonUom + ' ' + L('in the plan', 'في الخطة') : L('EGP m, all feed items', 'مليون جنيه، كل الأصناف') }}</span></div>
                <div class="tile" data-tile="eaten"><span>{{ L('Feed eaten by the herd', 'العلف المستهلك بالقطيع') }}</span><b>{{ m1(S.tiles.eaten) }}</b><span>{{ L('EGP m, charged to the herd', 'مليون جنيه، على القطيع') }}</span></div>
                <div class="tile" data-tile="open"><span>{{ L('Stock at the plan start', 'المخزون عند بداية الخطة') }}</span><b>{{ m1(S.tiles.openStock) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
                <div class="tile" data-tile="end"><span>{{ L('Stock at the plan end', 'المخزون عند نهاية الخطة') }}</span><b>{{ m1(S.tiles.endStock) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
                <div class="tile" data-tile="perday"><span>{{ L('Feed cost per head per day', 'تكلفة العلف للرأس يومياً') }}</span><b>{{ f(S.tiles.costPerHeadDay, 1) }}</b><span>{{ L('EGP, average of the plan', 'جنيه، متوسط الخطة') }}</span></div>
                <div class="tile" data-tile="diff"><span>{{ L('Paid minus eaten', 'المدفوع ناقص المستهلك') }}</span><b>{{ m1(S.tiles.paidMinusEaten) }}</b><span>{{ L('cash paid for feed less feed cost', 'النقد المدفوع للعلف ناقص تكلفته') }}</span></div>
            </div>

            <div class="grid2 mb3" data-part="charts">
                <div class="card"><h4>{{ L('Feed purchased and feed eaten by month (EGP m)', 'العلف المشتَرى والمستهلك بالشهر (مليون جنيه)') }}</h4>
                    <ApChart kind="group" plain :labels="labels" :series="purchEaten" unit="EGP m" :digits="2" /></div>
                <div class="card"><h4>{{ L('Feed stock at month end (EGP m)', 'مخزون العلف في نهاية الشهر (مليون جنيه)') }}</h4>
                    <ApChart kind="lines" plain :labels="labels" :series="stockLine" unit="EGP m" :digits="2" /></div>
            </div>

            <div class="card" data-part="month-table">
                <h4>{{ L('All feed items, month by month (EGP)', 'كل الأصناف شهرياً (جنيه)') }}</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th v-if="S.commonUom">{{ L('Purchased', 'مشتريات') }} ({{ S.commonUom }})</th><th>{{ L('Purchased (EGP)', 'مشتريات (جنيه)') }}</th><th>{{ L('Eaten (EGP)', 'مستهلك (جنيه)') }}</th><th>{{ L('Stock at month end (EGP)', 'المخزون آخر الشهر (جنيه)') }}</th><th>{{ L('Feed cost per head per day', 'تكلفة العلف للرأس يومياً') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in S.rows" :key="r.ym" :data-month="r.ym">
                            <td class="nowrap">{{ ymLabel(r.ym) }}</td><td v-if="S.commonUom">{{ f(r.qty, 1) }}</td><td>{{ f(r.pur) }}</td><td>{{ f(r.con) }}</td><td>{{ f(r.stock) }}</td><td>{{ r.fpd === null ? '—' : f(r.fpd, 1) }}</td>
                        </tr>
                        <tr class="tot"><td>{{ L('Total', 'الإجمالي') }}</td><td v-if="S.commonUom">{{ f(S.tiles.purchasedQty, 1) }}</td><td>{{ f(S.tiles.purchased) }}</td><td>{{ f(S.tiles.eaten) }}</td><td></td><td></td></tr>
                    </tbody>
                </table></div>
            </div>

            <div v-if="det" class="card" data-part="detail-table" :data-detail="det.id">
                <h4>{{ L('Detail', 'تفاصيل') }}: {{ det.name }} ({{ L('quantities in', 'الكميات بـ') }} {{ det.uom }}, {{ L('prices in EGP per', 'الأسعار بالجنيه لكل') }} {{ det.uom }})</h4>
                <div class="tw nomax" style="overflow-x:auto"><table>
                    <thead><tr><th>{{ L('Month', 'الشهر') }}</th><th>{{ L('Opening stock', 'مخزون أول') }}</th><th>{{ L('Purchased', 'مشتريات') }}</th><th>{{ L('Eaten', 'مستهلك') }}</th><th>{{ L('Closing stock', 'مخزون آخر') }}</th><th>{{ L('Days of cover', 'أيام التغطية') }}</th><th>{{ L('Price', 'السعر') }}</th><th>{{ L('Average cost', 'متوسط التكلفة') }}</th><th>{{ L('Purchased (EGP)', 'مشتريات (جنيه)') }}</th><th>{{ L('Eaten (EGP)', 'مستهلك (جنيه)') }}</th><th>{{ L('Closing stock (EGP)', 'مخزون آخر (جنيه)') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(ym, k) in S.months" :key="ym">
                            <td class="nowrap">{{ ymLabel(ym) }}</td>
                            <td>{{ f(det.openQty[k], 1) }}</td>
                            <td :class="{ pos: det.minUsed[k] }" :data-min-used="det.minUsed[k] ? 1 : 0">{{ f(det.purchQty[k], 1) }}</td>
                            <td>{{ f(det.cons[k], 1) }}</td><td>{{ f(det.closeQty[k], 1) }}</td>
                            <td>{{ det.cover[k] === null ? '—' : f(det.cover[k], 0) }}</td><td>{{ f(det.price[k], 0) }}</td><td>{{ f(det.wac[k], 0) }}</td>
                            <td>{{ f(det.purchCost[k]) }}</td><td>{{ f(det.consCost[k]) }}</td><td>{{ f(det.closeVal[k]) }}</td>
                        </tr>
                        <tr class="tot"><td>{{ L('Total', 'الإجمالي') }}</td><td></td><td>{{ f(total(det.purchQty), 1) }}</td><td>{{ f(total(det.cons), 1) }}</td><td></td><td></td><td></td><td></td><td>{{ f(total(det.purchCost)) }}</td><td>{{ f(total(det.consCost)) }}</td><td></td></tr>
                    </tbody>
                </table></div>
            </div>

            <div data-part="notes">
                <div v-if="S.notes.noPrice.length" class="note bad" data-note="no-price"><b>{{ L('No price for', 'لا يوجد سعر لـ') }} {{ S.notes.noPrice.join(', ') }}.</b> {{ L('Type the forecast price per unit: until then it costs nothing.', 'اكتب السعر المتوقع للوحدة: حتى ذلك الحين لا يكلّف شيئاً.') }}</div>
                <div v-if="S.notes.minMonths" class="note" data-note="min-purchase">{{ L(`In ${S.notes.minMonths} month(s) the purchase was raised to the minimum purchase quantity (shown in green in the detail table).`, `في ${S.notes.minMonths} شهر(أشهر) رُفع الشراء إلى أقل كمية شراء (باللون الأخضر في جدول التفاصيل).`) }}</div>
                <div v-if="S.notes.noItems" class="note bad" data-note="no-items">{{ L('There is no feed item. Add one above.', 'لا يوجد صنف علف. أضف صنفاً أعلاه.') }}</div>
                <div v-if="S.notes.mixedUnits" class="note" data-note="mixed-units">{{ L('The feed items use different units of measure, so quantities are shown per item in the detail table and only values (EGP) are added up.', 'أصناف العلف بوحدات قياس مختلفة، فتُعرض الكميات لكل صنف في جدول التفاصيل وتُجمع القيم (جنيه) فقط.') }}</div>
            </div>
        </div>
    </div>
</template>
