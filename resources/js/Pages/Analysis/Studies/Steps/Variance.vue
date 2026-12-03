<script setup>
/**
 * Steps/Variance.vue — the Variance page: actual compared with plan (port of V8 viewVar)
 * Component Plan
 *  1. Props   — doc (the useVarDoc object), canEdit, scenario, canPrint (false on a share link that does not allow printing)
 *  2. Actions — switch between the three pages (income statement variance · actual figures · price and volume analysis) ·
 *               print · download the variance in Excel (F9; the saved figures, signed-in users only) · load the latest after a conflict
 *  3. Content — save status · sample-figures warning · the open page
 *  4. Filters — none here (each page has its own)
 *  5. Permissions — typing needs edit; everyone who can open the study sees the figures
 *  6. Mobile/RTL — the tabs scroll sideways; logical alignment
 * The plan scenario is the one in the plan bar above (it is the same plan). Variance = Actual minus Plan.
 */
import { ref, watch } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import VarianceIncome from './VarianceIncome.vue'
import VarianceActuals from './VarianceActuals.vue'
import VariancePriceVolume from './VariancePriceVolume.vue'

const props = defineProps({ doc: Object, canEdit: Boolean, scenario: { type: String, default: 'base' }, startSub: { type: String, default: 'is' }, canPrint: { type: Boolean, default: true } })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

const sub = ref(['is', 'act', 'an'].includes(props.startSub) ? props.startSub : 'is')
const PAGES = [['is', '1. Income statement variance', '١. انحراف قائمة الدخل'], ['act', '2. Actual figures', '٢. الأرقام الفعلية'], ['an', '3. Price and volume analysis', '٣. تحليل السعر والكمية']]
watch(sub, (k) => props.doc.setParts([k]), { immediate: true })

const printPage = () => window.print()
const xlsx = () => props.doc.download('book', locale.value === 'ar' ? 'ar' : 'en')
const SCEN = { low: ['Low', 'منخفض'], base: ['Base', 'أساسي'], high: ['High', 'مرتفع'] }
const scen = () => L(SCEN[props.scenario]?.[0] ?? props.scenario, SCEN[props.scenario]?.[1] ?? props.scenario)
const chip = { saved: ['b-green', 'Saved', 'محفوظ'], saving: ['b-amber', 'Saving…', 'جارٍ الحفظ…'], unsaved: ['b-amber', 'Not saved yet', 'لم يُحفظ بعد'], view: ['', 'View only', 'للعرض فقط'], conflict: ['b-red', 'Changed elsewhere', 'تغيّرت في مكان آخر'] }
</script>

<template>
    <div data-part="variance">
        <div class="row mb2" data-part="var-toolbar" style="align-items:center;flex-wrap:wrap;gap:8px">
            <span class="badge" :class="chip[doc.status.value]?.[0]" data-part="save-status">{{ L(chip[doc.status.value]?.[1], chip[doc.status.value]?.[2]) }}</span>
            <span class="small mute grow" data-part="lead">{{ L('Actual compared with the', 'الفعلي مقارناً بخطة السيناريو') }} {{ scen() }} {{ L('plan for the monthly meeting. Favorable means it helped profit or cash (more revenue, less cost); unfavorable means it hurt.', 'للاجتماع الشهري. المناسب يعني أنه ساعد الربح أو النقد (إيراد أكثر وتكلفة أقل) وغير المناسب يعني أنه أضرّ.') }}</span>
            <button v-if="doc.canFile" class="btn btn-line sm" type="button" data-act="xlsx" @click="xlsx">{{ L('Download in Excel', 'تحميل في Excel') }}</button>
            <button v-if="canPrint" class="btn btn-line sm" type="button" data-act="print" @click="printPage">{{ L('Print', 'طباعة') }}</button>
        </div>
        <div v-if="doc.status.value === 'conflict'" class="note mb2" data-part="conflict">
            {{ L('Someone else saved these figures after you opened them. Your last change was not saved.', 'حفظ شخص آخر هذه الأرقام بعد فتحك لها. لم يُحفظ آخر تغيير لك.') }}
            <button class="btn btn-line sm" type="button" data-act="reload" @click="doc.reload()">{{ L('Load the latest', 'تحميل الأحدث') }}</button>
        </div>
        <div v-if="doc.doc.value?.sample" class="note mb2" data-part="sample-note">
            <b>{{ L('Sample actual figures are loaded.', 'تم تحميل أرقام فعلية تجريبية.') }}</b>
            {{ L('They are invented for illustration, to show how the page works. Clear them on the Actual figures page before using real data.', 'هذه الأرقام مخترعة للتوضيح فقط لتبيّن كيف تعمل الصفحة. امسحها من صفحة الأرقام الفعلية قبل استخدام بيانات حقيقية.') }}
            <button class="btn btn-line sm" type="button" data-act="go-actual" style="margin-inline-start:6px" @click="sub = 'act'">{{ L('Actual figures', 'الأرقام الفعلية') }}</button>
        </div>

        <div class="subtabs" role="tablist" data-part="var-tabs">
            <button v-for="p in PAGES" :key="p[0]" type="button" role="tab" :class="{ on: sub === p[0] }" :data-sub="p[0]" :aria-selected="sub === p[0]" @click="sub = p[0]">{{ L(p[1], p[2]) }}</button>
        </div>

        <VarianceIncome v-if="sub === 'is'" :doc="doc" :can-edit="canEdit" @sub="sub = $event" />
        <VarianceActuals v-else-if="sub === 'act'" :doc="doc" :can-edit="canEdit" @sub="sub = $event" />
        <VariancePriceVolume v-else :doc="doc" :can-edit="canEdit" @sub="sub = $event" />
    </div>
</template>
