// The bucket list behind the sidebar's accordion. Loaded once, refreshed after a page
// creates or deletes a bucket and after files come and go: it shows how full each one is.
import type { Bucket, Page } from '~/types/panel'

const list = ref<Bucket[]>([])
let loaded: Promise<void> | null = null

async function load(): Promise<void> {
  list.value = (await api.get<Page<Bucket>>('/buckets', { limit: 100 })).data
}

// Files land one after another: one request answers for all of a moment's.
const USAGE_MS = 500
let usageTimer: ReturnType<typeof setTimeout> | undefined

/** Files were added or deleted: the used space is asked again. */
export function refreshUsage() {
  usageTimer ??= setTimeout(() => {
    usageTimer = undefined
    load().catch(() => {})
  }, USAGE_MS)
}

export function useBuckets() {
  if (!loaded) loaded = load().catch(() => { loaded = null })
  return {
    buckets: readonly(list),
    refresh: () => (loaded = load()),
  }
}
