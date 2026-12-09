export type QuestionType = 'mcq' | 'true_false' | 'matching' | 'short_answer' | 'essay'
export const questionNames: Record<QuestionType, string> = {
  mcq: 'Multiple choice',
  true_false: 'True / false',
  matching: 'Matching',
  short_answer: 'Short answer',
  essay: 'Essay',
}
export interface QuestionVersion {
  id: number
  question_id: number
  version_no: number
  type: QuestionType
  prompt: string
  explanation?: string | null
  created_at: string
  settings?: {
    allow_multiple?: boolean | number
    allow_right_reuse?: boolean | number
    grading_method?: string
  }
  options?: { id: number; body: string; is_correct?: boolean }[]
  correct_answer?: boolean
  left?: { id: number; body: string }[]
  right?: { id: number; body: string }[]
  pairs?: { left_item_id: number; right_item_id: number }[]
}
export interface Draft {
  type: QuestionType
  prompt: string
  explanation: string
  allow_multiple: boolean
  options: { body: string; is_correct: boolean }[]
  correct_answer: boolean
  left: { body: string; right: number | null }[]
  right: string[]
  allow_right_reuse: boolean
  grading_method: string
}
export function newDraft(): Draft {
  return {
    type: 'mcq',
    prompt: '',
    explanation: '',
    allow_multiple: false,
    options: [
      { body: '', is_correct: true },
      { body: '', is_correct: false },
    ],
    correct_answer: true,
    left: [
      { body: '', right: 1 },
      { body: '', right: 2 },
    ],
    right: ['', ''],
    allow_right_reuse: false,
    grading_method: 'manual',
  }
}
export function fromVersion(v: QuestionVersion): Draft {
  const d = newDraft()
  d.type = v.type
  d.prompt = v.prompt
  d.explanation = v.explanation ?? ''
  d.allow_multiple = !!v.settings?.allow_multiple
  d.allow_right_reuse = !!v.settings?.allow_right_reuse
  d.grading_method = v.settings?.grading_method ?? 'manual'
  if (v.options) d.options = v.options.map((o) => ({ body: o.body, is_correct: !!o.is_correct }))
  if (v.correct_answer !== undefined) d.correct_answer = v.correct_answer
  if (v.left && v.right) {
    const right = v.right
    d.right = right.map((r) => r.body)
    d.left = v.left.map((l) => ({
      body: l.body,
      right: (() => {
        const id = v.pairs?.find((p) => p.left_item_id === l.id)?.right_item_id
        const pos = right.findIndex((r) => r.id === id)
        return pos < 0 ? null : pos + 1
      })(),
    }))
  }
  return d
}
export function questionPayload(
  d: Draft,
  category: number | null,
  expected?: number,
): Record<string, unknown> {
  const base: Record<string, unknown> = {
    type: d.type,
    prompt: d.prompt,
    explanation: d.explanation || null,
  }
  if (expected !== undefined) base.expected_version_no = expected
  else base.question_category_id = category
  if (d.type === 'mcq')
    Object.assign(base, {
      options: d.options.map((o) => ({ ...o })),
      allow_multiple: d.allow_multiple,
    })
  if (d.type === 'true_false') base.correct_answer = d.correct_answer
  if (d.type === 'matching')
    Object.assign(base, {
      left: d.left.map((l) => l.body),
      right: [...d.right],
      pairs: d.left.map((l, i) => ({ left: i + 1, right: l.right })),
      allow_right_reuse: d.allow_right_reuse,
      grading_method: d.grading_method,
    })
  return base
}
export function validateDraft(d: Draft): string {
  if (!d.prompt.trim()) return 'Enter a question prompt.'
  if (d.type === 'mcq') {
    if (d.options.length < 2 || d.options.length > 20 || d.options.some((o) => !o.body.trim()))
      return 'Provide 2–20 non-empty options.'
    const n = d.options.filter((o) => o.is_correct).length
    if (n < 1 || (!d.allow_multiple && n !== 1))
      return 'Choose exactly one correct answer, or enable multiple correct answers.'
  }
  if (d.type === 'matching') {
    if (
      d.left.length < 2 ||
      d.right.length < 2 ||
      d.left.length > 50 ||
      d.right.length > 50 ||
      d.left.some((l) => !l.body.trim()) ||
      d.right.some((r) => !r.trim())
    )
      return 'Provide 2–50 non-empty items on each side.'
    if (d.left.some((l) => !l.right || l.right < 1 || l.right > d.right.length))
      return 'Map every left item to a valid right item.'
    if (!d.allow_right_reuse && new Set(d.left.map((l) => l.right)).size !== d.left.length)
      return 'Right items can only be reused when reuse is enabled.'
  }
  return ''
}
