<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { useAuth } from '../stores/auth'
import { securityRedirect } from '../lib/access'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import type { Receipt } from '../lib/delivery'
import DataState from '../components/DataState.vue'
import AttemptReceipt from '../components/AttemptReceipt.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
interface StaffReceipt extends Receipt {
  student: { id: number; student_number: string; name: string } | null
  capabilities: { void: boolean }
}
const props = defineProps<{ attemptId: number }>(),
  auth = useAuth(),
  record = ref<StaffReceipt | null>(null),
  loading = ref(true),
  error = ref(''),
  busy = ref(false),
  reason = ref(''),
  confirm = ref(false),
  actionError = ref(''),
  success = ref(''),
  dirty = ref(false),
  pendingDiscard = ref(false)
let generation = 0,
  resolveLeave: ((ok: boolean) => void) | null = null
async function load() {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const r = (await api.get<Envelope<StaffReceipt>>(`/attempts/${props.attemptId}`)).data.data
    if (request === generation) record.value = r
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
async function voidAttempt() {
  if (busy.value) return
  busy.value = true
  actionError.value = ''
  try {
    const r = (
      await api.post<Envelope<{ accepted: boolean; attempt: Receipt }>>(
        `/attempts/${props.attemptId}/void`,
        { reason: reason.value },
      )
    ).data.data
    success.value = r.accepted
      ? 'The server confirmed that the attempt was voided. Its attempt allowance is still consumed.'
      : 'The deadline elapsed; the server automatically submitted the attempt instead of voiding it.'
    dirty.value = false
    reason.value = ''
    confirm.value = false
    await load()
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
function confirmDiscard() {
  pendingDiscard.value = false
  dirty.value = false
  if (resolveLeave) { resolveLeave(true); resolveLeave = null }
}
function cancelDiscard() {
  pendingDiscard.value = false
  if (resolveLeave) { resolveLeave(false); resolveLeave = null }
}
onBeforeRouteLeave((to) => {
  const security = securityRedirect(to, auth.user)
  if (security) return security
  if (busy.value) return false
  if (!dirty.value) return true
  pendingDiscard.value = true
  return new Promise<boolean>((resolve) => { resolveLeave = resolve })
})
onMounted(() => {
  void load()
  window.addEventListener('beforeunload', unload)
})
onBeforeUnmount(() => {
  generation++
  window.removeEventListener('beforeunload', unload)
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/monitoring" class="mb-3 inline-block text-sm text-brand-700"
        >← Attempt monitoring</RouterLink
      >
      <h1 tabindex="-1">Attempt #{{ attemptId }} participation</h1>
    </div>
    <button class="secondary" :disabled="busy || loading" @click="load">
      Refresh attempt receipt
    </button>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="pendingDiscard"
    title="Discard the unsaved incident reason?"
    message="You have an unsaved incident reason. It will be lost if you navigate away."
    confirm-label="Discard reason"
    danger
    @confirm="confirmDiscard"
    @cancel="cancelDiscard"
  />
  <DataState :loading="loading" :error="error" @retry="load"
    ><template v-if="record"
      ><section class="panel mb-5">
        <h2 class="text-lg font-semibold">
          {{ record.student?.name ?? 'Student identity restricted' }}
        </h2>
        <p class="muted mt-2">
          {{
            record.student?.student_number ??
            'Student-read scope is required to display this identity.'
          }}
        </p>
        <RouterLink class="secondary mt-4" :to="`/monitoring/examinations/${record.examination_id}`"
          >Back to examination participation</RouterLink
        >
      </section>
      <AttemptReceipt :receipt="record" />
      <section v-if="record.capabilities.void" class="panel mt-5">
        <h2 class="text-xl font-semibold">Void this in-progress attempt</h2>
        <p class="muted my-4">
          Use only for an authorized incident. This retains responses and history, does not restore
          an attempt allowance and cannot modify a graded or terminal attempt.
        </p>
        <p v-if="actionError" role="alert" class="mb-4 text-sm text-red-700">
          {{ actionError }} Refresh the receipt if its state changed.
        </p>
        <form @submit.prevent="confirm = true">
          <label for="void-reason">Incident reason *</label
          ><textarea
            id="void-reason"
            v-model="reason"
            rows="4"
            required
            maxlength="3000"
            :disabled="busy"
            @input="dirty = true"
          /><button class="secondary mt-4 !text-red-700" :disabled="busy">
            Review void request
          </button>
        </form>
        <div v-if="confirm" role="alert" class="mt-5 rounded border border-red-200 p-4">
          <p class="mb-3 text-sm">
            Confirm voiding attempt #{{ record.id }} with the recorded incident reason? The server
            will check scope, expiry and grading again.
          </p>
          <button class="secondary mr-3" :disabled="busy" @click="confirm = false">
            Keep editing reason</button
          ><button class="primary !bg-red-700" :disabled="busy" @click="voidAttempt">
            {{ busy ? 'Checking server…' : 'Confirm void attempt' }}
          </button>
        </div>
      </section>
      <p v-else class="muted mt-5">
        Voiding is unavailable in your current permission scope or this attempt’s state.
      </p></template
    ></DataState
  >
</template>
