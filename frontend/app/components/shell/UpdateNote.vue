<script setup lang="ts">
// A newer release is out. Dismissed for that release only: the next one shows again.
const KEY = 'notice.update'
const { t, lang } = useLang()
const info = useInfo()
const hidden = ref(recall(KEY))
const latest = computed(() => info.value?.update ?? null)

function dismiss() {
  hidden.value = latest.value
  remember(KEY, latest.value)
}
</script>

<template>
  <div v-if="latest && latest !== hidden" class="update" role="status">
    <UiIcon name="download" />
    <div class="update__body">
      <div class="update__title">{{ t('update.title', { version: latest }) }}</div>
      <a class="update__link" :href="updatesPage(lang, latest)" target="_blank" rel="noopener" :aria-label="`${t('update.more')} (${t('nav.newTab')})`">
        {{ t('update.more') }} <UiIcon name="arrow-right" />
      </a>
    </div>
    <button type="button" class="icon-btn icon-btn--ghost icon-btn--sm update__close" :aria-label="t('update.hide')" :data-hint="t('update.hide')" @click="dismiss">
      <UiIcon name="x" size="sm" />
    </button>
  </div>
</template>
