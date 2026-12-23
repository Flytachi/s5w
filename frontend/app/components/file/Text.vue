<script setup lang="ts">
// A text file as plain text: whatever is inside — a page, a script — is only characters here.
// Of a large one, its beginning: a log of a gigabyte must not land in the tab's memory.
const props = defineProps<{ src: string; size: number }>()
const emit = defineEmits<{ ready: []; failed: [] }>()
const { t, bytes } = useLang()

const LIMIT = 512 * 1024
const text = ref<string | null>(null)

/** UTF-8, or the Windows encoding Excel still saves a Russian CSV in. */
function decode(data: ArrayBuffer): string {
  try {
    // `stream` drops a character the limit has cut in two instead of failing on it.
    return new TextDecoder('utf-8', { fatal: true }).decode(data, { stream: true })
  } catch {
    return new TextDecoder('windows-1251').decode(data)
  }
}

const abort = new AbortController()
onBeforeUnmount(() => abort.abort())
onMounted(async () => {
  try {
    const res = await fetch(props.src, { headers: { Range: `bytes=0-${LIMIT - 1}` }, signal: abort.signal })
    if (!res.ok) throw new Error(String(res.status))
    text.value = decode(await res.arrayBuffer())
    emit('ready')
  } catch {
    if (!abort.signal.aborted) emit('failed')
  }
})
</script>

<template>
  <div class="ftext">
    <p v-if="text !== null && size > LIMIT" class="ftext__note">{{ t('viewer.beginning', { shown: bytes(LIMIT), size: bytes(size) }) }}</p>
    <pre class="ftext__body" tabindex="0">{{ text }}</pre>
  </div>
</template>
