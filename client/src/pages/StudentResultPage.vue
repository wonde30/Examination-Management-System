<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import { responseStatus, type PublishedResult } from '../lib/grading'
import type { Envelope } from '../types'
import { recordTime as showTime } from '../lib/grading'
import DataState from '../components/DataState.vue'
import ResultTotals from '../components/ResultTotals.vue'
const props = defineProps<{ resultId: number }>()
const result = ref<PublishedResult | null>(null),
  loading = ref(true),
  refreshing = ref(false),
  error = ref(''),
  update = ref('')
let active = true,
  generation = 0,
  timer: ReturnType<typeof setInterval> | undefined
async function load(quiet = false) {
  if (!active || refreshing.value) return
  const request = ++generation
  refreshing.value = true
  if (!quiet) {
    loading.value = true
    result.value = null
  }
  error.value = ''
  try {
    const d = (await api.get<Envelope<PublishedResult>>(`/student/results/${props.resultId}`)).data
      .data
    if (!active || request !== generation) return
    if (result.value && result.value.version_no !== d.version_no)
      update.value = 'A newly published version is now displayed.'
    result.value = d
  } catch (e) {
    if (active && request === generation) {
      result.value = null
      update.value = ''
      error.value =
        responseStatus(e) === 404
          ? 'This result has no currently available publication for your account. It may have been revoked or is outside your access.'
          : message(e)
    }
  } finally {
    if (active && request === generation) {
      loading.value = false
      refreshing.value = false
    }
  }
}
function visible() {
  if (!document.hidden) void load(true)
}
onMounted(() => {
  void load()
  timer = setInterval(visible, 30000)
  document.addEventListener('visibilitychange', visible)
})
onBeforeUnmount(() => {
  active = false
  generation++
  result.value = null
  if (timer) clearInterval(timer)
  document.removeEventListener('visibilitychange', visible)
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/student/results" class="mb-3 inline-block text-sm text-brand-700"
        >← My published results</RouterLink
      >
      <p class="eyebrow">{{ result?.examination_code ?? 'My examination record' }}</p>
      <h1 tabindex="-1">{{ result?.title ?? 'Published result' }}</h1>
    </div>
    <button class="secondary" :disabled="refreshing" @click="load()">Refresh result</button>
  </div>
  <p v-if="update" role="status" class="mb-5 rounded bg-brand-50 p-4 text-sm text-brand-700">
    {{ update }}
  </p>
  <DataState :loading="loading" :error="error" @retry="load()"
    ><template v-if="result"
      ><section class="panel mb-5">
        <p class="font-semibold">
          Published result · Attempt {{ result.attempt_no }} · Version {{ result.version_no }}
        </p>
        <p class="muted mt-2">Published {{ showTime(result.published_at) }}</p>
      </section>
      <ResultTotals :result="result" />
      <p class="muted mt-5 text-xs">
        This screen checks the active publication every 30 seconds while visible and when you return
        to the tab. Unpublished corrections, answer scripts, keys, marking feedback and review
        comments are not included. Publication availability is verified on each request.
      </p></template
    ></DataState
  >
</template>
