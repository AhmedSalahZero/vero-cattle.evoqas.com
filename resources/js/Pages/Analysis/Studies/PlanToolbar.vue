<script setup>
/**
 * PlanToolbar.vue — the strip above steps 1 and 2: save state, rebuild from data, print
 * Component Plan
 *  1. Props   — status (saved | saving | unsaved | view | conflict), seeded, hasHistory, canEdit
 *  2. Actions — Rebuild from data (asks first) · Print · Load the latest (after a conflict)
 *  3. Content — status chip · note about where the starting figures came from · buttons
 *  4. Filters — none
 *  5. Permissions — Rebuild needs edit
 *  6. Mobile/RTL — buttons wrap; logical alignment
 */
import { ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'

defineProps({ status: String, seeded: Boolean, hasHistory: Boolean, canEdit: Boolean })
const emit = defineEmits(['rebuild', 'reload'])
const { isRtl } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const ask = ref(false)
const chip = { saved: ['b-green', 'Saved', 'محفوظ'], saving: ['b-amber', 'Saving…', 'جارٍ الحفظ…'], unsaved: ['b-amber', 'Not saved yet', 'لم يُحفظ بعد'], view: ['', 'View only', 'للعرض فقط'], conflict: ['b-red', 'Changed elsewhere', 'تغيّرت في مكان آخر'] }
const printPage = () => window.print()
function confirmRebuild() { ask.value = false; emit('rebuild') }
</script>

<template>
    <div class="row mb2" data-part="plan-toolbar" style="align-items:center;flex-wrap:wrap;gap:8px">
        <span class="badge" :class="chip[status]?.[0]" data-part="save-status">{{ L(chip[status]?.[1], chip[status]?.[2]) }}</span>
        <span class="small mute grow" data-part="origin">
            <template v-if="!hasHistory">{{ L('Blank plan: type your own figures.', 'خطة فارغة: اكتب أرقامك بنفسك.') }}</template>
            <template v-else-if="seeded">{{ L('Starting figures come from your data.', 'الأرقام الابتدائية مأخوذة من بياناتك.') }}</template>
            <template v-else>{{ L('You have changed the starting figures.', 'لقد غيّرت الأرقام الابتدائية.') }}</template>
        </span>
        <button v-if="canEdit" class="btn btn-line sm" type="button" data-act="rebuild" @click="ask = true">{{ L('Rebuild from data', 'إعادة البناء من البيانات') }}</button>
        <button class="btn btn-line sm" type="button" data-act="print" @click="printPage">{{ L('Print', 'طباعة') }}</button>
    </div>
    <div v-if="status === 'conflict'" class="note mb2" data-part="conflict">
        {{ L('Someone else saved this plan after you opened it. Your last change was not saved.', 'حفظ شخص آخر هذه الخطة بعد فتحك لها. لم يُحفظ آخر تغيير لك.') }}
        <button class="btn btn-line sm" type="button" data-act="reload" @click="emit('reload')">{{ L('Load the latest', 'تحميل الأحدث') }}</button>
    </div>
    <div v-if="ask" class="modal-backdrop" data-part="rebuild-confirm" @click.self="ask = false">
        <div class="modal" role="dialog">
            <h3>{{ L('Rebuild from your data?', 'إعادة البناء من بياناتك؟') }}</h3>
            <p class="small">{{ L('Every figure you typed in steps 1 and 2 is replaced by figures worked out from your history. The plan bar stays.', 'كل رقم كتبته في الخطوتين 1 و2 سيُستبدل بأرقام محسوبة من تاريخك. شريط الخطة يبقى كما هو.') }}</p>
            <div class="row" style="justify-content:flex-end;gap:8px">
                <button class="btn btn-line" type="button" data-act="cancel" @click="ask = false">{{ L('Cancel', 'إلغاء') }}</button>
                <button class="btn" type="button" data-act="confirm" @click="confirmRebuild">{{ L('Rebuild', 'إعادة البناء') }}</button>
            </div>
        </div>
    </div>
</template>
