<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount, computed, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import type { Schedule, Receipt } from '../lib/delivery'
import { durationText as formatDuration } from '../lib/delivery'
import { showTime } from '../lib/examinations'
import DataState from '../components/DataState.vue'
import AttemptReceipt from '../components/AttemptReceipt.vue'
const auth = useAuth(),
  router = useRouter(),
  rows = ref<Schedule[]>([]),
  loading = ref(true),
  error = ref(''),
  page = ref(1),
  last = ref(1),
  total = ref(0),
  selected = ref<Schedule | null>(null),
  busy = ref(false),
  acknowledged = ref(false),
  startError = ref(''),
  closed = ref<Receipt | null>(null)
let generation = 0,
  timer: ReturnType<typeof setInterval> | undefined
const canStart = computed(
  () => auth.can('delivery.start', 'self') && auth.can('delivery.respond', 'self'),
)
async function load(next = page.value) {
  if (busy.value) return
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Schedule[]>>('/student/examinations', {
        params: { page: next, per_page: 20 },
      })
    ).data
    if (request !== generation) return
    rows.value = r.data
    page.value = next
    last.value = r.meta.pagination?.last_page ?? 1
    total.value = r.meta.pagination?.total ?? r.data.length
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
function choose(row: Schedule) {
  selected.value = { ...row }
  acknowledged.value = false
  startError.value = ''
  closed.value = null
  nextTick(() => {
    document.getElementById('start-heading')?.closest('section')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
    document.getElementById('start-heading')?.focus()
  })
}
async function start() {
  if (!selected.value || busy.value) return
  busy.value = true
  startError.value = ''
  try {
    const r = (
      await api.post<Envelope<{ accepted: boolean; attempt: Receipt; resumed: boolean }>>(
        `/student/examinations/${selected.value.id}/attempts`,
        { expected_attempt_count: selected.value.attempt_count },
      )
    ).data.data
    selected.value = null
    if (r.accepted) await router.push(`/student/attempts/${r.attempt.id}`)
    else {
      closed.value = r.attempt
      busy.value = false
      await load()
    }
  } catch (e) {
    startError.value = message(e)
  } finally {
    busy.value = false
  }
}
onMounted(() => {
  void load()
  timer = setInterval(() => {
    if (!document.hidden && !selected.value && !loading.value && !busy.value) void load()
  }, 30000)
})
onBeforeUnmount(() => {
  generation++
  if (timer) clearInterval(timer)
})
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Student examination workspace</p>
      <h1 tabindex="-1">My examinations</h1>
      <p class="muted mt-2">
        Your explicitly eligible released examinations. The server rechecks access, attempt limits
        and timing when you start or resume.
      </p>
    </div>
    <div class="flex gap-3">
      <RouterLink class="secondary" to="/student/attempts">Attempt history</RouterLink
      ><button class="secondary" :disabled="loading || busy" @click="load()">
        Refresh schedules
      </button>
    </div>
  </div>
  <AttemptReceipt v-if="closed" :receipt="closed" class="mb-5" /><DataState
    :loading="loading"
    :error="error"
    :empty="!rows.length"
    @retry="load()"
    ><div class="space-y-4">
      <article v-for="row in rows" :key="row.id" class="panel">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div class="min-w-0 flex-1">
            <p class="eyebrow">{{ row.code }} · {{ row.window_state }}</p>
            <h2 class="break-words text-xl font-semibold">{{ row.title }}</h2>
            <p class="muted mt-3">{{ showTime(row.starts_at) }} → {{ showTime(row.ends_at) }}</p>
            <p class="muted text-sm">
              {{ row.duration_seconds }} seconds · {{ row.attempt_count }} /
              {{ row.attempt_limit }} attempts used
            </p>
          </div>
          <button
            v-if="canStart"
            class="primary"
            :disabled="
              busy ||
              row.window_state !== 'open' ||
              (!row.active_attempt_id && row.attempt_count >= row.attempt_limit)
            "
            @click="choose(row)"
          >
            {{ row.active_attempt_id ? 'Resume examination' : 'Start examination' }} #{{ row.id }}
          </button>
        </div>
        <p v-if="row.window_state === 'upcoming'" class="muted mt-4 text-xs">
          The paper is not loaded before your authorized start. This list refreshes about every 30
          seconds while visible.
        </p>
      </article>
    </div></DataState
  >
  <nav aria-label="Student schedule pagination" class="my-5 flex flex-wrap items-center gap-3">
    <p class="muted">{{ total }} examinations · {{ page }} / {{ last }}</p>
    <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
      Previous schedules</button
    ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
      Next schedules
    </button>
  </nav>
  <section v-if="selected" class="panel mt-5" aria-labelledby="start-heading">
    <h2 id="start-heading" tabindex="-1" class="text-xl font-semibold">
      {{ selected.active_attempt_id ? 'Resume' : 'Start' }} {{ selected.title }}
    </h2>
    <div class="my-4 grid gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4 md:grid-cols-2">
      <p><span class="font-semibold">Examination:</span> {{ selected.code }} · {{ selected.title }}</p>
      <p>
        <span class="font-semibold">Duration:</span> {{ formatDuration(selected.duration_seconds) }}
        (server-controlled)
      </p>
      <p>
        <span class="font-semibold">Permitted attempts:</span> {{ selected.attempt_limit }} ·
        {{ selected.attempt_count }} already used
      </p>
      <p><span class="font-semibold">Availability window:</span> {{ showTime(selected.starts_at) }} → {{ showTime(selected.ends_at) }}</p>
      <p class="md:col-span-2">
        <span class="font-semibold">Total marks:</span> shown with the paper once the attempt starts.
      </p>
      <p class="md:col-span-2">
        <span class="font-semibold">Navigation and submission rules:</span> move between questions
        freely; answers save only when acknowledged by the server; auto-submit applies the server
        deadline if you do not submit first; question flags are local to this device.
      </p>
    </div>
    <p class="muted mb-4">
      {{
        selected.active_attempt_id
          ? 'Resuming retains the original order and deadline.'
          : 'Starting allocates an attempt and starts its server-controlled timer.'
      }}
      Leaving the page or disconnecting does not pause the timer. Only acknowledged saves are
      stored; unsent work stays in this tab’s memory.
    </p>
    <label class="mb-4 flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
      <input id="integrity-ack" v-model="acknowledged" type="checkbox" class="mt-1 !w-5" />
      <span>
        I acknowledge the academic integrity notice: this examination is my own unaided work. I will
        not share its content, collude, or impersonate another candidate, and I accept the
        university’s misconduct procedure.
      </span>
    </label>
    <p v-if="startError" role="alert" class="mb-4 text-sm text-red-700">
      {{ startError }} Refresh the schedule before retrying a changed count or window.
    </p>
    <div class="flex flex-wrap gap-3">
      <button class="secondary" :disabled="busy" @click="selected = null">Cancel start</button
      ><button class="primary" :disabled="busy || !acknowledged" @click="start">
        {{
          busy
            ? 'Checking server…'
            : selected.active_attempt_id
              ? 'Confirm resume'
              : 'Confirm start'
        }}
      </button>
    </div>
  </section>
</template>
