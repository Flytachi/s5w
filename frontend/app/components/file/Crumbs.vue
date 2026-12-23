<script setup lang="ts">
// Where the file manager is: the bucket, then the open folder with its marks spelled out.
// The last crumb is the place itself — it opens the place's menu, the same actions as a
// right click on the list's empty space, so nothing is reachable only by a right click.
import type { RouteLocationRaw } from 'vue-router'
import type { FolderCard } from '~/types/panel'
import type { FilePlace, MenuAction } from '~/types/ui'

const props = defineProps<{
  bucket: string
  place: FilePlace
  card: FolderCard | null
  /** Null — not known yet. */
  count: number | null
  actions: MenuAction[]
  /** The bucket's root: the first crumb links there. */
  rootTo: RouteLocationRaw
}>()
const { t, plural } = useLang()

const here = computed(() => {
  if (props.place.kind === 'folder') return { icon: 'folder', label: props.place.name }
  if (props.place.kind === 'all') return { icon: 'layers', label: t('files.all') }
  return { icon: 'bucket', label: props.bucket }
})
</script>

<template>
  <nav class="crumbs" :aria-label="t('files.location')">
    <ol class="crumbs__list">
      <li v-if="place.kind !== 'root'" class="crumbs__item">
        <NuxtLink class="crumbs__link" :to="rootTo" :data-hint="bucket" :aria-label="bucket" replace>
          <UiIcon name="bucket" size="sm" /><span class="crumbs__text fm__label">{{ bucket }}</span>
        </NuxtLink>
        <UiIcon name="chevron-right" size="sm" class="crumbs__sep" />
      </li>
      <li class="crumbs__item" aria-current="location">
        <UiRowMenu align="start">
          <template #trigger>
            <button type="button" class="crumbs__here">
              <UiIcon :name="here.icon" size="sm" />
              <span class="crumbs__text">{{ here.label }}</span>
              <FolderMarks v-if="card" :folder="card.folder" chips />
              <UiIcon name="chevron-down" size="sm" class="crumbs__chev" />
            </button>
          </template>
          <UiMenuActions :actions="actions" />
        </UiRowMenu>
      </li>
    </ol>
    <span v-if="count !== null" class="crumbs__count text-xs text-muted nowrap">{{ plural('files.count', count) }}</span>
  </nav>
</template>
