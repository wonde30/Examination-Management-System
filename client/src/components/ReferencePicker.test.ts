import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, it, expect, vi } from 'vitest'
import ReferencePicker from './ReferencePicker.vue'
const { get, can } = vi.hoisted(() => ({ get: vi.fn(), can: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get }, message: () => 'Load failed' }))
vi.mock('../stores/auth', () => ({ useAuth: () => ({ can }) }))
const response = (id: number, page = 1, last = 2) => ({
  data: {
    data: [{ id, name: `Course ${id}` }],
    meta: { pagination: { current_page: page, last_page: last } },
  },
})
beforeEach(() => {
  vi.clearAllMocks()
  can.mockReturnValue(true)
})
describe('Reference selectors', () => {
  it('loads later pages and keeps a selected option from another page', async () => {
    get.mockResolvedValueOnce(response(1)).mockResolvedValueOnce(response(21, 2))
    const w = mount(ReferencePicker, {
      props: { id: 'pick', source: 'courses', permission: 'courses.view', modelValue: 1 },
    })
    await flushPromises()
    await w.get('[aria-label="Next courses options"]').trigger('click')
    await flushPromises()
    expect(get).toHaveBeenLastCalledWith('/courses', { params: { page: 2, per_page: 20 } })
    expect(w.text()).toContain('Course 1')
    expect(w.text()).toContain('Course 21')
    w.unmount()
  })
  it('does not request a reference without its read permission', async () => {
    can.mockReturnValue(false)
    const w = mount(ReferencePicker, {
      props: { id: 'pick', source: 'users', permission: 'users.view', modelValue: null },
    })
    await flushPromises()
    expect(get).not.toHaveBeenCalled()
    expect(w.text()).toContain('needs permission')
    w.unmount()
  })
  it('ignores an in-flight response after unmount', async () => {
    let resolve!: (value: unknown) => void
    get.mockReturnValue(new Promise((r) => (resolve = r)))
    const w = mount(ReferencePicker, {
      props: { id: 'pick', source: 'courses', permission: 'courses.view', modelValue: null },
    })
    w.unmount()
    resolve(response(99))
    await flushPromises()
    expect(get).toHaveBeenCalledTimes(1)
  })
})
