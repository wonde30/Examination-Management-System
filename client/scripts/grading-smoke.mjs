import { chromium, expect } from '@playwright/test'
const required = [
  'QA_GRADER_EMAIL',
  'QA_GRADER_PASSWORD',
  'QA_RESULTS_EMAIL',
  'QA_RESULTS_PASSWORD',
  'QA_STUDENT_EMAIL',
  'QA_STUDENT_PASSWORD',
  'QA_ATTEMPT_ID',
  'QA_RESULT_VERSION_ID',
  'QA_STUDENT_RESULT_ID',
]
if (
  required.some((k) => !process.env[k]) ||
  ['QA_ATTEMPT_ID', 'QA_RESULT_VERSION_ID', 'QA_STUDENT_RESULT_ID'].some(
    (k) => !/^\d+$/.test(process.env[k]),
  )
)
  throw new Error(
    'Set isolated QA grader, results-only viewer and student credentials plus a closed attempt, staff version and owned actively published stable result ID.',
  )
const browser = await chromium.launch({
  ...(process.env.QA_BROWSER_EXECUTABLE
    ? { executablePath: process.env.QA_BROWSER_EXECUTABLE }
    : {}),
  args: ['--no-sandbox'],
})
const origin = process.env.QA_CLIENT_ORIGIN || 'http://localhost:5173',
  errors = []
async function login(prefix) {
  const context = await browser.newContext(),
    page = await context.newPage()
  page.on('pageerror', (e) => errors.push(e.message))
  await page.goto(origin + '/login')
  await page.getByLabel('Email address').fill(process.env[prefix + '_EMAIL'])
  await page.getByLabel('Password', { exact: true }).fill(process.env[prefix + '_PASSWORD'])
  await page.getByRole('button', { name: 'Continue', exact: true }).click()
  await page.waitForURL((url) => url.pathname !== '/login')
  return page
}
try {
  const grader = await login('QA_GRADER')
  await grader.goto(origin + '/grading/attempts/' + process.env.QA_ATTEMPT_ID)
  await expect(grader.getByRole('region', { name: 'Saved answer script' })).toBeVisible()
  await expect(grader.getByText('Answer keys visible', { exact: true })).toHaveCount(0)
  const viewer = await login('QA_RESULTS')
  await viewer.goto(origin + '/result-versions/' + process.env.QA_RESULT_VERSION_ID)
  await expect(viewer.getByRole('region', { name: 'Calculated result totals' })).toBeVisible()
  await expect(viewer.getByRole('link', { name: 'Open answer script', exact: true })).toHaveCount(0)
  await expect(
    viewer.getByRole('button', { name: 'Publish approved result', exact: true }),
  ).toHaveCount(0)
  const student = await login('QA_STUDENT')
  await student.goto(origin + '/student/results/' + process.env.QA_STUDENT_RESULT_ID)
  await expect(student.getByRole('region', { name: 'Calculated result totals' })).toBeVisible()
  await expect(student.locator('textarea')).toHaveCount(0)
  await student.goto(origin + '/results')
  await student.waitForURL('**/forbidden')
  for (const page of [grader, viewer]) {
    await page.setViewportSize({ width: 390, height: 844 })
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
      throw new Error('Mobile grading/result overflow')
  }
  if (errors.length) throw new Error(errors.join('\n'))
  console.log(
    JSON.stringify({
      passed: true,
      script_without_automatic_key_disclosure: true,
      results_only_viewer_without_script_or_publish: true,
      student_publication_without_editor: true,
      student_staff_route_denied: true,
      uncaught_errors: errors.length,
    }),
  )
} finally {
  await browser.close()
}
