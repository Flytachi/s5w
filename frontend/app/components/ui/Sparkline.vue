<script setup lang="ts">
// How a series went over a period, at a glance: a line over a soft fill, the latest point
// marked, the two ends named under it ("30 days … today") — no axes and no numbers, the
// card around it says the totals. The line is drawn in a fixed box stretched to the room
// the card gives it; the stroke keeps its width (non-scaling-stroke).
const props = defineProps<{
  values: number[]
  label: string
  /** The words under the line's left end — the start of the period. */
  start?: string
  /** The words under its right end, where the latest point is. */
  end?: string
}>()

const W = 100
const H = 40
// Room above the peak, so the stroke on top of it is not cut in half.
const TOP = 3

const points = computed(() => {
  const values = props.values
  const max = Math.max(0, ...values)
  const last = Math.max(1, values.length - 1)
  // All zero — a flat line on the floor, never a division by zero.
  return values.map((value, i) => [(i / last) * W, max > 0 ? H - (value / max) * (H - TOP) : H - 1] as const)
})
const line = computed(() => points.value.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(2)} ${y.toFixed(2)}`).join(''))
const area = computed(() => (points.value.length > 1 ? `${line.value}L${W} ${H}L0 ${H}Z` : ''))
// The latest point as a round dot: drawn in the stretched box it would come out an oval,
// so it is placed over the box by percent instead.
const latest = computed(() => {
  const point = points.value.at(-1)
  return point ? `${(point[1] / H) * 100}%` : null
})
</script>

<template>
  <figure class="spark">
    <div class="spark__plot">
      <svg class="spark__svg" :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="label">
        <path class="spark__area" :d="area" />
        <path class="spark__line" :d="line" />
      </svg>
      <span v-if="latest" class="spark__dot" :style="{ '--spark-y': latest }" />
    </div>
    <figcaption v-if="start || end" class="spark__caption" aria-hidden="true">
      <span>{{ start }}</span><span>{{ end }}</span>
    </figcaption>
  </figure>
</template>
