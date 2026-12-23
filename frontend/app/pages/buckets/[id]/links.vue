<script setup lang="ts">
import type { CountedPage, LinkCard, LinkCounts } from '~/types/panel'

const route = useRoute()
const id = computed(() => String(route.params.id))
const { t, plural, num, ago, left } = useLang()
useBucketHeader()

const { query, set } = useListQuery({ page: 1, limit: 15, search: null, sort: 'created', dir: 'desc' })
const requestKey = computed(() => JSON.stringify(query.value))
const { data, error, refresh } = useAsyncData(
  () => `links-${id.value}`,
  async () => {
    const key = requestKey.value
    return { ...(await api.get<CountedPage<LinkCard, LinkCounts>>(`/panel/buckets/${id.value}/links`, query.value)), key }
  },
  { watch: [id, requestKey] },
)
// The page stands from the first frame; what waits is its figures and rows. The rows of the
// previous question stay, pale, until the new ones come.
const { acting, act } = useActing()
const waiting = computed(() => acting.value || data.value?.key !== requestKey.value)
const searching = computed(() => !!query.value.search)
const sorts = computed(() => [
  { key: 'created', label: t('sort.by.created') },
  { key: 'file', label: t('sort.by.file') },
  { key: 'mode', label: t('sort.by.mode') },
  { key: 'state', label: t('sort.by.state') },
])
const DEAD: Record<string, string> = { revoked: 'link.dead.revoked', expired: 'link.dead.expired', exhausted: 'link.dead.limit' }
const downloadTone = (card: LinkCard) => {
  const rest = (card.link.maxDownloads ?? 0) - card.link.downloads
  return rest <= 0 ? 'danger' : rest <= 1 ? 'warn' : 'mute'
}

async function revoke(card: LinkCard) {
  const ok = await confirmDialog({ title: t('link.revokeTitle'), html: esc(t('link.revokeText')), confirmLabel: t('link.revoke') })
  if (!ok || card.link.id === null) return
  await act(async () => {
    if (!(await attempt(() => api.delete(`/buckets/${id.value}/links/${card.link.id}`)))) return
    await refresh()
    toast.ok(t('link.revoked'))
  })
}

async function revokeAll() {
  const ok = await confirmDialog({ title: t('link.revokeAllTitle'), html: esc(t('link.revokeAllText')), confirmLabel: t('links.revokeAll') })
  if (!ok) return
  await act(async () => {
    if (!(await attempt(() => api.delete(`/buckets/${id.value}/links`)))) return
    await refresh()
    toast.ok(t('link.allRevoked'), t('link.allRevokedNote'))
  })
}

async function purge(state: 'revoked' | 'expired') {
  const prefix = state === 'revoked' ? 'link.purgeRevoked' : 'link.purgeExpired'
  const ok = await confirmDialog({ title: t(prefix + 'Title'), html: esc(t(prefix + 'Text')), confirmLabel: t('common.delete') })
  if (!ok) return
  await act(async () => {
    let removed = 0
    if (!(await attempt(async () => (removed = (await api.delete<{ removed: number }>(`/buckets/${id.value}/links/purge/${state}`)).removed)))) return
    await refresh()
    toast.show(removed === 0 ? t('link.nothingToPurge') : plural('link.purged', removed), { type: removed === 0 ? 'info' : 'ok' })
  })
}
</script>

<template>
  <div v-if="error" class="alert alert--danger" role="alert">
    <UiIcon name="alert-triangle" />
    <div class="alert__body"><div class="alert__text">{{ error.message }}</div></div>
  </div>

  <template v-else>
    <div class="grid grid--4 metrics-row mb-3">
      <UiStat icon="link" tone="ok" :value="data?.counts.active" :label="t('links.stat.active')" :note="t('links.stat.activeNote')" />
      <UiStat icon="layers" tone="brand" :value="data?.counts.total" :label="t('links.stat.issued')" :note="t('links.stat.issuedNote')" />
      <UiStat icon="x-circle" tone="danger" :value="data?.counts.revoked" :label="t('links.stat.revoked')" :note="t('links.stat.revokedNote')" />
      <UiStat icon="clock" tone="warn" :value="data?.counts.expired" :label="t('links.stat.expired')" :note="t('time.expired')" />
    </div>

    <div class="card panel panel--links panel--fill" :class="{ 'is-waiting': waiting }" :aria-busy="waiting">
      <div class="card__header">
        <div>
          <h2 class="card__title">{{ t('links.title') }}</h2>
          <div class="card__subtitle">{{ t('links.subtitleBefore') }} <span class="mono">/t</span> {{ t('links.subtitleAfter') }}</div>
        </div>
        <div class="card__spacer" />
        <div class="panel__tools" :class="{ 'is-idle': !data }" :inert="!data">
          <UiSearch :value="query.search" :placeholder="t('links.searchPlaceholder')" @search="set({ search: $event, page: 1 })" />
          <UiSortMenu menu-class="only-cards" :options="sorts" :sort="query.sort" :dir="query.dir" @change="set($event)" />
          <UiRowMenu>
            <template #trigger>
              <button type="button" class="icon-btn icon-btn--sm fm__btn" :disabled="acting" :aria-label="t('common.actions')" :data-hint="t('common.actions')">
                <UiIcon name="more-v" />
              </button>
            </template>
            <UiMenuItem icon="trash" danger :disabled="!data?.counts.revoked" @select="purge('revoked')">{{ t('links.purgeRevoked') }} <span class="text-muted">{{ num(data?.counts.revoked ?? 0) }}</span></UiMenuItem>
            <UiMenuItem icon="clock" danger :disabled="!data?.counts.expired" @select="purge('expired')">{{ t('links.purgeExpired') }} <span class="text-muted">{{ num(data?.counts.expired ?? 0) }}</span></UiMenuItem>
            <div class="dropdown__divider" role="separator" />
            <UiMenuItem icon="x-circle" danger :disabled="!data?.counts.active" @select="revokeAll">{{ t('links.revokeAll') }} <span class="text-muted">{{ num(data?.counts.active ?? 0) }}</span></UiMenuItem>
          </UiRowMenu>
        </div>
      </div>

      <div class="panel__scroll">
        <table v-if="data" class="table table--cards">
          <thead>
            <tr>
              <UiSortTh field="file" :label="t('table.file')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh field="mode" :label="t('table.mode')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh :label="t('table.downloads')" :sort="query.sort" :dir="query.dir" />
              <UiSortTh field="state" :label="t('table.state')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh field="created" :label="t('table.createdF')" :sort="query.sort" :dir="query.dir" class="col-optional" @change="set($event)" />
              <th><span class="visually-hidden">{{ t('common.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="card in data.data" :key="card.link.id ?? card.link.url" :class="{ 'is-dimmed': card.state !== 'active' }">
              <td data-primary>
                <div class="fileline">
                  <span class="ftype ftype--video"><UiIcon name="link" /></span>
                  <span class="fileline__body">
                    <span class="fileline__name">{{ card.file?.name ?? t('link.fileGone') }}</span>
                    <span class="fileline__meta linkmeta">
                      <UiCopyCode v-if="card.file" :value="card.file.slug" :label="t('modal.file.copyId')" />
                      <span v-if="card.link.note !== ''" class="linkmeta__note" :data-hint="card.link.note">{{ card.link.note }}</span>
                    </span>
                  </span>
                </div>
              </td>
              <td :data-label="t('table.mode')" data-half>
                <span class="tone" :class="card.link.disposition.name === 'ATTACHMENT' ? 'tone--brand' : 'tone--mute'">
                  {{ t(card.link.disposition.name === 'ATTACHMENT' ? 'link.mode.download' : 'link.mode.view') }}
                </span>
              </td>
              <td :data-label="t('table.downloads')" data-half>
                <span v-if="card.link.maxDownloads === null" class="text-sm nowrap">{{ card.link.downloads }} <span class="text-muted">{{ t('link.noLimit') }}</span></span>
                <span v-else class="tone" :class="`tone--${downloadTone(card)}`">{{ card.link.downloads }} / {{ card.link.maxDownloads }}</span>
              </td>
              <td :data-label="t('table.state')" data-half class="text-sm nowrap">
                <span v-if="card.state !== 'active'" class="tone tone--danger">{{ t(DEAD[card.state] ?? 'link.dead.revoked') }}</span>
                <span v-else :title="dateTime(card.link.expiresAt)">{{ left(card.link.expiresAt) }}</span>
              </td>
              <td :data-label="t('table.createdF')" data-half class="text-sm nowrap col-optional" :title="dateTime(card.createdAt)">
                <span class="text-muted">{{ ago(card.createdAt) }}</span>
              </td>
              <!-- In rows the note stands under the file's name; a card has a line for it. -->
              <td v-if="card.link.note !== ''" :data-label="t('table.note')" class="only-cards text-sm text-muted break">{{ card.link.note }}</td>
              <td data-actions>
                <div v-if="card.state === 'active'" class="row-actions">
                  <UiCopyButton class="icon-btn--ghost" :value="card.link.url" :label="t('link.copy')" />
                  <UiOpenLink class="icon-btn--ghost" :href="card.link.url" />
                  <button type="button" class="icon-btn icon-btn--ghost text-danger" :aria-label="t('link.revoke')" :data-hint="t('link.revoke')" @click="revoke(card)">
                    <UiIcon name="x-circle" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="data?.data.length === 0" class="empty">
          <UiIcon name="link" />
          <template v-if="searching">
            <div class="empty__title">{{ t('empty.nothing') }}</div>
            <div class="text-sm">{{ t('links.empty.search', { query: query.search ?? '' }) }}</div>
          </template>
          <template v-else>
            <div class="empty__title">{{ t('links.empty.title') }}</div>
            <div class="text-sm">{{ t('links.empty.hint') }}</div>
          </template>
        </div>
      </div>
      <UiPagination v-if="data" :meta="data.meta" />
      <div v-if="waiting" class="panel__wait"><UiLoader size="xl" /></div>
    </div>
  </template>
</template>
