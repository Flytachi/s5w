<script setup lang="ts">
// A figure above a list: the sign, the word and the note stand from the first frame, the
// number comes with the answer. Zero is not an event: the card stays plain.
defineProps<{ icon: string; tone: 'ok' | 'brand' | 'warn' | 'danger' | 'mute'; label: string; note: string; value?: number | null }>()
const { num } = useLang()
</script>

<template>
  <div class="card stat" :class="`stat--${tone}`">
    <span class="stat__icon"><UiIcon :name="icon" /></span>
    <span v-if="value === undefined || value === null" class="stat__value is-loading"><UiLoader size="lg" /></span>
    <span v-else class="stat__value" :class="{ 'is-zero': value === 0 }">{{ num(value) }}</span>
    <span class="stat__body">
      <span class="stat__label">{{ label }}</span>
      <span class="stat__note">{{ note }}</span>
    </span>
  </div>
</template>
