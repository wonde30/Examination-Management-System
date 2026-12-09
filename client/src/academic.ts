export type Value = string | number | boolean | null
export interface RecordRow {
  id: number
  capabilities?: Record<string, boolean>
  [key: string]: unknown
}
export interface Field {
  key: string
  label: string
  type: 'text' | 'date' | 'number' | 'checkbox' | 'select' | 'lookup' | 'password'
  required?: boolean
  max?: number
  options?: string[]
  source?: string
  permission?: string
  immutable?: boolean
}
export interface Resource {
  key: string
  title: string
  singular: string
  group: 'academic' | 'profiles' | 'enrollments'
  permission: string
  description: string
  fields: Field[]
  columns: string[]
  filters: string[]
  search: boolean
  globalCreate?: boolean
  remove?: boolean
}
const text = (key: string, label: string, max = 40): Field => ({
  key,
  label,
  type: 'text',
  required: true,
  max,
})
const lookup = (
  key: string,
  label: string,
  source: string,
  permission: string,
  immutable = false,
): Field => ({ key, label, type: 'lookup', source, permission, required: true, immutable })
const active: Field = { key: 'is_active', label: 'Active', type: 'checkbox' }
const code = text('code', 'Code'),
  name = text('name', 'Name', 120)
const unit = lookup('academic_unit_id', 'Academic unit', 'academic-units', 'academic_units.view')
const program = lookup('program_id', 'Program', 'programs', 'programs.view')
const course = lookup('course_id', 'Course', 'courses', 'courses.view')
const semester = lookup('semester_id', 'Semester', 'semesters', 'academic_periods.view')
const section = lookup('section_id', 'Section', 'sections', 'sections.view')
const student = lookup('student_id', 'Student', 'students', 'students.view', true)
const offering = lookup(
  'course_offering_id',
  'Course offering',
  'course-offerings',
  'course_offerings.view',
  true,
)
const status = (options: string[]): Field => ({
  key: 'status',
  label: 'Status',
  type: 'select',
  options,
  required: true,
})
const year = (key: string, label: string): Field => ({
  key,
  label,
  type: 'number',
  required: true,
  max: 9999,
})
const period: Field[] = [
  text('code', 'Code', 30),
  { key: 'starts_on', label: 'Start date', type: 'date', required: true },
  { key: 'ends_on', label: 'End date', type: 'date', required: true },
]
export const resources: Resource[] = [
  {
    key: 'academic-units',
    title: 'Academic units',
    singular: 'academic unit',
    group: 'academic',
    permission: 'academic_units',
    description: 'Maintain colleges and their departments. Referenced units retain their history.',
    fields: [
      lookup('academic_unit_type_id', 'Unit type', 'academic-unit-types', 'academic_units.view'),
      {
        ...lookup('parent_id', 'Parent college', 'academic-units', 'academic_units.view'),
        required: false,
      },
      code,
      name,
      active,
    ],
    columns: ['code', 'name', 'parent_id', 'is_active'],
    filters: ['academic_unit_type_id', 'parent_id', 'is_active'],
    search: true,
  },
  {
    key: 'programs',
    title: 'Programs',
    singular: 'program',
    group: 'academic',
    permission: 'programs',
    description: 'Associate academic programs with the responsible unit.',
    fields: [unit, code, name, active],
    columns: ['code', 'name', 'academic_unit_id', 'is_active'],
    filters: ['academic_unit_id', 'is_active'],
    search: true,
  },
  {
    key: 'academic-years',
    title: 'Academic years',
    singular: 'academic year',
    group: 'academic',
    permission: 'academic_periods',
    description: 'Use the institution’s approved year codes and dates.',
    fields: period,
    columns: ['code', 'starts_on', 'ends_on'],
    filters: [],
    search: true,
    globalCreate: true,
    remove: true,
  },
  {
    key: 'semesters',
    title: 'Semesters',
    singular: 'semester',
    group: 'academic',
    permission: 'academic_periods',
    description: 'Semester dates must fall within the selected academic year.',
    fields: [
      lookup('academic_year_id', 'Academic year', 'academic-years', 'academic_periods.view'),
      ...period,
    ],
    columns: ['code', 'academic_year_id', 'starts_on', 'ends_on'],
    filters: ['academic_year_id'],
    search: true,
    globalCreate: true,
    remove: true,
  },
  {
    key: 'courses',
    title: 'Courses',
    singular: 'course',
    group: 'academic',
    permission: 'courses',
    description: 'Maintain the course catalog and owning academic units.',
    fields: [unit, code, name, active],
    columns: ['code', 'name', 'academic_unit_id', 'is_active'],
    filters: ['academic_unit_id', 'is_active'],
    search: true,
  },
  {
    key: 'program-courses',
    title: 'Program curriculum',
    singular: 'curriculum association',
    group: 'academic',
    permission: 'program_courses',
    description: 'Link existing courses to programs before creating course offerings.',
    fields: [
      { ...program, immutable: true },
      { ...course, immutable: true },
    ],
    columns: ['program_id', 'course_id'],
    filters: ['program_id', 'course_id'],
    search: false,
    remove: true,
  },
  {
    key: 'sections',
    title: 'Sections',
    singular: 'section',
    group: 'academic',
    permission: 'sections',
    description: 'Organize program cohorts into sections.',
    fields: [program, code, year('cohort_year', 'Cohort year'), active],
    columns: ['code', 'program_id', 'cohort_year', 'is_active'],
    filters: ['program_id', 'cohort_year', 'is_active'],
    search: true,
  },
  {
    key: 'students',
    title: 'Student profiles',
    singular: 'student profile',
    group: 'profiles',
    permission: 'students',
    description:
      'Attach a student number to an existing active account. This does not assign a role.',
    fields: [
      lookup('user_id', 'Account', 'users', 'users.view', true),
      text('student_number', 'Student number', 60),
    ],
    columns: ['student_number', 'name', 'email', 'is_active'],
    filters: ['user_id'],
    search: true,
    globalCreate: true,
  },
  {
    key: 'instructors',
    title: 'Instructor profiles',
    singular: 'instructor profile',
    group: 'profiles',
    permission: 'instructors',
    description:
      'Attach an employee number to an existing active account. Roles are assigned separately.',
    fields: [
      lookup('user_id', 'Account', 'users', 'users.view', true),
      text('employee_number', 'Employee number', 60),
    ],
    columns: ['employee_number', 'name', 'email', 'is_active'],
    filters: ['user_id'],
    search: true,
    globalCreate: true,
  },
  {
    key: 'student-program-enrollments',
    title: 'Program admissions',
    singular: 'program admission',
    group: 'enrollments',
    permission: 'program_enrollments',
    description:
      'Create admission first, then section membership and course enrollment. New admissions require global authority.',
    fields: [
      student,
      { ...program, immutable: true },
      { ...year('entry_year', 'Entry year'), immutable: true },
      status(['active', 'completed', 'withdrawn']),
    ],
    columns: ['student_id', 'program_id', 'entry_year', 'status'],
    filters: ['student_id', 'program_id', 'entry_year', 'status'],
    search: false,
    globalCreate: true,
  },
  {
    key: 'section-memberships',
    title: 'Section memberships',
    singular: 'section membership',
    group: 'enrollments',
    permission: 'section_memberships',
    description: 'Place an admitted student in a section of the same program for one semester.',
    fields: [
      lookup(
        'student_program_enrollment_id',
        'Program admission',
        'student-program-enrollments',
        'program_enrollments.view',
        true,
      ),
      section,
      { ...semester, immutable: true },
    ],
    columns: ['student_program_enrollment_id', 'section_id', 'semester_id'],
    filters: ['student_program_enrollment_id', 'section_id', 'semester_id'],
    search: false,
    remove: true,
  },
  {
    key: 'course-offerings',
    title: 'Course offerings',
    singular: 'course offering',
    group: 'academic',
    permission: 'course_offerings',
    description: 'Offer a curriculum course to a section in a semester.',
    fields: [course, section, semester, status(['active', 'closed'])],
    columns: ['course_id', 'section_id', 'semester_id', 'status'],
    filters: ['course_id', 'section_id', 'semester_id', 'status'],
    search: false,
  },
  {
    key: 'course-enrollments',
    title: 'Course enrollments',
    singular: 'course enrollment',
    group: 'enrollments',
    permission: 'course_enrollments',
    description: 'An active admission and matching semester section membership are required.',
    fields: [offering, student, status(['active', 'withdrawn', 'completed'])],
    columns: ['course_offering_id', 'student_id', 'status'],
    filters: ['course_offering_id', 'student_id', 'status'],
    search: false,
  },
  {
    key: 'instructor-assignments',
    title: 'Instructor assignments',
    singular: 'instructor assignment',
    group: 'enrollments',
    permission: 'instructor_assignments',
    description:
      'Assign an active instructor to an active offering. Remove and recreate to change an association.',
    fields: [
      offering,
      lookup('instructor_id', 'Instructor', 'instructors', 'instructors.view', true),
    ],
    columns: ['course_offering_id', 'instructor_id', 'instructor_name'],
    filters: ['course_offering_id', 'instructor_id'],
    search: false,
    remove: true,
  },
]
export const groups = {
  academic: {
    title: 'Academic administration',
    description: 'Set up the academic structure, periods, curriculum and offerings.',
  },
  profiles: {
    title: 'Accounts & profiles',
    description: 'Manage student and instructor identities and academic profiles.',
  },
  enrollments: {
    title: 'Admissions & enrollments',
    description: 'Follow the admission, section and course enrollment sequence.',
  },
}
export function label(row: RecordRow): string {
  const main = [row.code, row.name, row.student_number, row.employee_number]
    .filter(Boolean)
    .join(' · ')
  if (main) return `${main}${row.version_no ? ` · v${row.version_no}` : ''} (#${row.id})`
  const related = [
    'student_id',
    'program_id',
    'course_id',
    'section_id',
    'semester_id',
    'course_offering_id',
  ]
    .filter((k) => row[k] != null)
    .map((k) => `${k.replaceAll('_id', '').replaceAll('_', ' ')} ${row[k]}`)
    .join(' · ')
  return related ? `#${row.id} · ${related}` : `#${row.id}`
}
export function fieldLabel(resource: Resource, key: string): string {
  return (
    resource.fields.find((f) => f.key === key)?.label ??
    key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase())
  )
}
export function initial(resource: Resource, row?: RecordRow): Record<string, Value> {
  return Object.fromEntries(
    resource.fields.map((f) => [
      f.key,
      (row?.[f.key] as Value) ??
        (f.type === 'checkbox'
          ? true
          : f.type === 'lookup'
            ? null
            : f.type === 'select'
              ? (f.options?.[0] ?? '')
              : ''),
    ]),
  )
}
export function payload(
  resource: Resource,
  values: Record<string, Value>,
  edit: boolean,
): Record<string, Value> {
  return Object.fromEntries(
    resource.fields
      .filter((f) => !(edit && f.immutable))
      .map((f) => [f.key, values[f.key] ?? null]),
  )
}
