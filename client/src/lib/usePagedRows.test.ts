import { beforeEach, afterEach, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import { usePagedRows } from './usePagedRows'
import { api } from './http'
vi.mock('./http', () => ({ api: { get: vi.fn() }, message: () => 'Not authorized' }))
beforeEach(() => {
  vi.useFakeTimers()
  vi.mocked(api.get).mockReset()
})
afterEach(() => vi.useRealTimers())
const setup = () =>
  mount(
    defineComponent({
      setup() {
        const list = usePagedRows<{ id: number }>(() => '/student/results', true)
        return () =>
          h('div', list.error.value || list.rows.value.map((r) => String(r.id)).join(','))
      },
    }),
  )
it('bounds pagination and clears protected rows when an automatic refresh is denied', async () => {
  vi.mocked(api.get)
    .mockResolvedValueOnce({
      data: { data: [{ id: 71 }], meta: { pagination: { last_page: 1, total: 1 } } },
    })
    .mockRejectedValueOnce({ response: { status: 403 } })
  const w = setup()
  await flushPromises()
  expect(w.text()).toBe('71')
  expect(api.get).toHaveBeenCalledWith('/student/results', { params: { page: 1, per_page: 20 } })
  await vi.advanceTimersByTimeAsync(30000)
  await flushPromises()
  expect(w.text()).toBe('Not authorized')
  w.unmount()
})
it('ignores a late list response and removes polling on unmount', async () => {
  let resolve!: (r: unknown) => void
  vi.mocked(api.get).mockImplementationOnce(
    () =>
      new Promise((r) => {
        resolve = r
      }),
  )
  const w = setup()
  w.unmount()
  resolve({ data: { data: [{ id: 71 }], meta: {} } })
  await flushPromises()
  await vi.advanceTimersByTimeAsync(60000)
  expect(api.get).toHaveBeenCalledTimes(1)
})
