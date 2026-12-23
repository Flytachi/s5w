// The open folders of the file tree. Each one's files come in pages of their own from the
// plain file list (the panel's list would count every folder again for nothing) and stay
// while the folder is open; after a change only the folders it touched are asked again.
import type { FileItem, Page, PageMeta } from '~/types/panel'

export interface Branch {
  files: FileItem[]
  meta: PageMeta | null
  /** `list` — its files from the start, `more` — the next ones after those shown. */
  loading: 'list' | 'more' | null
  error: string | null
}

const PAGE = 50

export function useFileBranches(bucketId: Readonly<Ref<string>>, order: Readonly<Ref<{ sort: string; dir: string }>>) {
  const branches = ref<Record<string, Branch>>({})
  // The latest request of each folder: an answer to an older one is dropped.
  const latest = new Map<string, number>()
  let seq = 0

  /** `quiet` — the files on the screen are only being checked: no sign of loading of its own. */
  async function fetch(name: string, page: number, quiet = false) {
    const branch = branches.value[name]
    if (!branch) return
    const mine = ++seq
    latest.set(name, mine)
    branch.loading = quiet ? null : page === 1 ? 'list' : 'more'
    branch.error = null
    try {
      const result = await api.get<Page<FileItem>>(`/buckets/${bucketId.value}/files`, { folder: name, page, limit: PAGE, ...order.value })
      if (latest.get(name) !== mine || branches.value[name] !== branch) return
      branch.files = page === 1 ? result.data : [...branch.files, ...result.data]
      branch.meta = result.meta
    } catch (err) {
      if (latest.get(name) === mine) branch.error = (err instanceof Error && err.message) || t('error.request')
    } finally {
      if (latest.get(name) === mine) branch.loading = null
    }
  }

  function close(name: string) {
    delete branches.value[name]
    latest.delete(name)
  }

  function toggle(name: string) {
    if (name in branches.value) return close(name)
    branches.value[name] = { files: [], meta: null, loading: 'list', error: null }
    fetch(name, 1)
  }

  function more(name: string) {
    const next = branches.value[name]?.meta?.next
    if (next) fetch(name, next)
  }

  /** The open ones among these folders load again from their first page. */
  function reload(names: Iterable<string | null>, quiet = false) {
    const open = [...new Set(names)].filter((name) => name !== null && name in branches.value) as string[]
    return Promise.all(open.map((name) => fetch(name, 1, quiet)))
  }

  watch(bucketId, () => {
    branches.value = {}
    latest.clear()
  })
  // Only a new order re-sorts the open folders; a page or a search elsewhere leaves them be.
  watch(() => `${order.value.sort}:${order.value.dir}`, () => reload(Object.keys(branches.value)))

  return { branches, toggle, close, more, retry: (name: string) => fetch(name, 1), reload }
}
