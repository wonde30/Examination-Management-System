import { URL } from 'node:url'
import { chromium, expect } from '@playwright/test'
const names = [
  'QA_ADMIN_EMAIL',
  'QA_ADMIN_PASSWORD',
  'QA_STUDENT_EMAIL',
  'QA_STUDENT_PASSWORD',
  'QA_CLIENT_ORIGIN',
]
if (names.some((k) => !process.env[k]))
  throw new Error(
    'Set isolated administrator/student credentials and the deployed HTTPS single-origin QA_CLIENT_ORIGIN.',
  )
const origin = new URL(process.env.QA_CLIENT_ORIGIN)
if (
  origin.protocol !== 'https:' ||
  origin.username ||
  origin.password ||
  origin.pathname !== '/' ||
  origin.search ||
  origin.hash
)
  throw new Error('Use a credential-free HTTPS origin, without a path.')
const local = ['localhost', '127.0.0.1', '[::1]'].includes(origin.hostname),
  ignore = local && process.env.QA_SELF_SIGNED_TEST_ONLY === 'localhost-only'
const browser = await chromium.launch({
    ...(process.env.QA_BROWSER_EXECUTABLE
      ? { executablePath: process.env.QA_BROWSER_EXECUTABLE }
      : {}),
    args: ['--no-sandbox'],
  }),
  checks = [],
  errors = []
async function setup(actor) {
  const context = await browser.newContext({ ignoreHTTPSErrors: ignore }),
    page = await context.newPage()
  page.on('pageerror', (e) => errors.push(e.message))
  page.setDefaultTimeout(15000)
  await page.goto(origin.origin + '/login')
  await page.getByLabel('Email address').fill(process.env['QA_' + actor + '_EMAIL'])
  await page.getByLabel('Password', { exact: true }).fill(process.env['QA_' + actor + '_PASSWORD'])
  const before = (await context.cookies()).find((c) => c.name === 'wu_examination_session')?.value
  await page.getByRole('button', { name: 'Continue', exact: true }).click()
  await page.waitForURL((u) => u.pathname !== '/login')
  await page.locator('main h1').waitFor()
  return { context, page, before }
}
try {
  const unauth = await browser.newContext({ ignoreHTTPSErrors: ignore })
  let r = await unauth.request.post(origin.origin + '/api/v1/auth/login', {
    headers: {
      Origin: origin.origin,
      Referer: origin.origin + '/',
      Accept: 'application/json',
      'X-XSRF-TOKEN': 'invalid',
    },
    data: { email: process.env.QA_ADMIN_EMAIL, password: process.env.QA_ADMIN_PASSWORD },
  })
  expect(r.status()).toBe(419)
  await unauth.close()
  checks.push('Actual HTTP login rejects an invalid CSRF token')
  const admin = await setup('ADMIN'),
    cookies = await admin.context.cookies(),
    session = cookies.find((c) => c.name === 'wu_examination_session'),
    xsrf = cookies.find((c) => c.name === 'XSRF-TOKEN')
  expect(session?.secure).toBe(true)
  expect(session?.httpOnly).toBe(true)
  expect(session?.sameSite).toBe('Lax')
  expect(xsrf?.secure).toBe(true)
  expect(xsrf?.httpOnly).toBe(false)
  if (admin.before) expect(session.value).not.toBe(admin.before)
  checks.push(
    'HTTPS login rotates the session and sets Secure HttpOnly SameSite session plus readable Secure CSRF cookie',
  )
  r = await admin.context.request.get(origin.origin + '/api/v1/auth/me', {
    headers: {
      Accept: 'application/json',
      Origin: origin.origin,
      'X-Request-ID': 'caller-controlled',
    },
  })
  expect(r.status()).toBe(200)
  expect(r.headers()['cache-control']).toContain('no-store')
  expect(r.headers()['x-request-id']).not.toBe('caller-controlled')
  expect(r.headers()['x-frame-options']).toBe('DENY')
  checks.push(
    'Authenticated API remains no-store with generated request identity and response security headers',
  )
  await admin.page.goto(origin.origin + '/audit')
  await expect(
    admin.page.getByRole('heading', { name: 'Audit history', exact: true }),
  ).toBeVisible()
  await admin.page
    .getByRole('button', { name: /^Inspect event #/ })
    .first()
    .click()
  await expect(admin.page.getByRole('region', { name: 'Audit event details' })).toBeVisible()
  await admin.page.keyboard.press('Escape')
  checks.push('Built SPA deep link and scoped audit list/detail work under the HTTPS origin')
  const html = await admin.context.request.get(origin.origin + '/audit')
  expect(html.headers()['content-security-policy']).toContain("script-src 'self'")
  expect(html.headers()['strict-transport-security']).toBeTruthy()
  expect(html.headers()['cache-control']).toContain('no-cache')
  for (const p of ['/.env', '/server/.env', '/storage/private.sql', '/assets/missing.js']) {
    const denied = await admin.context.request.get(origin.origin + p)
    expect(denied.status()).toBe(404)
  }
  checks.push(
    'SPA history fallback, document cache policy, CSP/HSTS and private/missing-asset denial behave correctly',
  )
  const student = await setup('STUDENT')
  await student.page.goto(origin.origin + '/student/results')
  await expect(
    student.page.getByRole('heading', { name: 'My published results', exact: true }),
  ).toBeVisible()
  await student.page.goto(origin.origin + '/audit')
  await student.page.waitForURL('**/forbidden')
  r = await student.context.request.get(origin.origin + '/api/v1/audit-logs', {
    headers: { Accept: 'application/json', Origin: origin.origin },
  })
  expect(r.status()).toBe(403)
  checks.push('Student navigation and direct API requests both deny staff audit access')
  r = await admin.context.request.fetch(origin.origin + '/api/v1/auth/me', {
    method: 'OPTIONS',
    headers: { Origin: 'https://unapproved.example.test', 'Access-Control-Request-Method': 'GET' },
  })
  expect(r.headers()['access-control-allow-origin']).not.toBe('*')
  expect(r.headers()['access-control-allow-origin']).not.toBe('https://unapproved.example.test')
  checks.push('Unapproved credentialed CORS origin is not allowed')
  expect(
    await admin.page.evaluate(
      () => globalThis.localStorage.length + globalThis.sessionStorage.length,
    ),
  ).toBe(0)
  const state = await admin.context.storageState()
  const token = decodeURIComponent(state.cookies.find((c) => c.name === 'XSRF-TOKEN').value)
  r = await admin.context.request.post(origin.origin + '/api/v1/auth/logout', {
    headers: {
      Accept: 'application/json',
      Origin: origin.origin,
      Referer: origin.origin + '/',
      'X-XSRF-TOKEN': token,
    },
    data: {},
  })
  expect(r.status()).toBe(200)
  r = await admin.context.request.get(origin.origin + '/api/v1/auth/me', {
    headers: { Accept: 'application/json', Origin: origin.origin },
  })
  expect(r.status()).toBe(401)
  checks.push('No browser auth persistence is used; logout invalidates authenticated access')
  if (errors.length) throw new Error(errors.join('\n'))
  console.log(
    JSON.stringify(
      {
        passed: true,
        checks,
        browser: browser.version(),
        certificate_validation: ignore
          ? 'LOCAL SELF-SIGNED QA EXCEPTION; public certificate not verified'
          : 'normal browser certificate validation',
        uncaught_errors: errors,
      },
      null,
      2,
    ),
  )
} finally {
  await browser.close()
}
