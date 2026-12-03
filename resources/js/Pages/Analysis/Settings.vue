<script setup>
/**
 * Analysis/Settings.vue — "Data source" setting
 * ─────────────────────────────────────────────────────────────────
 * The company admin chooses where Analysis & Planning gets its numbers:
 *   • Excel upload            (always available)
 *   • Direct from the ERP     (only when the company also subscribes to the ERP),
 *                             starting from a chosen date.
 * Nothing is deleted when this changes: Excel data before the date stays,
 * ERP data from the date onward stays.
 *
 * Component Plan
 *  1. Props     — company, source{data_source, erp_start_date, effective, erp_available},
 *                 canEdit, multiple, launcherUrl
 *  2. Actions   — choose source · pick start date · save
 *  3. Content   — two choice cards + date field + explanation strip
 *  4. Filters   — none
 *  5. Permissions — saving needs "edit analysis" (others see the page read-only)
 *  6. Mobile/RTL — choice cards stack on narrow screens; dir comes from <html>
 */
import { computed } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({
    company:     Object,
    source:      Object,
    canEdit:     Boolean,
    multiple:    Boolean,
    launcherUrl: String,
})

const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

const form = useForm({
    data_source:    props.source.data_source ?? 'excel',
    erp_start_date: props.source.erp_start_date ?? '',
})

const wantsErp = computed(() => form.data_source === 'erp')

function choose(value) {
    if (!props.canEdit) return
    if (value === 'erp' && !props.source.erp_available) return
    form.data_source = value
    form.clearErrors()
}

function save() {
    form.put(route('ap.settings.update'), { preserveScroll: true })
}
</script>

<template>
    <Head :title="L('Data source', 'مصدر البيانات')" />

    <AnalysisLayout active="settings" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2>{{ L('Data source', 'مصدر البيانات') }}</h2>
                <p class="lead">
                    {{ L('Choose where Analysis & Planning gets the company’s numbers.',
                         'اختر من أين يحصل التحليل والتخطيط على أرقام الشركة.') }}
                </p>
            </div>
        </div>

        <div v-if="!canEdit" class="note">
            {{ L('You can view this setting but not change it. Ask your company administrator.',
                 'يمكنك عرض هذا الإعداد دون تغييره. اطلب ذلك من مسؤول الشركة.') }}
        </div>

        <div v-if="form.errors.data_source || form.errors.erp_start_date" class="note bad" role="alert">
            {{ form.errors.data_source || form.errors.erp_start_date }}
        </div>

        <div class="dgrid">
            <!-- Excel -->
            <div class="card" :style="{ cursor: canEdit ? 'pointer' : 'default', borderColor: form.data_source === 'excel' ? 'var(--blue)' : '' }"
                 @click="choose('excel')">
                <div class="row">
                    <input type="radio" name="data_source" value="excel"
                           :checked="form.data_source === 'excel'" :disabled="!canEdit"
                           @change="choose('excel')" @click.stop />
                    <h3>{{ L('Excel upload', 'رفع ملف Excel') }}</h3>
                    <span v-if="form.data_source === 'excel'" class="badge b-green">{{ L('Selected', 'محدد') }}</span>
                </div>
                <p class="mute small">
                    {{ L('You upload your figures as Excel files, using the Financial Studio template. This is the choice for companies that do not use the Cattle ERP.',
                         'ترفع أرقامك كملفات Excel باستخدام قالب Financial Studio. هذا هو الخيار للشركات التي لا تستخدم نظام إدارة المواشي.') }}
                </p>
            </div>

            <!-- ERP -->
            <div class="card"
                 :style="{ cursor: canEdit && source.erp_available ? 'pointer' : 'default',
                           opacity: source.erp_available ? 1 : .6,
                           borderColor: form.data_source === 'erp' ? 'var(--blue)' : '' }"
                 @click="choose('erp')">
                <div class="row">
                    <input type="radio" name="data_source" value="erp"
                           :checked="form.data_source === 'erp'" :disabled="!canEdit || !source.erp_available"
                           @change="choose('erp')" @click.stop />
                    <h3>{{ L('Direct from the Cattle ERP', 'مباشرة من نظام إدارة المواشي') }}</h3>
                    <span v-if="form.data_source === 'erp'" class="badge b-green">{{ L('Selected', 'محدد') }}</span>
                    <span v-if="!source.erp_available" class="badge b-amber">{{ L('Needs ERP subscription', 'يتطلب اشتراك ERP') }}</span>
                </div>
                <p class="mute small">
                    {{ L('Analysis & Planning reads the company’s real figures from the ERP, starting on the date you choose.',
                         'يقرأ التحليل والتخطيط أرقام الشركة الفعلية من نظام ERP، اعتباراً من التاريخ الذي تختاره.') }}
                </p>

                <div v-if="wantsErp && source.erp_available" class="row" style="margin-top: 12px">
                    <label class="small mute" for="erp_start_date">
                        {{ L('Start reading from the ERP on', 'ابدأ القراءة من ERP اعتباراً من') }}
                    </label>
                    <input id="erp_start_date" v-model="form.erp_start_date" type="date" class="inp"
                           :disabled="!canEdit" />
                </div>
            </div>
        </div>

        <details class="fold okbar" open>
            <summary>
                <span class="fold-flex"><b>{{ L('Your data is never lost', 'بياناتك لا تُفقد أبداً') }}</b></span>
            </summary>
            <div class="fold-body">
                <p>
                    {{ L('Numbers uploaded through Excel before the switch date stay in the analysis. Numbers read from the ERP from the switch date onward are added to them. Changing this setting never deletes anything.',
                         'الأرقام المرفوعة عبر Excel قبل تاريخ التحويل تبقى في التحليل، والأرقام المقروءة من ERP اعتباراً من تاريخ التحويل تُضاف إليها. تغيير هذا الإعداد لا يحذف أي شيء.') }}
                </p>
            </div>
        </details>

        <div v-if="canEdit" class="row" style="margin-top: 16px">
            <button class="btn btn-amber" type="button" :disabled="form.processing" @click="save">
                {{ L('Save', 'حفظ') }}
            </button>
        </div>
    </AnalysisLayout>
</template>
