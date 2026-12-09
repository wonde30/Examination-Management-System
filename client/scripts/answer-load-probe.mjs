import { URL } from 'node:url'
import fs from 'node:fs'
import { request } from '@playwright/test'
if (
  process.env.QA_WRITE_PROBE_CONFIRM !== 'isolated-synthetic-data' ||
  !process.env.QA_LOAD_FIXTURE_JSON
)
  throw new Error(
    'Set QA_WRITE_PROBE_CONFIRM=isolated-synthetic-data and a private QA_LOAD_FIXTURE_JSON. This probe WRITES synthetic answers; never use operational accounts.',
  )
const fixture = JSON.parse(fs.readFileSync(process.env.QA_LOAD_FIXTURE_JSON, 'utf8')),
  origin = new URL(fixture.origin),
  iterations = Number(process.env.QA_PROBE_ITERATIONS || 5)
if (
  !['http:', 'https:'].includes(origin.protocol) ||
  origin.username ||
  origin.password ||
  origin.pathname !== '/' ||
  origin.search ||
  origin.hash ||
  !Number.isInteger(iterations) ||
  iterations < 1 ||
  iterations > 10 ||
  !Array.isArray(fixture.accounts) ||
  fixture.accounts.length < 1 ||
  fixture.accounts.length > 25
)
  throw new Error('Invalid bounded QA fixture or iteration count.')
const samples = [],
  errors = [],
  start = performance.now()
async function client(account, index) {
  let context
  try {
    if (
      !account.email?.endsWith('@example.test') ||
      !account.password ||
      !Number.isInteger(account.attempt_id) ||
      !Number.isInteger(account.question_id)
    )
      throw new Error('Synthetic fixture required')
    context = await request.newContext({
      baseURL: origin.origin,
      extraHTTPHeaders: {
        Accept: 'application/json',
        Origin: origin.origin,
        Referer: origin.origin + '/',
      },
      timeout: 30000,
    })
    let r = await context.get('/sanctum/csrf-cookie')
    if (!r.ok()) throw new Error('CSRF initialization rejected')
    const headers = async () => ({
      'X-XSRF-TOKEN': decodeURIComponent(
        (await context.storageState()).cookies.find((c) => c.name === 'XSRF-TOKEN')?.value || '',
      ),
    })
    r = await context.post('/api/v1/auth/login', {
      data: { email: account.email, password: account.password },
      headers: await headers(),
    })
    if (!r.ok()) throw new Error('Login rejected')
    r = await context.get('/api/v1/student/attempts/' + account.attempt_id)
    if (!r.ok()) throw new Error('Attempt unavailable')
    const attempt = (await r.json()).data,
      q = attempt.questions?.find((q) => q.attempt_question_id === account.question_id)
    if (
      attempt.status !== 'in_progress' ||
      q?.type !== 'essay' ||
      q.save_revision !== 0 ||
      (q.answer !== null && q.answer !== '')
    )
      throw new Error(
        'Probe requires a new owned unanswered essay; never rebase or overwrite another draft',
      )
    for (let n = 1; n <= iterations; n++) {
      const t = performance.now()
      r = await context.put(`/api/v1/student/attempts/${account.attempt_id}/answers`, {
        headers: await headers(),
        data: {
          answers: [
            {
              attempt_question_id: account.question_id,
              expected_save_revision: n - 1,
              answer: `QA probe ${n}`,
            },
          ],
        },
      })
      const elapsed = performance.now() - t
      if (!r.ok()) throw new Error('Save HTTP ' + r.status())
      const d = (await r.json()).data
      if (!d.accepted || d.saved?.[0]?.save_revision !== n)
        throw new Error('Save acknowledgement mismatch')
      samples.push(elapsed)
    }
  } catch (e) {
    errors.push({ client: index + 1, error: e.message })
  } finally {
    await context?.dispose()
  }
}
await Promise.all(fixture.accounts.map(client))
samples.sort((a, b) => a - b)
const percentile = (p) =>
  samples.length ? Number(samples[Math.max(0, Math.ceil(samples.length * p) - 1)].toFixed(2)) : null
console.log(
  JSON.stringify(
    {
      passed: errors.length === 0 && samples.length === fixture.accounts.length * iterations,
      kind: 'bounded synthetic write-correctness and latency probe; not a capacity certification',
      clients: fixture.accounts.length,
      iterations,
      acknowledged_saves: samples.length,
      p50_ms: percentile(0.5),
      p95_ms: percentile(0.95),
      p99_ms: percentile(0.99),
      max_ms: percentile(1),
      elapsed_ms: Number((performance.now() - start).toFixed(2)),
      approved_latency_target: null,
      errors,
    },
    null,
    2,
  ),
)
if (errors.length) process.exitCode = 1
