// The theme is set before the first paint by the inline script in <head>; this only
// switches it and remembers the choice. Nothing stored means "as the system": the head
// script follows prefers-color-scheme then, and so does the page, live.
export type ThemeMode = 'light' | 'dark' | 'system'

const KEY = 'theme'
const SYSTEM_DARK = '(prefers-color-scheme: dark)'
const mode = ref<ThemeMode>('system')

const systemDark = () => matchMedia(SYSTEM_DARK).matches

function paint(value: boolean) {
  if (value) document.documentElement.dataset.theme = 'dark'
  else delete document.documentElement.dataset.theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', value ? '#162033' : '#3b5bdb')
}

// The whole page fades from one theme into the other as a picture (app.css): thousands of rows
// are not animated one by one. At once where the browser cannot, or less motion is asked for.
function apply(value: boolean) {
  if (value === (document.documentElement.dataset.theme === 'dark')) return
  if (!document.startViewTransition || matchMedia('(prefers-reduced-motion: reduce)').matches) return paint(value)
  // Skipped by the next click or in a hidden tab: the theme is set all the same.
  document.startViewTransition(() => paint(value)).ready.catch(() => {})
}

function stored(): ThemeMode {
  const value = recall(KEY)
  return value === 'light' || value === 'dark' ? value : 'system'
}

function setMode(next: ThemeMode) {
  mode.value = next
  remember(KEY, next === 'system' ? null : next)
  apply(next === 'system' ? systemDark() : next === 'dark')
}

// From the system's theme first to the opposite one, so that a click is seen at once; then to the
// other, and back to the system.
function cycle() {
  const [seen, other]: ThemeMode[] = systemDark() ? ['dark', 'light'] : ['light', 'dark']
  setMode(mode.value === 'system' ? other! : mode.value === other ? seen! : 'system')
}

// While nothing is chosen the page follows the system, live; one listener for the page's life.
if (import.meta.client) {
  matchMedia(SYSTEM_DARK).addEventListener('change', (event) => {
    if (mode.value === 'system') apply(event.matches)
  })
}

export function useTheme() {
  onMounted(() => {
    mode.value = stored()
  })
  return {
    mode: readonly(mode),
    setMode,
    cycle,
  }
}
