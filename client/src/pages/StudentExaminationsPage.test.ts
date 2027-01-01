import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import StudentExaminationsPage from './StudentExaminationsPage.vue'
import { api } from '../lib/http'
vi.mock('../lib/http', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  message: () => 'Start failed',
}))
vi.mock('../stores/auth', () => ({
  useAuth: () => ({ can: (permission: string) => permission.startsWith('delivery.') }),
}))
vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn(async () => undefined) }),
}))
const schedule = {
  id: 1,
  code: 'ICT-EXAM',
  title: 'Networked delivery paper',
  status: 'published',
  starts_at: '2026-03-01T10:00:00Z',
  ends_at: '2026-03-01T12:00:00Z',
  duration_seconds: 3600,
  attempt_limit: 2,
  attempt_count: 0,
  active_attempt_id: null,
  window_state: 'open',
}
beforeEach(() => {
  vi.mocked(api.get).mockReset()
  vi.mocked(api.post).mockReset()
  vi.mocked(api.get).mockResolvedValue({
    data: {
      data: [schedule],
      meta: { request_id: 'r1', pagination: { current_page: 1, last_page: 1, per_page: 20, total: 1 } },
    },
  })
})
describe('Pre-start briefing and integrity acknowledgement', () => {
  it('shows the briefing details and keeps the server start disabled until acknowledged', async () => {
    const w = mount(StudentExaminationsPage, {
      global: { stubs: { RouterLink: true, AttemptReceipt: true } },
    })
    await flushPromises()
    await w.findAll('button').find((b) => b.text().includes('Start examination'))!.trigger('click')
    await flushPromises()
    expect(w.get('#start-heading').text()).toContain('Networked delivery paper')
    expect(w.text()).toContain('ICT-EXAM · Networked delivery paper')
    expect(w.text()).toContain('01:00:00')
    expect(w.text()).toContain('Permitted attempts: 2')
    expect(w.text()).toContain('academic integrity notice')
    const acknowledge = w.get<HTMLInputElement>('#integrity-ack')
    expect(acknowledge.element.checked).toBe(false)
    const confirm = w.findAll('button').find((b) => b.text().includes('Confirm start'))!
    expect(confirm.attributes('disabled')).toBeDefined()
    expect(api.post).not.toHaveBeenCalled()
    await acknowledge.setValue(true)
    expect(confirm.attributes('disabled')).toBeUndefined()
    await confirm.trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/student/examinations/1/attempts', {
      expected_attempt_count: 0,
    })
    w.unmount()
  })
})
