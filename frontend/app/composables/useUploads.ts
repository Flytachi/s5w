// The upload queue of the whole panel: it outlives the page and the dialog it was filled in,
// so a big file goes on while its owner looks at something else. Small files go in one
// request, heavy ones in 8 MiB chunks. The threshold is not cosmetic: in one request the
// server holds the whole body in memory, in chunks only a chunk, however big the file; and
// a break halfway costs one chunk, not all of it.
import type { FileItem, UploadSession } from '~/types/panel'
import type { ImageSettings } from '~/types/ui'

const CHUNK_THRESHOLD = 16 * 1024 * 1024
const CHUNK_SIZE = 8 * 1024 * 1024
const CHUNK_RETRIES = 3

export interface UploadItem {
  key: number
  bucket: { id: string; name: string }
  /** '' — the bucket's root; null — a draft that goes where its dialog says. */
  folder: string | null
  file: File
  /** A draft lies in the dialog; from `waiting` on the file is the queue's. */
  status: 'draft' | 'waiting' | 'working' | 'done' | 'failed'
  percent: number
  note: string
  badge: string
  upload: string | null
  xhr: XMLHttpRequest | null
  image: ImageSettings | null
  /** An object URL of the picture itself; null — an icon by the type. */
  thumb: string | null
}

class UploadError extends Error {
  constructor(public status: number, message: string) {
    super(message)
  }
}

const queue = ref<UploadItem[]>([])
/** What this run has already uploaded: such files leave the queue, the total keeps them. */
const passed = ref({ files: 0, bytes: 0 })
let running = false
let seq = 0

const sent = computed(() => queue.value.filter((item) => item.status !== 'draft'))
const active = computed(() => queue.value.filter((item) => item.status === 'waiting' || item.status === 'working'))
const broken = computed(() => queue.value.filter((item) => item.status === 'failed'))
const busy = computed(() => active.value.length > 0)
const percent = computed(() => {
  const size = passed.value.bytes + active.value.reduce((sum, item) => sum + item.file.size, 0)
  const loaded = passed.value.bytes + active.value.reduce((sum, item) => sum + (item.file.size * item.percent) / 100, 0)
  return size > 0 ? Math.floor((loaded / size) * 100) : 0
})

const alive = (item: UploadItem) => queue.value.some((q) => q.key === item.key)

// The tab holds the files: closed or reloaded, it takes the uploads with it. The browser
// asks in its own words. A lost session is different: there is nothing left to save.
function warn(event: BeforeUnloadEvent) {
  if (!session.lost) event.preventDefault()
}
watch(busy, (value) => (value ? window.addEventListener : window.removeEventListener)('beforeunload', warn))

/* ---------- who shows the bucket hears that a file has landed in it ---------- */

type Landed = (file: FileItem) => void
const listeners = new Map<string, Set<Landed>>()

function land(bucketId: string, file: FileItem) {
  const heard = listeners.get(bucketId)
  if (heard?.size) for (const listener of heard) listener(file)
  else useFolderCards().reload(bucketId)
}

function onLanded(bucketId: string, listener: Landed) {
  const heard = listeners.get(bucketId) ?? new Set()
  listeners.set(bucketId, heard.add(listener))
  onBeforeUnmount(() => heard.delete(listener))
}

/* ---------- the queue ---------- */

/** `folder` null — drafts; a folder — they are sent at once. */
function add(bucket: UploadItem['bucket'], files: File[], folder: string | null) {
  for (const file of files) {
    const image = IMAGE_MIMES.includes(file.type)
    queue.value.push({
      key: ++seq, bucket, folder, file, status: folder === null ? 'draft' : 'waiting',
      percent: 0, note: '', badge: '', upload: null, xhr: null,
      thumb: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
      image: image ? { resize: false, maxWidth: null, maxHeight: null, compress: false, quality: 82, convert: false, format: 'WEBP' } : null,
    })
  }
  if (folder !== null) run()
}

/** Sends the drafts of a bucket to the folder and gives its failed files one more try. */
function submit(bucketId: string, folder: string) {
  for (const item of queue.value) {
    if (item.bucket.id !== bucketId) continue
    if (item.status === 'draft') {
      item.folder = folder
      item.status = 'waiting'
    } else if (item.status === 'failed') {
      requeue(item)
    }
  }
  run()
}

function requeue(item: UploadItem) {
  Object.assign(item, { status: 'waiting', percent: 0, badge: '', note: '' })
}

function retry(item: UploadItem) {
  requeue(item)
  run()
}

// One by one, not in a batch: a bucket has one quota, and one at a time shows on which file
// it ran out. Looked up anew each time: files added meanwhile go too.
async function run() {
  if (running) return
  running = true
  passed.value = { files: 0, bytes: 0 }
  try {
    for (;;) {
      const item = queue.value.find((q) => q.status === 'waiting')
      if (!item) break
      await (item.file.size > CHUNK_THRESHOLD || item.upload ? sendChunked(item) : send(item))
    }
  } finally {
    running = false
  }
}

function forget(item: UploadItem) {
  queue.value = queue.value.filter((q) => q.key !== item.key)
  if (item.thumb) URL.revokeObjectURL(item.thumb)
}

/** Removed halfway: the request stops and the server drops what it already has. */
function drop(item: UploadItem) {
  forget(item)
  item.xhr?.abort()
  if (item.upload) api.delete(`/buckets/${item.bucket.id}/uploads/${item.upload}`).catch(() => {})
}

function dropAll(which: (item: UploadItem) => boolean = () => true) {
  for (const item of queue.value.filter(which)) drop(item)
}

/* ---------- sending ---------- */

function options(item: UploadItem) {
  const o = item.image
  return {
    format: o?.convert ? o.format : 'ORIGINAL',
    quality: o?.compress ? o.quality : null,
    maxWidth: o?.resize ? o.maxWidth || null : null,
    maxHeight: o?.resize ? o.maxHeight || null : null,
  }
}

function xhrSend<T>(method: string, url: string, body: XMLHttpRequestBodyInit, item: UploadItem, headers: Record<string, string> = {}, onProgress?: (loaded: number, total: number) => void): Promise<T> {
  return new Promise((resolve, reject) => {
    // Removed between two requests: there was nothing to abort then.
    if (!alive(item)) return reject(new UploadError(-1, t('upload.cancelled')))
    const xhr = new XMLHttpRequest()
    xhr.open(method, '/admin' + url)
    xhr.setRequestHeader('Accept', 'application/json')
    for (const [name, value] of Object.entries(headers)) xhr.setRequestHeader(name, value)
    // Only XHR reports upload progress — fetch has none.
    if (onProgress) xhr.upload.addEventListener('progress', (ev) => ev.lengthComputable && onProgress(ev.loaded, ev.total))
    xhr.addEventListener('load', () => {
      let data: unknown = null
      try {
        data = xhr.responseText ? JSON.parse(xhr.responseText) : null
      } catch {
        data = null
      }
      if (xhr.status === 401) toLogin()
      if (xhr.status >= 200 && xhr.status < 300) resolve(data as T)
      else reject(new UploadError(xhr.status, apiErrorBody(data).message || t('upload.rejected')))
    })
    xhr.addEventListener('error', () => reject(new UploadError(0, t('upload.connectionLost'))))
    xhr.addEventListener('abort', () => reject(new UploadError(-1, t('upload.cancelled'))))
    item.xhr = xhr
    xhr.send(body)
  })
}

/** Three tries per chunk: a network break alone is no reason to lose a gigabyte. */
async function withRetries<T>(attempt: () => Promise<T>, resync: () => Promise<boolean>): Promise<T> {
  for (let tries = 1; ; tries++) {
    try {
      return await attempt()
    } catch (err) {
      const status = (err as UploadError).status
      if (tries >= CHUNK_RETRIES || (status !== 0 && status !== 409)) throw err
      if (!(await resync())) throw err
      await new Promise((r) => setTimeout(r, 400 * tries))
    }
  }
}

function working(item: UploadItem, note: string) {
  item.status = 'working'
  item.badge = '0%'
  item.note = note
}

function progress(item: UploadItem, loaded: number, size: number) {
  item.percent = size > 0 ? Math.min(100, Math.round((loaded / size) * 100)) : 100
  item.badge = item.percent + '%'
}

function done(item: UploadItem, file: FileItem) {
  item.status = 'done'
  item.percent = 100
  item.badge = t('upload.done')
  item.upload = null
  item.note = file.processed?.applied ? file.processed.operations.join(', ') : file.deduplicated ? t('upload.dedup') : t('upload.noProcessing')
  passed.value = { files: passed.value.files + 1, bytes: passed.value.bytes + item.file.size }
  land(item.bucket.id, file)
  toast.ok(
    tb('upload.uploaded', { name: file.name }),
    file.processed?.applied ? `${bytes(file.processed.source.size)} → ${bytes(file.processed.result.size)}` : undefined,
  )
  setTimeout(() => forget(item), 2500)
}

function failed(item: UploadItem, err: UploadError, hint: string | null) {
  item.status = 'failed'
  item.percent = 100
  item.badge = err.status > 0 ? String(err.status) : t('upload.network')
  item.note = hint ?? err.message
  toast.show(tb('upload.failed', { name: item.file.name }), { type: 'error', detail: esc(err.message) })
}

/** One request: multipart through XHR for the progress. */
async function send(item: UploadItem) {
  const form = new FormData()
  form.append('file', item.file)
  if (item.folder) form.append('folder', item.folder)
  for (const [key, value] of Object.entries(options(item))) if (value !== null) form.append(key, String(value))
  working(item, t('upload.step.sending'))
  try {
    const file = await xhrSend<FileItem>('POST', `/buckets/${item.bucket.id}/files`, form, item, {}, (loaded, size) => progress(item, loaded, size))
    done(item, file)
  } catch (err) {
    if ((err as UploadError).status === -1) return
    failed(item, err as UploadError, (err as UploadError).status === 0 ? t('upload.retryHint') : null)
  }
}

/** In chunks: a session → PATCH by offset → complete. Progress moves inside a chunk. */
async function sendChunked(item: UploadItem) {
  const base = `/buckets/${item.bucket.id}/uploads`
  const size = item.file.size
  working(item, t('upload.step.prepare'))
  try {
    let session: UploadSession
    if (item.upload) {
      // Resuming a broken one: the server remembers how many bytes arrived.
      session = await api.get<UploadSession>(`${base}/${item.upload}`)
      working(item, t('upload.step.resume'))
    } else {
      session = await api.post<UploadSession>(base, { name: item.file.name, size, folder: item.folder || null, ...options(item) })
      // The content was found by its hash — nothing to upload.
      if (session.file) return done(item, session.file)
      if (!alive(item)) {
        // Removed while the session was being opened: nobody else knows about it.
        api.delete(`${base}/${session.id}`).catch(() => {})
        return
      }
      item.upload = session.id
      working(item, t('upload.step.sending'))
    }
    const step = session.chunkSize || CHUNK_SIZE
    let offset = session.offset
    progress(item, offset, size)
    while (offset < size) {
      const sent = offset
      const chunk = item.file.slice(sent, Math.min(sent + step, size))
      const res = await withRetries(
        () => xhrSend<UploadSession>('PATCH', `${base}/${item.upload}`, chunk, item, { 'Upload-Offset': String(sent), 'Content-Type': 'application/octet-stream' }, (loaded) => progress(item, sent + loaded, size)),
        async () => {
          // Before a retry, ask the server how much it really took.
          const fresh = await api.get<UploadSession>(`${base}/${item.upload}`)
          offset = fresh.offset
          return fresh.offset === sent
        },
      )
      offset = res.offset
      progress(item, offset, size)
    }
    item.note = t('upload.step.assemble')
    done(item, await api.post<FileItem>(`${base}/${item.upload}/complete`))
  } catch (err) {
    const status = (err as UploadError | ApiError).status
    if (status === -1) return
    failed(item, err instanceof UploadError ? err : new UploadError(status ?? 0, (err as Error).message), item.upload ? t('upload.resumeHint') : null)
  }
}

export function useUploads() {
  return { queue, sent, active, broken, busy, percent, passed: readonly(passed), add, submit, retry, drop, dropAll, onLanded }
}
