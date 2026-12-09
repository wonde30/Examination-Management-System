<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { api, message } from '../lib/http'
import {
  responseStatus,
  uncertainWrite,
  type WorkItem,
  type VersionRow,
  type StaffResult,
} from '../lib/grading'
import { draftGuard } from '../lib/draftGuard'
import { recordTime as showTime } from '../lib/grading'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
import RecordPager from '../components/RecordPager.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
const props = defineProps<{ attemptId: number }>(),
  router = useRouter()
const context = ref<WorkItem | null>(null),
  rows = ref<VersionRow[]>([]),
  loading = ref(true),
  error = ref(''),
  actionError = ref(''),
  busy = ref(false),
  pending = ref<number | null>(null),
  blocked = ref(false),
  page = ref(1),
  last = ref(1),
  total = ref(0)
let active = true,
  generation = 0
const { discard, pendingLeave: draftPending, confirmLeave, cancelLeave } = draftGuard(
  () => pending.value !== null,
  () => busy.value,
)
async function load(next = page.value) {
  const request = ++generation
  loading.value = true
  error.value = ''
  context.value = null
  rows.value = []
  try {
    const [c, list] = await Promise.all([
      api.get<Envelope<WorkItem>>(`/results/attempts/${props.attemptId}`),
      api.get<Envelope<VersionRow[]>>(`/grading/attempts/${props.attemptId}/result-versions`, {
        params: { page: next, per_page: 20 },
      }),
    ])
    if (!active || request !== generation) return
    context.value = c.data.data
    rows.value = list.data.data
    page.value = next
    last.value = list.data.meta.pagination?.last_page ?? 1
    total.value = list.data.meta.pagination?.total ?? rows.value.length
    pending.value = null
    blocked.value = false
    actionError.value = ''
  } catch (e) {
    if (active && request === generation) error.value = message(e)
  } finally {
    if (active && request === generation) loading.value = false
  }
}
function reload(next = page.value) {
  if (!busy.value && discard()) void load(next)
}
async function calculate() {
  if (
    pending.value === null ||
    !context.value?.capabilities.calculate ||
    busy.value ||
    blocked.value
  )
    return
  const number = pending.value
  busy.value = true
  actionError.value = ''
  try {
    const result = (
      await api.post<Envelope<StaffResult>>(
        `/grading/attempts/${props.attemptId}/result-versions`,
        { expected_version_no: number },
      )
    ).data.data
    if (!active) return
    pending.value = null
    busy.value = false
    await router.push(`/result-versions/${result.id}`)
  } catch (e) {
    if (!active) return
    const status = responseStatus(e)
    if ([401, 403, 404].includes(status ?? 0)) {
      context.value = null
      rows.value = []
      pending.value = null
      error.value =
        'Access changed or this result is no longer available. Reload to verify your current scope.'
    } else {
      blocked.value = status === 409 || uncertainWrite(e)
      actionError.value =
        message(e) +
        (blocked.value
          ? ' Reload result history and inspect the current version before another calculation. No retry was sent.'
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
  context.value = null
  rows.value = []
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/results" class="mb-3 inline-block text-sm text-brand-700"
        >← Result workspace</RouterLink
      >
      <p class="eyebrow">{{ context?.examination_code ?? `Attempt #${attemptId}` }}</p>
      <h1 tabindex="-1">{{ context?.title ?? 'Result version history' }}</h1>
      <p class="muted mt-2">
        Attempt #{{ attemptId }} · Result calculation and immutable version history
      </p>
    </div>
    <button class="secondary" :disabled="loading || busy" @click="reload()">
      Reload result history
    </button>
  </div>
  <ConfirmDialog
    v-if="draftPending"
    title="Discard unsaved workflow action?"
    message="You have a pending workflow action. Leave anyway and discard it?"
    confirm-label="Discard and leave"
    danger
    @confirm="confirmLeave"
    @cancel="cancelLeave"
  />
  <DataState :loading="loading" :error="error" @retry="reload()"
    ><template v-if="context"
      ><section class="panel mb-5">
        <p class="font-semibold">
          {{
            context.student
              ? `${context.student.name} · ${context.student.student_number}`
              : 'Student identity restricted'
          }}
        </p>
        <p class="muted mt-2">
          {{ context.status }} · Attempt {{ context.attempt_no }} ·
          {{
            context.latest_result
              ? `Latest version ${context.latest_result.version_no}: ${context.latest_result.status}`
              : 'No result has been calculated.'
          }}
        </p>
        <p v-if="context.active_publication" class="mt-3 text-sm text-brand-700">
          Published version {{ context.active_publication.version_no }} remains visible while a
          replacement is prepared.
        </p>
        <p v-if="context.publication_ambiguous" role="alert" class="mt-3 text-sm text-red-700">
          Multiple active publications require an integrity review. Do not assume a displayed
          version is the student-visible snapshot.
        </p>
        <div class="mt-5 flex flex-wrap gap-3">
          <RouterLink
            v-if="context.capabilities.view_script && !busy && pending === null"
            class="secondary"
            :to="`/grading/attempts/${attemptId}`"
            >Open answer script</RouterLink
          ><button
            v-if="context.capabilities.calculate"
            class="primary"
            :disabled="busy || blocked || pending !== null"
            @click="pending = context.latest_result?.version_no ?? 0"
          >
            Calculate result version
          </button>
        </div>
        <p class="muted mt-4 text-xs">
          Calculation requires a current grade for every frozen paper question. The server pins
          exact grade revisions and derives totals using decimal arithmetic. No total or grade-input
          list is supplied by this screen.
        </p>
      </section>
      <section
        v-if="pending !== null"
        aria-label="Confirm result calculation"
        class="panel mb-5 border-amber-200"
      >
        <h2 class="font-semibold">Confirm calculation</h2>
        <p class="muted mt-2">
          Expected latest version: {{ pending }}. An unchanged current draft may be returned;
          otherwise a new draft is created. Publication requires a separate independent review and
          authorized publication.
        </p>
        <p v-if="actionError" role="alert" class="mt-3 text-sm text-red-700">{{ actionError }}</p>
        <div class="mt-4 flex flex-wrap gap-3">
          <button class="primary" :disabled="busy || blocked" @click="calculate">
            {{ busy ? 'Calculating…' : 'Confirm calculation' }}</button
          ><button class="secondary" :disabled="busy" @click="pending = null">Cancel</button>
        </div>
      </section>
      <section class="panel">
        <h2 class="mb-4 text-lg font-semibold">Calculated versions</h2>
        <p v-if="!rows.length" class="muted">No calculated versions are available.</p>
        <ol v-else class="space-y-3">
          <li
            v-for="row in rows"
            :key="row.id"
            class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-slate-200 p-4"
          >
            <div>
              <p class="font-semibold">Version {{ row.version_no }} · {{ row.status }}</p>
              <p class="muted text-xs">{{ showTime(row.calculated_at) }}</p>
            </div>
            <RouterLink class="secondary" :to="`/result-versions/${row.id}`"
              >Open version {{ row.version_no }}</RouterLink
            >
          </li>
        </ol>
        <RecordPager
          :page="page"
          :last="last"
          :total="total"
          :busy="loading || busy"
          @change="reload($event)"
        /></section></template
  ></DataState>
</template>
