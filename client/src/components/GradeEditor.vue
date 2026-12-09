<script setup lang="ts">
import { ref, computed, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import {
  gradeInput,
  responseStatus,
  uncertainWrite,
  type MarkedQuestion,
  type GradeInput,
  type Script,
} from '../lib/grading'
import { recordTime as showTime } from '../lib/grading'
const props = defineProps<{
  question: MarkedQuestion
  attemptId: number
  capabilities: Script['capabilities']
}>()
const emit = defineEmits<{
  dirty: [value: boolean]
  busy: [value: boolean]
  saved: []
  protectedError: []
}>()
const score = ref(props.question.latest_grade?.score ?? ''),
  feedback = ref(props.question.latest_grade?.feedback ?? ''),
  reason = ref(''),
  pending = ref<GradeInput | null>(null),
  busy = ref(false),
  error = ref(''),
  blocked = ref(false)
let active = true
const correction = computed(() => props.question.latest_grade !== null)
const allowed = computed(() =>
  correction.value
    ? props.capabilities.correct
    : props.question.grading_mode === 'manual' && props.capabilities.manual,
)
function changed() {
  emit('dirty', true)
  pending.value = null
  error.value = ''
}
function prepare() {
  if (!allowed.value || busy.value || blocked.value) return
  error.value = ''
  try {
    pending.value = gradeInput(props.question, score.value, feedback.value, reason.value)
    emit('dirty', true)
  } catch (e) {
    error.value = message(e)
  }
}
async function confirm() {
  if (!pending.value || busy.value || blocked.value || !allowed.value) return
  const body = { ...pending.value }
  busy.value = true
  emit('busy', true)
  error.value = ''
  try {
    await api.post(
      `/grading/attempts/${props.attemptId}/${correction.value ? 'corrections' : 'manual'}`,
      body,
    )
    if (!active) return
    pending.value = null
    emit('dirty', false)
    emit('saved')
  } catch (e) {
    if (!active) return
    const status = responseStatus(e)
    if (status === 401 || status === 403 || status === 404) {
      score.value = ''
      feedback.value = ''
      reason.value = ''
      pending.value = null
      emit('dirty', false)
      emit('protectedError')
      return
    }
    blocked.value = status === 409 || uncertainWrite(e)
    error.value =
      message(e) +
      (status === 409
        ? ' Your draft and original grade revision are retained. Reload the script deliberately before preparing a new change.'
        : uncertainWrite(e)
          ? ' The outcome is uncertain. Reload the script and inspect grade history before attempting another write.'
          : '')
    pending.value = null
  } finally {
    if (active) {
      busy.value = false
      emit('busy', false)
    }
  }
}
onBeforeUnmount(() => {
  active = false
  score.value = ''
  feedback.value = ''
  reason.value = ''
  pending.value = null
})
</script>
<template>
  <section aria-label="Question marking" class="panel">
    <h2 class="text-lg font-semibold">
      {{ correction ? 'Current grade and correction' : 'Initial manual marking' }}
    </h2>
    <div v-if="question.latest_grade" class="mt-4 rounded-lg bg-slate-50 p-4">
      <p class="font-semibold">
        {{ question.latest_grade.score }} / {{ question.max_mark }} · Revision
        {{ question.latest_grade.revision_no }}
      </p>
      <p class="muted text-xs">
        {{ question.latest_grade.method }} · {{ showTime(question.latest_grade.graded_at) }}
      </p>
      <p v-if="question.latest_grade.feedback" class="mt-3 whitespace-pre-wrap break-words text-sm">
        {{ question.latest_grade.feedback }}
      </p>
    </div>
    <p v-else class="muted mt-3">No grade has been recorded.</p>
    <form v-if="allowed" class="mt-5 space-y-4" @submit.prevent="prepare">
      <p class="muted text-xs">
        {{
          correction
            ? 'A correction appends a new revision. It does not edit earlier marks or automatically change a published result.'
            : 'Record the mark against the exact paper maximum. No AI grading is used.'
        }}
      </p>
      <fieldset :disabled="busy || blocked || !!pending" class="space-y-4">
        <div>
          <label for="grade-score">Mark (maximum {{ question.max_mark }})</label
          ><input
            id="grade-score"
            v-model="score"
            inputmode="decimal"
            autocomplete="off"
            required
            maxlength="13"
            @input="changed"
          />
        </div>
        <div>
          <label for="grade-feedback">Marking feedback</label
          ><textarea
            id="grade-feedback"
            v-model="feedback"
            rows="4"
            maxlength="10000"
            @input="changed"
          />
        </div>
        <div v-if="correction">
          <label for="grade-reason">Correction reason</label
          ><textarea
            id="grade-reason"
            v-model="reason"
            rows="3"
            maxlength="3000"
            required
            @input="changed"
          />
          <p class="muted text-xs">
            Required audit reason. Do not include answer keys or private answer content.
          </p>
        </div>
      </fieldset>
      <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
      <button v-if="!pending" class="primary" :disabled="busy || blocked">
        {{ correction ? 'Prepare correction' : 'Prepare grade' }}
      </button>
    </form>
    <p v-else class="muted mt-4">
      {{
        question.grading_mode !== 'manual' && !question.latest_grade
          ? 'This question needs the separately authorized automatic grading action.'
          : 'Your current scope permits reading this grade only.'
      }}
    </p>
    <section
      v-if="pending"
      aria-label="Confirm grade change"
      class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4"
    >
      <h3 class="font-semibold">
        Confirm {{ correction ? 'append-only correction' : 'initial grade' }}
      </h3>
      <p class="mt-2 text-sm">
        Question {{ question.position }} · {{ pending.score }} / {{ question.max_mark }} · Expected
        revision {{ pending.expected_grade_revision }}
      </p>
      <div class="mt-4 flex flex-wrap gap-3">
        <button class="primary" :disabled="busy" @click="confirm">
          {{ busy ? 'Recording…' : correction ? 'Confirm correction' : 'Confirm grade' }}</button
        ><button class="secondary" :disabled="busy" @click="pending = null">Return to draft</button>
      </div>
    </section>
    <p v-if="blocked" class="muted mt-4">
      Writes are paused. Use Reload script and review the current recorded grade before continuing.
    </p>
  </section>
</template>
