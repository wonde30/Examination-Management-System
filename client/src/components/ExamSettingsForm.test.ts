import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, it, expect, vi } from 'vitest'
import ExamSettingsForm from './ExamSettingsForm.vue'
import type { Revision } from '../lib/examinations'
const { patch } = vi.hoisted(() => ({ patch: vi.fn() }))
vi.mock('../lib/http', () => ({
  api: { patch },
  message: () => 'Revision changed. Reload before saving.',
}))
vi.mock('../stores/auth', () => ({ useAuth: () => ({ can: () => true }) }))
const revision = {
  id: 8,
  examination_id: 4,
  title: 'Original',
  starts_at: '2026-11-02 07:00:00.000000',
  ends_at: '2026-11-02 09:00:00.000000',
  duration_seconds: 3600,
  attempt_limit: 1,
  question_order: 'fixed',
  weight_percent: '30.0000',
  grading_scale_id: null,
  rounding_places: 2,
  examination_type_id: 3,
  updated_at: '2026-10-27 10:00:00.123456',
  allowed_ip_cidrs: ['192.168.10.0/24'],
} as Revision
beforeEach(() => vi.clearAllMocks())
describe('Draft settings boundary', () => {
  it('never renders or sends instructions absent from the protected DTO', async () => {
    patch.mockResolvedValue({ data: { data: revision } })
    const w = mount(ExamSettingsForm, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    expect(w.find('#exam-instructions').exists()).toBe(false)
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(patch).toHaveBeenCalledWith(
      '/examination-revisions/8',
      expect.not.objectContaining({ instructions: expect.anything() }),
    )
    expect(patch.mock.calls[0]![1].expected_updated_at).toBe(revision.updated_at)
    expect(patch.mock.calls[0]![1].allowed_ip_cidrs).toEqual(['192.168.10.0/24'])
    expect(w.get<HTMLInputElement>('#exam-cidrs').element.value).toBe('192.168.10.0/24')
    w.unmount()
  })
  it('sends an empty allowlist when the optional lab address input is cleared', async () => {
    patch.mockResolvedValue({ data: { data: revision } })
    const w = mount(ExamSettingsForm, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    await w.get('#exam-cidrs').setValue('')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(patch.mock.calls[0]![1].allowed_ip_cidrs).toEqual([])
    w.unmount()
  })
  it('normalizes comma separated lab CIDR entries before saving', async () => {
    patch.mockResolvedValue({ data: { data: revision } })
    const w = mount(ExamSettingsForm, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    await w.get('#exam-cidrs').setValue(' 10.0.0.0/24 , 10.1.0.5 , ')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(patch.mock.calls[0]![1].allowed_ip_cidrs).toEqual(['10.0.0.0/24', '10.1.0.5'])
    w.unmount()
  })
  it('keeps unsaved values after a stale-token conflict', async () => {
    patch.mockRejectedValue({ response: { status: 409 } })
    const w = mount(ExamSettingsForm, {
      props: { revision },
      global: { stubs: { ReferencePicker: true } },
    })
    await w.get('#exam-title').setValue('Keep my draft')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.get<HTMLInputElement>('#exam-title').element.value).toBe('Keep my draft')
    expect(w.text()).toContain('Revision changed')
    expect(w.emitted('saved')).toBeUndefined()
    expect(w.emitted('busy')).toEqual([[true], [false]])
    w.unmount()
  })
})
