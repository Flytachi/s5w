<script setup lang="ts">
// One file as a tile: its kind as a large badge with the extension, the name on two lines,
// size and age below. An image shows itself: from the admin API, not by the file's own link —
// delivery counts every download, and a grid would show traffic nobody made. While it loads,
// and when there is none, the badge stays.
import type { FileItem } from '~/types/panel'

const props = defineProps<{ bucketId: string; file: FileItem; showFolder?: boolean; active?: boolean; aimed?: boolean }>()
const emit = defineEmits<{ open: [file: FileItem] }>()
const { bytes } = useLang()
const { badge, expiring, when, whenTitle } = useFileFacts(() => props.file)

const drawing = computed(() => DRAWING_MIMES.includes(props.file.content.mime))
const preview = computed(() => (drawing.value || IMAGE_MIMES.includes(props.file.content.mime)
  ? `/admin/buckets/${props.bucketId}/files/${props.file.id}/preview`
  : null))
const shown = ref(false)
watch(preview, () => (shown.value = false))

// A folder tile opens with one click, but the habit of a double-click stays: its second click
// would open whichever file took the folder's place.
function open(event: MouseEvent) {
  if (event.detail < 2) emit('open', props.file)
}
</script>

<template>
  <button
    type="button"
    class="ftile"
    :class="{ 'is-active': active, 'is-aimed': aimed }"
    data-row
    :data-aim="`file:${file.id}`"
    @click="open"
  >
    <span class="ftile__art" :class="[`ftype--${badge.kind}`, { 'is-shown': shown }]">
      <UiIcon :name="badge.icon" />
      <img
        v-if="preview" class="ftile__img"
        :class="{ 'ftile__img--whole': drawing, 'ftile__img--icon': file.content.extension === 'ico' }"
        :src="preview" alt="" loading="lazy" decoding="async" draggable="false"
        @load="shown = true" @error="shown = false"
      >
      <span v-if="file.content.extension" class="ftile__ext">{{ file.content.extension }}</span>
    </span>
    <span class="tone tone--sm chan ftile__chan" :class="file.public ? 'chan--o' : 'chan--p'">/{{ file.public ? 'o' : 'p' }}</span>
    <span class="ftile__name" :title="file.name">{{ file.name }}</span>
    <span v-if="showFolder && file.folder !== null" class="ftile__folder"><UiIcon name="folder" size="sm" /><span>{{ file.folder }}</span></span>
    <span class="ftile__meta">
      <span>{{ bytes(file.content.size) }}</span><span class="dot-sep" /><span :class="{ 'text-warn': expiring }" :title="whenTitle">{{ when }}</span>
    </span>
  </button>
</template>
