<script setup>
/**
 * Analysis/Home.vue — first page of Cattle Analysis & Planning (Stage 1)
 * ─────────────────────────────────────────────────────────────────
 * Component Plan
 *  1. Props     — company, source{data_source, erp_start_date, effective, erp_available},
 *                 canEdit, multiple, launcherUrl, erpUrl
 *  2. Actions   — open "Data source" settings
 *  3. Content   — 3 status tiles (company · data source · ERP link) + the Overview (AnalysisOverview, Stage 2b)
 *  4. Filters   — none
 *  5. Permissions — page needs "view analysis"; the settings button is shown to everyone
 *                 (the settings page itself says whether the user may change anything)
 *  6. Mobile/RTL — .tiles wrap; dir comes from <html>
 */
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import AnalysisOverview from '@/Components/Analysis/AnalysisOverview.vue'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({
    company:     Object,
    source:      Object,
    canEdit:     Boolean,
    multiple:    Boolean,
    launcherUrl: String,
    erpUrl:      { type: String, default: null },
})

const { isRtl, n } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

const isErp = computed(() => props.source.effective === 'erp')

const sourceLabel = computed(() =>
    isErp.value ? L('Direct from the ERP', 'مباشرة من نظام ERP') : L('Excel upload', 'رفع ملف Excel'),
)
const sourceDetail = computed(() => {
    if (isErp.value) {
        return L(`ERP data from ${props.source.erp_start_date}`, `بيانات ERP اعتباراً من ${props.source.erp_start_date}`)
    }
    // The setting asks for ERP but the ERP subscription is no longer valid
    if (props.source.data_source === 'erp') {
        return L('ERP subscription is not active — using Excel', 'اشتراك ERP غير فعّال — يتم استخدام Excel')
    }
    return L('Upload your figures as Excel files', 'ارفع أرقامك كملفات Excel')
})
</script>

<template>
    <Head :title="L('Overview', 'نظرة عامة')" />

    <AnalysisLayout active="home" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2>{{ L('Cattle Analysis & Planning', 'تحليل وتخطيط المواشي') }}</h2>
                <p class="lead">
                    {{ L('Studies, scenarios and financial statements for your herd, built from your own numbers.',
                         'دراسات وسيناريوهات وقوائم مالية لقطيعك، مبنية على أرقامك أنت.') }}
                </p>
            </div>
            <div class="actions">
                <Link :href="route('ap.settings')" class="btn">
                    {{ L('Data source settings', 'إعدادات مصدر البيانات') }}
                </Link>
            </div>
        </div>

        <div class="tiles">
            <div class="tile">
                <span>{{ L('Company', 'الشركة') }}</span>
                <b>{{ n(company) }}</b>
            </div>

            <div class="tile" :class="isErp ? 'ok' : ''">
                <span>{{ L('Where the numbers come from', 'مصدر الأرقام') }}</span>
                <b>{{ sourceLabel }}</b>
                <span>{{ sourceDetail }}</span>
            </div>

            <div class="tile">
                <span>{{ L('Cattle ERP', 'نظام إدارة المواشي ERP') }}</span>
                <b>{{ source.erp_available ? L('Subscribed', 'مشترك') : L('Not subscribed', 'غير مشترك') }}</b>
                <span v-if="!source.erp_available">
                    {{ L('Live ERP data becomes available once the company subscribes to the ERP.',
                         'تتوفر بيانات ERP المباشرة عند اشتراك الشركة في نظام ERP.') }}
                </span>
            </div>
        </div>

        <AnalysisOverview />
    </AnalysisLayout>
</template>
