// Create, edit, cache policy and delete of a folder — the tree, the breadcrumb and the
// context menus of the file manager reach the same ones. `changed` is told what each one
// touched, so the manager asks again only for that.
import type { Bucket, Folder, FolderCard } from '~/types/panel'
import type { CacheTarget, FilesChange, Visibility } from '~/types/ui'
import type { Act } from '~/composables/useActing'

export function useFolderActions(
  bucketId: Readonly<Ref<string>>,
  bucket: Readonly<Ref<Bucket | null>>,
  changed: (change?: FilesChange) => Promise<unknown>,
  act: Act,
) {
  const formOpen = ref(false)
  const editing = ref<Folder | null>(null)
  const cacheOpen = ref(false)
  const cacheTarget = ref<CacheTarget | null>(null)

  function create() {
    editing.value = null
    formOpen.value = true
  }

  function edit(folder: Folder) {
    editing.value = folder
    formOpen.value = true
  }

  function cache(folder: Folder) {
    const own = bucket.value?.cache
    cacheTarget.value = {
      bucketId: bucketId.value,
      folder: folder.name,
      maxAge: folder.cache.maxAge,
      visibility: (folder.cache.visibility?.name ?? null) as Visibility | null,
      inherited: own ? { maxAge: own.maxAge, visibility: own.visibility.name as Visibility } : undefined,
    }
    cacheOpen.value = true
  }

  function onCreated(folder: Folder) {
    toast.ok(tb('folder.created', { name: folder.name }), t(folder.public ? 'folder.createdPublic' : 'folder.createdPrivate'))
    act(() => changed())
  }

  // Visibility and retention are the files' own fields too: the folder's open branch is stale.
  function onUpdated(folder: Folder) {
    toast.ok(tb('folder.saved', { name: folder.name }))
    const before = editing.value?.name
    act(() => changed({ folders: [folder.name], renamed: before && before !== folder.name ? { from: before, to: folder.name } : undefined }))
  }

  async function remove(card: FolderCard) {
    const name = card.folder.name
    const ok = await confirmDialog({
      title: t('folder.deleteTitle'),
      html: card.files > 0
        ? tb('folder.deleteText', { name, files: plural('files.count', card.files) }, ['name'])
        : tb('folder.deleteEmpty', { name }),
    })
    if (!ok) return
    await act(async () => {
      if (!(await attempt(() => api.delete(`/buckets/${bucketId.value}/folders/${encodeURIComponent(name)}`)))) return
      refreshUsage(bucketId.value)
      await changed({ renamed: { from: name, to: null } })
      toast.ok(tb('folder.deleted', { name }), card.files > 0 ? esc(t('folder.deletedWith', { files: plural('files.count', card.files) })) : undefined)
    })
  }

  return { formOpen, editing, cacheOpen, cacheTarget, create, edit, cache, remove, onCreated, onUpdated }
}
