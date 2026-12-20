import type { Folder } from '~/types/panel'
import type { FilePlace } from '~/types/ui'

/** The file's kind for its badge: a css modifier and an icon. */
export function kind(mime: string | null | undefined): { kind: string; icon: string } {
  const type = mime ?? ''
  if (type.startsWith('image/')) return { kind: 'image', icon: 'image' }
  if (type.startsWith('video/')) return { kind: 'video', icon: 'film' }
  if (type.startsWith('audio/')) return { kind: 'audio', icon: 'music' }
  if (/zip|gzip|tar/.test(type)) return { kind: 'arch', icon: 'archive' }
  return { kind: 'doc', icon: 'file' }
}

/** `text` says it all (a tooltip, a screen reader); `short`, when the chip needs fewer words. */
export interface FolderMark { icon: string; tone: string; text: string; short?: string }

/** A folder's marks: closed, with a retention, with its own cache. */
export function folderMarks(folder: Folder): FolderMark[] {
  const marks: FolderMark[] = []
  if (!folder.public) marks.push({ icon: 'lock', tone: 'brand', text: t('folder.mark.private') })
  if (folder.retention.id > 0) {
    const key = 'retention.' + folder.retention.name
    marks.push({ icon: 'clock', tone: 'warn', text: t('folder.mark.retention', { value: '@' + key }), short: t(key) })
  }
  const { maxAge, visibility } = folder.cache
  if (maxAge !== null || visibility !== null) {
    const vars: Record<string, string> = {}
    if (visibility !== null) vars.vis = '@cache.visibility.' + visibility.name
    if (maxAge !== null) vars.age = maxAge + ' s'
    const key = visibility !== null && maxAge !== null ? 'folder.mark.cacheBoth' : visibility !== null ? 'folder.mark.cacheVis' : 'folder.mark.cacheAge'
    marks.push({ icon: 'zap', tone: 'temp', text: t(key, vars), short: t('folder.mark.cacheShort') })
  }
  return marks
}

export const RETENTIONS = ['NONE', 'DAY', 'WEEK', 'MONTH', 'QUARTER', 'HALF_YEAR', 'YEAR']

// The file manager's place lives in `?folder=`: absent — the root as a tree; `*` — every
// file flat (a folder's name cannot hold one); a name — that folder. `/` is an old root link.
const ALL_FILES = '*'

export function placeOf(folder: string | null | undefined): FilePlace {
  if (folder === ALL_FILES) return { kind: 'all' }
  if (!folder || folder === '/') return { kind: 'root' }
  return { kind: 'folder', name: folder }
}

/** The `?folder=` value of a place; undefined drops it from the address. */
export function folderParam(place: FilePlace): string | undefined {
  return place.kind === 'root' ? undefined : place.kind === 'all' ? ALL_FILES : place.name
}
