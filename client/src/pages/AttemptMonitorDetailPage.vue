<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import type { Receipt } from '../lib/delivery'
import { showTime } from '../lib/examinations'
import DataState from '../components/DataState.vue'
interface StaffReceipt extends Receipt {
  student: { id: number; student_number: string; name: string } | null
  capabilities: { void: boolean }
}
const props = defineProps<{ examId: number }>(),
  rows = ref<StaffReceipt[]>([]),
  loading = ref(true),
  error = ref(''),
  page = ref(1),
  last = ref(1),
  total = ref(0),
  auto = ref(true),
  refreshing = ref(false),
  lastRefresh = ref('')
let generation = 0,
  timer: ReturnType<typeof setInterval> | undefined
async function load(next = page.value, quiet = false) {
  if (refreshing.value) return
  const request = ++generation
  refreshing.value = true
  if (!quiet) loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<StaffReceipt[]>>(`/examinations/${props.examId}/attempts`, {
        params: { page: next, per_page: 20 },
      })
    ).data
    if (request !== generation) return
    rows.value = r.data
    page.value = next
    last.value = r.meta.pagination?.last_page ?? 1
    total.value = r.meta.pagination?.total ?? r.data.length
    lastRefresh.value = new Date().toLocaleTimeString()
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) {
      loading.value = false
      refreshing.value = false
    }
  }
}
onMounted(() => {
  void load()
  timer = setInterval(() => {
    if (auto.value && !document.hidden) void load(page.value, true)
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
      <RouterLink to="/monitoring" class="mb-3 inline-block text-sm text-brand-700"
        >← Attempt monitoring</RouterLink
      >
      <h1 tabindex="-1">Examination #{{ examId }} participation</h1>
      <p class="muted mt-2">
        All recorded revisions in this examination. Receipts can include due records awaiting the
        server expiry pass.
      </p>
    </div>
    <button class="secondary" :disabled="refreshing" @click="load()">Refresh attempts</button>
  </div>
  <div class="panel mb-5 flex flex-wrap items-center justify-between gap-4">
    <label class="!mb-0 flex items-center gap-3"
      ><input v-model="auto" type="checkbox" class="!w-5" />Refresh every 30 seconds while
      visible</label
    >
    <p class="muted text-xs">
      {{
        refreshing
          ? 'Refreshing…'
          : lastRefresh
            ? `Last browser refresh: ${lastRefresh}`
            : 'Not refreshed yet'
      }}
    </p>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><section class="panel !p-0">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            Scoped attempt participation receipts
          </caption>
          <thead class="border-b bg-slate-50">
            <tr>
              <th scope="col" class="p-4">Student</th>
              <th scope="col" class="p-4">Attempt</th>
              <th scope="col" class="p-4">Status</th>
              <th scope="col" class="p-4">Deadline</th>
              <th scope="col" class="p-4">Response records</th>
              <th scope="col" class="p-4">Details</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="row in rows" :key="row.id">
              <td class="p-4">
                <template v-if="row.student"
                  ><p class="font-semibold">{{ row.student.name }}</p>
                  <p class="muted text-xs">{{ row.student.student_number }}</p></template
                ><span v-else class="muted">Identity restricted</span>
              </td>
              <td class="p-4">#{{ row.id }} · Attempt {{ row.attempt_no }}</td>
              <td class="p-4">
                {{ row.status
                }}<span v-if="row.deadline_elapsed" class="block text-xs text-amber-800"
                  >Deadline elapsed</span
                >
              </td>
              <td class="whitespace-nowrap p-4">{{ showTime(row.deadline_at) }}</td>
              <td class="p-4">{{ row.saved_response_count }} / {{ row.question_count }}</td>
              <td class="p-4">
                <RouterLink
                  class="secondary whitespace-nowrap"
                  :to="`/monitoring/attempts/${row.id}`"
                  >View attempt #{{ row.id }}</RouterLink
                >
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="muted p-4 text-xs">
        Response-record counts include blank saves and grading aggregates. They are not a score or
        answered-question count.
      </p>
    </section></DataState
  >
  <nav aria-label="Participation pagination" class="my-5 flex flex-wrap items-center gap-3">
    <p class="muted">{{ total }} attempts · {{ page }} / {{ last }}</p>
    <button class="secondary" :disabled="refreshing || page <= 1" @click="load(page - 1)">
      Previous participation page</button
    ><button class="secondary" :disabled="refreshing || page >= last" @click="load(page + 1)">
      Next participation page
    </button>
  </nav>
</template>
