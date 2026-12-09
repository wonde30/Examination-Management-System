import { describe, it, expect } from 'vitest'
import {
  newDraft,
  fromVersion,
  questionPayload,
  validateDraft,
  type QuestionVersion,
} from './questions'
describe('Question authoring contract', () => {
  it('sends only the selected type fields for all five types', () => {
    for (const type of ['mcq', 'true_false', 'matching', 'short_answer', 'essay'] as const) {
      const d = newDraft()
      d.type = type
      const p = questionPayload(d, 9)
      expect(p.question_category_id).toBe(9)
      expect(p).not.toHaveProperty('expected_version_no')
      if (type !== 'mcq') expect(p).not.toHaveProperty('options')
      if (type !== 'matching') expect(p).not.toHaveProperty('pairs')
      if (type !== 'true_false') expect(p).not.toHaveProperty('correct_answer')
    }
  })
  it('revisions carry the base version and never retarget the category', () => {
    const d = newDraft()
    const p = questionPayload(d, 9, 4)
    expect(p.expected_version_no).toBe(4)
    expect(p).not.toHaveProperty('question_category_id')
  })
  it('preserves false boolean keys', () => {
    const d = fromVersion({
      id: 3,
      question_id: 2,
      version_no: 1,
      type: 'true_false',
      prompt: 'False statement',
      correct_answer: false,
      created_at: '',
    })
    expect(questionPayload(d, null, 1).correct_answer).toBe(false)
  })
  it('converts database matching IDs into one-based positions', () => {
    const v: QuestionVersion = {
      id: 1,
      question_id: 3,
      version_no: 2,
      type: 'matching',
      prompt: 'Match',
      created_at: '',
      left: [
        { id: 75, body: 'A' },
        { id: 80, body: 'B' },
      ],
      right: [
        { id: 210, body: 'X' },
        { id: 230, body: 'Y' },
      ],
      pairs: [
        { left_item_id: 75, right_item_id: 230 },
        { left_item_id: 80, right_item_id: 210 },
      ],
      settings: { grading_method: 'per_pair' },
    }
    const d = fromVersion(v)
    expect(questionPayload(d, null, 2).pairs).toEqual([
      { left: 1, right: 2 },
      { left: 2, right: 1 },
    ])
    expect(validateDraft(d)).toBe('')
  })
  it('rejects incomplete keys and unexpected right reuse', () => {
    const d = newDraft()
    d.prompt = 'Prompt'
    d.options.forEach((o) => (o.body = 'Option'))
    d.options.forEach((o) => (o.is_correct = false))
    expect(validateDraft(d)).toContain('correct')
    d.type = 'matching'
    d.left = [
      { body: 'A', right: 1 },
      { body: 'B', right: 1 },
    ]
    d.right = ['X', 'Y']
    expect(validateDraft(d)).toContain('reused')
    d.allow_right_reuse = true
    expect(validateDraft(d)).toBe('')
    d.left[0]!.right = 20
    expect(validateDraft(d)).toContain('Map every')
  })
})
