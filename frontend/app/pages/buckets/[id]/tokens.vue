<script setup lang="ts">
import type { AccessToken, AccessTokenSecret, CountedPage, TokenCounts } from '~/types/panel'

const route = useRoute()
const id = computed(() => String(route.params.id))
const { t, plural, num, ago, left } = useLang()
useBucketHeader()
const info = useInfo()

const { query, set } = useListQuery({ page: 1, limit: 15, search: null, sort: 'created', dir: 'desc' })
const requestKey = computed(() => JSON.stringify(query.value))
const { data, error, refresh } = useAsyncData(
  () => `tokens-${id.value}`,
  async () => {
    const key = requestKey.value
    return { ...(await api.get<CountedPage<AccessToken, TokenCounts>>(`/panel/buckets/${id.value}/tokens`, query.value)), key }
  },
  { watch: [id, requestKey] },
)
// The page stands from the first frame; what waits is its figures and rows. The rows of the
// previous question stay, pale, until the new ones come.
const waiting = computed(() => acting.value > 0 || data.value?.key !== requestKey.value)

// An action holds the rows until the list shows what it has done: its request and the
// reload after it are one wait.
const acting = ref(0)
async function act(run: () => Promise<unknown>) {
  acting.value++
  try {
    await run()
  } finally {
    acting.value--
  }
}
const issueOpen = ref(false)
const searching = computed(() => !!query.value.search)
const sorts = computed(() => [
  { key: 'created', label: t('sort.by.issued') },
  { key: 'name', label: t('sort.by.name') },
  { key: 'access', label: t('sort.by.access') },
  { key: 'state', label: t('sort.by.state') },
  { key: 'used', label: t('sort.by.used_at') },
])
const isFull = (token: AccessToken) => token.access.name === 'FULL'
const isLive = (token: AccessToken) => token.status.name === 'ACTIVE' && !token.expired

function check(secret: string, full: boolean) {
  const base = info.value?.baseUrl ?? location.origin
  return { command: `curl -H "Authorization: Bearer ${secret}" ${base}/v1/check`, hint: t(full ? 'token.checkFull' : 'token.checkBasic') }
}

function onIssued(issued: AccessTokenSecret) {
  act(refresh)
  showSecret({ title: t('token.issued'), value: issued.token, check: check(issued.token, isFull(issued.accessToken)) })
}

async function rotate(token: AccessToken) {
  const ok = await confirmDialog({
    title: t('token.rotateTitle'),
    html: tb('token.rotateText', { name: token.name }, []),
    confirmLabel: t('token.rotateConfirm'),
    tone: 'brand',
  })
  if (!ok) return
  await act(async () => {
    let rotated: AccessTokenSecret | null = null
    if (!(await attempt(async () => (rotated = await api.post<AccessTokenSecret>(`/buckets/${id.value}/tokens/${token.id}/rotate`))))) return
    showSecret({
      title: t('token.newValue'),
      value: rotated!.token,
      html: esc(t('token.newValueNote')),
      check: check(rotated!.token, isFull(rotated!.accessToken)),
    })
    await refresh()
  })
}

async function toggle(token: AccessToken) {
  const next = token.status.name === 'ACTIVE' ? 0 : 1
  await act(async () => {
    if (!(await attempt(() => api.patch(`/buckets/${id.value}/tokens/${token.id}/status`, { status: next })))) return
    await refresh()
    toast.show(t(next === 1 ? 'token.enabled' : 'token.disabled'), { type: next === 1 ? 'ok' : 'warn' })
  })
}

async function remove(token: AccessToken) {
  const ok = await confirmDialog({ title: t('token.deleteTitle'), html: esc(t('token.deleteText')) })
  if (!ok) return
  await act(async () => {
    if (!(await attempt(() => api.delete(`/buckets/${id.value}/tokens/${token.id}`)))) return
    await refresh()
    toast.ok(tb('token.deleted', { name: token.name }))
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
      <UiStat
        icon="key" tone="ok" :value="data?.counts.active" :label="t('tokens.stat.active')"
        :note="`${t('common.total')} ${data ? num(data.counts.total) : '…'}`"
      />
      <UiStat icon="zap" tone="warn" :value="data?.counts.full" :label="t('tokens.stat.full')" :note="t('tokens.stat.fullNote')" />
      <UiStat icon="lock" tone="mute" :value="data?.counts.inactive" :label="t('tokens.stat.off')" :note="t('tokens.stat.offNote')" />
      <UiStat icon="clock" tone="danger" :value="data?.counts.expired" :label="t('tokens.stat.expired')" :note="t('time.expired')" />
    </div>

    <div class="card panel panel--tokens panel--fill" :class="{ 'is-waiting': waiting }" :aria-busy="waiting">
      <div class="card__header">
        <div>
          <h2 class="card__title">{{ t('tokens.title') }}</h2>
          <div class="card__subtitle">
            {{ data ? plural('tokens.count', data.meta.total) : '…' }} {{ t(searching ? 'tokens.inSearch' : 'tokens.about') }}
          </div>
        </div>
        <div class="card__spacer" />
        <div class="panel__tools" :class="{ 'is-idle': !data }" :inert="!data">
          <UiSearch :value="query.search" :placeholder="t('tokens.searchPlaceholder')" @search="set({ search: $event, page: 1 })" />
          <UiSortMenu menu-class="only-cards" :options="sorts" :sort="query.sort" :dir="query.dir" @change="set($event)" />
          <button type="button" class="btn btn--primary btn--sm" :aria-label="t('tokens.issue')" @click="issueOpen = true">
            <UiIcon name="plus" size="sm" /> <span class="btn__label">{{ t('tokens.issue') }}</span>
          </button>
        </div>
      </div>

      <div class="panel__scroll">
        <table v-if="data" class="table table--cards">
          <thead>
            <tr>
              <UiSortTh field="name" :label="t('table.token')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh field="access" :label="t('table.access')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh field="state" :label="t('table.state')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh :label="t('table.expiry')" :sort="query.sort" :dir="query.dir" />
              <UiSortTh field="used" :label="t('table.lastUsed')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh field="created" :label="t('table.issued')" :sort="query.sort" :dir="query.dir" class="col-optional" @change="set($event)" />
              <th><span class="visually-hidden">{{ t('common.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="token in data.data" :key="token.id" :class="{ 'is-dimmed': !isLive(token) }">
              <td data-primary>
                <div class="fileline">
                  <span class="ftype" :class="isFull(token) ? 'ftype--doc' : 'ftype--arch'"><UiIcon name="key" /></span>
                  <span class="fileline__body">
                    <span class="fileline__name" :title="token.name">{{ token.name }}</span>
                    <span class="fileline__meta mono">{{ token.tail === '' ? '—' : 's5w_…' + token.tail }}</span>
                  </span>
                </div>
              </td>
              <td :data-label="t('table.access')" data-half>
                <span class="tone" :class="isFull(token) ? 'tone--warn' : 'tone--mute'">{{ t('access.' + token.access.name) }}</span>
              </td>
              <td :data-label="t('table.state')" data-half>
                <span v-if="token.status.name !== 'ACTIVE'" class="tone tone--mute">{{ t('token.state.off') }}</span>
                <span v-else-if="token.expired" class="tone tone--danger">{{ t('token.state.expired') }}</span>
                <span v-else class="tone tone--ok"><span class="status-dot status-dot--current" /> {{ t('token.state.active') }}</span>
              </td>
              <td :data-label="t('table.expiry')" data-half class="text-sm nowrap">
                <span v-if="token.expiresAt === null" class="text-muted">{{ t('time.forever') }}</span>
                <span v-else :title="dateTime(token.expiresAt)">{{ left(token.expiresAt) }}</span>
              </td>
              <td :data-label="t('table.lastUsed')" data-half class="text-sm text-muted nowrap">
                <span v-if="token.lastUsedAt === null">{{ t('token.neverUsed') }}</span>
                <span v-else :title="dateTime(token.lastUsedAt)">{{ ago(token.lastUsedAt) }}</span>
              </td>
              <td :data-label="t('table.issued')" class="text-sm text-muted nowrap col-optional" :title="dateTime(token.createdAt)">{{ ago(token.createdAt) }}</td>
              <td data-actions>
                <UiRowMenu>
                  <UiMenuItem icon="refresh" @select="rotate(token)">{{ t('token.rotate') }}</UiMenuItem>
                  <UiMenuItem icon="lock" @select="toggle(token)">{{ t(token.status.name === 'ACTIVE' ? 'token.disable' : 'token.enable') }}</UiMenuItem>
                  <UiMenuItem icon="trash" danger @select="remove(token)">{{ t('common.delete') }}</UiMenuItem>
                </UiRowMenu>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="data?.data.length === 0" class="empty">
          <UiIcon name="key" />
          <template v-if="searching">
            <div class="empty__title">{{ t('empty.nothing') }}</div>
            <div class="text-sm">{{ t('tokens.empty.search', { query: query.search ?? '' }) }}</div>
          </template>
          <template v-else>
            <div class="empty__title">{{ t('tokens.empty.title') }}</div>
            <div class="text-sm">{{ t('tokens.empty.hint') }}</div>
          </template>
        </div>
      </div>
      <UiPagination v-if="data" :meta="data.meta" />
      <div v-if="waiting" class="panel__wait"><UiLoader size="xl" /></div>
    </div>
  </template>

  <TokenIssueModal v-model:open="issueOpen" :bucket-id="id" @issued="onIssued" />
</template>
