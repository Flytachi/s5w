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
const LARGEST = 100

export function useFileBranches(bucketId: Readonly<Ref<string>>, order: Readonly<Ref<{ sort: string; dir: string }>>) {
  const branches = ref<Record<string, Branch>>({})
  // The latest request of each folder: an answer to an older one is dropped.
  const latest = new Map<string, number>()
  let seq = 0

  const ask = (name: string, page: number, limit: number) =>
    api.get<Page<FileItem>>(`/buckets/${bucketId.value}/files`, { folder: name, page, limit, ...order.value })

  /** As many files from the start as are shown now, in whole pages: "more" goes on from there. */
  async function again(name: string, shown: number): Promise<Page<FileItem>> {
    const want = Math.max(1, Math.ceil(shown / PAGE)) * PAGE
    if (want === PAGE) return ask(name, 1, PAGE)
    const parts = await Promise.all(Array.from({ length: Math.ceil(want / LARGEST) }, (_, i) => ask(name, i + 1, LARGEST)))
    const { meta } = parts[0]!
    return {
      data: parts.flatMap((part) => part.data).slice(0, want),
      meta: { ...meta, next: meta.total > want ? want / PAGE + 1 : null },
    }
  }

  /**
   * `quiet` — the files on the screen are only being checked: all of them stay, and there is
   * no sign of loading of its own.
   */
  async function fetch(name: string, page: number, quiet = false): Promise<number | null> {
    const branch = branches.value[name]
    if (!branch) return null
    const mine = ++seq
    latest.set(name, mine)
    branch.loading = quiet ? null : page === 1 ? 'list' : 'more'
    branch.error = null
    try {
      const result = await (quiet ? again(name, branch.files.length) : ask(name, page, PAGE))
      if (latest.get(name) !== mine || branches.value[name] !== branch) return null
      branch.files = page === 1 ? result.data : [...branch.files, ...result.data]
      branch.meta = result.meta
      return result.meta.total
    } catch (err) {
      if (latest.get(name) === mine) branch.error = (err instanceof Error && err.message) || t('error.request')
      return null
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

  /** One folder after a change inside it: its files, if it is open, and how many it holds now. */
  async function recount(name: string): Promise<number | null> {
    if (name in branches.value) return fetch(name, 1, true)
    try {
      return (await api.get<Page<FileItem>>(`/buckets/${bucketId.value}/files`, { folder: name, limit: 1 })).meta.total
    } catch {
      return null
    }
  }

  watch(bucketId, () => {
    branches.value = {}
    latest.clear()
  })
  // Only a new order re-sorts the open folders; a page or a search elsewhere leaves them be.
  watch(() => `${order.value.sort}:${order.value.dir}`, () => reload(Object.keys(branches.value)))

  return { branches, toggle, close, more, retry: (name: string) => fetch(name, 1), reload, recount }
}
