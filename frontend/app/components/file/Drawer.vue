<script setup lang="ts">
// A file's card: what it is, where it is served, and its temporary links.
import type { FileItem, ShareLink } from '~/types/panel'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ bucketId: string; file: FileItem | null; linksVersion: number }>()
const emit = defineEmits<{ rename: [file: FileItem]; move: [file: FileItem]; link: [file: FileItem]; remove: [file: FileItem] }>()
const { t, plural, bytes, left } = useLang()

const links = ref<ShareLink[] | null>(null)
const failed = ref<string | null>(null)
const badge = computed(() => kind(props.file?.content.mime))
const urls = computed(() => {
  const file = props.file
  if (!file) return []
  return [
    ...(file.publicUrl ? [{ url: file.publicUrl, channel: 'o', label: t('file.urlPublic') }] : []),
    { url: file.privateUrl, channel: 'p', label: t('file.urlToken') },
  ]
})
const ticking = (link: ShareLink) => (toDate(link.expiresAt)?.getTime() ?? 0) > Date.now()

// Pictures, video and sound are shown in the card itself, at once — the browser plays them
// by address, whatever the delivery's headers. A public file comes from its /o address; a
// private one through a 5-minute link issued as the card opens and stored nowhere.
const PREVIEW_TTL = 300
const PREVIEW_TTL_KEY = '@modal.link.min5'
const media = computed(() => {
  const value = badge.value.kind
  return value === 'image' || value === 'video' || value === 'audio' ? value : null
})
interface Preview { src: string | null; status: 'idle' | 'issuing' | 'loading' | 'ready' | 'failed' }
const preview = reactive<Preview>({ src: null, status: 'idle' })

watch([open, () => props.file?.id, () => props.file?.publicUrl], ([isOpen, , publicUrl]) => {
  preview.src = null
  preview.status = 'idle'
  if (!isOpen || !media.value) return
  if (publicUrl) {
    preview.src = publicUrl
    preview.status = 'loading'
  } else {
    reveal()
  }
}, { immediate: true })

async function reveal() {
  const slug = props.file?.id
  if (!slug) return
  preview.status = 'issuing'
  try {
    const link = await api.post<ShareLink>(`/buckets/${props.bucketId}/files/${slug}/link`, {
      ttl: PREVIEW_TTL, disposition: 0, maxDownloads: null, note: '', revocable: false,
    })
    // The card may have been closed or moved to another file while the link was issued.
    if (!open.value || props.file?.id !== slug) return
    preview.src = link.url
    preview.status = 'loading'
  } catch {
    if (props.file?.id === slug) preview.status = 'failed'
  }
}

async function load() {
  const slug = props.file?.id
  if (!open.value || !slug) return
  failed.value = null
  try {
    const list = await api.get<ShareLink[]>(`/buckets/${props.bucketId}/files/${slug}/links`)
    // While it loaded, the card may have been closed or opened on another file.
    if (props.file?.id === slug) links.value = list
  } catch (err) {
    failed.value = (err as Error).message || t('file.listFailed')
  }
}

watch([open, () => props.file?.id], ([isOpen, slug], [wasOpen, before]) => {
  if (!isOpen) return
  if (!wasOpen || before !== slug) links.value = null
  load()
}, { immediate: true })
watch(() => props.linksVersion, load)

function state(link: ShareLink): { tone: string; text: string; live: boolean } {
  if (link.revoked) return { tone: 'mute', text: t('link.dead.revoked'), live: false }
  if (!ticking(link)) return { tone: 'mute', text: t('link.dead.expired'), live: false }
  if (link.maxDownloads !== null && link.downloads >= link.maxDownloads) return { tone: 'mute', text: t('link.dead.limit'), live: true }
  return { tone: 'ok', text: left(link.expiresAt), live: true }
}

function facts(link: ShareLink): string {
  return [
    t(link.disposition.name === 'ATTACHMENT' ? 'link.byDownload' : 'link.byOpening'),
    link.maxDownloads === null ? plural('link.downloads', link.downloads) : t('link.downloadedOf', { done: link.downloads, max: link.maxDownloads }),
  ].join(' · ')
}

async function revoke(link: ShareLink) {
  const ok = await confirmDialog({ title: t('link.revokeTitle'), html: esc(t('link.revokeText')), confirmLabel: t('link.revoke') })
  if (!ok || link.id === null) return
  if (!(await attempt(() => api.delete(`/buckets/${props.bucketId}/links/${link.id}`)))) return
  toast.ok(t('link.revoked'))
  load()
}
</script>

<template>
  <UiModal v-model:open="open" variant="modal--drawer" labelledby="drawer-file-title">
    <div v-if="file" class="modal__inner">
      <header class="modal__header">
        <span class="ftype" :class="`ftype--${badge.kind}`"><UiIcon :name="badge.icon" /></span>
        <div class="grow">
          <h2 id="drawer-file-title" class="modal__title break">{{ file.name }}</h2>
          <div class="card__subtitle mono">{{ file.id }}</div>
        </div>
        <button type="button" class="icon-btn icon-btn--ghost modal__close" :aria-label="t('common.close')" @click="open = false">
          <UiIcon name="x" />
        </button>
      </header>

      <div class="modal__body">
        <div v-if="media" class="fpreview" :class="[`fpreview--${media}`, `is-${preview.status}`]">
          <div v-if="preview.src && preview.status !== 'failed'" class="fpreview__stage">
            <img
              v-if="media === 'image'" class="fpreview__media" :src="preview.src" :alt="file.name" decoding="async"
              @load="preview.status = 'ready'" @error="preview.status = 'failed'"
            >
            <video
              v-else-if="media === 'video'" class="fpreview__media" :src="preview.src" controls playsinline preload="metadata"
              @loadedmetadata="preview.status = 'ready'" @error="preview.status = 'failed'"
            />
            <audio
              v-else class="fpreview__media" :src="preview.src" controls preload="metadata"
              @loadedmetadata="preview.status = 'ready'" @error="preview.status = 'failed'"
            />
            <UiOpenLink
              class="icon-btn--sm fpreview__open" :href="preview.src"
              :title="file.public ? t('link.openNew') : t('file.previewNote', { ttl: PREVIEW_TTL_KEY })"
            />
          </div>
          <p v-else-if="preview.status === 'failed'" class="fpreview__note">
            <UiIcon name="alert-triangle" size="sm" />
            <span class="grow">{{ t('file.previewFailed') }}</span>
            <UiOpenLink v-if="preview.src" class="icon-btn--ghost icon-btn--sm" :href="preview.src" />
          </p>
          <div v-else class="fpreview__stage" aria-busy="true" />
        </div>
        <p v-else class="fpreview fpreview--none">
          <span v-if="file.content.extension" class="badge mono">.{{ file.content.extension }}</span>
          <span>{{ t('file.previewNone') }}</span>
        </p>

        <div class="row mt-1">
          <template v-if="file.public">
            <span class="tone chan chan--o">/o</span><span class="text-sm text-muted">{{ t('file.openToAll') }}</span>
          </template>
          <template v-else>
            <span class="tone chan chan--p">/p</span><span class="text-sm text-muted">{{ t('file.tokenOnly') }}</span>
          </template>
        </div>

        <dl class="kv mt-3">
          <dt>{{ t('modal.file.size') }}</dt><dd>{{ bytes(file.content.size) }}</dd>
          <dt>{{ t('modal.file.type') }}</dt><dd class="mono">{{ file.content.mime }}</dd>
          <dt>{{ t('modal.file.folder') }}</dt><dd>{{ file.folder ?? t('files.bucketRoot') }}</dd>
          <dt>{{ t('table.uploaded') }}</dt><dd>{{ dateTime(file.createdAt) }}</dd>
          <dt>{{ t('modal.file.retention') }}</dt>
          <dd>{{ file.expiresAt === null ? t('time.forever') : `${left(file.expiresAt)} (${dateTime(file.expiresAt)})` }}</dd>
        </dl>

        <div class="field__label mt-3">{{ t('modal.file.content') }}</div>
        <div class="secret mt-1">
          <span>{{ file.content.hash }}</span>
          <UiCopyButton class="icon-btn--sm" :value="file.content.hash" :label="t('modal.file.copyHash')" />
        </div>

        <div class="field__label mt-3">{{ t('modal.file.permanent') }}</div>
        <div class="stack mt-1">
          <div v-for="row in urls" :key="row.channel" class="url-row">
            <span class="tone chan" :class="`chan--${row.channel}`">/{{ row.channel }}</span>
            <span class="url-row__value mono" :title="row.label">{{ row.url }}</span>
            <UiCopyButton class="icon-btn--ghost icon-btn--sm" :value="row.url" />
            <UiOpenLink class="icon-btn--ghost icon-btn--sm" :href="row.url" />
          </div>
        </div>

        <div class="field__label mt-3">{{ t('links.title') }}</div>
        <p class="text-sm text-muted">{{ t('modal.file.linksNote') }}</p>
        <div class="stack mt-1" data-file-links>
          <span v-if="failed" class="text-sm text-warn">{{ failed }}</span>
          <span v-else-if="links === null" class="text-sm text-muted">{{ t('file.loading') }}</span>
          <span v-else-if="links.length === 0" class="text-sm text-muted">{{ t('file.noLinks') }}</span>
          <div v-for="link in links ?? []" v-else :key="link.id ?? link.url" class="link-row" :class="{ 'is-off': !state(link).live }">
            <span class="tone chan chan--t">/t</span>
            <span class="link-row__body">
              <span class="link-row__head">
                <span class="tone" :class="`tone--${state(link).tone}`">{{ state(link).text }}</span>
                <span v-if="link.note" class="text-sm">{{ link.note }}</span>
              </span>
              <span class="text-sm text-muted">{{ facts(link) }}</span>
            </span>
            <span v-if="!link.revoked && ticking(link)" class="link-row__actions">
              <UiCopyButton class="icon-btn--ghost icon-btn--sm" :value="link.url" :title="t('link.copy')" />
              <UiOpenLink class="icon-btn--ghost icon-btn--sm" :href="link.url" />
              <button type="button" class="icon-btn icon-btn--ghost icon-btn--sm" data-revoke :aria-label="t('link.revoke')" :title="t('link.revokeOne')" @click="revoke(link)">
                <UiIcon name="x-circle" size="sm" />
              </button>
            </span>
          </div>
        </div>
      </div>

      <footer class="modal__footer">
        <button type="button" class="btn btn--ghost btn--sm" @click="emit('rename', file)"><UiIcon name="edit" size="sm" /> <span>{{ t('modal.file.name') }}</span></button>
        <button type="button" class="btn btn--ghost btn--sm" @click="emit('move', file)"><UiIcon name="folder" size="sm" /> <span>{{ t('modal.file.folder') }}</span></button>
        <button type="button" class="btn btn--ghost btn--sm" @click="emit('link', file)"><UiIcon name="link" size="sm" /> <span>{{ t('modal.file.link') }}</span></button>
        <button type="button" class="btn btn--danger btn--sm" @click="emit('remove', file)"><UiIcon name="trash" size="sm" /> <span>{{ t('common.delete') }}</span></button>
      </footer>
    </div>
  </UiModal>
</template>
