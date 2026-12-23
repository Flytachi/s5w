<script setup lang="ts">
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import type { Traffic } from '~/types/panel'

const route = useRoute()
const id = computed(() => String(route.params.id))
const { t, plural, num, bytes, days } = useLang()
useBucketHeader()

const { query, set } = useListQuery({ from: null, to: null })
const { data, error } = useAsyncData(
  () => `stats-${id.value}`,
  () => api.get<Traffic>(`/panel/buckets/${id.value}/stats`, { from: query.value.from, to: query.value.to }),
  { watch: [id, query] },
)

// The range the server settled on (it swaps and caps a wrong one) goes back into the fields.
const from = ref('')
const to = ref('')
watch(data, (value) => {
  if (!value) return
  from.value = value.from
  to.value = value.to
}, { immediate: true })

// Presets are days back from today in the viewer's own calendar, as the server counts them.
const isoDay = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
const presets = computed(() => [7, 30, 90].map((span) => {
  const end = new Date()
  const start = new Date()
  start.setDate(end.getDate() - (span - 1))
  return { span, from: isoDay(start), to: isoDay(end) }
}))
const isActive = (preset: { from: string; to: string }) => data.value?.from === preset.from && data.value?.to === preset.to

const period = computed(() => (data.value ? days(data.value.from, data.value.to) : ''))

const datesOpen = ref(false)
// Dates typed but not shown are dropped with the window.
watch(datesOpen, (open) => {
  if (!open || !data.value) return
  from.value = data.value.from
  to.value = data.value.to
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

  <template v-else-if="data">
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

    <div class="grid grid--4 metrics-row mb-3">
      <div class="card">
        <div class="text-sm text-muted">Egress <span class="legend__hint">· {{ t('stats.egressHint') }}</span></div>
        <div class="stat-tile">{{ bytes(data.totals.egress) }}</div>
      </div>
      <div class="card">
        <div class="text-sm text-muted">Ingress <span class="legend__hint">· {{ t('stats.ingressHint') }}</span></div>
        <div class="stat-tile">{{ bytes(data.totals.ingress) }}</div>
      </div>
      <div class="card">
        <div class="text-sm text-muted">Delivery requests</div>
        <div class="stat-tile">{{ num(data.totals.deliveries) }}</div>
      </div>
      <div class="card">
        <div class="text-sm text-muted">API requests</div>
        <div class="stat-tile">{{ num(data.totals.api) }}</div>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card__header">
        <div class="card__title">{{ t('stats.trafficTitle') }}</div>
        <div class="card__spacer" />
        <span class="text-sm text-muted">{{ period }}, {{ plural('stats.days', data.series.length) }}</span>
      </div>
      <UiTrafficChart :series="data.series">
        <template v-if="data.totals.egress + data.totals.ingress > 0" #legend>
          <span class="legend__item legend__hint">{{ t('stats.avgPerRequest') }} — {{ bytes(average) }}</span>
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
      <UiTrafficChart :series="data.series" metric="hits" :height="170" empty-key="stats.emptyHits" :peak-hint="false" />
    </div>
  </template>

  <div v-else class="card loading"><UiLoader size="xl" /></div>
</template>
