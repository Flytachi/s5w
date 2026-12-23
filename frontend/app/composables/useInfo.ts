// Where the client API and delivery live — another port than this panel, so the
// panel asks once instead of guessing from its own address. The version is the
// release the image was built from, or `dev`; `update` — a newer release, when one is out.
export interface PanelInfo { baseUrl: string; configured: boolean; version: string; update: string | null }

const info = ref<PanelInfo | null>(null)
let loading: Promise<unknown> | null = null

export function useInfo() {
  loading ??= api.get<PanelInfo>('/panel/info').then((value) => (info.value = value)).catch(() => (loading = null))
  return info
}
