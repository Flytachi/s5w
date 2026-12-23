<script setup lang="ts">
// The theme in one button, for a page with no menu: it shows the mode that is on, a click goes
// to the next one.
const { t } = useLang()
const { mode, cycle } = useTheme()

const ICONS = { light: 'sun', dark: 'moon', system: 'monitor' }
const label = computed(() => `${t('theme.toggle')}: ${t('theme.mode.' + mode.value).toLowerCase()}`)
</script>

<template>
  <button type="button" class="icon-btn" :aria-label="label" :data-hint="label" @click="cycle">
    <UiIcon :name="ICONS[mode]" />
  </button>
</template>
