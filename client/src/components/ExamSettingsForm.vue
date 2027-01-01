<script setup lang="ts">
import { ref } from 'vue'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import { draftSettings, settingsPayload, type Revision } from '../lib/examinations'
import ReferencePicker from './ReferencePicker.vue'
const props = defineProps<{ revision?: Revision }>(),
  emit = defineEmits<{ saved: [number]; dirty: [boolean]; busy: [boolean] }>()
const auth = useAuth(),
  d = ref(draftSettings(props.revision)),
  offering = ref<number | null>(null),
  code = ref(''),
  busy = ref(false),
  error = ref('')
async function save() {
  if (busy.value) return
  busy.value = true
  emit('busy', true)
  error.value = ''
  try {
    const body = settingsPayload(d.value, props.revision)
    if (props.revision) {
      const v = (
        await api.patch<Envelope<Revision>>(`/examination-revisions/${props.revision.id}`, body)
      ).data.data
      emit('dirty', false)
      emit('saved', v.examination_id)
    } else {
      const v = (
        await api.post<Envelope<{ examination_id: number }>>('/examinations', {
          ...body,
          course_offering_id: offering.value,
          code: code.value,
        })
      ).data.data
      emit('dirty', false)
      emit('saved', v.examination_id)
    }
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
    emit('busy', false)
  }
}
function reference(key: 'examination_type_id' | 'grading_scale_id', value: number | null) {
  d.value[key] = value
  emit('dirty', true)
}
</script>
<template>
  <section class="panel">
    <h2 class="mb-3 text-xl font-semibold">
      {{ revision ? 'Draft settings' : 'Create an examination draft' }}
    </h2>
    <p class="muted mb-5">
      Enter institution-approved settings. Dates and times below are East Africa Time (UTC+03:00).
      The availability window must fit within the offering semester.
    </p>
    <p v-if="error" role="alert" class="mb-5 rounded bg-red-50 p-4 text-sm text-red-700">
      {{ error }} Your current values have been kept.
    </p>
    <form @submit.prevent="save" @input="emit('dirty', true)" @change="emit('dirty', true)">
      <fieldset :disabled="busy" class="grid gap-5 md:grid-cols-2">
        <template v-if="!revision"
          ><div>
            <label for="exam-offering">Course offering *</label
            ><ReferencePicker
              id="exam-offering"
              source="course-offerings"
              permission="course_offerings.view"
              :model-value="offering"
              required
              @update:model-value="offering = $event"
            />
          </div>
          <div>
            <label for="exam-code">Examination code *</label
            ><input id="exam-code" v-model="code" required maxlength="60" /></div
        ></template>
        <div class="md:col-span-2">
          <label for="exam-title">Title *</label
          ><input id="exam-title" v-model="d.title" required maxlength="255" />
        </div>
        <div v-if="!revision || revision.instructions !== undefined" class="md:col-span-2">
          <label for="exam-instructions">Student instructions *</label
          ><textarea
            id="exam-instructions"
            v-model="d.instructions"
            required
            rows="4"
            maxlength="30000"
          />
        </div>
        <p v-else class="muted md:col-span-2">
          Your paper-read scope does not allow instructions to be displayed or edited in this form.
        </p>
        <div>
          <label for="exam-type">Examination type *</label
          ><ReferencePicker
            id="exam-type"
            source="examination-types"
            permission="exam_configuration.view"
            :model-value="d.examination_type_id"
            required
            @update:model-value="reference('examination_type_id', $event)"
          />
        </div>
        <div>
          <label for="exam-scale">Grading scale version (optional)</label
          ><ReferencePicker
            id="exam-scale"
            source="grading-scales"
            permission="exam_configuration.view"
            :model-value="d.grading_scale_id"
            @update:model-value="reference('grading_scale_id', $event)"
          />
        </div>
        <div>
          <label for="exam-start">Available from (EAT) *</label
          ><input id="exam-start" v-model="d.starts_at" type="datetime-local" step="1" required />
        </div>
        <div>
          <label for="exam-end">Available until (EAT) *</label
          ><input id="exam-end" v-model="d.ends_at" type="datetime-local" step="1" required />
        </div>
        <div>
          <label for="exam-duration">Duration in seconds *</label
          ><input
            id="exam-duration"
            v-model.number="d.duration_seconds"
            type="number"
            min="1"
            max="86400"
            step="1"
            required
          />
        </div>
        <div>
          <label for="exam-attempts">Attempt limit *</label
          ><input
            id="exam-attempts"
            v-model.number="d.attempt_limit"
            type="number"
            min="1"
            max="100"
            step="1"
            required
          />
        </div>
        <div>
          <label for="exam-order">Question order</label
          ><select id="exam-order" v-model="d.question_order">
            <option value="fixed">Fixed</option>
            <option value="random">Random</option>
          </select>
        </div>
        <div class="md:col-span-2">
          <label for="exam-cidrs">Allowed lab IPs / CIDRs (optional)</label
          ><input
            id="exam-cidrs"
            v-model="d.allowed_ip_cidrs"
            maxlength="4096"
            placeholder="10.0.0.0/24, 10.1.0.5"
          />
          <p class="muted mt-1 text-xs">
            Comma-separated IPv4/IPv6 addresses or CIDR blocks restricting where the paper may be
            taken. Leave empty to allow all networks.
          </p>
        </div>
        <div>
          <label for="exam-weight">Weight percent *</label
          ><input
            id="exam-weight"
            v-model="d.weight_percent"
            inputmode="decimal"
            pattern="\d+(\.\d{1,4})?"
            required
            placeholder="Approved weight, greater than 0 and at most 100"
          />
        </div>
        <div>
          <label for="exam-rounding">Result rounding places</label
          ><input
            id="exam-rounding"
            v-model.number="d.rounding_places"
            type="number"
            min="0"
            max="4"
            step="1"
            required
          />
        </div>
      </fieldset>
      <p class="muted mt-5 text-xs">
        Operational limits are checked by the server. Defaults shown here are editable form starting
        values, not university policy.
      </p>
      <button
        class="primary mt-5"
        :disabled="
          busy ||
          !auth.can('exam_configuration.view') ||
          (!revision && !auth.can('course_offerings.view'))
        "
      >
        {{ busy ? 'Saving…' : revision ? 'Save draft settings' : 'Create draft' }}
      </button>
    </form>
  </section>
</template>
