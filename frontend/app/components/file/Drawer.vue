<script setup lang="ts">
// A file's card: what it is, where it is served, and its temporary links.
import type { FileItem, ShareLink } from '~/types/panel'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ bucketId: string; file: FileItem | null; linksVersion: number; removing?: boolean }>()
const emit = defineEmits<{ view: [file: FileItem]; rename: [file: FileItem]; move: [file: FileItem]; link: [file: FileItem]; remove: [file: FileItem] }>()
const { t, plural, bytes, left } = useLang()

const links = ref<ShareLink[] | null>(null)
const failed = ref<string | null>(null)
const badge = computed(() => kind(props.file?.content.mime))
const urls = computed(() => {
  const file = props.file
  if (!file) return []
  return [
    ...(file.publicUrl ? [{ url: file.publicUrl, channel: 'o', label: t('file.urlPublic'), hint: t('file.urlPublicHint') }] : []),
    { url: file.privateUrl, channel: 'p', label: t('file.urlToken'), hint: t('file.urlTokenHint') },
  ]
})
const ticking = (link: ShareLink) => (toDate(link.expiresAt)?.getTime() ?? 0) > Date.now()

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
// A link issued or revoked: the ones shown are held until the list says what became of them.
const { acting, act } = useActing()
watch(() => props.linksVersion, () => act(load))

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
  await act(async () => {
    if (!(await attempt(() => api.delete(`/buckets/${props.bucketId}/links/${link.id}`)))) return
    await load()
    toast.ok(t('link.revoked'))
  })
}
</script>

<template>
  <UiModal v-model:open="open" variant="modal--drawer" labelledby="drawer-file-title" :locked="removing">
    <div v-if="file" class="modal__inner">
      <header class="modal__header">
        <span class="ftype" :class="`ftype--${badge.kind}`"><UiIcon :name="badge.icon" /></span>
        <div class="grow">
          <h2 id="drawer-file-title" class="modal__title break">{{ file.name }}</h2>
        </div>
        <button type="button" class="icon-btn icon-btn--ghost" :aria-label="t('file.view')" :data-hint="t('file.view')" :disabled="removing" @click="emit('view', file)">
          <UiIcon name="eye" />
        </button>
        <button type="button" class="icon-btn icon-btn--ghost modal__close" autofocus :disabled="removing" :aria-label="t('common.close')" :data-hint="t('common.close')" @click="open = false">
          <UiIcon name="x" />
        </button>
      </header>

      <div class="modal__body">
        <section class="fcard">
          <h3 class="fcard__title">{{ t('modal.file.id') }}</h3>
          <div class="url-row file-id">
            <span class="url-row__value mono">{{ file.id }}</span>
            <UiCopyButton class="icon-btn--sm" :value="file.id" :label="t('modal.file.copyId')" />
          </div>
        </section>

        <section class="fcard">
          <h3 class="fcard__title">{{ t('modal.file.about') }}</h3>
          <dl class="facts">
            <div class="facts__row">
              <dt><UiIcon :name="file.public ? 'globe' : 'lock'" size="sm" /> {{ t('modal.file.access') }}</dt>
              <dd><span class="tone" :class="file.public ? 'tone--ok' : 'tone--brand'">{{ t(file.public ? 'file.public' : 'file.private') }}</span></dd>
            </div>
            <div class="facts__row">
              <dt><UiIcon name="folder" size="sm" /> {{ t('modal.file.folder') }}</dt>
              <dd>{{ file.folder ?? t('files.bucketRoot') }}</dd>
            </div>
            <div class="facts__row">
              <dt><UiIcon :name="badge.icon" size="sm" /> {{ t('modal.file.type') }}</dt>
              <dd>
                <template v-if="file.content.extension">{{ file.content.extension.toUpperCase() }} </template>
                <span class="facts__note mono">{{ file.content.mime }}</span>
              </dd>
            </div>
            <div class="facts__row">
              <dt><UiIcon name="database" size="sm" /> {{ t('modal.file.size') }}</dt>
              <dd>{{ bytes(file.content.size) }}</dd>
            </div>
            <div class="facts__row">
              <dt><UiIcon name="calendar" size="sm" /> {{ t('table.uploaded') }}</dt>
              <dd>{{ dateTime(file.createdAt) }}</dd>
            </div>
            <div class="facts__row">
              <dt><UiIcon name="clock" size="sm" /> {{ t('modal.file.retention') }}</dt>
              <dd v-if="file.expiresAt === null">{{ t('time.forever') }}</dd>
              <dd v-else>{{ left(file.expiresAt) }} <span class="facts__note">{{ dateTime(file.expiresAt) }}</span></dd>
            </div>
          </dl>
        </section>

        <section class="fcard">
          <h3 class="fcard__title">{{ t('modal.file.permanent') }}</h3>
          <div class="stack">
            <div v-for="row in urls" :key="row.channel" class="link-row">
              <span class="tone chan" :class="`chan--${row.channel}`">/{{ row.channel }}</span>
              <span class="link-row__body">
                <span class="fcard__name">{{ row.label }}</span>
                <span class="text-sm text-muted">{{ row.hint }}</span>
                <span class="fcard__url mono" :title="row.url">{{ row.url }}</span>
              </span>
              <span class="link-row__actions">
                <UiCopyButton class="icon-btn--ghost icon-btn--sm" :value="row.url" :label="t('link.copy')" />
                <UiOpenLink class="icon-btn--ghost icon-btn--sm" :href="row.url" />
              </span>
            </div>
          </div>
        </section>

        <section class="fcard">
          <h3 class="fcard__title">{{ t('links.title') }} <span class="fcard__hint">{{ t('modal.file.linksNote') }}</span> <UiLoader v-if="acting && links" /></h3>
          <div class="stack" :class="{ 'is-held': acting }" data-file-links>
            <span v-if="failed" class="text-sm text-warn">{{ failed }}</span>
            <UiLoader v-else-if="links === null" />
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
                <UiCopyButton class="icon-btn--ghost icon-btn--sm" :value="link.url" :label="t('link.copy')" />
                <UiOpenLink class="icon-btn--ghost icon-btn--sm" :href="link.url" />
                <button type="button" class="icon-btn icon-btn--ghost icon-btn--sm" data-revoke :aria-label="t('link.revoke')" :data-hint="t('link.revokeOne')" @click="revoke(link)">
                  <UiIcon name="x-circle" size="sm" />
                </button>
              </span>
            </div>
          </div>
        </section>

        <section class="fcard">
          <h3 class="fcard__title">{{ t('modal.file.hash') }}</h3>
          <div class="url-row">
            <span class="fcard__hash mono">{{ file.content.hash }}</span>
            <UiCopyButton class="icon-btn--ghost icon-btn--sm" :value="file.content.hash" :label="t('modal.file.copyHash')" />
          </div>
        </section>
      </div>

      <footer class="modal__footer">
        <button type="button" class="btn btn--ghost btn--sm" :disabled="removing" @click="emit('rename', file)"><UiIcon name="edit" size="sm" /> <span>{{ t('modal.file.name') }}</span></button>
        <button type="button" class="btn btn--ghost btn--sm" :disabled="removing" @click="emit('move', file)"><UiIcon name="folder" size="sm" /> <span>{{ t('modal.file.folder') }}</span></button>
        <button type="button" class="btn btn--ghost btn--sm" :disabled="removing" @click="emit('link', file)"><UiIcon name="link" size="sm" /> <span>{{ t('modal.file.link') }}</span></button>
        <button type="button" class="btn btn--danger btn--sm" :class="{ 'is-busy': removing }" :disabled="removing" @click="emit('remove', file)"><UiLoader v-if="removing" size="sm" /><UiIcon v-else name="trash" size="sm" /> <span>{{ t('common.delete') }}</span></button>
      </footer>
    </div>
  </UiModal>
</template>
