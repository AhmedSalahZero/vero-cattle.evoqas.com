<script setup>
/**
 * Fields/SettlementEditor.vue — the settlement popup of an opening balance: when does this balance turn into cash? (V8 obSchedOpen)
 * Component Plan
 *  1. Props   — title, amount (the balance), months (plan months), schedule (saved one or the suggestion), isSuggested, dateLabel (day before the plan)
 *  2. Actions — choose how (one month / equally / % and days / month by month) · fill the fields · Save · Use the suggestion · Cancel
 *  3. Content — mode select · fields of the chosen mode · the balance
 *  4. Filters — none
 *  5. Permissions — the popup opens only for users who can edit
 *  6. Mobile/RTL — the month list scrolls; numbers stay left-to-right
 * The server works out how much is settled inside the plan after Save; this popup only collects the schedule.
 */
import { reactive, computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import PlanInput from './PlanInput.vue'
import { SCHED_MODES, schedDraft, schedClean } from '../finEdit.js'
import { pfmt } from '../planFormat.js'

const props = defineProps({ title: String, amount: Number, months: Array, schedule: Object, dateLabel: String, ymLabel: Function })
const emit = defineEmits(['save', 'reset', 'cancel'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const d = reactive(schedDraft(props.schedule, props.months))
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const pct = (p) => Math.round((Number(p) || 0) * 100000) / 1000
const addRow = () => d.rows.push({ p: 0, d: 30 })
const delRow = (i) => { d.rows.splice(i, 1); if (!d.rows.length) d.rows.push({ p: 1, d: 30 }) }
const setA = (ym, v) => { if (v) d.a[ym] = v; else delete d.a[ym] }
const save = () => emit('save', schedClean(d))
</script>

<template>
    <div class="modal-backdrop" data-part="settle-modal" @click.self="emit('cancel')">
        <div class="modal" role="dialog">
            <h3 style="margin:0 0 2px">{{ L('Settlement', 'التسوية') }}: {{ title }}</h3>
            <p class="small mute" style="margin:0 0 10px">{{ L('When does this balance turn into cash?', 'متى يتحول هذا الرصيد إلى نقد؟') }} · {{ L('Balance', 'الرصيد') }} <b>{{ pfmt(amount, 0, lang) }}</b> EGP</p>
            <label class="small">{{ L('How', 'كيف') }}</label>
            <select v-model="d.mode" class="sel" data-field="mode" style="width:100%;margin-bottom:10px">
                <option v-for="(n, k) in SCHED_MODES" :key="k" :value="k">{{ L(n[0], n[1]) }}</option>
            </select>
            <div v-if="d.mode === 'one'" data-part="mode-one">
                <label class="small">{{ L('Month', 'الشهر') }}</label>
                <select v-model="d.m" class="sel" data-field="m"><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select>
            </div>
            <div v-else-if="d.mode === 'equal'" class="row" style="gap:12px" data-part="mode-equal">
                <div><label class="small">{{ L('First month', 'أول شهر') }}</label><br>
                    <select v-model="d.m" class="sel" data-field="m"><option v-for="ym in months" :key="ym" :value="ym">{{ ymLabel(ym) }}</option></select></div>
                <div><label class="small">{{ L('Number of months', 'عدد الأشهر') }}</label><br>
                    <PlanInput kind="int" :min="1" :max="240" :model-value="d.n" data-field="n" @commit="d.n = $event" /></div>
            </div>
            <div v-else-if="d.mode === 'pct'" data-part="mode-pct">
                <p class="small mute">{{ L('Days are counted from', 'تُحسب الأيام من') }} {{ dateLabel }}.</p>
                <div v-for="(r, i) in d.rows" :key="i" class="row" style="gap:8px;align-items:center;margin-bottom:6px" data-row="share">
                    <label class="fld" style="margin:0"><span>{{ L('% of the balance', '٪ من الرصيد') }}</span><PlanInput kind="num" :min="0" :max="100" :model-value="pct(r.p)" data-field="share-p" @commit="r.p = $event / 100" /></label>
                    <label class="fld" style="margin:0"><span>{{ L('Days after the date', 'أيام بعد التاريخ') }}</span><PlanInput kind="int" :min="0" :max="3650" :model-value="Number(r.d) || 0" data-field="share-d" @commit="r.d = $event" /></label>
                    <button class="btn btn-line sm" type="button" data-act="remove-line" @click="delRow(i)">✕</button>
                </div>
                <button class="btn btn-line sm" type="button" data-act="add-line" @click="addRow">+ {{ L('Add a line', 'إضافة سطر') }}</button>
            </div>
            <div v-else data-part="mode-months">
                <p class="small mute">{{ L('Type the amount settled in each month.', 'اكتب المبلغ المسدد في كل شهر.') }}</p>
                <div style="max-height:44vh;overflow:auto"><table><tbody>
                    <tr v-for="ym in months" :key="ym"><td>{{ ymLabel(ym) }}</td><td><PlanInput kind="num" :min="0" :model-value="d.a[ym] || ''" :data-month="ym" @commit="setA(ym, $event)" /></td></tr>
                </tbody></table></div>
            </div>
            <div class="row" style="justify-content:flex-end;gap:8px;margin-top:14px">
                <button class="btn btn-line" type="button" data-act="cancel" @click="emit('cancel')">{{ L('Cancel', 'إلغاء') }}</button>
                <button class="btn btn-line" type="button" data-act="reset" @click="emit('reset')">{{ L('Use the suggestion', 'استخدم المقترح') }}</button>
                <button class="btn" type="button" data-act="save" @click="save">{{ L('Save', 'حفظ') }}</button>
            </div>
        </div>
    </div>
</template>
