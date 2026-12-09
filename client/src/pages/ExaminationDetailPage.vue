<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { useAuth } from '../stores/auth'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import { showTime, type ExamDetail, type Revision } from '../lib/examinations'
import DataState from '../components/DataState.vue'
import ExamSettingsForm from '../components/ExamSettingsForm.vue'
import ExaminationPaper from '../components/ExaminationPaper.vue'
import ExaminationEligibility from '../components/ExaminationEligibility.vue'
import ExaminationReviews from '../components/ExaminationReviews.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
const props = defineProps<{ examId: number }>()
const detail = ref<ExamDetail | null>(null),
  revision = ref<Revision | null>(null),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  busy = ref(false),
  dirty = ref(false),
  tab = ref('overview'),
  pending = ref(''),
  decision = ref('approve'),
  comments = ref(''),
  actionError = ref(''),
  pendingDiscard = ref(false)
let generation = 0,
  pendingDiscardCallback: (() => void) | null = null
const actions = computed(() =>
  ['submit', 'review', 'schedule', 'publish', 'unpublish', 'clone', 'cancel'].filter(
    (a) => revision.value?.capabilities[a] && (a !== 'review' || revision.value.capabilities.paper),
  ),
)
const labels: Record<string, string> = {
  submit: 'Submit for review',
  review: 'Record independent review',
  schedule: 'Schedule examination',
  publish: 'Publish examination',
  unpublish: 'Unpublish examination',
  clone: 'Create next draft revision',
  cancel: 'Cancel revision',
}
const explanation: Record<string, string> = {
  submit:
    'This freezes the draft for independent review. Settings and paper content cannot be edited in place afterward.',
  review:
    'Your decision is permanent review history. Creators and recorded editors cannot approve this revision.',
  schedule:
    'This releases the approved revision as scheduled. Server time-window and eligibility checks still govern student access.',
  publish:
    'This publishes the approved revision. Students remain subject to its availability window, eligibility and attempt limits.',
  unpublish: 'This removes the release. Existing attempts block this operation.',
  clone:
    'This creates the next draft with the same exact question versions and supersedes the selected revision. It needs a new independent review.',
  cancel:
    'This closes the selected revision and retains its history. Existing attempts block cancellation here.',
}
function discard(callback?: () => void) {
  if (!dirty.value) { callback?.(); return true }
  pendingDiscardCallback = callback ?? null
  pendingDiscard.value = true
  return false
}
function confirmDiscard() {
  pendingDiscard.value = false
  dirty.value = false
  pending.value = ''
  actionError.value = ''
  pendingDiscardCallback?.()
  pendingDiscardCallback = null
}
function cancelDiscard() {
  pendingDiscard.value = false
  pendingDiscardCallback = null
}
async function load(id?: number) {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const d = (await api.get<Envelope<ExamDetail>>(`/examinations/${props.examId}`)).data.data
    if (request !== generation) return
    const selected = id ?? revision.value?.id ?? d.revisions.at(-1)?.id
    if (!selected) throw new Error('This examination has no revision.')
    const v = (await api.get<Envelope<Revision>>(`/examination-revisions/${selected}`)).data.data
    if (request !== generation) return
    detail.value = d
    revision.value = v
    dirty.value = false
    pending.value = ''
    actionError.value = ''
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
async function selectRevision(event: Event) {
  if (busy.value || !discard(() => load(Number((event.target as HTMLSelectElement).value)))) {
    ;(event.target as HTMLSelectElement).value = String(revision.value?.id ?? '')
    return
  }
  tab.value = 'overview'
  await load(Number((event.target as HTMLSelectElement).value))
}
async function changeTab(value: string) {
  if (busy.value || value === tab.value) return
  discard(() => { dirty.value = false; pending.value = ''; tab.value = value })
}
async function reload() {
  if (!busy.value) discard(() => load())
}
async function saved() {
  dirty.value = false
  success.value = 'Revision saved.'
  await load()
}
function begin(action: string) {
  if (!revision.value?.capabilities[action] || busy.value) return
  discard(() => {
    dirty.value = false
    tab.value = 'overview'
    pending.value = action
    decision.value = 'approve'
    comments.value = ''
    actionError.value = ''
  })
}
async function execute() {
  if (!revision.value || busy.value || !pending.value) return
  const action = pending.value
  busy.value = true
  actionError.value = ''
  success.value = ''
  try {
    const body = {
      expected_updated_at: revision.value.updated_at,
      ...(action === 'review'
        ? { decision: decision.value, comments: comments.value || null }
        : {}),
    }
    const v = (
      await api.post<Envelope<Revision>>(
        `/examination-revisions/${revision.value.id}/${action}`,
        body,
      )
    ).data.data
    dirty.value = false
    pending.value = ''
    tab.value = 'overview'
    success.value = `${labels[action]} completed.`
    await load(v.id)
  } catch (e) {
    actionError.value = message(e)
  } finally {
    busy.value = false
  }
}
function unload(e: BeforeUnloadEvent) {
  if (dirty.value) {
    e.preventDefault()
    e.returnValue = ''
  }
}
onMounted(() => {
  void load()
  window.addEventListener('beforeunload', unload)
})
onBeforeUnmount(() => {
  generation++
  window.removeEventListener('beforeunload', unload)
})
onBeforeRouteLeave((to) => securityRedirect(to, useAuth().user) || (!busy.value && (!dirty.value || (() => { pendingDiscard.value = true; pendingDiscardCallback = null; return false })())))
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/examinations" class="mb-3 inline-block text-sm text-brand-700"
        >← Examinations</RouterLink
      >
      <p class="eyebrow">{{ detail?.examination.code ?? `Examination #${examId}` }}</p>
      <h1 tabindex="-1">{{ revision?.title ?? 'Examination workspace' }}</h1>
    </div>
    <button class="secondary" :disabled="loading || busy" @click="reload">Reload revision</button>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="pendingDiscard"
    title="Discard unsaved examination changes?"
    message="You have unsaved changes to this revision. They will be lost if you proceed."
    confirm-label="Discard changes"
    danger
    @confirm="confirmDiscard"
    @cancel="cancelDiscard"
  />
  <DataState :loading="loading" :error="error" @retry="reload"
    ><template v-if="revision && detail"
      ><section class="panel mb-5">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <div>
            <p class="muted text-xs">Current selection</p>
            <p class="font-semibold">Revision {{ revision.revision_no }} · {{ revision.status }}</p>
            <p class="muted text-xs">
              {{ revision.is_latest ? 'Latest revision' : 'Historical revision · read only' }}
            </p>
          </div>
          <div>
            <p class="muted text-xs">Availability</p>
            <p class="text-sm">
              {{ showTime(revision.starts_at) }}<br />{{ showTime(revision.ends_at) }}
            </p>
          </div>
          <div>
            <p class="muted text-xs">Paper configuration</p>
            <p class="text-sm">
              {{ revision.duration_seconds }} seconds · {{ revision.attempt_limit }} attempt(s)
            </p>
            <p class="text-sm">
              {{ revision.total_marks }} marks · {{ revision.weight_percent }}% weight
            </p>
          </div>
          <div>
            <label for="exam-revision">Revision history</label
            ><select
              id="exam-revision"
              :value="revision.id"
              :disabled="busy"
              @change="selectRevision"
            >
              <option v-for="v in detail.revisions" :key="v.id" :value="v.id">
                Revision {{ v.revision_no }} · {{ v.status }}
              </option>
            </select>
          </div>
        </div>
      </section>
      <nav aria-label="Examination workspace sections" class="mb-5 flex flex-wrap gap-2">
        <button
          v-for="section in [
            'overview',
            ...(revision.capabilities.edit_settings ? ['settings'] : []),
            ...(revision.capabilities.paper ? ['paper', 'reviews'] : []),
            ...(revision.capabilities.eligibility_view || revision.capabilities.eligibility_manage
              ? ['eligibility']
              : []),
          ]"
          :key="section"
          class="secondary capitalize"
          :class="{ '!border-brand-700 !text-brand-700': tab === section }"
          :aria-pressed="tab === section"
          :disabled="busy"
          @click="changeTab(section)"
        >
          {{ section.charAt(0).toUpperCase() + section.slice(1) }}
        </button>
      </nav>
      <section v-if="tab === 'overview'" class="panel">
        <h2 class="mb-4 text-xl font-semibold">Revision overview</h2>
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
          <div>
            <dt class="muted">Examination identity</dt>
            <dd>#{{ revision.examination_id }} · Revision row #{{ revision.id }}</dd>
          </div>
          <div>
            <dt class="muted">Academic context</dt>
            <dd>
              Offering #{{ revision.context.course_offering_id }} · Course #{{
                revision.context.course_id
              }}
            </dd>
          </div>
          <div>
            <dt class="muted">Order and grading</dt>
            <dd>
              {{ revision.question_order }} · Scale
              {{ revision.grading_scale_id ? `#${revision.grading_scale_id}` : 'not configured' }} ·
              {{ revision.rounding_places }} decimal places
            </dd>
          </div>
          <div>
            <dt class="muted">Preparation sequence</dt>
            <dd>Draft → independent review → approval → release</dd>
          </div>
        </dl>
        <div v-if="revision.instructions !== undefined" class="mt-5 border-t border-slate-200 pt-5">
          <h3 class="mb-2 text-sm font-semibold">Student instructions</h3>
          <p class="whitespace-pre-wrap break-words text-sm">{{ revision.instructions }}</p>
        </div>
        <p v-else class="muted mt-5">
          Paper content, instructions and review comments are restricted by a separate paper-read
          capability.
        </p>
        <p
          v-if="revision.status === 'in_review' && !revision.capabilities.review"
          class="muted mt-5"
        >
          This revision needs an independent authorized reviewer. Creators and recorded editors
          cannot review their own work.
        </p>
      </section>
      <ExamSettingsForm
        v-if="tab === 'settings' && revision.capabilities.edit_settings"
        :key="`settings-${revision.id}-${revision.updated_at}`"
        :revision="revision"
        @dirty="dirty = $event"
        @busy="busy = $event"
        @saved="saved"
      />
      <ExaminationPaper
        v-if="tab === 'paper' && revision.capabilities.paper"
        :key="`paper-${revision.id}-${revision.updated_at}`"
        :revision="revision"
        @dirty="dirty = $event"
        @busy="busy = $event"
        @saved="saved"
      />
      <ExaminationReviews
        v-if="tab === 'reviews' && revision.capabilities.paper"
        :key="`reviews-${revision.id}`"
        :revision-id="revision.id"
      />
      <ExaminationEligibility
        v-if="tab === 'eligibility'"
        :key="`eligibility-${revision.id}`"
        :revision="revision"
        @dirty="dirty = $event"
        @busy="busy = $event"
      />
      <section class="panel mt-6">
        <h2 class="mb-3 text-xl font-semibold">Revision actions</h2>
        <p class="muted mb-4">
          Only actions within this record’s current scope and state are offered. The server rechecks
          all rules when you confirm.
        </p>
        <div class="flex flex-wrap gap-3">
          <button
            v-for="action in actions"
            :key="action"
            class="secondary"
            :class="action === 'cancel' ? '!text-red-700' : ''"
            :disabled="busy"
            @click="begin(action)"
          >
            {{ labels[action] }}
          </button>
          <p v-if="!actions.length" class="muted">
            No revision-changing action is currently available.
          </p>
        </div>
        <form
          v-if="pending"
          class="mt-5 rounded-lg border border-amber-200 bg-amber-50/40 p-4"
          @submit.prevent="execute"
        >
          <h3 class="font-semibold">{{ labels[pending] }}</h3>
          <p class="muted my-3">{{ explanation[pending] }}</p>
          <p v-if="actionError" role="alert" class="mb-4 text-sm text-red-700">
            {{ actionError }} Reload before retrying a stale or conflicting command.
          </p>
          <fieldset :disabled="busy">
            <template v-if="pending === 'review'"
              ><label for="review-decision">Review decision</label
              ><select id="review-decision" v-model="decision">
                <option value="approve">Approve</option>
                <option value="request_changes">Request changes</option>
                <option value="reject">Reject</option></select
              ><label for="review-comments" class="mt-4"
                >Comments {{ decision !== 'approve' ? '*' : '' }}</label
              ><textarea
                id="review-comments"
                v-model="comments"
                :required="decision !== 'approve'"
                rows="3"
                maxlength="5000"
              />
            </template>
            <div class="mt-4 flex flex-wrap gap-3">
              <button type="button" class="secondary" @click="pending = ''">Cancel action</button
              ><button class="primary" :class="pending === 'cancel' ? '!bg-red-700' : ''">
                {{ busy ? 'Applying…' : `Confirm ${pending === 'review' ? decision : pending}` }}
              </button>
            </div>
          </fieldset>
        </form>
      </section>
    </template></DataState
  >
</template>
