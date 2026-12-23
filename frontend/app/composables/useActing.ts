// An action on a list: its request and the reload after it are one wait, and the list is
// held for all of it — nothing in it can be pressed twice or looks stuck.
export type Act = (run: () => Promise<unknown>) => Promise<void>

export function useActing() {
  const running = ref(0)
  const act: Act = async (run) => {
    running.value++
    try {
      await run()
    } finally {
      running.value--
    }
  }
  return { acting: computed(() => running.value > 0), act }
}
