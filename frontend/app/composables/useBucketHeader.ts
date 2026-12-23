// A bucket page's top bar: the bucket's name and status, from the sidebar's list.
export function useBucketHeader() {
  const route = useRoute()
  const { buckets, state } = useBuckets()
  const bucket = computed(() => buckets.value.find((b) => b.id === route.params.id) ?? null)
  usePageHeader(() => ({ title: bucket.value?.name ?? '', status: bucket.value?.status.name, loading: !bucket.value && state.value === 'loading' }))
  return bucket
}
