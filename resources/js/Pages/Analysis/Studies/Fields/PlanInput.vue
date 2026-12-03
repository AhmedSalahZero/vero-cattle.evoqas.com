<script setup>
/**
 * Fields/PlanInput.vue — one typed figure of the plan
 * Component Plan
 *  1. Props   — modelValue, kind (num | int | px | text), min, max, placeholder, disabled
 *  2. Actions — the value is committed when the user leaves the box (change); a bad figure is marked and not committed
 *  3. Content — one input
 *  4. Filters — none
 *  5. Permissions — disabled when the user may only view
 *  6. Mobile/RTL — numbers keep left-to-right inside right-to-left pages
 * kind px: a price; empty or 0 means "use the price worked out from the other figures" (the placeholder shows it).
 */
import { computed, ref, watch } from 'vue'
import { parseNum } from '../planFormat.js'

const props = defineProps({
    modelValue: { default: null },
    kind: { type: String, default: 'num' },
    min: { type: Number, default: null },
    max: { type: Number, default: null },
    placeholder: { type: String, default: '' },
    disabled: Boolean,
})
const emit = defineEmits(['update:modelValue', 'commit'])

const show = (v) => (v === null || v === undefined || (props.kind === 'px' && Number(v) <= 0) ? '' : String(v))
const text = ref(show(props.modelValue))
const bad = ref(false)
watch(() => props.modelValue, (v) => { text.value = show(v); bad.value = false })

const isText = computed(() => props.kind === 'text')

function commit() {
    if (isText.value) { emit('update:modelValue', text.value); emit('commit', text.value); return }
    if (text.value.trim() === '') {
        if (props.kind === 'px') { bad.value = false; emit('update:modelValue', 0); emit('commit', 0); return }
        bad.value = true
        return
    }
    let n = parseNum(text.value)
    if (n === null || (props.min !== null && n < props.min) || (props.max !== null && n > props.max)) { bad.value = true; return }
    if (props.kind === 'int') n = Math.round(n)
    bad.value = false
    text.value = String(n)
    emit('update:modelValue', n)
    emit('commit', n)
}
</script>

<template>
    <input class="in" :class="{ 'sf-bad': bad }" :type="'text'" :inputmode="isText ? 'text' : 'decimal'" :dir="isText ? 'auto' : 'ltr'"
           :value="text" :placeholder="placeholder" :disabled="disabled" :aria-invalid="bad ? 'true' : undefined"
           @input="text = $event.target.value" @change="commit" @keydown.enter="$event.target.blur()" />
</template>
