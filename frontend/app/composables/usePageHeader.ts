// What the top bar shows: set by each page, read by the layout. A title key is
// translated live, so switching the language retitles the page without a reload.
export interface PageHeader {
  titleKey?: string
  title?: string
  status?: string
  /** The name is still on its way: a loader stands in its place. */
  loading?: boolean
}

export const usePageHeaderState = () => useState<PageHeader>('page-header', () => ({}))

/** The title as shown: a key in the current language, or a name as it is. */
export function pageTitle(header: PageHeader): string {
  return header.titleKey ? t(header.titleKey) : header.title ?? ''
}

export function usePageHeader(header: () => PageHeader) {
  const state = usePageHeaderState()
  watchEffect(() => {
    state.value = header()
  })
  useHead({ title: () => [pageTitle(state.value), 'S5W'].filter(Boolean).join(' — ') })
}
