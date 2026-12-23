<script setup lang="ts">
// A picture, a video, a sound, a PDF or a text as the browser shows it. The address is the
// admin API's own: the same for a public file and a private one, and no download in the
// statistics. What the browser cannot show is the caller's `fallback`: `failed` — it tried.
import type { FileItem } from '~/types/panel'

const props = defineProps<{ bucketId: string; file: FileItem }>()
const src = computed(() => contentUrl(props.bucketId, props.file))
const media = computed(() => {
  const { mime } = props.file.content
  // Mobile browsers mostly have no viewer inside a page: they get the download.
  if (mime === 'application/pdf') return navigator.pdfViewerEnabled ? 'pdf' : null
  if (isText(mime)) return 'text'
  const value = kind(mime).kind
  return value === 'image' || value === 'video' || value === 'audio' ? value : null
})
const status = ref<'loading' | 'ready' | 'failed'>('loading')
watch(src, () => (status.value = 'loading'))
// A phone may load nothing of a video or a sound until it is played: there the player stands
// alone, or the loader would never leave.
const touch = matchMedia('(pointer: coarse)').matches
const waiting = computed(() => status.value === 'loading' && !(touch && (media.value === 'video' || media.value === 'audio')))
</script>

<template>
  <div v-if="media && status !== 'failed'" class="fpreview" :class="[`fpreview--${media}`, `is-${status}`]">
    <!-- The key: the next file gets an element of its own, and the last one stops playing. -->
    <div :key="src" class="fpreview__stage">
      <!-- A video gets its controls once it is here: a waiting player spins a sign of its own. -->
      <UiLoader v-if="waiting" size="xl" />
      <img
        v-if="media === 'image'" class="fpreview__media" :src="src" :alt="file.name" decoding="async"
        @load="status = 'ready'" @error="status = 'failed'"
      >
      <video
        v-else-if="media === 'video'" class="fpreview__media" :src="src" :controls="!waiting" playsinline preload="metadata"
        @loadedmetadata="status = 'ready'" @error="status = 'failed'"
      />
      <iframe v-else-if="media === 'pdf'" class="fpreview__media" :src="src" :title="file.name" @load="status = 'ready'" />
      <FileText
        v-else-if="media === 'text'" class="fpreview__media" :src="src" :size="file.content.size"
        @ready="status = 'ready'" @failed="status = 'failed'"
      />
      <audio
        v-else class="fpreview__media" :src="src" controls preload="metadata"
        @loadedmetadata="status = 'ready'" @error="status = 'failed'"
      />
    </div>
  </div>
  <slot v-else name="fallback" :failed="media !== null" />
</template>
