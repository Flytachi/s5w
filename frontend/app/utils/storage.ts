// The browser's own storage, for a viewer's small habits: the theme, a hidden notice, the
// files' layout. It may refuse (private mode, blocked site data); then the choice is just
// not kept, and nothing fails.

export function recall(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

/** Keeps the value; `null` forgets it. */
export function remember(key: string, value: string | null) {
  try {
    if (value === null) localStorage.removeItem(key)
    else localStorage.setItem(key, value)
  } catch {
    // not kept: the choice lasts for this page only
  }
}
