<script setup lang="ts">
// Every bucket in the sidebar, as an accordion: the open one shows its sections and,
// under Files, its folders — any folder of any bucket is a click or two away. One open
// at a time, and it follows the route: going to a bucket opens it.
import { AccordionContent, AccordionHeader, AccordionItem, AccordionRoot, AccordionTrigger } from 'reka-ui'

const { t, num } = useLang()
const route = useRoute()
const { buckets } = useBuckets()
const { load } = useFolderCards()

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
const open = ref<string | undefined>(current.value ?? undefined)

// The current bucket may sit far down a long list: the list scrolls to it once it has
// unfolded — or at once on landing, where it mounts already open and nothing unfolds.
function reveal() {
  root.value?.querySelector('.btree__item.is-current')?.scrollIntoView({ block: 'nearest' })
}
function onUnfold(event: AnimationEvent) {
  if (event.animationName === 'btree-open' && (event.target as Element).closest('.btree__item.is-current')) reveal()
}

watch(current, (id) => {
  if (id) open.value = id
})
watch(() => buckets.value.length > 0, async (ready) => {
  if (!ready || !current.value) return
  await nextTick()
  reveal()
}, { immediate: true })
// The bucket's own files page hands its folder list over itself; elsewhere the sidebar asks.
watch(open, (id) => {
  if (id && route.path !== base(id) + '/files') load(id)
}, { immediate: true })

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

    <p v-if="buckets.length === 0" class="btree__empty">{{ t('bucket.empty') }}</p>
    <p v-else-if="shown.length === 0" class="btree__empty">{{ t('buckets.empty.search', { query: query.trim() }) }}</p>

    <AccordionRoot v-model="open" type="single" collapsible class="btree__list" role="group" aria-labelledby="btree-label">
      <AccordionItem
        v-for="bucket in shown" :key="bucket.id" :value="bucket.id"
        class="btree__item" :class="{ 'is-current': bucket.id === current }"
      >
        <AccordionHeader as="div">
          <AccordionTrigger class="nav-item btree__trigger">
            <span class="status-dot" :class="{ 'status-dot--mid': !isActive(bucket.status) }" />
            <span class="btree__name">{{ bucket.name }}</span>
            <UiIcon name="chevron-down" size="sm" class="btree__chev" />
          </AccordionTrigger>
        </AccordionHeader>
        <AccordionContent class="btree__content">
          <div class="btree__body">
            <nav class="nav-sub" :aria-label="bucket.name">
              <template v-for="item in SECTIONS" :key="item.key">
                <NuxtLink class="nav-item" exact-active-class="active" :to="base(bucket.id) + item.path">
                  <UiIcon :name="item.icon" /> <span>{{ t('nav.' + item.key) }}</span>
                </NuxtLink>
                <ShellBucketFolders v-if="item.key === 'files'" :bucket-id="bucket.id" />
              </template>
            </nav>
            <UiQuota class="btree__quota" :used="bucket.bytes.used" :quota="bucket.bytes.quota" />
          </div>
        </AccordionContent>
      </AccordionItem>
    </AccordionRoot>
  </div>
</template>
