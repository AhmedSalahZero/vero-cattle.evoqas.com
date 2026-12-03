<script setup>
/**
 * Steps/Assumptions.vue — step 1 (port of V8 fcAssump)
 * Component Plan
 *  1. Props   — doc (the usePlanDoc object), canEdit
 *  2. Actions — edit pen capacity and payment days · tick a type in/out of the plan · purchase weight · cycle (re-fits the feeding phases) ·
 *               add / remove a type · edit the scenario drivers · go to steps 2 / price tables
 *  3. Content — pen and payment terms · cattle types table · price-change note · scenarios table (5 levers × Low/Base/High) · basis
 *  4. Filters — none
 *  5. Permissions — fields are disabled when the user may only view
 *  6. Mobile/RTL — tables scroll sideways; labels follow the page language; numbers stay left-to-right
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import PlanInput from '../Fields/PlanInput.vue'
import { basisLines } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean })
const emit = defineEmits(['go'])
const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

const plan = computed(() => props.doc.plan.value)
const ro = computed(() => !props.canEdit)
const LEVERS = [['sell', 'Sale price %', 'سعر البيع %'], ['buy', 'Purchase price %', 'سعر الشراء %'], ['feed', 'Feed price %', 'سعر العلف %'], ['adg', 'Daily gain %', 'الزيادة اليومية %'], ['mort', 'Mortality (points)', 'النفوق (نقاط)']]
const GROW = [['sell', 'Sale price', 'سعر البيع'], ['buy', 'Purchase price', 'سعر الشراء'], ['feed', 'Feed price', 'سعر العلف']]

const cycleOf = (t) => (t.phases || []).reduce((s, p) => s + (Number(p.m) || 0), 0)
const noPrices = (t) => !(Number(t.buyPpk) > 0) || !(Number(t.sellPpk) > 0)

const newName = ref('')
const addError = ref('')
const adding = ref(false)
async function add() {
    const name = newName.value.trim().replace(/\s+/g, ' ')
    addError.value = ''
    if (!name) return
    if (plan.value.types.some((t) => t.name.toLowerCase() === name.toLowerCase())) { addError.value = L('This type is already in the list.', 'هذا النوع موجود بالفعل في القائمة.'); return }
    adding.value = true
    try {
        const spec = await props.doc.addType(name)
        if (!plan.value.open.some((o) => o.type === spec.name)) { plan.value.open.push({ type: spec.name, head: 0, w: spec.w0, fed: 0, cost: 0 }); props.doc.touch() }
        newName.value = ''
    } catch (e) { addError.value = e?.response?.data?.message || L('The type could not be added.', 'تعذّرت إضافة النوع.') } finally { adding.value = false }
}
function remove(i) {
    const name = plan.value.types[i].name
    plan.value.types.splice(i, 1)
    plan.value.open = plan.value.open.filter((o) => o.type !== name)
    props.doc.touch()
}
async function setCycle(i, v) { await props.doc.setCycle(i, v) }

// the basis: each type's own lines first, then the general lines once
const basis = computed(() => {
    const out = []
    for (const t of plan.value.types) for (const [k, raw] of (t.basis || []).entries()) {
        const line = typeof raw === 'string' ? raw : ((isRtl.value ? (raw?.ar || raw?.en) : (raw?.en || raw?.ar)) || '')
        if (!line) continue
        const text = k === 0 || /^(Mortality|النفوق)/.test(line) ? `${t.name}: ${line}` : line
        if (!out.includes(text)) out.push(text)
    }
    for (const b of basisLines(plan.value, isRtl.value)) if (!out.includes(b)) out.push(b)
    return out
})
</script>

<template>
    <div v-if="plan" data-part="assumptions">
        <div class="card" data-part="pen-terms">
            <h4>{{ L('Pen and payment terms', 'الحظائر وشروط السداد') }}</h4>
            <div class="row" style="gap:16px;flex-wrap:wrap">
                <label class="fld"><span>{{ L('Pen capacity (head)', 'سعة الحظائر (رأس)') }}</span>
                    <PlanInput kind="int" :min="0" :model-value="plan.capacity" :disabled="ro" data-field="capacity" @commit="doc.set('capacity', $event)" /></label>
                <label class="fld"><span>{{ L('Customers pay after (days)', 'العملاء يسددون بعد (يوم)') }}</span>
                    <PlanInput kind="int" :min="0" :max="365" :model-value="plan.custDays" :disabled="ro" data-field="custDays" @commit="doc.set('custDays', $event)" /></label>
                <label class="fld"><span>{{ L('We pay suppliers after (days)', 'نسدد للموردين بعد (يوم)') }}</span>
                    <PlanInput kind="int" :min="0" :max="365" :model-value="plan.suppDays" :disabled="ro" data-field="suppDays" @commit="doc.set('suppDays', $event)" /></label>
            </div>
        </div>

        <div class="card" data-part="types">
            <h4>{{ L('Cattle types', 'أنواع المواشي') }}</h4>
            <div class="tw nomax"><table>
                <thead><tr><th>{{ L('Type', 'النوع') }}</th><th>{{ L('In the plan', 'ضمن الخطة') }}</th><th>{{ L('Purchase weight (kg)', 'وزن الشراء (كجم)') }}</th><th>{{ L('Cycle (months)', 'الدورة (شهر)') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="(t, i) in plan.types" :key="t.name" :data-type="t.name">
                        <td style="min-width:240px">{{ t.name }} <span v-if="noPrices(t)" class="badge b-amber" data-part="no-prices">{{ L('prices missing', 'الأسعار ناقصة') }}</span></td>
                        <td><input type="checkbox" data-field="active" :checked="t.active" :disabled="ro" @change="doc.set(`types.${i}.active`, $event.target.checked)" /></td>
                        <td><PlanInput kind="num" :min="1" :model-value="t.w0" :disabled="ro" data-field="w0" @commit="doc.set(`types.${i}.w0`, $event)" /></td>
                        <td><PlanInput kind="int" :min="1" :max="60" :model-value="cycleOf(t)" :disabled="ro" data-field="cycle" @commit="setCycle(i, $event)" /></td>
                        <td><button v-if="canEdit" class="btn btn-line sm" type="button" data-act="remove" @click="remove(i)">{{ L('Remove', 'حذف') }}</button></td>
                    </tr>
                    <tr v-if="!plan.types.length"><td colspan="5" class="mute small">{{ L('No cattle types yet. Add one below.', 'لا توجد أنواع بعد. أضف نوعاً أدناه.') }}</td></tr>
                </tbody>
            </table></div>
            <div v-if="canEdit" class="row mt3" style="gap:8px;align-items:center;flex-wrap:wrap">
                <input dir="auto" class="in" style="width:min(100%,420px);min-width:260px;text-align:start" list="known-types" data-field="new-type" v-model="newName" :placeholder="L('Cattle type', 'نوع الماشية')" @keydown.enter="add" />
                <datalist id="known-types"><option v-for="k in doc.knownTypes.value" :key="k" :value="k" /></datalist>
                <button class="btn btn-line sm" type="button" data-act="add-type" :disabled="adding" @click="add">{{ L('Add type', 'إضافة نوع') }}</button>
                <span v-if="!doc.knownTypes.value.length" class="small mute" data-part="no-known">{{ L('No uploaded data to suggest from: type the name of the cattle type.', 'لا توجد بيانات مرفوعة للاقتراح منها: اكتب اسم نوع الماشية.') }}</span>
                <span v-if="addError" class="small" style="color:var(--bad)" data-part="add-error">{{ addError }}</span>
            </div>
        </div>

        <div class="card" data-part="growth">
            <h4>{{ L('Price changes from the second year', 'تغيّر الأسعار من السنة الثانية') }}</h4>
            <p class="small mute">{{ L('Yearly change in %. The first year uses the prices typed in the price tables; from the second year each month is the same month a year earlier plus this change.', 'التغيّر السنوي بالنسبة المئوية. السنة الأولى تستخدم الأسعار المكتوبة في جداول الأسعار؛ ومن السنة الثانية كل شهر هو نفس الشهر قبل سنة مضافاً إليه هذا التغيّر.') }}</p>
            <div class="row" style="gap:16px;flex-wrap:wrap">
                <label v-for="[k, en, ar] in GROW" :key="k" class="fld"><span>{{ L(en, ar) }} %</span>
                    <PlanInput kind="num" :min="-100" :max="500" :model-value="plan.growth[k]" :disabled="ro" :data-field="`growth-${k}`" @commit="doc.set(`growth.${k}`, $event)" /></label>
            </div>
            <div class="row small mt3" style="gap:12px">
                <a href="#" data-go="buy" @click.prevent="emit('go', 'buy')">{{ L('Purchase prices →', 'أسعار الشراء ←') }}</a>
                <a href="#" data-go="price" @click.prevent="emit('go', 'price')">{{ L('Selling prices →', 'أسعار البيع ←') }}</a>
                <a href="#" data-go="stock" @click.prevent="emit('go', 'stock')">{{ L('Feed prices →', 'أسعار العلف ←') }}</a>
            </div>
        </div>

        <div class="card" data-part="scenarios">
            <h4>{{ L('Scenarios', 'السيناريوهات') }}</h4>
            <div class="tw nomax"><table>
                <thead><tr><th></th><th>{{ L('Low', 'منخفض') }}</th><th>{{ L('Base', 'أساسي') }}</th><th>{{ L('High', 'مرتفع') }}</th></tr></thead>
                <tbody>
                    <tr v-for="[k, en, ar] in LEVERS" :key="k" :data-lever="k">
                        <td>{{ L(en, ar) }}</td>
                        <td><PlanInput kind="num" :min="-100" :max="500" :model-value="plan.scenarios.low[k]" :disabled="ro" :data-field="`low-${k}`" @commit="doc.set(`scenarios.low.${k}`, $event)" /></td>
                        <td class="mute" data-part="base-zero">0</td>
                        <td><PlanInput kind="num" :min="-100" :max="500" :model-value="plan.scenarios.high[k]" :disabled="ro" :data-field="`high-${k}`" @commit="doc.set(`scenarios.high.${k}`, $event)" /></td>
                    </tr>
                </tbody>
            </table></div>
        </div>

        <div v-if="basis.length" class="card" data-part="basis">
            <h4>{{ L('How the starting figures were worked out', 'كيف حُسبت الأرقام الابتدائية') }}</h4>
            <ul class="note"><li v-for="(b, i) in basis" :key="i" class="small">{{ b }}</li></ul>
        </div>
    </div>
</template>
