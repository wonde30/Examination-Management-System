<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
import RecoveryVerification from '../components/RecoveryVerification.vue'
const selected = ref<number | null>(null)
interface Run {
  id: number
  operation: string
  status: string
  started_at: string
  completed_at: string | null
}
const rows = ref<Run[]>([]),
  loading = ref(true),
  error = ref(''),
  page = ref(1),
  last = ref(1)
async function load() {
  loading.value = true
  error.value = ''
  try {
    const r = (await api.get<Envelope<Run[]>>('/backup-runs', { params: { page: page.value } }))
      .data
    rows.value = r.data
    last.value = r.meta.pagination?.last_page ?? 1
  } catch (e) {
    error.value = message(e)
  } finally {
    loading.value = false
  }
}
onMounted(load)
function changePage(delta: number) {
  page.value += delta
  void load()
}
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Protected operations</p>
      <h1 tabindex="-1">Recovery records</h1>
      <p class="muted mt-2">Metadata from actual native backups and isolated restore operations.</p>
    </div>
  </div>
  <div class="panel mb-6">
    <h2 class="font-semibold">Recovery execution stays in the trusted server console</h2>
    <p class="muted mt-3">
      No public backup download or operational-database restore endpoint is exposed. Follow the
      server's Batch 7 recovery guide. Restore targets must be separate, pre-created, empty schemas.
    </p>
  </div>
  <RecoveryVerification v-if="selected !== null" :run-id="selected" />
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load"
    ><div class="panel overflow-x-auto">
      <table class="w-full text-left text-sm">
        <caption class="sr-only">
          Backup and isolated restore run metadata
        </caption>
        <thead>
          <tr>
            <th class="p-3" scope="col">Run</th>
            <th class="p-3" scope="col">Operation</th>
            <th class="p-3" scope="col">Status</th>
            <th class="p-3" scope="col">Started</th>
            <th class="p-3" scope="col">Completed</th>
            <th class="p-3" scope="col">Verification</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id" class="border-t border-slate-100">
            <td class="p-3">{{ r.id }}</td>
            <td class="p-3 capitalize">{{ r.operation }}</td>
            <td class="p-3 font-medium">{{ r.status }}</td>
            <td class="p-3">{{ r.started_at ? new Date(r.started_at.replace(' ', 'T') + 'Z').toLocaleString() : '—' }}</td>
            <td class="p-3">{{ r.completed_at ? new Date(r.completed_at.replace(' ', 'T') + 'Z').toLocaleString() : 'In progress' }}</td>
            <td class="p-3">
              <button
                v-if="r.operation === 'restore'"
                class="secondary"
                :aria-label="'View verification for run ' + r.id"
                @click="selected = r.id"
              >
                View verification</button
              ><span v-else class="muted">Backup snapshot</span>
            </td>
          </tr>
        </tbody>
      </table>
      <div class="mt-4 flex justify-between">
        <button class="secondary" :disabled="page <= 1" @click="changePage(-1)">Previous</button
        ><span class="muted">{{ page }} / {{ last }}</span
        ><button class="secondary" :disabled="page >= last" @click="changePage(1)">Next</button>
      </div>
    </div></DataState
  >
</template>
