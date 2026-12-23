<script setup lang="ts">
import type { BucketCard, BucketCounts, CountedPage } from '~/types/panel'

const { t, plural, num, bytes } = useLang()
usePageHeader(() => ({ titleKey: 'page.buckets.title' }))

const { query, set } = useListQuery({ page: 1, limit: 15, search: null, sort: 'created', dir: 'desc' })
const requestKey = computed(() => JSON.stringify(query.value))
const { data, refresh, error } = useAsyncData(
  'buckets',
  async () => {
    const key = requestKey.value
    return { ...(await api.get<CountedPage<BucketCard, BucketCounts>>('/panel/buckets', query.value)), key }
  },
  { watch: [requestKey] },
)
// The page stands from the first frame; what waits is its figures and rows. The rows of the
// previous question stay, pale, until the new ones come.
const { acting, act } = useActing()
const waiting = computed(() => acting.value || data.value?.key !== requestKey.value)
const actions = useBucketActions(refresh, act)

const searching = computed(() => !!query.value.search)
const sorts = computed(() => [
  { key: 'created', label: t('sort.by.created') },
  { key: 'name', label: t('sort.by.name') },
  { key: 'used', label: t('sort.by.used') },
])
const tones: Record<string, string> = { ACTIVE: 'ok', CREATED: 'warn', PENDING: 'warn' }
const cacheTones: Record<string, string> = { SHARED: 'ok', PRIVATE: 'brand', NO_STORE: 'warn' }
const percent = (card: BucketCard) => percentOf(card.bucket.bytes.used, card.bucket.bytes.quota)
</script>

<template>
  <div v-if="error" class="alert alert--danger" role="alert">
    <UiIcon name="alert-triangle" />
    <div class="alert__body"><div class="alert__text">{{ error.message }}</div></div>
  </div>

  <template v-else>
    <div class="grid grid--4 metrics-row mb-3">
      <UiStat
        icon="database" tone="ok" :value="data?.counts.active" :label="t('buckets.stat.active')"
        :note="`${t('common.total')} ${data ? num(data.counts.total) : '…'}`"
      />
      <UiStat
        icon="layers" tone="brand" :value="data?.counts.used" :format="bytes" :label="t('buckets.stat.used')"
        :note="`${t('quota.of')} ${data ? bytes(data.counts.quota) : '…'}`"
      />
      <UiStat icon="alert-triangle" tone="warn" :value="data?.counts.full" :label="t('buckets.stat.full')" :note="t('buckets.stat.fullNote')" />
      <UiStat icon="clock" tone="mute" :value="data?.counts.pending" :label="t('buckets.stat.pending')" :note="t('buckets.stat.pendingNote')" />
    </div>

    <div class="card panel panel--buckets panel--fill" :class="{ 'is-waiting': waiting }" :aria-busy="waiting">
      <div class="card__header">
        <div>
          <h2 class="card__title">{{ t('page.buckets.title') }}</h2>
          <div class="card__subtitle">
            {{ data ? plural('buckets.count', data.meta.total) : '…' }} {{ t(searching ? 'buckets.inSearch' : 'buckets.inStorage') }}
          </div>
        </div>
        <div class="card__spacer" />
        <div class="panel__tools" :class="{ 'is-idle': !data }" :inert="!data">
          <UiSearch :value="query.search" :placeholder="t('buckets.searchPlaceholder')" @search="set({ search: $event, page: 1 })" />
          <UiSortMenu menu-class="only-cards" :options="sorts" :sort="query.sort" :dir="query.dir" @change="set($event)" />
          <button type="button" class="btn btn--primary btn--sm" :aria-label="t('buckets.new')" @click="actions.create()">
            <UiIcon name="plus" size="sm" /> <span class="btn__label">{{ t('buckets.new') }}</span>
          </button>
        </div>
      </div>

      <div class="panel__scroll">
        <table v-if="data" class="table table--cards">
          <thead>
            <tr>
              <UiSortTh field="name" :label="t('table.bucket')" :sort="query.sort" :dir="query.dir" @change="set($event)" />
              <UiSortTh :label="t('table.status')" :sort="query.sort" :dir="query.dir" />
              <UiSortTh field="used" :label="t('table.quota')" :sort="query.sort" :dir="query.dir" class="col-quota" @change="set($event)" />
              <th>{{ t('table.filesBlobs') }}</th>
              <th>{{ t('table.cache') }}</th>
              <UiSortTh field="created" :label="t('table.created')" :sort="query.sort" :dir="query.dir" class="col-optional" @change="set($event)" />
              <th><span class="visually-hidden">{{ t('common.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="card in data.data" :key="card.bucket.id" :class="{ 'is-dimmed': card.bucket.status.name === 'PENDING' }">
              <td data-primary>
                <NuxtLink class="fileline" :to="`/buckets/${card.bucket.id}`">
                  <!-- The sign of the sidebar: its colour is the bucket's status. -->
                  <span class="ftype" :class="`ftype--${bucketTone(card.bucket.status)}`"><UiIcon name="bucket" /></span>
                  <span class="fileline__body">
                    <span class="fileline__name">{{ card.bucket.name }}</span>
                    <span class="fileline__meta">{{ card.bucket.description }}</span>
                  </span>
                </NuxtLink>
              </td>
              <td :data-label="t('table.status')" data-half>
                <span class="tone" :class="`tone--${tones[card.bucket.status.name] ?? 'mute'}`">
                  <span class="status-dot status-dot--current" />
                  <span>{{ t('status.' + card.bucket.status.name) }}</span>
                </span>
              </td>
              <td :data-label="t('table.quota')" class="col-quota">
                <UiQuota :used="card.bucket.bytes.used" :quota="card.bucket.bytes.quota" />
              </td>
              <td :data-label="t('table.filesBlobs')" data-half class="nowrap">
                {{ num(card.files) }} <span class="text-muted">/ {{ num(card.blobs) }}</span>
              </td>
              <td :data-label="t('table.cache')" data-half class="col-cache">
                <span class="cache-cell">
                  <span
                    class="tone" :class="`tone--${cacheTones[card.bucket.cache.visibility.name] ?? 'mute'}`"
                    :data-hint="card.bucket.cache.maxAge === null ? t('cache.defaultAge') : undefined"
                  >
                    {{ t('cache.visibility.' + card.bucket.cache.visibility.name) }}
                  </span>
                  <!-- Cards are for a finger, and a finger gets no hint. -->
                  <span v-if="card.bucket.cache.maxAge === null" class="only-cards text-sm text-muted">{{ t('cache.default') }}</span>
                  <span v-else class="text-sm text-muted">{{ t('cache.seconds', { n: num(card.bucket.cache.maxAge) }) }}</span>
                </span>
              </td>
              <td :data-label="t('table.created')" data-half class="text-muted text-sm nowrap col-optional">{{ dateTime(card.bucket.createdAt) }}</td>
              <td data-actions>
                <UiRowMenu>
                  <UiMenuItem icon="arrow-right" :to="`/buckets/${card.bucket.id}`">{{ t('common.open') }}</UiMenuItem>
                  <UiMenuItem icon="edit" @select="actions.edit(card.bucket)">{{ t('common.edit') }}</UiMenuItem>
                  <UiMenuItem icon="clock" @select="actions.cache(card.bucket)">{{ t('bucket.cachePolicy') }}</UiMenuItem>
                  <UiMenuItem icon="copy" @select="copyText(card.bucket.id)">{{ t('modal.file.copyId') }}</UiMenuItem>
                  <UiMenuItem icon="trash" danger @select="actions.remove(card.bucket)">{{ t('common.delete') }}</UiMenuItem>
                </UiRowMenu>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="data?.data.length === 0" class="empty">
        <UiIcon name="database" />
        <template v-if="searching">
          <div class="empty__title">{{ t('empty.nothing') }}</div>
          <div class="text-sm">{{ t('buckets.empty.search', { query: query.search ?? '' }) }}</div>
        </template>
        <template v-else>
          <div class="empty__title">{{ t('buckets.empty.title') }}</div>
          <div class="text-sm">{{ t('buckets.empty.hint') }}</div>
        </template>
      </div>

      <UiPagination v-if="data" :meta="data.meta" />
      <div v-if="waiting" class="panel__wait"><UiLoader size="xl" /></div>
    </div>
  </template>

  <BucketFormModal v-model:open="actions.formOpen.value" :bucket="actions.editing.value" @created="actions.onCreated" @updated="actions.onUpdated" />
  <CachePolicyModal v-model:open="actions.cacheOpen.value" :target="actions.cacheTarget.value" @saved="actions.onCached" />
</template>
