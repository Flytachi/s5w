<script setup lang="ts">
// One file of the manager's list: what it is, how it is served and how old it is. A click
// opens its card; `data-aim` tells the list's context menu which file it is for.
import type { FileItem } from '~/types/panel'

const props = defineProps<{ file: FileItem; showFolder?: boolean; active?: boolean; aimed?: boolean; parent?: string }>()
const emit = defineEmits<{ open: [file: FileItem] }>()
const { bytes } = useLang()
const { badge, expiring, when, whenTitle } = useFileFacts(() => props.file)
</script>

<template>
  <button
    type="button"
    class="frow"
    :class="{ 'is-active': active, 'is-aimed': aimed }"
    data-row
    :data-aim="`file:${file.id}`"
    :data-parent="parent"
    @click="emit('open', file)"
  >
    <span class="ftype ftype--sm" :class="`ftype--${badge.kind}`"><UiIcon :name="badge.icon" /></span>
    <span class="fileline__body">
      <span class="fileline__name" :title="file.name">{{ file.name }}</span>
      <span class="fileline__meta">
        <span>{{ bytes(file.content.size) }}</span><span class="dot-sep" /><span>{{ file.content.mime }}</span>
        <span v-if="showFolder && file.folder !== null"><span class="dot-sep" />{{ file.folder }}</span>
        <span class="frow__when-inline" :class="{ 'text-warn': expiring }"><span class="dot-sep" />{{ when }}</span>
      </span>
    </span>
    <span class="tone tone--sm chan" :class="file.public ? 'chan--o' : 'chan--p'">/{{ file.public ? 'o' : 'p' }}</span>
    <span class="frow__when" :class="expiring ? 'text-warn' : 'text-muted'" :title="whenTitle">{{ when }}</span>
  </button>
</template>
