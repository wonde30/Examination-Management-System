<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { computed, onMounted, onBeforeUnmount, ref, nextTick } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import axios from 'axios'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import { resources, initial, payload, fieldLabel, type RecordRow, type Value } from '../academic'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
import ReferencePicker from '../components/ReferencePicker.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
const props = defineProps<{ resourceKey: string }>()
const resource = resources.find((r) => r.key === props.resourceKey)!
const auth = useAuth(),
  rows = ref<RecordRow[]>([]),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  page = ref(1),
  last = ref(1),
  total = ref(0),
  perPage = ref(20),
  search = ref(''),
  direction = ref('asc'),
  filters = ref<Record<string, string>>({})
const editing = ref(false),
  selected = ref<RecordRow | undefined>(),
  values = ref<Record<string, Value>>({}),
  saveError = ref(''),
  fieldErrors = ref<Record<string, string[]>>({}),
  busy = ref(false),
  dirty = ref(false),
  deleting = ref(false),
  pendingDiscard = ref(false)
let generation = 0,
  pendingDiscardCallback: (() => void) | null = null
const canCreate = computed(() =>
  auth.can(resource.permission + '.manage', resource.globalCreate ? 'global' : undefined),
)
const writable = computed(() =>
  selected.value ? selected.value.capabilities?.update === true : canCreate.value,
)
const fields = computed(() => resource.fields.filter((f) => !(selected.value && f.immutable)))
const missing = computed(() =>
  fields.value.filter((f) => f.permission && !auth.can(f.permission)).map((f) => f.label),
)
async function load(next = page.value) {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const params: Record<string, unknown> = {
      page: next,
      per_page: perPage.value,
      direction: direction.value,
    }
    if (resource.search && search.value.trim()) params.search = search.value.trim()
    for (const [k, v] of Object.entries(filters.value)) if (v !== '') params[k] = v
    const r = (await api.get<Envelope<RecordRow[]>>('/' + resource.key, { params })).data
    if (request !== generation) return
    rows.value = r.data
    page.value = r.meta.pagination?.current_page ?? next
    last.value = r.meta.pagination?.last_page ?? 1
    total.value = r.meta.pagination?.total ?? r.data.length
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
function referenceChange(key: string, value: number | null) {
  values.value[key] = value
  dirty.value = writable.value
}
function discard(callback?: () => void) {
  if (!dirty.value) { callback?.(); return true }
  pendingDiscardCallback = callback ?? null
  pendingDiscard.value = true
  return false
}
function confirmDiscard() {
  pendingDiscard.value = false
  dirty.value = false
  pendingDiscardCallback?.()
  pendingDiscardCallback = null
}
function cancelDiscard() {
  pendingDiscard.value = false
  pendingDiscardCallback = null
}
async function open(row?: RecordRow) {
  if (!discard(() => _openRow(row))) return
  await _openRow(row)
}
async function _openRow(row?: RecordRow) {
  selected.value = row
  values.value = initial(resource, row)
  editing.value = true
  deleting.value = false
  saveError.value = ''
  fieldErrors.value = {}
  dirty.value = false
  await nextTick()
  document.querySelector<HTMLElement>('#record-editor h2')?.focus()
  document.getElementById('record-editor')?.scrollIntoView({ block: 'start' })
}
function close() {
  if (busy.value) return
  discard(() => { editing.value = false; dirty.value = false })
}
async function save() {
  if (busy.value || !writable.value || missing.value.length) return
  busy.value = true
  saveError.value = ''
  fieldErrors.value = {}
  success.value = ''
  try {
    const body = payload(resource, values.value, !!selected.value)
    if (selected.value) await api.patch(`/${resource.key}/${selected.value.id}`, body)
    else await api.post('/' + resource.key, body)
    dirty.value = false
    editing.value = false
    success.value = selected.value ? 'Record updated.' : 'Record created.'
    await load()
  } catch (e) {
    saveError.value = message(e)
    if (axios.isAxiosError<Envelope<never>>(e)) fieldErrors.value = e.response?.data.errors ?? {}
  } finally {
    busy.value = false
  }
}
async function remove() {
  if (!selected.value?.capabilities?.delete || busy.value) return
  busy.value = true
  saveError.value = ''
  try {
    await api.delete(`/${resource.key}/${selected.value.id}`)
    dirty.value = false
    editing.value = false
    deleting.value = false
    success.value = 'Unused record removed.'
    await load(1)
  } catch (e) {
    saveError.value = message(e)
  } finally {
    busy.value = false
  }
}
function beforeUnload(e: BeforeUnloadEvent) {
  if (dirty.value) {
    e.preventDefault()
    e.returnValue = ''
  }
}
onMounted(() => {
  void load()
  window.addEventListener('beforeunload', beforeUnload)
})
onBeforeUnmount(() => {
  generation++
  window.removeEventListener('beforeunload', beforeUnload)
})
onBeforeRouteLeave((to) => securityRedirect(to, auth.user) || (!busy.value && (!dirty.value || (() => { pendingDiscard.value = true; pendingDiscardCallback = null; return false })())))
function cell(row: RecordRow, key: string) {
  return (row.references as Record<string, string> | undefined)?.[key] ?? display(row[key])
}
function numberValue(key: string): number | null {
  return typeof values.value[key] === 'number' ? (values.value[key] as number) : null
}
function display(value: unknown) {
  return typeof value === 'boolean'
    ? value
      ? 'Active'
      : 'Inactive'
    : value == null
      ? '—'
      : String(value)
}
interface RosterImportSummary {
  imported: number[]
  skipped: number[]
  errors: { row: number; error: string }[]
}
const importing = ref(false),
  importOffering = ref<number | null>(null),
  importBusy = ref(false),
  importError = ref(''),
  importSummary = ref<RosterImportSummary | null>(null),
  rosterFile = ref<File | null>(null)
const canImport = computed(
  () => resource.key === 'course-enrollments' && auth.can('course_enrollments.manage'),
)
function openImport() {
  importOffering.value = null
  importSummary.value = null
  importError.value = ''
  rosterFile.value = null
  importing.value = true
}
function closeImport() {
  if (importBusy.value) return
  importing.value = false
}
function pickRoster(event: Event) {
  const files = (event.target as HTMLInputElement).files
  rosterFile.value = files && files[0] ? files[0] : null
}
async function importRoster() {
  if (importBusy.value || !importOffering.value || !rosterFile.value) return
  importBusy.value = true
  importError.value = ''
  try {
    const body = new FormData()
    body.append('file', rosterFile.value)
    importSummary.value = (
      await api.post<Envelope<RosterImportSummary>>(
        `/course-offerings/${importOffering.value}/enrollments/import`,
        body,
      )
    ).data.data
    importing.value = false
    success.value = 'Roster import processed.'
    await load(1)
  } catch (e) {
    importError.value = message(e)
  } finally {
    importBusy.value = false
  }
}
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink :to="`/${resource.group}`" class="mb-3 inline-block text-sm text-brand-700"
        >←
        {{
          resource.group === 'academic'
            ? 'Academic administration'
            : resource.group === 'profiles'
              ? 'Accounts & profiles'
              : 'Admissions & enrollments'
        }}</RouterLink
      >
      <h1 tabindex="-1">{{ resource.title }}</h1>
      <p class="muted mt-2">{{ resource.description }}</p>
    </div>
    <button v-if="canCreate" class="primary" :disabled="busy" @click="open()">
      Create {{ resource.singular }}
    </button>
    <button v-if="canImport" class="secondary" :disabled="busy || importBusy" @click="openImport">
      Import CSV roster
    </button>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="pendingDiscard"
    title="Discard unsaved changes?"
    message="You have unsaved changes to this record. They will be lost if you proceed."
    confirm-label="Discard changes"
    danger
    @confirm="confirmDiscard"
    @cancel="cancelDiscard"
  />
  <section
    v-if="importing"
    id="roster-import"
    class="panel scroll-mt-24"
    aria-labelledby="roster-heading"
  >
    <div class="mb-5 flex items-start justify-between gap-3">
      <div>
        <p class="eyebrow">Course enrollments</p>
        <h2 id="roster-heading" tabindex="-1" class="text-xl font-semibold">Import CSV roster</h2>
      </div>
      <button class="secondary" :disabled="importBusy" @click="closeImport">Close</button>
    </div>
    <p v-if="importError" role="alert" class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
      {{ importError }}
    </p>
    <form id="roster-import-form" @submit.prevent="importRoster">
      <fieldset :disabled="importBusy" class="grid gap-5 md:grid-cols-2">
        <div>
          <label for="roster-offering">Course offering *</label
          ><ReferencePicker
            id="roster-offering"
            source="course-offerings"
            permission="course_offerings.view"
            :model-value="importOffering"
            required
            @update:model-value="importOffering = $event"
          />
        </div>
        <div>
          <label for="roster-file">CSV roster file *</label
          ><input
            id="roster-file"
            type="file"
            accept=".csv"
            required
            @change="pickRoster"
          />
          <p class="muted mt-1 text-xs">
            Header must use student_id and/or email, optionally section_code. Duplicate or already
            enrolled rows are skipped; invalid rows are reported without aborting the import.
          </p>
        </div>
      </fieldset>
      <button class="primary mt-5" :disabled="importBusy || !importOffering || !rosterFile">
        {{ importBusy ? 'Importing…' : 'Import roster' }}
      </button>
    </form>
  </section>
  <section v-if="importSummary" id="roster-summary" class="panel" aria-labelledby="roster-summary-heading">
    <h2 id="roster-summary-heading" class="text-xl font-semibold">Roster import summary</h2>
    <div class="mt-4 grid gap-4 sm:grid-cols-3">
      <p class="rounded-lg bg-slate-50 p-4 text-sm">
        <span class="font-semibold">{{ importSummary.imported.length }}</span> imported
      </p>
      <p class="rounded-lg bg-slate-50 p-4 text-sm">
        <span class="font-semibold">{{ importSummary.skipped.length }}</span> skipped
      </p>
      <p class="rounded-lg bg-slate-50 p-4 text-sm">
        <span class="font-semibold">{{ importSummary.errors.length }}</span> row errors
      </p>
    </div>
    <ul v-if="importSummary.errors.length" class="mt-4 divide-y divide-slate-100 text-sm">
      <li v-for="row in importSummary.errors" :key="row.row" class="py-2">
        Row {{ row.row }}: {{ row.error }}
      </li>
    </ul>
    <p v-else class="muted mt-4 text-sm">No row-level errors were reported.</p>
  </section>
  <form class="panel mb-5 flex flex-wrap items-end gap-3" @submit.prevent="load(1)">
    <div v-if="resource.search" class="min-w-40 flex-1">
      <label for="record-search">Search</label
      ><input
        id="record-search"
        v-model="search"
        maxlength="200"
        type="search"
        placeholder="Code, number or name"
      />
    </div>
    <div>
      <label for="record-direction">Order</label
      ><select id="record-direction" v-model="direction">
        <option value="asc">Oldest first</option>
        <option value="desc">Newest first</option>
      </select>
    </div>
    <div>
      <label for="record-size">Per page</label
      ><select id="record-size" v-model="perPage">
        <option :value="20">20</option>
        <option :value="50">50</option>
        <option :value="100">100</option>
      </select>
    </div>
    <button class="secondary" :disabled="loading">Apply</button>
    <details v-if="resource.filters.length" class="w-full">
      <summary class="cursor-pointer text-sm font-medium text-brand-700">Filter records</summary>
      <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div v-for="key in resource.filters" :key="key">
          <label :for="`filter-${key}`"
            >{{ fieldLabel(resource, key) }}{{ key.endsWith('_id') ? ' ID' : '' }}</label
          ><select
            v-if="key === 'status' || key === 'is_active'"
            :id="`filter-${key}`"
            v-model="filters[key]"
          >
            <option value="">All</option>
            <template v-if="key === 'is_active'"
              ><option value="1">Active</option>
              <option value="0">Inactive</option></template
            >
            <option
              v-for="option in resource.fields.find((f) => f.key === key)?.options ?? []"
              :key="option"
              :value="option"
            >
              {{ option }}
            </option></select
          ><input
            v-else
            :id="`filter-${key}`"
            v-model="filters[key]"
            type="number"
            min="1"
            step="1"
            placeholder="All"
          />
        </div>
      </div>
    </details>
  </form>
  <DataState :loading="loading" :error="error" :empty="rows.length === 0" @retry="load()">
    <section class="panel !p-0">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            {{
              resource.title
            }}
            visible within your access scope
          </caption>
          <thead
            class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500"
          >
            <tr>
              <th class="p-4" scope="col">ID</th>
              <th v-for="key in resource.columns" :key="key" class="p-4" scope="col">
                {{ fieldLabel(resource, key) }}{{ key.endsWith('_id') ? ' ID' : '' }}
              </th>
              <th class="p-4" scope="col">Details</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="row in rows" :key="row.id" class="hover:bg-slate-50">
              <td class="p-4 font-medium">#{{ row.id }}</td>
              <td v-for="key in resource.columns" :key="key" class="max-w-72 break-words p-4">
                {{ cell(row, key) }}
              </td>
              <td class="p-4">
                <button class="secondary whitespace-nowrap !py-1.5" @click="open(row)">
                  {{ row.capabilities?.update ? 'View / edit' : 'View' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </DataState>
  <nav
    aria-label="Record pagination"
    class="my-5 flex flex-wrap items-center justify-between gap-3"
  >
    <p class="muted">{{ total }} records · Page {{ page }} of {{ last }}</p>
    <div class="flex gap-2">
      <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
        Previous</button
      ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
        Next
      </button>
    </div>
  </nav>
  <section
    v-if="editing"
    id="record-editor"
    class="panel scroll-mt-24"
    aria-labelledby="editor-heading"
  >
    <div class="mb-5 flex items-start justify-between gap-3">
      <div>
        <p class="eyebrow">{{ selected ? `Record #${selected.id}` : 'New record' }}</p>
        <h2 id="editor-heading" tabindex="-1" class="text-xl font-semibold">
          {{ selected ? (writable ? 'Edit ' : 'View ') : 'Create ' }}{{ resource.singular }}
        </h2>
      </div>
      <button class="secondary" :disabled="busy" @click="close">Close</button>
    </div>
    <p v-if="selected" class="muted mb-4">
      Historical relationships are protected by the server. A conflicting update will be refused.
    </p>
    <p
      v-if="missing.length && writable"
      role="alert"
      class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900"
    >
      Reference access is required for: {{ missing.join(', ') }}. Ask your access manager to review
      the relevant read permissions.
    </p>
    <p v-if="saveError" role="alert" class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
      {{ saveError }}
    </p>
    <form @submit.prevent="save" @input="dirty = writable" @change="dirty = writable">
      <fieldset :disabled="busy || !writable">
        <div class="grid gap-5 md:grid-cols-2">
          <div v-for="field in fields" :key="field.key">
            <label :for="`edit-${field.key}`"
              >{{ field.label }}<span v-if="field.required"> *</span></label
            >
            <ReferencePicker
              v-if="field.type === 'lookup'"
              :id="`edit-${field.key}`"
              :source="field.source!"
              :permission="field.permission!"
              :model-value="numberValue(field.key)"
              :required="field.required"
              :disabled="!writable || busy"
              @update:model-value="referenceChange(field.key, $event)"
            />
            <select
              v-else-if="field.type === 'select'"
              :id="`edit-${field.key}`"
              v-model="values[field.key]"
              :required="field.required"
            >
              <option v-for="option in field.options" :key="option" :value="option">
                {{ option }}
              </option>
            </select>
            <input
              v-else-if="field.type === 'checkbox'"
              :id="`edit-${field.key}`"
              v-model="values[field.key]"
              type="checkbox"
              class="!w-5"
            />
            <input
              v-else
              :id="`edit-${field.key}`"
              v-model="values[field.key]"
              :type="field.type"
              :required="field.required"
              :maxlength="field.type === 'text' ? field.max : undefined"
              :max="field.type === 'number' ? field.max : undefined"
              :min="field.type === 'number' ? 1 : undefined"
              :step="field.type === 'number' ? 1 : undefined"
              :aria-invalid="!!fieldErrors[field.key]"
              :aria-describedby="fieldErrors[field.key] ? `error-${field.key}` : undefined"
            />
            <p
              v-if="fieldErrors[field.key]"
              :id="`error-${field.key}`"
              class="mt-1 text-xs text-red-700"
            >
              {{ fieldErrors[field.key]?.join(' ') }}
            </p>
          </div>
        </div>
      </fieldset>
      <div v-if="selected" class="mt-5 flex flex-wrap gap-4 text-xs text-slate-500">
        <span v-for="field in resource.fields.filter((f) => f.immutable)" :key="field.key"
          >{{ field.label }}: {{ selected[field.key] }} (fixed)</span
        >
      </div>
      <div class="mt-6 flex flex-wrap gap-3">
        <button v-if="writable" class="primary" :disabled="busy || !!missing.length">
          {{ busy ? 'Saving…' : 'Save record' }}</button
        ><button
          v-if="selected?.capabilities?.delete"
          type="button"
          class="secondary !text-red-700"
          :disabled="busy"
          @click="deleting = true"
        >
          Remove unused record
        </button>
      </div>
    </form>
    <div v-if="deleting" role="alert" class="mt-5 rounded-lg border border-red-200 p-4">
      <p class="mb-3 text-sm">
        Remove record #{{ selected?.id }}? Referenced records are protected and removal may be
        refused.
      </p>
      <div class="flex gap-3">
        <button class="secondary" :disabled="busy" @click="deleting = false">Cancel removal</button
        ><button class="primary !bg-red-700" :disabled="busy" @click="remove">
          Confirm removal
        </button>
      </div>
    </div>
  </section>
</template>
