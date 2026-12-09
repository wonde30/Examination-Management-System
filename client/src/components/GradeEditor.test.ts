import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import GradeEditor from './GradeEditor.vue'
import { api } from '../lib/http'
import type { MarkedQuestion } from '../lib/grading'
vi.mock('../lib/http', () => ({
  api: { post: vi.fn() },
  message: (e: unknown) => (e instanceof Error ? e.message : 'Request rejected.'),
}))
const question: MarkedQuestion = {
  attempt_question_id: 71,
  position: 1,
  type: 'essay',
  prompt: 'Private answer',
  max_mark: '10.0000',
  answer: 'Saved',
  save_revision: 1,
  question_id: 11,
  question_version_id: 42,
  response_id: 3,
  latest_grade: null,
  expected_grade_revision: 0,
  grading_mode: 'manual',
  capabilities: { keys: false },
}
const caps = { automatic: false, manual: true, correct: true, view_results: false }
beforeEach(() => vi.mocked(api.post).mockReset())
const setup = (q = question, permissions = caps) =>
  mount(GradeEditor, {
    props: { question: structuredClone(q), attemptId: 12, capabilities: permissions },
  })
async function prepare(w: ReturnType<typeof setup>, mark = '7.5000') {
  await w.get('#grade-score').setValue(mark)
  await w.get('#grade-feedback').setValue('Private feedback')
  await w.get('form').trigger('submit')
}
describe('Grade editor safety', () => {
  it('requires a second confirmation and sends strings against the displayed attempt question', async () => {
    const w = setup()
    vi.mocked(api.post).mockResolvedValueOnce({ data: {} })
    await prepare(w)
    expect(api.post).not.toHaveBeenCalled()
    await w.get('[aria-label="Confirm grade change"] button').trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/grading/attempts/12/manual', {
      attempt_question_id: 71,
      expected_grade_revision: 0,
      score: '7.5000',
      feedback: 'Private feedback',
    })
    expect(w.emitted('saved')).toHaveLength(1)
    w.unmount()
  })
  it('shows read-only grades when the exact action hint is false', () => {
    const w = setup(question, { ...caps, manual: false })
    expect(w.find('form').exists()).toBe(false)
    expect(w.text()).toContain('reading this grade only')
    w.unmount()
  })
  it('retains a stale draft and prevents a blind retry after 409', async () => {
    const w = setup()
    vi.mocked(api.post).mockRejectedValueOnce({ response: { status: 409 } })
    await prepare(w)
    await w.get('[aria-label="Confirm grade change"] button').trigger('click')
    await flushPromises()
    expect((w.get('#grade-score').element as HTMLInputElement).value).toBe('7.5000')
    expect(w.text()).toContain('original grade revision')
    await w.get('form').trigger('submit')
    expect(api.post).toHaveBeenCalledTimes(1)
    w.unmount()
  })
  it('pauses writes after an uncertain response and does not replay a grade automatically', async () => {
    const w = setup()
    vi.mocked(api.post).mockRejectedValueOnce(new Error('lost response'))
    await prepare(w)
    await w.get('[aria-label="Confirm grade change"] button').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('outcome is uncertain')
    await w.get('form').trigger('submit')
    expect(api.post).toHaveBeenCalledTimes(1)
    w.unmount()
  })
  it('clears private editor drafts on loss of authorization', async () => {
    const w = setup()
    vi.mocked(api.post).mockRejectedValueOnce({ response: { status: 403 } })
    await prepare(w)
    await w.get('[aria-label="Confirm grade change"] button').trigger('click')
    await flushPromises()
    expect(w.emitted('protectedError')).toHaveLength(1)
    expect((w.get('#grade-feedback').element as HTMLTextAreaElement).value).toBe('')
    w.unmount()
  })
  it('validates correction reason before sending an append-only write', async () => {
    const q = {
      ...question,
      expected_grade_revision: 3,
      latest_grade: {
        id: 99,
        response_id: 3,
        revision_no: 3,
        score: '5.0000',
        method: 'manual' as const,
        graded_by: 4,
        feedback: null,
        graded_at: '2026-10-27 10:00:00',
      },
    }
    const w = setup(q)
    vi.mocked(api.post).mockResolvedValueOnce({ data: {} })
    await prepare(w, '8.0000')
    expect(w.text()).toContain('requires a reason')
    expect(api.post).not.toHaveBeenCalled()
    await w.get('#grade-reason').setValue('Checked rubric')
    await w.get('form').trigger('submit')
    await w.get('[aria-label="Confirm grade change"] button').trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith(
      '/grading/attempts/12/corrections',
      expect.objectContaining({
        expected_grade_revision: 3,
        score: '8.0000',
        reason: 'Checked rubric',
      }),
    )
    w.unmount()
  })
})
