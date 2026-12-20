<script setup lang="ts">
// The answer comes where the press was: the icon turns into a check for a moment, the
// toast says the same for whoever looks elsewhere. Size and look come from the caller's
// classes (icon-btn--sm, icon-btn--ghost).
const props = defineProps<{ value: string; label?: string }>()
const { t } = useLang()
const { copied, copy } = useCopyFeedback()
</script>

<template>
  <button type="button" class="icon-btn" :class="{ 'is-copied': copied }" :aria-label="label ?? t('modal.secret.copy')" @click="copy(props.value)">
    <UiIcon :name="copied ? 'check' : 'copy'" />
  </button>
</template>
