<script setup>
/**
 * Fields/VarGrid.vue — one variance table: plan, actual, variance and accumulated variance by month, or by year
 * Component Plan
 *  1. Props   — rows (from the server: id, label, lvl, good, tot, grp, d, plan[], act[], v[], acc[], yr[]), months[], view ('month'|'year'),
 *               open (map of opened totals), notes (map "line|month" → text)
 *  2. Actions — open / close a total (emits toggle)
 *  3. Content — line names with + / − for totals · month blocks (Plan | Actual | Variance | Accumulated) or year blocks
 *               (Full-year plan | Plan of months with actual | Actual | Variance | %) · a ✎ mark where a line note exists
 *  4. Filters — none
 *  5. Permissions — none (display only)
 *  6. Mobile/RTL — scrolls sideways, the line name column stays first; numbers stay left-to-right
 * Nothing is calculated here: every figure, including the year columns, comes from the server.
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import { pfmt } from '../planFormat.js'
import { rowName } from '../varLabels.js'

const props = defineProps({ rows: Array, months: Array, view: { type: String, default: 'month' }, open: Object, notes: Object })
const emit = defineEmits(['toggle'])
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const ymLabel = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const shown = computed(() => (props.rows || []).filter((r) => (!r.parent || props.open?.[r.parent]) && !r.empty))
const years = computed(() => (shown.value[0]?.yr || []).map((y) => y.y))

/** One figure: head rows show a decimal only when needed. */
function gf(v, d, signed) {
    if (v === null || v === undefined || !Number.isFinite(Number(v))) return ''
    const dec = d === 'h' ? (Math.abs(v - Math.round(v)) < 0.05 ? 0 : 1) : (d || 0)
    return (signed && v > 0 ? '+' : '') + pfmt(v, dec, lang.value)
}
/** Green when the variance helped profit, red when it hurt (the line says which direction is good). */
function eff(r, v) {
    if (v === null || v === undefined || !r.good || Math.abs(v) < 1e-9) return ''
    return v * r.good > 0 ? 'pos' : 'neg'
}
const rowClass = (r) => (r.tot === 2 ? 'tot' : r.tot ? 'sub' : '')
const note = (r, ym) => props.notes?.[`${r.id}|${ym}`] || ''
</script>

<template>
    <div class="tw nomax" style="overflow-x:auto" data-part="var-grid">
        <table v-if="view === 'month'">
            <thead>
                <tr>
                    <th rowspan="2" style="position:sticky;inset-inline-start:0;z-index:2;background:var(--card);min-width:260px">{{ L('Line', 'البند') }}</th>
                    <th v-for="m in months" :key="m" class="num" colspan="4" style="text-align:center;border-inline-start:2px solid var(--line-2)">{{ ymLabel(m) }}</th>
                </tr>
                <tr>
                    <template v-for="m in months" :key="m">
                        <th class="num" style="border-inline-start:2px solid var(--line-2)">{{ L('Plan', 'الخطة') }}</th><th class="num">{{ L('Actual', 'الفعلي') }}</th><th class="num">{{ L('Variance', 'الانحراف') }}</th><th class="num">{{ L('Accumulated', 'التراكمي') }}</th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in shown" :key="r.id" :class="rowClass(r)" :data-row="r.id">
                    <td class="nowrap" :style="{ position: 'sticky', insetInlineStart: 0, zIndex: 1, background: 'var(--row-bg,var(--card))', paddingInlineStart: (r.lvl ? 28 : 10) + 'px' }">
                        <button v-if="r.grp" type="button" class="btn btn-line sm" data-act="toggle" style="padding:0 6px;margin-inline-end:6px;min-width:22px"
                                :aria-label="L('Open or close', 'فتح أو إغلاق')" @click="emit('toggle', r.id)">{{ open?.[r.id] ? '−' : '+' }}</button>{{ rowName(r, isRtl) }}
                    </td>
                    <template v-for="(m, i) in months" :key="m">
                        <td class="num" style="border-inline-start:2px solid var(--line-2)">{{ gf(r.plan[i], r.d) }}</td>
                        <td class="num"><span v-if="r.act[i] === null" class="dim">-</span><template v-else>{{ gf(r.act[i], r.d) }}</template></td>
                        <td class="num" :class="eff(r, r.v[i])" data-cell="v">{{ gf(r.v[i], r.d, true) }}<span v-if="note(r, m)" :title="note(r, m)" data-mark="note" style="color:var(--k1);cursor:help"> ✎</span></td>
                        <td class="num" :class="eff(r, r.acc[i])" data-cell="acc">{{ gf(r.acc[i], r.d, true) }}</td>
                    </template>
                </tr>
            </tbody>
        </table>
        <table v-else>
            <thead>
                <tr>
                    <th rowspan="2" style="position:sticky;inset-inline-start:0;z-index:2;background:var(--card);min-width:260px">{{ L('Line', 'البند') }}</th>
                    <th v-for="y in years" :key="y" class="num" colspan="5" style="text-align:center">{{ y }}</th>
                </tr>
                <tr>
                    <template v-for="y in years" :key="y">
                        <th class="num">{{ L('Full-year plan', 'خطة السنة كاملة') }}</th><th class="num">{{ L('Plan, months with actual', 'الخطة، شهور بها فعلي') }}</th><th class="num">{{ L('Actual', 'الفعلي') }}</th><th class="num">{{ L('Variance', 'الانحراف') }}</th><th class="num">{{ L('Var %', 'الانحراف ٪') }}</th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in shown" :key="r.id" :class="rowClass(r)" :data-row="r.id">
                    <td class="nowrap" :style="{ position: 'sticky', insetInlineStart: 0, zIndex: 1, background: 'var(--row-bg,var(--card))', paddingInlineStart: (r.lvl ? 28 : 10) + 'px' }">
                        <button v-if="r.grp" type="button" class="btn btn-line sm" data-act="toggle" style="padding:0 6px;margin-inline-end:6px;min-width:22px"
                                :aria-label="L('Open or close', 'فتح أو إغلاق')" @click="emit('toggle', r.id)">{{ open?.[r.id] ? '−' : '+' }}</button>{{ rowName(r, isRtl) }}
                    </td>
                    <template v-for="y in r.yr" :key="y.y">
                        <td class="num" :class="y.fp === null ? 'dim' : ''">{{ gf(y.fp, r.d) }}</td>
                        <td class="num">{{ gf(y.pa, r.d) }}</td>
                        <td class="num">{{ gf(y.a, r.d) }}</td>
                        <td class="num" :class="eff(r, y.v)" data-cell="yv">{{ gf(y.v, r.d, true) }}</td>
                        <td class="num" :class="eff(r, y.v)">{{ y.pct === null ? '' : gf(y.pct, 1, true) + '%' }}</td>
                    </template>
                </tr>
            </tbody>
        </table>
    </div>
</template>
