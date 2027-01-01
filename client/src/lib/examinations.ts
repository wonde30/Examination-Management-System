import type { QuestionVersion } from './questions'
export interface ExamContext {
  course_offering_id: number
  course_id: number
  section_id: number
  semester_id: number
}
export interface Revision {
  id: number
  examination_id: number
  revision_no: number
  status: string
  title: string
  instructions?: string
  examination_type_id: number
  starts_at: string
  ends_at: string
  duration_seconds: number
  attempt_limit: number
  question_order: 'fixed' | 'random'
  weight_percent: string
  grading_scale_id: number | null
  rounding_places: number
  updated_at: string | null
  total_marks: string
  allowed_ip_cidrs?: string[] | null
  is_latest: boolean
  context: ExamContext
  capabilities: Record<string, boolean>
}
export interface ExamSummary {
  id: number
  code: string
  course_offering_id: number
  latest_revision: {
    id: number
    revision_no: number
    title: string
    status: string
    starts_at: string
    ends_at: string
  } | null
}
export interface ExamDetail {
  examination: { id: number; code: string; course_offering_id: number }
  context: ExamContext
  revisions: {
    id: number
    revision_no: number
    title: string
    status: string
    updated_at: string | null
  }[]
}
export interface PaperItem {
  question_version_id: number
  max_mark: string
  content: QuestionVersion
}
export interface PaperResponse {
  id: number
  instructions: string
  updated_at: string | null
  questions: {
    paper_question: { id: number; question_version_id: number; max_mark: string }
    content: QuestionVersion
  }[]
}
export interface SettingsDraft {
  title: string
  instructions: string
  examination_type_id: number | null
  starts_at: string
  ends_at: string
  duration_seconds: number
  attempt_limit: number
  question_order: 'fixed' | 'random'
  weight_percent: string
  grading_scale_id: number | null
  rounding_places: number
  allowed_ip_cidrs: string
}
// Datetime inputs explicitly use East Africa Time (UTC+03:00), independent of the workstation timezone.
export function localTime(utc: string): string {
  const date = new Date(utc.includes('T') ? utc : utc.replace(' ', 'T') + 'Z')
  if (!Number.isFinite(date.getTime())) return ''
  return new Date(date.getTime() + 3 * 3600000).toISOString().slice(0, 19)
}
export function utcTime(local: string): string {
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/.test(local))
    throw new Error('Enter a valid East Africa Time date and time.')
  const date = new Date(local + '+03:00')
  if (
    !Number.isFinite(date.getTime()) ||
    localTime(date.toISOString()) !== (local.length === 16 ? local + ':00' : local)
  )
    throw new Error('Enter a valid calendar date and time.')
  return date.toISOString().replace('.000Z', 'Z')
}
export function showTime(utc: string): string {
  return localTime(utc).replace('T', ' ') + ' EAT'
}
/** Optional grant/assignment expiry shown as a badge; accepts ISO or raw MySQL datetime strings. */
export function expiryText(value: string | null | undefined): string {
  const local = localTime(value ?? '')
  return local ? `expires ${local.replace('T', ' ')} EAT` : ''
}
export function draftSettings(v?: Revision): SettingsDraft {
  return {
    title: v?.title ?? '',
    instructions: v?.instructions ?? '',
    examination_type_id: v?.examination_type_id ?? null,
    starts_at: v ? localTime(v.starts_at) : '',
    ends_at: v ? localTime(v.ends_at) : '',
    duration_seconds: v?.duration_seconds ?? 3600,
    attempt_limit: v?.attempt_limit ?? 1,
    question_order: v?.question_order ?? 'fixed',
    weight_percent: v?.weight_percent ?? '',
    grading_scale_id: v?.grading_scale_id ?? null,
    rounding_places: v?.rounding_places ?? 2,
    allowed_ip_cidrs: v?.allowed_ip_cidrs?.length ? v.allowed_ip_cidrs.join(', ') : '',
  }
}
export function settingsPayload(d: SettingsDraft, v?: Revision): Record<string, unknown> {
  const result: Record<string, unknown> = {
    ...d,
    starts_at: utcTime(d.starts_at),
    ends_at: utcTime(d.ends_at),
    allowed_ip_cidrs: d.allowed_ip_cidrs
      .split(',')
      .map((entry) => entry.trim())
      .filter((entry) => entry !== ''),
  }
  if (v) {
    result.expected_updated_at = v.updated_at
    if (v.instructions === undefined) delete result.instructions
  }
  return result
}
export function decimal4(value: string, zero = false): bigint {
  if (!/^\d+(\.\d{1,4})?$/.test(value))
    throw new Error('Use a positive decimal with up to four decimal places.')
  const [whole, fraction = ''] = value.split('.')
  const scaled = BigInt(whole!) * 10000n + BigInt(fraction.padEnd(4, '0'))
  if (!zero && scaled <= 0n) throw new Error('Marks must be greater than zero.')
  return scaled
}
export function totalMarks(items: { max_mark: string }[]): string {
  try {
    const total = items.reduce((n, i) => n + decimal4(i.max_mark), 0n)
    return `${total / 10000n}.${String(total % 10000n).padStart(4, '0')}`
  } catch {
    return 'Invalid marks'
  }
}
export function paperPayload(items: PaperItem[], token: string | null): Record<string, unknown> {
  if (!items.length || items.length > 300) throw new Error('Select 1–300 distinct questions.')
  if (new Set(items.map((i) => i.content.question_id)).size !== items.length)
    throw new Error('Use only one version of each logical question.')
  for (const i of items)
    if (decimal4(i.max_mark) > 1000000n * 10000n)
      throw new Error('Each mark must be at most 1,000,000.')
  return {
    expected_updated_at: token,
    questions: items.map((i) => ({
      question_version_id: i.question_version_id,
      max_mark: i.max_mark,
    })),
  }
}
