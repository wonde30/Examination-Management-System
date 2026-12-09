<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import type { Receipt } from '../lib/delivery'
import DataState from '../components/DataState.vue'
import AttemptReceipt from '../components/AttemptReceipt.vue'
const rows = ref<Receipt[]>([]),
  loading = ref(true),
  error = ref(''),
  page = ref(1),
  last = ref(1)
let generation = 0
async function load(next = page.value) {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Receipt[]>>('/student/attempts', {
        params: { page: next, per_page: 20 },
      })
    ).data
    if (request !== generation) return
    rows.value = r.data
    page.value = next
    last.value = r.meta.pagination?.last_page ?? 1
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
onMounted(() => load())
onBeforeUnmount(() => generation++)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Own attempt receipts</p>
      <h1 tabindex="-1">My attempt history</h1>
      <p class="muted mt-2">
        Closed attempts show receipts only. Retakes require a fresh, deliberate start from the
        examination list.
      </p>
    </div>
    <RouterLink class="secondary" to="/student/examinations">My examinations</RouterLink>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><div class="space-y-4">
      <div v-for="row in rows" :key="row.id">
        <AttemptReceipt :receipt="row" /><RouterLink
          class="secondary mt-3"
          :to="`/student/attempts/${row.id}`"
          >{{ row.status === 'in_progress' ? 'Open own attempt' : 'View server receipt' }} #{{
            row.id
          }}</RouterLink
        >
      </div>
    </div></DataState
  >
  <nav aria-label="Attempt history pagination" class="my-5 flex gap-3">
    <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
      Previous attempts</button
    ><span class="self-center text-xs">{{ page }} / {{ last }}</span
    ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
      Next attempts
    </button>
  </nav>
</template>
