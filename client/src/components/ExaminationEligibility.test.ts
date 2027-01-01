import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ExaminationEligibility from './ExaminationEligibility.vue'
import type { Revision } from '../lib/examinations'
const { get, put } = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get, put }, message: () => 'Decision failed' }))
const revision = {
  id: 8,
  examination_id: 4,
  context: { course_offering_id: 5, course_id: 1, section_id: 1, semester_id: 1 },
  capabilities: { eligibility_view: true, eligibility_manage: true },
} as unknown as Revision
const envelope = (list: unknown[]) => ({
  data: {
    data: list,
    meta: { request_id: 't', pagination: { current_page: 1, last_page: 1, per_page: 20, total: list.length } },
  },
})
const rows = [
  {
    id: 11,
    course_enrollment_id: 7,
    status: 'eligible',
    reason: null,
    decided_by: 3,
    decided_at: '2026-03-01 10:00:00',
    frozen: true,
    can_update: true,
  },
  {
    id: 12,
    course_enrollment_id: 9,
    status: 'ineligible',
    reason: 'Admission lapsed',
    decided_by: 3,
    decided_at: '2026-03-02 10:00:00',
    frozen: false,
    can_update: true,
  },
]
async function clickButton(wrapper: { findAll: (sel: string) => { text: () => string; trigger: (e: string) => Promise<unknown> }[] }, text: string) {
  const hit = wrapper.findAll('button').find((b) => b.text().includes(text))
  if (!hit) throw new Error('missing button: ' + text)
  await hit.trigger('click')
}
beforeEach(() => {
  vi.clearAllMocks()
  get.mockResolvedValue(envelope(rows))
})
describe('Frozen eligibility override wiring', () => {
  it('submits a mandatory override_reason for a frozen decision', async () => {
    put.mockResolvedValue({ data: { data: {} } })
    const w = mount(ExaminationEligibility, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    await flushPromises()
    expect(w.text()).toContain('Frozen: the student already has a recorded attempt')
    expect(w.text()).toContain('Override frozen decision #11')
    await clickButton(w, 'Override frozen decision')
    expect(w.find('#eligibility-override').exists()).toBe(true)
    await w.get<HTMLTextAreaElement>('#eligibility-override').setValue('Lab incident documented')
    await w.get('form').trigger('submit')
    await clickButton(w, 'Confirm eligibility decision')
    await flushPromises()
    expect(put).toHaveBeenCalledWith('/examinations/4/eligibilities', {
      course_enrollment_id: 7,
      status: 'eligible',
      reason: null,
      override_reason: 'Lab incident documented',
    })
    w.unmount()
  })
  it('omits override_reason for an unfrozen decision edit', async () => {
    put.mockResolvedValue({ data: { data: {} } })
    const w = mount(ExaminationEligibility, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    await flushPromises()
    await clickButton(w, 'Edit decision')
    expect(w.find('#eligibility-override').exists()).toBe(false)
    await w.get('form').trigger('submit')
    await clickButton(w, 'Confirm eligibility decision')
    await flushPromises()
    expect(put).toHaveBeenCalledWith('/examinations/4/eligibilities', {
      course_enrollment_id: 9,
      status: 'ineligible',
      reason: 'Admission lapsed',
    })
    w.unmount()
  })
  it('keeps the entered decision when the frozen override is refused with 409', async () => {
    put.mockRejectedValue({ isAxiosError: true, response: { status: 409 } })
    const w = mount(ExaminationEligibility, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    await flushPromises()
    await clickButton(w, 'Override frozen decision')
    await w.get<HTMLTextAreaElement>('#eligibility-override').setValue('Documented reason')
    await w.get('form').trigger('submit')
    await clickButton(w, 'Confirm eligibility decision')
    await flushPromises()
    expect(w.text()).toContain('frozen decision needs a non-empty override reason')
    expect(w.get<HTMLTextAreaElement>('#eligibility-override').element.value).toBe('Documented reason')
    w.unmount()
  })
})
