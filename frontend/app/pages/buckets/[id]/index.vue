<script setup lang="ts">
import type { Contents, Overview } from '~/types/panel'

const route = useRoute()
const id = computed(() => String(route.params.id))
const { t, plural, num, bytes, day } = useLang()
// Two questions at once. The first is answered in no time; the second counts the files, and
// of millions that takes seconds — so nothing else waits for it, nor does a change of the
// bucket's settings ask it again.
const { data, error, refresh } = useAsyncData(() => `overview-${id.value}`, () => api.get<Overview>(`/panel/buckets/${id.value}`), { watch: [id] })
const { data: contents, error: contentsError, refresh: recount } = useAsyncData(() => `contents-${id.value}`, () => api.get<Contents>(`/panel/buckets/${id.value}/contents`), { watch: [id] })
const listed = useBucketHeader()
const { acting, act } = useActing()
const actions = useBucketActions(() => act(refresh))
const { copied: idCopied, copy: copyId } = useCopyFeedback()

// The page stands from the first frame. The sidebar knows the bucket already, so on the way
// from another page its cards are filled before any answer.
const bucket = computed(() => data.value?.bucket ?? listed.value)
const percent = computed(() => (bucket.value ? percentOf(bucket.value.bytes.used, bucket.value.bytes.quota) : 0))
const tones: Record<string, string> = { ACTIVE: 'ok', CREATED: 'warn', PENDING: 'warn' }
const cacheTones: Record<string, string> = { SHARED: 'ok', PRIVATE: 'brand', NO_STORE: 'warn' }
// This month so far, in the viewer's own calendar, as the server counts it.
const days = (() => {
  const now = new Date()
  const start = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-`
  return Array.from({ length: now.getDate() }, (_, i) => start + String(i + 1).padStart(2, '0'))
})()
const month = computed(() => day(data.value?.traffic.from ?? days[0]!, { month: 'long' }))
const series = computed(() => data.value?.traffic.series ?? days.map((day) => ({ day, egress: 0, ingress: 0, deliveries: 0, api: 0 })))
const totals = computed((): [number, number] => [data.value?.traffic.totals.egress ?? 0, data.value?.traffic.totals.ingress ?? 0])
const dedup = computed(() => (contents.value ? Math.max(0, contents.value.files - contents.value.blobs) : null))
const figure = (value: number | null | undefined) => (value === null || value === undefined ? '…' : num(value))
const where = computed(() => {
  const placed = contents.value?.placement
  const dirs = contents.value?.folderCounts
  return [
    { key: 'overview.where.root', color: 1, count: placed?.root, dirs: null },
    { key: 'overview.where.folders', color: 3, count: placed?.in_folders, dirs: dirs && dirs.total - dirs.temp },
    { key: 'overview.where.temp', color: 4, count: placed?.in_temp, dirs: dirs?.temp },
  ]
})
const share = (count = 0) => (contents.value?.files ? (count / contents.value.files) * 100 : 0)
const base = computed(() => `/buckets/${id.value}`)
</script>

<template>
  <div v-if="error" class="alert alert--danger" role="alert">
    <UiIcon name="alert-triangle" />
    <div class="alert__body"><div class="alert__text">{{ error.message }}</div></div>
  </div>

  <template v-else>
    <div class="grid grid--3 mb-3">
      <div class="card card--brand">
        <div class="card__header">
          <div class="card__title">{{ t('dash.space') }}</div>
          <div class="card__spacer" />
          <span class="tone">{{ bucket ? Math.round(percent) + '%' : '…' }}</span>
        </div>
        <div class="usage">
          <div class="usage__part">
            <span class="usage__label">{{ t('dash.used') }}</span>
            <span class="usage__value"><template v-if="bucket">{{ bytes(bucket.bytes.used) }}</template><UiLoader v-else /></span>
          </div>
          <div class="usage__sep" />
          <div class="usage__part">
            <span class="usage__label">{{ t('dash.free') }}</span>
            <span class="usage__value usage__value--free"><template v-if="bucket">{{ bytes(bucket.bytes.free) }}</template><UiLoader v-else /></span>
          </div>
        </div>
        <UiQuota class="mt-2" :used="bucket?.bytes.used ?? 0" :quota="bucket?.bytes.quota ?? 0">
          <span>{{ t('table.quota') }} {{ bucket ? bytes(bucket.bytes.quota) : '…' }}</span>
          <span>{{ contents ? plural('files.count', contents.files) : '…' }}</span>
        </UiQuota>
      </div>

      <div class="card">
        <div class="card__header">
          <div class="card__title">{{ t('table.bucket') }}</div>
          <div class="card__spacer" />
          <button type="button" class="btn btn--ghost btn--sm" :disabled="!bucket || acting" @click="bucket && actions.edit(bucket)">
            <UiIcon name="edit" size="sm" /> <span>{{ t('common.edit') }}</span>
          </button>
        </div>
        <dl class="kv" :class="{ 'is-held': acting }">
          <dt>{{ t('table.status') }}</dt>
          <dd><span class="tone" :class="`tone--${tones[bucket?.status.name ?? ''] ?? 'mute'}`">{{ bucket ? t('status.' + bucket.status.name) : '…' }}</span></dd>
          <dt>{{ t('table.created') }}</dt><dd>{{ bucket ? dateTime(bucket.createdAt) : '…' }}</dd>
          <dt>{{ t('overview.description') }}</dt>
          <dd><span v-if="bucket?.description === ''" class="text-muted">{{ t('overview.noDescription') }}</span><template v-else>{{ bucket?.description ?? '…' }}</template></dd>
        </dl>
        <div class="text-sm text-muted mt-3">{{ t('overview.idIn') }} <span class="mono">/o</span> {{ t('overview.idAddresses') }}</div>
        <div class="row mt-1">
          <button type="button" class="copyable copyable--wide mono" :class="{ 'is-copied': idCopied }" :aria-label="t('overview.copyId')" @click="copyId(id)">
            {{ id }} <UiIcon :name="idCopied ? 'check' : 'copy'" />
          </button>
        </div>
      </div>

      <div class="card">
        <div class="card__header">
          <div class="card__title">{{ t('overview.defaultCache') }}</div>
          <div class="card__spacer" />
          <button type="button" class="btn btn--ghost btn--sm" :disabled="!bucket || acting" @click="bucket && actions.cache(bucket)">
            <UiIcon name="edit" size="sm" /> <span>{{ t('common.edit') }}</span>
          </button>
        </div>
        <dl class="kv" :class="{ 'is-held': acting }">
          <dt>{{ t('overview.visibility') }}</dt>
          <dd><span class="tone" :class="`tone--${cacheTones[bucket?.cache.visibility.name ?? ''] ?? 'mute'}`">{{ bucket ? t('cache.visibility.' + bucket.cache.visibility.name) : '…' }}</span></dd>
          <dt>max-age</dt>
          <dd>
            <template v-if="bucket && bucket.cache.maxAge !== null">{{ bucket.cache.maxAge }} s</template>
            <template v-else>{{ data ? t('overview.maxAgeDefault', { n: data.cacheDefaultMaxAge }) : '…' }}</template>
          </dd>
        </dl>
        <div class="text-sm text-muted mt-3">
          {{ t('overview.cacheNoteA') }} <span class="mono">/o</span>{{ t('overview.cacheNoteB') }} <span class="mono">/p</span>
          {{ t('overview.cacheNoteC') }} <span class="mono">/t</span> {{ t('overview.cacheNoteD') }} <span class="mono">private</span>.
        </div>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card__header">
        <div class="card__title">{{ t('overview.trafficFor') }} {{ month }}</div>
        <div class="card__spacer" />
        <NuxtLink class="btn btn--ghost btn--sm" :to="`${base}/stats`">{{ t('overview.forPeriod') }} <UiIcon name="arrow-right" size="sm" /></NuxtLink>
      </div>
      <UiTrafficChart
        :series="series" :waiting="!data" :blank="!data" :height="220" empty-key="overview.emptyMonth" :peak-hint="false"
        :totals="totals"
      >
        <template #legend>
          <span class="legend__item legend__hint">{{ data ? plural('overview.deliveryRequests', data.traffic.totals.deliveries) : '…' }}</span>
        </template>
      </UiTrafficChart>
    </div>

    <div class="grid grid--overview mb-3">
      <div class="card">
        <div class="card__header">
          <div>
            <div class="card__title">{{ t('overview.whatTakesSpace') }}</div>
            <div class="card__subtitle">{{ t('overview.byExtension') }}</div>
          </div>
        </div>
        <div v-if="contentsError" class="empty">
          <div class="text-sm text-warn">{{ contentsError.message }}</div>
          <button type="button" class="btn btn--ghost btn--sm" @click="recount()">{{ t('files.retry') }}</button>
        </div>
        <UiExtDonut v-else :usage="contents?.usage" />
      </div>

      <div class="card">
        <div class="card__header">
          <div class="card__title">{{ t('nav.files') }}</div>
          <div class="card__spacer" />
          <NuxtLink class="btn btn--ghost btn--sm" :to="`${base}/files`">{{ t('common.open') }}</NuxtLink>
        </div>
        <div class="pair">
          <div class="pair__side">
            <span class="pair__value"><template v-if="contents || contentsError">{{ figure(contents?.files) }}</template><UiLoader v-else /></span>
            <span class="pair__label">{{ t('overview.filesLabel') }}</span>
          </div>
          <span class="pair__vs">{{ t('overview.versus') }}</span>
          <div class="pair__side">
            <span class="pair__value"><template v-if="contents || contentsError">{{ figure(contents?.blobs) }}</template><UiLoader v-else /></span>
            <span class="pair__label">{{ t('overview.blobsLabel') }}</span>
          </div>
        </div>
        <div class="bar-mini mt-2">
          <div class="bar-mini__fill" :style="{ width: (contents?.files ? Math.round((contents.blobs / contents.files) * 100) : 0) + '%' }" />
        </div>
        <div class="text-sm text-muted mt-1">{{ t('overview.dedupBefore') }} <b>{{ figure(dedup) }}</b> {{ t('overview.dedupAfter') }}</div>
        <div class="text-sm text-muted mt-3">{{ t('overview.whereThey') }}</div>
        <div class="share-bar mt-1">
          <span v-for="part in where" :key="part.key" class="share-bar__part" :style="{ width: share(part.count) + '%', background: `var(--chart-${part.color})` }" />
        </div>
        <div v-for="part in where" :key="part.key" class="kv-row">
          <span>
            <span class="kinds__dot" :style="{ background: `var(--chart-${part.color})` }" />
            <span>{{ t(part.key) }}</span>
            <span v-if="part.dirs !== null" class="kinds__count">{{ t('common.pcs', { n: figure(part.dirs) }) }}</span>
          </span>
          <b>{{ figure(part.count) }}</b>
        </div>
      </div>
    </div>

    <div class="grid grid--4 metrics-row">
      <UiStat icon="key" tone="ok" :value="data?.tokens.active" :label="t('nav.tokens')" :note="t('tokens.stat.active')" :to="`${base}/tokens`" />
      <UiStat icon="clock" tone="danger" :value="data?.tokens.expired" :label="t('nav.tokens')" :note="t('tokens.stat.expired')" :to="`${base}/tokens`" />
      <UiStat icon="link" tone="brand" :value="data?.links.active" :label="t('nav.links')" :note="t('links.stat.active')" :to="`${base}/links`" />
      <UiStat icon="clock" tone="warn" :value="data?.links.expired" :label="t('nav.links')" :note="t('links.stat.expired')" :to="`${base}/links`" />
    </div>
  </template>

  <BucketFormModal v-model:open="actions.formOpen.value" :bucket="actions.editing.value" @created="actions.onCreated" @updated="actions.onUpdated" />
  <CachePolicyModal v-model:open="actions.cacheOpen.value" :target="actions.cacheTarget.value" @saved="actions.onCached" />
</template>
