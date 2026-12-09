import { beforeEach, expect, it, vi } from 'vitest'
import { createPinia } from 'pinia'
import { mount, flushPromises } from '@vue/test-utils'
import ExaminationsPage from './ExaminationsPage.vue'
import { api } from '../lib/http'

vi.mock('../lib/http', () => ({ api: { get: vi.fn() }, message: () => 'Load failed' }))

const list = (status: string) => ({
  data: {
    data: [
      {
        id: 1,
        code: 'CS301-UAT-FINAL',
        course_offering_id: 2,
        latest_revision: {
          id: 9,
          revision_no: 1,
          title: 'Final assessment',
          status,
          starts_at: '2026-11-02 07:00:00',
          ends_at: '2026-11-02 09:00:00',
        },
      },
    ],
    meta: { pagination: { current_page: 1, last_page: 1, total: 1 } },
  },
})

async function setup() {
  const w = mount(ExaminationsPage, { global: { plugins: [createPinia()] } })
  await flushPromises()
  return w
}

beforeEach(() => vi.mocked(api.get).mockReset())

it('shows the release status returned by the server', async () => {
  vi.mocked(api.get).mockResolvedValue(list('in_review'))
  const w = await setup()
  expect(w.text()).toContain('in_review')
  w.unmount()
})

it('revalidates when the window regains focus so a new publication appears without a reload', async () => {
  vi.mocked(api.get).mockResolvedValueOnce(list('in_review')).mockResolvedValue(list('published'))
  const w = await setup()
  expect(w.text()).toContain('in_review')

  window.dispatchEvent(new Event('focus'))
  await flushPromises()

  expect(api.get).toHaveBeenCalledTimes(2)
  expect(w.text()).toContain('published')
  expect(w.text()).not.toContain('in_review')
  w.unmount()
})

it('repeats the last applied query when revalidating, not unsubmitted filter text', async () => {
  vi.mocked(api.get).mockResolvedValue(list('published'))
  const w = await setup()
  await w.find('#examination-search').setValue('typed but not applied')

  document.dispatchEvent(new Event('visibilitychange'))
  await flushPromises()

  expect(api.get).toHaveBeenCalledTimes(2)
  const calls = vi.mocked(api.get).mock.calls
  expect(calls[1]![1]).toEqual({ params: { page: 1, per_page: 20 } })
  w.unmount()
})

it('stops listening for focus after unmount', async () => {
  vi.mocked(api.get).mockResolvedValue(list('published'))
  const w = await setup()
  w.unmount()
  window.dispatchEvent(new Event('focus'))
  await flushPromises()
  expect(api.get).toHaveBeenCalledTimes(1)
})
