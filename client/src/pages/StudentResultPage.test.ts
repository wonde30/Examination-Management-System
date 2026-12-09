import { beforeEach, afterEach, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import StudentResultPage from './StudentResultPage.vue'
import { api } from '../lib/http'
vi.mock('../lib/http', () => ({ api: { get: vi.fn() }, message: () => 'Request failed' }))
const result = {
  id: 5,
  version_no: 1,
  examination_code: 'QA-EXAM',
  title: 'Published assessment',
  attempt_no: 1,
  raw_score: '30.1234',
  total_possible: '50.0000',
  percentage: '60.25',
  percentage_unrounded: '60.24680000000000000000',
  weight_percent: '25.0000',
  weighted_score: '15.06',
  rounding_places: 2,
  grade_label: null,
  published_at: '2026-10-27T10:00:00Z',
}
const response = (v = result) => ({ data: { data: v } })
const setup = () =>
  mount(StudentResultPage, {
    props: { resultId: 5 },
    global: { stubs: { RouterLink: { template: '<a><slot /></a>' } } },
  })
beforeEach(() => {
  vi.mocked(api.get).mockReset()
  vi.useFakeTimers()
})
afterEach(() => vi.useRealTimers())
it('reads the stable student result ID and renders exact server totals without private endpoint requests', async () => {
  vi.mocked(api.get).mockResolvedValueOnce(response())
  const w = setup()
  await flushPromises()
  expect(api.get).toHaveBeenCalledWith('/student/results/5')
  expect(w.text()).toContain('30.1234')
  expect(w.text()).toContain('No configured label')
  expect(w.find('textarea').exists()).toBe(false)
  expect(w.text()).not.toContain('PrivateMarkerFeedback')
  w.unmount()
})
it('clears a previously visible result when publication is revoked', async () => {
  vi.mocked(api.get)
    .mockResolvedValueOnce(response())
    .mockRejectedValueOnce({ response: { status: 404 } })
  const w = setup()
  await flushPromises()
  await w.get('button').trigger('click')
  await flushPromises()
  expect(w.text()).not.toContain('30.1234')
  expect(w.text()).toContain('no currently available publication')
  w.unmount()
})
it('refreshes to a new active version and ignores late responses after disposal', async () => {
  vi.mocked(api.get)
    .mockResolvedValueOnce(response())
    .mockResolvedValueOnce(response({ ...result, version_no: 2, raw_score: '35.0000' }))
  const w = setup()
  await flushPromises()
  await vi.advanceTimersByTimeAsync(30000)
  await flushPromises()
  expect(w.text()).toContain('newly published version')
  expect(w.text()).toContain('35.0000')
  let resolve!: (r: ReturnType<typeof response>) => void
  vi.mocked(api.get).mockImplementationOnce(
    () =>
      new Promise((r) => {
        resolve = r
      }),
  )
  await w.get('button').trigger('click')
  w.unmount()
  resolve(response())
  await flushPromises()
  expect(w.find('[aria-label="Calculated result totals"]').exists()).toBe(false)
})
