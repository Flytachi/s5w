<script setup lang="ts">
// A native <dialog>: the top layer gives what used to be fought by hand — the backdrop
// is not clipped by containers, focus stays inside, Escape closes the topmost one.
// Kept here: page scroll lock, focus back to the trigger, toasts above the dialog, and
// the way out: a dialog plays its exit animation before it leaves the top layer.
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{
  variant?: string
  labelledby?: string
  /** A request is on its way: neither Escape nor a click outside closes the dialog. */
  locked?: boolean
}>()
const emit = defineEmits<{ closed: [] }>()
const dialog = ref<HTMLDialogElement | null>(null)
// The content stays while the dialog is leaving: `open` is already false by then.
const shown = ref(false)
let trigger: HTMLElement | null = null
let stopLeaving: (() => void) | null = null
// Between showModal() and the clean-up after closing.
let live = false

// A dialog opened by a double click gets the second click on its backdrop at once: that
// one belongs to the opening — the browser counts it as click 2 — not a click outside.
function onBackdrop(event: MouseEvent) {
  if (event.detail < 2) dismiss()
}

function dismiss() {
  if (!props.locked) open.value = false
}

// [data-closing] switches the dialog to its exit animation (shell.css); it closes when that
// has played. The backdrop fades on its own clock; the limit covers an animation that never
// ends (a hidden tab).
const LEAVE_LIMIT_MS = 600
function leave(el: HTMLDialogElement) {
  el.dataset.closing = ''
  const done = () => {
    stopLeaving?.()
    el.close()
    onClose()
  }
  const onEnd = (event: AnimationEvent) => {
    if (event.target === el && !event.pseudoElement) done()
  }
  const timer = setTimeout(done, LEAVE_LIMIT_MS)
  el.addEventListener('animationend', onEnd)
  stopLeaving = () => {
    clearTimeout(timer)
    el.removeEventListener('animationend', onEnd)
    delete el.dataset.closing
    stopLeaving = null
  }
}

watch(open, async (value) => {
  if (value) shown.value = true
  await nextTick()
  const el = dialog.value
  if (!el) return
  if (value) {
    // Opened again while it was leaving: it never left — it just stays.
    if (stopLeaving) return stopLeaving()
    if (el.open) return
    trigger = focusOrigin()
    el.showModal()
    live = true
    pushDialog(el)
    toast.raise()
    // On a phone the keyboard would cover half the sheet: no autofocus there. Focus goes to
    // the sheet itself — WebKit rings the × that showModal() picked after a tap.
    if (matchMedia('(pointer: coarse)').matches) {
      el.focus({ preventScroll: true })
    } else {
      const first = el.querySelector<HTMLElement>('[autofocus], input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])')
      setTimeout(() => first?.focus({ preventScroll: true }), 60)
    }
  } else if (el.open && !stopLeaving) {
    leave(el)
  }
}, { immediate: true })

// While a request is on its way the form is inert and lets the focus go. If it was refused, the
// focus returns to where it was: what is wrong is put right without reaching for the mouse.
let held: HTMLElement | null = null
watch(() => props.locked, async (locked) => {
  if (locked) {
    const active = document.activeElement
    held = active instanceof HTMLElement && dialog.value?.contains(active) ? active : null
    return
  }
  const back = held
  held = null
  await nextTick()
  if (open.value && back?.isConnected && !dialog.value?.querySelector(':focus')) back.focus({ preventScroll: true })
})

// Runs right after close(), not by its event: that one comes a task later, and a dialog opened
// again in between would be emptied by it. The event still covers a close by the browser.
function onClose() {
  if (!live || dialog.value?.open) return
  live = false
  stopLeaving?.()
  shown.value = false
  if (dialog.value) dropDialog(dialog.value)
  open.value = false
  emit('closed')
  if (trigger?.isConnected) trigger.focus({ preventScroll: true })
  trigger = null
}

onBeforeUnmount(() => {
  stopLeaving?.()
  if (dialog.value?.open) dialog.value.close()
  if (dialog.value) dropDialog(dialog.value)
})
</script>

<template>
  <dialog
    ref="dialog"
    class="modal"
    :class="props.variant"
    tabindex="-1"
    :aria-labelledby="labelledby"
    @close="onClose"
    :closedby="locked ? 'none' : undefined"
    @cancel.prevent="dismiss"
    @click.self="onBackdrop"
  >
    <slot v-if="shown" />
  </dialog>
</template>
