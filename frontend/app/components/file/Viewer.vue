<script setup lang="ts">
// A click on a file: the file itself, large, and its neighbours in the list by the arrows.
// What the browser cannot show is offered as a download. Its data and links are the card's
// (FileDrawer), one button away.
import type { FileItem } from '~/types/panel'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ bucketId: string; file: FileItem | null; list: FileItem[] }>()
const emit = defineEmits<{ show: [file: FileItem]; details: [file: FileItem] }>()
const { t, bytes } = useLang()

const badge = computed(() => kind(props.file?.content.mime))
const index = computed(() => props.list.findIndex((file) => file.id === props.file?.id))
const previous = computed(() => (index.value > 0 ? props.list[index.value - 1] : undefined))
const next = computed(() => (index.value >= 0 ? props.list[index.value + 1] : undefined))

// The window hears the keys: a click beside the picture leaves the focus on the dialog
// itself. Not when another dialog lies on top, and not from a player — there they seek.
const inner = ref<HTMLElement | null>(null)
function onKeydown(event: KeyboardEvent) {
  if (!open.value || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return
  if (inner.value?.closest('dialog') !== topDialog()) return
  if ((event.target as HTMLElement).closest('video, audio')) return
  const file = event.key === 'ArrowLeft' ? previous.value : event.key === 'ArrowRight' ? next.value : undefined
  if (!file) return
  event.preventDefault()
  emit('show', file)
}
onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <UiModal v-model:open="open" variant="modal--viewer" labelledby="viewer-title">
    <div v-if="file" ref="inner" class="modal__inner">
      <header class="modal__header viewer__head">
        <span class="ftype viewer__type" :class="`ftype--${badge.kind}`"><UiIcon :name="badge.icon" /></span>
        <div class="viewer__what">
          <h2 id="viewer-title" class="viewer__name" :title="file.name">{{ file.name }}</h2>
          <div class="card__subtitle viewer__facts">
            {{ bytes(file.content.size) }}<template v-if="index >= 0 && list.length > 1"><span class="dot-sep" />{{ t('viewer.position', { n: index + 1, total: list.length }) }}</template>
          </div>
        </div>
        <UiCopyButton class="icon-btn--ghost" :value="file.publicUrl ?? file.privateUrl" :label="t('file.copyLink')" :title="t('file.copyLink')" />
        <a class="icon-btn icon-btn--ghost" :href="contentUrl(bucketId, file, true)" download :aria-label="t('file.download')" :title="t('file.download')">
          <UiIcon name="download" />
        </a>
        <button type="button" class="icon-btn icon-btn--ghost" :aria-label="t('file.details')" :title="t('file.details')" @click="emit('details', file)">
          <UiIcon name="info" />
        </button>
        <button type="button" class="icon-btn icon-btn--ghost" autofocus :aria-label="t('common.close')" :title="t('common.close')" @click="open = false">
          <UiIcon name="x" />
        </button>
      </header>

      <div class="viewer__stage">
        <FileMedia :bucket-id="bucketId" :file="file">
          <template #fallback="{ failed }">
            <div class="viewer__none">
              <span class="ftype viewer__art" :class="`ftype--${badge.kind}`"><UiIcon :name="badge.icon" /></span>
              <div class="viewer__none-title">{{ t(failed ? 'viewer.failed' : 'viewer.none') }}</div>
              <div class="text-sm text-muted">{{ t('viewer.hint') }}</div>
              <a class="btn btn--primary" :href="contentUrl(bucketId, file, true)" download>
                <UiIcon name="download" size="sm" /> <span>{{ t('file.download') }}</span>
              </a>
            </div>
          </template>
        </FileMedia>
        <button v-if="previous" type="button" class="icon-btn viewer__nav viewer__nav--prev" :aria-label="t('viewer.previous')" :title="t('viewer.previous')" @click="emit('show', previous)">
          <UiIcon name="chevron-left" />
        </button>
        <button v-if="next" type="button" class="icon-btn viewer__nav viewer__nav--next" :aria-label="t('viewer.next')" :title="t('viewer.next')" @click="emit('show', next)">
          <UiIcon name="chevron-right" />
        </button>
      </div>
    </div>
  </UiModal>
</template>
