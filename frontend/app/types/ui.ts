export type Visibility = 'SHARED' | 'PRIVATE' | 'NO_STORE'

export interface CacheTarget {
  bucketId: string
  folder?: string
  maxAge: number | null
  visibility: Visibility | null
  /** A folder's empty fields mean "as the bucket": what the bucket has. */
  inherited?: { maxAge: number | null; visibility: Visibility | null }
}

export interface Option { value: string | number; label: string }

/** One action of a menu. Menus are built from lists of these, so a context menu and a
 *  dropdown offering the same actions are one list, not two templates. */
export interface MenuAction {
  icon: string
  label: string
  run: () => unknown
  danger?: boolean
  /** Starts a new group: a divider goes above it. */
  group?: boolean
}

/** Where the file manager is: the bucket's root as a tree, every file flat, or one folder. */
export type FilePlace = { kind: 'root' } | { kind: 'all' } | { kind: 'folder'; name: string }

/** What a change in the file manager touched: the folders whose files changed (null is the
 *  root), and a folder that now has another name — or none, when it was deleted. */
export interface FilesChange {
  folders?: (string | null)[]
  renamed?: { from: string; to: string | null }
}

/** An image's processing on upload; a switch that is off sends null. */
export interface ImageSettings {
  resize: boolean
  maxWidth: number | null
  maxHeight: number | null
  compress: boolean
  quality: number
  convert: boolean
  format: string
}
