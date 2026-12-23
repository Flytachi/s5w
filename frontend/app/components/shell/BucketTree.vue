<script setup lang="ts">
// Every bucket in the sidebar, as an accordion: an open one shows its sections. Any number
// stay open — only a click on a bucket closes it — and going to a bucket opens it.
import { AccordionContent, AccordionHeader, AccordionItem, AccordionRoot, AccordionTrigger } from 'reka-ui'
import type { Bucket } from '~/types/panel'

const { t, num } = useLang()
const route = useRoute()
const { buckets, state } = useBuckets()

// A filter pays off once the list no longer fits a glance.
const FILTER_FROM = 8
const SECTIONS = [
  { key: 'overview', path: '', icon: 'grid' },
  { key: 'files', path: '/files', icon: 'folder' },
  { key: 'tokens', path: '/tokens', icon: 'key' },
  { key: 'links', path: '/links', icon: 'link' },
  { key: 'stats', path: '/stats', icon: 'chart' },
]

const base = (id: string) => '/buckets/' + id
const root = ref<HTMLElement | null>(null)
const current = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
const open = ref<string[]>(current.value ? [current.value] : [])

// The current bucket may sit far down a long list: the list scrolls to it once it has
// unfolded — or at once on landing, where it mounts already open and nothing unfolds.
function reveal() {
  root.value?.querySelector('.btree__item.is-current')?.scrollIntoView({ block: 'nearest' })
}
function onUnfold(event: AnimationEvent) {
  if (event.animationName === 'btree-open' && (event.target as Element).closest('.btree__item.is-current')) reveal()
}

watch(current, (id) => {
  if (id && !open.value.includes(id)) open.value = [...open.value, id]
})
watch(() => buckets.value.length > 0, async (ready) => {
  if (!ready || !current.value) return
  await nextTick()
  reveal()
}, { immediate: true })

// A folded bucket says the one thing worth knowing: how full it is, or why it does not work.
function aside(bucket: Readonly<Bucket>): string {
  if (bucketTone(bucket.status) !== 'ok') return t('status.' + bucket.status.name)
  return bucket.bytes.quota > 0 ? Math.round(percentOf(bucket.bytes.used, bucket.bytes.quota)) + '%' : ''
}

// By name: a list to find things in reads alphabetically, whatever order the API keeps.
const sorted = computed(() => [...buckets.value].sort((a, b) => a.name.localeCompare(b.name)))
const query = ref('')
const shown = computed(() => {
  const needle = query.value.trim().toLowerCase()
  return needle ? sorted.value.filter((bucket) => bucket.name.toLowerCase().includes(needle)) : sorted.value
})
</script>

<template>
  <div ref="root" class="btree" @animationend="onUnfold">
    <div class="btree__head">
      <span id="btree-label" class="nav-section">{{ t('nav.bucketList') }}</span>
      <span v-if="buckets.length" class="btree__total">{{ num(buckets.length) }}</span>
    </div>

    <label v-if="buckets.length >= FILTER_FROM" class="search-pill btree__filter">
      <UiIcon name="search" size="sm" />
      <input v-model="query" type="search" :placeholder="t('nav.filterBuckets')" :aria-label="t('nav.filterBuckets')" enterkeyhint="search" @keydown.esc="query = ''">
    </label>

    <div v-if="state === 'loading'" class="btree__wait"><UiLoader size="lg" /></div>
    <p v-else-if="buckets.length === 0" class="btree__empty">{{ t(state === 'failed' ? 'error.request' : 'bucket.empty') }}</p>
    <p v-else-if="shown.length === 0" class="btree__empty">{{ t('buckets.empty.search', { query: query.trim() }) }}</p>

    <AccordionRoot v-model="open" type="multiple" class="btree__list" role="group" aria-labelledby="btree-label">
      <AccordionItem
        v-for="bucket in shown" :key="bucket.id" :value="bucket.id"
        class="btree__item" :class="{ 'is-current': bucket.id === current }"
      >
        <AccordionHeader as="div">
          <AccordionTrigger class="nav-item btree__trigger">
            <span class="btree__mark" :class="`tone--${bucketTone(bucket.status)}`" :data-hint="t('status.' + bucket.status.name)">
              <UiIcon name="bucket" /><span class="visually-hidden">{{ t('status.' + bucket.status.name) }}</span>
            </span>
            <span class="btree__name">{{ bucket.name }}</span>
            <span v-if="aside(bucket)" class="btree__aside" :class="bucketTone(bucket.status) === 'ok' && quotaState(percentOf(bucket.bytes.used, bucket.bytes.quota))" :aria-hidden="bucketTone(bucket.status) !== 'ok'">{{ aside(bucket) }}</span>
            <UiIcon name="chevron-down" size="sm" class="btree__chev" />
          </AccordionTrigger>
        </AccordionHeader>
        <AccordionContent class="btree__content">
          <div class="btree__body">
            <nav class="nav-sub" :aria-label="bucket.name">
              <NuxtLink v-for="item in SECTIONS" :key="item.key" class="nav-item" exact-active-class="active" :to="base(bucket.id) + item.path">
                <UiIcon :name="item.icon" /> <span>{{ t('nav.' + item.key) }}</span>
              </NuxtLink>
            </nav>
            <UiQuota class="btree__quota" :used="bucket.bytes.used" :quota="bucket.bytes.quota" />
          </div>
        </AccordionContent>
      </AccordionItem>
    </AccordionRoot>
  </div>
</template>
