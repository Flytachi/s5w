<script setup lang="ts">
// A figure above a list: the sign, the word and the note stand from the first frame, the
// number comes with the answer. Zero is not an event: the card stays plain.
// With `to` the card leads to the list it counts.
import { NuxtLink } from '#components'

defineProps<{ icon: string; tone: 'ok' | 'brand' | 'warn' | 'danger' | 'mute'; label: string; note: string; value?: number | null; to?: string; format?: (value: number) => string }>()
const { num } = useLang()
</script>

<template>
  <component :is="to ? NuxtLink : 'div'" :to="to" class="card stat" :class="[`stat--${tone}`, { 'access-tile': to }]">
    <span class="stat__icon"><UiIcon :name="icon" /></span>
    <span v-if="value === undefined || value === null" class="stat__value is-loading"><UiLoader size="lg" /></span>
    <span v-else class="stat__value" :class="{ 'is-zero': value === 0 }">{{ format ? format(value) : num(value) }}</span>
    <span class="stat__body">
      <span class="stat__label">{{ label }}</span>
      <span class="stat__note">{{ note }}</span>
    </span>
  </component>
</template>
