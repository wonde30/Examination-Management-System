<script setup lang="ts">
import { ref, watch } from 'vue'
import { ShieldCheck, RefreshCw } from '@lucide/vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import DataState from './DataState.vue'
interface Verification {
  status: 'passed' | 'failed' | 'not_checked' | 'unavailable' | 'not_applicable'
  checked_at?: string
  table_count?: number
  row_count?: number
  mismatch_count?: number
  integrity_failure_count?: number
}
const props = defineProps<{ runId: number }>()
const proof = ref<Verification | null>(null),
  loading = ref(false),
  error = ref('')
let generation = 0
async function load() {
  const current = ++generation,
    id = props.runId
  loading.value = true
  error.value = ''
  proof.value = null
  try {
    const response = (await api.get<Envelope<Verification>>(`/backup-runs/${id}/verification`)).data
    if (current === generation) proof.value = response.data
  } catch (e) {
    if (current === generation) error.value = message(e)
  } finally {
    if (current === generation) loading.value = false
  }
}
watch(
  () => props.runId,
  () => {
    void load()
  },
  { immediate: true },
)
const messages = {
  passed:
    'Restored schema and table rows matched the signed backup snapshot at the recorded check time.',
  failed:
    'The latest check found a schema, data or integrity mismatch. Keep this target isolated and investigate.',
  not_checked:
    'No verification result is recorded. A legacy backup may have no signed manifest. Run the trusted console verification command for supported backups.',
  unavailable:
    'Verification evidence could not be validated. Ask an authorized operator to investigate.',
  not_applicable: 'Row verification applies to isolated restore operations.',
}
</script>
<template>
  <section class="panel mb-6" aria-labelledby="verification-heading">
    <div class="flex items-center justify-between gap-3">
      <h2 id="verification-heading" class="font-semibold flex items-center gap-2">
        <ShieldCheck :size="18" />Restore verification: run {{ runId }}
      </h2>
      <button class="secondary" :disabled="loading" @click="load">
        <RefreshCw :size="15" />Refresh verification
      </button>
    </div>
    <DataState :loading="loading" :error="error" :empty="false" @retry="load">
      <div v-if="proof" class="mt-5" role="status">
        <p
          class="font-semibold capitalize"
          :class="
            proof.status === 'passed'
              ? 'text-emerald-800'
              : proof.status === 'failed'
                ? 'text-red-800'
                : 'text-slate-700'
          "
        >
          {{ proof.status.replaceAll('_', ' ') }}
        </p>
        <p class="muted mt-2">{{ messages[proof.status] }}</p>
        <dl v-if="proof.checked_at" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <dt class="muted text-xs">Checked (UTC)</dt>
            <dd class="mt-1 break-words">{{ proof.checked_at }}</dd>
          </div>
          <div>
            <dt class="muted text-xs">Tables checked</dt>
            <dd class="mt-1">{{ proof.table_count ?? 'Unavailable' }}</dd>
          </div>
          <div>
            <dt class="muted text-xs">Snapshot rows</dt>
            <dd class="mt-1">{{ proof.row_count ?? 'Unavailable' }}</dd>
          </div>
          <div>
            <dt class="muted text-xs">Mismatched tables</dt>
            <dd class="mt-1">{{ proof.mismatch_count ?? 'Unavailable' }}</dd>
          </div>
        </dl>
        <p v-if="proof.integrity_failure_count" class="mt-4 font-medium text-red-800">
          Constraint violations: {{ proof.integrity_failure_count }}
        </p>
        <p class="muted mt-5 text-xs">
          This result is evidence from a specific check. It does not authorize production cutover or
          guarantee the target has remained unchanged.
        </p>
      </div>
    </DataState>
  </section>
</template>
