import { showTime } from './examinations'
import type { Receipt, StudentQuestion } from './delivery'
export interface Grade {
  id: number
  response_id: number
  revision_no: number
  score: string
  method: 'manual' | 'automatic'
  graded_by: number | null
  feedback: string | null
  graded_at: string
}
export interface MarkedQuestion extends StudentQuestion {
  question_id: number
  question_version_id: number
  response_id: number | null
  latest_grade: Grade | null
  expected_grade_revision: number
  grading_mode: string
  capabilities: { keys: boolean }
}
export interface Script extends Receipt {
  instructions: string
  questions: MarkedQuestion[]
  capabilities: { automatic: boolean; manual: boolean; correct: boolean; view_results: boolean }
}
export interface VersionRow {
  id: number
  result_id: number
  version_no: number
  status: string
  calculated_by?: number
  calculated_at?: string
}
export interface WorkItem extends Receipt {
  student: { id: number; name: string; student_number: string } | null
  graded_question_count: number | null
  latest_result: VersionRow | null
  active_publication: { version_id: number; version_no: number } | null
  publication_ambiguous: boolean
  capabilities: { view_script: boolean; view_results: boolean; calculate: boolean }
}
export interface Totals {
  raw_score: string
  total_possible: string
  percentage: string
  percentage_unrounded: string
  weight_percent: string
  weighted_score: string
  rounding_places: number
  grade_label: string | null
}
export interface StaffResult extends Totals, VersionRow {
  attempt_id: number
  examination_code: string
  title: string
  attempt_no: number
  source_grades_current: boolean
  is_latest: boolean
  review_independent: boolean
  publication: { id: number; published_at: string; revoked_at: string | null } | null
  capabilities: Record<
    'view_script' | 'calculate' | 'submit' | 'review' | 'publish' | 'revoke',
    boolean
  >
}
export interface PublishedResult extends Totals {
  id: number
  version_no: number
  examination_code: string
  title: string
  attempt_no: number
  published_at: string
}
export interface GradeInput {
  attempt_question_id: number
  expected_grade_revision: number
  score: string
  feedback: string | null
  reason?: string
}
export function decimalUnits(value: string): bigint | null {
  if (!/^\d{1,8}(?:\.\d{1,4})?$/.test(value)) return null
  const [whole, fraction = ''] = value.split('.')
  return BigInt(whole!) * 10000n + BigInt(fraction.padEnd(4, '0'))
}
export function scoreError(score: string, maximum: string): string {
  const value = decimalUnits(score),
    max = decimalUnits(maximum)
  if (value === null)
    return 'Enter a nonnegative mark with up to four decimal places, without commas or exponent notation.'
  if (max === null || value > max) return `The mark must not exceed ${maximum}.`
  return ''
}
export function gradeInput(
  q: MarkedQuestion,
  score: string,
  feedback: string,
  reason: string,
): GradeInput {
  const error = scoreError(score, q.max_mark)
  if (error) throw new Error(error)
  if (feedback.length > 10000) throw new Error('Feedback must not exceed 10,000 characters.')
  const correction = q.latest_grade !== null
  if (correction && (!reason.trim() || reason.length > 3000))
    throw new Error('A correction requires a reason of at most 3,000 characters.')
  return {
    attempt_question_id: q.attempt_question_id,
    expected_grade_revision: q.expected_grade_revision,
    score,
    feedback: feedback || null,
    ...(correction ? { reason } : {}),
  }
}
export function responseStatus(error: unknown): number | undefined {
  return (error as { response?: { status?: number } })?.response?.status
}
export function uncertainWrite(error: unknown): boolean {
  const status = responseStatus(error)
  return status === undefined || status >= 500
}

export function recordTime(value: string | null | undefined): string {
  return value ? showTime(value) : 'Not recorded'
}
