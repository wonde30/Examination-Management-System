<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import type { Revision } from '../lib/examinations'
import ReferencePicker from './ReferencePicker.vue'
import DataState from './DataState.vue'
const props = defineProps<{ revision: Revision }>(),
  emit = defineEmits<{ dirty: [boolean]; busy: [boolean] }>()
interface Decision {
  id: number
  course_enrollment_id: number
  status: string
  reason: string | null
  decided_by: number
  decided_at: string
  frozen?: boolean
  can_update: boolean
}
const rows = ref<Decision[]>([]),
  loading = ref(true),
  error = ref(''),
  page = ref(1),
  last = ref(1),
  busy = ref(false),
  success = ref(''),
  saveError = ref(''),
  enrollment = ref<number | null>(null),
  status = ref('eligible'),
  reason = ref(''),
  override = ref(''),
  editingRow = ref<Decision | null>(null),
  confirm = ref(false)
let generation = 0
async function load(next = page.value) {
  if (!props.revision.capabilities.eligibility_view) {
    loading.value = false
    return
  }
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Decision[]>>(
        `/examinations/${props.revision.examination_id}/eligibilities`,
        { params: { page: next, per_page: 20 } },
      )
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
function edit(row: Decision) {
  if (!row.can_update) return
  editingRow.value = row
  enrollment.value = row.course_enrollment_id
  status.value = row.status
  reason.value = row.reason ?? ''
  override.value = ''
  confirm.value = false
  emit('dirty', true)
}
function reference(value: number | null) {
  enrollment.value = value
  editingRow.value = null
  override.value = ''
  confirm.value = false
  emit('dirty', true)
}
const frozenEdit = computed(() => editingRow.value?.frozen === true)
async function save() {
  if (busy.value) return
  if (frozenEdit.value && !override.value.trim()) return
  busy.value = true
  emit('busy', true)
  saveError.value = ''
  success.value = ''
  try {
    const body: Record<string, unknown> = {
      course_enrollment_id: enrollment.value,
      status: status.value,
      reason: reason.value || null,
    }
    if (frozenEdit.value) body.override_reason = override.value.trim()
    await api.put(`/examinations/${props.revision.examination_id}/eligibilities`, body)
    confirm.value = false
    editingRow.value = null
    override.value = ''
    emit('dirty', false)
    success.value = 'Eligibility decision saved.'
    await load()
  } catch (e) {
    saveError.value = message(e)
    if (axios.isAxiosError(e) && e.response?.status === 409) {
      saveError.value =
        'The server refused this decision. A frozen decision needs a non-empty override reason and global examinations.manage authority.'
    }
  } finally {
    busy.value = false
    emit('busy', false)
  }
}
onMounted(() => load())
onBeforeUnmount(() => generation++)
</script>
<template>
  <section class="panel mb-5">
    <h2 class="mb-3 text-xl font-semibold">Eligibility decisions</h2>
    <p class="muted mb-4">
      Decisions belong to the examination identity and its offering. Active admission, section
      membership and enrollment are rechecked by the server. Recorded attempts protect an existing
      decision.
    </p>
    <p v-if="!revision.capabilities.eligibility_view" class="muted">
      Your current scope does not allow reading existing decisions.
    </p>
    <DataState v-else :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
      ><ul class="divide-y divide-slate-100">
        <li
          v-for="row in rows"
          :key="row.id"
          class="flex flex-wrap items-start justify-between gap-3 py-4"
        >
          <div>
            <p class="text-sm font-semibold">
              Enrollment #{{ row.course_enrollment_id }} · {{ row.status }}
            </p>
            <p class="muted mt-1 whitespace-pre-wrap break-words">
              {{ row.reason ?? 'No reason recorded' }}
            </p>
            <p class="muted text-xs">
              Decision #{{ row.id }} · Actor #{{ row.decided_by }} · {{ new Date(row.decided_at.replace(' ', 'T') + 'Z').toLocaleString() }}
            </p>
            <p v-if="row.frozen" class="mt-1 text-xs text-amber-800">
              Frozen: the student already has a recorded attempt. Changing it requires an override
              reason with global examinations.manage authority.
            </p>
          </div>
          <button v-if="row.can_update" class="secondary" :disabled="busy" @click="edit(row)">
            {{ row.frozen ? 'Override frozen decision' : 'Edit decision' }} #{{ row.id }}</button
          ><span v-else class="text-xs text-slate-500">Read only / protected</span>
        </li>
      </ul></DataState
    >
    <nav
      v-if="revision.capabilities.eligibility_view"
      aria-label="Eligibility pagination"
      class="mt-5 flex flex-wrap items-center gap-3"
    >
      <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
        Previous decisions</button
      ><span class="text-xs">{{ page }} / {{ last }}</span
      ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
        Next decisions
      </button>
    </nav>
  </section>
  <section v-if="revision.capabilities.eligibility_manage" class="panel">
    <h2 class="mb-3 text-xl font-semibold">Record an eligibility decision</h2>
    <p v-if="success" role="status" class="mb-4 rounded bg-brand-50 p-3 text-sm text-brand-700">
      {{ success }}
    </p>
    <p v-if="saveError" role="alert" class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700">
      {{ saveError }} The entered decision has been kept.
    </p>
    <form
      @submit.prevent="confirm = true"
      @input="emit('dirty', true)"
      @change="emit('dirty', true)"
    >
      <fieldset :disabled="busy" class="space-y-4">
        <div>
          <label for="eligibility-enrollment">Course enrollment *</label
          ><ReferencePicker
            id="eligibility-enrollment"
            source="course-enrollments"
            permission="course_enrollments.view"
            :filters="{ course_offering_id: revision.context.course_offering_id }"
            :model-value="enrollment"
            required
            @update:model-value="reference"
          />
        </div>
        <div>
          <label for="eligibility-status">Decision</label
          ><select id="eligibility-status" v-model="status">
            <option value="eligible">Eligible</option>
            <option value="ineligible">Ineligible</option>
          </select>
        </div>
        <div>
          <label for="eligibility-reason">Reason {{ status === 'ineligible' ? '*' : '' }}</label
          ><textarea
            id="eligibility-reason"
            v-model="reason"
            rows="3"
            maxlength="3000"
            :required="status === 'ineligible'"
          />
        </div>
        <div v-if="frozenEdit">
          <label for="eligibility-override">Override reason (mandatory for this frozen decision) *</label
          ><textarea
            id="eligibility-override"
            v-model="override"
            rows="3"
            maxlength="3000"
            required
            placeholder="Explain why this frozen decision must change"
          />
          <p class="muted mt-1 text-xs">
            The server records this reason with the audit entry and requires global
            examinations.manage authority to accept the override.
          </p>
        </div>
        <button class="primary">Review eligibility change</button>
      </fieldset>
    </form>
    <div v-if="confirm" role="alert" class="mt-5 rounded border border-amber-200 p-4">
      <p class="mb-3 text-sm">
        Set enrollment #{{ enrollment }} to {{ status }} for examination #{{
          props.revision.examination_id
        }}{{ frozenEdit ? ' with a recorded frozen-decision override?' : '?' }}
      </p>
      <button class="secondary mr-3" :disabled="busy" @click="confirm = false">Keep editing</button
      ><button class="primary" :disabled="busy || (frozenEdit && !override.trim())" @click="save">
        {{ busy ? 'Saving…' : 'Confirm eligibility decision' }}
      </button>
    </div>
  </section>
</template>
