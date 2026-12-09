import { chromium, expect } from '@playwright/test'
const required = [
  'QA_STUDENT_EMAIL',
  'QA_STUDENT_PASSWORD',
  'QA_MONITOR_EMAIL',
  'QA_MONITOR_PASSWORD',
  'QA_CLOSED_ATTEMPT_ID',
  'QA_EXAMINATION_ID',
]
if (
  required.some((k) => !process.env[k]) ||
  !/^\d+$/.test(process.env.QA_CLOSED_ATTEMPT_ID) ||
  !/^\d+$/.test(process.env.QA_EXAMINATION_ID)
)
  throw new Error(
    'Set isolated QA student/monitor credentials and IDs for an owned closed attempt and a monitored examination.',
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
  await page.waitForURL((url) => !url.pathname.endsWith('/login'))
  return page
}
try {
  const student = await login('QA_STUDENT')
  await student.goto(origin + '/student/examinations')
  await student.getByRole('heading', { name: 'My examinations', exact: true }).waitFor()
  await student.goto(origin + '/student/attempts/' + process.env.QA_CLOSED_ATTEMPT_ID)
  await expect(student.getByRole('region', { name: 'Server attempt receipt' })).toBeVisible()
  await expect(student.locator('textarea')).toHaveCount(0)
  await expect(student.getByRole('timer')).toHaveCount(0)
  await student.goto(origin + '/monitoring')
  await student.waitForURL('**/forbidden')
  const monitor = await login('QA_MONITOR')
  await monitor.goto(origin + '/monitoring/examinations/' + process.env.QA_EXAMINATION_ID)
  await monitor.locator('main h1').waitFor()
  await expect(
    monitor.locator('[role="status"]').filter({ hasText: 'Loading records' }),
  ).toHaveCount(0)
  await expect(monitor.locator('main [role="alert"]')).toHaveCount(0)
  await expect(monitor.locator('textarea')).toHaveCount(0)
  await monitor.setViewportSize({ width: 390, height: 844 })
  if (await monitor.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw new Error('Monitoring mobile overflow')
  if (errors.length) throw new Error(errors.join('\n'))
  console.log(
    JSON.stringify({
      passed: true,
      closed_receipt_without_paper: true,
      student_monitoring_denied: true,
      monitoring_page_without_answers: true,
      uncaught_errors: errors.length,
    }),
  )
} finally {
  await browser.close()
}
