<script setup lang="ts">
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { api, transport } from '../lib/http'
import { securityRedirect } from '../lib/access'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import { AttemptSession } from '../lib/attemptSession'
import { totalMarks } from '../lib/examinations'
import { loadFlags, toggleFlag, isFlagged } from '../lib/attemptFlags'
import {
  durationText,
  answerText,
  entered,
  type Answer,
  type Receipt,
  type LiveAttempt,
  type SaveResult,
  type SubmitResult,
} from '../lib/delivery'
import StudentAnswer from '../components/StudentAnswer.vue'
import AttemptReceipt from '../components/AttemptReceipt.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
const props = defineProps<{ attemptId: number }>(),
  auth = useAuth()
const session = reactive(
  new AttemptSession({
    read: async () =>
      (await api.get<Envelope<Receipt | LiveAttempt>>(`/student/attempts/${props.attemptId}`)).data
        .data,
    save: async (body) =>
      (await api.put<Envelope<SaveResult>>(`/student/attempts/${props.attemptId}/answers`, body))
        .data.data,
    submit: async () =>
      (await api.post<Envelope<SubmitResult>>(`/student/attempts/${props.attemptId}/submit`, {}))
        .data.data,
    csrf: () => transport.get('/sanctum/csrf-cookie'),
  }),
)
const tick = ref(0),
  index = ref(0),
  confirm = ref(false),
  offline = ref(!navigator.onLine),
  initial = ref(true),
  exitPending = ref(false),
  flags = ref<number[]>(loadFlags(props.attemptId))
let resolveExit: ((ok: boolean) => void) | null = null
let clockTimer: ReturnType<typeof setInterval> | undefined,
  saveTimer: ReturnType<typeof setInterval> | undefined,
  syncTimer: ReturnType<typeof setInterval> | undefined,
  lastZero = -Infinity
const remaining = computed(() => {
    void tick.value
    return session.remaining
  }),
  editable = computed(() => {
    void tick.value
    return session.canEdit && auth.can('delivery.respond', 'self') && !offline.value
  }),
  retrySeconds = computed(() => {
    void tick.value
    return session.retrySeconds
  }),
  current = computed(() => session.rows[index.value] ?? null)
const paperTotal = computed(() =>
  session.rows.length
    ? totalMarks(session.rows.map((row) => ({ max_mark: row.question.max_mark })))
    : '',
)
function toggleReviewFlag(id: number) {
  flags.value = toggleFlag(props.attemptId, id)
}
function change(value: Answer) {
  if (current.value && editable.value)
    session.change(current.value.question.attempt_question_id, value)
}
function navigate(next: number) {
  index.value = next
  session.autoSave()
  document.getElementById('student-question-heading')?.focus()
}
async function refresh() {
  await session.sync()
  if (session.data?.status !== 'in_progress') confirm.value = false
}
function visibility() {
  if (!document.hidden) void refresh()
}
function connection() {
  offline.value = !navigator.onLine
  if (!offline.value) void refresh()
}
async function submit() {
  if (session.submitting || session.error || session.refreshing || offline.value) return
  const closed = await session.finish()
  if (closed) confirm.value = false
}
async function retrySubmit() {
  await session.finish(true)
  if (session.data?.status !== 'in_progress') confirm.value = false
}
function confirmExit() {
  exitPending.value = false
  if (resolveExit) { resolveExit(true); resolveExit = null }
}
function cancelExit() {
  exitPending.value = false
  if (resolveExit) { resolveExit(false); resolveExit = null }
}
function unload(e: BeforeUnloadEvent) {
  if (session.data?.status === 'in_progress') {
    e.preventDefault()
    e.returnValue = ''
  }
}
onBeforeRouteLeave((to) => {
  const security = securityRedirect(to, auth.user)
  if (security) return security
  if (session.saving || session.submitting) return false
  if (session.data?.status !== 'in_progress') return true
  exitPending.value = true
  return new Promise<boolean>((resolve) => { resolveExit = resolve })
})
onMounted(async () => {
  await session.load()
  if (!session.active) return
  initial.value = false
  clockTimer = setInterval(() => {
    tick.value++
    if (
      session.data?.status === 'in_progress' &&
      session.remaining <= 0 &&
      !document.hidden &&
      performance.now() - lastZero >= 15000
    ) {
      lastZero = performance.now()
      void refresh()
    }
  }, 1000)
  saveTimer = setInterval(() => {
    if (!offline.value && !document.hidden) session.autoSave()
  }, 10000)
  syncTimer = setInterval(() => {
    if (!offline.value && !document.hidden) void refresh()
  }, 30000)
  document.addEventListener('visibilitychange', visibility)
  window.addEventListener('online', connection)
  window.addEventListener('offline', connection)
  window.addEventListener('beforeunload', unload)
})
onBeforeUnmount(() => {
  for (const timer of [clockTimer, saveTimer, syncTimer]) if (timer) clearInterval(timer)
  document.removeEventListener('visibilitychange', visibility)
  window.removeEventListener('online', connection)
  window.removeEventListener('offline', connection)
  window.removeEventListener('beforeunload', unload)
  session.dispose()
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/student/examinations" class="mb-3 inline-block text-sm text-brand-700"
        >← My examinations</RouterLink
      >
      <p class="eyebrow">Own attempt #{{ attemptId }}</p>
      <h1 tabindex="-1" class="break-words">{{ session.data?.title ?? 'Examination attempt' }}</h1>
    </div>
    <RouterLink class="secondary" to="/student/attempts">Attempt history</RouterLink>
  </div>
  <ConfirmDialog
    v-if="exitPending"
    title="Leave this examination?"
    message="The timer continues while you are away. Only acknowledged saves are stored. Unsent work in this tab will be discarded if you leave."
    confirm-label="Leave examination"
    cancel-label="Stay in examination"
    danger
    @confirm="confirmExit"
    @cancel="cancelExit"
  />
  <div v-if="initial" role="status" class="panel animate-pulse motion-reduce:animate-none">
    Loading your authorized attempt…
  </div>
  <div
    v-if="offline"
    role="alert"
    class="mb-5 rounded border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
  >
    Connection is offline. Editing is paused and the server timer continues. Unacknowledged work is
    held only in this tab; reconnect and check the save state.
  </div>
  <section v-if="session.error" class="panel mb-5 border-red-200" role="alert">
    <p class="text-sm font-semibold text-red-800">{{ session.error.message }}</p>
    <p v-if="retrySeconds" class="muted mt-2">Retry available in {{ retrySeconds }} seconds.</p>
    <div class="mt-4 flex flex-wrap gap-3">
      <button
        v-if="
          ['network', 'validation', 'rate'].includes(session.error.kind) &&
          !session.submissionUncertain
        "
        class="secondary"
        :disabled="session.saving || offline || retrySeconds > 0 || remaining <= 0"
        @click="session.flush(true)"
      >
        Retry save batch</button
      ><button
        v-if="session.error.kind === 'csrf'"
        class="secondary"
        :disabled="session.saving || session.submitting || offline"
        @click="session.repairCsrf()"
      >
        Refresh verification and retry</button
      ><button
        v-if="session.error.kind === 'conflict' && !session.submissionUncertain"
        class="secondary"
        :disabled="session.refreshing || offline"
        @click="session.sync(true)"
      >
        Review current server answers</button
      ><button
        v-if="session.error.kind === 'reviewed'"
        class="primary"
        :disabled="offline || remaining <= 0"
        @click="session.continueReviewed()"
      >
        Resume saving reviewed answers</button
      ><button
        v-if="!session.rows.length || session.submissionUncertain || session.error.kind === 'read'"
        class="secondary"
        :disabled="session.refreshing || offline"
        @click="refresh"
      >
        Check server status</button
      ><button
        v-if="session.submissionUncertain && session.error.kind !== 'csrf'"
        class="secondary"
        :disabled="session.submitting || offline || retrySeconds > 0"
        @click="retrySubmit"
      >
        Retry submission</button
      ><button
        v-if="!session.data && !session.locked"
        class="secondary"
        :disabled="session.refreshing || offline"
        @click="session.load()"
      >
        Retry attempt load
      </button>
    </div>
  </section>
  <p
    v-if="session.notice"
    role="status"
    class="mb-5 rounded bg-brand-50 p-4 text-sm text-brand-700"
  >
    {{ session.notice }}
  </p>
  <template v-if="session.data"
    ><AttemptReceipt v-if="session.data.status !== 'in_progress'" :receipt="session.data" />
    <template v-else
      ><section class="panel mb-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p class="muted text-xs">Server-anchored time remaining</p>
            <p
              class="font-mono text-3xl font-bold"
              :class="remaining <= 60 ? 'text-red-700' : 'text-slate-900'"
              role="timer"
              aria-live="off"
            >
              {{ durationText(remaining) }}
            </p>
            <p class="muted mt-1 text-xs">The browser display cannot extend the server deadline.</p>
          </div>
          <div class="text-sm">
            <p>{{ session.enteredCount }} / {{ session.data.question_count }} responses entered</p>
            <p v-if="paperTotal">Total marks: {{ paperTotal }}</p>
            <p>Flagged for review: {{ flags.length }}</p>
            <p role="status">
              {{
                session.locked
                  ? 'Editing unavailable'
                  : session.saving
                    ? 'Saving…'
                    : session.pending
                      ? 'Save acknowledgement pending'
                      : session.dirtyCount
                        ? `${session.dirtyCount} unsaved changes`
                        : 'All current changes acknowledged'
              }}
            </p>
            <p class="muted text-xs">
              {{
                session.lastSavedAt
                  ? `Last acknowledged save: ${session.lastSavedAt}`
                  : 'No save acknowledged in this tab yet'
              }}
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              class="secondary"
              :disabled="
                session.saving ||
                session.submitting ||
                session.refreshing ||
                !!session.error ||
                offline ||
                remaining <= 0
              "
              @click="session.flush()"
            >
              Save now</button
            ><button
              class="secondary"
              :disabled="session.refreshing || session.saving || session.submitting || offline"
              @click="refresh"
            >
              Check status</button
            ><button
              class="primary"
              :disabled="
                session.saving ||
                session.submitting ||
                session.refreshing ||
                !!session.error ||
                offline ||
                remaining <= 0 ||
                !auth.can('delivery.respond', 'self')
              "
              @click="confirm = true"
            >
              Finish examination
            </button>
          </div>
        </div>
      </section>
      <section v-if="remaining <= 0" class="panel" role="alert">
        <h2 class="text-xl font-semibold">The displayed deadline has been reached</h2>
        <p class="muted mt-3">
          Editing is disabled while the server confirms the final state. Only previously
          acknowledged answers are guaranteed to be stored.
        </p>
        <button class="secondary mt-4" :disabled="session.refreshing || offline" @click="refresh">
          Check deadline with server
        </button>
      </section>
      <template v-else-if="!session.locked && !session.submissionUncertain"
        ><details class="panel mb-5">
          <summary class="cursor-pointer text-sm font-semibold">Examination instructions</summary>
          <p class="mt-4 whitespace-pre-wrap break-words text-sm">{{ session.instructions }}</p>
        </details>
        <div class="grid items-start gap-5 xl:grid-cols-[220px_minmax(0,1fr)]">
          <nav aria-label="Question navigation" class="panel">
            <p class="mb-3 text-sm font-semibold">Questions</p>
            <div class="flex flex-wrap gap-2">
              <button
                v-for="(row, i) in session.rows"
                :key="row.question.attempt_question_id"
                class="h-10 min-w-10 rounded border px-2 text-sm"
                :class="[
                  index === i
                    ? 'border-brand-700 bg-brand-700 text-white'
                    : entered(row.answer)
                      ? 'border-brand-700 bg-brand-50 text-brand-700'
                      : 'border-slate-200',
                  isFlagged(flags, row.question.attempt_question_id)
                    ? 'ring-2 ring-amber-400'
                    : '',
                ]"
                :aria-label="`Question ${i + 1}, ${entered(row.answer) ? 'response entered' : 'unanswered'}${row.dirty ? ', unsaved' : ''}${isFlagged(flags, row.question.attempt_question_id) ? ', flagged for review' : ''}`"
                :aria-current="index === i ? 'step' : undefined"
                @click="navigate(i)"
              >
                {{ isFlagged(flags, row.question.attempt_question_id) ? '⚑' : '' }}{{ i + 1
                }}{{ row.dirty ? '*' : '' }}
              </button>
            </div>
            <p class="muted mt-3 text-xs">
              * Unsaved change. Entered does not mean correct or complete. ⚑ Marked for your own
              review; flags stay on this device and are never sent to the server.
            </p>
          </nav>
          <section v-if="current" class="panel min-w-0">
            <p class="eyebrow">
              Question {{ current.question.position }} / {{ session.data.question_count }} ·
              {{ current.question.type.replaceAll('_', ' ') }} ·
              {{ current.question.max_mark }} marks
            </p>
            <button
              class="secondary mb-4"
              type="button"
              :aria-pressed="isFlagged(flags, current.question.attempt_question_id)"
              :class="
                isFlagged(flags, current.question.attempt_question_id)
                  ? '!border-amber-400 !bg-amber-50 !text-amber-900'
                  : ''
              "
              @click="toggleReviewFlag(current.question.attempt_question_id)"
            >
              {{
                isFlagged(flags, current.question.attempt_question_id)
                  ? 'Flagged for review — remove flag'
                  : 'Flag for review'
              }}
            </button>
            <h2
              id="student-question-heading"
              tabindex="-1"
              class="mb-6 whitespace-pre-wrap break-words text-lg font-semibold"
            >
              {{ current.question.prompt }}
            </h2>
            <StudentAnswer
              :key="current.question.attempt_question_id"
              :question="current.question"
              :model-value="current.answer"
              :disabled="!editable || !!current.remote"
              @update:model-value="change"
            />
            <div v-if="current.remote" class="mt-5 rounded border border-amber-300 p-4">
              <h3 class="font-semibold">Newer server answer needs a decision</h3>
              <div class="mt-3 grid gap-4 md:grid-cols-2">
                <div>
                  <h4 class="text-sm font-semibold">Your local draft</h4>
                  <p class="mt-2 max-h-60 overflow-auto whitespace-pre-wrap break-words text-sm">
                    {{ answerText(current.question, current.answer) }}
                  </p>
                </div>
                <div>
                  <h4 class="text-sm font-semibold">Current server answer</h4>
                  <p class="mt-2 max-h-60 overflow-auto whitespace-pre-wrap break-words text-sm">
                    {{ answerText(current.question, current.remote.answer) }}
                  </p>
                </div>
              </div>
              <div class="mt-4 flex flex-wrap gap-3">
                <button
                  class="secondary"
                  @click="session.resolve(current.question.attempt_question_id, false)"
                >
                  Use server answer</button
                ><button
                  class="secondary"
                  @click="session.resolve(current.question.attempt_question_id, true)"
                >
                  Keep my local answer
                </button>
              </div>
              <p class="muted mt-3 text-xs">
                Keeping your answer can replace the newer server answer after you resume saving. No
                answer is silently overwritten.
              </p>
            </div>
            <nav
              aria-label="Previous and next question"
              class="mt-6 flex flex-wrap justify-between gap-3"
            >
              <button class="secondary" :disabled="index === 0" @click="navigate(index - 1)">
                Previous question</button
              ><button
                class="secondary"
                :disabled="index >= session.rows.length - 1"
                @click="navigate(index + 1)"
              >
                Next question
              </button>
            </nav>
          </section>
        </div>
      </template>
      <ConfirmDialog
        v-if="confirm && !session.submissionUncertain"
        title="Submit this attempt?"
        :message="`${session.enteredCount} / ${session.data.question_count} responses are entered. Confirmation freezes editing, saves and acknowledges pending changes, then submits the last saved server state. Submission cannot be undone here.`"
        confirm-label="Confirm final submission"
        cancel-label="Continue examination"
        :busy="session.saving || session.submitting"
        :confirm-disabled="session.refreshing || !!session.error || offline || remaining <= 0"
        @confirm="submit"
        @cancel="confirm = false"
      />
    </template></template
  >
</template>
