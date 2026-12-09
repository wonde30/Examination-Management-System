import {
  canonical,
  copyAnswer,
  sameAnswer,
  entered,
  type Answer,
  type StudentQuestion,
  type Receipt,
  type LiveAttempt,
  type SaveResult,
  type SubmitResult,
  type AnswerInput,
} from './delivery'
export interface SessionApi {
  read: () => Promise<Receipt | LiveAttempt>
  save: (body: { answers: AnswerInput[] }) => Promise<SaveResult>
  submit: () => Promise<SubmitResult>
  csrf: () => Promise<unknown>
}
interface Draft {
  question: StudentQuestion
  answer: Answer
  acknowledged: Answer
  revision: number
  generation: number
  dirty: boolean
  remote: StudentQuestion | null
  lastSavedAt: string | null
}
interface Batch {
  body: { answers: AnswerInput[] }
  generations: Record<number, number>
}
export interface SessionIssue {
  kind:
    | 'network'
    | 'conflict'
    | 'validation'
    | 'rate'
    | 'csrf'
    | 'authorization'
    | 'reviewed'
    | 'submission'
    | 'read'
  message: string
}
export class AttemptSession {
  data: Receipt | null = null
  instructions = ''
  rows: Draft[] = []
  error: SessionIssue | null = null
  pending: Batch | null = null
  saving = false
  refreshing = false
  submitting = false
  paused = false
  submissionUncertain = false
  locked = false
  active = true
  lastSavedAt: string | null = null
  notice = ''
  private deadlineTick = 0
  retryAt = 0
  private flight: Promise<void> | null = null
  private lastAuto = -Infinity
  private writeGeneration = 0
  constructor(
    private api: SessionApi,
    private clock: () => number = () => performance.now(),
  ) {}
  get remaining() {
    return Math.max(0, (this.deadlineTick - this.clock()) / 1000)
  }
  get dirtyCount() {
    return this.rows.filter((r) => r.dirty).length
  }
  get conflicts() {
    return this.rows.filter((r) => r.remote !== null)
  }
  get enteredCount() {
    return this.rows.filter((r) => entered(r.answer)).length
  }
  get canEdit() {
    return (
      this.active &&
      !this.locked &&
      !this.paused &&
      !this.submissionUncertain &&
      this.data?.status === 'in_progress' &&
      this.remaining > 0
    )
  }
  get retrySeconds() {
    return Math.max(0, Math.ceil((this.retryAt - this.clock()) / 1000))
  }
  get hasPending() {
    return this.dirtyCount > 0 || this.pending !== null || this.submissionUncertain
  }
  private receipt(r: Receipt, started: number) {
    const {
      id,
      examination_id,
      examination_code,
      title,
      attempt_no,
      status,
      started_at,
      deadline_at,
      submitted_at,
      server_now,
      remaining_seconds,
      deadline_elapsed,
      question_count,
      saved_response_count,
    } = r
    this.data = {
      id,
      examination_id,
      examination_code,
      title,
      attempt_no,
      status,
      started_at,
      deadline_at,
      submitted_at,
      server_now,
      remaining_seconds,
      deadline_elapsed,
      question_count,
      saved_response_count,
    }
    const available = Date.parse(deadline_at) - Date.parse(server_now)
    this.deadlineTick = this.clock() + Math.max(0, available - (this.clock() - started))
    if (status !== 'in_progress') {
      const unsaved = this.dirtyCount > 0 || this.pending !== null
      this.rows = []
      this.instructions = ''
      this.pending = null
      this.locked = true
      this.submissionUncertain = false
      this.error = null
      this.notice = unsaved
        ? 'The attempt is closed. Unacknowledged local edits were not confirmed as saved.'
        : 'The server has confirmed the closed attempt.'
    }
  }
  private hydrate(q: StudentQuestion): Draft {
    const a = canonical(q, q.answer)
    return {
      question: q,
      answer: copyAnswer(a),
      acknowledged: copyAnswer(a),
      revision: q.save_revision,
      generation: 0,
      dirty: false,
      remote: null,
      lastSavedAt: null,
    }
  }
  async load() {
    if (!this.active || this.refreshing || this.data) return
    const started = this.clock()
    this.refreshing = true
    try {
      const d = await this.api.read()
      if (!this.active) return
      this.error = null
      this.receipt(d, started)
      if (d.status === 'in_progress' && 'questions' in d) {
        this.instructions = d.instructions
        this.rows = d.questions.map((q) => this.hydrate(q))
        this.locked = false
      }
    } catch (e) {
      this.failure(e, false, true)
    } finally {
      this.refreshing = false
    }
  }
  change(id: number, value: Answer) {
    if (!this.canEdit) return
    const row = this.rows.find((r) => r.question.attempt_question_id === id)
    if (!row || row.remote) return
    row.answer = canonical(row.question, copyAnswer(value))
    row.generation++
    row.dirty = !sameAnswer(row.answer, row.acknowledged)
  }
  private failure(e: unknown, submission: boolean, reading = false) {
    if (!this.active) return
    const response = (
      e as {
        response?: {
          status?: number
          headers?: Record<string, string>
          data?: { message?: string; errors?: Record<string, string[]> }
        }
      }
    )?.response
    const status = response?.status
    if (status === 401 || status === 403) {
      this.rows = []
      this.instructions = ''
      this.pending = null
      this.locked = true
      this.error = {
        kind: 'authorization',
        message:
          'Your session or examination access is no longer authorized. Protected question data has been cleared.',
      }
      return
    }
    if (status === 419) {
      this.error = {
        kind: 'csrf',
        message:
          'Session verification expired. Refresh verification explicitly before retrying the original request.',
      }
      return
    }
    if (status === 429) {
      const raw = response?.headers?.['retry-after']
      const seconds = raw && /^\d+$/.test(raw) ? Number(raw) : 60
      this.retryAt = this.clock() + Math.min(3600, Math.max(1, seconds)) * 1000
      this.error = {
        kind: 'rate',
        message:
          'The server rate limit was reached. Wait for the retry interval, then retry explicitly.',
      }
      return
    }
    if (reading) {
      if (!this.pending && !this.submissionUncertain)
        this.error = {
          kind: 'read',
          message:
            status === 404
              ? 'This attempt was not found in your authorized context.'
              : 'The server status could not be refreshed. Local edits have not been discarded.',
        }
      return
    }
    if (status === 409) {
      this.error = {
        kind: 'conflict',
        message:
          'The server state changed. Read the current server state and resolve any newer answers before continuing.',
      }
      return
    }
    if (status === 422) {
      this.pending = null
      this.error = {
        kind: 'validation',
        message:
          Object.values(response?.data?.errors ?? {})
            .flat()
            .join(' ') ||
          response?.data?.message ||
          'The server rejected an answer. Correct it and save deliberately.',
      }
      return
    }
    this.error = {
      kind: submission ? 'submission' : 'network',
      message: submission
        ? 'Submission has not been confirmed. Check server status or retry submission; editing remains paused.'
        : 'Save acknowledgement is uncertain. Retry the exact pending batch before sending newer edits.',
    }
  }
  private async send(): Promise<void> {
    if (!this.pending) return
    const batch = this.pending,
      started = this.clock()
    this.saving = true
    this.writeGeneration++
    try {
      const result = await this.api.save(batch.body)
      if (!this.active) return
      if (!result.accepted) {
        if (result.attempt.status === 'in_progress') throw new Error('Invalid closed-save receipt')
        this.receipt(result.attempt, started)
        this.notice =
          'The server rejected this save because the attempt closed. Late edits were not stored.'
        return
      }
      const acknowledgments = new Map(result.saved.map((a) => [a.attempt_question_id, a]))
      if (
        acknowledgments.size !== batch.body.answers.length ||
        batch.body.answers.some((a) => {
          const ack = acknowledgments.get(a.attempt_question_id)
          return (
            !ack ||
            !Number.isInteger(ack.save_revision) ||
            ack.save_revision < a.expected_save_revision ||
            ack.save_revision > a.expected_save_revision + 1
          )
        })
      )
        throw new Error('Incomplete save acknowledgement')
      for (const input of batch.body.answers) {
        const ack = acknowledgments.get(input.attempt_question_id)!
        const row = this.rows.find(
          (r) => r.question.attempt_question_id === input.attempt_question_id,
        )
        if (!row) continue
        row.revision = ack.save_revision
        row.acknowledged = copyAnswer(input.answer)
        row.lastSavedAt = ack.saved_at
        this.lastSavedAt = ack.saved_at
        row.dirty =
          row.generation !== batch.generations[input.attempt_question_id] ||
          !sameAnswer(row.answer, input.answer)
      }
      this.pending = null
      this.error = null
      this.receipt(result.attempt, started)
    } catch (e) {
      this.failure(e, false)
    } finally {
      this.saving = false
    }
  }
  async flush(retry = false): Promise<void> {
    if (this.flight) {
      await this.flight
      if (!this.active) return
      return this.flush(retry)
    }
    if (
      !this.active ||
      this.locked ||
      this.data?.status !== 'in_progress' ||
      this.remaining <= 0 ||
      this.submissionUncertain
    )
      return
    if (this.retrySeconds > 0 || (this.error && !retry)) return
    if (retry) {
      if (
        this.error?.kind === 'conflict' ||
        this.error?.kind === 'reviewed' ||
        this.error?.kind === 'authorization'
      )
        return
      this.error = null
    }
    this.flight = (async () => {
      do {
        if (!this.pending) {
          const dirty: Draft[] = []
          for (const row of this.rows.filter((r) => r.dirty && !r.remote).slice(0, 50)) {
            const answers = [...dirty, row].map((r) => ({
              attempt_question_id: r.question.attempt_question_id,
              expected_save_revision: r.revision,
              answer: r.answer,
            }))
            const bytes = new TextEncoder().encode(JSON.stringify({ answers })).byteLength
            if (bytes > 1_000_000) {
              if (!dirty.length)
                this.error = {
                  kind: 'validation',
                  message: 'One answer exceeds the safe request size. Shorten it before saving.',
                }
              break
            }
            dirty.push(row)
          }
          if (!dirty.length) break
          this.pending = {
            body: {
              answers: dirty.map((r) => ({
                attempt_question_id: r.question.attempt_question_id,
                expected_save_revision: r.revision,
                answer: copyAnswer(r.answer),
              })),
            },
            generations: Object.fromEntries(
              dirty.map((r) => [r.question.attempt_question_id, r.generation]),
            ),
          }
        }
        await this.send()
      } while (
        this.active &&
        !this.error &&
        !this.locked &&
        this.remaining > 0 &&
        this.dirtyCount > 0
      )
    })()
    try {
      await this.flight
    } finally {
      this.flight = null
    }
  }
  autoSave() {
    if (
      this.clock() - this.lastAuto < 10000 ||
      this.error ||
      this.saving ||
      this.submitting ||
      this.paused
    )
      return
    this.lastAuto = this.clock()
    void this.flush()
  }
  async sync(review = false) {
    if (!this.active || this.refreshing || this.saving || this.submitting) return
    const started = this.clock()
    const writes = this.writeGeneration
    this.refreshing = true
    try {
      const d = await this.api.read()
      if (!this.active) return
      // A status read may have captured the server before a newer write.
      // It must never replace an acknowledged save or a submission receipt.
      if (writes !== this.writeGeneration) return
      this.receipt(d, started)
      if (this.error?.kind === 'read') this.error = null
      if (d.status !== 'in_progress' || !('questions' in d)) return
      if (!review) {
        if (!this.hasPending) {
          this.rows = d.questions.map((q) => this.hydrate(q))
          this.instructions = d.instructions
        }
        return
      }
      this.pending = null
      for (const row of this.rows) {
        const remote = d.questions.find(
          (q) => q.attempt_question_id === row.question.attempt_question_id,
        )
        if (!remote) throw new Error('Attempt snapshot no longer matches')
        const answer = canonical(remote, remote.answer)
        if (!row.dirty || sameAnswer(row.answer, answer)) {
          row.answer = copyAnswer(answer)
          row.acknowledged = copyAnswer(answer)
          row.revision = remote.save_revision
          row.dirty = false
          row.remote = null
        } else if (remote.save_revision !== row.revision) {
          row.remote = { ...remote, answer }
        }
      }
      this.error = {
        kind: this.conflicts.length ? 'conflict' : 'reviewed',
        message: this.conflicts.length
          ? 'Choose the server answer or your local answer for every conflict. No overwrite is sent until you resume saving.'
          : 'Server state reviewed. Resume saving only after checking your retained local answers.',
      }
    } catch (e) {
      this.failure(e, false, true)
    } finally {
      this.refreshing = false
    }
  }
  resolve(id: number, keepLocal: boolean) {
    const row = this.rows.find((r) => r.question.attempt_question_id === id)
    if (!row?.remote) return
    const remote = row.remote
    const answer = canonical(remote, remote.answer)
    row.revision = remote.save_revision
    row.acknowledged = copyAnswer(answer)
    if (!keepLocal) row.answer = copyAnswer(answer)
    row.generation++
    row.dirty = !sameAnswer(row.answer, answer)
    row.remote = null
    if (!this.conflicts.length)
      this.error = {
        kind: 'reviewed',
        message: 'Conflicts reviewed. Resume saving deliberately to apply the selected answers.',
      }
  }
  async continueReviewed() {
    if (this.conflicts.length || this.error?.kind !== 'reviewed') return
    this.error = null
    await this.flush()
  }
  async repairCsrf() {
    if (this.error?.kind !== 'csrf') return
    try {
      await this.api.csrf()
      if (this.submissionUncertain) {
        this.error = null
        await this.finish(true)
      } else await this.flush(true)
    } catch (e) {
      this.failure(e, false)
    }
  }
  async finish(retry = false): Promise<boolean> {
    if (
      !this.active ||
      this.submitting ||
      this.locked ||
      this.retrySeconds > 0 ||
      (this.error && !retry)
    )
      return false
    this.paused = true
    if (!this.submissionUncertain) {
      await this.flush()
      if (
        this.error ||
        this.hasPending ||
        this.data?.status !== 'in_progress' ||
        this.remaining <= 0
      ) {
        this.paused = false
        return false
      }
    }
    this.submitting = true
    this.writeGeneration++
    const started = this.clock()
    try {
      const result = await this.api.submit()
      if (!this.active) return false
      this.receipt(result.attempt, started)
      this.submissionUncertain = false
      return result.attempt.status !== 'in_progress'
    } catch (e) {
      this.submissionUncertain = true
      this.failure(e, true)
      return false
    } finally {
      this.submitting = false
      if (!this.submissionUncertain) this.paused = false
    }
  }
  dispose() {
    this.active = false
    this.rows = []
    this.instructions = ''
    this.pending = null
    this.data = null
    this.error = null
  }
}
