<script setup>
/**
 * FinToolbar.vue — the strip above steps 8 to 13: save state, where the figures came from, rebuild, print
 * Component Plan
 *  1. Props   — status (saved | saving | unsaved | view | conflict), seeded, hasExpenses, canEdit
 *  2. Actions — Rebuild from data (asks first) · Print · Load the latest (after a conflict)
 *  3. Content — status chip · note about where the starting figures came from · buttons
 *  4. Filters — none
 *  5. Permissions — Rebuild needs edit
 *  6. Mobile/RTL — buttons wrap; logical alignment
 */
import { ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'

defineProps({ status: String, seeded: Boolean, hasExpenses: Boolean, canEdit: Boolean })
const emit = defineEmits(['rebuild', 'reload'])
const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const ask = ref(false)
const chip = { saved: ['b-green', 'Saved', 'محفوظ'], saving: ['b-amber', 'Saving…', 'جارٍ الحفظ…'], unsaved: ['b-amber', 'Not saved yet', 'لم يُحفظ بعد'], view: ['', 'View only', 'للعرض فقط'], conflict: ['b-red', 'Changed elsewhere', 'تغيّرت في مكان آخر'] }
const printPage = () => window.print()
function confirmRebuild() { ask.value = false; emit('rebuild') }
</script>

<template>
    <div class="row mb2" data-part="fin-toolbar" style="align-items:center;flex-wrap:wrap;gap:8px">
        <span class="badge" :class="chip[status]?.[0]" data-part="save-status">{{ L(chip[status]?.[1], chip[status]?.[2]) }}</span>
        <span class="small mute grow" data-part="origin">
            <template v-if="!hasExpenses">{{ L('No expenses on file yet: type your own figures.', 'لا توجد مصروفات مسجلة بعد: اكتب أرقامك بنفسك.') }}</template>
            <template v-else-if="seeded">{{ L('Starting expenses and salaries come from your data.', 'المصروفات الابتدائية مأخوذة من بياناتك.') }}</template>
            <template v-else>{{ L('You have changed the starting figures.', 'لقد غيّرت الأرقام الابتدائية.') }}</template>
        </span>
        <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="rebuild" @click="ask = true">{{ L('Rebuild from data', 'إعادة البناء من البيانات') }}</button>
        <button class="btn btn-line sm" type="button" data-act="print" @click="printPage">{{ L('Print', 'طباعة') }}</button>
    </div>
    <div v-if="status === 'conflict'" class="note mb2" data-part="conflict">
        {{ L('Someone else saved these figures after you opened them. Your last change was not saved.', 'حفظ شخص آخر هذه الأرقام بعد فتحك لها. لم يُحفظ آخر تغيير لك.') }}
        <button class="btn btn-line sm" type="button" data-act="reload" @click="emit('reload')">{{ L('Load the latest', 'تحميل الأحدث') }}</button>
    </div>
    <div v-if="ask" class="modal-backdrop" data-part="rebuild-confirm" @click.self="ask = false">
        <div class="modal" role="dialog">
            <h3>{{ L('Rebuild from your data?', 'إعادة البناء من بياناتك؟') }}</h3>
            <p class="small">{{ L('Every figure you typed in steps 8 to 10 (and the later finance steps) is replaced by figures worked out from your expenses. The plan (steps 1 to 7) stays.', 'كل رقم كتبته في الخطوات 8 إلى 10 (وخطوات التمويل اللاحقة) سيُستبدل بأرقام محسوبة من مصروفاتك. الخطة (الخطوات 1 إلى 7) تبقى كما هي.') }}</p>
            <div class="row" style="justify-content:flex-end;gap:8px">
                <button class="btn btn-line" type="button" data-act="cancel" @click="ask = false">{{ L('Cancel', 'إلغاء') }}</button>
                <button class="btn" type="button" data-act="confirm" @click="confirmRebuild">{{ L('Rebuild', 'إعادة البناء') }}</button>
            </div>
        </div>
    </div>
</template>
