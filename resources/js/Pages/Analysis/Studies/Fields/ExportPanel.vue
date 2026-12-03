<script setup>
/**
 * Fields/ExportPanel.vue — take the study out of the application: the Excel workbook and the Board pack
 * ─────────────────────────────────────────────────────────────────
 * 📌 METHODOLOGY REFERENCE: StudyExportTables (#88). The server builds every table from the SAVED study; this panel only asks.
 *
 * Component Plan
 *  1. Props     — studyId, studyName
 *  2. Actions   — download the Excel workbook (the page language is the file's language) · open the Board pack
 *  3. Content   — what the workbook and the pack hold, in two cards
 *  4. Filters   — none (the Board pack page chooses its sections)
 *  5. Permissions — whoever can open the study; a share link never shows this panel
 *  6. Mobile/RTL — the two cards wrap; text uses logical alignment
 */
import { Link } from '@inertiajs/vue3'
import { useLocale } from '@/Composables/useLocale'
import { downloadFile } from '../studyApi.js'

const props = defineProps({
    studyId:   { type: Number, required: true },
    studyName: { type: String, default: '' },
})

const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

const book = () => downloadFile(route('ap.studies.book', { study: props.studyId, lang: locale.value === 'ar' ? 'ar' : 'en' }))
</script>

<template>
    <div class="grid2 mb3" data-part="export-panel">
        <div class="card" data-part="export-book">
            <h3>{{ L('Excel workbook', 'مصنف Excel') }}</h3>
            <p class="small mute">{{ L('One sheet for each part of the study: key figures, herd and sales, feed, the three financial statements (by year and by month), scenarios and sensitivity, variance with the meeting notes, and the basis of the study. It is made from the saved study, in the language of this page.',
                'ورقة لكل جزء من الدراسة: الأرقام الرئيسية، القطيع والمبيعات، العلف، القوائم المالية الثلاث (بالسنة وبالشهر)، السيناريوهات والحساسية، الانحراف مع ملاحظات الاجتماع، وأساس الدراسة. يُنشأ من الدراسة المحفوظة وبلغة هذه الصفحة.') }}</p>
            <button class="btn btn-amber sm" type="button" data-act="book" @click="book">{{ L('Download the workbook', 'تحميل المصنف') }}</button>
        </div>
        <div class="card" data-part="export-pack">
            <h3>{{ L('Board pack', 'ملف مجلس الإدارة') }}</h3>
            <p class="small mute">{{ L('The same figures laid out to print, one section on each page. Choose the sections, look at the preview, then print it or save it as a PDF from the print window.',
                'نفس الأرقام منسقة للطباعة، كل قسم في صفحة. اختر الأقسام وشاهد المعاينة ثم اطبعها أو احفظها PDF من نافذة الطباعة.') }}</p>
            <Link class="btn btn-line sm" :href="route('ap.studies.pack', studyId)" data-act="pack">{{ L('Open the Board pack', 'فتح ملف مجلس الإدارة') }}</Link>
        </div>
    </div>
</template>
