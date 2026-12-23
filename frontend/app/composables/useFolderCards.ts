// The folders of each bucket: the sidebar's tree shows them, the file manager hands over
// the list it already got after every load (so on its own page the sidebar asks nothing),
// and a bucket's list is fetched only when something shows it.
import type { FolderCard } from '~/types/panel'

const cards = ref<Record<string, FolderCard[]>>({})
const loading = new Set<string>()

/** A list equal to the one kept is not put again: the sidebar would redraw for nothing. */
function put(bucketId: string, list: FolderCard[]) {
  if (JSON.stringify(cards.value[bucketId]) !== JSON.stringify(list)) cards.value[bucketId] = list
}

/** Fetches a bucket's folders unless they are here or on their way. */
function load(bucketId: string) {
  if (bucketId in cards.value || loading.has(bucketId)) return
  loading.add(bucketId)
  api.get<FolderCard[]>(`/panel/buckets/${bucketId}/folders`)
    .then((list) => put(bucketId, list))
    .catch(() => {})
    .finally(() => loading.delete(bucketId))
}

/** Fetches again a list that is shown somewhere: its counts have changed. */
function reload(bucketId: string) {
  if (!(bucketId in cards.value)) return
  api.get<FolderCard[]>(`/panel/buckets/${bucketId}/folders`).then((list) => put(bucketId, list)).catch(() => {})
}

export function useFolderCards() {
  return { cards: readonly(cards), load, reload, put }
}
