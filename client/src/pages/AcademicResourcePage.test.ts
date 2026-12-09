import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AcademicResourcePage from './AcademicResourcePage.vue'
const { get, can } = vi.hoisted(() => ({ get: vi.fn(), can: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get }, message: () => 'Service unavailable' }))
vi.mock('../stores/auth', () => ({ useAuth: () => ({ can }) }))
vi.mock('vue-router', () => ({ onBeforeRouteLeave: vi.fn() }))
beforeEach(() => {
  vi.clearAllMocks()
  can.mockReturnValue(true)
})
describe('Scoped academic screen actions', () => {
  it('uses each record capability instead of promoting a general manage grant', async () => {
    get.mockResolvedValue({
      data: {
        data: [
          { id: 1, code: 'OWN', name: 'Own course', capabilities: { update: true, delete: false } },
          {
            id: 2,
            code: 'OTHER',
            name: 'Other course',
            capabilities: { update: false, delete: false },
          },
        ],
        meta: { pagination: { current_page: 1, last_page: 1, total: 2 } },
      },
    })
    const w = mount(AcademicResourcePage, {
      props: { resourceKey: 'courses' },
      global: { stubs: { RouterLink: true } },
    })
    await flushPromises()
    const rows = w.findAll('tbody tr')
    expect(rows[0]!.find('button').text()).toBe('View / edit')
    expect(rows[1]!.find('button').text()).toBe('View')
    await rows[1]!.find('button').trigger('click')
    expect(w.findAll('button').some((b) => b.text() === 'Save record')).toBe(false)
    expect(w.findAll('button').some((b) => b.text() === 'Remove unused record')).toBe(false)
    w.unmount()
  })
  it('shows a retriable service error without a fabricated empty result', async () => {
    get.mockRejectedValue(new Error('offline'))
    const w = mount(AcademicResourcePage, {
      props: { resourceKey: 'courses' },
      global: { stubs: { RouterLink: true } },
    })
    await flushPromises()
    expect(w.get('[role="alert"]').text()).toContain('Service unavailable')
    expect(w.text()).not.toContain('No records to show')
    w.unmount()
  })
})
