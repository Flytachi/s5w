<script setup lang="ts">
// An address opened in a new tab: the icon button that sits beside a copy button.
defineProps<{ href: string; label?: string }>()
const { t } = useLang()
</script>

<template>
  <a class="icon-btn" :href="href" target="_blank" rel="noopener" :aria-label="label ?? t('link.openNew')" :data-hint="label ?? t('link.openNew')">
    <UiIcon name="arrow-right" />
  </a>
</template>
