<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useAuth } from '../stores/auth'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import { showTime, type ExamSummary } from '../lib/examinations'
import DataState from '../components/DataState.vue'
import ReferencePicker from '../components/ReferencePicker.vue'
const auth = useAuth(),
  rows = ref<ExamSummary[]>([]),
  loading = ref(true),
  error = ref(''),
  search = ref(''),
  courseId = ref<number | null>(null),
  page = ref(1),
  last = ref(1),
  total = ref(0)
let generation = 0
// Revalidating from a focus/visibility change repeats the last applied query, not typed filters.
let applied: Record<string, unknown> = { page: 1, per_page: 20 }
async function load(next = 1, silent = false) {
  const request = ++generation
  const params: Record<string, unknown> = { page: next, per_page: 20 }
  if (search.value.trim()) params.search = search.value.trim()
  if (courseId.value) params.course_id = courseId.value
  if (!silent) {
    loading.value = true
    error.value = ''
    applied = params
  }
  try {
    const r = (await api.get<Envelope<ExamSummary[]>>('/examinations', { params: silent ? applied : params }))
      .data
    if (request !== generation) return
    rows.value = r.data
    page.value = Number((silent ? applied : params).page)
    last.value = r.meta.pagination?.last_page ?? 1
    total.value = r.meta.pagination?.total ?? r.data.length
  } catch (e) {
    if (request === generation && !silent) error.value = message(e)
  } finally {
    if (request === generation && !silent) loading.value = false
  }
}
// A revision published by another officer or tab changes latest_revision.status on the server.
function revalidate() {
  if (!document.hidden) void load(page.value, true)
}
onMounted(() => {
  void load()
  window.addEventListener('focus', revalidate)
  document.addEventListener('visibilitychange', revalidate)
})
onBeforeUnmount(() => {
  generation++
  window.removeEventListener('focus', revalidate)
  document.removeEventListener('visibilitychange', revalidate)
})
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Examination preparation</p>
      <h1 tabindex="-1">Examinations</h1>
      <p class="muted mt-2">
        Prepare, independently review and release versioned examination papers.
      </p>
    </div>
    <div class="flex flex-wrap gap-3">
      <RouterLink
        v-if="auth.can('exam_configuration.view')"
        class="secondary"
        to="/examination-configuration"
        >Configuration</RouterLink
      ><RouterLink v-if="auth.can('examinations.manage')" class="primary" to="/examinations/create"
        >Create examination</RouterLink
      >
    </div>
  </div>
  <form class="panel mb-5 flex flex-wrap items-end gap-3" @submit.prevent="load()">
    <div class="min-w-40 flex-1">
      <label for="examination-search">Search code or title</label
      ><input id="examination-search" v-model="search" type="search" maxlength="200" />
    </div>
    <div class="min-w-48 flex-1">
      <label for="examination-course">Filter by course</label>
      <ReferencePicker
        id="examination-course"
        source="courses"
        permission="courses.view"
        :model-value="courseId"
        @update:model-value="courseId = $event"
      />
    </div>
    <button class="secondary" :disabled="loading">Apply filters</button>
  </form>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load(page)"
    ><div class="space-y-4">
      <article
        v-for="exam in rows"
        :key="exam.id"
        class="panel flex flex-wrap items-center justify-between gap-4"
      >
        <div class="min-w-0 flex-1">
          <p class="eyebrow">{{ exam.code }} · #{{ exam.id }}</p>
          <h2 class="break-words text-lg font-semibold">
            {{ exam.latest_revision?.title ?? 'No revision available' }}
          </h2>
          <p class="muted mt-2">
            Revision {{ exam.latest_revision?.revision_no ?? '—' }} ·
            {{ exam.latest_revision?.status ?? 'unavailable' }} · Offering #{{
              exam.course_offering_id
            }}
          </p>
          <p v-if="exam.latest_revision" class="muted text-xs">
            {{ showTime(exam.latest_revision.starts_at) }} →
            {{ showTime(exam.latest_revision.ends_at) }}
          </p>
        </div>
        <RouterLink class="secondary" :to="`/examinations/${exam.id}`"
          >Open examination #{{ exam.id }}</RouterLink
        >
      </article>
    </div></DataState
  >
  <nav
    aria-label="Examination pagination"
    class="my-5 flex flex-wrap items-center justify-between gap-3"
  >
    <p class="muted">{{ total }} examinations · Page {{ page }} / {{ last }}</p>
    <div class="flex gap-2">
      <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
        Previous</button
      ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
        Next
      </button>
    </div>
  </nav>
</template>
