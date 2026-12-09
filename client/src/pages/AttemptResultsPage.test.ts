import { beforeEach, expect, it, vi } from 'vitest'
import { createPinia } from 'pinia'
import { mount, flushPromises } from '@vue/test-utils'
import AttemptResultsPage from './AttemptResultsPage.vue'
import { api } from '../lib/http'
import type { WorkItem } from '../lib/grading'
const { push } = vi.hoisted(() => ({ push: vi.fn() }))
vi.mock('vue-router', () => ({ useRouter: () => ({ push }), onBeforeRouteLeave: () => undefined }))
vi.mock('../lib/http', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  message: () => 'Request rejected.',
}))
const context: WorkItem = {
  id: 12,
  examination_id: 2,
  examination_code: 'CSC101',
  title: 'Final assessment',
  attempt_no: 1,
  status: 'submitted',
  started_at: '2026-11-02 07:00:00',
  deadline_at: '2026-11-02 09:00:00',
  submitted_at: '2026-11-02 08:55:00',
  server_now: '2026-11-03 09:00:00',
  remaining_seconds: 0,
  deadline_elapsed: true,
  question_count: 2,
  saved_response_count: 2,
  student: { id: 4, name: 'Ada Student', student_number: 'WU001' },
  graded_question_count: 2,
  latest_result: null,
  active_publication: null,
  publication_ambiguous: false,
  capabilities: { view_script: true, view_results: true, calculate: true },
}
async function setup() {
  vi.mocked(api.get).mockImplementation((url: string) =>
    Promise.resolve({
      data:
        url === '/results/attempts/12'
          ? { data: structuredClone(context) }
          : { data: [], meta: { pagination: { last_page: 1, total: 0 } } },
    }),
  )
  const w = mount(AttemptResultsPage, {
    props: { attemptId: 12 },
    global: { plugins: [createPinia()], stubs: { RouterLink: true } },
  })
  await flushPromises()
  const button = (label: string) => w.findAll('button').find((b) => b.text() === label)!
  await button('Calculate result version').trigger('click')
  expect(w.text()).toContain('Confirm calculation')
  return { w, button }
}
beforeEach(() => {
  vi.mocked(api.get).mockReset()
  vi.mocked(api.post).mockReset()
  push.mockReset()
})
it('confirms before discarding a pending calculation on reload', async () => {
  const { w, button } = await setup()
  await button('Reload result history').trigger('click')
  expect(w.text()).toContain('Discard unsaved workflow action?')
  expect(api.get).toHaveBeenCalledTimes(2)
  const dialog = w.get('[role="alertdialog"]')
  await dialog
    .findAll('button')
    .find((b) => b.text() === 'Discard and leave')!
    .trigger('click')
  expect(w.text()).not.toContain('Discard unsaved workflow action?')
  expect(api.get).toHaveBeenCalledTimes(2)
  expect(api.post).not.toHaveBeenCalled()
  w.unmount()
})
it('keeps the pending calculation when the discard is cancelled', async () => {
  const { w, button } = await setup()
  await button('Reload result history').trigger('click')
  const dialog = w.get('[role="alertdialog"]')
  await dialog
    .findAll('button')
    .find((b) => b.text() === 'Cancel')!
    .trigger('click')
  expect(w.text()).not.toContain('Discard unsaved workflow action?')
  expect(w.text()).toContain('Confirm calculation')
  expect(api.get).toHaveBeenCalledTimes(2)
  w.unmount()
})
