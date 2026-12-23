// The bucket list behind the sidebar's accordion. Loaded once, refreshed after a page
// creates or deletes a bucket and after files come and go: it shows how full each one is.
import type { Bucket, Page } from '~/types/panel'

const list = ref<Bucket[]>([])
// No buckets yet is not the same as no buckets: till the first answer the list is unknown.
const state = ref<'loading' | 'ready' | 'failed'>('loading')
let loaded: Promise<void> | null = null

async function load(): Promise<void> {
  list.value = (await api.get<Page<Bucket>>('/buckets', { limit: 100 })).data
  state.value = 'ready'
}

// Files land one after another: one request answers for all of a moment's.
const USAGE_MS = 500
const usageTimers = new Map<string, ReturnType<typeof setTimeout>>()

/** One bucket changed — its files, its settings: it alone is asked again. */
export function refreshUsage(id: string) {
  if (usageTimers.has(id)) return
  usageTimers.set(id, setTimeout(async () => {
    usageTimers.delete(id)
    try {
      const fresh = await api.get<Bucket>(`/buckets/${id}`)
      list.value = list.value.map((bucket) => (bucket.id === id ? fresh : bucket))
    } catch {
      // the figure stays as it was: the next change asks again
    }
  }, USAGE_MS))
}

export function useBuckets() {
  if (!loaded) {
    if (state.value === 'failed') state.value = 'loading'
    loaded = load().catch(() => {
      loaded = null
      state.value = 'failed'
    })
  }
  return {
    buckets: readonly(list),
    state: readonly(state),
    refresh: () => (loaded = load()),
  }
}
