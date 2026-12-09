import { chromium, expect } from '@playwright/test'
const required = [
  'QA_ADMIN_EMAIL',
  'QA_ADMIN_PASSWORD',
  'QA_METADATA_EMAIL',
  'QA_METADATA_PASSWORD',
  'QA_STUDENT_EMAIL',
  'QA_STUDENT_PASSWORD',
  'QA_EXAMINATION_ID',
]
if (required.some((k) => !process.env[k]) || !/^\d+$/.test(process.env.QA_EXAMINATION_ID))
  throw new Error(
    'Set isolated QA admin, metadata-only and student credentials plus a visible QA_EXAMINATION_ID.',
  )
const browser = await chromium.launch({
  ...(process.env.QA_BROWSER_EXECUTABLE
    ? { executablePath: process.env.QA_BROWSER_EXECUTABLE }
    : {}),
  args: ['--no-sandbox'],
})
const page = await browser.newPage(),
  errors = [],
  origin = process.env.QA_CLIENT_ORIGIN || 'http://localhost:5173'
page.on('pageerror', (e) => errors.push(e.message))
async function login(prefix) {
  await page.goto(origin + '/login')
  await page.getByLabel('Email address').fill(process.env[prefix + '_EMAIL'])
  await page.getByLabel('Password', { exact: true }).fill(process.env[prefix + '_PASSWORD'])
  await page.getByRole('button', { name: 'Continue', exact: true }).click()
  await page.getByRole('heading', { name: 'Your academic activity' }).waitFor()
}
async function logout() {
  await page.getByRole('button', { name: 'Sign out', exact: true }).click()
  await page.waitForURL('**/login')
}
try {
  await login('QA_ADMIN')
  for (const path of [
    '/examinations',
    '/examinations/' + process.env.QA_EXAMINATION_ID,
    '/examination-configuration',
  ]) {
    await page.goto(origin + path)
    await page.locator('main h1').waitFor()
    await expect(
      page.locator('[role="status"]').filter({ hasText: 'Loading records' }),
    ).toHaveCount(0)
    await expect(page.locator('main [role="alert"]')).toHaveCount(0)
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(origin + '/examinations')
  await page.getByRole('heading', { name: 'Examinations', exact: true }).waitFor()
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw new Error('Mobile overflow')
  await page.setViewportSize({ width: 1440, height: 1000 })
  await logout()
  await login('QA_METADATA')
  let paperCalls = 0
  const observer = (req) => {
    if (req.url().includes('/examination-revisions/') && req.url().endsWith('/paper')) paperCalls++
  }
  page.on('request', observer)
  await page.goto(origin + '/examinations/' + process.env.QA_EXAMINATION_ID)
  await page.locator('#exam-revision').waitFor()
  await expect(page.getByRole('button', { name: 'Paper', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Settings', exact: true })).toHaveCount(0)
  if (paperCalls) throw new Error('Metadata-only actor fetched paper')
  page.off('request', observer)
  await page.goto(origin + '/examinations/create')
  await page.waitForURL('**/forbidden')
  await logout()
  await login('QA_STUDENT')
  for (const path of [
    '/examinations',
    '/examinations/create',
    '/examinations/' + process.env.QA_EXAMINATION_ID,
    '/examination-configuration',
  ]) {
    await page.goto(origin + path)
    await page.waitForURL('**/forbidden')
  }
  if (errors.length) throw new Error(errors.join('\n'))
  console.log(
    JSON.stringify({
      passed: true,
      admin_routes: 3,
      metadata_paper_requests: paperCalls,
      student_denied_routes: 4,
      uncaught_errors: errors.length,
    }),
  )
} finally {
  await browser.close()
}
