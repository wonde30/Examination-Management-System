import { beforeEach, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import ReportsPage from './ReportsPage.vue'
import { api } from '../lib/http'
vi.mock('../lib/http', () => ({
  api: { get: vi.fn() },
  message: () => 'Request denied',
  exportMessage: async () => 'Export denied',
}))
vi.mock('../stores/auth', () => ({ useAuth: () => ({ can: () => true }) }))
const options = {
  data: {
    data: [
      { id: 1, code: 'FIRST' },
      { id: 2, code: 'SECOND' },
    ],
    meta: {},
  },
}
const report = { data: { data: [{ title: 'First examination private report' }], meta: {} } }
beforeEach(() => vi.mocked(api.get).mockReset())
it('retries examination discovery when the initial options request fails', async () => {
  vi.mocked(api.get)
    .mockRejectedValueOnce(new Error('temporary outage'))
    .mockResolvedValueOnce(options)
  const w = mount(ReportsPage)
  await flushPromises()
  await w.get('[role="alert"] button').trigger('click')
  await flushPromises()
  expect(api.get).toHaveBeenCalledTimes(2)
  expect(w.get('#report-exam').text()).toContain('FIRST')
  expect(w.find('[role="alert"]').exists()).toBe(false)
  w.unmount()
})
it('ignores an old report when the selected examination changes before it arrives', async () => {
  let resolve!: (r: unknown) => void
  vi.mocked(api.get)
    .mockResolvedValueOnce(options)
    .mockImplementationOnce(() => new Promise((r) => (resolve = r)))
  const w = mount(ReportsPage)
  await flushPromises()
  await w.get('form').trigger('submit')
  await w.get('#report-exam').setValue('2')
  resolve(report)
  await flushPromises()
  expect(w.text()).not.toContain('First examination private report')
  expect(w.find('table').exists()).toBe(false)
  w.unmount()
})
it('does not label an older response as a newly selected report type', async () => {
  let resolve!: (r: unknown) => void
  vi.mocked(api.get)
    .mockResolvedValueOnce(options)
    .mockImplementationOnce(() => new Promise((r) => (resolve = r)))
  const w = mount(ReportsPage)
  await flushPromises()
  await w.get('form').trigger('submit')
  await w.get('#report-kind').setValue('results')
  resolve(report)
  await flushPromises()
  expect(w.find('table').exists()).toBe(false)
  w.unmount()
})
it('clears a previously loaded private report when a refresh is denied', async () => {
  vi.mocked(api.get)
    .mockResolvedValueOnce(options)
    .mockResolvedValueOnce(report)
    .mockRejectedValueOnce({ response: { status: 403 } })
  const w = mount(ReportsPage)
  await flushPromises()
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.text()).toContain('First examination private report')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.find('table').exists()).toBe(false)
  expect(w.text()).toContain('Request denied')
  w.unmount()
})
