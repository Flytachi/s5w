// Files dragged in from the computer. The whole window is watched, not one element: dropped
// beside the target, the browser would open the file in place of the panel and cut the
// uploads off. `aim` says what the pointer is over — null where files are not taken.
export function useFileDrop<T>(active: Ref<boolean>, aim: (el: Element) => T | null, take: (files: File[], at: T) => void) {
  const { t } = useLang()
  const over = shallowRef<T | null>(null)
  // A drag held still repeats dragover at least twice a second; silence means it is over.
  // A cancelled one does not always say so.
  const SILENCE_MS = 900
  let silence: ReturnType<typeof setTimeout> | undefined
  const reset = () => {
    clearTimeout(silence)
    over.value = null
  }

  const carriesFiles = (event: DragEvent) => event.dataTransfer?.types.includes('Files') ?? false
  const under = (event: DragEvent) => {
    const el = event.target instanceof Element ? event.target : (event.target as Node | null)?.parentElement
    return el ? aim(el) : null
  }

  function onDragOver(event: DragEvent) {
    if (!carriesFiles(event)) return
    event.preventDefault()
    clearTimeout(silence)
    silence = setTimeout(reset, SILENCE_MS)
    over.value = under(event)
    event.dataTransfer!.dropEffect = over.value === null ? 'none' : 'copy'
  }

  function onDragLeave(event: DragEvent) {
    // Null — the pointer has left the window, not one element for another.
    if (event.relatedTarget === null) reset()
  }

  function onDrop(event: DragEvent) {
    reset()
    if (!carriesFiles(event)) return
    event.preventDefault()
    const at = under(event)
    if (at === null) return
    // A directory comes as a File that cannot be read: it would only fail on its way.
    const items = [...event.dataTransfer!.items].filter((item) => item.kind === 'file')
    const files = items.filter((item) => !item.webkitGetAsEntry()?.isDirectory).map((item) => item.getAsFile()).filter((file) => file !== null)
    if (files.length < items.length) toast.show(t('upload.noDirectories'), { type: 'warn' })
    if (files.length > 0) take(files, at)
  }

  function listen(on: boolean) {
    const change = on ? window.addEventListener : window.removeEventListener
    change('dragover', onDragOver as EventListener)
    change('dragleave', onDragLeave as EventListener)
    change('drop', onDrop as EventListener)
  }

  watch(active, (value) => {
    listen(value)
    reset()
  })
  onMounted(() => active.value && listen(true))
  onBeforeUnmount(() => {
    listen(false)
    reset()
  })

  return over
}
