import { mount, flushPromises } from '@vue/test-utils'
import { vi, describe, it, expect, beforeEach } from 'vitest'
import RecoveryVerification from './RecoveryVerification.vue'
import { api } from '../lib/http'
vi.mock('../lib/http', () => ({
  api: { get: vi.fn() },
  message: () => 'Could not load verification.',
}))
const get = vi.mocked(api.get)
describe('RecoveryVerification', () => {
  beforeEach(() => vi.resetAllMocks())
  it('shows verified counts without claiming continuing production health', async () => {
    get.mockResolvedValue({
      data: {
        data: {
          status: 'passed',
          checked_at: '2026-10-27T12:00:00Z',
          table_count: 73,
          row_count: 120,
          mismatch_count: 0,
        },
      },
    })
    const wrapper = mount(RecoveryVerification, { props: { runId: 8 } })
    await flushPromises()
    expect(get).toHaveBeenCalledWith('/backup-runs/8/verification')
    expect(wrapper.text()).toContain('matched the signed backup snapshot')
    expect(wrapper.text()).toContain('73')
    expect(wrapper.text()).toContain('120')
    expect(wrapper.text()).toContain('does not authorize production cutover')
  })
  it('explains missing legacy evidence', async () => {
    get.mockResolvedValue({ data: { data: { status: 'not_checked' } } })
    const w = mount(RecoveryVerification, { props: { runId: 4 } })
    await flushPromises()
    expect(w.text()).toContain('legacy backup')
    expect(w.text()).not.toContain('Tables checked')
  })
  it('supports retry after a failed request', async () => {
    get.mockRejectedValueOnce(new Error('HTTP')).mockResolvedValue({
      data: {
        data: {
          status: 'failed',
          checked_at: '2026-10-27T12:00:00Z',
          table_count: 73,
          row_count: 1,
          mismatch_count: 2,
        },
      },
    })
    const w = mount(RecoveryVerification, { props: { runId: 4 } })
    await flushPromises()
    expect(w.get('[role="alert"]').text()).toContain('Could not load verification')
    await w.get('button').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('schema, data or integrity mismatch')
  })
  it('ignores a stale response after selecting another run', async () => {
    let resolveFirst: (v: unknown) => void = () => {}
    get
      .mockImplementationOnce(
        () =>
          new Promise((r) => {
            resolveFirst = r
          }) as ReturnType<typeof api.get>,
      )
      .mockResolvedValue({ data: { data: { status: 'not_checked' } } })
    const w = mount(RecoveryVerification, { props: { runId: 1 } })
    await w.setProps({ runId: 2 })
    await flushPromises()
    resolveFirst({ data: { data: { status: 'passed' } } })
    await flushPromises()
    expect(w.text()).toContain('No verification result')
    expect(w.text()).not.toContain('matched the signed')
  })
  it('does not invent row counts when a recheck is unavailable', async () => {
    get.mockResolvedValue({
      data: { data: { status: 'unavailable', checked_at: '2026-10-27T12:00:00Z' } },
    })
    const wrapper = mount(RecoveryVerification, { props: { runId: 8 } })
    await flushPromises()
    expect(wrapper.text()).toContain('could not be validated')
    expect(wrapper.text()).toContain('Unavailable')
    expect(wrapper.text()).not.toContain('matched the signed backup snapshot')
  })
})
