import { describe, it, expect } from 'vitest'
import {
  utcTime,
  localTime,
  settingsPayload,
  draftSettings,
  paperPayload,
  totalMarks,
  type Revision,
  type PaperItem,
} from './examinations'
describe('Examination API contracts', () => {
  it('converts explicit East Africa Time independently from workstation timezone', () => {
    expect(utcTime('2026-11-02T10:00:00')).toBe('2026-11-02T07:00:00Z')
    expect(localTime('2026-11-02 07:00:00.000000')).toBe('2026-11-02T10:00:00')
    expect(utcTime('2026-11-02T00:30')).toBe('2026-11-01T21:30:00Z')
  })
  it('rejects invalid calendar/time input', () => {
    expect(() => utcTime('2026-02-30T10:00')).toThrow()
    expect(() => utcTime('2026-10-27T25:00')).toThrow()
    expect(() => utcTime('2026-10-27')).toThrow()
  })
  it('preserves null/microsecond concurrency tokens and omits restricted instructions', () => {
    const v = { updated_at: '2026-10-27 10:00:00.123456' } as Revision
    const d = { ...draftSettings(), starts_at: '2026-11-02T10:00', ends_at: '2026-11-02T12:00' }
    expect(settingsPayload(d, v)).toMatchObject({ expected_updated_at: v.updated_at })
    expect(settingsPayload(d, v)).not.toHaveProperty('instructions')
    v.updated_at = null
    expect(settingsPayload(d, v).expected_updated_at).toBeNull()
  })
  it('pins exact question version IDs and preserves decimal marks', () => {
    const items = [
      { question_version_id: 83, max_mark: '0.1000', content: { question_id: 5 } },
      { question_version_id: 91, max_mark: '0.2000', content: { question_id: 6 } },
    ] as PaperItem[]
    expect(paperPayload(items, null)).toEqual({
      expected_updated_at: null,
      questions: [
        { question_version_id: 83, max_mark: '0.1000' },
        { question_version_id: 91, max_mark: '0.2000' },
      ],
    })
    expect(totalMarks(items)).toBe('0.3000')
  })
  it('refuses duplicate logical questions even with different version IDs', () => {
    const items = [
      { question_version_id: 83, max_mark: '5', content: { question_id: 5 } },
      { question_version_id: 84, max_mark: '5', content: { question_id: 5 } },
    ] as PaperItem[]
    expect(() => paperPayload(items, 'token')).toThrow('one version')
  })
  it('refuses invalid marks and empty papers before mutation', () => {
    expect(() => paperPayload([], null)).toThrow()
    const row = {
      question_version_id: 1,
      max_mark: '1.00001',
      content: { question_id: 1 },
    } as PaperItem
    expect(() => paperPayload([row], null)).toThrow()
    row.max_mark = '1000000.0001'
    expect(() => paperPayload([row], null)).toThrow()
    row.max_mark = '0'
    expect(() => paperPayload([row], null)).toThrow()
  })
})
