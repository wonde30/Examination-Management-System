import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AcademicResourcePage from './AcademicResourcePage.vue'
const { get, post, can } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), can: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get, post }, message: () => 'Service unavailable' }))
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
    expect(w.findAll('button').some((b) => b.text() === 'Import CSV roster')).toBe(false)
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
describe('Course enrollment CSV roster import wiring', () => {
  const rows = () => ({
    data: {
      data: [{ id: 3, course_offering_id: 7, student_id: 11, status: 'active' }],
      meta: { pagination: { current_page: 1, last_page: 1, total: 1 } },
    },
  })
  const mountEnrollments = () =>
    mount(AcademicResourcePage, {
      props: { resourceKey: 'course-enrollments' },
      global: {
        stubs: {
          RouterLink: true,
          ReferencePicker: {
            template:
              '<button type="button" data-testid="pick-offering" @click="$emit(\'update:model-value\', 7)">offering</button>',
          },
        },
      },
    })
  it('posts multipart form data to the offering import endpoint and reports the summary', async () => {
    get.mockResolvedValue(rows())
    post.mockResolvedValue({
      data: {
        data: {
          imported: [11],
          skipped: [12, 13],
          errors: [{ row: 4, error: 'Provide exactly one of student_id or email.' }],
        },
      },
    })
    const w = mountEnrollments()
    await flushPromises()
    await w.findAll('button').find((b) => b.text() === 'Import CSV roster')!.trigger('click')
    expect(w.find('#roster-import').exists()).toBe(true)
    await w.get('[data-testid="pick-offering"]').trigger('click')
    const file = new File(['email\nstudent@example.test\n'], 'roster.csv', { type: 'text/csv' })
    const picker = w.get<HTMLInputElement>('#roster-file').element
    Object.defineProperty(picker, 'files', { value: [file], configurable: true })
    await w.get('#roster-file').trigger('change')
    await w.get('#roster-import-form').trigger('submit')
    await flushPromises()
    expect(post).toHaveBeenCalledTimes(1)
    const [url, body] = post.mock.calls[0]! as [string, FormData]
    expect(url).toBe('/course-offerings/7/enrollments/import')
    expect(body).toBeInstanceOf(FormData)
    expect(body.get('file')).toBe(file)
    expect(w.get('#roster-summary').text()).toContain('1 imported')
    expect(w.get('#roster-summary').text()).toContain('2 skipped')
    expect(w.get('#roster-summary').text()).toContain('1 row errors')
    expect(w.get('#roster-summary').text()).toContain('Row 4')
    w.unmount()
  })
  it('keeps the import button hidden when the roster capability is absent', async () => {
    can.mockImplementation((permission: string) => permission !== 'course_enrollments.manage')
    get.mockResolvedValue(rows())
    const w = mountEnrollments()
    await flushPromises()
    expect(w.findAll('button').some((b) => b.text() === 'Import CSV roster')).toBe(false)
    expect(w.find('#roster-import').exists()).toBe(false)
    w.unmount()
  })
})
