import { beforeEach, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import AuditPage from './AuditPage.vue'
import { api } from '../lib/http'
vi.mock('../lib/http', () => ({ api: { get: vi.fn() }, message: () => 'Access changed' }))
const row = {
  id: 3,
  actor_id: 7,
  subject_table: 'test',
  subject_key: '1',
  request_id: null,
  before_data: null,
  after_data: null,
  metadata: null,
  action: 'Synthetic event <img src=x>',
  created_at: '2026-10-28T10:00:00Z',
}
const list = {
  data: { data: [row], meta: { pagination: { current_page: 1, last_page: 1, total: 1 } } },
}
beforeEach(() => vi.mocked(api.get).mockReset())
it('reads authorized events and escapes the detail instead of rendering HTML', async () => {
  vi.mocked(api.get)
    .mockResolvedValueOnce(list)
    .mockResolvedValueOnce({
      data: { data: { ...row, metadata: { reason: '<script>bad()</script>' } } },
    })
  const w = mount(AuditPage)
  await flushPromises()
  await w
    .findAll('button')
    .find((b) => b.text() === 'Inspect event #3')!
    .trigger('click')
  await flushPromises()
  expect(w.find('[aria-label="Audit event details"]').text()).toContain('<script>bad()</script>')
  expect(w.find('img').exists()).toBe(false)
  expect(w.find('script').exists()).toBe(false)
  expect(api.get).toHaveBeenCalledWith('/audit-logs/3')
  w.unmount()
})
it('clears selected detail and list records when refresh loses authorization', async () => {
  vi.mocked(api.get)
    .mockResolvedValueOnce(list)
    .mockResolvedValueOnce({ data: { data: row } })
    .mockRejectedValueOnce({ response: { status: 403 } })
  const w = mount(AuditPage)
  await flushPromises()
  await w
    .findAll('button')
    .find((b) => b.text() === 'Inspect event #3')!
    .trigger('click')
  await flushPromises()
  await w
    .findAll('button')
    .find((b) => b.text() === 'Refresh audit history')!
    .trigger('click')
  await flushPromises()
  expect(w.find('[aria-label="Audit event details"]').exists()).toBe(false)
  expect(w.text()).not.toContain(row.action)
  expect(w.text()).toContain('Access changed')
  w.unmount()
})
it('ignores detail responses after disposal', async () => {
  let resolve!: (r: unknown) => void
  vi.mocked(api.get)
    .mockResolvedValueOnce(list)
    .mockImplementationOnce(
      () =>
        new Promise((r) => {
          resolve = r
        }),
    )
  const w = mount(AuditPage)
  await flushPromises()
  await w
    .findAll('button')
    .find((b) => b.text() === 'Inspect event #3')!
    .trigger('click')
  w.unmount()
  resolve({ data: { data: row } })
  await flushPromises()
  expect(w.find('[aria-label="Audit event details"]').exists()).toBe(false)
})
