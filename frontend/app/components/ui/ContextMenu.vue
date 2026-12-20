<script setup lang="ts">
// A right click — a long press on a touchscreen — opens the menu where it happened. One
// menu serves a whole area: it reports the `data-aim` of the row under the pointer (null
// for the area itself) before it opens, and the page builds the menu for that.
import { ContextMenuContent, ContextMenuPortal, ContextMenuRoot, ContextMenuTrigger } from 'reka-ui'

const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ aim: [key: string | null] }>()
let row: HTMLElement | null = null
// A long press ends with the finger lifting: the click that follows, and the focus it moves,
// belong to that press — they neither open the row nor close the menu it has just opened.
let pressing = false
let swallow = false

watch(open, (value) => {
  if (value && pressing) swallow = true
})

function aim(event: Event) {
  const target = event.target as HTMLElement | null
  row = target?.closest<HTMLElement>('button, a') ?? null
  // A dialog opened from the menu hands the focus back to this row when it closes.
  rememberMenuButton(row)
  emit('aim', target?.closest<HTMLElement>('[data-aim]')?.dataset.aim ?? null)
}

function onPointerDown(event: PointerEvent) {
  swallow = false
  if (event.pointerType === 'mouse') return
  pressing = true
  aim(event)
}

function onPointerEnd() {
  pressing = false
}

function onContextMenu(event: MouseEvent) {
  aim(event)
  // The menu key and Shift+F10 fire at 0,0 — opened there the menu would sit in the
  // window's corner. It is fired again from the focused row.
  if (event.isTrusted && event.clientX === 0 && event.clientY === 0 && row) {
    event.preventDefault()
    event.stopPropagation()
    openAt(row)
  }
}

function openAt(target: HTMLElement) {
  const box = target.getBoundingClientRect()
  target.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: box.left + 24, clientY: box.bottom - 4 }))
}

// Shift+F10 and the menu key open the menu of the focused row — on every system, not only
// where the browser turns them into a context menu event by itself.
function onKeydown(event: KeyboardEvent) {
  if (event.key !== 'ContextMenu' && !(event.shiftKey && event.key === 'F10')) return
  const target = (event.target as HTMLElement | null)?.closest<HTMLElement>('button, a')
  if (!target) return
  event.preventDefault()
  openAt(target)
}

function onClick(event: MouseEvent) {
  if (!swallow) return
  swallow = false
  event.preventDefault()
  event.stopPropagation()
}

function onFocusOutside(event: Event) {
  if (swallow) event.preventDefault()
}

function onCloseAutoFocus(event: Event) {
  event.preventDefault()
  if (row?.isConnected) row.focus({ preventScroll: true })
}
</script>

<template>
  <ContextMenuRoot v-model:open="open" :modal="false">
    <ContextMenuTrigger
      as-child
      @pointerdown.capture="onPointerDown"
      @pointerup.capture="onPointerEnd"
      @pointercancel.capture="onPointerEnd"
      @contextmenu.capture="onContextMenu"
      @click.capture="onClick"
      @keydown="onKeydown"
    >
      <slot />
    </ContextMenuTrigger>
    <ContextMenuPortal>
      <ContextMenuContent
        class="dropdown__menu is-reka" :collision-padding="8"
        @focus-outside="onFocusOutside" @close-auto-focus="onCloseAutoFocus"
      >
        <slot name="menu" />
      </ContextMenuContent>
    </ContextMenuPortal>
  </ContextMenuRoot>
</template>
