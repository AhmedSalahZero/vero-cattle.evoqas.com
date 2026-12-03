<script setup>
/**
 * Analysis/Studies/Show.vue — one Financial Study: the frame
 * ─────────────────────────────────────────────────────────────────
 * Phase F0 builds the frame: the plan bar, the 13 numbered steps, Variance and Share.
 * Each step's screen is delivered by its own phase (see steps.js); until then the step
 * shows what it will hold, taken line by line from the V8 prototype, and says so plainly.
 *
 * Component Plan
 *  1. Props     — study{id,name,notes,status,scenario,start_ym,end_ym,months,docs}, step (the open page),
 *                 can{edit}, lengths[], company, multiple, launcherUrl
 *  2. Actions   — (F1–F3) steps 1 to 7 are live: they load the plan and save as the user types · back to the list · change scenario / first month / length (the plan bar) ·
 *                 move between the 13 steps, Variance and Share · (F9) export the study to Excel or open its Board pack from the Share page
 *  3. Content   — plan bar · numbered step list (13) + Variance + Share · the open page
 *  4. Filters   — none
 *  5. Permissions — the plan bar needs edit; everyone who can open the study sees every step
 *  6. Mobile/RTL — the step list scrolls sideways; text uses logical alignment; months follow the page language
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import { useLocale } from '@/Composables/useLocale'
import { STEPS, EXTRA, ALL_KEYS } from './steps.js'
import { usePlanDoc } from './usePlanDoc.js'
import { useFinDoc } from './useFinDoc.js'
import { useVarDoc } from './useVarDoc.js'
import FinToolbar from './FinToolbar.vue'
import PlanToolbar from './PlanToolbar.vue'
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
import SharePanel from './Fields/SharePanel.vue'
import ExportPanel from './Fields/ExportPanel.vue'

const props = defineProps({
    study:       Object,
    step:        { type: String, default: 'assump' },
    sub:         { type: String, default: 'is' },
    can:         { type: Object, default: () => ({}) },
    lengths:     { type: Array, default: () => [12, 18, 24, 36, 48, 60] },
    company:     Object,
    multiple:    Boolean,
    launcherUrl: String,
})

const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

const SCEN = { low: { en: 'Low', ar: 'منخفض' }, base: { en: 'Base', ar: 'أساسي' }, high: { en: 'High', ar: 'مرتفع' } }
const scenText = (k) => L(SCEN[k].en, SCEN[k].ar)

const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const ymLabel = (ym) => {
    if (!ym) return '—'
    const [y, m] = ym.split('-').map(Number)
    return new Intl.DateTimeFormat(lang.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1)))
}

// ── Which page is open ────────────────────────────────────────────
const current = ref(ALL_KEYS.includes(props.step) ? props.step : 'assump')
function go(key) {
    current.value = key
    // the address follows the page, so a reload or a copied address opens the same step
    try { window.history.replaceState(window.history.state, '', `${window.location.pathname}?step=${key}`) } catch (e) { /* no history API */ }
}

// the colour of the page: the 13 steps and Variance share the default colour, Share is cyan
const accent = computed(() => {
    const i = STEPS.findIndex((s) => s.key === current.value)
    if (i >= 0) return ''   // all 13 steps share one colour: they are one study, not two tabs
    return current.value === 'share' ? 'sec-ver' : ''
})
const open = computed(() => STEPS.find((s) => s.key === current.value) || EXTRA.find((s) => s.key === current.value))
const isStep = computed(() => STEPS.some((s) => s.key === current.value))
const stepIndex = computed(() => STEPS.findIndex((s) => s.key === current.value))
const prev = computed(() => (stepIndex.value > 0 ? STEPS[stepIndex.value - 1] : null))
const next = computed(() => (stepIndex.value >= 0 && stepIndex.value < STEPS.length - 1 ? STEPS[stepIndex.value + 1] : null))
const nameOf = (s) => L(s.en, s.ar)

// ── The plan (steps 1 and 2), loaded the first time one of them opens ──
const doc = usePlanDoc(props.study.id, !!props.can.edit)
const usesPlan = computed(() => ['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales'].includes(current.value))
// the pages that show more than the purchase figures ask the server for them
const PARTS = { stock: ['stock'], feed: ['feed'], flow: ['flow'], sales: ['sales'] }
watch(current, (k) => doc.setParts(PARTS[k] || []), { immediate: true })
let planLoaded = false
function ensurePlan() { if (!planLoaded && usesPlan.value) { planLoaded = true; doc.load() } }
ensurePlan()
watch(current, ensurePlan)
// the plan bar lives on the study; when it changes the server rewrites the plan's months, so load it again
watch(() => [props.study.start_ym, props.study.months, props.study.scenario], () => { if (planLoaded) doc.reload() })

// ── The finance document (steps 8–10), loaded the first time one of them opens ──
const fdoc = useFinDoc(props.study.id, !!props.can.edit)
const usesFin = computed(() => ['man', 'exp', 'cap', 'open', 'stm', 'sum'].includes(current.value))
const FIN_PARTS = { open: ['open', 'fund'], stm: ['stm'], sum: ['sum'] }
watch(current, (k) => fdoc.setParts(usesFin.value ? (FIN_PARTS[k] || [k]) : []), { immediate: true })
let finLoaded = false
function ensureFin() { if (!finLoaded && usesFin.value) { finLoaded = true; fdoc.load() } }
ensureFin()
watch(current, ensureFin)
// the finance figures depend on the plan's months and scenario too
watch(() => [props.study.start_ym, props.study.months, props.study.scenario], () => { if (finLoaded) fdoc.reload() })

// ── The variance document, loaded the first time the Variance page opens ──
const vdoc = useVarDoc(props.study.id, !!props.can.edit)
let varLoaded = false
// each time the page opens it first saves what is pending in the plan and finance documents, so the figures follow them
async function openVar() {
    if (current.value !== 'var') return
    if (planLoaded && doc.hasPending()) await doc.flush()
    if (finLoaded && fdoc.hasPending()) await fdoc.flush()
    if (varLoaded) { await vdoc.flush(); await vdoc.reload() } else { varLoaded = true; await vdoc.load() }
}
openVar()
watch(current, openVar)
// the variance compares with the plan, so a new start month, length or scenario means new figures
watch(() => [props.study.start_ym, props.study.months, props.study.scenario], () => { if (varLoaded) vdoc.reload() })
onBeforeUnmount(() => { doc.flush(); doc.stop(); fdoc.flush(); fdoc.stop(); vdoc.flush(); vdoc.stop() })

// ── The plan bar ──────────────────────────────────────────────────
async function saveBar(patch) {
    if (!props.can.edit) return
    if (planLoaded && doc.hasPending()) await doc.flush()
    if (finLoaded && fdoc.hasPending()) await fdoc.flush()
    if (varLoaded && vdoc.hasPending()) await vdoc.flush()
    router.put(route('ap.studies.plan-bar', props.study.id), {
        scenario: props.study.scenario, start_ym: props.study.start_ym, months: props.study.months, ...patch,
    }, { preserveScroll: true, preserveState: true })
}
const setScenario = (k) => { if (k !== props.study.scenario) saveBar({ scenario: k }) }
const setStart = (e) => { const v = e.target.value; if (/^\d{4}-\d{2}$/.test(v) && v !== props.study.start_ym) saveBar({ start_ym: v }) }
const setLength = (e) => { const n = Number(e.target.value); if (n !== props.study.months) saveBar({ months: n }) }
</script>

<template>
    <Head :title="study.name" />

    <AnalysisLayout active="studies" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2 data-part="name">{{ study.name }}</h2>
                <p class="lead mb0" data-part="lead">
                    {{ ymLabel(study.start_ym) }} – {{ ymLabel(study.end_ym) }} · {{ scenText(study.scenario) }} {{ L('scenario', 'سيناريو') }} · EGP
                </p>
            </div>
            <div class="actions">
                <Link :href="route('ap.studies')" class="btn btn-line" data-act="back">{{ L('All studies', 'كل الدراسات') }}</Link>
            </div>
        </div>

        <div :class="accent" data-part="section" :data-accent="accent">
        <!-- Plan bar: the same three settings as the V8 prototype, for the whole study -->
        <div class="pbar" data-part="planbar">
            <div class="prow">
                <span class="plab"><i class="pdot" style="background:var(--k1)"></i>{{ L('Scenario', 'السيناريو') }}</span>
                <div class="seg" role="group" :aria-label="L('Scenario', 'السيناريو')">
                    <button v-for="k in ['low', 'base', 'high']" :key="k" class="btn" :class="{ 'btn-line': study.scenario !== k }"
                            type="button" :data-scen="k" :disabled="!can.edit" @click="setScenario(k)">{{ scenText(k) }}</button>
                </div>
                <span class="plab" style="margin-inline-start:14px"><i class="pdot" style="background:var(--k6)"></i>{{ L('Plan starts', 'بداية الخطة') }}</span>
                <input type="month" class="inp" data-field="start" :value="study.start_ym" :disabled="!can.edit"
                       :aria-label="L('First month of the plan', 'أول شهر في الخطة')" @change="setStart" />
                <span class="plab" style="min-width:0">{{ L('for', 'لمدة') }}</span>
                <select class="sel" data-field="months" :value="study.months" :disabled="!can.edit"
                        :aria-label="L('Plan length in months', 'مدة الخطة بالأشهر')" @change="setLength">
                    <option v-for="n in lengths" :key="n" :value="n">{{ n }} {{ L('months', 'شهراً') }}</option>
                </select>
            </div>
            <div class="pnote">
                {{ L('The scenario applies to the whole study. Low and High change prices, daily gain and mortality as set in the Assumptions step.',
                     'السيناريو يسري على الدراسة كلها. المنخفض والمرتفع يغيّران الأسعار والزيادة اليومية والنفوق كما في خطوة الافتراضات.') }}
            </div>
        </div>

        <!-- The 13 steps, then Variance and Share -->
        <div class="subtabs" role="tablist" data-part="steps" :aria-label="L('Steps of the study', 'خطوات الدراسة')">
            <button v-for="s in STEPS" :key="s.key" type="button" role="tab" :class="{ on: current === s.key }" :data-step="s.key"
                    :aria-selected="current === s.key" @click="go(s.key)">{{ s.n }}. {{ nameOf(s) }}</button>
            <button v-for="s in EXTRA" :key="s.key" type="button" role="tab" :class="{ on: current === s.key }" :data-step="s.key"
                    :aria-selected="current === s.key" style="margin-inline-start:12px" @click="go(s.key)">{{ nameOf(s) }}</button>
        </div>

        <!-- The open page -->
        <div v-if="open && open.built === true" data-part="page" :data-open="open.key">
            <h3 class="mb2">{{ open.n }}. {{ nameOf(open) }}</h3>
            <div v-if="doc.error.value" class="note mb2" data-part="plan-error">{{ doc.error.value }}</div>
            <div v-if="doc.loading.value && !doc.plan.value" class="mute" data-part="plan-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
            <template v-else-if="doc.plan.value">
                <PlanToolbar :status="doc.status.value" :seeded="doc.seeded.value" :has-history="doc.hasHistory.value" :can-edit="!!can.edit"
                             @rebuild="doc.reseed()" @reload="doc.reload()" />
                <Assumptions v-if="current === 'assump'" :doc="doc" :can-edit="!!can.edit" @go="go" />
                <PurchasePlan v-else-if="current === 'buy'" :doc="doc" :can-edit="!!can.edit" />
                <FeedStock v-else-if="current === 'stock'" :doc="doc" :can-edit="!!can.edit" />
                <FeedingHealth v-else-if="current === 'feed'" :doc="doc" :can-edit="!!can.edit" @go="go" />
                <HerdFlow v-else-if="current === 'flow'" :doc="doc" :can-edit="!!can.edit" @go="go" />
                <SellingPrices v-else-if="current === 'price'" :doc="doc" :can-edit="!!can.edit" />
                <SalesCostOfSales v-else :doc="doc" :can-edit="!!can.edit" @go="go" />
            </template>
        </div>

        <div v-else-if="open && open.built === 'fin'" data-part="page" :data-open="open.key">
            <h3 class="mb2">{{ open.n }}. {{ nameOf(open) }}</h3>
            <div v-if="fdoc.error.value" class="note mb2" data-part="fin-error">{{ fdoc.error.value }}</div>
            <div v-if="fdoc.loading.value && !fdoc.fin.value" class="mute" data-part="fin-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
            <template v-else-if="fdoc.fin.value">
                <FinToolbar :status="fdoc.status.value" :seeded="fdoc.seeded.value" :has-expenses="fdoc.hasExpenses.value" :can-edit="!!can.edit"
                            @rebuild="fdoc.reseed()" @reload="fdoc.reload()" />
                <div v-if="fdoc.meta.value?.noOpen" class="note mb2" data-note="no-open-herd">
                    {{ L('No opening herd has been entered, so sales start only after the first purchases are fed. Enter the head on the farm now in', 'لم يُدخل قطيع افتتاحي، فتبدأ المبيعات بعد تغذية المشتريات الأولى. أدخل الرؤوس الموجودة الآن في') }}
                    <button class="btn btn-line sm" type="button" data-act="go-buy" style="margin-inline:6px" @click="go('buy')">{{ L('Purchase Plan', 'خطة الشراء') }}</button>
                </div>
                <Manpower v-if="current === 'man'" :doc="fdoc" :can-edit="!!can.edit" />
                <Expenses v-else-if="current === 'exp'" :doc="fdoc" :can-edit="!!can.edit" />
                <CapexAssets v-else-if="current === 'cap'" :doc="fdoc" :can-edit="!!can.edit" />
                <OpeningBalance v-else-if="current === 'open'" :doc="fdoc" :can-edit="!!can.edit" />
                <Statements v-else-if="current === 'stm'" :doc="fdoc" :can-edit="!!can.edit" :study-id="study.id" />
                <ScenariosSummary v-else :doc="fdoc" :can-edit="!!can.edit" />
            </template>
        </div>

        <div v-else-if="open && open.built === 'var'" data-part="page" :data-open="open.key">
            <h3 class="mb2">{{ nameOf(open) }}</h3>
            <div v-if="vdoc.error.value" class="note mb2" data-part="var-error">{{ vdoc.error.value }}</div>
            <div v-if="vdoc.loading.value && !vdoc.doc.value" class="mute" data-part="var-loading">{{ L('Loading…', 'جارٍ التحميل…') }}</div>
            <Variance v-else-if="vdoc.doc.value" :doc="vdoc" :can-edit="!!can.edit" :scenario="study.scenario" :start-sub="sub" />
        </div>

        <div v-else-if="open && open.built === 'share'" data-part="page" :data-open="open.key">
            <h3 class="mb2">{{ nameOf(open) }}</h3>
            <ExportPanel :study-id="study.id" :study-name="study.name" />
            <SharePanel :study-id="study.id" :study-name="study.name" :can-edit="!!can.edit" />
        </div>

        <div v-else-if="open" class="card" data-part="page" :data-open="open.key">
            <div class="row" style="align-items:center">
                <h3 class="mb0"><template v-if="isStep">{{ open.n }}. </template>{{ nameOf(open) }}</h3>
                <span class="badge b-amber" data-part="phase">{{ L('Built in phase', 'تُبنى في المرحلة') }} {{ open.phase }}</span>
            </div>
            <p class="small mute mb3">
                {{ L('This page is part of the study frame and opens now, but its screen is not built yet. Nothing you could type here is lost: the study already has a place to keep it.',
                     'هذه الصفحة جزء من إطار الدراسة وتفتح الآن، لكن شاشتها لم تُبنَ بعد. لن يضيع شيء مما تُدخله: للدراسة مكان محفوظ له بالفعل.') }}
            </p>

            <h4>{{ isStep ? L('What this step will hold', 'ما ستحتويه هذه الخطوة') : L('What this page will contain', 'ما ستحتويه هذه الصفحة') }}</h4>
            <ul class="fin-steps" data-part="holds">
                <li v-for="(line, i) in (isStep ? (isRtl ? open.holds.ar : open.holds.en) : (isRtl ? open.pages.ar : open.pages.en))" :key="i" class="fin-step">
                    <span class="fin-ico">&middot;</span>
                    <div class="grow">{{ line }}</div>
                </li>
            </ul>
        </div>

        <!-- Back / next between the steps -->
        <div v-if="isStep" class="row" style="margin-top:14px;justify-content:space-between" data-part="pager">
            <button v-if="prev" class="btn btn-line" type="button" data-act="prev" @click="go(prev.key)">← {{ prev.n }}. {{ nameOf(prev) }}</button>
            <span v-else></span>
            <button v-if="next" class="btn btn-line" type="button" data-act="next" @click="go(next.key)">{{ next.n }}. {{ nameOf(next) }} →</button>
        </div>
        </div>
    </AnalysisLayout>
</template>
