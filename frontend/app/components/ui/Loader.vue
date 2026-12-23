<script setup lang="ts">
// Waiting, drawn as the mark of the product: it stands pale and a bright line runs along
// it. The size goes by the place: `sm` — in a button, `md` — among files and rows, `lg` —
// a card of figures, `xl` — a whole table or page. The same drawing starts the application:
// spa-loading-template.html.
withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg' | 'xl' }>(), { size: 'md' })
const { t } = useLang()
</script>

<template>
  <!-- In a button its own label speaks. -->
  <span
    class="loader" :class="`loader--${size}`"
    :role="size === 'sm' ? undefined : 'status'"
    :aria-label="size === 'sm' ? undefined : t('common.loading')"
    :aria-hidden="size === 'sm' ? 'true' : undefined"
  >
    <svg viewBox="0 0 24 24" aria-hidden="true">
      <g class="loader__base"><rect x="3" y="3" width="12" height="12" rx="3.2" /><rect x="9" y="9" width="12" height="12" rx="3.2" /></g>
      <rect class="loader__line" x="3" y="3" width="12" height="12" rx="3.2" pathLength="100" />
      <rect class="loader__line loader__line--late" x="9" y="9" width="12" height="12" rx="3.2" pathLength="100" />
      <path class="loader__core" d="M12 9 H15 V12 A3 3 0 0 1 12 15 H9 V12 A3 3 0 0 1 12 9 Z" />
    </svg>
  </span>
</template>
