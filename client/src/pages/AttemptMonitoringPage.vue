<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
interface MonitorExam {
  id: number
  code: string
  course_offering_id: number
  latest_revision: { title: string; status: string; revision_no: number } | null
}
const rows = ref<MonitorExam[]>([]),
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
      await api.get<Envelope<MonitorExam[]>>('/attempt-examinations', {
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
      <p class="eyebrow">Staff participation workspace</p>
      <h1 tabindex="-1">Attempt monitoring</h1>
      <p class="muted mt-2">
        Examinations within your monitoring scope. This workspace does not reveal answer scripts,
        keys or grades.
      </p>
    </div>
    <button class="secondary" :disabled="loading" @click="load()">Refresh monitoring list</button>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><div class="space-y-4">
      <article
        v-for="row in rows"
        :key="row.id"
        class="panel flex flex-wrap items-center justify-between gap-4"
      >
        <div>
          <p class="eyebrow">{{ row.code }} · #{{ row.id }}</p>
          <h2 class="break-words text-lg font-semibold">
            {{ row.latest_revision?.title ?? 'No revision' }}
          </h2>
          <p class="muted mt-2">
            Offering #{{ row.course_offering_id }} · Latest revision
            {{ row.latest_revision?.revision_no ?? '—' }} ·
            {{ row.latest_revision?.status ?? 'unavailable' }}
          </p>
        </div>
        <RouterLink class="secondary" :to="`/monitoring/examinations/${row.id}`"
          >Monitor examination #{{ row.id }}</RouterLink
        >
      </article>
    </div></DataState
  >
  <nav aria-label="Monitoring examination pagination" class="my-5 flex gap-3">
    <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
      Previous monitoring page</button
    ><span class="self-center text-xs">{{ page }} / {{ last }}</span
    ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
      Next monitoring page
    </button>
  </nav>
</template>
