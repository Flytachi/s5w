<script setup lang="ts">
// A folder's marks — closed, with a retention, with its own cache — as icons in their tone,
// or as tone chips where there is room for words (the breadcrumb); a closed folder is a lock
// there too. Each mark is named as a whole: no hidden text inside, so nothing absolutely
// placed escapes a scrolling list.
import type { Folder } from '~/types/panel'

const props = defineProps<{ folder: Folder; chips?: boolean }>()
const marks = computed(() => folderMarks(props.folder).map((mark) => ({ ...mark, word: props.chips ? mark.short ?? mark.text : '' })))
</script>

<template>
  <span v-if="marks.length" class="marks" :class="{ 'marks--chips': chips }">
    <span
      v-for="mark in marks" :key="mark.icon"
      class="marks__item" :class="mark.word ? ['tone', 'tone--sm', `tone--${mark.tone}`] : `text-${mark.tone}`"
      role="img" :aria-label="mark.text" :data-hint="mark.text"
    >
      <UiIcon :name="mark.icon" size="sm" />
      <span v-if="mark.word" class="marks__text">{{ mark.word }}</span>
    </span>
  </span>
</template>
