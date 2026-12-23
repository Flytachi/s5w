// The theme is set before the first paint by the inline script in <head>; this only
// switches it and remembers the choice. Nothing stored means "as the system": the head
// script follows prefers-color-scheme then, and so does the page, live.
export type ThemeMode = 'light' | 'dark' | 'system'

const KEY = 'theme'
const SYSTEM_DARK = '(prefers-color-scheme: dark)'
const dark = ref(false)
const mode = ref<ThemeMode>('system')

const systemDark = () => matchMedia(SYSTEM_DARK).matches

function apply(value: boolean) {
  dark.value = value
  if (value) document.documentElement.dataset.theme = 'dark'
  else delete document.documentElement.dataset.theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', value ? '#162033' : '#3b5bdb')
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

// While nothing is chosen the page follows the system, live; one listener for the page's life.
if (import.meta.client) {
  matchMedia(SYSTEM_DARK).addEventListener('change', (event) => {
    if (mode.value === 'system') apply(event.matches)
  })
}

export function useTheme() {
  onMounted(() => {
    dark.value = document.documentElement.dataset.theme === 'dark'
    mode.value = stored()
  })
  return {
    dark: readonly(dark),
    mode: readonly(mode),
    setMode,
    toggle: () => setMode(dark.value ? 'light' : 'dark'),
  }
}
