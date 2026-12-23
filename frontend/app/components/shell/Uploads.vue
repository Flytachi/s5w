<script setup lang="ts">
// Uploads going on in the background, in the header of every page: how far they are, and
// on a click — which file goes where. Not there while there is nothing to tell.
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import type { UploadItem } from '~/composables/useUploads'

const { t, bytes, num } = useLang()
const { sent, active, broken, busy, percent, passed, retry, drop } = useUploads()
const open = ref(false)

// A list being read does not vanish with its last file.
const visible = computed(() => sent.value.length > 0 || open.value)
const state = computed(() => {
  if (broken.value.length > 0) return { tone: 'danger', icon: 'alert-triangle', label: t('uploads.failed', { n: num(broken.value.length) }) }
  if (busy.value) return { tone: 'ok', icon: 'upload', label: t('uploads.going', { n: percent.value }) }
  return { tone: 'ok', icon: 'check', label: t('uploads.done') }
})
const figure = computed(() => (busy.value ? `${percent.value}%` : broken.value.length > 0 ? num(broken.value.length) : ''))
const count = computed(() => t('uploads.count', { n: num(passed.value.files), total: num(passed.value.files + active.value.length) }))

const linkTo = (item: UploadItem) => ({ path: `/buckets/${item.bucket.id}/files`, query: item.folder ? { folder: item.folder } : {} })
</script>

<template>
  <PopoverRoot v-if="visible" v-model:open="open">
    <PopoverTrigger as-child>
      <button type="button" class="topbar__uploads tone" :class="`tone--${state.tone}`" :aria-label="state.label" :data-hint="state.label">
        <UiIcon :name="state.icon" size="sm" />
        <span v-if="figure">{{ figure }}</span>
      </button>
    </PopoverTrigger>
    <PopoverPortal>
      <PopoverContent class="dropdown__menu is-reka uploads" align="end" :side-offset="8" :collision-padding="8" :aria-label="t('uploads.title')">
        <div class="uploads__head">
          <span>{{ t('uploads.title') }}</span>
          <span v-if="busy" class="text-sm text-muted">{{ count }}</span>
        </div>
        <ul v-if="sent.length" class="uploads__list" role="list">
          <li v-for="item in sent" :key="item.key" class="upload-item" data-upload>
            <span class="ftype upload-item__art" :class="`ftype--${kind(item.file.type).kind}`"><UiIcon :name="kind(item.file.type).icon" /></span>
            <div class="fileline__body">
              <div class="fileline__name" :title="item.file.name">{{ item.file.name }}</div>
              <div class="fileline__meta">
                <NuxtLink class="uploads__where" :to="linkTo(item)" @click="open = false">{{ item.bucket.name }} → {{ item.folder || t('files.bucketRoot') }}</NuxtLink>
                <span class="dot-sep" />{{ bytes(item.file.size) }}
              </div>
            </div>
            <div class="upload-item__side">
              <span class="tone tone--sm" :class="item.status === 'failed' ? 'tone--danger' : item.status === 'waiting' ? 'tone--mute' : 'tone--ok'">{{ item.badge || t('uploads.waiting') }}</span>
              <button v-if="item.status === 'failed'" type="button" class="icon-btn icon-btn--ghost icon-btn--sm" :aria-label="t('files.retry')" :data-hint="t('files.retry')" @click="retry(item)">
                <UiIcon name="refresh" size="sm" />
              </button>
              <button
                v-if="item.status !== 'done'" type="button" class="icon-btn icon-btn--ghost icon-btn--sm"
                :aria-label="t(item.status === 'failed' ? 'upload.remove' : 'uploads.cancel')" :data-hint="t(item.status === 'failed' ? 'upload.remove' : 'uploads.cancel')" @click="drop(item)"
              >
                <UiIcon name="x" size="sm" />
              </button>
            </div>
            <div v-if="item.status === 'working'" class="progress upload-item__progress">
              <div class="progress__bar uploads__bar" :style="{ width: item.percent + '%' }" />
            </div>
            <div v-else-if="item.status === 'failed'" class="uploads__error">{{ item.note }}</div>
          </li>
        </ul>
        <div v-else class="uploads__empty">{{ t('uploads.none') }}</div>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
