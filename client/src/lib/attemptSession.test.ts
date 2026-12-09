import { beforeEach, describe, it, expect, vi } from 'vitest'
import { AttemptSession, type SessionApi } from './attemptSession'
import type { LiveAttempt, Receipt, SaveResult, AnswerInput } from './delivery'
function live(count = 1): LiveAttempt {
  return {
    id: 1,
    examination_id: 2,
    examination_code: 'QA',
    title: 'QA paper',
    attempt_no: 1,
    status: 'in_progress',
    started_at: '2026-10-27T10:00:00Z',
    deadline_at: '2026-10-27T10:10:00Z',
    submitted_at: null,
    server_now: '2026-10-27T10:00:00Z',
    remaining_seconds: 600,
    deadline_elapsed: false,
    question_count: count,
    saved_response_count: 0,
    instructions: 'Private instructions',
    questions: Array.from({ length: count }, (_, i) => ({
      attempt_question_id: i + 1,
      position: i + 1,
      type: 'essay',
      prompt: 'Private prompt',
      max_mark: '10.0000',
      save_revision: 0,
      answer: null,
    })),
  }
}
function receipt(status = 'in_progress'): Receipt {
  const { questions: _, instructions: __, ...r } = live()
  void _
  void __
  return { ...r, status, submitted_at: status === 'in_progress' ? null : '2026-10-27T10:01:00Z' }
}
function ack(body: { answers: AnswerInput[] }): SaveResult {
  return {
    accepted: true,
    attempt: receipt(),
    saved: body.answers.map((a) => ({
      attempt_question_id: a.attempt_question_id,
      save_revision: a.expected_save_revision + 1,
      saved_at: '2026-10-27T10:00:01Z',
      replayed: false,
    })),
  }
}
let api: SessionApi, tick: number
beforeEach(() => {
  tick = 0
  api = {
    read: vi.fn().mockResolvedValue(live()),
    save: vi.fn().mockImplementation(async (body) => ack(body)),
    submit: vi.fn().mockResolvedValue({ accepted: true, attempt: receipt('submitted') }),
    csrf: vi.fn().mockResolvedValue({}),
  }
})
async function session(count = 1) {
  vi.mocked(api.read).mockResolvedValue(live(count))
  const s = new AttemptSession(api, () => tick)
  await s.load()
  return s
}
describe('Serialized examination save protocol', () => {
  it('ignores an older status response arriving after an acknowledged save', async () => {
    const s = await session()
    let resolve!: (v: LiveAttempt) => void
    vi.mocked(api.read).mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    const reading = s.sync()
    s.change(1, 'acknowledged answer')
    await s.flush()
    resolve(live())
    await reading
    expect(s.rows[0]!.answer).toBe('acknowledged answer')
    expect(s.rows[0]!.revision).toBe(1)
    s.change(1, 'next answer')
    await s.flush()
    expect(vi.mocked(api.save).mock.calls[1]![0].answers[0]!.expected_save_revision).toBe(1)
  })
  it('cannot reopen a submitted receipt from a previously started status read', async () => {
    const s = await session()
    let resolve!: (v: LiveAttempt) => void
    vi.mocked(api.read).mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    const reading = s.sync()
    expect(await s.finish()).toBe(true)
    resolve(live())
    await reading
    expect(s.data?.status).toBe('submitted')
    expect(s.rows).toEqual([])
  })
  it('clears an initial read error after an explicitly retried successful load', async () => {
    const s = new AttemptSession(api, () => tick)
    vi.mocked(api.read).mockRejectedValueOnce(new Error('temporary outage'))
    await s.load()
    expect(s.error?.kind).toBe('read')
    await s.load()
    expect(s.error).toBeNull()
    s.change(1, 'recovered')
    await s.flush()
    expect(api.save).toHaveBeenCalledTimes(1)
  })
  it('keeps edits made during an older in-flight save and advances only acknowledged revisions', async () => {
    const s = await session()
    let resolve!: (r: SaveResult) => void
    const original = {
      answers: [{ attempt_question_id: 1, expected_save_revision: 0, answer: 'first' }],
    }
    vi.mocked(api.save).mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    s.change(1, 'first')
    const first = s.flush()
    s.change(1, 'newer')
    const second = s.flush()
    expect(api.save).toHaveBeenCalledTimes(1)
    resolve(ack(original))
    await Promise.all([first, second])
    expect(api.save).toHaveBeenCalledTimes(2)
    expect(vi.mocked(api.save).mock.calls[1]![0]).toEqual({
      answers: [{ attempt_question_id: 1, expected_save_revision: 1, answer: 'newer' }],
    })
    expect(s.dirtyCount).toBe(0)
  })
  it('retries an uncertain batch byte-for-byte before sending a newer local draft', async () => {
    const s = await session()
    vi.mocked(api.save).mockRejectedValueOnce(new Error('lost response'))
    s.change(1, 'first')
    await s.flush()
    const original = JSON.stringify(vi.mocked(api.save).mock.calls[0]![0])
    s.change(1, 'newer')
    s.autoSave()
    expect(api.save).toHaveBeenCalledTimes(1)
    await s.flush(true)
    expect(JSON.stringify(vi.mocked(api.save).mock.calls[1]![0])).toBe(original)
    expect(vi.mocked(api.save).mock.calls[2]![0].answers[0]).toMatchObject({
      expected_save_revision: 1,
      answer: 'newer',
    })
    expect(s.error).toBeNull()
  })
  it('splits more than fifty changed questions into serialized bounded batches', async () => {
    const s = await session(101)
    for (let i = 1; i <= 101; i++) s.change(i, 'answer ' + i)
    await s.flush()
    expect(vi.mocked(api.save).mock.calls.map((c) => c[0].answers.length)).toEqual([50, 50, 1])
    expect(s.dirtyCount).toBe(0)
  })
  it('does not acknowledge a malformed/partial acknowledgement', async () => {
    const s = await session(2)
    s.change(1, 'one')
    s.change(2, 'two')
    vi.mocked(api.save).mockImplementationOnce(async (body) => ({
      ...ack(body),
      saved: [ack(body).saved[0]!],
    }))
    await s.flush()
    expect(s.pending).not.toBeNull()
    expect(s.rows.map((r) => r.revision)).toEqual([0, 0])
    expect(s.dirtyCount).toBe(2)
  })
  it('treats accepted=false as a closed save rather than HTTP success', async () => {
    const s = await session()
    s.change(1, 'late')
    vi.mocked(api.save).mockResolvedValueOnce({
      accepted: false,
      reason: 'deadline_elapsed',
      attempt: receipt('auto_submitted'),
      saved: [],
    })
    await s.flush()
    expect(s.data?.status).toBe('auto_submitted')
    expect(s.rows).toEqual([])
    expect(s.instructions).toBe('')
    expect(s.lastSavedAt).toBeNull()
    expect(s.notice).toContain('Late edits were not stored')
  })
  it('preserves false and whitespace in actual save payloads', async () => {
    const d = live(2)
    d.questions[0]!.type = 'true_false'
    vi.mocked(api.read).mockResolvedValue(d)
    const s = new AttemptSession(api, () => tick)
    await s.load()
    s.change(1, false)
    s.change(2, '  exact\nanswer  ')
    await s.flush()
    expect(vi.mocked(api.save).mock.calls[0]![0].answers.map((a) => a.answer)).toEqual([
      false,
      '  exact\nanswer  ',
    ])
  })
  it('does not rebase and overwrite a conflicting tab without explicit choices', async () => {
    const s = await session()
    s.change(1, 'local')
    vi.mocked(api.save).mockRejectedValueOnce({ response: { status: 409 } })
    await s.flush()
    const remote = live()
    remote.questions[0]!.answer = 'server'
    remote.questions[0]!.save_revision = 3
    vi.mocked(api.read).mockResolvedValue(remote)
    await s.sync(true)
    expect(s.conflicts).toHaveLength(1)
    s.autoSave()
    expect(api.save).toHaveBeenCalledTimes(1)
    s.resolve(1, true)
    expect(api.save).toHaveBeenCalledTimes(1)
    await s.continueReviewed()
    expect(vi.mocked(api.save).mock.calls[1]![0].answers[0]).toMatchObject({
      expected_save_revision: 3,
      answer: 'local',
    })
  })
  it('can accept the newer server answer without sending an overwrite', async () => {
    const s = await session()
    s.change(1, 'local')
    const remote = live()
    remote.questions[0]!.answer = 'server'
    remote.questions[0]!.save_revision = 2
    vi.mocked(api.read).mockResolvedValue(remote)
    await s.sync(true)
    s.resolve(1, false)
    await s.continueReviewed()
    expect(api.save).not.toHaveBeenCalled()
    expect(s.rows[0]!.answer).toBe('server')
    expect(s.dirtyCount).toBe(0)
  })
  it('uses a monotonic clock and cannot save after its displayed deadline', async () => {
    const s = await session()
    const original = Date.now
    Date.now = () => 0
    tick = 10000
    expect(s.remaining).toBe(590)
    tick = 600001
    s.change(1, 'late')
    await s.flush()
    expect(api.save).not.toHaveBeenCalled()
    expect(s.canEdit).toBe(false)
    Date.now = original
  })
  it('honors Retry-After without automatic replay', async () => {
    const s = await session()
    s.change(1, 'answer')
    vi.mocked(api.save).mockRejectedValueOnce({
      response: { status: 429, headers: { 'retry-after': '30' } },
    })
    await s.flush()
    await s.flush(true)
    expect(api.save).toHaveBeenCalledTimes(1)
    tick = 30001
    await s.flush(true)
    expect(api.save).toHaveBeenCalledTimes(2)
  })
  it('flushes every acknowledged answer before submitting an empty-body request', async () => {
    const s = await session()
    const order: string[] = []
    vi.mocked(api.save).mockImplementation(async (body) => {
      order.push('save')
      return ack(body)
    })
    vi.mocked(api.submit).mockImplementation(async () => {
      order.push('submit')
      return { accepted: true, attempt: receipt('submitted') }
    })
    s.change(1, 'final answer')
    expect(await s.finish()).toBe(true)
    expect(order).toEqual(['save', 'submit'])
    expect(s.rows).toEqual([])
    expect(s.data?.status).toBe('submitted')
  })
  it('does not submit if a pending save fails', async () => {
    const s = await session()
    s.change(1, 'unsaved')
    vi.mocked(api.save).mockRejectedValueOnce(new Error('offline'))
    expect(await s.finish()).toBe(false)
    expect(api.submit).not.toHaveBeenCalled()
    expect(s.rows[0]!.answer).toBe('unsaved')
  })
  it('keeps editing paused after an uncertain submission and retries only deliberately', async () => {
    const s = await session()
    vi.mocked(api.submit).mockRejectedValueOnce(new Error('lost response'))
    await s.finish()
    expect(s.submissionUncertain).toBe(true)
    expect(s.canEdit).toBe(false)
    await s.finish(true)
    expect(api.submit).toHaveBeenCalledTimes(2)
    expect(s.data?.status).toBe('submitted')
  })
  it('clears protected data on authorization failure and ignores a late result after disposal', async () => {
    const s = await session()
    s.change(1, 'secret')
    vi.mocked(api.save).mockRejectedValueOnce({ response: { status: 403 } })
    await s.flush()
    expect(s.instructions).toBe('')
    expect(s.rows).toEqual([])
    expect(s.pending).toBeNull()
    const other = await session()
    let resolve!: (v: SaveResult) => void
    vi.mocked(api.save).mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    other.change(1, 'secret')
    const sending = other.flush()
    other.dispose()
    resolve(
      ack({ answers: [{ attempt_question_id: 1, expected_save_revision: 0, answer: 'secret' }] }),
    )
    await sending
    expect(other.data).toBeNull()
    expect(other.rows).toEqual([])
  })
  it('refreshes CSRF explicitly before replaying the original save batch', async () => {
    const s = await session()
    s.change(1, 'answer')
    vi.mocked(api.save).mockRejectedValueOnce({ response: { status: 419 } })
    await s.flush()
    await s.repairCsrf()
    expect(api.csrf).toHaveBeenCalledTimes(1)
    expect(api.save).toHaveBeenCalledTimes(2)
    expect(s.dirtyCount).toBe(0)
  })
})

it('bounds encoded request size as well as question count for long answers', async () => {
  const s = await session(3)
  for (let id = 1; id <= 3; id++) s.change(id, '\u0000'.repeat(100000))
  await s.flush()
  expect(vi.mocked(api.save).mock.calls).toHaveLength(3)
  for (const [body] of vi.mocked(api.save).mock.calls)
    expect(new TextEncoder().encode(JSON.stringify(body)).byteLength).toBeLessThanOrEqual(1000000)
})
