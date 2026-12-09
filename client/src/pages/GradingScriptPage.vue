<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import { responseStatus, uncertainWrite, type Script } from '../lib/grading'
import { draftGuard } from '../lib/draftGuard'
import DataState from '../components/DataState.vue'
import ScriptAnswer from '../components/ScriptAnswer.vue'
import GradeEditor from '../components/GradeEditor.vue'
import WorkflowHistory from '../components/WorkflowHistory.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
const props = defineProps<{ attemptId: number }>()
const script = ref<Script | null>(null),
  loading = ref(true),
  error = ref(''),
  actionError = ref(''),
  success = ref(''),
  busy = ref(false),
  dirty = ref(false),
  selected = ref(0),
  loadId = ref(0),
  automatic = ref(false),
  blocked = ref(false),
  history = ref(false)
let generation = 0,
  active = true
const question = computed(() =>
  script.value?.questions.find((q) => q.attempt_question_id === selected.value),
)
const { discard, pendingLeave: draftPending, confirmLeave, cancelLeave } = draftGuard(
  () => dirty.value || automatic.value,
  () => busy.value,
)
async function load() {
  const request = ++generation
  loading.value = true
  error.value = ''
  script.value = null
  try {
    const d = (await api.get<Envelope<Script>>(`/grading/attempts/${props.attemptId}`)).data.data
    if (!active || request !== generation) return
    script.value = d
    if (!d.questions.some((q) => q.attempt_question_id === selected.value))
      selected.value = d.questions[0]?.attempt_question_id ?? 0
    dirty.value = false
    blocked.value = false
    automatic.value = false
    history.value = false
    loadId.value++
  } catch (e) {
    if (active && request === generation) error.value = message(e)
  } finally {
    if (active && request === generation) loading.value = false
  }
}
import type { Envelope } from '../types'
function reload() {
  if (!busy.value && discard()) void load()
}
function select(id: number) {
  if (!busy.value && id !== selected.value && discard()) {
    selected.value = id
    dirty.value = false
    history.value = false
    actionError.value = ''
    automatic.value = false
  }
}
async function saved() {
  dirty.value = false
  busy.value = false
  success.value =
    'Grade revision recorded. Published results are unchanged until their separate workflow completes.'
  await load()
}
function protectedError() {
  script.value = null
  dirty.value = false
  busy.value = false
  automatic.value = false
  error.value =
    'Access changed or this script is no longer available. Reload to verify your current scope.'
}
async function runAutomatic() {
  if (!script.value?.capabilities.automatic || busy.value || blocked.value || !automatic.value)
    return
  busy.value = true
  actionError.value = ''
  try {
    const r = (
      await api.post<Envelope<{ created_grades: number; existing_grades_preserved: number }>>(
        `/grading/attempts/${props.attemptId}/automatic`,
        {},
      )
    ).data.data
    if (!active) return
    success.value = `${r.created_grades} missing objective grades created; ${r.existing_grades_preserved} existing objective grades preserved; manual grades are unchanged.`
    automatic.value = false
    await load()
  } catch (e) {
    if (!active) return
    if ([401, 403, 404].includes(responseStatus(e) ?? 0)) protectedError()
    else {
      blocked.value = uncertainWrite(e)
      actionError.value =
        message(e) +
        (blocked.value ? ' Outcome uncertain. Reload and inspect the script before retrying.' : '')
    }
  } finally {
    if (active) busy.value = false
  }
}
onMounted(() => void load())
onBeforeUnmount(() => {
  active = false
  generation++
  script.value = null
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/grading" class="mb-3 inline-block text-sm text-brand-700"
        >← Grading workspace</RouterLink
      >
      <p class="eyebrow">{{ script?.examination_code ?? `Attempt #${attemptId}` }}</p>
      <h1 tabindex="-1">{{ script?.title ?? 'Answer script' }}</h1>
      <p class="muted mt-2">Attempt #{{ attemptId }} · Saved answers and append-only marking</p>
    </div>
    <button class="secondary" :disabled="loading || busy" @click="reload">Reload script</button>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="draftPending"
    title="Discard unsaved grading work?"
    message="You have unsaved grades or workflow changes. They will be lost if you proceed."
    confirm-label="Discard changes"
    danger
    @confirm="confirmLeave"
    @cancel="cancelLeave"
  />
  <DataState :loading="loading" :error="error" @retry="reload"
    ><template v-if="script"
      ><section class="panel mb-5 flex flex-wrap items-center justify-between gap-4">
        <div>
          <p class="font-semibold">
            {{ script.questions.filter((q) => q.latest_grade).length }} /
            {{ script.questions.length }} questions graded
          </p>
          <p class="muted text-xs">{{ script.status }} · Attempt {{ script.attempt_no }}</p>
        </div>
        <div class="flex flex-wrap gap-3">
          <RouterLink
            v-if="script.capabilities.view_results && !busy && !dirty"
            class="secondary"
            :to="`/results/attempts/${attemptId}`"
            >Result versions</RouterLink
          ><button
            v-if="script.capabilities.automatic"
            class="secondary"
            :disabled="busy || blocked || dirty"
            @click="automatic = !automatic"
          >
            Fill missing objective grades
          </button>
        </div>
      </section>
      <section
        v-if="automatic"
        aria-label="Confirm automatic grading"
        class="panel mb-5 border-amber-200"
      >
        <h2 class="font-semibold">Confirm automatic grading retry</h2>
        <p class="muted mt-2">
          Only missing supported objective grades are created. Existing marks and manual corrections
          are preserved. Subjective answers remain for human marking.
        </p>
        <p v-if="actionError" role="alert" class="mt-3 text-sm text-red-700">{{ actionError }}</p>
        <div class="mt-4 flex flex-wrap gap-3">
          <button class="primary" :disabled="busy || blocked" @click="runAutomatic">
            Confirm automatic grading</button
          ><button class="secondary" :disabled="busy" @click="automatic = false">Cancel</button>
        </div>
      </section>
      <div class="grid items-start gap-5 xl:grid-cols-[12rem_minmax(0,1fr)]">
        <nav aria-label="Script questions" class="panel">
          <p class="mb-3 text-sm font-semibold">Questions</p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="q in script.questions"
              :key="q.attempt_question_id"
              class="rounded border px-3 py-2 text-sm"
              :class="
                q.attempt_question_id === selected
                  ? 'border-brand-700 bg-brand-700 text-white'
                  : 'border-slate-300 bg-white'
              "
              :aria-label="`Question ${q.position}${q.latest_grade ? ', graded' : ', pending'}`"
              :aria-current="q.attempt_question_id === selected ? 'step' : undefined"
              :disabled="busy"
              @click="select(q.attempt_question_id)"
            >
              {{ q.position }}{{ q.latest_grade ? ' ✓' : '' }}
            </button>
          </div>
        </nav>
        <div v-if="question" class="min-w-0 space-y-5">
          <ScriptAnswer :key="`answer-${loadId}-${selected}`" :question="question" /><GradeEditor
            :key="`editor-${loadId}-${selected}`"
            :question="question"
            :attempt-id="attemptId"
            :capabilities="script.capabilities"
            @dirty="dirty = $event"
            @busy="busy = $event"
            @saved="saved"
            @protected-error="protectedError"
          /><button
            class="secondary"
            :disabled="busy"
            :aria-expanded="history"
            @click="history = !history"
          >
            {{ history ? 'Hide grade history' : 'View grade history' }}</button
          ><WorkflowHistory
            v-if="history"
            :key="`history-${loadId}-${selected}`"
            :endpoint="`/grading/attempts/${attemptId}/questions/${selected}/history`"
            kind="grades"
          />
        </div></div></template
  ></DataState>
</template>
