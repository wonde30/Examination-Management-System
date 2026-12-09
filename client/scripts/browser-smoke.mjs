import { chromium } from '@playwright/test'
const required = ['QA_ADMIN_EMAIL', 'QA_ADMIN_PASSWORD', 'QA_STUDENT_EMAIL', 'QA_STUDENT_PASSWORD']
if (required.some((key) => !process.env[key]))
  throw new Error(
    'Set all QA_ADMIN/STUDENT_EMAIL/PASSWORD variables to real isolated QA accounts; no production accounts.',
  )
const browser = await chromium.launch({
  ...(process.env.QA_BROWSER_EXECUTABLE
    ? { executablePath: process.env.QA_BROWSER_EXECUTABLE }
    : {}),
  args: ['--no-sandbox'],
})
const page = await browser.newPage()
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
const origin = process.env.QA_CLIENT_ORIGIN || 'http://localhost:5173'
async function login(prefix) {
  await page.goto(origin + '/login')
  await page.getByLabel('Email address').fill(process.env[prefix + '_EMAIL'])
  await page.getByLabel('Password', { exact: true }).fill(process.env[prefix + '_PASSWORD'])
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByRole('heading', { name: 'Your academic activity' }).waitFor()
}
try {
  await login('QA_ADMIN')
  await page.getByRole('link', { name: 'Access management' }).waitFor()
  await page.getByRole('button', { name: 'Sign out' }).click()
  await page.waitForURL('**/login')
  await login('QA_STUDENT')
  if (await page.getByRole('link', { name: 'Access management' }).count())
    throw new Error('Privileged navigation exposed')
  await page.goto(origin + '/access')
  await page.waitForURL('**/forbidden')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(origin + '/')
  await page.getByRole('heading', { name: 'Your academic activity' }).waitFor()
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw new Error('Mobile overflow')
  if (errors.length) throw new Error(errors.join('\n'))
  console.log('Cookie login, restricted navigation, forbidden route and mobile smoke passed.')
} finally {
  await browser.close()
}
