<script setup lang="ts">
// A bucket's folders under its Files item: a shortcut to each, with the marks the file
// manager shows. A handful only — the sidebar is a way in, the file manager the listing.
// Links are drawn by hand: the router ignores the query when it marks a link current,
// and every folder of the open files page would claim aria-current at once.
const props = defineProps<{ bucketId: string }>()
const { t, num } = useLang()
const route = useRoute()
const { cards } = useFolderCards()
const SHOWN = 6

const files = computed(() => `/buckets/${props.bucketId}/files`)
const list = computed(() => cards.value[props.bucketId] ?? [])
const rows = computed(() => list.value.slice(0, SHOWN).map(({ folder, files: count }) => ({
  folder,
  count,
  active: route.path === files.value && route.query.folder === folder.name,
})))
const more = computed(() => Math.max(0, list.value.length - SHOWN))
</script>

<template>
  <ul v-if="rows.length" class="btree__folders" :aria-label="t('files.folders')">
    <li v-for="row in rows" :key="row.folder.name">
      <NuxtLink v-slot="{ href, navigate }" :to="{ path: files, query: { folder: row.folder.name } }" custom>
        <a :href="href ?? undefined" class="btree__folder" :class="{ 'is-active': row.active }" :aria-current="row.active ? 'page' : undefined" @click="navigate">
          <UiIcon name="folder" size="sm" />
          <span class="btree__folder-name">{{ row.folder.name }}</span>
          <FolderMarks :folder="row.folder" />
          <span class="btree__count">{{ num(row.count) }}</span>
        </a>
      </NuxtLink>
    </li>
    <li v-if="more">
      <NuxtLink v-slot="{ href, navigate }" :to="files" custom>
        <a :href="href ?? undefined" class="btree__more" @click="navigate">{{ t('nav.moreFolders', { n: num(more) }) }}</a>
      </NuxtLink>
    </li>
  </ul>
</template>
