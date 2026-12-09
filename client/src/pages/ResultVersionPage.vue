<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import { responseStatus, uncertainWrite, type StaffResult } from '../lib/grading'
import { draftGuard } from '../lib/draftGuard'
import { recordTime as showTime } from '../lib/grading'
import DataState from '../components/DataState.vue'
import ResultTotals from '../components/ResultTotals.vue'
import WorkflowHistory from '../components/WorkflowHistory.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
const props = defineProps<{ versionId: number }>()
type Action = 'submit' | 'review' | 'publish' | 'revoke'
const labels: Record<Action, string> = {
  submit: 'Submit result for review',
  review: 'Record independent review',
  publish: 'Publish approved result',
  revoke: 'Revoke publication',
}
const explanations: Record<Action, string> = {
  submit:
    'This freezes this calculated version for review. The selected grade inputs must still be current.',
  review:
    'The calculator and every selected manual grader or corrector are excluded from reviewing this version. Your decision is permanent history.',
  publish:
    'This makes this approved version visible to its student. Any active publication for the same result is replaced atomically; a draft alone never changes published marks.',
  revoke:
    'This hides the active publication on subsequent student requests. No older revoked publication becomes visible. This version cannot be republished; a new calculation and independent review are required.',
}
const detail = ref<StaffResult | null>(null),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  busy = ref(false),
  pending = ref<Action | null>(null),
  expected = ref(''),
  decision = ref('approve'),
  comments = ref(''),
  reason = ref(''),
  actionError = ref(''),
  blocked = ref(false),
  history = ref(false),
  loadId = ref(0)
let active = true,
  generation = 0
const { discard, pendingLeave: draftPending, confirmLeave, cancelLeave } = draftGuard(
  () => pending.value !== null,
  () => busy.value,
)
function clearDraft() {
  pending.value = null
  comments.value = ''
  reason.value = ''
  expected.value = ''
  decision.value = 'approve'
}
async function load() {
  const request = ++generation
  loading.value = true
  error.value = ''
  detail.value = null
  try {
    const d = (await api.get<Envelope<StaffResult>>(`/result-versions/${props.versionId}`)).data
      .data
    if (!active || request !== generation) return
    detail.value = d
    clearDraft()
    blocked.value = false
    actionError.value = ''
    history.value = false
    loadId.value++
  } catch (e) {
    if (active && request === generation) error.value = message(e)
  } finally {
    if (active && request === generation) loading.value = false
  }
}
function reload() {
  if (!busy.value && discard()) void load()
}
function begin(action: Action) {
  if (busy.value || blocked.value || !detail.value?.capabilities[action] || !discard()) return
  clearDraft()
  pending.value = action
  expected.value = detail.value.status
  actionError.value = ''
}
async function execute() {
  const action = pending.value,
    d = detail.value
  if (!action || !d || !d.capabilities[action] || busy.value || blocked.value) return
  if (action === 'review' && decision.value !== 'approve' && !comments.value.trim()) {
    actionError.value = 'Explain the rejection or requested changes.'
    return
  }
  if (action === 'revoke' && !reason.value.trim()) {
    actionError.value = 'Enter a publication revocation reason.'
    return
  }
  const body = {
    expected_status: expected.value,
    ...(action === 'review' ? { decision: decision.value, comments: comments.value || null } : {}),
    ...(action === 'revoke' ? { reason: reason.value } : {}),
  }
  busy.value = true
  actionError.value = ''
  success.value = ''
  try {
    await api.post(`/result-versions/${props.versionId}/${action}`, body)
    if (!active) return
    clearDraft()
    success.value = `${labels[action]} completed.`
    await load()
  } catch (e) {
    if (!active) return
    const status = responseStatus(e)
    if ([401, 403, 404].includes(status ?? 0)) {
      detail.value = null
      clearDraft()
      error.value =
        'Access or review eligibility changed. Reload to verify the current result and your scope.'
    } else {
      blocked.value = status === 409 || uncertainWrite(e)
      actionError.value =
        message(e) +
        (blocked.value
          ? ' Your draft and original status token are retained. Reload and inspect the recorded state before another action. No automatic retry was sent.'
          : '')
    }
  } finally {
    if (active) busy.value = false
  }
}
onMounted(() => void load())
onBeforeUnmount(() => {
  active = false
  generation++
  detail.value = null
  clearDraft()
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink
        :to="detail ? `/results/attempts/${detail.attempt_id}` : '/results'"
        class="mb-3 inline-block text-sm text-brand-700"
        >← Result version history</RouterLink
      >
      <p class="eyebrow">{{ detail?.examination_code ?? `Result version #${versionId}` }}</p>
      <h1 tabindex="-1">{{ detail?.title ?? 'Result review and publication' }}</h1>
      <p v-if="detail" class="muted mt-2">
        Result #{{ detail.result_id }} · Attempt {{ detail.attempt_no }} (#{{ detail.attempt_id }})
        · Version {{ detail.version_no }}
      </p>
    </div>
    <button class="secondary" :disabled="loading || busy" @click="reload">
      Reload result version
    </button>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="draftPending"
    title="Discard unsaved workflow action?"
    message="You have a pending workflow action. Leave anyway and discard it?"
    confirm-label="Discard and leave"
    danger
    @confirm="confirmLeave"
    @cancel="cancelLeave"
  />
  <DataState :loading="loading" :error="error" @retry="reload"
    ><template v-if="detail"
      ><section class="panel mb-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold">{{
              detail.status
            }}</span>
            <p class="muted mt-3 text-xs">
              Calculated {{ showTime(detail.calculated_at) }} · Actor #{{ detail.calculated_by }}
            </p>
          </div>
          <RouterLink
            v-if="detail.capabilities.view_script && !busy && !pending"
            class="secondary"
            :to="`/grading/attempts/${detail.attempt_id}`"
            >Open answer script</RouterLink
          >
        </div>
        <p v-if="!detail.is_latest" class="mt-4 rounded bg-amber-50 p-3 text-sm text-amber-900">
          A newer calculated version exists. This retained snapshot may still be the active
          publication until it is replaced or revoked.
        </p>
        <p
          v-if="!detail.source_grades_current"
          class="mt-4 rounded bg-amber-50 p-3 text-sm text-amber-900"
        >
          Newer grade revisions exist. These totals remain pinned to their original inputs.
          Calculate and independently review a new version before publishing updated marks.
        </p>
        <p v-if="detail.status === 'in_review' && !detail.review_independent" class="muted mt-4">
          You calculated or manually marked a selected input. A different authorized reviewer must
          decide this version.
        </p>
        <p v-if="detail.publication" class="muted mt-4 text-xs">
          Published {{ showTime(detail.publication.published_at) }} ·
          {{
            detail.publication.revoked_at
              ? `Revoked ${showTime(detail.publication.revoked_at)}`
              : 'Active publication'
          }}
        </p>
        <p v-if="detail.publication?.revoked_at" class="mt-3 text-sm text-amber-900">
          This version was previously published and revoked. Prepare a new calculated version for
          any future publication.
        </p>
      </section>
      <ResultTotals :result="detail" />
      <section class="panel mt-5">
        <h2 class="text-lg font-semibold">Authorized workflow actions</h2>
        <div class="mt-4 flex flex-wrap gap-3">
          <template
            v-for="action in ['submit', 'review', 'publish', 'revoke'] as const"
            :key="action"
            ><button
              v-if="detail.capabilities[action]"
              class="secondary"
              :disabled="busy || blocked"
              @click="begin(action)"
            >
              {{ labels[action] }}
            </button></template
          ><RouterLink
            v-if="detail.capabilities.calculate && !busy && !pending"
            class="secondary"
            :to="`/results/attempts/${detail.attempt_id}`"
            >Prepare next calculation</RouterLink
          >
        </div>
        <p class="muted mt-4 text-xs">
          Actions depend on the exact capability scope, latest state, current grade inputs and
          independent review. The server rechecks every transition.
        </p>
        <form
          v-if="pending"
          aria-label="Confirm result workflow action"
          class="mt-5 space-y-4 rounded-lg border border-amber-200 bg-amber-50 p-4"
          @submit.prevent="execute"
        >
          <h3 class="font-semibold">{{ labels[pending] }}</h3>
          <p class="text-sm">{{ explanations[pending] }}</p>
          <p class="muted text-xs">
            Expected status: {{ expected }} · Version {{ detail.version_no }}
          </p>
          <fieldset :disabled="busy || blocked" class="space-y-4">
            <template v-if="pending === 'review'"
              ><div>
                <label for="result-decision">Review decision</label
                ><select id="result-decision" v-model="decision">
                  <option value="approve">Approve</option>
                  <option value="reject">Reject</option>
                  <option value="request_changes">Request changes</option>
                </select>
              </div>
              <div>
                <label for="result-comments">Review comments</label
                ><textarea
                  id="result-comments"
                  v-model="comments"
                  rows="4"
                  maxlength="5000"
                  :required="decision !== 'approve'"
                /></div
            ></template>
            <div v-if="pending === 'revoke'">
              <label for="result-reason">Revocation reason</label
              ><textarea id="result-reason" v-model="reason" rows="3" maxlength="3000" required />
              <p class="muted text-xs">
                Audit reasons must not include answer keys or private script content.
              </p>
            </div>
          </fieldset>
          <p v-if="actionError" role="alert" class="text-sm text-red-700">{{ actionError }}</p>
          <div class="flex flex-wrap gap-3">
            <button class="primary" :disabled="busy || blocked">
              {{ busy ? 'Recording…' : 'Confirm action' }}</button
            ><button type="button" class="secondary" :disabled="busy" @click="clearDraft">
              Cancel
            </button>
          </div>
        </form>
      </section>
      <section class="mt-5">
        <button
          class="secondary"
          :aria-expanded="history"
          :disabled="busy"
          @click="history = !history"
        >
          {{ history ? 'Hide review history' : 'View review history' }}</button
        ><WorkflowHistory
          v-if="history"
          :key="loadId"
          class="mt-4"
          :endpoint="`/result-versions/${versionId}/reviews`"
          kind="reviews"
        /></section></template
  ></DataState>
</template>
