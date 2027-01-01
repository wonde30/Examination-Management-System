<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import { utcTime, expiryText } from '../lib/examinations'
import type { Envelope, Role, Scope } from '../types'
import ReferencePicker from './ReferencePicker.vue'
const props = defineProps<{ userId: number }>()
interface Assignment {
  id: number
  role_id: number
  role_code: string
  scope_mode: Scope
  unit_ids: number[]
  expires_at?: string | null
}
const auth = useAuth(),
  roles = ref<Role[]>([]),
  assignments = ref<Assignment[]>([]),
  role = ref<number | null>(null),
  scope = ref<Scope>('unit'),
  unit = ref<number | null>(null),
  units = ref<number[]>([]),
  expires = ref(''),
  busy = ref(false),
  error = ref(''),
  success = ref(''),
  removing = ref<number | null>(null)
async function load() {
  error.value = ''
  busy.value = true
  try {
    const r = await Promise.all([
      api.get<Envelope<Role[]>>('/roles'),
      api.get<Envelope<Assignment[]>>(`/users/${props.userId}/role-assignments`),
    ])
    roles.value = r[0].data.data
    assignments.value = r[1].data.data
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
function choose() {
  scope.value = roles.value.find((r) => r.id === role.value)?.allowed_scope_modes[0] ?? 'unit'
  units.value = []
  unit.value = null
}
async function save() {
  if (busy.value || !role.value) return
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    await api.post(`/users/${props.userId}/role-assignments`, {
      role_id: role.value,
      scope_mode: scope.value,
      unit_ids: scope.value === 'unit' ? units.value : [],
      ...(expires.value ? { expires_at: utcTime(expires.value) } : {}),
    })
    await auth.refresh()
    await load()
    success.value = 'Role assignment saved.'
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
async function remove(id: number) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    await api.delete(`/users/${props.userId}/role-assignments/${id}`)
    removing.value = null
    await auth.refresh()
    await load()
    success.value = 'Role assignment removed.'
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
onMounted(load)
</script>
<template>
  <section class="mt-7 border-t border-slate-200 pt-6">
    <h3 class="text-lg font-semibold">Account role assignments</h3>
    <p class="muted mt-2">
      A profile and an access role are separate. Existing role protections are enforced by the
      server.
    </p>
    <p v-if="error" role="alert" class="mt-4 text-sm text-red-700">
      {{ error }} <button class="underline" @click="load">Retry</button>
    </p>
    <p v-if="success" role="status" class="mt-4 text-sm text-brand-700">{{ success }}</p>
    <ul class="my-4 divide-y divide-slate-100">
      <li
        v-for="a in assignments"
        :key="a.id"
        class="flex flex-wrap items-center justify-between gap-3 py-3"
      >
        <span class="text-sm"
          >{{ a.role_code }} · {{ a.scope_mode }}
          <span v-if="a.unit_ids.length">· Units {{ a.unit_ids.join(', ') }}</span></span
        >
        <span
          v-if="a.expires_at"
          class="rounded bg-slate-100 px-2 py-1 text-xs text-slate-700"
          >{{ expiryText(a.expires_at) }}</span
        ><button
          v-if="auth.can('access.manage', 'global')"
          class="secondary"
          :disabled="busy"
          @click="removing = a.id"
        >
          Remove role
        </button>
      </li>
    </ul>
    <p v-if="!busy && !assignments.length" class="muted">No role assignments.</p>
    <div v-if="removing" role="alert" class="mb-4 rounded border border-red-200 p-3">
      <p class="mb-3 text-sm">
        Remove this role assignment? Any direct or other role grants still apply.
      </p>
      <button class="secondary mr-3" :disabled="busy" @click="removing = null">Cancel</button
      ><button class="primary !bg-red-700" :disabled="busy" @click="remove(removing)">
        Confirm role removal
      </button>
    </div>
    <form v-if="auth.can('access.manage', 'global')" @submit.prevent="save">
      <fieldset :disabled="busy" class="grid gap-4 md:grid-cols-2">
        <div>
          <label for="account-role">Role</label
          ><select id="account-role" v-model="role" required @change="choose">
            <option :value="null">Select role</option>
            <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
          </select>
        </div>
        <div>
          <label for="account-role-scope">Scope</label
          ><select id="account-role-scope" v-model="scope" required>
            <option
              v-for="mode in roles.find((r) => r.id === role)?.allowed_scope_modes ?? []"
              :key="mode"
              :value="mode"
            >
              {{ mode }}
            </option>
          </select>
        </div>
        <div v-if="scope === 'unit'">
          <label for="account-role-unit">Unit and descendants</label
          ><ReferencePicker
            id="account-role-unit"
            source="academic-units"
            permission="academic_units.view"
            :model-value="unit"
            @update:model-value="unit = $event"
          /><button
            type="button"
            class="secondary mt-2"
            :disabled="!unit || units.includes(unit)"
            @click="unit && !units.includes(unit) && units.push(unit)"
          >
            Add unit
          </button>
          <ul class="mt-2">
            <li v-for="id in units" :key="id" class="flex items-center gap-3 text-sm">
              Unit #{{ id
              }}<button
                type="button"
                class="underline"
                @click="units = units.filter((u) => u !== id)"
              >
                Remove unit #{{ id }}
              </button>
            </li>
          </ul>
        </div>
        <div>
          <label for="account-role-expires">Expires at (optional, EAT)</label
          ><input
            id="account-role-expires"
            v-model="expires"
            type="datetime-local"
            step="1"
            placeholder="Leave empty for a permanent acting assignment"
          />
          <p class="muted mt-1 text-xs">
            Time-bound acting roles stop applying once this moment passes; the server rechecks it on
            every request.
          </p>
        </div>
      </fieldset>
      <button class="primary mt-5" :disabled="busy || !role || (scope === 'unit' && !units.length)">
        Save role assignment
      </button>
    </form>
  </section>
</template>
