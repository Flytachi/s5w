<script setup lang="ts">
import type { FileFeed, FileItem, FilePage, FolderCard } from '~/types/panel'
import type { FilePlace, FilesChange, MenuAction } from '~/types/ui'
import type { Act } from '~/composables/useActing'

// The manager fills the window and scrolls inside its own blocks: the toolbar, the
// breadcrumb and the pages stay where they are however long the list is.
definePageMeta({ fit: true })

const route = useRoute()
const id = computed(() => String(route.params.id))
const { t, plural, num } = useLang()
const bucket = useBucketHeader()

/** Tiles in one portion: more than a large screen holds. */
const TILES = 60

const { query, set } = useListQuery({ page: 1, limit: 20, search: null, folder: null as string | null, sort: 'created', dir: 'desc' })
const place = computed(() => placeOf(query.value.folder))
const searching = computed(() => !!query.value.search)
const tree = computed(() => place.value.kind === 'root' && !searching.value)

// Rows or tiles — the viewer's own habit, kept on this device.
const LAYOUT_KEY = 'files.layout'
const tiles = ref(recall(LAYOUT_KEY) === 'tiles')

// Searching from the root looks everywhere; inside a folder — in that folder.
const request = computed(() => {
  const here = place.value
  const folder = here.kind === 'folder' ? here.name : tree.value ? '/' : null
  // Rows come in pages; tiles start from the first one and go on as they are scrolled.
  return { ...query.value, folder, ...(tiles.value ? { page: 1, limit: TILES } : {}) }
})
// Both views of one search ask the same: the list reloads only when the question changes.
const requestKey = computed(() => JSON.stringify(request.value))
// Where the list is from: a folder, the root or all the files of this bucket.
const placeKey = computed(() => `${id.value}:${query.value.folder ?? ''}`)

// Tiles: what follows the first page. Declared here, for the first load starts right below.
const feed = reactive({ loading: false, error: null as string | null })
// How many tiles a reload after an action brings back, so that the place in the list stays.
let keep = 0

const { data, error, refresh } = useAsyncData(
  () => `files-${id.value}`,
  () => load(),
  { watch: [id, requestKey] },
)

/* ---------- tiles: the list goes on by itself ---------- */

function feedAfter(cursor: string, limit: number) {
  const { page: _, ...question } = request.value
  return api.get<FileFeed>(`/panel/buckets/${id.value}/files/feed`, { ...question, cursor, limit })
}

async function load() {
  const key = requestKey.value
  const at = placeKey.value
  const count = tiles.value ? keep : 0
  keep = 0
  feed.error = null
  const page = await api.get<FilePage>(`/panel/buckets/${id.value}/files`, request.value)
  while (page.next && page.data.length < count && key === requestKey.value) {
    const part = await feedAfter(page.next, Math.min(100, Math.max(5, count - page.data.length)))
    page.data.push(...part.data)
    page.next = part.next
  }
  return { ...page, key, at }
}

async function loadMore() {
  const from = data.value
  // The list on the screen may still answer the previous question: its cursor fits no other.
  if (!from?.next || feed.loading || from.key !== requestKey.value) return
  feed.loading = true
  feed.error = null
  try {
    const part = await feedAfter(from.next, TILES)
    if (data.value === from) data.value = { ...from, data: [...from.data, ...part.data], next: part.next }
  } catch (err) {
    if (data.value === from) feed.error = (err instanceof Error && err.message) || t('error.request')
  } finally {
    feed.loading = false
  }
}

// The list on the screen does not answer the question asked: there is none yet, or it is the
// previous place's. The manager itself stands from the first frame, at its full size.
const stale = computed(() => data.value?.key !== requestKey.value)
const { acting, act: hold } = useActing()
const waiting = computed(() => stale.value || acting.value)
// A new order, page or search keeps the old rows, pale, till the answer comes. Another place
// does not: the files of the one just left are not its own.
const shown = computed(() => (data.value?.at === placeKey.value ? data.value : null))

const cards = computed(() => data.value?.folders ?? [])
const card = computed(() => {
  const here = place.value
  return here.kind === 'folder' ? cards.value.find((c) => c.folder.name === here.name) ?? null : null
})
// A folder's card knows its count before its files come.
const count = computed(() => {
  if (!stale.value) return data.value?.meta.total ?? null
  return searching.value ? null : card.value?.files ?? null
})
// Folders head the first page of the root and of a search in the whole bucket; the pages
// after it are files only. Every list brings all the folders, so they are searched here.
const treeFolders = computed(() => {
  if (data.value?.meta.current !== 1 || place.value.kind === 'folder') return []
  const search = query.value.search
  if (search) return cards.value.filter((c) => matches(c.folder.name, search))
  return tree.value ? cards.value : []
})
const sorts = computed(() => [
  { key: 'created', label: t('sort.by.date') },
  { key: 'name', label: t('sort.by.name') },
  { key: 'type', label: t('sort.by.type') },
  { key: 'size', label: t('sort.by.size') },
])

const order = computed(() => ({ sort: query.value.sort, dir: query.value.dir }))
const { branches, toggle: toggleBranch, close: closeBranch, more, retry, reload, recount } = useFileBranches(id, order)

const linkTo = (next: FilePlace) => ({ query: { ...route.query, folder: folderParam(next), page: undefined } })
const go = (next: FilePlace) => set({ folder: folderParam(next) ?? null, page: 1 })
// A found folder opens whole: the search that found it would hide most of its files.
const openFolder = (name: string) => set({ folder: name, page: 1, search: null })

// In the tree a change inside folders is theirs alone: they are held and asked again, and the
// root — whose answer counts the files of every folder — is left in peace.
const held = ref<string[]>([])
const inFolders = (folders: (string | null)[]): folders is string[] =>
  tree.value && !tiles.value && folders.length > 0 && folders.every((name) => cards.value.some((c) => c.folder.name === name))

async function holdFolders(names: string[], run: () => Promise<unknown>) {
  held.value = [...held.value, ...names]
  try {
    await run()
  } finally {
    const left = [...held.value]
    for (const name of names) left.splice(left.indexOf(name), 1)
    held.value = left
  }
}
const act: Act = (run, folders = []) => (inFolders(folders) ? holdFolders(folders, run) : hold(run))

async function recountFolders(names: string[]) {
  const bucketId = id.value
  const totals = new Map(await Promise.all([...new Set(names)].map(async (name) => [name, await recount(name)] as const)))
  if (!data.value || bucketId !== id.value) return
  data.value = {
    ...data.value,
    folders: data.value.folders.map((c) => ({ ...c, files: totals.get(c.folder.name) ?? c.files })),
  }
}

/** After an action: the folders it touched, or the whole list with the open ones among them. */
async function changed({ folders = [], renamed }: FilesChange = {}) {
  if (!renamed && inFolders(folders)) return holdFolders(folders, () => recountFolders(folders))
  if (renamed) closeBranch(renamed.from)
  const here = place.value
  if (renamed && here.kind === 'folder' && here.name === renamed.from) {
    // The open folder was renamed or deleted: the list follows it, or goes up to the root.
    await go(renamed.to === null ? { kind: 'root' } : { kind: 'folder', name: renamed.to })
    return
  }
  keep = data.value?.data.length ?? 0
  await Promise.all([reload(folders, true), refresh()])
}

const folders = reactive(useFolderActions(id, bucket, changed, act))
const files = reactive(useFileActions(id, changed, act))
const activeFile = computed(() => (files.viewerOpen || files.drawerOpen ? files.selected?.id ?? null : null))
// The viewer's arrows walk the list its file is in: the page, or an open folder's branch.
const neighbours = computed(() => {
  const lists = [data.value?.data ?? [], ...Object.values(branches.value).map((branch) => branch.files)]
  return lists.find((list) => list.some((file) => file.id === files.selected?.id)) ?? []
})
const placeFolder = computed(() => (place.value.kind === 'folder' ? place.value.name : ''))

// A double click goes into a folder: the branch its first click has just opened closes again.
const DOUBLE_CLICK_MS = 600
let opened = { name: '', at: 0 }
function toggle(name: string) {
  opened = { name, at: performance.now() }
  toggleBranch(name)
}
function enter(name: string) {
  if (opened.name === name && performance.now() - opened.at < DOUBLE_CLICK_MS && name in branches.value) closeBranch(name)
  openFolder(name)
}

/* ---------- files dropped on the list ---------- */

// Over a folder or anything in its branch — that folder (`data-drop`), elsewhere in the
// manager — the place being shown. Nowhere while a dialog covers the list.
const uploader = useTemplateRef<{ add: (files: File[], folder: string) => void }>('uploader')
const dropTo = useFileDrop(
  computed(() => !files.uploadOpen),
  (el) => {
    if (document.querySelector('dialog[open]') || !el.closest('.fm')) return null
    return el.closest<HTMLElement>('[data-drop]')?.dataset.drop ?? placeFolder.value
  },
  (dropped, folder) => {
    uploader.value?.add(dropped, folder)
    files.upload(folder)
  },
)

/* ---------- menus: a right click, a long press, the breadcrumb ---------- */

function fileMenu(file: FileItem): MenuAction[] {
  return [
    { icon: 'info', label: t('file.details'), run: () => files.details(file) },
    { icon: 'eye', label: t('file.view'), run: () => files.view(file) },
    { icon: 'copy', label: t('file.copyLink'), run: () => files.copyLink(file) },
    { icon: 'link', label: t('file.tempLink'), run: () => files.issueLink(file) },
    { icon: 'edit', label: t('file.rename'), run: () => files.place(file, 'rename'), group: true },
    { icon: 'folder', label: t('file.move'), run: () => files.place(file, 'move') },
    { icon: 'trash', label: t('common.delete'), run: () => files.remove(file), danger: true, group: true },
  ]
}

/** `inside` — the menu of the folder being shown, which has nowhere to open. */
function folderMenu(target: FolderCard, inside = false): MenuAction[] {
  return [
    ...(inside ? [] : [{ icon: 'arrow-right', label: t('common.open'), run: () => openFolder(target.folder.name) }]),
    { icon: 'upload', label: t('files.uploadHere'), run: () => files.upload(target.folder.name) },
    { icon: 'edit', label: t('common.edit'), run: () => folders.edit(target.folder), group: true },
    { icon: 'zap', label: t('bucket.cachePolicy'), run: () => folders.cache(target.folder) },
    { icon: 'trash', label: t('common.delete'), run: () => folders.remove(target), danger: true, group: true },
  ]
}

const rootMenu = computed<MenuAction[]>(() => [
  { icon: 'upload', label: t('files.upload'), run: () => files.upload() },
  { icon: 'folder-plus', label: t('files.newFolder'), run: () => folders.create() },
])
const placeMenu = computed(() => (card.value ? folderMenu(card.value, true) : rootMenu.value))

// What a right click or a long press aimed at: a row's `data-aim` — `file:<id>` or
// `folder:<name>` — or null for the list itself, whose menu is the place's.
const aim = ref<string | null>(null)
const menuOpen = ref(false)
const aimed = computed(() => {
  if (dropTo.value) return `folder:${dropTo.value}`
  return menuOpen.value ? aim.value : null
})

function findFile(fileId: string): FileItem | undefined {
  return data.value?.data.find((file) => file.id === fileId)
    ?? Object.values(branches.value).flatMap((branch) => branch.files).find((file) => file.id === fileId)
}

const menu = computed(() => {
  const key = aim.value ?? ''
  const at = key.indexOf(':')
  const value = key.slice(at + 1)
  if (key.startsWith('file:')) {
    const file = findFile(value)
    if (file) return fileMenu(file)
  }
  if (key.startsWith('folder:')) {
    const target = cards.value.find((c) => c.folder.name === value)
    if (target) return folderMenu(target)
  }
  return placeMenu.value
})

// The two views of a bucket: its folders as a tree, or every file in one list.
const views = computed(() => [
  { kind: 'root', icon: 'folder', label: t('files.byFolders'), on: place.value.kind !== 'all' },
  { kind: 'all', icon: 'layers', label: t('files.all'), on: place.value.kind === 'all' },
] as const)

// The button shows the layout a click switches to, not the current one.
const layoutSwitch = computed(() => (tiles.value
  ? { icon: 'list', label: t('files.showRows') }
  : { icon: 'grid', label: t('files.showTiles') }))

function toggleTiles() {
  tiles.value = !tiles.value
  remember(LAYOUT_KEY, tiles.value ? 'tiles' : 'rows')
  scroller.value?.scrollTo({ top: 0 })
  if (query.value.page !== 1) set({ page: 1 })
}

/* ---------- the list's own scroll ---------- */

// A new place, page or order starts from the top: of the list, or of the page where the
// screen is too low for the list to scroll on its own.
const scroller = ref<HTMLElement | null>(null)
watch(() => route.fullPath, () => {
  scroller.value?.scrollTo({ top: 0 })
  window.scrollTo({ top: 0 })
})

// The end of the tiles coming near asks for more. It is watched anew after every portion:
// one that leaves the end in sight moves nothing, and the observer would stay silent.
const tail = useTemplateRef<HTMLElement>('tail')
watch([tail, data, () => feed.loading], ([el], _, onCleanup) => {
  if (!el || feed.loading || feed.error) return
  const list = scroller.value
  const observer = new IntersectionObserver(
    (entries) => entries.some((entry) => entry.isIntersecting) && loadMore(),
    // On a low screen the page scrolls, not the list.
    { root: list && getComputedStyle(list).overflowY !== 'visible' ? list : null, rootMargin: '600px 0px' },
  )
  observer.observe(el)
  onCleanup(() => observer.disconnect())
}, { flush: 'post' })
// The viewer's arrows go past what has been scrolled to.
watch(() => files.viewerOpen && files.selected?.id, (shown) => {
  if (shown && tiles.value && shown === data.value?.data.at(-1)?.id) loadMore()
})

// The menus have no button any more: say once, under the list, how they open here.
const hint = computed(() => t(matchMedia('(pointer: coarse)').matches ? 'files.hint.touch' : 'files.hint.mouse'))
// On a phone the hint stands in the place of the files' count: once followed, it gives it back.
const LEARNED_KEY = 'files.menuUsed'
const learned = ref(recall(LEARNED_KEY) === '1')
watch(menuOpen, (value) => {
  if (!value || learned.value) return
  learned.value = true
  remember(LEARNED_KEY, '1')
})
</script>

<template>
  <div v-if="error" class="alert alert--danger" role="alert">
    <UiIcon name="alert-triangle" />
    <div class="alert__body"><div class="alert__text">{{ error.message }}</div></div>
  </div>

  <section v-else :class="['fm', { 'is-drop': dropTo !== null, 'is-waiting': waiting }]" :aria-label="t('nav.files')" :aria-busy="waiting">
    <div class="fm__bar">
      <FileCrumbs
        :bucket="bucket?.name ?? ''" :place="place" :card="card" :count="count"
        :actions="placeMenu" :root-to="linkTo({ kind: 'root' })"
      />
      <nav class="seg" :class="{ 'is-idle': !data }" :inert="!data" :aria-label="t('files.view')">
        <NuxtLink
          v-for="view in views" :key="view.kind"
          class="seg__item" :class="{ 'is-on': view.on }" :aria-current="view.on ? 'page' : undefined"
          :to="linkTo({ kind: view.kind })" :data-hint="view.label" :aria-label="view.label" replace
        >
          <UiIcon :name="view.icon" size="sm" /><span class="fm__label">{{ view.label }}</span>
        </NuxtLink>
      </nav>
      <div class="fm__tools" :class="{ 'is-searching': searching, 'is-idle': !data }" :inert="!data">
        <UiSearch :value="query.search" :placeholder="t(place.kind === 'folder' ? 'files.searchInFolder' : 'files.searchPlaceholder')" @search="set({ search: $event, page: 1 })" />
        <UiSortMenu :options="sorts" :sort="query.sort" :dir="query.dir" @change="set($event)" />
        <button
          type="button" class="icon-btn icon-btn--sm fm__btn"
          :aria-label="layoutSwitch.label" :data-hint="layoutSwitch.label" @click="toggleTiles"
        >
          <UiIcon :name="layoutSwitch.icon" />
        </button>
        <button type="button" class="icon-btn icon-btn--sm fm__btn fm__new" :aria-label="t('files.newFolder')" :data-hint="t('files.newFolder')" @click="folders.create()">
          <UiIcon name="folder-plus" />
        </button>
        <button type="button" class="btn btn--primary btn--sm" :aria-label="t('files.upload')" @click="files.upload(placeFolder)">
          <UiIcon name="upload" size="sm" /> <span class="fm__label">{{ t('files.upload') }}</span>
        </button>
      </div>
    </div>

    <UiContextMenu v-model:open="menuOpen" @aim="aim = $event">
      <div ref="scroller" class="fm__list">
        <template v-if="shown && (treeFolders.length > 0 || shown.data.length > 0)">
          <FileGrid
            v-if="tiles"
            :bucket-id="id" :folders="treeFolders" :files="shown.data" :show-folder="place.kind !== 'folder'"
            :active="activeFile" :aimed="aimed"
            @enter="openFolder" @open="files.view"
          />
          <FileTree
            v-else
            :folders="treeFolders" :files="shown.data" :branches="branches" :held="held"
            :show-folder="place.kind !== 'folder'"
            :active="activeFile" :aimed="aimed"
            @toggle="toggle" @enter="enter" @more="more" @retry="retry" @open="files.view"
          />
          <div v-if="tiles && shown.next" ref="tail" class="fgrid__tail text-sm text-muted">
            <template v-if="feed.error">
              <span class="text-warn">{{ feed.error }}</span>
              <button type="button" class="btn btn--ghost btn--sm" @click="loadMore">{{ t('files.retry') }}</button>
            </template>
            <UiLoader v-else />
          </div>
        </template>
        <div v-else-if="shown" class="empty">
          <UiIcon :name="place.kind === 'folder' ? 'folder' : 'file'" />
          <template v-if="searching">
            <div class="empty__title">{{ t('empty.nothing') }}</div>
            <div class="text-sm">{{ t('files.empty.search', { query: query.search ?? '' }) }}</div>
          </template>
          <template v-else>
            <div class="empty__title">{{ t(place.kind === 'folder' ? 'files.emptyFolder' : 'files.empty.title') }}</div>
            <div class="text-sm">{{ t('files.empty.hint') }}</div>
            <button type="button" class="btn btn--primary btn--sm mt-2" @click="files.upload(placeFolder)">
              <UiIcon name="upload" size="sm" /> <span>{{ t('files.upload') }}</span>
            </button>
          </template>
        </div>
      </div>
      <template #menu><UiMenuActions :actions="menu" /></template>
    </UiContextMenu>

    <div class="fm__foot" :class="{ 'is-learned': learned, 'fm__foot--pages': !tiles }">
      <span class="fm__hint grow text-xs text-muted">{{ hint }}</span>
      <span class="fm__count grow text-xs text-muted">{{ count === null ? '' : plural('files.count', count) }}</span>
      <span v-if="tiles && shown?.next" class="fm__shown text-xs text-muted">{{ t('files.shown', { n: num(shown.data.length), total: num(shown.meta.total) }) }}</span>
      <UiPagination v-if="!tiles && shown" :meta="shown.meta" />
    </div>

    <div v-if="waiting" class="fm__wait"><UiLoader size="xl" /></div>

    <div v-if="dropTo !== null" class="fm__drop">
      <UiIcon name="upload" size="sm" />
      <span>{{ dropTo ? t('files.dropTo', { folder: dropTo }) : t('files.dropToRoot') }}</span>
    </div>
  </section>

  <FolderFormModal v-model:open="folders.formOpen" :bucket-id="id" :folder="folders.editing" @created="folders.onCreated" @updated="folders.onUpdated" />
  <CachePolicyModal v-model:open="folders.cacheOpen" :target="folders.cacheTarget" @saved="act(() => changed())" />
  <FileViewer
    v-model:open="files.viewerOpen" :bucket-id="id" :file="files.selected" :list="neighbours"
    @show="files.view" @details="files.details"
  />
  <FileDrawer
    v-model:open="files.drawerOpen" :bucket-id="id" :file="files.selected" :links-version="files.linksVersion" :removing="files.removing"
    @view="files.view" @rename="files.place($event, 'rename')" @move="files.place($event, 'move')" @link="files.issueLink" @remove="files.remove"
  />
  <FilePlaceModal v-model:open="files.placeOpen" :bucket-id="id" :file="files.selected" :mode="files.placeMode" :folders="cards" @saved="files.onPlaced" />
  <FileLinkModal v-model:open="files.linkOpen" :bucket-id="id" :file="files.selected" @issued="files.onIssued" />
  <UploadModal ref="uploader" v-model:open="files.uploadOpen" :bucket-id="id" :bucket-name="bucket?.name ?? ''" :folders="cards" :folder="files.uploadFolder" @uploaded="files.onUploaded" />
</template>
