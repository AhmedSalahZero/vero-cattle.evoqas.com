<script setup>
/**
 * Analysis/Studies/Shared.vue — a Financial Study opened through a share link (phase F8)
 * ─────────────────────────────────────────────────────────────────
 * 📌 METHODOLOGY REFERENCE: StudyShareLinkLifecycle (#69). Read-only by construction: the page loads figures through
 * the shared.* addresses (GET only), passes can-edit = false to every step, and has no plan bar, no toolbar and no save.
 * Nobody is signed in here: no menu, no company name, no other studies.
 *
 * Component Plan
 *  1. Props     — gone (the link does not work), token, study{name,start_ym,end_ym,months,scenario},
 *                 sections['fc'|'fp'|'var'], allowPrint, expiresOn
 *  2. Actions   — move between the pages the link allows · refresh the figures · switch language · print (only when the owner allowed it)
 *  3. Content   — the study name and period · the pages of the allowed parts (steps 1–7, steps 8–13, Variance)
 *                 · the same step screens the owner sees, with every input locked · the last valid day
 *                 · for a link that does not work: one plain message, the same for expired, deleted and wrong links
 *  4. Filters   — none
 *  5. Permissions — none: the link is the key. Parts the link does not include are not offered (and the server refuses them)
 *  6. Mobile/RTL — the page tabs scroll sideways; logical alignment; the page language is the viewer's own choice
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { useLocale } from '@/Composables/useLocale'
import { STEPS, EXTRA } from './steps.js'
import { usePlanDoc } from './usePlanDoc.js'
import { useFinDoc } from './useFinDoc.js'
import { useVarDoc } from './useVarDoc.js'
import Assumptions from './Steps/Assumptions.vue'
import PurchasePlan from './Steps/PurchasePlan.vue'
import FeedStock from './Steps/FeedStock.vue'
import FeedingHealth from './Steps/FeedingHealth.vue'
import HerdFlow from './Steps/HerdFlow.vue'
import SellingPrices from './Steps/SellingPrices.vue'
import SalesCostOfSales from './Steps/SalesCostOfSales.vue'
import Manpower from './Steps/Manpower.vue'
import Expenses from './Steps/Expenses.vue'
import CapexAssets from './Steps/CapexAssets.vue'
import OpeningBalance from './Steps/OpeningBalance.vue'
import Statements from './Steps/Statements.vue'
import ScenariosSummary from './Steps/ScenariosSummary.vue'
import Variance from './Steps/Variance.vue'

const props = defineProps({
    gone:       { type: Boolean, default: false },
    token:      { type: String, default: '' },
    study:      { type: Object, default: () => ({}) },
    sections:   { type: Array, default: () => [] },
    allowPrint: { type: Boolean, default: false },
    expiresOn:  { type: String, default: '' },
})

const { isRtl, locale, toggle } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const ymLabel = (ym) => {
    if (!ym) return '—'
    const [y, m] = ym.split('-').map(Number)
    return new Intl.DateTimeFormat(lang.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1)))
}
const dayLabel = (d) => (d ? new Intl.DateTimeFormat(lang.value, { dateStyle: 'medium' }).format(new Date(`${d}T12:00:00`)) : '—')
const SCEN = { low: { en: 'Low', ar: 'منخفض' }, base: { en: 'Base', ar: 'أساسي' }, high: { en: 'High', ar: 'مرتفع' } }
const scenText = (k) => (SCEN[k] ? L(SCEN[k].en, SCEN[k].ar) : k)

// ── The pages this link allows ────────────────────────────────────
const has = (k) => props.sections.includes(k)
const pages = computed(() => [
    ...STEPS.filter((s) => (s.n <= 7 ? has('fc') : has('fp'))),
    ...(has('var') ? EXTRA.filter((e) => e.key === 'var') : []),
])
const first = () => {
    const want = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('step') : null
    return pages.value.find((p) => p.key === want)?.key ?? pages.value[0]?.key ?? null
}
const current = ref(first())
function go(key) {
    if (!pages.value.some((p) => p.key === key)) return   // a step the link does not include
    current.value = key
    try { window.history.replaceState(window.history.state, '', `${window.location.pathname}?step=${key}`) } catch (e) { /* no history API */ }
}
const open = computed(() => pages.value.find((p) => p.key === current.value) || null)
const nameOf = (s) => L(s.en, s.ar)
const accent = computed(() => {
    const i = STEPS.findIndex((s) => s.key === current.value)
    if (i >= 0) return ''   // all 13 steps share one colour: they are one study, not two tabs
    return ''
})

// ── The three documents, each loaded the first time one of its pages opens ──
const ctx = { token: props.token }
const doc = usePlanDoc(ctx, false)
const fdoc = useFinDoc(ctx, false)
const vdoc = useVarDoc(ctx, false)

const usesPlan = computed(() => ['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales'].includes(current.value))
const usesFin = computed(() => ['man', 'exp', 'cap', 'open', 'stm', 'sum'].includes(current.value))
const PARTS = { stock: ['stock'], feed: ['feed'], flow: ['flow'], sales: ['sales'] }
const FIN_PARTS = { open: ['open', 'fund'], stm: ['stm'], sum: ['sum'] }
let planLoaded = false
let finLoaded = false
let varLoaded = false
function ensure() {
    if (props.gone) return
    doc.setParts(usesPlan.value ? (PARTS[current.value] || []) : [])
    fdoc.setParts(usesFin.value ? (FIN_PARTS[current.value] || [current.value]) : [])
    if (usesPlan.value && !planLoaded) { planLoaded = true; doc.load() }
    if (usesFin.value && !finLoaded) { finLoaded = true; fdoc.load() }
    if (current.value === 'var' && !varLoaded) { varLoaded = true; vdoc.load() }
}
ensure()
watch(current, ensure)
onBeforeUnmount(() => { doc.stop(); fdoc.stop(); vdoc.stop() })

// the owner may have changed the study since this page opened: load the open page's figures again
async function refresh() {
    const jobs = []
    if (planLoaded) jobs.push(doc.reload())
    if (finLoaded) jobs.push(fdoc.reload())
    if (varLoaded) jobs.push(vdoc.reload())
    await Promise.all(jobs)
}

// a figure request answered "gone" (the link was deleted or ran out while the page was open) → the same plain message
const linkEnded = computed(() => [doc.error.value, fdoc.error.value, vdoc.error.value].some((m) => m === ENDED))
const ENDED = 'This link has expired or was removed.'
const isGone = computed(() => props.gone || linkEnded.value)

const printPage = () => window.print()
</script>

<template>
    <Head :title="gone ? L('Link expired', 'الرابط منتهٍ') : study.name" />

    <div :class="{ 'sh-noprint': !allowPrint }" data-part="shared-root">
        <header class="top">
            <div class="wrap">
                <div class="brand">
                    <span class="logo">FS</span>
                    <span>{{ L('Financial Study', 'دراسة مالية') }}</span>
                </div>
                <div class="topr">
                    <button class="btn btn-ghost" type="button" data-act="lang" :title="L('العربية', 'English')" @click="toggle">{{ locale === 'en' ? 'ع' : 'EN' }}</button>
                </div>
            </div>
        </header>

        <main class="wrap page">
            <!-- A link that does not work. One message for every reason, so an outsider learns nothing. -->
            <div v-if="isGone" class="card" data-part="gone" style="max-width:560px;margin:60px auto;text-align:center">
                <h3 class="mb2">{{ L('This link has expired or was removed', 'انتهت صلاحية هذا الرابط أو تمت إزالته') }}</h3>
                <p class="mute mb0">{{ L('Please ask the sender for a new one.', 'يرجى طلب رابط جديد من المرسل.') }}</p>
            </div>

            <template v-else>
                <div class="pagehead">
                    <div>
                        <h2 data-part="name">{{ study.name }}</h2>
                        <p class="lead mb0" data-part="lead">
                            {{ ymLabel(study.start_ym) }} – {{ ymLabel(study.end_ym) }} · {{ scenText(study.scenario) }} {{ L('scenario', 'سيناريو') }} · EGP
                        </p>
                    </div>
                    <div class="actions sh-hide-print">
                        <button class="btn btn-line" type="button" data-act="refresh" @click="refresh">{{ L('Refresh figures', 'تحديث الأرقام') }}</button>
                        <button v-if="allowPrint" class="btn btn-line" type="button" data-act="print" @click="printPage">{{ L('Print', 'طباعة') }}</button>
                    </div>
                </div>

                <div class="note mb2" data-part="live-note">
                    {{ L('You are viewing this study read-only, as it stands now. The figures update when its owner changes the plan.',
                         'تعرض هذه الدراسة للقراءة فقط كما هي الآن. تتغير الأرقام عندما يعدّل صاحبها الخطة.') }}
                    <span class="mute" data-part="expires">{{ L('This link works until', 'يعمل هذا الرابط حتى') }} {{ dayLabel(expiresOn) }}.</span>
                </div>

                <div :class="accent" data-part="section" :data-accent="accent">
                    <div class="subtabs" role="tablist" data-part="steps" :aria-label="L('Pages of the study', 'صفحات الدراسة')">
                        <button v-for="p in pages" :key="p.key" type="button" role="tab" :class="{ on: current === p.key }" :data-step="p.key"
                                :aria-selected="current === p.key" :style="p.key === 'var' ? 'margin-inline-start:12px' : ''" @click="go(p.key)">
                            <template v-if="p.n">{{ p.n }}. </template>{{ nameOf(p) }}
                        </button>
                    </div>

                    <div v-if="open && usesPlan" data-part="page" :data-open="open.key">
                        <h3 class="mb2">{{ open.n }}. {{ nameOf(open) }}</h3>
                        <div v-if="doc.error.value && !isGone" class="note mb2" data-part="plan-error">{{ doc.error.value }}</div>
                        <div v-if="doc.loading.value && !doc.plan.value" class="mute" data-part="plan-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
                        <template v-else-if="doc.plan.value">
                            <Assumptions v-if="current === 'assump'" :doc="doc" :can-edit="false" @go="go" />
                            <PurchasePlan v-else-if="current === 'buy'" :doc="doc" :can-edit="false" />
                            <FeedStock v-else-if="current === 'stock'" :doc="doc" :can-edit="false" />
                            <FeedingHealth v-else-if="current === 'feed'" :doc="doc" :can-edit="false" @go="go" />
                            <HerdFlow v-else-if="current === 'flow'" :doc="doc" :can-edit="false" @go="go" />
                            <SellingPrices v-else-if="current === 'price'" :doc="doc" :can-edit="false" />
                            <SalesCostOfSales v-else :doc="doc" :can-edit="false" @go="go" />
                        </template>
                    </div>

                    <div v-else-if="open && usesFin" data-part="page" :data-open="open.key">
                        <h3 class="mb2">{{ open.n }}. {{ nameOf(open) }}</h3>
                        <div v-if="fdoc.error.value && !isGone" class="note mb2" data-part="fin-error">{{ fdoc.error.value }}</div>
                        <div v-if="fdoc.loading.value && !fdoc.fin.value" class="mute" data-part="fin-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
                        <template v-else-if="fdoc.fin.value">
                            <Manpower v-if="current === 'man'" :doc="fdoc" :can-edit="false" />
                            <Expenses v-else-if="current === 'exp'" :doc="fdoc" :can-edit="false" />
                            <CapexAssets v-else-if="current === 'cap'" :doc="fdoc" :can-edit="false" />
                            <OpeningBalance v-else-if="current === 'open'" :doc="fdoc" :can-edit="false" />
                            <Statements v-else-if="current === 'stm'" :doc="fdoc" :can-edit="false" />
                            <ScenariosSummary v-else :doc="fdoc" :can-edit="false" />
                        </template>
                    </div>

                    <div v-else-if="open && open.key === 'var'" data-part="page" data-open="var">
                        <h3 class="mb2">{{ nameOf(open) }}</h3>
                        <div v-if="vdoc.error.value && !isGone" class="note mb2" data-part="var-error">{{ vdoc.error.value }}</div>
                        <div v-if="vdoc.loading.value && !vdoc.doc.value" class="mute" data-part="var-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
                        <Variance v-else-if="vdoc.doc.value" :doc="vdoc" :can-edit="false" :scenario="study.scenario" :can-print="allowPrint" />
                    </div>
                </div>

                <p v-if="!allowPrint" class="small mute sh-print-msg" data-part="print-off">{{ L('Printing is switched off for this link.', 'الطباعة غير متاحة لهذا الرابط.') }}</p>
            </template>
        </main>
    </div>
</template>

<style>
/* A link that does not allow printing prints a note instead of the figures. (A courtesy, not a lock: what is on the screen can still be copied.) */
.sh-print-msg { display: none; }
@media print {
    .sh-hide-print { display: none !important; }
    .sh-noprint main > :not(.sh-print-msg) { display: none !important; }
    .sh-noprint .sh-print-msg { display: block !important; font-size: 16px; margin-top: 40px; }
}
</style>
