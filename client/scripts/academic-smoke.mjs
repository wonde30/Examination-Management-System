import { chromium, expect } from '@playwright/test'
const required = ['QA_ADMIN_EMAIL', 'QA_ADMIN_PASSWORD', 'QA_STUDENT_EMAIL', 'QA_STUDENT_PASSWORD']
if (required.some((key) => !process.env[key]))
  throw new Error('Set isolated QA administrator/student credentials in the environment.')
const browser = await chromium.launch({
  ...(process.env.QA_BROWSER_EXECUTABLE
    ? { executablePath: process.env.QA_BROWSER_EXECUTABLE }
    : {}),
  args: ['--no-sandbox'],
})
const page = await browser.newPage(),
  errors = []
page.on('pageerror', (e) => errors.push(e.message))
const origin = process.env.QA_CLIENT_ORIGIN || 'http://localhost:5173'
async function login(prefix) {
  await page.goto(origin + '/login')
  await page.getByLabel('Email address').fill(process.env[prefix + '_EMAIL'])
  await page.getByLabel('Password', { exact: true }).fill(process.env[prefix + '_PASSWORD'])
  await page.getByRole('button', { name: 'Continue', exact: true }).click()
  await page.getByRole('heading', { name: 'Your academic activity' }).waitFor()
}
try {
  await login('QA_ADMIN')
  const paths = [
    '/academic',
    '/profiles',
    '/enrollments',
    '/accounts',
    '/questions',
    ...[
      'academic-units',
      'programs',
      'academic-years',
      'semesters',
      'courses',
      'program-courses',
      'sections',
      'students',
      'instructors',
      'student-program-enrollments',
      'section-memberships',
      'course-offerings',
      'course-enrollments',
      'instructor-assignments',
    ].map((r) => '/academic/' + r),
  ]
  for (const path of paths) {
    await page.goto(origin + path)
    await page.locator('main h1').waitFor()
    await expect(
      page.locator('[role="status"]').filter({ hasText: 'Loading records' }),
    ).toHaveCount(0)
    await expect(page.locator('main [role="alert"]')).toHaveCount(0)
    if (page.url().endsWith('/forbidden'))
      throw new Error('QA administrator lacks page access: ' + path)
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(origin + '/questions')
  await page.locator('main h1').waitFor()
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw new Error('Mobile overflow')
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.getByRole('button', { name: 'Sign out', exact: true }).click()
  await page.waitForURL('**/login')
  await login('QA_STUDENT')
  await page.goto(origin + '/academic/students')
  await page.getByRole('heading', { name: 'Student profiles', exact: true }).waitFor()
  await expect(
    page.getByRole('button', { name: 'Create student profile', exact: true }),
  ).toHaveCount(0)
  for (const path of ['/accounts', '/questions']) {
    await page.goto(origin + path)
    await page.waitForURL('**/forbidden')
  }
  if (errors.length) throw new Error(errors.join('\n'))
  console.log(
    JSON.stringify({
      passed: true,
      read_only_screen_routes: paths.length,
      student_denied_routes: 2,
      uncaught_errors: errors.length,
    }),
  )
} finally {
  await browser.close()
}
