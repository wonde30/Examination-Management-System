<script setup lang="ts">
import { ref, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import { usePagedRows } from '../lib/usePagedRows'
import { recordTime } from '../lib/grading'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
import RecordPager from '../components/RecordPager.vue'
interface Audit {
  id: number
  actor_id: number | null
  action: string
  subject_table: string
  subject_key: string
  request_id: string | null
  created_at: string
  before_data: unknown
  after_data: unknown
  metadata: unknown
}
const { rows, loading, refreshing, error, page, last, total, load } = usePagedRows<Audit>(
  () => '/audit-logs',
)
const selected = ref<Audit | null>(null),
  detailError = ref(''),
  detailBusy = ref(false)
let request = 0
async function open(id: number) {
  const current = ++request
  selected.value = null
  detailBusy.value = true
  detailError.value = ''
  try {
    const d = (await api.get<Envelope<Audit>>(`/audit-logs/${id}`)).data.data
    if (current === request) selected.value = d
  } catch (e) {
    if (current === request) detailError.value = message(e)
  } finally {
    if (current === request) detailBusy.value = false
  }
}
function close() {
  request++
  selected.value = null
  detailError.value = ''
  detailBusy.value = false
}
function refresh(next = page.value) {
  close()
  void load(next)
}
onBeforeUnmount(close)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Accountability</p>
      <h1 tabindex="-1">Audit history</h1>
      <p class="muted mt-2">
        Read-only activity within your current audit scope. Own-actor and unit visibility are
        enforced by the server.
      </p>
    </div>
    <button class="secondary" :disabled="refreshing" @click="refresh()">
      Refresh audit history
    </button>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><section class="panel !p-0">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            Authorized audit events
          </caption>
          <thead class="bg-slate-50">
            <tr>
              <th scope="col" class="p-4">Event</th>
              <th scope="col" class="p-4">Actor</th>
              <th scope="col" class="p-4">Recorded</th>
              <th scope="col" class="p-4">Inspect</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="row in rows" :key="row.id">
              <td class="p-4">
                <p class="font-semibold break-words">{{ row.action }}</p>
                <p class="muted text-xs">Event #{{ row.id }}</p>
              </td>
              <td class="p-4">
                {{ row.actor_id ? `Actor #${row.actor_id}` : 'System / unauthenticated' }}
              </td>
              <td class="whitespace-nowrap p-4">{{ recordTime(row.created_at) }}</td>
              <td class="p-4">
                <button
                  class="secondary whitespace-nowrap"
                  :disabled="detailBusy"
                  @click="open(row.id)"
                >
                  Inspect event #{{ row.id }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section></DataState
  ><RecordPager
    :page="page"
    :last="last"
    :total="total"
    :busy="refreshing"
    @change="refresh($event)"
  />
  <p v-if="detailError" role="alert" class="mt-5 text-sm text-red-700">{{ detailError }}</p>
  <section v-if="selected" aria-label="Audit event details" class="panel mt-5">
    <div class="mb-4 flex flex-wrap justify-between gap-3">
      <h2 class="font-semibold">Event #{{ selected.id }} · {{ selected.action }}</h2>
      <button class="secondary" @click="close">Close event details</button>
    </div>
    <pre
      class="max-h-96 overflow-auto rounded bg-slate-50 p-4 text-xs whitespace-pre-wrap break-words"
      >{{ JSON.stringify(selected, null, 2) }}</pre>
    <p class="muted mt-3 text-xs">
      The audit record is immutable here. Marking feedback and answer content belong in their
      separately authorized workspaces.
    </p>
  </section>
</template>
