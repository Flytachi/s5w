// Copying. The Clipboard API exists only in a secure context — https or localhost; a panel
// opened over plain http on a LAN address (a phone on the office Wi-Fi, a server without
// TLS) has no navigator.clipboard at all. There the old way stays: select a hidden
// textarea and run execCommand('copy'). The toast says "copied" only when something was.

// Where the hidden textarea may take the focus: everything outside an open modal <dialog>
// is inert, and an open menu holds the focus inside itself — a textarea outside them could
// not be focused or selected. Next to the focus there is always such a place; with nothing
// focused (a tap on iOS does not move the focus) it is the top-most dialog.
function hostForCopy(): Element {
  return document.activeElement?.closest('dialog, [role="menu"]') ?? topDialog() ?? document.body
}

/** The pre-Clipboard-API copy; true when the browser says it copied our value. */
function copyBySelection(value: string): boolean {
  const focused = document.activeElement as HTMLElement | null
  const area = document.createElement('textarea')
  area.value = value
  // readonly — no keyboard on a phone; 16px — iOS zooms into smaller text on focus;
  // fixed and off-screen — neither the page nor a dialog jumps to it.
  area.setAttribute('readonly', '')
  area.style.cssText = 'position:fixed;top:0;left:-9999px;font-size:16px'
  hostForCopy().appendChild(area)

  // The value goes into the copy event as well: should a focus trap take the selection
  // away, the clipboard still gets the value and not whatever is selected instead.
  let handled = false
  const onCopy = (event: ClipboardEvent) => {
    if (!event.clipboardData) return
    event.clipboardData.setData('text/plain', value)
    event.preventDefault()
    handled = true
  }
  document.addEventListener('copy', onCopy, true)

  try {
    area.focus({ preventScroll: true })
    area.select()
    // iOS ignores select() on a textarea; a range selects there too.
    area.setSelectionRange(0, value.length)
    return document.execCommand('copy') && (handled || document.activeElement === area)
  } catch {
    return false
  } finally {
    document.removeEventListener('copy', onCopy, true)
    area.remove()
    window.getSelection()?.removeAllRanges()
    focused?.focus({ preventScroll: true })
  }
}

/** The Clipboard API, and the old way when it refuses (a permission policy, a document without focus). */
async function copyByApi(value: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(value)
    return true
  } catch {
    return copyBySelection(value)
  }
}

/** Puts `value` on the clipboard and says how it went; false — nothing was copied. */
export async function copyText(value: string): Promise<boolean> {
  // writeText runs before the first await: Safari allows it only inside the tap itself.
  const ok = window.isSecureContext && typeof navigator.clipboard?.writeText === 'function' ? await copyByApi(value) : copyBySelection(value)
  if (ok) toast.show(t('toast.copied'), { type: 'ok', timeout: 1800 })
  else toast.error(t('toast.copyFailed'))
  return ok
}

/** A copy that answers on the control itself: `copied` holds for a moment after success. */
export function useCopyFeedback(duration = 1500) {
  const copied = ref(false)
  let timer: ReturnType<typeof setTimeout> | undefined
  onBeforeUnmount(() => clearTimeout(timer))

  async function copy(value: string) {
    if (!(await copyText(value))) return
    copied.value = true
    clearTimeout(timer)
    timer = setTimeout(() => (copied.value = false), duration)
  }

  return { copied: readonly(copied), copy }
}
