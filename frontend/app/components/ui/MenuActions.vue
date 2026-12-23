<script setup lang="ts">
// The items of a menu built from a list of actions — the same list fills a context
// menu and a dropdown.
import type { MenuAction } from '~/types/ui'

defineProps<{ actions: MenuAction[] }>()
</script>

<template>
  <template v-for="(action, i) in actions" :key="action.label">
    <div v-if="action.group && i > 0" class="dropdown__divider" role="separator" />
    <UiMenuItem :icon="action.icon" :danger="action.danger" @select="action.run()">{{ action.label }}</UiMenuItem>
  </template>
</template>
