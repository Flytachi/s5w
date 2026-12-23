<script setup lang="ts">
// The names of icon buttons: `data-hint` on an element is all it takes. One hint for the
// whole panel — over a hovered element almost at once, over one reached with Tab at once. It
// is a popover, so it also stands above an open <dialog>. Hidden from screen readers: a button
// names itself with aria-label. A touch shows nothing.
const DELAY_MS = 150
const GAP = 6
const EDGE = 8

const box = ref<HTMLElement | null>(null)
const text = ref('')
let target: HTMLElement | null = null
let timer: ReturnType<typeof setTimeout> | undefined
let frame = 0
let tabbing = false

const hinted = (event: Event) => (event.target instanceof Element ? event.target.closest<HTMLElement>('[data-hint]') : null)

/** Whether the words are seen: a label for screen readers alone is a pixel wide. */
const says = (el: HTMLElement, hint: string) => [...el.querySelectorAll<HTMLElement>('span')]
  .some((part) => part.offsetWidth > 2 && part.childElementCount === 0 && part.textContent.includes(hint))

/** A text that hints itself in full (a note cut to a line) and is not cut. */
const whole = (el: HTMLElement, hint: string) => el.childElementCount === 0 && el.textContent === hint && el.scrollWidth <= el.clientWidth

/** Nothing to add: the words are on the button already, or its own menu is open under it. */
function redundant(el: HTMLElement): boolean {
  const hint = el.dataset.hint ?? ''
  return hint === '' || says(el, hint) || whole(el, hint) || (el.hasAttribute('aria-haspopup') && el.getAttribute('aria-expanded') === 'true')
}

function hide() {
  clearTimeout(timer)
  cancelAnimationFrame(frame)
  target = null
  if (box.value?.matches(':popover-open')) box.value.hidePopover()
}

// Followed while shown: the list under it may scroll, and the button may be gone.
function follow() {
  const el = box.value
  if (!el || !target?.isConnected || redundant(target)) return hide()
  if (text.value !== target.dataset.hint) text.value = target.dataset.hint ?? ''
  const at = target.getBoundingClientRect()
  const { offsetWidth: width, offsetHeight: height } = el
  const left = Math.min(at.left + at.width / 2 - width / 2, document.documentElement.clientWidth - width - EDGE)
  const above = at.top - height - GAP
  el.style.left = Math.max(EDGE, left) + 'px'
  el.style.top = (above >= EDGE ? above : at.bottom + GAP) + 'px'
  frame = requestAnimationFrame(follow)
}

async function show(el: HTMLElement) {
  if (redundant(el)) return
  target = el
  text.value = el.dataset.hint ?? ''
  await nextTick()
  if (target !== el || !box.value) return
  box.value.showPopover()
  follow()
}

function onOver(event: PointerEvent) {
  if (event.pointerType === 'touch') return
  const el = hinted(event)
  if (el === target && el) return
  hide()
  if (el) timer = setTimeout(show, DELAY_MS, el)
}

// Only a Tab: the focus a dialog or a closed menu hands over by itself says nothing.
function onFocus(event: FocusEvent) {
  const el = tabbing ? hinted(event) : null
  hide()
  if (el) show(el)
}

function onKey(event: KeyboardEvent) {
  tabbing = event.key === 'Tab'
  if (!tabbing) hide()
}

function onPress() {
  tabbing = false
  hide()
}

onMounted(() => {
  document.addEventListener('pointerover', onOver)
  document.addEventListener('focusin', onFocus)
  document.addEventListener('keydown', onKey, true)
  document.addEventListener('pointerdown', onPress, true)
  document.documentElement.addEventListener('pointerleave', hide)
})
onBeforeUnmount(() => {
  hide()
  document.removeEventListener('pointerover', onOver)
  document.removeEventListener('focusin', onFocus)
  document.removeEventListener('keydown', onKey, true)
  document.removeEventListener('pointerdown', onPress, true)
  document.documentElement.removeEventListener('pointerleave', hide)
})
</script>

<template>
  <div ref="box" class="hint" popover="manual" aria-hidden="true">{{ text }}</div>
</template>
