<script setup>
/**
 * Fields/ScheduleEditor.vue — a customized payment schedule: lines of "share of the amount, days after the first day of the month"
 * Component Plan
 *  1. Props   — rows [{p: 0–1, d: days}], disabled
 *  2. Actions — type share % and days · add a line · remove a line (the last one stays)
 *  3. Content — one row per line, the total share with a warning when it is not 100%
 *  4. Filters — none
 *  5. Permissions — inputs disabled when the user may only view
 *  6. Mobile/RTL — rows wrap; numbers stay left-to-right
 * The share is kept as a fraction (0.4 = 40%) as in V8; it is shown and typed as a percent.
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import PlanInput from './PlanInput.vue'
import { shareTotal, addShare } from '../finEdit.js'

const props = defineProps({ rows: Array, disabled: Boolean })
const emit = defineEmits(['change'])
const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const total = computed(() => shareTotal(props.rows))
const pctOf = (r) => Math.round((Number(r.p) || 0) * 10000) / 100
function setP(r, v) { r.p = v / 100; emit('change') }
function setD(r, v) { r.d = v; emit('change') }
function add() { addShare(props.rows); emit('change') }
function remove(i) { props.rows.splice(i, 1); emit('change') }
</script>

<template>
    <div data-part="schedule">
        <div v-for="(r, i) in rows" :key="i" class="row" style="gap:8px;align-items:center;margin-bottom:6px" data-row="share">
            <label class="fld" style="margin:0"><span>{{ L('Share %', 'النسبة ٪') }}</span>
                <PlanInput kind="num" :min="0" :max="100" :model-value="pctOf(r)" :disabled="disabled" data-field="share-p" @commit="setP(r, $event)" /></label>
            <label class="fld" style="margin:0"><span>{{ L('Days after the 1st', 'الأيام بعد اليوم 1') }}</span>
                <PlanInput kind="int" :min="0" :max="720" :model-value="Number(r.d) || 0" :disabled="disabled" data-field="share-d" @commit="setD(r, $event)" /></label>
            <button v-if="!disabled && rows.length > 1" class="btn btn-line sm" type="button" data-act="remove-share" @click="remove(i)">✕</button>
        </div>
        <div class="row" style="gap:8px;align-items:center">
            <button v-if="!disabled" class="btn btn-line sm" type="button" data-act="add-share" @click="add">+ {{ L('Add a line', 'إضافة سطر') }}</button>
            <span class="small" :class="total === 100 ? 'mute' : 'neg'" data-part="share-total">{{ L('Total', 'الإجمالي') }}: {{ total }}%<template v-if="total !== 100"> — {{ L('should be 100%', 'يجب أن يكون 100٪') }}</template></span>
        </div>
    </div>
</template>
