<script setup lang="ts">
// Egress over ingress (or delivery over API requests) by day, on one scale. Two scales
// would make the series look comparable without being so — the worst kind of chart lie.
// One markup, two drawings: columns from the bottom, and on a phone rows from the left —
// a month of columns there is a comb of slivers. Bar lengths travel as CSS variables, so
// the stylesheet decides whether they are heights or widths.
import type { TrafficDay } from '~/types/panel'

const props = withDefaults(defineProps<{
  series: TrafficDay[]
  metric?: 'bytes' | 'hits'
  height?: number
  emptyKey?: string
  /** The daily peak in the legend; off where the legend shows the totals instead. */
  peakHint?: boolean
  /** Totals of the two series, printed in their legend items. */
  totals?: [number, number]
  /** The bars do not answer the question asked: they stand pale under a loader. */
  waiting?: boolean
  /** No answer yet at all: the days are right, their figures are not known. */
  blank?: boolean
}>(), { metric: 'bytes', height: 240, emptyKey: 'stats.emptyTraffic', peakHint: true, totals: undefined })

const { t, bytes, num, day } = useLang()
const GRID_LINES = 4
/** Past these many days a phone row gets thinner (and past the second, thinner still). */
const DENSE_DAYS = 45
const DENSER_DAYS = 120

const inBytes = computed(() => props.metric === 'bytes')
const top = (d: TrafficDay) => (inBytes.value ? d.egress : d.deliveries)
const bottom = (d: TrafficDay) => (inBytes.value ? d.ingress : d.api)
const fmt = (v: number) => (inBytes.value ? bytes(v) : num(v))
const labels = computed((): [string, string] => (inBytes.value ? ['Egress', 'Ingress'] : ['Delivery', 'API']))
const short = (iso: string) => day(iso, { day: 'numeric', month: 'short' })

const peak = computed(() => props.series.reduce((max, d) => Math.max(max, top(d) + bottom(d)), 0))
// The scale ends on a round number, so that the lines between are round too: 0.5, 1, 1.5,
// 2 GB and not 514.3 MB. One unit for the whole axis; a byte or a request is not divided.
const scale = computed(() => {
  const units = inBytes.value ? t('unit.bytes').split(',') : ['']
  const raw = peak.value / GRID_LINES
  let size = 1
  let unit = 0
  while (peak.value / size >= 1024 && unit < units.length - 1) {
    size *= 1024
    unit++
  }
  const ten = 10 ** Math.floor(Math.log10(raw / size))
  const step = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].map((n) => n * ten)
    .find((n) => n * size >= raw * 0.9999 && (unit > 0 || Number.isInteger(n))) ?? 1
  const name = (n: number) => (inBytes.value ? Number(n.toFixed(3)) + ' ' + units[unit] : num(n))
  if (props.blank) return { top: 1, lines: Array.from({ length: GRID_LINES }, () => '…') }
  return { top: step * size * GRID_LINES, lines: Array.from({ length: GRID_LINES }, (_, i) => name(step * (GRID_LINES - i))) }
})
const share = (value: number) => (peak.value > 0 ? (value / scale.value.top) * 100 : 0)
const density = computed(() => {
  const days = props.series.length
  return days > DENSER_DAYS ? 'denser' : days > DENSE_DAYS ? 'dense' : null
})

// A label under every column of a month runs together; every n-th one reads.
const step = computed(() => Math.max(1, Math.ceil(props.series.length / 12)))

// A phone row's date. While rows are tall enough each has its own, the month named on the
// first row and at month starts. A thin row gets one only at a month start or every seventh
// day back from the latest, and a date too close to a shown one — three rows, four on the
// thinnest — gives way; month starts are placed first.
const rowLabels = computed(() => {
  const days = props.series.map((d) => ({ iso: d.day, date: new Date(d.day + 'T00:00:00') }))
  if (!density.value) {
    return days.map(({ iso, date }, i) => (i === 0 || date.getDate() === 1 ? short(iso) : String(date.getDate())))
  }
  const last = days.length - 1
  const room = density.value === 'denser' ? 4 : 3
  const wanted = [
    ...days.flatMap(({ date }, i) => (date.getDate() === 1 ? [i] : [])),
    ...days.flatMap((_, i) => ((last - i) % 7 === 0 ? [i] : [])),
  ]
  const shown = new Set<number>()
  for (const i of wanted) {
    if ([...shown].every((kept) => Math.abs(kept - i) >= room)) shown.add(i)
  }
  return days.map(({ iso }, i) => (shown.has(i) ? short(iso) : ''))
})

const columns = computed(() =>
  props.series.map((d, i) => {
    const date = new Date(d.day + 'T00:00:00')
    const a = top(d)
    const b = bottom(d)
    const topPercent = share(a)
    const bottomPercent = share(b)
    return {
      key: d.day,
      title: day(d.day, { day: 'numeric', month: 'long', year: 'numeric' }),
      label: i % step.value !== 0 ? '' : date.getDate() === 1 ? short(d.day) : String(date.getDate()),
      row: rowLabels.value[i] ?? '',
      size: { '--out': topPercent + '%', '--in': bottomPercent + '%' },
      topPercent,
      bottomPercent,
      topValue: fmt(a),
      bottomValue: fmt(b),
      empty: a === 0 && b === 0,
    }
  }),
)

const wrap = ref<HTMLElement | null>(null)
const tip = ref<{ index: number; left: number; top: number } | null>(null)
const tipEl = ref<HTMLElement | null>(null)

async function show(index: number, event: Event) {
  const box = (event.currentTarget as HTMLElement).getBoundingClientRect()
  tip.value = { index, left: box.left + box.width / 2, top: box.top }
  await nextTick()
  const own = tipEl.value?.getBoundingClientRect()
  if (!own || !tip.value) return
  // Kept inside the window: at the edge columns it would otherwise slide off.
  tip.value.left = Math.min(Math.max(8, box.left + box.width / 2 - own.width / 2), window.innerWidth - own.width - 8)
  const above = box.top - own.height - 10
  tip.value.top = above < 8 ? box.bottom + 10 : above
}

// A mouse shows the day on hover; a finger on a tap — hovering with it would flash the tip
// at the start of every scroll.
function hover(index: number, event: PointerEvent) {
  if (event.pointerType === 'mouse') show(index, event)
}

const hide = () => (tip.value = null)

// A tapped tip has no pointer leaving it: a tap anywhere else closes it.
function onPointerDown(event: PointerEvent) {
  if (tip.value && !wrap.value?.contains(event.target as Node)) hide()
}

onMounted(() => {
  window.addEventListener('scroll', hide, true)
  document.addEventListener('pointerdown', onPointerDown, true)
})
onBeforeUnmount(() => {
  window.removeEventListener('scroll', hide, true)
  document.removeEventListener('pointerdown', onPointerDown, true)
})
</script>

<template>
  <div class="tchart-box" :class="{ 'is-waiting': waiting }" :aria-busy="waiting">
    <div v-if="peak === 0 && !blank" class="tchart-empty" :style="{ '--tchart-h': height / 16 + 'rem' }">{{ t(emptyKey) }}</div>
    <div v-else ref="wrap" class="tchart-wrap" :class="[density && `tchart-wrap--${density}`, { 'is-blank': blank }]" :style="{ '--tchart-h': height / 16 + 'rem' }">
      <div class="tchart-axis" aria-hidden="true">
        <span v-for="(line, i) in scale.lines" :key="i">{{ line }}</span><span>0</span>
      </div>
      <div class="tchart" role="img" :aria-label="t('chart.aria', { a: labels[0], b: labels[1] })" @pointerleave="hide">
        <div
          v-for="(col, i) in columns"
          :key="col.key"
          class="tchart__col"
          :style="col.size"
          @pointerenter="hover(i, $event)"
          @click="show(i, $event)"
        >
          <span class="tchart__day">{{ col.row }}</span>
          <div class="tchart__stack">
            <div v-if="col.empty && !blank" class="tchart__zero" />
            <template v-else>
              <div v-if="col.bottomPercent > 0" class="tchart__bar tchart__bar--in tchart__bar--set" />
              <div v-if="col.topPercent > 0" class="tchart__bar tchart__bar--out tchart__bar--set" />
            </template>
          </div>
          <span class="tchart__label">{{ col.label }}</span>
        </div>
      </div>
    </div>
    <div v-if="waiting" class="tchart-box__wait"><UiLoader size="xl" /></div>
  </div>

  <Teleport to="body">
    <div
      v-if="tip"
      ref="tipEl"
      class="ttip is-open"
      role="tooltip"
      :style="{ left: tip.left + 'px', top: tip.top + 'px' }"
    >
      <div class="ttip__title">{{ columns[tip.index]?.title }}</div>
      <div class="ttip__row">
        <span class="ttip__dot" style="background: var(--brand)" />
        <span class="ttip__name">{{ labels[0] }}</span>
        <span class="ttip__value">{{ columns[tip.index]?.topValue }}</span>
      </div>
      <div class="ttip__row">
        <span class="ttip__dot" style="background: var(--chart-4)" />
        <span class="ttip__name">{{ labels[1] }}</span>
        <span class="ttip__value">{{ columns[tip.index]?.bottomValue }}</span>
      </div>
    </div>
  </Teleport>

  <div class="legend mt-2">
    <span class="legend__item">
      <span class="legend__swatch legend__swatch--out" />{{ labels[0] }}
      <span class="legend__hint">· {{ t('chart.hint.' + labels[0].toLowerCase()) }}</span>
      <b v-if="totals">{{ blank ? '…' : fmt(totals[0]) }}</b>
    </span>
    <span class="legend__item">
      <span class="legend__swatch legend__swatch--in" />{{ labels[1] }}
      <span class="legend__hint">· {{ t('chart.hint.' + labels[1].toLowerCase()) }}</span>
      <b v-if="totals">{{ blank ? '…' : fmt(totals[1]) }}</b>
    </span>
    <span v-if="peakHint && (blank || peak > 0)" class="legend__item legend__hint">{{ t('stats.peak') }} — {{ blank ? '…' : fmt(peak) }}</span>
    <slot name="legend" />
  </div>
</template>
