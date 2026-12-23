<script setup lang="ts">
import type { Lang } from '~/composables/useLang'

defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t, lang } = useLang()
const info = useInfo()

// The project's own documentation, in the panel's language.
const DOCS: Record<Lang, string> = {
  en: 'https://winterframe.net/apps/s5w',
  ru: 'https://winterframe.net/ru/apps/s5w/overview',
}

// The version leads to its own section of the page of updates; a build that is not a release
// is "dev" and leads to the page itself.
const version = computed(() => {
  const name = info.value?.version
  if (!name) return null
  if (name === 'dev') return { name, dev: true, href: updatesPage(lang.value), hint: t('nav.devBuild') }
  return { name: `v${name}`, dev: false, href: updatesPage(lang.value, name), hint: t('nav.whatsNew') }
})
const links = computed(() => [
  { href: DOCS[lang.value], icon: 'book', label: t('nav.docs') },
  { href: 'https://github.com/Flytachi/s5w', icon: 'github', label: 'GitHub' },
  { href: 'https://hub.docker.com/r/flytachi/s5w', icon: 'docker', label: 'Docker Hub' },
])

// One wait, up to the sign-in page: the button is held till it is shown. A request that failed
// leaves the session alive, so the page stays too and says so — as do the uploads.
const leaving = ref(false)
async function logout() {
  const uploads = useUploads()
  if (uploads.busy.value) {
    const ok = await confirmDialog({ title: t('uploads.logoutTitle'), html: esc(t('uploads.logoutText')), confirmLabel: t('nav.logout') })
    if (!ok) return
  }
  leaving.value = true
  try {
    await api.post('/auth/logout')
    uploads.dropAll()
    await navigateTo('/login')
  } catch {
    toast.error(t('nav.logoutFailed'))
  } finally {
    leaving.value = false
  }
}
</script>

<template>
  <aside id="sidebar" class="sidebar" :data-open="open ? '' : undefined" :aria-label="t('a11y.nav')">
    <div class="sidebar__top">
      <NuxtLink class="sidebar__logo" to="/">
        <svg class="sidebar__logo-mark"><use href="/icons.svg#i-logo" /></svg>
        <span>S5W</span>
      </NuxtLink>
      <a
        v-if="version" class="sidebar__version" :class="{ 'sidebar__version--dev': version.dev }"
        :href="version.href" target="_blank" rel="noopener"
        :data-hint="version.hint" :aria-label="`${version.name}: ${version.hint} (${t('nav.newTab')})`"
      >{{ version.name }}</a>
      <button type="button" class="icon-btn icon-btn--ghost sidebar__close" :aria-label="t('a11y.closeMenu')" :data-hint="t('a11y.closeMenu')" @click="emit('close')">
        <UiIcon name="x" />
      </button>
    </div>

    <nav class="stack stack--tight" :aria-label="t('a11y.sections')">
      <NuxtLink class="nav-item" exact-active-class="active" to="/">
        <UiIcon name="grid" /> <span>{{ t('nav.dashboard') }}</span>
      </NuxtLink>
      <NuxtLink class="nav-item" exact-active-class="active" to="/buckets">
        <UiIcon name="database" /> <span>{{ t('nav.buckets') }}</span>
      </NuxtLink>
    </nav>

    <ShellBucketTree />

    <ShellUpdateNote />

    <div class="sidebar__footer">
      <button type="button" class="nav-item sidebar__logout" :disabled="leaving" :aria-busy="leaving" @click="logout">
        <UiLoader v-if="leaving" size="sm" /><UiIcon v-else name="logout" /> <span>{{ t('nav.logout') }}</span>
      </button>
      <a
        v-for="link in links" :key="link.icon" class="icon-btn icon-btn--ghost icon-btn--sm sidebar__link"
        :href="link.href" target="_blank" rel="noopener" :data-hint="link.label" :aria-label="`${link.label} (${t('nav.newTab')})`"
      >
        <UiIcon :name="link.icon" />
      </a>
    </div>
  </aside>
</template>
