import type { Lang } from '~/composables/useLang'

/**
 * The documentation's page of updates, at the section of a version. The docs make the anchor
 * of the heading "2.1.0" out of its digits, #210; a pre-release goes to its release.
 */
export function updatesPage(lang: Lang, version?: string): string {
  const page = `https://winterframe.net/${lang}/apps/s5w/upgrading`
  return version ? `${page}#${version.replace(/-.*/, '').replaceAll('.', '')}` : page
}
