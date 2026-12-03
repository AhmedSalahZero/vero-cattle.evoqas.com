<script setup>
/**
 * Fields/ActInput.vue — one typed actual figure
 * Component Plan
 *  1. Props   — modelValue (the typed figure or null), hint (what the Data tab already holds, shown grey), decimals (for the hint), disabled
 *  2. Actions — the figure is committed when the user leaves the box; an empty box clears it; a bad figure is marked and not committed
 *  3. Content — one input
 *  4. Filters — none
 *  5. Permissions — disabled when the user may only view
 *  6. Mobile/RTL — numbers keep left-to-right inside right-to-left pages
 */
import { computed, ref, watch } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import { parseNum, pfmt } from '../planFormat.js'

const props = defineProps({ modelValue: { default: null }, hint: { default: null }, decimals: { type: Number, default: 0 }, disabled: Boolean })
const emit = defineEmits(['commit'])
const { locale } = useLocale()
const text = ref(props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue))
const bad = ref(false)
watch(() => props.modelValue, (v) => { text.value = v === null || v === undefined ? '' : String(v); bad.value = false })
const placeholder = computed(() => (props.hint === null || props.hint === undefined ? '' : pfmt(props.hint, props.decimals, locale.value === 'ar' ? 'ar-EG' : 'en-GB')))

function commit() {
    if (text.value.trim() === '') { bad.value = false; emit('commit', null); return }
    const n = parseNum(text.value)
    if (n === null) { bad.value = true; return }
    bad.value = false
    text.value = String(n)
    emit('commit', n)
}
</script>

<template>
    <input class="in" :class="{ 'sf-bad': bad }" type="text" inputmode="decimal" dir="ltr" style="width:104px" :value="text" :placeholder="placeholder" :disabled="disabled"
           :aria-invalid="bad ? 'true' : undefined" @input="text = $event.target.value" @change="commit" @keydown.enter="$event.target.blur()" />
</template>
