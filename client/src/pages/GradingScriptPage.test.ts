import { beforeEach, expect, it, vi } from 'vitest'
import { createPinia } from 'pinia'
import { mount, flushPromises } from '@vue/test-utils'
import GradingScriptPage from './GradingScriptPage.vue'
import { api } from '../lib/http'
import type { MarkedQuestion, Script } from '../lib/grading'
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  onBeforeRouteLeave: () => undefined,
}))
vi.mock('../lib/http', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  message: () => 'Request rejected.',
}))
const question = (id: number, position: number): MarkedQuestion => ({
  attempt_question_id: id,
  position,
  type: 'essay',
  prompt: `Question ${position}`,
  max_mark: '10.0000',
  save_revision: 1,
  answer: `Answer ${position}`,
  question_id: 30 + position,
  question_version_id: 40 + position,
  response_id: 50 + position,
  latest_grade: null,
  expected_grade_revision: 0,
  grading_mode: 'manual',
  capabilities: { keys: false },
})
const script: Script = {
  id: 5,
  examination_id: 2,
  examination_code: 'CSC101',
  title: 'Final assessment',
  attempt_no: 1,
  status: 'closed',
  started_at: '2026-11-02 07:00:00',
  deadline_at: '2026-11-02 09:00:00',
  submitted_at: '2026-11-02 08:55:00',
  server_now: '2026-11-03 09:00:00',
  remaining_seconds: 0,
  deadline_elapsed: true,
  question_count: 2,
  saved_response_count: 2,
  instructions: 'Answer all questions.',
  questions: [question(11, 1), question(12, 2)],
  capabilities: { automatic: true, manual: true, correct: true, view_results: true },
}
async function setup() {
  vi.mocked(api.get).mockResolvedValueOnce({ data: { data: structuredClone(script) } })
  const w = mount(GradingScriptPage, {
    props: { attemptId: 5 },
    global: { plugins: [createPinia()], stubs: { RouterLink: true } },
  })
  await flushPromises()
  const button = (label: string) => w.findAll('button').find((b) => b.text() === label)!
  await button('Fill missing objective grades').trigger('click')
  expect(w.text()).toContain('Confirm automatic grading retry')
  return { w, button }
}
beforeEach(() => {
  vi.mocked(api.get).mockReset()
  vi.mocked(api.post).mockReset()
})
it('shows the discard panel instead of reloading an open automatic-grading confirmation', async () => {
  const { w, button } = await setup()
  await button('Reload script').trigger('click')
  expect(w.text()).toContain('Discard unsaved grading work?')
  expect(api.get).toHaveBeenCalledTimes(1)
  const dialog = w.get('[role="alertdialog"]')
  await dialog
    .findAll('button')
    .find((b) => b.text() === 'Discard changes')!
    .trigger('click')
  expect(w.text()).not.toContain('Discard unsaved grading work?')
  expect(api.get).toHaveBeenCalledTimes(1)
  w.unmount()
})
it('keeps the open confirmation and the script when the discard is cancelled', async () => {
  const { w, button } = await setup()
  await button('Reload script').trigger('click')
  const dialog = w.get('[role="alertdialog"]')
  await dialog
    .findAll('button')
    .find((b) => b.text() === 'Cancel')!
    .trigger('click')
  expect(w.text()).not.toContain('Discard unsaved grading work?')
  expect(w.text()).toContain('Confirm automatic grading retry')
  expect(api.get).toHaveBeenCalledTimes(1)
  w.unmount()
})
