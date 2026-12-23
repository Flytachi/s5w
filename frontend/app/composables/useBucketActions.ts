// Create, edit, cache policy and delete of a bucket — shared by the list and the
// bucket's own pages. `changed` is called whenever what is shown may be stale; `act` holds the
// list while the viewer's own action goes on, not when the background work is over.
import type { Bucket } from '~/types/panel'
import type { CacheTarget, Visibility } from '~/types/ui'
import type { Act } from './useActing'

export function useBucketActions(changed: () => Promise<unknown>, act: Act) {
  const { refresh } = useBuckets()
  const formOpen = ref(false)
  const editing = ref<Bucket | null>(null)
  const cacheOpen = ref(false)
  const cacheTarget = ref<CacheTarget | null>(null)

  const reload = () => {
    refresh()
    return changed()
  }

  /** One bucket's settings changed: the sidebar asks for that one, not for all of them. */
  const reloadOne = (id: string) => {
    refreshUsage(id)
    return act(changed)
  }

  function create() {
    editing.value = null
    formOpen.value = true
  }

  function edit(bucket: Bucket) {
    editing.value = bucket
    formOpen.value = true
  }

  function cache(bucket: Bucket) {
    cacheTarget.value = {
      bucketId: bucket.id,
      maxAge: bucket.cache.maxAge,
      visibility: bucket.cache.visibility.name as Visibility,
    }
    cacheOpen.value = true
  }

  async function onCreated(bucket: Bucket) {
    toast.info(tb('bucket.creating', { name: bucket.name }), t('bucket.creatingNote'))
    await act(reload)
    // A 202: the row exists, the directory not yet. Asked until the provisioner reports
    // ACTIVE — its actual work, not an animation.
    watchBucket(bucket.id, (status) => {
      if (status !== 'ACTIVE') return false
      toast.ok(tb('bucket.ready', { name: bucket.name }))
      reload()
      return true
    })
  }

  function onUpdated(bucket: Bucket) {
    toast.ok(tb('bucket.saved', { name: bucket.name }))
    reloadOne(bucket.id)
  }

  function onCached() {
    if (cacheTarget.value) reloadOne(cacheTarget.value.bucketId)
  }

  /** Irreversible and done in the background: PENDING at once, gone when the server stops answering for it. */
  async function remove(bucket: Bucket, after?: () => unknown) {
    const ok = await confirmDialog({ title: t('bucket.deleteTitle'), html: tb('bucket.deleteText', { name: bucket.name }) })
    if (!ok) return
    let sent = false
    await act(async () => {
      sent = await attempt(() => api.delete(`/buckets/${bucket.id}`))
      if (!sent) return
      toast.info(tb('bucket.deleting', { name: bucket.name }), t('bucket.deletingNote'))
      await (after ? after() : reload())
    })
    if (!sent) return
    watchBucket(bucket.id, (status) => {
      if (status !== 'GONE') return false
      toast.ok(tb('bucket.deleted', { name: bucket.name }))
      reload()
      return true
    })
  }

  return { formOpen, editing, cacheOpen, cacheTarget, create, edit, cache, remove, onCreated, onUpdated, onCached, reload }
}
