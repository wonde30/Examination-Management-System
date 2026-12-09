import { describe, it, expect } from 'vitest'
import { resources, initial, payload } from './academic'
describe('Academic form contracts', () => {
  it('covers all fourteen backend resources without conflating profile IDs', () => {
    expect(resources).toHaveLength(14)
    const r = resources.find((r) => r.key === 'students')!
    const d = initial(r, { id: 45, user_id: 45, student_number: 'WU/S/1' })
    expect(d.user_id).toBe(45)
    expect(payload(r, d, true)).toEqual({ student_number: 'WU/S/1' })
  })
  it('does not retarget historical associations on edit', () => {
    const r = resources.find((r) => r.key === 'course-enrollments')!
    const d = initial(r, { id: 1, course_offering_id: 90, student_id: 45, status: 'withdrawn' })
    expect(payload(r, d, true)).toEqual({ status: 'withdrawn' })
    expect(payload(r, d, false)).toEqual({
      course_offering_id: 90,
      student_id: 45,
      status: 'withdrawn',
    })
  })
  it('keeps explicit false and null values', () => {
    const r = resources.find((r) => r.key === 'academic-units')!
    const d = initial(r, { id: 1, is_active: false, parent_id: null })
    expect(payload(r, d, true)).toMatchObject({ is_active: false, parent_id: null })
  })
})
