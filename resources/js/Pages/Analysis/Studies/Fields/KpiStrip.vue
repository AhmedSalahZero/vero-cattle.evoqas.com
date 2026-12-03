<script setup>
/**
 * Fields/KpiStrip.vue — the whole-plan figures above steps 11 and 12 (V8 finKpi)
 * Component Plan
 *  1. Props   — kpi {rev, ebitda, ni, closeCash, minCash, minIdx, peakNeed, peakIdx, balanced} from the server, months, scenario name
 *  2. Actions — none
 *  3. Content — six tiles: revenue, EBITDA, net income, closing cash (with the lowest month), peak funding need, balance-sheet check
 *  4. Filters — none
 *  5. Permissions — none
 *  6. Mobile/RTL — tiles wrap
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import { pfmt } from '../planFormat.js'

const props = defineProps({ kpi: Object, months: Array })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const m2 = (v) => pfmt((v || 0) / 1e6, 2, lang.value)
const ymLabel = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }
const pctRev = computed(() => (props.kpi?.rev ? pfmt(props.kpi.ebitda / props.kpi.rev * 100, 0, lang.value) + '%' : ''))
</script>

<template>
    <div v-if="kpi" class="tiles" data-part="kpi">
        <div class="tile" data-tile="rev"><span>{{ L('Revenue, whole plan', 'الإيرادات، الخطة كلها') }}</span><b>{{ m2(kpi.rev) }}</b><span>{{ L('EGP m', 'مليون جنيه') }}</span></div>
        <div class="tile" data-tile="ebitda"><span>{{ L('EBITDA, whole plan', 'الأرباح قبل الفوائد والضريبة والإهلاك') }}</span><b>{{ m2(kpi.ebitda) }}</b><span>{{ pctRev }} {{ pctRev ? L('of revenue', 'من الإيرادات') : '' }}</span></div>
        <div class="tile" data-tile="ni"><span>{{ L('Net income, whole plan', 'صافي الدخل، الخطة كلها') }}</span><b>{{ m2(kpi.ni) }}</b><span>{{ L('after depreciation, interest and tax', 'بعد الإهلاك والفوائد والضريبة') }}</span></div>
        <div class="tile" data-tile="cash"><span>{{ L('Closing cash', 'النقد الختامي') }}</span><b>{{ m2(kpi.closeCash) }}</b><span>{{ L('lowest ', 'الأقل ') }}{{ m2(kpi.minCash) }} {{ L('in ', 'في ') }}{{ ymLabel(months?.[kpi.minIdx]) }}</span></div>
        <div class="tile" :class="kpi.peakNeed > 0 ? 'warn' : 'ok'" data-tile="peak"><span>{{ L('Peak funding need', 'ذروة الحاجة للتمويل') }}</span><b>{{ m2(kpi.peakNeed) }}</b><span>{{ kpi.peakIdx >= 0 ? L('in ', 'في ') + ymLabel(months?.[kpi.peakIdx]) : L('cash covers the plan', 'النقد يغطي الخطة') }}</span></div>
        <div class="tile" :class="kpi.balanced ? 'ok' : 'warn'" data-tile="check"><span>{{ L('Balance sheet check', 'فحص الميزانية') }}</span><b>{{ kpi.balanced ? L('Balances', 'متوازنة') : L('Out of balance', 'غير متوازنة') }}</b><span>{{ L('every month', 'كل شهر') }}</span></div>
    </div>
</template>
