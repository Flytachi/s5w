<script setup lang="ts">
// Picks a folder of the bucket; '' is its root. A search on top, as there may be dozens, and
// each row shows what a file gets from that folder: closed, with a retention, its own cache.
import {
  ComboboxAnchor, ComboboxContent, ComboboxEmpty, ComboboxInput, ComboboxItem, ComboboxPortal,
  ComboboxRoot, ComboboxTrigger, ComboboxViewport,
} from 'reka-ui'
import type { FolderCard } from '~/types/panel'

const model = defineModel<string>({ required: true })
const props = defineProps<{ folders: FolderCard[]; id?: string; disabled?: boolean }>()
const { t } = useLang()
// Reka refuses an empty value. No folder can have this name.
const ROOT = '/'
const open = ref(false)
const search = ref('')
const anchor = ref<HTMLElement | null>(null)
const portal = usePortalTarget(anchor)

const inner = computed({
  get: () => model.value || ROOT,
  set: (value: string) => (model.value = value === ROOT ? '' : value),
})
const chosen = computed(() => props.folders.find((card) => card.folder.name === model.value)?.folder ?? null)

// Opening focuses the search. On a touchscreen the keyboard would cover the list at once, so
// it comes only with a tap on the field, which then takes the focus anew.
const typing = ref(true)
watch(open, (value) => {
  if (value) typing.value = !matchMedia('(pointer: coarse)').matches
  else search.value = ''
})
function onTap(event: PointerEvent) {
  if (typing.value) return
  typing.value = true
  ;(event.currentTarget as HTMLInputElement).blur()
}

// The list alone closes: left to the browser, the same Escape closes the dialog around it.
function onEscape(event: KeyboardEvent) {
  event.preventDefault()
  open.value = false
}
</script>

<template>
  <ComboboxRoot v-model="inner" v-model:open="open" :disabled="disabled">
    <div ref="anchor" class="cselect cselect--field" :class="{ 'is-open': open }">
      <ComboboxAnchor as-child>
        <ComboboxTrigger :id="id" class="cselect__btn">
          <span class="ftype fpick__icon" :class="model ? 'ftype--folder' : 'fpick__icon--root'"><UiIcon :name="model ? 'folder' : 'bucket'" /></span>
          <span class="fpick__name">{{ model || t('files.bucketRoot') }}</span>
          <FolderMarks v-if="chosen" :folder="chosen" chips />
          <UiIcon name="chevron-down" size="sm" class="cselect__chev" />
        </ComboboxTrigger>
      </ComboboxAnchor>
    </div>
    <ComboboxPortal :to="portal">
      <ComboboxContent class="cselect__menu is-reka-select fpick" position="popper" :side-offset="6" :collision-padding="8" @escape-key-down="onEscape">
        <div class="search-pill fpick__search">
          <UiIcon name="search" size="sm" />
          <ComboboxInput
            v-model="search" type="search" :placeholder="t('folder.search')" :aria-label="t('folder.search')"
            :display-value="() => ''" :inputmode="typing ? 'search' : 'none'" @pointerdown="onTap"
          />
        </div>
        <ComboboxViewport class="fpick__list">
          <ComboboxEmpty class="fpick__empty">{{ t('folder.notFound') }}</ComboboxEmpty>
          <ComboboxItem :value="ROOT" :text-value="t('files.bucketRoot')" class="cselect__option fpick__root">
            <span class="ftype fpick__icon fpick__icon--root"><UiIcon name="bucket" /></span>
            <span class="fpick__name">{{ t('files.bucketRoot') }}</span>
            <UiIcon name="check" class="icon--check" />
          </ComboboxItem>
          <ComboboxItem v-for="{ folder } in folders" :key="folder.name" :value="folder.name" :text-value="folder.name" class="cselect__option">
            <span class="ftype ftype--folder fpick__icon"><UiIcon name="folder" /></span>
            <span class="fpick__name" :title="folder.name">{{ folder.name }}</span>
            <FolderMarks :folder="folder" chips />
            <UiIcon name="check" class="icon--check" />
          </ComboboxItem>
        </ComboboxViewport>
      </ComboboxContent>
    </ComboboxPortal>
  </ComboboxRoot>
</template>
