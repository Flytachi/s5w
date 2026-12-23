// What can be done to a file — the viewer, its card, rename and move, a temporary link, delete — and
// uploading. The tree's context menu, the card's buttons and the toolbar call the same ones;
// `changed` is told which folders' lists went stale.
import type { FileItem, ShareLink } from '~/types/panel'
import type { FilesChange } from '~/types/ui'
import type { Act } from '~/composables/useActing'

export function useFileActions(
  bucketId: Readonly<Ref<string>>,
  changed: (change: FilesChange) => Promise<unknown>,
  act: Act,
) {
  const selected = ref<FileItem | null>(null)
  const viewerOpen = ref(false)
  const drawerOpen = ref(false)
  const placeOpen = ref(false)
  const placeMode = ref<'rename' | 'move'>('rename')
  const linkOpen = ref(false)
  const linksVersion = ref(0)
  const removing = ref(false)
  const uploadOpen = ref(false)
  const uploadFolder = ref('')

  function view(file: FileItem) {
    selected.value = file
    // From the card: it may lie on top of the viewer it was opened from.
    drawerOpen.value = false
    viewerOpen.value = true
  }

  function details(file: FileItem) {
    selected.value = file
    drawerOpen.value = true
  }

  function place(file: FileItem, mode: 'rename' | 'move') {
    selected.value = file
    placeMode.value = mode
    placeOpen.value = true
  }

  function issueLink(file: FileItem) {
    selected.value = file
    linkOpen.value = true
  }

  const copyLink = (file: FileItem) => copyText(file.publicUrl ?? file.privateUrl)

  /** The upload dialog with its folder chosen: '' is the bucket's root. */
  function upload(folder = '') {
    uploadFolder.value = folder
    uploadOpen.value = true
  }

  function onPlaced(file: FileItem) {
    const from = selected.value?.folder ?? null
    selected.value = file
    toast.ok(tb('file.saved', { name: file.name }), file.folder ? esc(t('file.inFolder', { folder: file.folder })) : t('file.inRoot'))
    act(() => changed({ folders: [from, file.folder] }), [from, file.folder])
  }

  function onIssued(link: ShareLink) {
    // The file's card may be open behind: its list is stale now.
    linksVersion.value++
    showSecret({ title: t('link.issued'), value: link.url, html: esc(t('link.issuedNote')) })
    toast.info(t(link.id === null ? 'link.issuedUnlisted' : 'link.issuedListed'))
  }

  async function remove(file: FileItem) {
    const ok = await confirmDialog({ title: t('file.deleteTitle'), html: tb('file.deleteText', { name: file.name }) })
    if (!ok) return
    await act(async () => {
      removing.value = true
      const done = await attempt(() => api.delete(`/buckets/${bucketId.value}/files/${file.id}`))
      removing.value = false
      if (!done) return
      if (selected.value?.id === file.id) {
        drawerOpen.value = false
        viewerOpen.value = false
      }
      refreshUsage(bucketId.value)
      await changed({ folders: [file.folder] })
      toast.ok(tb('file.deleted', { name: file.name }))
    }, [file.folder])
  }

  // The queue uploads one file after another: one reload once it has been quiet a moment. It
  // goes on behind other work, so the list is not held for it.
  const UPLOAD_QUIET_MS = 800
  let reloadTimer: ReturnType<typeof setTimeout> | undefined
  const landed = new Set<string | null>()
  function onUploaded(file: FileItem) {
    landed.add(file.folder)
    clearTimeout(reloadTimer)
    reloadTimer = setTimeout(() => {
      changed({ folders: [...landed] })
      landed.clear()
    }, UPLOAD_QUIET_MS)
  }
  onBeforeUnmount(() => clearTimeout(reloadTimer))

  return {
    selected, viewerOpen, drawerOpen, placeOpen, placeMode, linkOpen, linksVersion, removing, uploadOpen, uploadFolder,
    view, details, place, issueLink, copyLink, upload, remove, onPlaced, onIssued, onUploaded,
  }
}
