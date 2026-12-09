<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import { decimal4 } from '../lib/examinations'
import DataState from '../components/DataState.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
interface TypeRow {
  id: number
  code: string
  name: string
  is_active: boolean | number
}
interface ScaleRow {
  id: number
  code: string
  name: string
  version_no: number
}
interface Band {
  label: string
  lower_percent: string
  upper_percent: string
}
const auth = useAuth(),
  tab = ref('types'),
  types = ref<TypeRow[]>([]),
  scales = ref<ScaleRow[]>([]),
  rules = ref<{ max_duration_seconds: number; max_attempt_limit: number } | null>(null),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  page = ref(1),
  last = ref(1),
  busy = ref(false),
  dirty = ref(false),
  editor = ref(false),
  saveError = ref(''),
  selectedType = ref<number | null>(null),
  code = ref(''),
  name = ref(''),
  active = ref(true),
  bands = ref<Band[]>([{ label: '', lower_percent: '0.0000', upper_percent: '100.0000' }]),
  duration = ref<number | ''>(''),
  attempts = ref<number | ''>(''),
  selectedScale = ref<{ scale: ScaleRow; bands: Band[] } | null>(null),
  detailError = ref(''),
  detailLoading = ref(false),
  pendingDiscard = ref(false)
let generation = 0,
  detailGeneration = 0,
  pendingDiscardCallback: (() => void) | null = null
const manage = computed(() => auth.can('exam_configuration.manage', 'global'))
async function load(next = 1) {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    if (tab.value === 'rules') {
      const r = (await api.get<Envelope<typeof rules.value>>('/examination-rules')).data.data
      if (request === generation) rules.value = r
    } else {
      const r = (
        await api.get<Envelope<TypeRow[] | ScaleRow[]>>(
          tab.value === 'types' ? '/examination-types' : '/grading-scales',
          { params: { page: next, per_page: 20 } },
        )
      ).data
      if (request !== generation) return
      if (tab.value === 'types') types.value = r.data as TypeRow[]
      else scales.value = r.data as ScaleRow[]
      page.value = next
      last.value = r.meta.pagination?.last_page ?? 1
    }
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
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
async function changeTab(value: string) {
  if (busy.value || value === tab.value) return
  discard(() => {
    editor.value = false
    dirty.value = false
    selectedScale.value = null
    detailGeneration++
    tab.value = value
    void load()
  })
}
function open(row?: TypeRow) {
  if (!discard(() => _open(row))) return false
  return _open(row)
}
function _open(row?: TypeRow) {
  selectedType.value = row?.id ?? null
  code.value = row?.code ?? ''
  name.value = row?.name ?? ''
  active.value = !!(row?.is_active ?? true)
  bands.value = [{ label: '', lower_percent: '0.0000', upper_percent: '100.0000' }]
  duration.value = rules.value?.max_duration_seconds ?? ''
  attempts.value = rules.value?.max_attempt_limit ?? ''
  editor.value = true
  dirty.value = false
  saveError.value = ''
  return true
}
function close() {
  if (!busy.value) discard(() => { editor.value = false; dirty.value = false })
}
async function readScale(id: number) {
  const request = ++detailGeneration
  detailLoading.value = true
  detailError.value = ''
  selectedScale.value = null
  try {
    const r = (await api.get<Envelope<{ scale: ScaleRow; bands: Band[] }>>(`/grading-scales/${id}`))
      .data.data
    if (request === detailGeneration) selectedScale.value = r
  } catch (e) {
    if (request === detailGeneration) detailError.value = message(e)
  } finally {
    if (request === detailGeneration) detailLoading.value = false
  }
}
function nextScale() {
  if (!selectedScale.value || !open()) return
  code.value = selectedScale.value.scale.code
  name.value = selectedScale.value.scale.name
  bands.value = selectedScale.value.bands.map((b) => ({
    label: b.label,
    lower_percent: b.lower_percent,
    upper_percent: b.upper_percent,
  }))
  dirty.value = true
}
function addBand() {
  bands.value.push({
    label: '',
    lower_percent: bands.value.at(-1)?.upper_percent ?? '',
    upper_percent: '',
  })
  dirty.value = true
}
function removeBand(index: number) {
  bands.value.splice(index, 1)
  dirty.value = true
}
function validateBands() {
  let previous = 0n
  const names = new Set<string>()
  if (!bands.value.length || bands.value.length > 100) throw new Error('Provide 1–100 grade bands.')
  for (const band of bands.value) {
    if (!band.label.trim() || names.has(band.label))
      throw new Error('Every band needs a distinct label.')
    names.add(band.label)
    const lower = decimal4(band.lower_percent, true),
      upper = decimal4(band.upper_percent)
    if (lower !== previous || upper <= lower || upper > 1000000n)
      throw new Error('Bands must be contiguous, increasing and cover 0 to 100 percent.')
    previous = upper
  }
  if (previous !== 1000000n) throw new Error('Bands must finish at exactly 100 percent.')
}
async function save() {
  if (busy.value || !manage.value) return
  busy.value = true
  saveError.value = ''
  success.value = ''
  try {
    if (tab.value === 'types') {
      if (selectedType.value)
        await api.patch(`/examination-types/${selectedType.value}`, {
          name: name.value,
          is_active: active.value,
        })
      else
        await api.post('/examination-types', {
          code: code.value,
          name: name.value,
          is_active: active.value,
        })
    } else if (tab.value === 'scales') {
      validateBands()
      await api.post('/grading-scales', { code: code.value, name: name.value, bands: bands.value })
    } else
      await api.put('/examination-rules', {
        max_duration_seconds: duration.value,
        max_attempt_limit: attempts.value,
      })
    dirty.value = false
    editor.value = false
    success.value = 'Examination configuration saved.'
    await load(page.value)
  } catch (e) {
    saveError.value = message(e)
  } finally {
    busy.value = false
  }
}
function unload(e: BeforeUnloadEvent) {
  if (dirty.value) {
    e.preventDefault()
    e.returnValue = ''
  }
}
onMounted(() => {
  void load()
  window.addEventListener('beforeunload', unload)
})
onBeforeUnmount(() => {
  generation++
  detailGeneration++
  window.removeEventListener('beforeunload', unload)
})
onBeforeRouteLeave((to) => securityRedirect(to, auth.user) || (!busy.value && (!dirty.value || (() => { pendingDiscard.value = true; pendingDiscardCallback = null; return false })())))
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Examination reference settings</p>
      <h1 tabindex="-1">Examination configuration</h1>
      <p class="muted mt-2">
        Use approved examination types, immutable grading-scale versions and operational limits.
      </p>
    </div>
    <RouterLink class="secondary" to="/examinations">Examinations</RouterLink>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="pendingDiscard"
    title="Discard unsaved configuration?"
    message="You have unsaved examination configuration changes. They will be lost if you proceed."
    confirm-label="Discard changes"
    danger
    @confirm="confirmDiscard"
    @cancel="cancelDiscard"
  />
  <nav aria-label="Configuration sections" class="mb-5 flex flex-wrap gap-2">
    <button
      v-for="value in ['types', 'scales', 'rules']"
      :key="value"
      class="secondary capitalize"
      :class="{ '!border-brand-700 !text-brand-700': tab === value }"
      :disabled="busy"
      :aria-pressed="tab === value"
      @click="changeTab(value)"
    >
      {{ value.charAt(0).toUpperCase() + value.slice(1) }}
    </button>
  </nav>
  <div v-if="manage" class="mb-5">
    <button class="primary" :disabled="busy" @click="open()">
      {{
        tab === 'types'
          ? 'Create examination type'
          : tab === 'scales'
            ? 'Create grading scale version'
            : 'Configure operational rules'
      }}
    </button>
  </div>
  <DataState
    :loading="loading"
    :error="error"
    :empty="tab === 'types' ? !types.length : tab === 'scales' ? !scales.length : false"
    @retry="load(page)"
    ><section v-if="tab === 'types'" class="panel">
      <ul class="divide-y divide-slate-100">
        <li
          v-for="row in types"
          :key="row.id"
          class="flex flex-wrap items-center justify-between gap-3 py-4"
        >
          <div>
            <h2 class="font-semibold">{{ row.name }}</h2>
            <p class="muted">
              {{ row.code }} · #{{ row.id }} · {{ row.is_active ? 'Active' : 'Inactive' }}
            </p>
          </div>
          <button v-if="manage" class="secondary" :disabled="busy" @click="open(row)">
            Edit type #{{ row.id }}
          </button>
        </li>
      </ul>
    </section>
    <section v-else-if="tab === 'scales'" class="panel">
      <ul class="divide-y divide-slate-100">
        <li
          v-for="row in scales"
          :key="row.id"
          class="flex flex-wrap items-center justify-between gap-3 py-4"
        >
          <div>
            <h2 class="font-semibold">{{ row.name }}</h2>
            <p class="muted">{{ row.code }} · v{{ row.version_no }} · ID #{{ row.id }}</p>
          </div>
          <button class="secondary" :disabled="busy || detailLoading" @click="readScale(row.id)">
            View scale #{{ row.id }}
          </button>
        </li>
      </ul>
    </section>
    <section v-else class="panel">
      <h2 class="mb-4 text-xl font-semibold">Operational examination limits</h2>
      <dl v-if="rules" class="grid gap-4 text-sm sm:grid-cols-2">
        <div>
          <dt class="muted">Maximum duration</dt>
          <dd>{{ rules.max_duration_seconds }} seconds</dd>
        </div>
        <div>
          <dt class="muted">Maximum attempt limit</dt>
          <dd>{{ rules.max_attempt_limit }}</dd>
        </div>
      </dl>
      <p v-else class="muted">
        No institution-configured rules have been recorded. The API safety bounds remain in effect;
        no university policy is inferred.
      </p>
      <p class="muted mt-4 text-xs">
        Changes are rechecked on later authoring and release operations. Historical revisions are
        not rewritten.
      </p>
    </section></DataState
  >
  <nav
    v-if="tab !== 'rules'"
    aria-label="Configuration pagination"
    class="my-5 flex items-center gap-3"
  >
    <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
      Previous configuration page</button
    ><span class="text-xs">{{ page }} / {{ last }}</span
    ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
      Next configuration page
    </button>
  </nav>
  <p v-if="detailLoading" role="status" class="muted">Loading grading-scale bands…</p>
  <p v-if="detailError" role="alert" class="mb-5 text-sm text-red-700">{{ detailError }}</p>
  <section v-if="selectedScale && tab === 'scales'" class="panel mb-5">
    <h2 class="text-xl font-semibold">
      {{ selectedScale.scale.name }} · Version {{ selectedScale.scale.version_no }}
    </h2>
    <div class="mt-4 overflow-x-auto">
      <table class="w-full text-left text-sm">
        <caption class="sr-only">
          Grading scale bands
        </caption>
        <thead>
          <tr>
            <th scope="col" class="p-3">Band</th>
            <th scope="col" class="p-3">Lower percent</th>
            <th scope="col" class="p-3">Upper percent</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="band in selectedScale.bands" :key="band.label">
            <td class="p-3">{{ band.label }}</td>
            <td class="p-3">{{ band.lower_percent }}</td>
            <td class="p-3">{{ band.upper_percent }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <p class="muted mt-3 text-xs">
      Lower bounds are included; upper bounds are excluded except 100 in the final band.
    </p>
    <button v-if="manage" class="secondary mt-4" :disabled="busy" @click="nextScale">
      Prepare next scale version
    </button>
  </section>
  <section v-if="editor" class="panel">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-xl font-semibold">
        {{
          tab === 'types'
            ? selectedType
              ? 'Edit examination type'
              : 'New examination type'
            : tab === 'scales'
              ? 'New immutable grading-scale version'
              : 'Operational limits'
        }}
      </h2>
      <button class="secondary" :disabled="busy" @click="close">Close configuration form</button>
    </div>
    <p v-if="saveError" role="alert" class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700">
      {{ saveError }} Entered values have been kept.
    </p>
    <form @submit.prevent="save" @input="dirty = true" @change="dirty = true">
      <fieldset :disabled="busy" class="space-y-5">
        <template v-if="tab !== 'rules'"
          ><div v-if="!selectedType">
            <label for="configuration-code">Code *</label
            ><input
              id="configuration-code"
              v-model="code"
              required
              maxlength="40"
              pattern="[A-Za-z0-9_-]+"
            />
          </div>
          <div>
            <label for="configuration-name">Name *</label
            ><input id="configuration-name" v-model="name" required maxlength="120" />
          </div>
          <label v-if="tab === 'types'" class="flex items-center gap-3"
            ><input v-model="active" type="checkbox" class="!w-5" />Active examination type</label
          ><template v-if="tab === 'scales'"
            ><p class="muted">
              Enter bands in ascending order. Reusing a code creates its next version; existing
              scales remain immutable.
            </p>
            <div
              v-for="(band, i) in bands"
              :key="i"
              class="grid gap-3 rounded border border-slate-200 p-4 sm:grid-cols-3"
            >
              <div>
                <label :for="`band-label-${i}`">Band {{ i + 1 }} label</label
                ><input :id="`band-label-${i}`" v-model="band.label" required maxlength="30" />
              </div>
              <div>
                <label :for="`band-lower-${i}`">Lower percent</label
                ><input
                  :id="`band-lower-${i}`"
                  v-model="band.lower_percent"
                  required
                  inputmode="decimal"
                />
              </div>
              <div>
                <label :for="`band-upper-${i}`">Upper percent</label
                ><input
                  :id="`band-upper-${i}`"
                  v-model="band.upper_percent"
                  required
                  inputmode="decimal"
                />
              </div>
              <button
                type="button"
                class="secondary"
                :disabled="bands.length <= 1"
                @click="removeBand(i)"
              >
                Remove band {{ i + 1 }}
              </button>
            </div>
            <button
              type="button"
              class="secondary"
              :disabled="bands.length >= 100"
              @click="addBand"
            >
              Add grading band
            </button></template
          ></template
        ><template v-else
          ><div>
            <label for="rules-duration">Maximum duration in seconds *</label
            ><input
              id="rules-duration"
              v-model.number="duration"
              type="number"
              required
              min="1"
              max="86400"
              step="1"
            />
          </div>
          <div>
            <label for="rules-attempts">Maximum attempt limit *</label
            ><input
              id="rules-attempts"
              v-model.number="attempts"
              type="number"
              required
              min="1"
              max="100"
              step="1"
            /></div></template
        ><button class="primary">{{ busy ? 'Saving…' : 'Save examination configuration' }}</button>
      </fieldset>
    </form>
  </section>
</template>
