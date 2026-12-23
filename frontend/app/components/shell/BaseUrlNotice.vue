<script setup lang="ts">
// PUBLIC_BASE_URL is optional: without it the addresses the panel hands out are a guess
// from the request. A sign in the top bar, for it stays in sight on every page and a phone and
// moves nothing when it comes; the words are a click away. It stands until the address is set.
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'

const { t } = useLang()
const info = useInfo()
</script>

<template>
  <PopoverRoot v-if="info && !info.configured">
    <PopoverTrigger as-child>
      <button type="button" class="topbar__notice tone tone--warn" :aria-label="t('notice.baseUrl.title')" :data-hint="t('notice.baseUrl.title')">
        <UiIcon name="alert-triangle" />
      </button>
    </PopoverTrigger>
    <PopoverPortal>
      <PopoverContent class="dropdown__menu is-reka notice" align="end" :side-offset="8" :collision-padding="8" :aria-label="t('notice.baseUrl.title')">
        <div class="notice__title">{{ t('notice.baseUrl.title') }}</div>
        <p class="notice__text">{{ t('notice.baseUrl.text', { url: info.baseUrl }) }}</p>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
