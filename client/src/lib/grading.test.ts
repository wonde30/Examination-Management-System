import { describe, it, expect } from 'vitest'
import {
  decimalUnits,
  scoreError,
  gradeInput,
  uncertainWrite,
  recordTime,
  type MarkedQuestion,
} from './grading'
const q: MarkedQuestion = {
  attempt_question_id: 71,
  position: 1,
  type: 'essay',
  prompt: 'Essay',
  max_mark: '10.0000',
  answer: '',
  save_revision: 0,
  question_id: 11,
  question_version_id: 42,
  response_id: null,
  latest_grade: null,
  expected_grade_revision: 0,
  grading_mode: 'manual',
  capabilities: { keys: false },
}
describe('Marking and result contracts', () => {
  it('validates exact decimal bounds without binary floating point', () => {
    expect(decimalUnits('99999999.9999')).toBe(999999999999n)
    expect(scoreError('10.0000', '10.0000')).toBe('')
    expect(scoreError('10.0001', '10.0000')).not.toBe('')
    expect(scoreError('0', '0.0000')).toBe('')
  })
  it('rejects exponent notation, signs, excess precision and malformed input', () => {
    for (const value of [
      '1e1',
      '-1',
      '+1',
      '1.00001',
      '1,000',
      'NaN',
      'Infinity',
      '',
      ' 1 ',
      '100000000',
    ])
      expect(decimalUnits(value)).toBeNull()
  })
  it('sends the exact attempt identity, revision token, decimal string and feedback', () => {
    expect(gradeInput(q, '7.5000', '  feedback  ', '')).toEqual({
      attempt_question_id: 71,
      expected_grade_revision: 0,
      score: '7.5000',
      feedback: '  feedback  ',
    })
    expect(gradeInput(q, '0', '', '').feedback).toBeNull()
  })
  it('requires a reason for append-only correction and preserves the original revision', () => {
    const marked = {
      ...q,
      latest_grade: {
        id: 9,
        response_id: 3,
        revision_no: 2,
        score: '5.0000',
        method: 'manual' as const,
        graded_by: 6,
        feedback: null,
        graded_at: '2026-10-27 10:00:00',
      },
      expected_grade_revision: 2,
    }
    expect(() => gradeInput(marked, '6', '', '  ')).toThrow()
    expect(gradeInput(marked, '6', '', 'Checked').expected_grade_revision).toBe(2)
    expect(gradeInput(marked, '6', '', 'Checked').reason).toBe('Checked')
  })
  it('distinguishes uncertain writes from known rejections and renders missing times honestly', () => {
    expect(uncertainWrite(new Error('network'))).toBe(true)
    expect(uncertainWrite({ response: { status: 503 } })).toBe(true)
    expect(uncertainWrite({ response: { status: 409 } })).toBe(false)
    expect(recordTime(null)).toBe('Not recorded')
    expect(recordTime(undefined)).toBe('Not recorded')
    expect(recordTime('2026-10-27 10:00:00')).toBe('2026-10-27 13:00:00 EAT')
  })
})
