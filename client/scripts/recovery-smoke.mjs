import { chromium } from '@playwright/test'
const email = process.env.QA_ADMIN_EMAIL
const password = process.env.QA_ADMIN_PASSWORD
const restore = process.env.QA_VERIFIED_RESTORE_ID
if (!email || !password || !/^[1-9][0-9]*$/.test(restore || '')) {
  throw new Error(
    'Set isolated QA_ADMIN_EMAIL, QA_ADMIN_PASSWORD and a real passed QA_VERIFIED_RESTORE_ID.',
  )
}
const origin = process.env.QA_CLIENT_ORIGIN || 'http://localhost:5173'
const browser = await chromium.launch({
  ...(process.env.QA_BROWSER_EXECUTABLE
    ? { executablePath: process.env.QA_BROWSER_EXECUTABLE }
    : {}),
  args: ['--no-sandbox'],
})
const page = await browser.newPage()
const errors = []
page.on('pageerror', (error) => errors.push(error.message))
try {
  await page.goto(origin + '/login')
  await page.getByLabel('Email address').fill(email)
  await page.getByLabel('Password', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByRole('link', { name: 'Recovery records' }).click()
  await page
    .getByRole('button', { name: 'View verification for run ' + restore, exact: true })
    .click()
  await page
    .getByText(
      'Restored schema and table rows matched the signed backup snapshot at the recorded check time.',
      { exact: true },
    )
    .waitFor()
  if (errors.length) throw new Error(errors.join('\n'))
  console.log('Real cookie login and signed recovery verification view passed.')
} finally {
  await browser.close()
}
