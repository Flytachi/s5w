<script setup lang="ts">
// A short code in a row of a list: a press on the code itself copies it, the sign beside
// it says so and answers with a check.
const props = defineProps<{ value: string; label: string }>()
const { copied, copy } = useCopyFeedback()
</script>

<template>
  <button type="button" class="copycode mono" :class="{ 'is-copied': copied }" :aria-label="`${props.label}: ${props.value}`" :data-hint="props.label" @click="copy(props.value)">
    <span class="copycode__value">{{ props.value }}</span>
    <UiIcon :name="copied ? 'check' : 'copy'" />
  </button>
</template>
