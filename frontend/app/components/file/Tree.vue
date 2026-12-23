<script setup lang="ts">
// The bucket's root as a tree: folders open in place under themselves (folders never nest),
// the root's files follow. A folder or search results are the same list with no folders.
// Arrows walk the rows, Right/Left open and close a folder, Left from a file goes up to it.
import type { FileItem, FolderCard } from '~/types/panel'
import type { Branch } from '~/composables/useFileBranches'

const props = defineProps<{
  folders: FolderCard[]
  files: FileItem[]
  branches: Record<string, Branch>
  /** Folders an action is going on in. */
  held?: string[]
  showFolder?: boolean
  /** The file whose card is open. */
  active?: string | null
  /** The row under an open context menu: its `data-aim`. */
  aimed?: string | null
}>()
const emit = defineEmits<{
  toggle: [name: string]
  enter: [name: string]
  more: [name: string]
  retry: [name: string]
  open: [file: FileItem]
}>()
const { t, plural, num } = useLang()

// A folder name may hold spaces, which an id cannot: branches are numbered instead.
const nodes = computed(() => props.folders.map((card, i) => ({
  card,
  name: card.folder.name,
  aim: `folder:${card.folder.name}`,
  id: `branch-${i}`,
  count: plural('files.count', card.files),
  branch: props.branches[card.folder.name] ?? null,
  busy: props.branches[card.folder.name]?.loading === 'list' || (props.held?.includes(card.folder.name) ?? false),
})))

// A folder unfolds once there is something to show: till then its row alone says it is loading.
const unfolded = (branch: Branch | null) => branch !== null && (branch.files.length > 0 || branch.loading === null)

const KEYS = new Set(['ArrowDown', 'ArrowUp', 'Home', 'End', 'ArrowRight', 'ArrowLeft'])

function onKeydown(event: KeyboardEvent) {
  if (!KEYS.has(event.key)) return
  const rows = [...(event.currentTarget as HTMLElement).querySelectorAll<HTMLElement>('[data-row]')]
  const row = event.target as HTMLElement
  const index = rows.indexOf(row)
  if (index < 0) return
  const focus = (i: number) => {
    event.preventDefault()
    rows[Math.max(0, Math.min(rows.length - 1, i))]?.focus()
  }
  const folder = row.dataset.folder
  const open = folder !== undefined && folder in props.branches
  switch (event.key) {
    case 'ArrowDown': return focus(index + 1)
    case 'ArrowUp': return focus(index - 1)
    case 'Home': return focus(0)
    case 'End': return focus(rows.length - 1)
    case 'ArrowRight':
      if (folder !== undefined && !open) {
        event.preventDefault()
        emit('toggle', folder)
      }
      return
    case 'ArrowLeft':
      if (open) {
        event.preventDefault()
        emit('toggle', folder)
      } else if (row.dataset.parent) {
        focus(rows.findIndex((r) => r.dataset.folder === row.dataset.parent))
      }
  }
}
</script>

<template>
  <ul class="ftree" :class="{ 'ftree--nested': folders.length > 0 }" role="list" @keydown="onKeydown">
    <li v-for="node in nodes" :key="node.aim" :data-drop="node.name">
      <button
        type="button"
        class="frow frow--folder"
        :class="{ 'is-aimed': aimed === node.aim }"
        data-row
        :data-folder="node.name"
        :data-aim="node.aim"
        :aria-expanded="node.branch !== null"
        :aria-busy="node.busy"
        :aria-controls="unfolded(node.branch) ? node.id : undefined"
        @click="$event.detail < 2 && emit('toggle', node.name)"
        @dblclick="emit('enter', node.name)"
      >
        <UiIcon name="chevron-right" size="sm" class="frow__chev" />
        <span class="ftype ftype--sm ftype--folder"><UiIcon name="folder" /></span>
        <span class="fileline__body">
          <span class="fileline__name" :title="node.name">{{ node.name }}</span>
          <UiLoader v-if="node.busy" size="sm" />
        </span>
        <FolderMarks :folder="node.card.folder" />
        <span class="frow__when text-muted">{{ node.count }}</span>
      </button>

      <ul v-if="node.branch && unfolded(node.branch)" :id="node.id" class="ftree__branch" :class="{ 'is-held': node.busy }" role="list">
        <li v-for="file in node.branch.files" :key="file.id">
          <FileRow
            :file="file" :parent="node.name"
            :active="active === file.id" :aimed="aimed === 'file:' + file.id"
            @open="emit('open', $event)"
          />
        </li>
        <li v-if="node.branch.error" class="ftree__note text-warn">
          <span>{{ node.branch.error }}</span>
          <button type="button" class="btn btn--ghost btn--sm" @click="emit('retry', node.name)">{{ t('files.retry') }}</button>
        </li>
        <li v-else-if="node.branch.files.length === 0" class="ftree__note">{{ t('files.emptyFolder') }}</li>
        <li v-if="node.branch.meta?.next">
          <button
            type="button" class="btn btn--ghost btn--sm ftree__more" :class="{ 'is-busy': node.branch.loading === 'more' }"
            :disabled="node.branch.loading === 'more'" @click="emit('more', node.name)"
          >
            <UiLoader v-if="node.branch.loading === 'more'" size="sm" /><UiIcon v-else name="chevron-down" size="sm" />
            <span>{{ t('files.more', { n: num(node.branch.meta.total - node.branch.files.length) }) }}</span>
          </button>
        </li>
      </ul>
    </li>

    <li v-for="file in files" :key="file.id">
      <FileRow
        :file="file" :show-folder="showFolder"
        :active="active === file.id" :aimed="aimed === 'file:' + file.id"
        @open="emit('open', $event)"
      />
    </li>
  </ul>
</template>
