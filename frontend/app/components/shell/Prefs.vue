<script setup lang="ts">
// How the panel looks, behind one button: theme and language as radio groups. A pick
// keeps the menu open — the change is seen at once, and the other group is one more
// click, not two.
import { DropdownMenuItemIndicator, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator } from 'reka-ui'
import type { Lang } from '~/composables/useLang'
import type { ThemeMode } from '~/composables/useTheme'

const { t, lang, langs, setLang } = useLang()
const { mode, setMode } = useTheme()

const THEMES: { value: ThemeMode; icon: string }[] = [
  { value: 'light', icon: 'sun' },
  { value: 'dark', icon: 'moon' },
  { value: 'system', icon: 'monitor' },
]

const theme = computed({ get: () => mode.value, set: (value: string) => setMode(value as ThemeMode) })
const language = computed({ get: () => lang.value, set: (value: string) => setLang(value as Lang) })
const stay = (event: Event) => event.preventDefault()
</script>

<template>
  <UiRowMenu align="end">
    <template #trigger>
      <button type="button" class="icon-btn icon-btn--ghost topbar__prefs" :aria-label="t('nav.prefs')" :data-hint="t('nav.prefs')">
        <UiIcon name="more-v" />
      </button>
    </template>

    <div class="dropdown__menu--prefs">
      <DropdownMenuLabel class="dropdown__label">{{ t('theme.toggle') }}</DropdownMenuLabel>
      <DropdownMenuRadioGroup v-model="theme">
        <DropdownMenuRadioItem v-for="item in THEMES" :key="item.value" :value="item.value" class="dropdown__item" @select="stay">
          <UiIcon :name="item.icon" />
          <span>{{ t('theme.mode.' + item.value) }}</span>
          <DropdownMenuItemIndicator class="dropdown__check"><UiIcon name="check" /></DropdownMenuItemIndicator>
        </DropdownMenuRadioItem>
      </DropdownMenuRadioGroup>

      <DropdownMenuSeparator class="dropdown__divider" />

      <DropdownMenuLabel class="dropdown__label">{{ t('lang.switch') }}</DropdownMenuLabel>
      <DropdownMenuRadioGroup v-model="language">
        <DropdownMenuRadioItem v-for="code in langs" :key="code" :value="code" class="dropdown__item" :lang="code" @select="stay">
          <span class="dropdown__code" aria-hidden="true">{{ code }}</span>
          <span>{{ t('lang.name.' + code) }}</span>
          <DropdownMenuItemIndicator class="dropdown__check"><UiIcon name="check" /></DropdownMenuItemIndicator>
        </DropdownMenuRadioItem>
      </DropdownMenuRadioGroup>
    </div>
  </UiRowMenu>
</template>
