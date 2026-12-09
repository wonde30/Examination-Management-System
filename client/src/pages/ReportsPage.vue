<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'
import { Download, FileText } from '@lucide/vue'
import { api, message, exportMessage } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope, Option } from '../types'
import DataState from '../components/DataState.vue'
const auth = useAuth(),
  exams = ref<Option[]>([]),
  selected = ref<number | null>(null),
  kind = ref('schedule'),
  rows = ref<Record<string, unknown>[]>([]),
  loading = ref(false),
  error = ref(''),
  exporting = ref(false),
  loaded = ref(false),
  page = ref(1),
  last = ref(1),
  examPage = ref(1),
  examLast = ref(1),
  optionsLoading = ref(false)
let reportGeneration = 0,
  optionGeneration = 0,
  active = true
const kinds = computed(() =>
  [
    { id: 'schedule', label: 'Schedule', cap: 'reports.view', extra: '' },
    { id: 'participation', label: 'Participation', cap: 'reports.view', extra: '' },
    { id: 'history', label: 'Paper history', cap: 'reports.view', extra: '' },
    { id: 'answers', label: 'Submitted answers', cap: 'reports.answers', extra: 'grading.view' },
    { id: 'results', label: 'Published results', cap: 'reports.results', extra: 'results.view' },
  ].filter((k) => auth.can(k.cap) && (!k.extra || auth.can(k.extra))),
)
const columns = computed(() => (rows.value.length ? Object.keys(rows.value[0]!) : []))
function display(v: unknown) {
  return v === null ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v)
}
async function options() {
  const request = ++optionGeneration
  optionsLoading.value = true
  selected.value = null
  exams.value = []
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Option[]>>('/report-examinations', {
        params: { page: examPage.value, per_page: 100 },
      })
    ).data
    if (!active || request !== optionGeneration) return
    exams.value = r.data
    examLast.value = r.meta.pagination?.last_page ?? 1
    selected.value = exams.value[0]?.id ?? null
    kind.value = kinds.value[0]?.id ?? 'schedule'
  } catch (e) {
    if (active && request === optionGeneration) error.value = message(e)
  } finally {
    if (active && request === optionGeneration) optionsLoading.value = false
  }
}
async function load(reset = false) {
  if (!selected.value || optionsLoading.value) return
  const request = ++reportGeneration
  if (reset) page.value = 1
  loading.value = true
  error.value = ''
  rows.value = []
  loaded.value = false
  try {
    const r = (
      await api.get<Envelope<Record<string, unknown>[]>>(
        `/reports/examinations/${selected.value}/${kind.value}`,
        { params: { page: page.value } },
      )
    ).data
    if (!active || request !== reportGeneration) return
    rows.value = r.data
    last.value = r.meta.pagination?.last_page ?? 1
    loaded.value = true
  } catch (e) {
    if (active && request === reportGeneration) error.value = message(e)
  } finally {
    if (active && request === reportGeneration) loading.value = false
  }
}
async function download(format: 'csv' | 'xlsx' | 'pdf') {
  if (!selected.value || exporting.value || !loaded.value) return
  const request = reportGeneration,
    examination = selected.value,
    reportKind = kind.value
  exporting.value = true
  error.value = ''
  try {
    const r = await api.get<Blob>(
      `/reports/examinations/${examination}/${reportKind}/export/${format}`,
      { responseType: 'blob' },
    )
    if (!active || request !== reportGeneration) return
    const url = URL.createObjectURL(r.data),
      a = document.createElement('a')
    a.href = url
    a.download = `examination-${examination}-${reportKind}.${format}`
    a.click()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (e) {
    const detail = await exportMessage(e)
    if (active && request === reportGeneration) error.value = detail
  } finally {
    exporting.value = false
  }
}
onMounted(options)
async function retry() {
  if (selected.value === null) await options()
  else await load()
}
onBeforeUnmount(() => {
  active = false
  reportGeneration++
  optionGeneration++
})
function changePage(delta: number) {
  page.value += delta
  void load()
}
function resetSelection() {
  reportGeneration++
  loading.value = false
  error.value = ''
  loaded.value = false
  rows.value = []
  page.value = 1
  last.value = 1
}
function changeOptions(delta: number) {
  examPage.value += delta
  resetSelection()
  void options()
}
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Evidence & records</p>
      <h1 tabindex="-1">Reports & exports</h1>
      <p class="muted mt-2">Read and export the same server-authorized examination scope.</p>
    </div>
  </div>
  <form
    class="panel mb-6 grid items-end gap-4 md:grid-cols-[1fr_1fr_auto]"
    @submit.prevent="load(true)"
  >
    <div>
      <label for="report-exam">Examination</label
      ><select
        id="report-exam"
        v-model="selected"
        required
        :disabled="optionsLoading"
        @change="resetSelection"
      >
        <option v-if="!exams.length" :value="null">No authorized examinations</option>
        <option v-for="exam in exams" :key="exam.id" :value="exam.id">{{ exam.code }}</option>
      </select>
      <div v-if="examLast > 1" class="mt-2 flex gap-3 text-xs">
        <button
          type="button"
          :disabled="optionsLoading || examPage <= 1"
          @click="changeOptions(-1)"
        >
          Previous options</button
        ><span>{{ examPage }}/{{ examLast }}</span
        ><button
          type="button"
          :disabled="optionsLoading || examPage >= examLast"
          @click="changeOptions(1)"
        >
          Next options
        </button>
      </div>
    </div>
    <div>
      <label for="report-kind">Report type</label
      ><select id="report-kind" v-model="kind" @change="resetSelection">
        <option v-for="k in kinds" :key="k.id" :value="k.id">{{ k.label }}</option>
      </select>
    </div>
    <button class="primary" :disabled="loading || optionsLoading || !selected">
      <FileText :size="16" />Load report
    </button>
  </form>
  <DataState
    :loading="loading || optionsLoading"
    :error="error"
    :empty="loaded && !rows.length"
    @retry="retry"
    ><div v-if="loaded" class="panel !p-0">
      <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 p-5">
        <h2 class="font-semibold">Authorized report records</h2>
        <div v-if="auth.can('reports.export')" class="flex gap-2">
          <button
            v-for="format in ['csv', 'xlsx', 'pdf'] as const"
            :key="format"
            class="secondary uppercase"
            :disabled="exporting"
            @click="download(format)"
          >
            <Download :size="14" />{{ format }}
          </button>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            {{
              kind
            }}
            records for selected examination
          </caption>
          <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
              <th v-for="col in columns" :key="col" scope="col" class="whitespace-nowrap px-5 py-3">
                {{ col.replaceAll('_', ' ') }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-t border-slate-100">
              <td
                v-for="col in columns"
                :key="col"
                class="max-w-80 whitespace-pre-wrap break-words px-5 py-4 align-top"
              >
                {{ display(row[col]) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="flex items-center justify-between border-t border-slate-100 p-5">
        <button class="secondary" :disabled="page <= 1" @click="changePage(-1)">Previous</button
        ><span class="muted">Page {{ page }} of {{ last }}</span
        ><button class="secondary" :disabled="page >= last" @click="changePage(1)">Next</button>
      </div>
    </div>
    <div v-else class="panel">
      <p class="muted">Select an examination and report type to load real records.</p>
    </div></DataState
  >
  <p class="muted mt-5 text-xs">
    Exports contain the full authorized report within documented limits. Large answer text requires
    CSV or XLSX; PDF is never silently truncated.
  </p>
</template>
