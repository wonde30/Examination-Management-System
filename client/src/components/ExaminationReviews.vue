<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import DataState from './DataState.vue'
const props = defineProps<{ revisionId: number }>()
interface Review {
  id: number
  reviewer_id: number
  decision: string
  comments: string | null
  reviewed_at: string
}
const rows = ref<Review[]>([]),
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
      await api.get<Envelope<Review[]>>(`/examination-revisions/${props.revisionId}/reviews`, {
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
  <section class="panel">
    <h2 class="mb-5 text-xl font-semibold">Independent review history</h2>
    <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
      ><ol class="divide-y divide-slate-100">
        <li v-for="r in rows" :key="r.id" class="py-4">
          <p class="text-sm font-semibold">{{ r.decision }} · Reviewer #{{ r.reviewer_id }}</p>
          <p class="muted mt-2 whitespace-pre-wrap break-words">
            {{ r.comments ?? 'No comments recorded' }}
          </p>
          <p class="muted mt-2 text-xs">Review #{{ r.id }} · {{ new Date(r.reviewed_at.replace(' ', 'T') + 'Z').toLocaleString() }}</p>
        </li>
      </ol></DataState
    >
    <nav aria-label="Review pagination" class="mt-5 flex items-center gap-3">
      <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
        Previous reviews</button
      ><span class="text-xs">{{ page }} / {{ last }}</span
      ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
        Next reviews
      </button>
    </nav>
  </section>
</template>
