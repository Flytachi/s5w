<script setup lang="ts">
// One file as a tile: its kind as a large badge with the extension, the name on two lines,
// size and age below. No picture of the file itself: delivery counts every download in the
// statistics, so a grid of previews would show traffic nobody made.
import type { FileItem } from '~/types/panel'

const props = defineProps<{ file: FileItem; showFolder?: boolean; active?: boolean; aimed?: boolean }>()
const emit = defineEmits<{ open: [file: FileItem] }>()
const { bytes } = useLang()
const { badge, expiring, when, whenTitle } = useFileFacts(() => props.file)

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
    <span class="ftile__art" :class="`ftype--${badge.kind}`">
      <UiIcon :name="badge.icon" />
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
