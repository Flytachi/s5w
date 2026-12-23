<script setup lang="ts">
// Choosing the files of a bucket and where they go. Sending is not the dialog's business:
// the queue (useUploads) goes on when it is closed.
import type { FileItem, FolderCard } from '~/types/panel'
import type { UploadItem } from '~/composables/useUploads'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ bucketId: string; bucketName: string; folders: FolderCard[]; folder: string }>()
const emit = defineEmits<{ uploaded: [file: FileItem] }>()
const { t, plural, bytes } = useLang()

const uploads = useUploads()
const target = ref('')
const touch = matchMedia('(pointer: coarse)').matches

watch(open, (value) => {
  if (value) target.value = props.folder
})

const queue = computed(() => uploads.queue.value.filter((item) => item.bucket.id === props.bucketId))
const undone = computed(() => queue.value.filter((item) => item.status !== 'done'))
const sending = computed(() => queue.value.some((item) => item.status === 'waiting' || item.status === 'working'))
// What the button sends: the drafts, and the failed files once more.
const ready = computed(() => queue.value.filter((item) => item.status === 'draft' || item.status === 'failed'))
const images = computed(() => undone.value.filter((item) => item.image).length)
const total = computed(() => (undone.value.length
  ? `${plural('files.count', undone.value.length)} · ${bytes(undone.value.reduce((sum, item) => sum + item.file.size, 0))}`
  : ''))

/** Files added while the bucket is being uploaded to go by themselves; else they wait for the button. */
function add(files: File[], folder = target.value) {
  uploads.add({ id: props.bucketId, name: props.bucketName }, files, sending.value ? folder : null)
}
// Files dropped on the page itself: the dialog opens with them.
defineExpose({ add })

uploads.onLanded(props.bucketId, (file) => emit('uploaded', file))
onBeforeUnmount(() => uploads.dropAll((item) => item.bucket.id === props.bucketId && item.status === 'draft'))

function onPick(event: Event) {
  const el = event.target as HTMLInputElement
  add([...(el.files ?? [])])
  el.value = ''
}

const dragging = useFileDrop(open, () => true, (files) => add(files))

// Browsers call every pasted picture image.png, and a folder keeps names unique.
function named(file: File): File {
  if (file.name !== 'image.png') return file
  const now = new Date()
  const two = (n: number) => String(n).padStart(2, '0')
  const date = [now.getFullYear(), two(now.getMonth() + 1), two(now.getDate())].join('-')
  const time = [two(now.getHours()), two(now.getMinutes()), two(now.getSeconds())].join('-')
  return new File([file], `${t('upload.pasted')} ${date} ${time}.png`, { type: file.type })
}

function onPaste(event: ClipboardEvent) {
  const files = Array.from(event.clipboardData?.files ?? [])
  if (files.length === 0) return
  event.preventDefault()
  add(files.map(named))
}

function listen(on: boolean) {
  const change = on ? window.addEventListener : window.removeEventListener
  change('paste', onPaste as EventListener)
}
watch(open, listen)

onBeforeUnmount(() => listen(false))

/** "Apply to all" — ten pictures need not be set up ten times. */
function share(from: UploadItem) {
  for (const item of undone.value) {
    if (item !== from && item.image && from.image) item.image = { ...from.image }
  }
  toast.show(t('upload.optionsShared'), { type: 'ok', timeout: 2000 })
}

const elsewhere = (item: UploadItem) => item.folder !== null && item.folder !== target.value
const editable = (item: UploadItem) => item.status !== 'working' && item.status !== 'done'
const tone = (item: UploadItem) => ({ draft: 'tone--mute', waiting: 'tone--mute', working: 'tone--brand', done: 'tone--ok', failed: 'tone--danger' })[item.status]
</script>

<template>
  <UiModal v-model:open="open" variant="modal--upload modal--full" labelledby="modal-upload-title">
    <div class="modal__inner">
      <UiModalHead id="modal-upload-title" :title="t('modal.upload.title')" icon="upload" @close="open = false" />
      <div class="modal__body">
        <div class="stack">
          <UiField :label="t('modal.upload.where')" for="upload-folder" :hint="t('modal.upload.hint')">
            <FolderSelect id="upload-folder" v-model="target" :folders="folders" />
          </UiField>

          <label class="file-drop" :class="{ 'file-drop--slim': queue.length > 0, 'file-drop--touch': touch }">
            <UiIcon :name="queue.length ? 'plus' : 'upload'" />
            <span class="file-drop__title">{{ t(queue.length ? 'modal.upload.more' : touch ? 'modal.upload.choose' : 'modal.upload.drop') }}</span>
            <span v-if="!touch" class="text-sm text-muted">{{ t(queue.length ? 'modal.upload.moreHint' : 'modal.upload.pick') }}</span>
            <input type="file" multiple @change="onPick">
          </label>

          <div v-if="queue.length" data-upload-list>
            <div v-for="item in queue" :key="item.key" class="upload-item">
              <img v-if="item.thumb" class="upload-item__art" :src="item.thumb" alt="" loading="lazy" decoding="async" @error="item.thumb = null">
              <span v-else class="ftype upload-item__art" :class="`ftype--${kind(item.file.type).kind}`"><UiIcon :name="kind(item.file.type).icon" /></span>
              <div class="fileline__body">
                <div class="fileline__name" :title="item.file.name">{{ item.file.name }}</div>
                <div class="fileline__meta" :title="item.note">{{ bytes(item.file.size) }}<template v-if="elsewhere(item)"><span class="dot-sep" />→ {{ item.folder || t('files.bucketRoot') }}</template><template v-if="item.note"><span class="dot-sep" />{{ item.note }}</template></div>
              </div>
              <UploadImageOptions
                v-if="item.image && editable(item)" v-model="item.image" :mime="item.file.type"
                :can-share="images > 1" @share="share(item)"
              />
              <div class="upload-item__side">
                <span v-if="item.badge" class="tone tone--sm" :class="tone(item)" data-badge>{{ item.badge }}</span>
                <button type="button" class="icon-btn icon-btn--ghost icon-btn--sm" :aria-label="t('upload.remove')" :data-hint="t('upload.remove')" @click="uploads.drop(item)">
                  <UiIcon name="x" size="sm" />
                </button>
              </div>
              <div v-if="item.status === 'working' || item.status === 'failed'" class="progress upload-item__progress">
                <div class="progress__bar" :class="{ 'is-failed': item.status === 'failed' }" :style="{ width: item.percent + '%' }" />
              </div>
            </div>
          </div>
        </div>
      </div>
      <footer class="modal__footer">
        <span class="text-sm text-muted">{{ total }}</span>
        <button v-if="ready.length > 0" type="button" class="btn btn--ghost btn--sm upload-clear" @click="uploads.dropAll((item) => ready.includes(item))">{{ t('upload.clear') }}</button>
        <span class="grow" />
        <button type="button" class="btn btn--ghost" @click="open = false">{{ t('common.close') }}</button>
        <button type="button" class="btn btn--primary" :class="{ 'is-busy': sending && ready.length === 0 }" :disabled="ready.length === 0" data-upload-start @click="uploads.submit(bucketId, target)">
          <UiLoader v-if="sending && ready.length === 0" size="sm" /><UiIcon v-else name="upload" size="sm" /> <span>{{ t('files.upload') }}</span>
        </button>
      </footer>
      <div v-if="dragging" class="drop-veil"><UiIcon name="upload" /> {{ t('upload.release') }}</div>
    </div>
  </UiModal>
</template>
