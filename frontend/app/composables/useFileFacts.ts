// What a file's row and its tile both say about it: the badge of its kind, how old it is —
// or how long it has left — and the exact date behind that.
import type { FileItem } from '~/types/panel'

export function useFileFacts(file: () => FileItem) {
  const { ago, left } = useLang()
  const badge = computed(() => kind(file().content.mime))
  const expiring = computed(() => file().expiresAt !== null)
  const when = computed(() => {
    const { expiresAt, createdAt } = file()
    return expiresAt === null ? ago(createdAt) : left(expiresAt)
  })
  const whenTitle = computed(() => dateTime(file().expiresAt ?? file().createdAt))
  return { badge, expiring, when, whenTitle }
}
