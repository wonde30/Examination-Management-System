import { ref, shallowRef, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from './http'
import type { Envelope } from '../types'
export function usePagedRows<T>(path: () => string, auto = false) {
  const rows = shallowRef<T[]>([]),
    loading = ref(true),
    refreshing = ref(false),
    error = ref(''),
    page = ref(1),
    last = ref(1),
    total = ref(0)
  let generation = 0,
    active = true,
    timer: ReturnType<typeof setInterval> | undefined
  async function load(next = page.value, quiet = false) {
    if (!active || refreshing.value) return
    const request = ++generation
    refreshing.value = true
    if (!quiet) {
      loading.value = true
      rows.value = []
    }
    error.value = ''
    try {
      const r = (await api.get<Envelope<T[]>>(path(), { params: { page: next, per_page: 20 } }))
        .data
      if (!active || request !== generation) return
      rows.value = r.data
      page.value = next
      last.value = r.meta.pagination?.last_page ?? 1
      total.value = r.meta.pagination?.total ?? r.data.length
    } catch (e) {
      if (active && request === generation) {
        rows.value = []
        error.value = message(e)
      }
    } finally {
      if (active && request === generation) {
        loading.value = false
        refreshing.value = false
      }
    }
  }
  function visible() {
    if (auto && !document.hidden) void load(page.value, true)
  }
  onMounted(() => {
    void load()
    if (auto) {
      timer = setInterval(visible, 30000)
      document.addEventListener('visibilitychange', visible)
    }
  })
  onBeforeUnmount(() => {
    active = false
    generation++
    rows.value = []
    if (timer) clearInterval(timer)
    document.removeEventListener('visibilitychange', visible)
  })
  return { rows, loading, refreshing, error, page, last, total, load }
}
