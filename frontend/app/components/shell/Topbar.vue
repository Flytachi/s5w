<script setup lang="ts">
const emit = defineEmits<{ menu: [] }>()
const { t } = useLang()
const header = usePageHeaderState()
const timezone = viewerTimezone()

const title = computed(() => pageTitle(header.value))
const tones: Record<string, string> = { ACTIVE: 'ok', CREATED: 'warn', PENDING: 'warn' }

// The header sticks from the first pixel; the veil behind it is drawn only once the page
// has moved, so at rest it adds nothing to the background.
const stuck = ref(false)
const onScroll = () => (stuck.value = window.scrollY > 0)
onMounted(() => {
  onScroll()
  window.addEventListener('scroll', onScroll, { passive: true })
})
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll))
</script>

<template>
  <div class="topbar-veil" :class="{ 'is-on': stuck }" aria-hidden="true" />
  <header class="topbar">
    <button type="button" class="icon-btn icon-btn--ghost burger" :aria-label="t('a11y.menu')" :data-hint="t('a11y.menu')" aria-controls="sidebar" @click="emit('menu')">
      <UiIcon name="menu" />
    </button>

    <h1 class="topbar__title">
      <UiLoader v-if="header.loading" size="lg" />
      <span v-else class="topbar__name" :title="title">{{ title }}</span>
      <span v-if="header.status" class="tone" :class="`tone--${tones[header.status] ?? 'mute'}`">
        {{ t('status.' + header.status) }}
      </span>
    </h1>

    <ShellUploads />
    <ShellBaseUrlNotice />

    <span class="topbar__tz" :title="t('tz.hint')">
      <UiIcon name="clock" size="sm" />
      <span><span class="visually-hidden">{{ t('tz.label') }}: </span>{{ timezone }}</span>
    </span>

    <ShellPrefs />
  </header>
</template>
