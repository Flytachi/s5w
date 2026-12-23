<script setup lang="ts">
// The same list as tiles: folders first, then files. A folder tile goes into the folder (a
// grid has no branches to open in place). Arrows move across the tiles as they stand: a step
// sideways, or to the nearest tile in the row above or below.
import type { FileItem, FolderCard } from '~/types/panel'

defineProps<{
  bucketId: string
  folders: FolderCard[]
  files: FileItem[]
  showFolder?: boolean
  /** The file whose card is open. */
  active?: string | null
  /** The tile under an open context menu: its `data-aim`. */
  aimed?: string | null
}>()
const emit = defineEmits<{ enter: [name: string]; open: [file: FileItem] }>()
const { t, plural } = useLang()

const KEYS = new Set(['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Home', 'End'])

function onKeydown(event: KeyboardEvent) {
  if (!KEYS.has(event.key)) return
  const tiles = [...(event.currentTarget as HTMLElement).querySelectorAll<HTMLElement>('[data-row]')]
  const tile = event.target as HTMLElement
  const index = tiles.indexOf(tile)
  if (index < 0) return
  event.preventDefault()
  switch (event.key) {
    case 'ArrowRight': return tiles[index + 1]?.focus()
    case 'ArrowLeft': return tiles[index - 1]?.focus()
    case 'Home': return tiles[0]?.focus()
    case 'End': return tiles.at(-1)?.focus()
    default: return nearest(tiles, tile, event.key === 'ArrowDown' ? 1 : -1)?.focus()
  }
}

// Up and down go by where the tiles stand, not by a count of columns: the folders and the
// files are two grids, and the last row of folders is rarely full.
function nearest(tiles: HTMLElement[], from: HTMLElement, way: 1 | -1) {
  const here = from.getBoundingClientRect()
  const x = here.left + here.width / 2
  let best: { tile: HTMLElement; dy: number; dx: number } | undefined
  for (const tile of tiles) {
    const box = tile.getBoundingClientRect()
    const dy = (box.top - here.top) * way
    if (dy < 1) continue
    const dx = Math.abs(box.left + box.width / 2 - x)
    if (!best || dy < best.dy - 1 || (Math.abs(dy - best.dy) <= 1 && dx < best.dx)) best = { tile, dy, dx }
  }
  return best?.tile
}
</script>

<template>
  <div class="fgrid" @keydown="onKeydown">
    <section v-if="folders.length" class="fgrid__group">
      <h3 class="fgrid__title">{{ t('files.folders') }}</h3>
      <ul class="fgrid__list" role="list">
        <li v-for="card in folders" :key="card.folder.name" :data-drop="card.folder.name">
          <button
            type="button"
            class="ftile ftile--folder"
            :class="{ 'is-aimed': aimed === `folder:${card.folder.name}` }"
            data-row
            :data-aim="`folder:${card.folder.name}`"
            @click="emit('enter', card.folder.name)"
          >
            <span class="ftile__art ftype--folder"><UiIcon name="folder" /></span>
            <span class="ftile__name" :title="card.folder.name">{{ card.folder.name }}</span>
            <span class="ftile__meta">
              <span>{{ plural('files.count', card.files) }}</span>
              <FolderMarks :folder="card.folder" />
            </span>
          </button>
        </li>
      </ul>
    </section>

    <section v-if="files.length" class="fgrid__group">
      <h3 v-if="folders.length" class="fgrid__title">{{ t('nav.files') }}</h3>
      <ul class="fgrid__list" role="list">
        <li v-for="file in files" :key="file.id">
          <FileTile
            :bucket-id="bucketId" :file="file" :show-folder="showFolder"
            :active="active === file.id" :aimed="aimed === 'file:' + file.id"
            @open="emit('open', $event)"
          />
        </li>
      </ul>
    </section>
  </div>
</template>
