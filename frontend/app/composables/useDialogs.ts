// The open dialogs, the last opened on top. The page stays locked while any is open, and
// what has to live inside the top one — the copy fallback's textarea: everything outside a
// modal dialog is inert — asks for it here instead of guessing from the document's order.
const stack: HTMLDialogElement[] = []

export function pushDialog(el: HTMLDialogElement) {
  stack.push(el)
  document.documentElement.dataset.scrollLock = ''
}

export function dropDialog(el: HTMLDialogElement) {
  const at = stack.indexOf(el)
  if (at >= 0) stack.splice(at, 1)
  if (stack.length === 0) delete document.documentElement.dataset.scrollLock
}

export const topDialog = (): HTMLDialogElement | null => stack.at(-1) ?? null
