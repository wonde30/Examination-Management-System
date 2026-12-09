<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import { label, type RecordRow } from '../academic'
const props = defineProps<{
  id: string
  source: string
  permission: string
  modelValue: number | null
  required?: boolean
  disabled?: boolean
  filters?: Record<string, string | number>
}>()
const emit = defineEmits<{ 'update:modelValue': [number | null] }>()
const auth = useAuth(),
  rows = ref<RecordRow[]>([]),
  selected = ref<RecordRow | null>(null),
  search = ref(''),
  page = ref(1),
  last = ref(1),
  busy = ref(false),
  error = ref('')
let generation = 0
const searchable = [
  'academic-units',
  'programs',
  'academic-years',
  'semesters',
  'courses',
  'sections',
  'students',
  'instructors',
  'users',
].includes(props.source)
async function load(next = 1) {
  const request = ++generation
  if (!auth.can(props.permission)) {
    error.value = 'Your account needs permission to read this reference list.'
    return
  }
  busy.value = true
  error.value = ''
  try {
    const params: Record<string, unknown> = { ...props.filters, page: next, per_page: 20 }
    if (searchable && search.value.trim()) params.search = search.value.trim()
    const r = (await api.get<Envelope<RecordRow[]>>('/' + props.source, { params })).data
    if (request !== generation) return
    rows.value = r.data
    page.value = next
    last.value = r.meta.pagination?.last_page ?? 1
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) busy.value = false
  }
}
async function resolve() {
  const value = props.modelValue
  if (!value) {
    selected.value = null
    return
  }
  const found = rows.value.find((r) => r.id === value)
  if (found) {
    selected.value = found
    return
  }
  if (!auth.can(props.permission)) return
  // Unit and question-type reference lists have no individual GET route.
  if (
    ['academic-unit-types', 'question-types', 'question-categories', 'examination-types'].includes(
      props.source,
    )
  )
    return
  try {
    const r = (await api.get<Envelope<RecordRow>>(`/${props.source}/${value}`)).data.data
    if (props.modelValue === value)
      selected.value =
        props.source === 'grading-scales' ? (r as unknown as { scale: RecordRow }).scale : r
  } catch {
    if (props.modelValue === value) selected.value = null
  }
}
watch(() => props.modelValue, resolve)
watch(
  () => props.filters,
  () => load(1),
  { deep: true },
)
onMounted(async () => {
  await load()
  await resolve()
})
onBeforeUnmount(() => {
  generation++
})
</script>
<template>
  <div class="space-y-2">
    <select
      :id="id"
      :value="modelValue ?? ''"
      :required="required"
      :disabled="disabled || busy || !!error"
      @change="
        emit(
          'update:modelValue',
          ($event.target as HTMLSelectElement).value
            ? Number(($event.target as HTMLSelectElement).value)
            : null,
        )
      "
    >
      <option value="">Select a record</option>
      <option v-if="modelValue && !rows.some((r) => r.id === modelValue)" :value="modelValue">
        {{ selected ? label(selected) : `Selected record #${modelValue}` }}
      </option>
      <option v-for="row in rows" :key="row.id" :value="row.id">{{ label(row) }}</option>
    </select>
    <div v-if="!disabled && auth.can(permission)" class="flex flex-wrap items-center gap-2">
      <input
        v-if="searchable"
        v-model="search"
        :aria-label="`Search ${source}`"
        class="min-w-0 !w-32 flex-1"
        maxlength="200"
        placeholder="Search records"
        :disabled="busy"
        @keydown.enter.prevent="load(1)"
      />
      <button
        v-if="searchable"
        type="button"
        class="secondary !px-2 !py-1.5 !text-xs"
        :disabled="busy"
        @click="load(1)"
      >
        Find
      </button>
      <button
        type="button"
        class="secondary !px-2 !py-1.5 !text-xs"
        :disabled="busy || page <= 1"
        :aria-label="`Previous ${source} options`"
        @click="load(page - 1)"
      >
        ‹
      </button>
      <span class="text-xs text-slate-500">{{ page }} / {{ last }}</span>
      <button
        type="button"
        class="secondary !px-2 !py-1.5 !text-xs"
        :disabled="busy || page >= last"
        :aria-label="`Next ${source} options`"
        @click="load(page + 1)"
      >
        ›
      </button>
    </div>
    <p v-if="busy" role="status" class="text-xs text-slate-500">Loading options…</p>
    <p v-if="error" role="alert" class="text-xs text-red-700">
      {{ error }} <button type="button" class="underline" @click="load(page)">Retry</button>
    </p>
    <p v-else-if="!busy && !rows.length" class="text-xs text-slate-500">
      No matching records. Create the prerequisite first or adjust the search.
    </p>
  </div>
</template>
