export function percentOf(used: number, quota: number): number {
  return quota > 0 ? Math.min(100, (used / quota) * 100) : 0
}

/** What takes any space is never "0%". */
export const percentText = (percent: number): string => (percent > 0 && percent < 1 ? '<1%' : Math.round(percent) + '%')

/** The quota bar's tone: amber from 70%, red from 90%. */
export function quotaState(percent: number): string {
  if (percent >= 90) return 'is-danger'
  if (percent >= 70) return 'is-warn'
  return ''
}

/** A bucket's status as a colour: works, on its way, switched off. */
export const bucketTone = ({ name }: { name: string }): string =>
  name === 'ACTIVE' ? 'ok' : name === 'INACTIVE' ? 'mute' : 'warn'
