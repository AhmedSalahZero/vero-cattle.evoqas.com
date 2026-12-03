<script setup>
/**
 * Steps/FeedingHealth.vue — step 4 (port of V8 fcFeed + ueChips)
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object: plan, feed figures, set/touch), canEdit; emits go(step)
 *  2. Actions — per active cattle type: type months (0–24, whole), daily gain and the quantity of every feed item per head per day for each phase ·
 *               add a phase (up to 4, copies the last) · remove a phase (at least 1) · vaccination, medicine, mortality (0–100) and when the deaths happen
 *  3. Content — per type a card: unit-economics chips (cycle, sale weight, cost, revenue, margin per head sold and per month) ·
 *               phase table with the feed cost per head per day and weight gained of each phase · whole-cycle row ·
 *               notes: no feed item (with a button to step 3), no cattle type in the plan
 *  4. Filters — none
 *  5. Permissions — every field is disabled when the user may only view; Add / Remove phase hidden
 *  6. Mobile/RTL — the phase table scrolls sideways; numbers follow the page language
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import PlanInput from '../Fields/PlanInput.vue'
import { pfmt } from '../planFormat.js'
import { addPhase, removePhase, syncPhaseBase, clampPhaseMonths, clampMort, MAX_PHASES } from '../feedPlan.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['go'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '—' : pfmt(n, d, lang.value))

const plan = computed(() => props.doc.plan.value)
const F = computed(() => props.doc.feed.value)
const ro = computed(() => !props.canEdit)
const items = computed(() => plan.value?.feed?.items || [])
const active = computed(() => (plan.value?.types || []).map((t, i) => ({ t, i })).filter((x) => x.t.active))
const fig = (i) => F.value?.types?.find((x) => x.index === i) || null

const MORT_WHEN = computed(() => [
    ['last', L('In the last month (cautious)', 'في الشهر الأخير (متحفظ)')],
    ['even', L('Spread evenly over the cycle', 'موزعة بالتساوي على الدورة')],
    ['early', L('Mostly early (half in the first month)', 'معظمها مبكراً (نصفها في الشهر الأول)')],
])

// any edit of a phase makes the edited phases the type's base for the next cycle fit (as V8)
function setPhase(i, j, key, v) {
    props.doc.set(`types.${i}.phases.${j}.${key}`, key === 'm' ? clampPhaseMonths(v) : v)
    syncPhaseBase(plan.value.types[i])
}
function setRation(i, j, id, v) {
    props.doc.set(`types.${i}.phases.${j}.ration.${id}`, v)
    syncPhaseBase(plan.value.types[i])
}
function add(i) { if (addPhase(plan.value.types[i])) props.doc.touch() }
function del(i, j) { if (removePhase(plan.value.types[i], j)) props.doc.touch() }
const setMort = (i, v) => props.doc.set(`types.${i}.mort`, clampMort(v))
const setWhen = (i, e) => props.doc.set(`types.${i}.mortWhen`, e.target.value)
const whenOf = (t) => t.mortWhen || 'last'
</script>

<template>
    <div v-if="plan" data-part="feeding-health">
        <div v-if="!active.length" class="note" data-part="no-types">{{ L('No cattle type is in the plan. Add or tick a type in step 1, Assumptions.', 'لا يوجد نوع ضمن الخطة. أضف أو فعّل نوعاً في الخطوة 1، الافتراضات.') }}</div>
        <div v-if="active.length && !items.length" class="note bad" data-part="no-items">
            <b>{{ L('There is no feed item.', 'لا يوجد صنف علف.') }}</b>
            {{ L('Add the feed items you use in step 3, Feed Stock, then type the quantity of each item per head per day here. Until then feed costs nothing in the plan.', 'أضف أصناف العلف التي تستخدمها في الخطوة 3، مخزون العلف، ثم اكتب كمية كل صنف للرأس يومياً هنا. حتى ذلك الحين لا يكلّف العلف شيئاً في الخطة.') }}
            <button class="btn btn-line sm" type="button" data-act="go-stock" style="margin-inline:4px" @click="emit('go', 'stock')">{{ L('Feed Stock', 'مخزون العلف') }}</button>
        </div>

        <div v-for="{ t, i } in active" :key="i" class="card" :data-type="t.name" :data-index="i">
            <div class="row" style="align-items:center;flex-wrap:wrap;gap:6px">
                <h4 class="grow mb0">{{ t.name }}</h4>
                <div class="row" data-part="chips" style="gap:6px;flex-wrap:wrap">
                    <template v-if="fig(i)">
                        <span v-if="!fig(i).ue" class="badge b-red" data-chip="none">{{ L('Add at least one feeding phase', 'أضف مرحلة تغذية واحدة على الأقل') }}</span>
                        <template v-else>
                            <span class="badge" data-chip="cycle">{{ L('Cycle', 'الدورة') }} {{ f(fig(i).ue.D) }} {{ L('months', 'أشهر') }}</span>
                            <span class="badge" data-chip="saleW">{{ L('Sale weight', 'وزن البيع') }} {{ f(fig(i).ue.saleW, 0) }} {{ L('kg', 'كجم') }}</span>
                            <span class="badge" data-chip="cost">{{ L('Cost per head sold', 'التكلفة للرأس المباع') }} {{ f(fig(i).ue.costPerSold, 0) }}</span>
                            <span class="badge" data-chip="rev">{{ L('Revenue per head sold', 'الإيراد للرأس المباع') }} {{ f(fig(i).ue.revPerSold, 0) }}</span>
                            <span class="badge" :class="fig(i).ue.margin >= 0 ? 'b-green' : 'b-red'" data-chip="margin">{{ L('Margin per head sold', 'الهامش للرأس المباع') }} {{ f(fig(i).ue.perSold, 0) }}</span>
                            <span class="badge" :class="fig(i).ue.perMonth >= 0 ? 'b-green' : 'b-red'" data-chip="month">{{ L('Per month on feed', 'شهرياً على العلف') }} {{ f(fig(i).ue.perMonth, 0) }}</span>
                        </template>
                    </template>
                </div>
            </div>
            <p class="small mute mb2">{{ L('Feeding phases follow each other from the purchase month. Their months add up to the cycle set in step 1, so changing them changes the cycle. Daily gain is in kg per head per day. For each feed item type the quantity per head per day, as fed, in the ration unit shown under its name (30 days a month). The herd is charged the average cost of the stock (step 3), and the cost per head per day shown here is worked out at the first month price.',
                'تتتابع مراحل التغذية من شهر الشراء. مجموع أشهرها هو الدورة المحددة في الخطوة 1، فتغييرها يغيّر الدورة. الزيادة اليومية بالكجم للرأس يومياً. لكل صنف علف اكتب الكمية للرأس يومياً كما تُقدَّم بوحدة الحصة الظاهرة تحت اسمه (30 يوماً في الشهر). يُحمَّل القطيع بمتوسط تكلفة المخزون (الخطوة 3)، وتكلفة الرأس يومياً هنا تُحسب بسعر الشهر الأول.') }}</p>

            <div class="tw nomax" style="overflow-x:auto"><table>
                <thead><tr>
                    <th>{{ L('Phase', 'المرحلة') }}</th><th>{{ L('Months', 'الأشهر') }}</th><th>{{ L('Daily gain (kg per day)', 'الزيادة اليومية (كجم)') }}</th>
                    <th v-for="it in items" :key="it.id">{{ it.name }}<div class="small mute" style="font-weight:400">{{ it.rUom || L('unit', 'وحدة') }} {{ L('per head per day', 'للرأس يومياً') }}</div></th>
                    <th>{{ L('Feed cost per head per day (EGP)', 'تكلفة العلف للرأس يومياً (جنيه)') }}</th><th>{{ L('Weight gained (kg)', 'الوزن المكتسب (كجم)') }}</th><th></th>
                </tr></thead>
                <tbody>
                    <tr v-for="(p, j) in t.phases" :key="j" :data-phase="j">
                        <td>{{ L('Phase', 'المرحلة') }} {{ j + 1 }}</td>
                        <td><PlanInput kind="int" :model-value="p.m" :disabled="ro" data-field="phase-m" @commit="setPhase(i, j, 'm', $event)" /></td>
                        <td><PlanInput kind="num" :min="0" :model-value="p.adg" :disabled="ro" data-field="phase-adg" @commit="setPhase(i, j, 'adg', $event)" /></td>
                        <td v-for="it in items" :key="it.id"><PlanInput kind="num" :min="0" :model-value="p.ration?.[it.id] ?? 0" :disabled="ro" :data-field="`ration-${it.id}`" @commit="setRation(i, j, it.id, $event)" /></td>
                        <td data-part="feed-day">{{ fig(i)?.phases?.[j] ? f(fig(i).phases[j].feedPerDay, 1) : '' }}</td>
                        <td data-part="gain">{{ fig(i)?.phases?.[j] ? f(fig(i).phases[j].gain, 0) : '' }}</td>
                        <td><button v-if="canEdit && t.phases.length > 1" class="btn btn-line sm" type="button" data-act="phase-del" @click="del(i, j)">{{ L('Remove', 'حذف') }}</button></td>
                    </tr>
                    <tr class="tot">
                        <td>{{ L('Whole cycle', 'الدورة كاملة') }}</td>
                        <td data-part="cycle">{{ fig(i)?.ue ? f(fig(i).ue.D) + ' ' + L('months', 'أشهر') : '' }}</td>
                        <td></td><td v-for="it in items" :key="it.id"></td><td></td>
                        <td data-part="gain-total">{{ fig(i) ? f(fig(i).gain, 0) : '' }}</td><td></td>
                    </tr>
                </tbody>
            </table></div>

            <div class="row mt3" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
                <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="phase-add" :disabled="t.phases.length >= MAX_PHASES" @click="add(i)">{{ L('Add a phase (up to 4)', 'إضافة مرحلة (حتى 4)') }}</button>
                <span class="grow"></span>
                <label class="fld"><span>{{ L('Vaccination and arrival treatment (EGP per head)', 'التحصين وعلاج الوصول (جنيه للرأس)') }}</span>
                    <PlanInput kind="num" :min="0" :model-value="t.vacc" :disabled="ro" data-field="vacc" @commit="doc.set(`types.${i}.vacc`, $event)" /></label>
                <label class="fld"><span>{{ L('Medicine (EGP per head per month on feed)', 'الأدوية (جنيه للرأس شهرياً على العلف)') }}</span>
                    <PlanInput kind="num" :min="0" :model-value="t.med" :disabled="ro" data-field="med" @commit="doc.set(`types.${i}.med`, $event)" /></label>
                <label class="fld"><span>{{ L('Mortality over the whole cycle (%)', 'النفوق خلال الدورة كاملة (%)') }}</span>
                    <PlanInput kind="num" :model-value="t.mort" :disabled="ro" data-field="mort" @commit="setMort(i, $event)" /></label>
                <label class="fld"><span>{{ L('When the deaths happen', 'متى يحدث النفوق') }}</span>
                    <select class="sel" :value="whenOf(t)" :disabled="ro" data-field="mortWhen" @change="setWhen(i, $event)">
                        <option v-for="[v, l] in MORT_WHEN" :key="v" :value="v">{{ l }}</option>
                    </select></label>
            </div>
        </div>
    </div>
</template>
