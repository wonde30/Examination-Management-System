import type { QuestionType } from './questions'
export type Answer =
  null | boolean | string | number[] | { left_item_id: number; right_item_id: number }[]
export interface Receipt {
  id: number
  examination_id: number
  examination_code: string
  title: string
  attempt_no: number
  status: string
  started_at: string
  deadline_at: string
  submitted_at: string | null
  server_now: string
  remaining_seconds: number
  deadline_elapsed: boolean
  question_count: number
  saved_response_count: number
}
export interface StudentQuestion {
  attempt_question_id: number
  position: number
  type: QuestionType
  prompt: string
  max_mark: string
  save_revision: number
  answer: Answer
  allow_multiple?: boolean
  options?: { id: number; position: number; body: string }[]
  allow_right_reuse?: boolean
  left?: { id: number; position: number; body: string }[]
  right?: { id: number; position: number; body: string }[]
}
export interface LiveAttempt extends Receipt {
  instructions: string
  questions: StudentQuestion[]
}
export interface Schedule {
  id: number
  code: string
  title: string
  status: string
  starts_at: string
  ends_at: string
  duration_seconds: number
  attempt_limit: number
  attempt_count: number
  active_attempt_id: number | null
  window_state: 'open' | 'upcoming' | 'closed'
}
export interface AnswerInput {
  attempt_question_id: number
  expected_save_revision: number
  answer: Answer
}
export interface SaveResult {
  accepted: boolean
  reason?: string
  attempt: Receipt
  saved: {
    attempt_question_id: number
    save_revision: number
    saved_at: string
    replayed: boolean
  }[]
}
export interface SubmitResult {
  accepted: boolean
  reason?: string
  already_submitted?: boolean
  attempt: Receipt
}
export function copyAnswer(value: Answer): Answer {
  return JSON.parse(JSON.stringify(value)) as Answer
}
export function canonical(q: StudentQuestion, value: Answer): Answer {
  if (q.type === 'mcq')
    return (Array.isArray(value) ? ([...value] as number[]) : []).sort((a, b) => a - b)
  if (q.type === 'matching')
    return (
      Array.isArray(value)
        ? value.map((v) => ({ ...(v as { left_item_id: number; right_item_id: number }) }))
        : []
    ).sort((a, b) => a.left_item_id - b.left_item_id)
  if (q.type === 'short_answer' || q.type === 'essay') return value === '' ? null : value
  return value
}
export function sameAnswer(a: Answer, b: Answer): boolean {
  return JSON.stringify(a) === JSON.stringify(b)
}
export function entered(answer: Answer): boolean {
  return (
    answer !== null &&
    (typeof answer === 'boolean' ||
      (typeof answer === 'string' && answer.length > 0) ||
      (Array.isArray(answer) && answer.length > 0))
  )
}
export function answerText(q: StudentQuestion, a: Answer): string {
  if (a === null || (Array.isArray(a) && !a.length)) return 'Unanswered'
  if (typeof a === 'boolean') return a ? 'True' : 'False'
  if (typeof a === 'string') return a
  if (q.type === 'mcq')
    return (a as number[])
      .map((id) => q.options?.find((o) => o.id === id)?.body ?? `Option #${id}`)
      .join('\n')
  return (a as { left_item_id: number; right_item_id: number }[])
    .map(
      (p) =>
        `${q.left?.find((l) => l.id === p.left_item_id)?.body ?? p.left_item_id} → ${q.right?.find((r) => r.id === p.right_item_id)?.body ?? p.right_item_id}`,
    )
    .join('\n')
}
export function durationText(seconds: number): string {
  const s = Math.max(0, Math.ceil(seconds))
  return `${Math.floor(s / 3600)
    .toString()
    .padStart(2, '0')}:${Math.floor((s % 3600) / 60)
    .toString()
    .padStart(2, '0')}:${(s % 60).toString().padStart(2, '0')}`
}
