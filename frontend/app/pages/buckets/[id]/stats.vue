<script setup lang="ts">
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import type { Traffic } from '~/types/panel'

const route = useRoute()
const id = computed(() => String(route.params.id))
const { t, plural, num, bytes, days } = useLang()
useBucketHeader()

const { query, set } = useListQuery({ from: null, to: null })
const requestKey = computed(() => JSON.stringify(query.value))
const { data, error } = useAsyncData(
  () => `stats-${id.value}`,
  async () => {
    const key = requestKey.value
    return { ...(await api.get<Traffic>(`/panel/buckets/${id.value}/stats`, { from: query.value.from, to: query.value.to })), key }
  },
  { watch: [id, requestKey] },
)
// The page stands from the first frame; what waits is its figures and bars. Those of the
// previous period stay, pale, until the new ones come.
const waiting = computed(() => data.value?.key !== requestKey.value)

// Presets are days back from today in the viewer's own calendar, as the server counts them.
const isoDay = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
const presets = computed(() => [7, 30, 90].map((span) => {
  const end = new Date()
  const start = new Date()
  start.setDate(end.getDate() - (span - 1))
  return { span, from: isoDay(start), to: isoDay(end) }
}))

// The period on the screen: the one asked for, a month by default, and once the server has
// answered — the one it settled on, as it swaps and caps a wrong one.
const DAY_MS = 86_400_000
const range = computed(() => {
  if (data.value && !waiting.value) return { from: data.value.from, to: data.value.to }
  const month = presets.value[1]!
  const to = query.value.to || month.to
  const from = query.value.from || (query.value.to ? new Date(Date.parse(to) - 29 * DAY_MS).toISOString().slice(0, 10) : month.from)
  const span = (Date.parse(to) - Date.parse(from)) / DAY_MS
  return span >= 0 && span <= 366 ? { from, to } : { from: month.from, to: month.to }
})
const isActive = (preset: { from: string; to: string }) => range.value.from === preset.from && range.value.to === preset.to
const period = computed(() => days(range.value.from, range.value.to))
const dates = computed(() => {
  const start = Date.parse(range.value.from)
  const count = Math.round((Date.parse(range.value.to) - start) / DAY_MS) + 1
  return Array.from({ length: count }, (_, i) => new Date(start + i * DAY_MS).toISOString().slice(0, 10))
})
// Before the first answer the charts already have their days, only not the figures.
const series = computed(() => data.value?.series ?? dates.value.map((day) => ({ day, egress: 0, ingress: 0, deliveries: 0, api: 0 })))

const from = ref('')
const to = ref('')
function resetDates() {
  from.value = range.value.from
  to.value = range.value.to
}
watch(range, resetDates, { immediate: true })

const datesOpen = ref(false)
// Dates typed but not shown are dropped with the window.
watch(datesOpen, (open) => {
  if (open) resetDates()
})
function showDates() {
  set({ from: from.value, to: to.value })
  datesOpen.value = false
}

const average = computed(() => {
  const totals = data.value?.totals
  return totals && totals.deliveries > 0 ? Math.floor(totals.egress / totals.deliveries) : 0
})
</script>

<template>
  <div v-if="error" class="alert alert--danger" role="alert">
    <UiIcon name="alert-triangle" />
    <div class="alert__body"><div class="alert__text">{{ error.message }}</div></div>
  </div>

  <template v-else>
    <div class="period mb-3">
      <nav class="seg" :aria-label="t('stats.period')">
        <NuxtLink
          v-for="preset in presets"
          :key="preset.span"
          class="seg__item"
          :class="{ 'is-on': isActive(preset) }"
          :aria-current="isActive(preset) ? 'true' : undefined"
          :aria-label="plural('stats.days', preset.span)"
          :to="{ query: { from: preset.from, to: preset.to } }"
          replace
        >
          <span class="period__long">{{ plural('stats.days', preset.span) }}</span>
          <span class="period__short">{{ t('stats.preset', { n: preset.span }) }}</span>
        </NuxtLink>
      </nav>

      <PopoverRoot v-model:open="datesOpen">
        <PopoverTrigger as-child>
          <button type="button" class="period__dates" :class="{ 'is-on': !presets.some(isActive) }" :aria-label="`${t('stats.ownPeriod')}: ${period}`">
            <UiIcon name="calendar" size="sm" /> <span class="period__text">{{ period }}</span> <UiIcon name="chevron-down" size="sm" class="period__chev" />
          </button>
        </PopoverTrigger>
        <PopoverPortal>
          <PopoverContent class="dropdown__menu is-reka period__menu" align="start" :side-offset="8" :collision-padding="8" :aria-label="t('stats.ownPeriod')">
            <form @submit.prevent="showDates">
              <label class="period__field"><span>{{ t('stats.from') }}</span> <input v-model="from" class="input" type="date" required></label>
              <label class="period__field"><span>{{ t('stats.to') }}</span> <input v-model="to" class="input" type="date" required></label>
              <button class="btn btn--sm btn--primary" type="submit">{{ t('stats.show') }}</button>
            </form>
          </PopoverContent>
        </PopoverPortal>
      </PopoverRoot>
    </div>

    <div class="grid grid--4 metrics-row mb-3" :aria-busy="waiting">
      <div class="card">
        <div class="text-sm text-muted">Egress <span class="legend__hint">· {{ t('stats.egressHint') }}</span></div>
        <div class="stat-tile"><span v-if="data" :class="{ 'is-held': waiting }">{{ bytes(data.totals.egress) }}</span><UiLoader v-else /></div>
      </div>
      <div class="card">
        <div class="text-sm text-muted">Ingress <span class="legend__hint">· {{ t('stats.ingressHint') }}</span></div>
        <div class="stat-tile"><span v-if="data" :class="{ 'is-held': waiting }">{{ bytes(data.totals.ingress) }}</span><UiLoader v-else /></div>
      </div>
      <div class="card">
        <div class="text-sm text-muted">Delivery requests</div>
        <div class="stat-tile"><span v-if="data" :class="{ 'is-held': waiting }">{{ num(data.totals.deliveries) }}</span><UiLoader v-else /></div>
      </div>
      <div class="card">
        <div class="text-sm text-muted">API requests</div>
        <div class="stat-tile"><span v-if="data" :class="{ 'is-held': waiting }">{{ num(data.totals.api) }}</span><UiLoader v-else /></div>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card__header">
        <div class="card__title">{{ t('stats.trafficTitle') }}</div>
        <div class="card__spacer" />
        <span class="text-sm text-muted">{{ period }}, {{ plural('stats.days', dates.length) }}</span>
      </div>
      <UiTrafficChart :series="series" :waiting="waiting" :blank="!data">
        <template v-if="!data || data.totals.egress + data.totals.ingress > 0" #legend>
          <span class="legend__item legend__hint">{{ t('stats.avgPerRequest') }} — {{ data ? bytes(average) : '…' }}</span>
        </template>
      </UiTrafficChart>
    </div>

    <div class="card">
      <div class="card__header">
        <div class="card__title">{{ t('stats.hitsTitle') }}</div>
        <div class="card__spacer" />
        <span class="text-sm text-muted row" :title="t('stats.hitsHintTitle')">
          <UiIcon name="info" size="sm" /> <span>{{ t('stats.hitsHint') }}</span>
        </span>
      </div>
      <UiTrafficChart :series="series" :waiting="waiting" :blank="!data" metric="hits" :height="170" empty-key="stats.emptyHits" :peak-hint="false" />
    </div>
  </template>
</template>
