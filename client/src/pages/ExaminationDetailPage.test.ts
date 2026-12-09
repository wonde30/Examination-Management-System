import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ExaminationDetailPage from './ExaminationDetailPage.vue'
const { get, leave } = vi.hoisted(() => ({ get: vi.fn(), leave: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get }, message: () => 'Load failed' }))
vi.mock('vue-router', () => ({ onBeforeRouteLeave: leave }))
const detail = {
  examination: { id: 7, code: 'META', course_offering_id: 4 },
  context: { course_offering_id: 4, course_id: 3, section_id: 2, semester_id: 1 },
  revisions: [{ id: 9, revision_no: 1, title: 'Metadata only', status: 'in_review' }],
}
const revision = {
  id: 9,
  examination_id: 7,
  revision_no: 1,
  title: 'Metadata only',
  status: 'in_review',
  starts_at: '2026-11-02 07:00:00.000000',
  ends_at: '2026-11-02 09:00:00.000000',
  duration_seconds: 3600,
  attempt_limit: 1,
  total_marks: '15.0000',
  weight_percent: '30.0000',
  question_order: 'fixed',
  rounding_places: 2,
  grading_scale_id: null,
  is_latest: true,
  context: detail.context,
  capabilities: {
    paper: false,
    edit_settings: false,
    review: false,
    cancel: false,
    publish: false,
    eligibility_view: false,
    eligibility_manage: false,
  },
}
beforeEach(() => {
  vi.clearAllMocks()
  get.mockImplementation((url: string) =>
    Promise.resolve({ data: { data: url === '/examinations/7' ? detail : revision } }),
  )
})
describe('Examination workspace authorization', () => {
  it('does not mount restricted paper, reviews, settings or eligibility without record capabilities', async () => {
    const w = mount(ExaminationDetailPage, {
      props: { examId: 7 },
      global: { stubs: { RouterLink: true } },
    })
    await flushPromises()
    const buttons = w.findAll('button').map((b) => b.text())
    expect(buttons).not.toContain('Paper')
    expect(buttons).not.toContain('Settings')
    expect(buttons).not.toContain('Record independent review')
    expect(get.mock.calls.map((c) => c[0])).toEqual(['/examinations/7', '/examination-revisions/9'])
    expect(w.text()).toContain('restricted by a separate paper-read capability')
    w.unmount()
  })
  it('requires paper visibility for the informed-review UI even with a review capability', async () => {
    get.mockImplementation((url: string) =>
      Promise.resolve({
        data: {
          data:
            url === '/examinations/7'
              ? detail
              : { ...revision, capabilities: { ...revision.capabilities, review: true } },
        },
      }),
    )
    const w = mount(ExaminationDetailPage, {
      props: { examId: 7 },
      global: { stubs: { RouterLink: true } },
    })
    await flushPromises()
    expect(w.findAll('button').some((b) => b.text() === 'Record independent review')).toBe(false)
    expect(get).toHaveBeenCalledTimes(2)
    w.unmount()
  })
})
